<?php

namespace Tests\Feature;

use App\Jobs\ImportBillingWorkbook;
use App\Models\AuditLog;
use App\Models\BillingCatalogItem;
use App\Models\BillingDocument;
use App\Models\BillingDocumentDraft;
use App\Models\BillingImport;
use App\Models\BillingRecord;
use App\Models\BillingWorkOrder;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\BillingImportService;
use App\Services\BillingPdfStylesheetManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BillingModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    private const OT_HEADERS = [
        'NO', 'FECHA OT', 'OT', 'SOLICITUD', 'RDC', 'FECHA DE RDC', 'PLACA',
        'MARCA', 'LINEA', 'MODELO', 'CL', 'KM', 'RAZON SOCIAL', 'CENTRO DE COSTOS',
        'IMPORTE DE REPARACION', 'IMPORTE DE VERIFICACION', 'IMPORTE TOTAL', 'MES',
        'NOMBRE DEL TALLER', 'HOLDING', 'TIPO DE REPARACION',
        'ESPECIFICO DE REPARACION', 'RESGUARDO', 'SERIE', 'TIPO', 'AUX',
        'PRESUPUESTO REPARACIONES', 'PRESUPUESTO VERIFICACIONES',
        'TOTAL PRESUPUESTO', '$ DESCUENTO DE PPTO', '$ FONDEO PPTO',
        'FONDEO DEL 14/05/2021', 'TIPO CC', 'PROYECTO',
    ];

    private const MATRIX_HEADERS = [
        'index', 'No.', 'RDC', 'FECHA RDC', 'REPARACION', 'FECHA OT', 'OT',
        'SOLICITUD', 'PLACA', 'IMPORTE', 'VERIFICACION', 'TOTAL',
        'CENTRO DE COSTO', 'PROYECTO', 'TALLER',
    ];

    public function test_user_without_billing_permission_receives_403_for_work_orders(): void
    {
        $user = User::factory()->create(['active' => true]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders')
            ->assertForbidden();
    }

    public function test_billing_page_server_renders_heading_before_vue_mount(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);

        $this->actingAs($user)
            ->get('/facturacion/dashboard')
            ->assertOk()
            ->assertSee('Resumen de facturación')
            ->assertSee('Consulta el estado de la matriz, los registros y los documentos generados.')
            ->assertSee('data-mobile-open', false)
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('data-theme-toggle', false)
            ->assertSee('aria-label="Notificaciones"', false)
            ->assertDontSee('Cargando…');
    }

    public function test_work_order_pagination_rejects_page_size_above_limit(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_catalog_update_invalidates_vehicle_catalog_cache(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view', 'billing.catalogs.manage']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'catalog-cache-invalidation'),
            'work_order_number' => 'OT-CACHE-1',
            'workshop_name' => 'Taller Cache',
        ]);
        $catalog = $this->createCatalogItem('T', [
            'NOMBRE DEL TALLER' => 'TALLER CACHE',
            'HOLDING' => 'HOLDING ORIGINAL',
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.holding', 'HOLDING ORIGINAL');

        $this->actingAs($user)
            ->putJson("/api/billing/catalogs/{$catalog->id}", [
                'catalog_key' => 'T',
                'label' => 'Taller Cache',
                'attributes' => [
                    'NOMBRE DEL TALLER' => 'TALLER CACHE',
                    'HOLDING' => 'HOLDING ACTUALIZADO',
                ],
            ])
            ->assertOk();

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $workOrder->id)
            ->assertJsonPath('data.data.0.holding', 'HOLDING ACTUALIZADO');
    }

    public function test_record_uses_the_work_order_folio_and_saves_only_the_office_number(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view', 'billing.records.manage']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'rdc-folio-test'),
            'work_order_number' => 'OT-123',
            'rdc_number' => '2026/9751',
            'repair_detail' => 'SUSPENSION DELANTERA',
        ]);

        $response = $this->actingAs($user)
            ->putJson("/api/billing/work-orders/{$workOrder->id}/record", [
                'folio' => 'FOLIO-INCORRECTO',
                'office_sequence' => '8532',
                'invoice_number' => 'FAC-123',
                'invoice_date' => '2026-12-28',
                'applicant' => 'Solicitante de prueba',
                'reviewer_abbreviation' => 'AB',
                'validated_by' => 'Validador',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.folio', "2020/{$workOrder->id}")
            ->assertJsonPath('data.work_order.rdc_number', '2026/9751');
        $this->assertDatabaseHas('billing_records', [
            'work_order_id' => $workOrder->id,
            'folio' => "2020/{$workOrder->id}",
            'office_sequence' => '8532',
            'invoice_number' => null,
            'invoice_date' => null,
            'applicant' => null,
            'reviewer_abbreviation' => null,
            'validated_by' => null,
        ]);

        $record = BillingRecord::query()->where('work_order_id', $workOrder->id)->firstOrFail();
        $document = BillingDocument::create([
            'document_type' => 'oficio',
            'office_sequence' => '8532',
            'document_year' => 2026,
            'version' => 1,
            'pdf_path' => 'facturacion/documentos/test.pdf',
            'settings' => ['office_number' => '20603000030000L/DSGAL/8532/2026'],
        ]);
        $record->documents()->attach($document);

        $this->getJson('/api/billing/work-orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.folio', "2020/{$workOrder->id}")
            ->assertJsonPath('data.data.0.rdc_number', '2026/9751')
            ->assertJsonPath('data.data.0.billing_record.folio', "2020/{$workOrder->id}")
            ->assertJsonPath(
                'data.data.0.billing_record.documents.0.settings.office_number',
                '20603000030000L/DSGAL/8532/2026',
            );
    }

    public function test_work_order_list_fills_missing_vehicle_values_from_the_padron_by_plate(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'padron-match-test'),
            'work_order_number' => 'OT-PLACA-1',
            'license_plate' => 'ME280A1',
            'line' => 'LÍNEA CONSERVADA',
        ]);
        $this->createPadronItem('ME280A1', [
            'MARCA' => 'JEEP',
            'LINEA' => 'WRANGLER',
            'MODELO' => '2018',
            'CL' => '6',
            'RESGUARDO' => '1727299',
            'SERIE' => '1C4BJWEG7JL904538',
            'TIPO' => 'JEEP',
        ]);
        $this->createPadronItem('ME280A1', ['MARCA' => 'MARCA INACTIVA'], false);

        $response = $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=1');

        $response->assertOk()
            ->assertJsonPath('data.data.0.id', $workOrder->id)
            ->assertJsonPath('data.data.0.make', 'JEEP')
            ->assertJsonPath('data.data.0.line', 'LÍNEA CONSERVADA')
            ->assertJsonPath('data.data.0.model', '2018')
            ->assertJsonPath('data.data.0.cylinders', '6')
            ->assertJsonPath('data.data.0.inventory_number', '1727299')
            ->assertJsonPath('data.data.0.serial_number', '1C4BJWEG7JL904538')
            ->assertJsonPath('data.data.0.vehicle_type', 'JEEP')
            ->assertJsonPath('data.data.0.padron_match_status', 'matched');
    }

    public function test_padron_lookup_uses_a_plate_bound_query(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'bounded-padron-query'),
            'work_order_number' => 'OT-PADRON-BOUND',
            'license_plate' => 'BOUND-1',
        ]);
        $this->createPadronItem('BOUND-1', ['MARCA' => 'MARCA SELECTIVA']);

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'billing_catalog_items')) {
                $queries[] = $query;
            }
        });

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $workOrder->id)
            ->assertJsonPath('data.data.0.make', 'MARCA SELECTIVA');

        $padronQuery = collect($queries)->first(
            fn ($query): bool => str_contains(strtolower($query->sql), 'attributes')
                && in_array('BOUND-1', $query->bindings, true),
        );

        $this->assertNotNull($padronQuery);
    }

    public function test_numeric_plate_without_leading_zero_matches_the_padron_plate(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'numeric-plate-without-zero'),
            'work_order_number' => 'OT-PLACA-NUMERICA',
            'license_plate' => '12345',
        ]);
        $this->createPadronItem('012345', [
            'MARCA' => 'NISSAN',
            'LINEA' => 'VERSA',
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $workOrder->id)
            ->assertJsonPath('data.data.0.license_plate', '012345')
            ->assertJsonPath('data.data.0.make', 'NISSAN')
            ->assertJsonPath('data.data.0.line', 'VERSA')
            ->assertJsonPath('data.data.0.padron_match_status', 'matched_zero_prefix');

        $this->assertDatabaseHas('billing_work_orders', [
            'id' => $workOrder->id,
            'license_plate' => '12345',
        ]);

        $this->getJson('/api/billing/work-orders?search=012345&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $workOrder->id)
            ->assertJsonPath('data.data.0.license_plate', '012345');
    }

    public function test_work_order_list_leaves_conflicting_padron_values_unfilled(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'padron-conflict-test'),
            'work_order_number' => 'OT-PLACA-2',
            'license_plate' => 'CONFLICTE1',
        ]);
        $this->createPadronItem('CONFLICTE1', [
            'MARCA' => 'MARCA A',
            'LINEA' => 'LÍNEA COMÚN',
        ]);
        $this->createPadronItem('CONFLICTE1', [
            'MARCA' => 'MARCA B',
            'LINEA' => 'LÍNEA COMÚN',
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $workOrder->id)
            ->assertJsonPath('data.data.0.make', null)
            ->assertJsonPath('data.data.0.line', 'LÍNEA COMÚN')
            ->assertJsonPath('data.data.0.padron_match_status', 'ambiguous');
    }

    public function test_work_order_list_fills_missing_budget_fields_from_affectation_by_project_and_cost_center(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'affectation-project-match'),
            'work_order_number' => 'OT-AFECTA-1',
            'cost_center' => 'OFICINA DEL C SECRETARIO',
            'project' => '0107010109',
        ]);
        $this->createCatalogItem('AFECTA', [
            'CENTRO DE COSTO' => 'OFICINA DEL C. SECRETARIO',
            'TIPO CC' => 'GASTO OPERATIVO',
            'PROYECTO' => '107010109',
            'CUENTA 3551' => 'CUENTA-REPARACIONES',
            'CUENTA 3922' => 'CUENTA-VERIFICACIONES',
        ]);
        $this->createCatalogItem('AFECTA', [
            'CENTRO DE COSTO' => 'OTRO CENTRO DEL MISMO PROYECTO',
            'TIPO CC' => 'OTRO TIPO',
            'PROYECTO' => '107010109',
            'CUENTA 3551' => 'OTRA-CUENTA-REPARACIONES',
            'CUENTA 3922' => 'OTRA-CUENTA-VERIFICACIONES',
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $workOrder->id)
            ->assertJsonPath('data.data.0.project', '0107010109')
            ->assertJsonPath('data.data.0.cost_center', 'OFICINA DEL C SECRETARIO')
            ->assertJsonPath('data.data.0.cost_center_type', 'GASTO OPERATIVO')
            ->assertJsonPath('data.data.0.repair_budget', 'CUENTA-REPARACIONES')
            ->assertJsonPath('data.data.0.verification_budget', 'CUENTA-VERIFICACIONES');
    }

    public function test_work_order_list_does_not_choose_budget_accounts_from_ambiguous_project_matches(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'affectation-ambiguous-project'),
            'work_order_number' => 'OT-AFECTA-2',
            'cost_center' => 'CENTRO NO ENCONTRADO',
            'project' => '0107010101',
        ]);
        $this->createCatalogItem('AFECTA', [
            'CENTRO DE COSTO' => 'CENTRO A',
            'TIPO CC' => 'TIPO ÚNICO',
            'PROYECTO' => '107010101',
            'CUENTA 3551' => 'CUENTA-A-3551',
            'CUENTA 3922' => 'CUENTA-A-3922',
        ]);
        $this->createCatalogItem('AFECTA', [
            'CENTRO DE COSTO' => 'CENTRO B',
            'TIPO CC' => 'TIPO ÚNICO',
            'PROYECTO' => '107010101',
            'CUENTA 3551' => 'CUENTA-B-3551',
            'CUENTA 3922' => 'CUENTA-B-3922',
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $workOrder->id)
            ->assertJsonPath('data.data.0.cost_center_type', 'TIPO ÚNICO')
            ->assertJsonPath('data.data.0.repair_budget', null)
            ->assertJsonPath('data.data.0.verification_budget', null);
    }

    public function test_work_order_list_defaults_missing_cost_center_type_to_zero(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'cost-center-type-default'),
            'work_order_number' => 'OT-TIPO-CC-0',
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=10')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $workOrder->id,
                'cost_center_type' => '0',
            ]);
    }

    public function test_work_order_list_fills_holding_from_commercial_name_and_preserves_existing_values(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'holding-commercial-name'),
            'work_order_number' => 'OT-HOLDING-1',
            'vendor_name' => 'RAZON SOCIAL DISTINTA',
            'workshop_name' => 'Taller Comercial',
        ]);
        $existingHoldingWorkOrder = BillingWorkOrder::create([
            'source_row' => 3,
            'source_hash' => hash('sha256', 'holding-existing-value'),
            'work_order_number' => 'OT-HOLDING-2',
            'vendor_name' => 'Taller Comercial',
            'holding' => 'HOLDING CAPTURADO',
        ]);
        $this->createCatalogItem('T', [
            'NOMBRE DEL TALLER' => 'TALLER COMERCIAL',
            'HOLDING' => 'HOLDING DEL CATALOGO ',
        ]);

        $response = $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=10');

        $response->assertOk()
            ->assertJsonFragment([
                'id' => $workOrder->id,
                'holding' => 'HOLDING DEL CATALOGO ',
            ])
            ->assertJsonFragment([
                'id' => $existingHoldingWorkOrder->id,
                'holding' => 'HOLDING CAPTURADO',
            ]);
    }

    public function test_work_order_list_leaves_holding_empty_for_ambiguous_commercial_name_matches(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'holding-ambiguous-commercial-name'),
            'work_order_number' => 'OT-HOLDING-AMBIGUOUS',
            'vendor_name' => 'Taller con conflicto',
        ]);
        $this->createCatalogItem('T', [
            'NOMBRE DEL TALLER' => 'Taller con conflicto',
            'HOLDING' => 'HOLDING A',
        ]);
        $this->createCatalogItem('T', [
            'NOMBRE DEL TALLER' => 'TALLER CON CONFLICTO',
            'HOLDING' => 'HOLDING B',
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?per_page=10')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $workOrder->id,
                'holding' => null,
            ]);
    }

    public function test_pending_work_orders_exclude_captured_offices_and_support_carousel_navigation(): void
    {
        $user = $this->userWithBillingPermissions(['billing.view']);
        $firstPending = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'pending-first'),
            'work_order_number' => 'OT-PENDING-1',
        ]);
        $captured = BillingWorkOrder::create([
            'source_row' => 3,
            'source_hash' => hash('sha256', 'pending-captured'),
            'work_order_number' => 'OT-PENDING-2',
        ]);
        BillingRecord::create([
            'work_order_id' => $captured->id,
            'office_sequence' => '8532',
        ]);
        $existingRecordPending = BillingWorkOrder::create([
            'source_row' => 4,
            'source_hash' => hash('sha256', 'pending-existing-record'),
            'work_order_number' => 'OT-PENDING-3',
        ]);
        BillingRecord::create([
            'work_order_id' => $existingRecordPending->id,
            'office_sequence' => '',
        ]);
        $lastPending = BillingWorkOrder::create([
            'source_row' => 5,
            'source_hash' => hash('sha256', 'pending-last'),
            'work_order_number' => 'OT-PENDING-4',
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/work-orders?pending_only=1&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $firstPending->id);

        $this->getJson("/api/billing/work-orders?pending_only=1&after_id={$firstPending->id}&direction=next&per_page=1")
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $existingRecordPending->id);

        $this->getJson("/api/billing/work-orders?pending_only=1&after_id={$existingRecordPending->id}&direction=next&per_page=1")
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $lastPending->id);

        $this->getJson("/api/billing/work-orders?pending_only=1&after_id={$lastPending->id}&direction=next&per_page=1")
            ->assertOk()
            ->assertJsonPath('data.data', []);
    }

    public function test_office_number_is_required_for_record_capture(): void
    {
        $user = $this->userWithBillingPermissions(['billing.records.manage']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'office-required-test'),
            'work_order_number' => 'OT-OFFICIO-REQUIRED',
        ]);

        $this->actingAs($user)
            ->putJson("/api/billing/work-orders/{$workOrder->id}/record", [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.office_sequence.0', 'Captura el número de OFICIO para continuar.');

        $this->assertDatabaseMissing('billing_records', ['work_order_id' => $workOrder->id]);
    }

    public function test_captured_office_number_cannot_be_replaced(): void
    {
        $user = $this->userWithBillingPermissions(['billing.records.manage']);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'office-once-test'),
            'work_order_number' => 'OT-OFFICIO-ONCE',
        ]);
        BillingRecord::create([
            'work_order_id' => $workOrder->id,
            'office_sequence' => '8532',
        ]);

        $this->actingAs($user)
            ->putJson("/api/billing/work-orders/{$workOrder->id}/record", [
                'office_sequence' => '9999',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.office_sequence.0', 'Este registro ya tiene un OFICIO capturado.');

        $this->assertDatabaseHas('billing_records', [
            'work_order_id' => $workOrder->id,
            'office_sequence' => '8532',
        ]);
    }

    public function test_development_process_list_includes_a_worker_for_billing_imports(): void
    {
        Artisan::call('dev:list', ['--json' => true]);
        $processes = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $billingWorker = collect($processes)->firstWhere('name', 'billing-imports');

        $this->assertNotNull($billingWorker);
        $this->assertSame(
            'php artisan queue:listen billing --queue='.escapeshellarg(
                (string) config('queue.connections.billing.queue'),
            ).' --tries=2 --timeout=900',
            $billingWorker['command'],
        );
    }

    public function test_authorized_user_can_preview_ot_sheet_without_importing_rows(): void
    {
        Storage::fake('local');
        $user = $this->userWithBillingPermissions();

        $response = $this->actingAs($user)
            ->postJson('/api/billing/imports/preview', [
                'file' => $this->workbookUpload(self::OT_HEADERS, [
                    '2026/14133', '2026-01-05', '2026/14133', '420019', '2026/15101',
                    '2026-01-04', 'ME280A1', 'JEEP', 'WRANGLER', '2018', '6', '619111',
                    'TALLER DEMO', 'CENTRO DE CONTROL', '100.00', '0.00', '100.00', '1',
                    'TALLER DEMO', 'HOLDING DEMO', 'CORRECTIVO', 'LLANTAS', '1727299',
                    '1C4BJWEG7JL904538', 'JEEP', '', '100.00', '0.00', '100.00',
                    '0.00', '0.00', '0.00', '107010101', '107010101',
                ]),
            ]);

        $response->assertOk()
            ->assertJsonPath('data.headers', self::OT_HEADERS)
            ->assertJsonPath('data.layout', 'complete_workbook')
            ->assertJsonPath('data.rows_detected', 1)
            ->assertJsonPath('data.status', 'preview');
    }

    public function test_authorized_user_can_preview_and_import_compact_ot_matrix_without_catalog_sheets(): void
    {
        Storage::fake('local');
        Queue::fake([ImportBillingWorkbook::class]);
        $user = $this->userWithBillingPermissions();
        $otDate = Date::PHPToExcel(new \DateTimeImmutable('2026-07-28'));
        $rdcDate = Date::PHPToExcel(new \DateTimeImmutable('2026-07-29'));
        $rows = [
            $this->matrixRow([
                'RDC' => '2026/15101',
                'FECHA RDC' => $rdcDate,
                'REPARACION' => 'SUSPENSION DELANTERA',
                'FECHA OT' => $otDate,
                'OT' => '2026/11127',
                'SOLICITUD' => 415205.0,
                'PLACA' => 'ABC123',
                'IMPORTE' => '1250',
                'VERIFICACION' => '100',
                'TOTAL' => '1350',
                'CENTRO DE COSTO' => 'CENTRO DEMO',
                'PROYECTO' => 107010101.0,
                'TALLER' => 'TALLER DEMO',
            ]),
            $this->matrixRow([
                'TOTAL' => '1350',
            ]),
            array_fill(0, count(self::MATRIX_HEADERS), null),
            array_fill(0, count(self::MATRIX_HEADERS), null),
            $this->matrixRow([
                'RDC' => '2026/15102',
                'FECHA RDC' => $rdcDate,
                'REPARACION' => 'FRENOS',
                'FECHA OT' => $otDate,
                'OT' => '2026/11128',
                'SOLICITUD' => 415206.0,
                'PLACA' => 'DEF456',
                'IMPORTE' => '800',
                'VERIFICACION' => '50',
                'TOTAL' => '850',
                'CENTRO DE COSTO' => 'CENTRO DEMO',
                'PROYECTO' => 107010102.0,
                'TALLER' => 'TALLER DEMO',
            ]),
            $this->matrixRow([
                'RDC' => '2026/15103',
                'FECHA RDC' => $rdcDate,
                'REPARACION' => 'SISTEMA ELECTRICO',
                'FECHA OT' => $otDate,
                'OT' => '2026/11129',
                'SOLICITUD' => 415207.0,
                'PLACA' => 'GHI789',
                'IMPORTE' => '900',
                'VERIFICACION' => '0',
                'TOTAL' => '900',
                'CENTRO DE COSTO' => 'CENTRO DEMO',
                'PROYECTO' => 107010103.0,
                'TALLER' => 'TALLER DEMO',
            ]),
        ];

        $preview = $this->actingAs($user)->postJson('/api/billing/imports/preview', [
            'file' => $this->matrixWorkbookUpload(self::MATRIX_HEADERS, $rows),
        ]);

        $preview->assertOk()
            ->assertJsonPath('data.layout', 'matrix_ot')
            ->assertJsonPath('data.rows_detected', 3)
            ->assertJsonPath('data.last_source_row', 7);
        $importId = $preview->json('data.import_id');

        $this->postJson("/api/billing/imports/{$importId}/confirm")
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued');
        Queue::assertPushedOn('billing-imports', ImportBillingWorkbook::class);

        (new ImportBillingWorkbook($importId))->handle(app(BillingImportService::class));

        $import = BillingImport::query()->findOrFail($importId);
        $this->assertSame('completed', $import->status);
        $this->assertSame('matrix_ot', $import->strategy);
        $this->assertSame(3, $import->processed_rows);
        $this->assertSame(3, $import->imported_rows);
        $this->assertSame(0, $import->error_rows);
        $this->assertDatabaseCount('billing_catalog_items', 0);
        $this->assertDatabaseCount('billing_work_orders', 3);
        $this->assertDatabaseHas('billing_work_orders', [
            'import_id' => $importId,
            'source_number' => '2026/11127',
            'work_order_number' => '2026/11127',
            'request_number' => '415205',
            'rdc_date' => '2026-07-29',
            'ot_date' => '2026-07-28',
            'license_plate' => 'ABC123',
            'repair_detail' => 'SUSPENSION DELANTERA',
            'repair_type' => null,
            'cost_center' => 'CENTRO DEMO',
            'project' => '107010101',
            'vendor_name' => 'TALLER DEMO',
            'workshop_name' => 'TALLER DEMO',
        ]);

        $secondPreview = $this->postJson('/api/billing/imports/preview', [
            'file' => $this->matrixWorkbookUpload(self::MATRIX_HEADERS, $rows),
        ]);
        $secondImportId = $secondPreview->json('data.import_id');
        $this->postJson("/api/billing/imports/{$secondImportId}/confirm")->assertStatus(202);
        (new ImportBillingWorkbook($secondImportId))->handle(app(BillingImportService::class));

        $secondImport = BillingImport::query()->findOrFail($secondImportId);
        $this->assertSame(0, $secondImport->imported_rows);
        $this->assertSame(3, $secondImport->skipped_rows);
        $this->assertDatabaseCount('billing_work_orders', 3);
    }

    public function test_preview_rejects_compact_ot_matrix_when_a_required_header_is_missing(): void
    {
        Storage::fake('local');
        $headers = self::MATRIX_HEADERS;
        $totalColumn = array_search('TOTAL', $headers, true);
        array_splice($headers, $totalColumn, 1);
        $row = $this->matrixRow(['OT' => '2026/11127']);
        array_splice($row, $totalColumn, 1);

        $response = $this->actingAs($this->userWithBillingPermissions())
            ->postJson('/api/billing/imports/preview', [
                'file' => $this->matrixWorkbookUpload($headers, [$row]),
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('file')
            ->assertJsonPath('errors.file.0', 'La matriz de OT no incluye el encabezado obligatorio TOTAL.');
    }

    public function test_preview_rejects_workbooks_without_the_ot_sheet(): void
    {
        Storage::fake('local');
        $user = $this->userWithBillingPermissions();

        $response = $this->actingAs($user)
            ->postJson('/api/billing/imports/preview', [
                'file' => $this->workbookUpload(self::OT_HEADERS, [], 'Datos'),
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_catalog_command_imports_only_catalogs_and_skips_identical_rows(): void
    {
        Storage::fake('local');
        $upload = $this->workbookUpload(self::OT_HEADERS, [], 'OT', [
            'CC' => [
                ['CLAVE', 'NOMBRE', 'REGION', 'RESPONSABLE', 'CORREO', 'EXTENSION'],
                ['001', 'Centro Demo', 'Valle', 'Responsable Demo', 'demo@example.test', '123'],
            ],
        ]);
        $temporaryFile = tempnam(sys_get_temp_dir(), 'covaf-catalogs-');
        $sourcePath = $temporaryFile.'.xlsx';

        try {
            $this->assertNotFalse(copy($upload->getPathname(), $sourcePath));

            $this->artisan('billing:import-catalogs', ['file' => $sourcePath])
                ->assertExitCode(0);

            $this->assertDatabaseHas('billing_catalog_items', [
                'catalog_key' => 'CC',
                'label' => '001',
            ]);
            $this->assertDatabaseCount('billing_work_orders', 0);
            $firstImport = BillingImport::query()->firstOrFail();
            $this->assertSame('completed', $firstImport->status);
            $this->assertSame('catalogs_only', $firstImport->strategy);
            $this->assertSame(1, $firstImport->imported_rows);

            $this->artisan('billing:import-catalogs', ['file' => $sourcePath])
                ->assertExitCode(0);

            $this->assertDatabaseCount('billing_catalog_items', 1);
            $this->assertDatabaseCount('billing_work_orders', 0);
            $secondImport = BillingImport::query()->latest('id')->firstOrFail();
            $this->assertSame(1, $secondImport->skipped_rows);
            $this->assertSame(0, $secondImport->imported_rows);
        } finally {
            if (is_file($sourcePath)) {
                unlink($sourcePath);
            }
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
    }

    public function test_catalog_command_fails_without_creating_an_import_for_a_missing_file(): void
    {
        $this->artisan('billing:import-catalogs', [
            'file' => sys_get_temp_dir().DIRECTORY_SEPARATOR.'missing-billing-catalogs.xlsx',
        ])->assertExitCode(1);

        $this->assertDatabaseCount('billing_imports', 0);
        $this->assertDatabaseCount('billing_catalog_items', 0);
    }

    public function test_confirmed_import_persists_rows_and_skips_identical_reimports(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = $this->userWithBillingPermissions();
        $catalogRows = [
            'CC' => [
                ['CLAVE', 'NOMBRE', 'REGION', 'RESPONSABLE', 'CORREO', 'EXTENSION'],
                ['001', 'Centro Demo', 'Valle', 'Responsable Demo', 'demo@example.test', '123'],
            ],
        ];
        $workOrderRow = [
            '2026/14133', '2026-01-05', '2026/14133', '420019', '2026/15101',
            '2026-01-04', 'ME280A1', 'JEEP', 'WRANGLER', '2018', '6', '619111',
            'TALLER DEMO', 'CENTRO DE CONTROL', '100.00', '0.00', '100.00', '1',
            'TALLER DEMO', 'HOLDING DEMO', 'CORRECTIVO', 'LLANTAS', '1727299',
            '1C4BJWEG7JL904538', 'JEEP', '', '100.00', '0.00', '100.00',
            '0.00', '0.00', '0.00', '107010101', '107010101',
        ];

        $preview = $this->actingAs($user)->postJson('/api/billing/imports/preview', [
            'file' => $this->workbookUpload(self::OT_HEADERS, $workOrderRow, 'OT', $catalogRows),
        ]);
        $preview->assertOk()->assertJsonPath('data.rows_detected', 1);
        $importId = $preview->json('data.import_id');

        $this->postJson("/api/billing/imports/{$importId}/confirm")
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued');
        Queue::assertPushedOn('billing-imports', ImportBillingWorkbook::class);

        (new ImportBillingWorkbook($importId))->handle(app(BillingImportService::class));
        $import = BillingImport::query()->findOrFail($importId);
        $this->assertSame('completed', $import->status);
        $this->assertSame(1, $import->processed_rows);
        $this->assertSame(1, $import->imported_rows);
        $this->assertSame(0, $import->error_rows);
        $this->assertDatabaseHas('billing_work_orders', [
            'import_id' => $importId,
            'work_order_number' => '2026/14133',
            'repair_amount' => '100',
        ]);
        $catalog = $import->catalogItems()->where('catalog_key', 'CC')->firstOrFail();
        $this->assertSame('Centro Demo', $catalog->attributes['NOMBRE']);

        $secondPreview = $this->postJson('/api/billing/imports/preview', [
            'file' => $this->workbookUpload(self::OT_HEADERS, $workOrderRow, 'OT', $catalogRows),
        ]);
        $secondImportId = $secondPreview->json('data.import_id');
        $this->postJson("/api/billing/imports/{$secondImportId}/confirm")->assertStatus(202);
        (new ImportBillingWorkbook($secondImportId))->handle(app(BillingImportService::class));

        $secondImport = BillingImport::query()->findOrFail($secondImportId);
        $this->assertSame(0, $secondImport->imported_rows);
        $this->assertSame(1, $secondImport->skipped_rows);
        $this->assertSame(1, BillingWorkOrder::query()->where('work_order_number', '2026/14133')->count());
        $this->assertDatabaseCount('billing_catalog_items', 1);
    }

    public function test_office_generation_without_workbook_template_keeps_each_pdf_version_private(): void
    {
        Storage::fake('local');
        $user = $this->userWithBillingPermissions([
            'billing.view',
            'billing.import',
            'billing.documents.view',
            'billing.documents.generate',
        ]);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'document-test'),
            'work_order_number' => 'OT-123',
            'request_number' => 'SOL-456',
            'license_plate' => 'ABC123',
            'repair_type' => 'CORRECTIVO',
            'cost_center' => 'CENTRO DE CONTROL',
            'vendor_name' => 'TALLER DEMO',
            'repair_amount' => '100.00',
            'verification_amount' => '0.00',
            'total_amount' => '100.00',
        ]);
        $record = BillingRecord::create([
            'work_order_id' => $workOrder->id,
            'created_by' => $user->id,
            'office_sequence' => '8532',
            'invoice_number' => 'FAC-789',
            'applicant' => 'Solicitante de prueba',
        ]);
        $secondWorkOrder = BillingWorkOrder::create([
            'source_row' => 3,
            'source_hash' => hash('sha256', 'document-test-second-record'),
            'work_order_number' => 'OT-456',
            'license_plate' => 'XYZ789',
            'repair_type' => 'PREVENTIVO',
            'cost_center' => 'DIRECCIÓN DE SERVICIOS',
            'vendor_name' => 'TALLER DOS',
            'repair_amount' => '250.00',
            'verification_amount' => '0.00',
            'total_amount' => '250.00',
        ]);
        $secondRecord = BillingRecord::create([
            'work_order_id' => $secondWorkOrder->id,
            'created_by' => $user->id,
            'office_sequence' => '8532',
            'invoice_number' => 'FAC-790',
        ]);

        $firstResponse = $this->actingAs($user)->postJson('/api/billing/documents', [
            'document_type' => 'oficio',
            'billing_record_ids' => [$record->id, $secondRecord->id],
        ]);
        $firstResponse->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.office_sequence', '8532')
            ->assertJsonPath('data.settings.office_number', '20603000030000L/DSGAL/8532/'.now()->year)
            ->assertJsonPath('data.settings.record_count', 2)
            ->assertJsonPath('data.template_import_id', null);

        $firstDocumentResponse = $firstResponse->json('data');
        $this->assertArrayNotHasKey('pdf_path', $firstDocumentResponse);
        $firstDocument = BillingDocument::query()->findOrFail($firstDocumentResponse['id']);
        $officeGenerationLog = AuditLog::query()
            ->where('action', 'billing.document.generated')
            ->where('auditable_type', BillingDocument::class)
            ->where('auditable_id', $firstDocument->id)
            ->firstOrFail();
        $this->assertSame('oficio', $officeGenerationLog->new_values['document_type']);
        Storage::disk('local')->assertExists($firstDocument->pdf_path);
        $pdfContents = Storage::disk('local')->get($firstDocument->pdf_path);
        $this->assertStringStartsWith('%PDF', $pdfContents);
        preg_match_all('/\/Type\s*\/Page\b/', $pdfContents, $pdfPages);
        $this->assertCount(2, $pdfPages[0]);

        $secondResponse = $this->postJson('/api/billing/documents', [
            'document_type' => 'oficio',
            'billing_record_ids' => [$record->id, $secondRecord->id],
        ]);
        $secondResponse->assertCreated()->assertJsonPath('data.version', 2);

        $requestResponse = $this->postJson('/api/billing/documents', [
            'document_type' => 'solicitud',
            'billing_record_ids' => [$record->id],
            'elaboration_date' => '2026-12-29',
            'invoice_number' => 'FAC-SOL-456',
            'invoice_date' => '2026-12-28',
            'applicant' => 'Solicitante capturado',
            'manual_odometer' => '125000',
        ]);
        $requestResponse->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.template_import_id', null);
        $requestDocument = BillingDocument::query()->findOrFail($requestResponse->json('data.id'));
        $requestGenerationLog = AuditLog::query()
            ->where('action', 'billing.document.generated')
            ->where('auditable_type', BillingDocument::class)
            ->where('auditable_id', $requestDocument->id)
            ->firstOrFail();
        $this->assertSame('solicitud', $requestGenerationLog->new_values['document_type']);
        Storage::disk('local')->assertExists($requestDocument->pdf_path);
        $this->assertDatabaseHas('billing_records', [
            'id' => $record->id,
            'elaboration_date' => '2026-12-29',
            'invoice_number' => 'FAC-SOL-456',
            'invoice_date' => '2026-12-28',
            'applicant' => 'Solicitante capturado',
            'manual_odometer' => '125000',
        ]);

        $this->get('/api/billing/documents/'.$firstDocumentResponse['id'].'/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_downloading_office_and_request_pdfs_records_type_specific_audit_logs(): void
    {
        Storage::fake('local');
        $user = $this->userWithBillingPermissions(['billing.documents.view']);

        foreach (['oficio', 'solicitud'] as $documentType) {
            $path = "facturacion/documentos/{$documentType}/audit-test.pdf";
            Storage::disk('local')->put($path, '%PDF-1.4 test');
            $document = BillingDocument::create([
                'generated_by' => $user->id,
                'document_type' => $documentType,
                'office_sequence' => '8532',
                'document_year' => 2026,
                'version' => 1,
                'status' => 'generated',
                'pdf_path' => $path,
                'settings' => [],
            ]);

            $this->actingAs($user)
                ->get("/api/billing/documents/{$document->id}/download")
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');

            $downloadLog = AuditLog::query()
                ->where('action', 'billing.document.downloaded')
                ->where('auditable_type', BillingDocument::class)
                ->where('auditable_id', $document->id)
                ->firstOrFail();
            $this->assertSame($documentType, $downloadLog->new_values['document_type']);
        }
    }

    public function test_user_can_create_retrieve_and_save_an_owned_office_draft(): void
    {
        $unprivilegedUser = User::factory()->create(['active' => true]);
        $this->actingAs($unprivilegedUser)
            ->postJson('/api/billing/documents/drafts', ['billing_record_ids' => [1]])
            ->assertForbidden();

        $user = $this->userWithBillingPermissions([
            'billing.documents.view',
            'billing.documents.generate',
        ]);
        $record = $this->createEditorBillingRecord('draft-create', 'TALLER DEMO', 'CENTRO DEMO');

        $createResponse = $this->actingAs($user)->postJson('/api/billing/documents/drafts', [
            'billing_record_ids' => [$record->id],
        ]);
        $createResponse->assertCreated()
            ->assertJsonPath('data.content.schema_version', 1);
        $this->assertSame(['id', 'content'], array_keys($createResponse->json('data')));
        $draftId = $createResponse->json('data.id');
        $content = $createResponse->json('data.content');
        $this->assertSame('image', $content['elements'][0]['type']);
        $this->assertDatabaseHas('billing_document_draft_records', [
            'billing_document_draft_id' => $draftId,
            'billing_record_id' => $record->id,
        ]);

        $this->actingAs($user)
            ->getJson('/api/billing/documents/drafts')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.id', $draftId)
            ->assertJsonMissingPath('data.data.0.content');

        $otherUser = User::factory()->create(['active' => true]);
        $otherUser->roles()->attach($user->roles()->firstOrFail());
        $this->actingAs($otherUser)
            ->getJson('/api/billing/documents/drafts')
            ->assertOk()
            ->assertJsonPath('data.total', 0);

        $this->actingAs($otherUser)
            ->getJson("/api/billing/documents/drafts/{$draftId}")
            ->assertNotFound();

        $content['elements'][7]['content'] = 'Texto editado y guardado.';
        $this->actingAs($user)
            ->putJson("/api/billing/documents/drafts/{$draftId}", ['content' => $content])
            ->assertOk()
            ->assertJsonPath('data.content.elements.7.content', 'Texto editado y guardado.');

        $this->actingAs($user)
            ->getJson("/api/billing/documents/drafts/{$draftId}")
            ->assertOk()
            ->assertJsonPath('data.content.elements.7.content', 'Texto editado y guardado.');
        $this->assertSame($content, BillingDocumentDraft::query()->findOrFail($draftId)->content);
    }

    public function test_office_draft_rejects_html_and_out_of_bounds_elements(): void
    {
        $user = $this->userWithBillingPermissions(['billing.documents.generate']);
        $record = $this->createEditorBillingRecord('draft-validation', 'TALLER DEMO', 'CENTRO DEMO');
        $draftId = $this->actingAs($user)
            ->postJson('/api/billing/documents/drafts', ['billing_record_ids' => [$record->id]])
            ->assertCreated()
            ->json('data.id');
        $draft = BillingDocumentDraft::query()->findOrFail($draftId);
        $content = $draft->content;
        $content['schema_version'] = 2;

        $this->actingAs($user)
            ->putJson("/api/billing/documents/drafts/{$draftId}", ['content' => $content])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('schema_version');

        $content = $draft->content;
        $content['elements'][7]['content'] = '<script>alert(1)</script>';

        $this->actingAs($user)
            ->putJson("/api/billing/documents/drafts/{$draftId}", ['content' => $content])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('elements.7.content');

        $content = $draft->content;
        $content['elements'][7]['x'] = 214;

        $this->actingAs($user)
            ->putJson("/api/billing/documents/drafts/{$draftId}", ['content' => $content])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('elements.7');

        $this->assertSame($draft->content, $draft->fresh()->content);
    }

    public function test_office_draft_rejects_malformed_element_lists_with_validation_errors(): void
    {
        $user = $this->userWithBillingPermissions(['billing.documents.generate']);
        $record = $this->createEditorBillingRecord('draft-malformed', 'TALLER DEMO', 'CENTRO DEMO');
        $draftId = $this->actingAs($user)
            ->postJson('/api/billing/documents/drafts', ['billing_record_ids' => [$record->id]])
            ->assertCreated()
            ->json('data.id');
        $draft = BillingDocumentDraft::query()->findOrFail($draftId);
        $content = $draft->content;
        $content['elements'] = 'invalid';

        $this->putJson("/api/billing/documents/drafts/{$draftId}", ['content' => $content])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('elements');

        $this->assertSame($draft->content, $draft->fresh()->content);
    }

    public function test_office_draft_accepts_detail_tables_with_more_than_one_hundred_rows(): void
    {
        $user = $this->userWithBillingPermissions(['billing.documents.generate']);
        $records = collect(range(1, 51))
            ->map(fn (int $index): BillingRecord => $this->createEditorBillingRecord(
                "draft-large-{$index}",
                'TALLER ÚNICO',
                "CENTRO {$index}",
            ));

        $response = $this->actingAs($user)->postJson('/api/billing/documents/drafts', [
            'billing_record_ids' => $records->pluck('id')->all(),
        ]);

        $response->assertCreated();
        $detailTable = collect($response->json('data.content.elements'))
            ->firstWhere('id', 'detail-table');
        $this->assertCount(103, $detailTable['rows']);
    }

    public function test_office_draft_matches_holding_summary_and_compact_office_detail_layout(): void
    {
        $user = $this->userWithBillingPermissions(['billing.documents.generate']);
        $records = collect(range(1, 5))
            ->map(function (int $index): BillingRecord {
                $record = $this->createEditorBillingRecord(
                    "draft-holding-{$index}",
                    'TALLER MECÁNICO',
                    'SUBDIRECCIÓN OPERATIVA REGIONAL VALLE DE BRAVO',
                );
                $record->workOrder->update(['holding' => 'QUINTANA REYES PAULINA GABRIEL']);

                return $record;
            });

        $response = $this->actingAs($user)->postJson('/api/billing/documents/drafts', [
            'billing_record_ids' => $records->pluck('id')->all(),
        ]);

        $response->assertCreated();
        $elements = collect($response->json('data.content.elements'));
        $summaryTable = $elements->firstWhere('id', 'vendor-summary');
        $detailTable = $elements->firstWhere('id', 'detail-table');
        $annualSlogan = $elements->firstWhere('id', 'annual-slogan');
        $officialArea = $elements->firstWhere('id', 'official-area');
        $frontOfficeNumber = $elements->firstWhere('id', 'office-number');
        $date = $elements->firstWhere('id', 'date');
        $signoff = $elements->firstWhere('id', 'signoff');
        $signatureName = $elements->firstWhere('id', 'signature-name');
        $signatureRole = $elements->firstWhere('id', 'signature-role');
        $ccLines = $elements->firstWhere('id', 'cc-lines');
        $frontSequence = $elements->firstWhere('id', 'front-sequence');
        $frontFooter = $elements->firstWhere('id', 'front-footer');
        $frontBottomOrnament = $elements->firstWhere('id', 'front-bottom-ornament');
        $officeNumber = $elements->firstWhere('id', 'detail-office-number');
        $holding = $elements->firstWhere('id', 'detail-holding');
        $defaultImages = $elements
            ->filter(fn (array $element): bool => $element['type'] === 'image'
                && in_array($element['asset'], ['oficio-watermark.png', 'adorno2.png'], true))
            ->map(fn (array $element): array => [$element['id'], $element['page'], $element['asset']])
            ->values()
            ->all();

        $this->assertSame(
            ['Cantidad de Facturas', 'Razón Social', 'Importe', 'Importe'],
            array_column($summaryTable['columns'], 'label'),
        );
        $this->assertSame([
            ['detail-watermark', 2, 'oficio-watermark.png'],
            ['detail-bottom-ornament', 2, 'adorno2.png'],
            ['front-watermark', 1, 'oficio-watermark.png'],
            ['front-bottom-ornament', 1, 'adorno2.png'],
        ], $defaultImages);
        $this->assertSame('Importe', $summaryTable['columns'][2]['header_group']);
        $this->assertSame('Importe', $summaryTable['columns'][3]['header_group']);
        $this->assertSame('"2026. Año del Humanismo Mexicano en el Estado de México".', $annualSlogan['content']);
        $this->assertSame('center', $annualSlogan['style']['align']);
        $this->assertSame(
            'Oficialía Mayor'.PHP_EOL.'Dirección de Servicios Generales'.PHP_EOL.'y Apoyo Logístico',
            $officialArea['content'],
        );
        $this->assertSame('right', $officialArea['style']['align']);
        $this->assertSame('20603000030000L/DSGAL/ 8532/'.now()->year, $frontOfficeNumber['content']);
        $this->assertSame('right', $frontOfficeNumber['style']['align']);
        $this->assertSame('Toluca de Lerdo México a 29 de diciembre de 2026', $date['content']);
        $this->assertSame('right', $date['style']['align']);
        $this->assertSame('ATENTAMENTE', $signoff['content']);
        $this->assertSame('left', $signoff['style']['align']);
        $this->assertSame('Courier New', $signoff['style']['font_family']);
        $this->assertSame(14, $signoff['x']);
        $this->assertSame('JORGE F. FUENTES ZEPEDA', $signatureName['content']);
        $this->assertSame(14, $signatureName['x']);
        $this->assertSame(
            'DIRECTOR DE SERVICIOS GENERALES'.PHP_EOL.'Y APOYO LOGÍSTICO',
            $signatureRole['content'],
        );
        $this->assertSame(14, $signatureRole['x']);
        $this->assertSame(
            'C.c.p.- C. José Concepción Delgado Dávila.- Jefe del Departamento de Contabilidad.'
                .PHP_EOL.'Archivo/Minutario'
                .PHP_EOL.'JFFZ/GARH/BRLP/TMG/lfm*',
            $ccLines['content'],
        );
        $this->assertSame(14, $ccLines['x']);
        $this->assertSame(187, $ccLines['width']);
        $this->assertSame('', $frontSequence['content']);
        $this->assertSame(
            'Calle 28 de Octubre s/n, Esq. Paseo Fidel Velázquez, Col. Vértice. C.P. 50150, Toluca, Estado de México.'
                .PHP_EOL.'Tel.: 722 279 6200 Ext. 4069.',
            $frontFooter['content'],
        );
        $this->assertSame(14, $frontBottomOrnament['x']);
        $this->assertSame(187, $frontBottomOrnament['width']);
        $this->assertCount(1, $summaryTable['rows']);
        $this->assertSame(
            [
                '5',
                'QUINTANA REYES PAULINA GABRIEL',
                '$ 625.00',
                '(SEISCIENTOS VEINTICINCO PESOS 00/100 M.N.)',
            ],
            $summaryTable['rows'][0]['cells'],
        );
        $this->assertSame('8532', $officeNumber['content']);
        $this->assertSame('QUINTANA REYES PAULINA GABRIEL', $holding['content']);
        $this->assertLessThan(80, $detailTable['height']);
        $this->assertSame('', $detailTable['rows'][1]['cells'][0]);
        $this->assertSame('', $detailTable['rows'][1]['cells'][1]);
        $this->assertSame('Total SUBDIRECCIÓN OPERATIVA REGIONAL VALLE DE BRAVO', $detailTable['rows'][5]['cells'][0]);
        $this->assertSame('Total general', $detailTable['rows'][6]['cells'][0]);
    }

    public function test_office_editor_merges_subtotal_and_general_total_labels_before_amount(): void
    {
        $user = $this->userWithBillingPermissions(['billing.documents.generate']);
        $record = $this->createEditorBillingRecord(
            'draft-total-row',
            'TALLER DEMO',
            'DIRECCION GENERAL DE PREVENCION Y REINSERCION SOCIAL',
        );
        $content = $this->actingAs($user)
            ->postJson('/api/billing/documents/drafts', ['billing_record_ids' => [$record->id]])
            ->assertCreated()
            ->json('data.content');
        $assets = array_fill_keys(
            ['escudos.png', 'adorno1.png', 'adorno2.png', 'oficio-watermark.png'],
            'data:image/png;base64,AA==',
        );
        $html = view('billing.documents.editor', [
            'document' => $content,
            'assets' => $assets,
            'stylesheetDataUri' => app(BillingPdfStylesheetManager::class)->dataUri('editor'),
        ])->render();
        preg_match('/<tr class="subtotal">(.*?)<\/tr>/s', $html, $subtotalRow);
        preg_match('/<tr class="general-total">(.*?)<\/tr>/s', $html, $totalRow);

        $this->assertCount(2, $subtotalRow);
        $this->assertStringContainsString('colspan="6"', $subtotalRow[1]);
        $this->assertStringContainsString(
            'Total DIRECCION GENERAL DE PREVENCION Y REINSERCION SOCIAL',
            $subtotalRow[1],
        );
        $this->assertSame(3, preg_match_all('/<td\b/', $subtotalRow[1]));
        $this->assertCount(2, $totalRow);
        $this->assertStringContainsString('colspan="6"', $totalRow[1]);
        $this->assertStringContainsString('Total general', $totalRow[1]);
        $this->assertSame(3, preg_match_all('/<td\b/', $totalRow[1]));
    }

    public function test_office_draft_publishes_two_landscape_letter_pages(): void
    {
        Storage::fake('local');
        $user = $this->userWithBillingPermissions([
            'billing.documents.view',
            'billing.documents.generate',
        ]);
        $record = $this->createEditorBillingRecord('draft-landscape', 'TALLER DEMO', 'CENTRO DEMO');
        $draftId = $this->actingAs($user)
            ->postJson('/api/billing/documents/drafts', ['billing_record_ids' => [$record->id]])
            ->assertCreated()
            ->json('data.id');
        $content = [
            'schema_version' => 1,
            'page' => [
                'width_mm' => 279.4,
                'height_mm' => 215.9,
                'orientation' => 'landscape',
                'margins' => ['top' => 10, 'right' => 14, 'bottom' => 14, 'left' => 14],
            ],
            'elements' => [
                [
                    'id' => 'landscape-front',
                    'type' => 'text',
                    'page' => 1,
                    'x' => 10,
                    'y' => 10,
                    'width' => 150,
                    'height' => 12,
                    'content' => 'OFICIO HORIZONTAL',
                    'style' => [
                        'font_family' => 'Arial',
                        'font_size_pt' => 11,
                        'color' => '#111111',
                        'bold' => false,
                        'italic' => false,
                        'underline' => false,
                        'align' => 'left',
                        'line_height' => 1.15,
                        'letter_spacing_pt' => 0,
                    ],
                ],
                [
                    'id' => 'landscape-back',
                    'type' => 'text',
                    'page' => 2,
                    'x' => 10,
                    'y' => 10,
                    'width' => 150,
                    'height' => 12,
                    'content' => 'DETALLE HORIZONTAL',
                    'style' => [
                        'font_family' => 'Arial',
                        'font_size_pt' => 11,
                        'color' => '#111111',
                        'bold' => false,
                        'italic' => false,
                        'underline' => false,
                        'align' => 'left',
                        'line_height' => 1.15,
                        'letter_spacing_pt' => 0,
                    ],
                ],
            ],
        ];
        $this->putJson("/api/billing/documents/drafts/{$draftId}", ['content' => $content])
            ->assertOk()
            ->assertJsonPath('data.content.page.orientation', 'landscape');

        $publishResponse = $this->postJson("/api/billing/documents/drafts/{$draftId}/publish");
        $publishResponse->assertCreated();
        $document = BillingDocument::query()->findOrFail($publishResponse->json('data.id'));
        $pdfContents = Storage::disk('local')->get($document->pdf_path);
        preg_match_all('/\\/Type\\s*\\/Page\\b/', $pdfContents, $pdfPages);
        preg_match(
            '/\\/MediaBox\\s*\\[\\s*0(?:\\.0+)?\\s+0(?:\\.0+)?\\s+792(?:\\.0+)?\\s+612(?:\\.0+)?\\s*\\]/',
            $pdfContents,
            $pageSize,
        );

        $this->assertCount(2, $pdfPages[0]);
        $this->assertNotEmpty($pageSize);
    }

    public function test_publishing_an_office_draft_stores_two_page_pdf_snapshot_and_allows_reediting(): void
    {
        Storage::fake('local');
        $user = $this->userWithBillingPermissions([
            'billing.documents.view',
            'billing.documents.generate',
        ]);
        $record = $this->createEditorBillingRecord('draft-publish', 'TALLER DEMO', 'CENTRO DEMO');
        $draftResponse = $this->actingAs($user)
            ->postJson('/api/billing/documents/drafts', ['billing_record_ids' => [$record->id]])
            ->assertCreated();
        $draftId = $draftResponse->json('data.id');
        $content = $draftResponse->json('data.content');
        $content['elements'][7]['content'] = 'PÁRRAFO DE LA VERSIÓN PUBLICADA';
        $this->putJson("/api/billing/documents/drafts/{$draftId}", ['content' => $content])->assertOk();

        $publishResponse = $this->postJson("/api/billing/documents/drafts/{$draftId}/publish");
        $publishResponse->assertCreated()->assertJsonPath('data.version', 1);
        $document = BillingDocument::query()->findOrFail($publishResponse->json('data.id'));
        $generationLog = AuditLog::query()
            ->where('action', 'billing.document.generated')
            ->where('auditable_type', BillingDocument::class)
            ->where('auditable_id', $document->id)
            ->firstOrFail();
        $this->assertSame('oficio', $generationLog->new_values['document_type']);
        Storage::disk('local')->assertExists($document->pdf_path);
        $pdfContents = Storage::disk('local')->get($document->pdf_path);
        $this->assertStringStartsWith('%PDF', $pdfContents);
        preg_match_all('/\/Type\s*\/Page\b/', $pdfContents, $pdfPages);
        $this->assertCount(2, $pdfPages[0]);
        $this->assertSame($content, $document->editor_content);
        $this->assertSame([$record->id], $document->records()->pluck('billing_records.id')->all());

        $reeditResponse = $this->postJson("/api/billing/documents/{$document->id}/draft");
        $reeditResponse->assertCreated()
            ->assertJsonPath('data.content.elements.7.content', 'PÁRRAFO DE LA VERSIÓN PUBLICADA');
        $this->assertSame(
            $document->id,
            BillingDocumentDraft::query()->findOrFail($reeditResponse->json('data.id'))->source_document_id,
        );
        $this->assertDatabaseCount('billing_documents', 1);
    }

    public function test_legacy_office_document_reediting_reconstructs_content_from_linked_records(): void
    {
        $user = $this->userWithBillingPermissions(['billing.documents.generate']);
        $record = $this->createEditorBillingRecord('draft-legacy', 'TALLER LEGADO', 'CENTRO LEGADO');
        $document = BillingDocument::create([
            'document_type' => 'oficio',
            'office_sequence' => '8532',
            'document_year' => 2025,
            'version' => 1,
            'pdf_path' => 'facturacion/documentos/legacy.pdf',
        ]);
        $document->records()->attach($record);

        $response = $this->actingAs($user)
            ->postJson("/api/billing/documents/{$document->id}/draft");
        $response->assertCreated()
            ->assertJsonPath('data.content.schema_version', 1)
            ->assertJsonPath('data.content.elements.7.content', 'DISTINGUIDA LICENCIADA:');
        $this->assertSame(
            $document->id,
            BillingDocumentDraft::query()->findOrFail($response->json('data.id'))->source_document_id,
        );
        $this->assertDatabaseHas('billing_document_draft_records', [
            'billing_document_draft_id' => $response->json('data.id'),
            'billing_record_id' => $record->id,
        ]);
    }

    public function test_request_generation_without_workbook_template_accepts_invoice_with_spaces(): void
    {
        Storage::fake('local');

        $user = $this->userWithBillingPermissions([
            'billing.view',
            'billing.documents.generate',
        ]);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'request-configured-template'),
            'work_order_number' => 'OT-REQ-699',
            'request_number' => 'SOL-699',
            'repair_type' => 'CORRECTIVO',
            'inventory_number' => '660879',
            'license_plate' => '04171',
            'make' => 'FORD',
            'line' => 'F-150',
            'model' => '2010',
            'serial_number' => '1FTMF1CW7AKB677',
            'cylinders' => '8',
            'odometer' => '125000',
            'cost_center' => 'DIRECCION GENERAL DE PREVENCION Y REINSERCION SOCIAL',
            'repair_budget' => '12345678901234567890',
            'verification_budget' => '98765432109876543210',
            'repair_amount' => '49735.00',
            'verification_amount' => '0.00',
            'total_amount' => '49735.00',
            'vendor_name' => 'CMK MOTORS',
        ]);
        $record = BillingRecord::create([
            'work_order_id' => $workOrder->id,
            'office_sequence' => '8532',
        ]);

        $response = $this->actingAs($user)->postJson('/api/billing/documents', [
            'document_type' => 'solicitud',
            'billing_record_ids' => [$record->id],
            'elaboration_date' => '2026-12-29',
            'invoice_number' => 'A 699',
            'invoice_date' => '2026-12-28',
            'applicant' => 'Solicitante capturado',
            'manual_odometer' => '125000',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.template_import_id', null);
        $this->assertDatabaseHas('billing_records', [
            'id' => $record->id,
            'invoice_number' => 'A 699',
        ]);
        $document = BillingDocument::query()->findOrFail($response->json('data.id'));
        $this->assertNull($document->template_import_id);
        Storage::disk('local')->assertExists($document->pdf_path);
        $pdfContents = Storage::disk('local')->get($document->pdf_path);
        $this->assertStringStartsWith('%PDF', $pdfContents);
        preg_match_all('/\/Type\s*\/Page\b/', $pdfContents, $pdfPages);
        $this->assertCount(1, $pdfPages[0]);
    }

    public function test_service_request_requires_all_capture_fields_before_generation(): void
    {
        $user = $this->userWithBillingPermissions([
            'billing.view',
            'billing.documents.generate',
        ]);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'request-required-fields'),
            'work_order_number' => 'OT-REQ-123',
        ]);
        $record = BillingRecord::create([
            'work_order_id' => $workOrder->id,
            'office_sequence' => '8532',
        ]);

        $this->actingAs($user)
            ->postJson('/api/billing/documents', [
                'document_type' => 'solicitud',
                'billing_record_ids' => [$record->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'elaboration_date',
                'invoice_number',
                'invoice_date',
                'applicant',
                'manual_odometer',
            ]);

        $this->assertDatabaseCount('billing_documents', 0);
        $this->assertDatabaseHas('billing_records', [
            'id' => $record->id,
            'elaboration_date' => null,
            'invoice_number' => null,
            'invoice_date' => null,
            'applicant' => null,
            'manual_odometer' => null,
        ]);
    }

    public function test_service_request_rejects_invalid_capture_dates(): void
    {
        $user = $this->userWithBillingPermissions([
            'billing.view',
            'billing.documents.generate',
        ]);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'request-invalid-dates'),
            'work_order_number' => 'OT-REQ-456',
        ]);
        $record = BillingRecord::create([
            'work_order_id' => $workOrder->id,
            'office_sequence' => '8532',
        ]);

        $this->actingAs($user)
            ->postJson('/api/billing/documents', [
                'document_type' => 'solicitud',
                'billing_record_ids' => [$record->id],
                'elaboration_date' => '2026-12-29',
                'invoice_number' => 'FAC-SOL-456',
                'invoice_date' => 'no-es-fecha',
                'applicant' => 'Solicitante capturado',
                'manual_odometer' => '125000',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice_date');

        $this->assertDatabaseCount('billing_documents', 0);
    }

    public function test_non_numeric_manual_sequence_cannot_generate_an_office_number(): void
    {
        $user = $this->userWithBillingPermissions([
            'billing.view',
            'billing.documents.generate',
        ]);
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', 'manual-sequence-test'),
            'work_order_number' => 'OT-999',
        ]);
        $record = BillingRecord::create([
            'work_order_id' => $workOrder->id,
            'office_sequence' => 'OK',
        ]);

        $this->actingAs($user)
            ->postJson('/api/billing/documents', [
                'document_type' => 'oficio',
                'billing_record_ids' => [$record->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('billing_record_ids');
    }

    private function userWithBillingPermissions(array $slugs = ['billing.view', 'billing.import']): User
    {
        $permissions = collect($slugs)
            ->map(fn (string $slug): Permission => Permission::create([
                'name' => $slug,
                'slug' => $slug,
                'group' => 'billing',
            ]));

        $role = Role::create(['name' => 'Billing operator', 'slug' => 'billing-operator']);
        $role->permissions()->sync($permissions->pluck('id'));

        $user = User::factory()->create(['active' => true]);
        $user->roles()->attach($role);

        return $user;
    }

    private function createEditorBillingRecord(string $source, string $vendor, string $costCenter): BillingRecord
    {
        $workOrder = BillingWorkOrder::create([
            'source_row' => 2,
            'source_hash' => hash('sha256', $source),
            'work_order_number' => 'OT-'.$source,
            'license_plate' => 'ABC123',
            'vendor_name' => $vendor,
            'cost_center' => $costCenter,
            'repair_type' => 'CORRECTIVO',
            'repair_amount' => '125.00',
            'verification_amount' => '0.00',
            'total_amount' => '125.00',
        ]);

        return BillingRecord::create([
            'work_order_id' => $workOrder->id,
            'office_sequence' => '8532',
            'invoice_number' => 'FAC-'.$source,
            'invoice_date' => '2026-12-29',
        ]);
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function createPadronItem(string $plate, array $attributes, bool $active = true): BillingCatalogItem
    {
        $attributes = ['PLACA' => $plate] + $attributes;

        return $this->createCatalogItem('P', $attributes, $active);
    }

    /**
     * @param  array<string, string|null>  $attributes
     */
    private function createCatalogItem(
        string $catalogKey,
        array $attributes,
        bool $active = true,
    ): BillingCatalogItem {
        return BillingCatalogItem::create([
            'catalog_key' => $catalogKey,
            'source_hash' => hash('sha256', json_encode($attributes, JSON_THROW_ON_ERROR)),
            'attributes' => $attributes,
            'is_active' => $active,
        ]);
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $row
     */
    private function workbookUpload(
        array $headers,
        array $row,
        string $sheetName = 'OT',
        array $catalogRows = [],
    ): UploadedFile {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetName);

        foreach ($headers as $index => $header) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1).'1', $header);
        }

        foreach ($row as $index => $value) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1).'2', $value);
        }

        foreach (['CC', 'T', 'REVISORES', 'AFECTA', 'BZ', 'P', 'NUMERO_DE_OFICIO', 'OFICIO', 'DATOS', 'SOLICITUD'] as $requiredSheet) {
            $catalogSheet = $spreadsheet->createSheet();
            $catalogSheet->setTitle($requiredSheet);

            foreach ($catalogRows[$requiredSheet] ?? [] as $rowIndex => $catalogRow) {
                foreach ($catalogRow as $columnIndex => $value) {
                    $coordinate = Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1);
                    $catalogSheet->setCellValue($coordinate, $value);
                }
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'covaf-billing-');
        (new Xlsx($spreadsheet))->save($path);
        $content = file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent('facturacion.xlsx', $content);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<mixed>
     */
    private function matrixRow(array $values): array
    {
        return array_map(
            fn (string $header): mixed => $values[$header] ?? null,
            self::MATRIX_HEADERS,
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     */
    private function matrixWorkbookUpload(array $headers, array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Hoja2');

        foreach ($headers as $index => $header) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1).'1', $header);
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $coordinate = Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 2);
                $sheet->setCellValue($coordinate, $value);

                if (in_array($headers[$columnIndex] ?? null, ['SOLICITUD', 'PROYECTO'], true) && is_float($value)) {
                    $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('0.0');
                }
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'covaf-matrix-');
        (new Xlsx($spreadsheet))->save($path);
        $content = file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent('lista_16122026.xlsx', $content);
    }

    private function templateWorkbook(): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('OT');
        foreach (['CC', 'T', 'REVISORES', 'AFECTA', 'BZ', 'P', 'NUMERO_DE_OFICIO', 'OFICIO', 'DATOS', 'SOLICITUD'] as $sheetName) {
            $spreadsheet->createSheet()->setTitle($sheetName);
        }

        $spreadsheet->getSheetByName('OFICIO')?->setCellValue('A2', 'FOLIO');
        $spreadsheet->getSheetByName('OFICIO')?->setCellValue('H2', 'OFICIO');
        $requestSheet = $spreadsheet->getSheetByName('SOLICITUD');
        $requestSheet?->setCellValue('A1', 'SOLICITUD DE SERVICIO');
        $requestSheet?->setCellValue('A1048576', 'outside printable request');

        $path = tempnam(sys_get_temp_dir(), 'covaf-template-');
        (new Xlsx($spreadsheet))->save($path);
        $contents = file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        return $contents;
    }
}
