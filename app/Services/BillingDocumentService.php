<?php

namespace App\Services;

use App\Models\BillingDocument;
use App\Models\BillingDocumentDraft;
use App\Models\BillingRecord;
use App\Models\User;
use DOMDocument;
use Dompdf\Dompdf;
use DOMXPath;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;
use ZipArchive;

class BillingDocumentService
{
    private const OFFICE_NUMBER_PREFIX = '20603000030000L/DSGAL/';

    private const EDITOR_IMAGE_ASSETS = [
        'escudos.png',
        'adorno1.png',
        'adorno2.png',
        'oficio-watermark.png',
    ];

    private const EDITOR_FONT_FAMILIES = [
        'DejaVu Sans',
        'Arial',
        'Helvetica',
        'Times New Roman',
        'Courier New',
        'Georgia',
        'Verdana',
        'Tahoma',
        'Calibri',
    ];

    public function __construct(
        private readonly BillingVehicleCatalogService $vehicleCatalog,
        private readonly BillingOfficePdfRenderer $officePdfRenderer,
        private readonly BillingPdfStylesheetManager $pdfStylesheets,
    ) {}

    /**
     * @param  list<int>  $recordIds
     */
    public function createDraft(array $recordIds, User $user): BillingDocumentDraft
    {
        $records = $this->editorRecords($recordIds);
        $officeSequence = $this->assertEditorRecordBoundary($records, count($recordIds));
        $this->enrichEditorRecords($records);
        $content = $this->officePdfRenderer->createEditorDocument($records, $officeSequence);
        $content = $this->validateEditorContent($content);

        return DB::transaction(function () use ($records, $officeSequence, $content, $user): BillingDocumentDraft {
            $draft = BillingDocumentDraft::create([
                'user_id' => $user->id,
                'office_sequence' => $officeSequence,
                'document_year' => (int) now()->year,
                'content' => $content,
            ]);
            $draft->records()->sync($records->modelKeys());

            return $draft->load('records');
        });
    }

    public function ownedDraft(int $draftId, User $user): BillingDocumentDraft
    {
        return BillingDocumentDraft::query()
            ->where('user_id', $user->id)
            ->with('records')
            ->findOrFail($draftId);
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public function updateDraft(int $draftId, User $user, mixed $content): BillingDocumentDraft
    {
        $validatedContent = $this->validateEditorContent($content);

        $draft = DB::transaction(function () use ($draftId, $user, $validatedContent): BillingDocumentDraft {
            $draft = BillingDocumentDraft::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($draftId);
            $draft->content = $validatedContent;
            $draft->save();

            return $draft;
        });

        return $draft->load('records');
    }

    public function createDraftFromDocument(BillingDocument $document, User $user): BillingDocumentDraft
    {
        if ($document->document_type !== 'oficio') {
            throw ValidationException::withMessages([
                'billing_document' => 'Solo es posible editar documentos de tipo oficio.',
            ]);
        }

        $records = $document->records()->with('workOrder')->orderBy('billing_records.id')->get();
        $officeSequence = $this->assertEditorRecordBoundary(
            $records,
            $records->count(),
            (string) $document->office_sequence,
        );
        $this->enrichEditorRecords($records);
        $content = $document->editor_content;
        if (! is_array($content)) {
            $content = $this->officePdfRenderer->createEditorDocument($records, $officeSequence);
        }
        $content = $this->validateEditorContent($content);

        return DB::transaction(function () use ($document, $records, $officeSequence, $content, $user): BillingDocumentDraft {
            $draft = BillingDocumentDraft::create([
                'user_id' => $user->id,
                'source_document_id' => $document->id,
                'office_sequence' => $officeSequence,
                'document_year' => (int) now()->year,
                'content' => $content,
            ]);
            $draft->records()->sync($records->modelKeys());

            return $draft->load('records');
        });
    }

    public function publishDraft(int $draftId, User $user): BillingDocument
    {
        $storedPath = null;

        try {
            return DB::transaction(function () use ($draftId, $user, &$storedPath): BillingDocument {
                $draft = BillingDocumentDraft::query()
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->findOrFail($draftId);
                $content = $this->validateEditorContent($draft->content);
                $records = $draft->records()
                    ->with('workOrder')
                    ->orderBy('billing_records.id')
                    ->lockForUpdate()
                    ->get();
                $this->assertEditorRecordBoundary($records, $records->count(), $draft->office_sequence);
                $this->enrichEditorRecords($records);

                $pdfContents = $this->officePdfRenderer->renderDocument($content);
                BillingRecord::query()
                    ->where('office_sequence', $draft->office_sequence)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);
                $year = (int) now()->year;
                $version = (int) BillingDocument::query()
                    ->where('document_type', 'oficio')
                    ->where('office_sequence', $draft->office_sequence)
                    ->where('document_year', $year)
                    ->orderByDesc('version')
                    ->lockForUpdate()
                    ->value('version') + 1;
                $storedPath = "facturacion/documentos/oficio/{$draft->office_sequence}/{$year}/v{$version}.pdf";

                if (! Storage::disk('local')->put($storedPath, $pdfContents)) {
                    throw new RuntimeException('No se pudo guardar el PDF en el almacenamiento privado.');
                }

                $document = BillingDocument::create([
                    'template_import_id' => null,
                    'generated_by' => $user->id,
                    'document_type' => 'oficio',
                    'office_sequence' => $draft->office_sequence,
                    'document_year' => $year,
                    'version' => $version,
                    'status' => 'generated',
                    'pdf_path' => $storedPath,
                    'editor_content' => $content,
                    'settings' => [
                        'office_number' => self::OFFICE_NUMBER_PREFIX.$draft->office_sequence.'/'.$year,
                        'record_count' => $records->count(),
                        'draft_id' => $draft->id,
                    ],
                ]);
                $document->records()->sync($records->modelKeys());

                return $document;
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function validateEditorContent(mixed $content): array
    {
        if (! is_array($content)) {
            throw ValidationException::withMessages([
                'content' => 'El contenido del documento debe ser un objeto JSON.',
            ]);
        }

        $elements = $content['elements'] ?? null;
        if (is_array($elements)) {
            foreach ($elements as $elementIndex => $element) {
                if (! is_array($element)) {
                    continue;
                }
                if (array_key_exists('content', $element) && $element['content'] === null) {
                    $content['elements'][$elementIndex]['content'] = '';
                }

                $rows = $element['rows'] ?? null;
                if (! is_array($rows)) {
                    continue;
                }
                foreach ($rows as $rowIndex => $row) {
                    if (! is_array($row) || ! is_array($row['cells'] ?? null)) {
                        continue;
                    }
                    foreach ($row['cells'] as $cellIndex => $cell) {
                        if ($cell === null) {
                            $content['elements'][$elementIndex]['rows'][$rowIndex]['cells'][$cellIndex] = '';
                        }
                    }
                }
            }
        }

        $validator = Validator::make($content, [
            'schema_version' => ['required', 'integer', 'in:1'],
            'page' => ['required', 'array:width_mm,height_mm,orientation,margins'],
            'page.width_mm' => ['required', 'numeric', 'in:215.9,279.4'],
            'page.height_mm' => ['required', 'numeric', 'in:215.9,279.4'],
            'page.orientation' => ['required', 'in:portrait,landscape'],
            'page.margins' => ['required', 'array:top,right,bottom,left'],
            'page.margins.top' => ['required', 'numeric', 'between:0,50'],
            'page.margins.right' => ['required', 'numeric', 'between:0,50'],
            'page.margins.bottom' => ['required', 'numeric', 'between:0,50'],
            'page.margins.left' => ['required', 'numeric', 'between:0,50'],
            'elements' => ['required', 'array', 'min:1', 'max:100'],
            'elements.*' => ['required', 'array:id,type,page,x,y,width,height,content,asset,columns,rows,style'],
            'elements.*.id' => ['required', 'string', 'max:80', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
            'elements.*.type' => ['required', 'in:text,image,table'],
            'elements.*.page' => ['required', 'integer', 'between:1,2'],
            'elements.*.x' => ['required', 'numeric', 'between:0,279.4'],
            'elements.*.y' => ['required', 'numeric', 'between:0,279.4'],
            'elements.*.width' => ['required', 'numeric', 'gt:0', 'max:279.4'],
            'elements.*.height' => ['required', 'numeric', 'gt:0', 'max:279.4'],
            'elements.*.content' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'elements.*.asset' => ['sometimes', 'string', Rule::in(self::EDITOR_IMAGE_ASSETS)],
            'elements.*.columns' => ['sometimes', 'array', 'min:1', 'max:12'],
            'elements.*.columns.*' => ['required', 'array:id,label,width_mm,header_group'],
            'elements.*.columns.*.id' => ['required', 'string', 'max:80', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
            'elements.*.columns.*.label' => ['required', 'string', 'max:120'],
            'elements.*.columns.*.width_mm' => ['required', 'numeric', 'gt:0', 'max:279.4'],
            'elements.*.columns.*.header_group' => ['sometimes', 'nullable', 'string', 'max:120'],
            'elements.*.rows' => ['sometimes', 'array', 'max:201'],
            'elements.*.rows.*' => ['required', 'array:id,cells'],
            'elements.*.rows.*.id' => ['required', 'string', 'max:80', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
            'elements.*.rows.*.cells' => ['required', 'array', 'max:12'],
            'elements.*.rows.*.cells.*' => ['present', 'nullable', 'string', 'max:500'],
            'elements.*.style' => ['sometimes', 'array:font_family,font_size_pt,color,bold,italic,underline,align,line_height,letter_spacing_pt,border_color,border_width_pt,header_background'],
            'elements.*.style.font_family' => ['sometimes', 'string', Rule::in(self::EDITOR_FONT_FAMILIES)],
            'elements.*.style.font_size_pt' => ['sometimes', 'numeric', 'between:4,144'],
            'elements.*.style.color' => ['sometimes', 'regex:/\A#[0-9A-Fa-f]{6}\z/'],
            'elements.*.style.bold' => ['sometimes', 'boolean'],
            'elements.*.style.italic' => ['sometimes', 'boolean'],
            'elements.*.style.underline' => ['sometimes', 'boolean'],
            'elements.*.style.align' => ['sometimes', 'in:left,center,right,justify'],
            'elements.*.style.line_height' => ['sometimes', 'numeric', 'between:0.75,3'],
            'elements.*.style.letter_spacing_pt' => ['sometimes', 'numeric', 'between:-5,20'],
            'elements.*.style.border_color' => ['sometimes', 'regex:/\A#[0-9A-Fa-f]{6}\z/'],
            'elements.*.style.border_width_pt' => ['sometimes', 'numeric', 'between:0,8'],
            'elements.*.style.header_background' => ['sometimes', 'regex:/\A(?:#[0-9A-Fa-f]{6}|transparent)\z/'],
        ]);

        $validator->after(function ($validator) use ($content): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $orientation = $content['page']['orientation'];
            $pageWidth = $orientation === 'portrait' ? 215.9 : 279.4;
            $pageHeight = $orientation === 'portrait' ? 279.4 : 215.9;
            if (
                (float) $content['page']['width_mm'] !== $pageWidth
                || (float) $content['page']['height_mm'] !== $pageHeight
            ) {
                $validator->errors()->add('page', 'Las dimensiones no corresponden a la orientación de la hoja carta.');

                return;
            }
            $encodedContent = json_encode($content);
            if ($encodedContent === false || strlen($encodedContent) > 200_000) {
                $validator->errors()->add('content', 'El documento excede el tamaño permitido.');

                return;
            }
            if (array_diff(array_keys($content), ['schema_version', 'page', 'elements']) !== []) {
                $validator->errors()->add('content', 'El documento contiene propiedades no permitidas.');
            }

            $elementIds = [];
            $tableCount = 0;
            foreach ($content['elements'] as $elementIndex => $element) {
                if (! is_array($element) || ! isset($element['type'], $element['id'])) {
                    continue;
                }
                $key = "elements.{$elementIndex}";
                $allowedKeys = match ($element['type']) {
                    'text' => ['id', 'type', 'page', 'x', 'y', 'width', 'height', 'content', 'style'],
                    'image' => ['id', 'type', 'page', 'x', 'y', 'width', 'height', 'asset'],
                    'table' => ['id', 'type', 'page', 'x', 'y', 'width', 'height', 'columns', 'rows', 'style'],
                    default => [],
                };
                if (array_diff(array_keys($element), $allowedKeys) !== []) {
                    $validator->errors()->add($key, 'El elemento contiene propiedades no permitidas.');
                }
                if (in_array($element['id'], $elementIds, true)) {
                    $validator->errors()->add("{$key}.id", 'Los identificadores de elementos deben ser únicos.');
                }
                $elementIds[] = $element['id'];

                if (isset($element['x'], $element['y'], $element['width'], $element['height'])) {
                    if (
                        (float) $element['x'] + (float) $element['width'] > $pageWidth
                        || (float) $element['y'] + (float) $element['height'] > $pageHeight
                    ) {
                        $validator->errors()->add($key, 'El elemento excede los límites de la página.');
                    }
                }

                $isText = $element['type'] === 'text';
                $isImage = $element['type'] === 'image';
                $isTable = $element['type'] === 'table';
                if ($isText && (! array_key_exists('content', $element) || ! isset($element['style']))) {
                    $validator->errors()->add($key, 'El texto requiere contenido y estilo.');
                }
                if ($isText && is_string($element['content'] ?? null) && preg_match('/<\s*\/?\s*[a-z!][^>]*>/i', $element['content']) === 1) {
                    $validator->errors()->add("{$key}.content", 'El contenido debe ser texto plano, sin etiquetas HTML.');
                }
                if ($isImage && ! isset($element['asset'])) {
                    $validator->errors()->add($key, 'La imagen requiere un recurso público permitido.');
                }
                if ($isTable) {
                    $tableCount++;
                    if (! isset($element['columns'], $element['rows'], $element['style'])) {
                        $validator->errors()->add($key, 'La tabla requiere columnas, filas y estilo.');
                    } elseif (is_array($element['columns']) && is_array($element['rows'])) {
                        $columnIds = [];
                        $columnWidths = 0;
                        foreach ($element['columns'] as $column) {
                            if (! is_array($column) || ! isset($column['id'], $column['width_mm'])) {
                                continue;
                            }
                            if (in_array($column['id'], $columnIds, true)) {
                                $validator->errors()->add("{$key}.columns", 'Los identificadores de columna deben ser únicos.');
                            }
                            $columnIds[] = $column['id'];
                            $columnWidths += (float) $column['width_mm'];
                        }
                        if ($columnWidths > (float) $element['width'] + 0.1) {
                            $validator->errors()->add("{$key}.columns", 'El ancho total de columnas excede el ancho de la tabla.');
                        }

                        $rowIds = [];
                        foreach ($element['rows'] as $rowIndex => $row) {
                            if (! is_array($row) || ! isset($row['id'], $row['cells'])) {
                                continue;
                            }
                            if (in_array($row['id'], $rowIds, true)) {
                                $validator->errors()->add("{$key}.rows.{$rowIndex}.id", 'Los identificadores de fila deben ser únicos.');
                            }
                            $rowIds[] = $row['id'];
                            if (count($row['cells']) !== count($element['columns'])) {
                                $validator->errors()->add("{$key}.rows.{$rowIndex}.cells", 'Cada fila debe tener una celda por columna.');
                            }
                            foreach ($row['cells'] as $cellIndex => $cell) {
                                if (is_string($cell) && preg_match('/<\s*\/?\s*[a-z!][^>]*>/i', $cell) === 1) {
                                    $validator->errors()->add("{$key}.rows.{$rowIndex}.cells.{$cellIndex}", 'Las celdas deben contener texto plano, sin etiquetas HTML.');
                                }
                            }
                        }
                    }
                }

                if ($isText || $isTable) {
                    $style = $element['style'] ?? null;
                    $expectedStyleKeys = $isText
                        ? ['font_family', 'font_size_pt', 'color', 'bold', 'italic', 'underline', 'align', 'line_height', 'letter_spacing_pt']
                        : ['font_family', 'font_size_pt', 'color', 'border_color', 'border_width_pt', 'header_background'];
                    if (! is_array($style) || array_diff(array_keys($style), $expectedStyleKeys) !== [] || array_diff($expectedStyleKeys, array_keys($style)) !== []) {
                        $validator->errors()->add("{$key}.style", 'El estilo no coincide con los campos permitidos para el elemento.');
                    }
                }
            }
            if ($tableCount > 10) {
                $validator->errors()->add('elements', 'El documento no puede contener más de 10 tablas.');
            }
        });

        return $validator->validate();
    }

    /**
     * @param  list<int>  $recordIds
     * @param  array{
     *     elaboration_date: string,
     *     invoice_number: string,
     *     invoice_date: string,
     *     applicant: string,
     *     manual_odometer: string
     * }|null  $requestDetails
     */
    public function generate(
        string $documentType,
        array $recordIds,
        User $user,
        ?array $requestDetails = null,
    ): BillingDocument {
        $records = BillingRecord::query()
            ->with('workOrder')
            ->whereIn('id', $recordIds)
            ->orderBy('id')
            ->get();

        if ($records->count() !== count(array_unique($recordIds))) {
            throw ValidationException::withMessages([
                'billing_record_ids' => 'Uno o más registros de facturación ya no están disponibles.',
            ]);
        }

        $workOrders = [];
        foreach ($records as $record) {
            $workOrders[] = $record->workOrder;
        }
        $this->vehicleCatalog->enrich($workOrders);

        $officeSequence = (string) ($records->first()?->office_sequence ?? '');
        if ($officeSequence === '' || ! ctype_digit($officeSequence)) {
            throw ValidationException::withMessages([
                'billing_record_ids' => 'Captura un número de OFICIO numérico antes de generar el documento.',
            ]);
        }

        if ($documentType === 'oficio') {
            if ($records->contains(fn (BillingRecord $record): bool => $record->office_sequence !== $officeSequence)) {
                throw ValidationException::withMessages([
                    'billing_record_ids' => 'Un oficio solo puede incluir registros con el mismo número de OFICIO.',
                ]);
            }
        } elseif ($documentType !== 'solicitud' || $records->count() !== 1) {
            throw ValidationException::withMessages([
                'document_type' => 'Selecciona un tipo de documento válido y un solo registro para la solicitud.',
            ]);
        }

        if ($documentType === 'solicitud') {
            if ($requestDetails === null) {
                throw ValidationException::withMessages([
                    'request_details' => 'Captura los datos requeridos para generar la solicitud de servicio.',
                ]);
            }

            $requestRecord = $records->first();
            if (! $requestRecord) {
                throw ValidationException::withMessages([
                    'billing_record_ids' => 'Selecciona un registro para generar la solicitud.',
                ]);
            }

            $requestRecord->fill($requestDetails);
        }

        Storage::disk('local')->makeDirectory('facturacion/tmp');
        $temporaryPdfPath = 'facturacion/tmp/'.Str::uuid().'.pdf';
        $temporaryPdf = Storage::disk('local')->path($temporaryPdfPath);

        try {
            if ($documentType === 'solicitud') {
                $requestRecord = $records->first();
                if (! $requestRecord) {
                    throw new RuntimeException('No se encontró el registro seleccionado para generar la solicitud.');
                }

                $this->renderRequestPdf($requestRecord, $temporaryPdf);
            } else {
                $this->renderOfficePdf(
                    $temporaryPdf,
                    $records,
                    $officeSequence,
                );
            }

            $pdfContents = file_get_contents($temporaryPdf);
            if ($pdfContents === false || $pdfContents === '') {
                throw new RuntimeException('No se pudo crear el archivo PDF del documento.');
            }

            return $this->storeVersion(
                $documentType,
                $officeSequence,
                $records,
                $user,
                $pdfContents,
                $requestDetails,
            );
        } finally {
            Storage::disk('local')->delete($temporaryPdfPath);
        }
    }

    /**
     * @param  Collection<int, BillingRecord>  $records
     */
    private function renderOfficePdf(
        string $temporaryPdf,
        Collection $records,
        string $officeSequence,
    ): void {
        $pdfContents = $this->officePdfRenderer->render($records, $officeSequence);
        if (file_put_contents($temporaryPdf, $pdfContents) === false) {
            throw new RuntimeException('No se pudo guardar el PDF del oficio.');
        }
    }

    private function renderRequestPdf(BillingRecord $record, string $temporaryPdf): void
    {
        $workOrder = $record->workOrder;
        if (! $workOrder) {
            throw new RuntimeException('No se encontró la orden de trabajo para generar la solicitud.');
        }

        $logoPath = public_path('escudos.png');
        $logoContents = file_get_contents($logoPath);
        if ($logoContents === false) {
            throw new RuntimeException('No se pudo leer el archivo público de escudos para la solicitud.');
        }

        $descriptionLines = array_filter([
            trim((string) $record->concept),
            trim((string) $record->invoice_description),
            trim((string) $workOrder->repair_detail),
        ], fn (string $line): bool => $line !== '');

        $html = view('billing.documents.request', [
            'logoDataUri' => 'data:image/png;base64,'.base64_encode($logoContents),
            'elaborationDate' => $this->formatRequestElaborationDate($record->elaboration_date),
            'invoiceDate' => $this->formatRequestInvoiceDate($record->invoice_date),
            'requestNumber' => $workOrder->request_number ?: ($record->folio ?? ''),
            'record' => $record,
            'workOrder' => $workOrder,
            'serviceDescription' => implode("\n", array_unique($descriptionLines)),
            'repairAmount' => $this->formatRequestAmount($workOrder->repair_amount),
            'verificationAmount' => $this->formatRequestAmount($workOrder->verification_amount),
            'totalAmount' => $this->formatRequestAmount($workOrder->total_amount),
            'stylesheetDataUri' => $this->pdfStylesheets->dataUri('request'),
            'authorizedProvider' => $workOrder->vendor_name ?: $workOrder->workshop_name,
        ])->render();

        $pdf = new Dompdf;
        $pdf->setPaper('letter', 'portrait');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        if (file_put_contents($temporaryPdf, $pdf->output()) === false) {
            throw new RuntimeException('No se pudo guardar el PDF de la solicitud.');
        }
    }

    private function formatRequestElaborationDate(?string $date): string
    {
        if ($date === null || trim($date) === '') {
            return '';
        }

        return Carbon::parse($date)->locale('es')->translatedFormat('d \d\e F \d\e Y');
    }

    private function formatRequestInvoiceDate(?string $date): string
    {
        if ($date === null || trim($date) === '') {
            return '';
        }

        return Carbon::parse($date)->format('d/m/Y');
    }

    private function formatRequestAmount(?string $amount): string
    {
        if ($amount === null || trim($amount) === '') {
            return '';
        }

        $normalizedAmount = str_replace(',', '', trim($amount));
        if (! is_numeric($normalizedAmount)) {
            return trim($amount);
        }

        return '$ '.number_format((float) $normalizedAmount, 2, '.', ',');
    }

    /**
     * @param  Collection<int, BillingRecord>  $records
     */
    private function storeVersion(
        string $documentType,
        string $officeSequence,
        Collection $records,
        User $user,
        string $pdfContents,
        ?array $requestDetails,
    ): BillingDocument {
        $year = (int) now()->year;
        $officeNumber = self::OFFICE_NUMBER_PREFIX.$officeSequence.'/'.$year;
        $storedPath = null;

        try {
            return DB::transaction(function () use (
                $documentType,
                $officeSequence,
                $records,
                $user,
                $pdfContents,
                $requestDetails,
                $year,
                $officeNumber,
                &$storedPath,
            ): BillingDocument {
                BillingRecord::query()
                    ->where('office_sequence', $officeSequence)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                if ($requestDetails !== null) {
                    $recordId = $records->first()?->getKey();
                    if ($recordId === null) {
                        throw new RuntimeException('No se encontró el registro para guardar los datos de la solicitud.');
                    }

                    $record = BillingRecord::query()
                        ->whereKey($recordId)
                        ->lockForUpdate()
                        ->firstOrFail();
                    $record->fill($requestDetails);
                    $record->setAttribute('updated_by', $user->getKey());
                    $record->save();
                }

                $version = (int) BillingDocument::query()
                    ->where('document_type', $documentType)
                    ->where('office_sequence', $officeSequence)
                    ->where('document_year', $year)
                    ->orderByDesc('version')
                    ->lockForUpdate()
                    ->value('version') + 1;

                $storedPath = "facturacion/documentos/{$documentType}/{$officeSequence}/{$year}/v{$version}.pdf";
                if (! Storage::disk('local')->put($storedPath, $pdfContents)) {
                    throw new RuntimeException('No se pudo guardar el PDF en el almacenamiento privado.');
                }

                $document = BillingDocument::create([
                    'template_import_id' => null,
                    'generated_by' => $user->id,
                    'document_type' => $documentType,
                    'office_sequence' => $officeSequence,
                    'document_year' => $year,
                    'version' => $version,
                    'status' => 'generated',
                    'pdf_path' => $storedPath,
                    'settings' => [
                        'office_number' => $officeNumber,
                        'record_count' => $records->count(),
                    ],
                ]);
                $document->records()->sync($records->modelKeys());

                return $document;
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }
    }

    private function createSanitizedWorkbookCopy(
        string $sourcePath,
        string $temporaryPath,
        string $sheetName,
        int $lastRow,
    ): void {
        if (! copy($sourcePath, $temporaryPath)) {
            throw new RuntimeException('No se pudo preparar una copia temporal de la plantilla.');
        }

        $archive = new ZipArchive;
        if ($archive->open($temporaryPath) !== true) {
            throw new RuntimeException('No se pudo abrir la copia temporal de la plantilla.');
        }

        $archiveOpen = true;
        $temporaryXmlPath = dirname($temporaryPath).DIRECTORY_SEPARATOR.Str::uuid().'.xml';
        try {
            $worksheetParts = $this->worksheetParts($archive);
            $normalizedName = mb_strtolower($sheetName);
            $worksheetPath = $worksheetParts[$normalizedName] ?? null;
            if ($worksheetPath === null) {
                throw ValidationException::withMessages([
                    'template' => "La plantilla no contiene la hoja {$sheetName}.",
                ]);
            }

            $lastColumn = $sheetName === 'OFICIO' ? 'AG' : 'N';
            $archiveClosed = $archive->close();
            $archiveOpen = false;
            if (! $archiveClosed) {
                throw new RuntimeException('No se pudo cerrar la copia temporal de la plantilla.');
            }

            $this->writeSanitizedWorksheet(
                $sourcePath,
                $worksheetPath,
                $temporaryXmlPath,
                $lastColumn,
                $lastRow,
            );

            $sanitizedArchive = new ZipArchive;
            if ($sanitizedArchive->open($temporaryPath) !== true) {
                throw new RuntimeException('No se pudo reabrir la copia temporal de la plantilla.');
            }

            $sanitizedArchiveOpen = true;
            try {
                if (! $sanitizedArchive->addFile($temporaryXmlPath, $worksheetPath)) {
                    throw new RuntimeException('No se pudo guardar la copia optimizada de la plantilla.');
                }

                $archiveClosed = $sanitizedArchive->close();
                $sanitizedArchiveOpen = false;
                if (! $archiveClosed) {
                    throw new RuntimeException('No se pudo finalizar la copia optimizada de la plantilla.');
                }
            } finally {
                if ($sanitizedArchiveOpen) {
                    $sanitizedArchive->close();
                }
            }
        } finally {
            if ($archiveOpen) {
                $archive->close();
            }

            if (is_file($temporaryXmlPath)) {
                unlink($temporaryXmlPath);
            }
        }
    }

    private function writeSanitizedWorksheet(
        string $sourcePath,
        string $worksheetPath,
        string $temporaryXmlPath,
        string $lastColumn,
        int $lastRow,
    ): void {
        $lastColumnIndex = Coordinate::columnIndexFromString($lastColumn);
        $sourceUri = 'zip://'.str_replace('\\', '/', $sourcePath).'#'.$worksheetPath;
        $reader = new \XMLReader;
        if (! $reader->open($sourceUri, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('No se pudo leer de forma segura la hoja original de Excel.');
        }

        $writer = new \XMLWriter;
        if (! $writer->openUri($temporaryXmlPath)) {
            $reader->close();
            throw new RuntimeException('No se pudo crear el archivo temporal de la hoja de Excel.');
        }

        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $skippedElementDepth = null;

        try {
            while ($reader->read()) {
                if ($skippedElementDepth !== null) {
                    if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $skippedElementDepth) {
                        $skippedElementDepth = null;
                    }

                    continue;
                }

                if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'row') {
                    preg_match('/\br="(\d+)"/', $reader->readOuterXML(), $rowMatch);
                    $rowNumber = (int) ($rowMatch[1] ?? 0);
                    if ($rowNumber > $lastRow) {
                        $skippedElementDepth = $reader->isEmptyElement ? null : $reader->depth;

                        continue;
                    }
                }

                if (
                    $reader->nodeType === \XMLReader::ELEMENT
                    && $reader->localName === 'col'
                    && (int) $reader->getAttribute('min') > $lastColumnIndex
                ) {
                    $skippedElementDepth = $reader->isEmptyElement ? null : $reader->depth;

                    continue;
                }

                $dimensionOverride = $reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'dimension'
                    ? 'A1:'.$lastColumn.$lastRow
                    : null;
                $this->writeXmlNode($reader, $writer, $dimensionOverride, $lastColumnIndex);
            }

            $writer->endDocument();
            $writer->flush();
        } finally {
            $reader->close();
            $writer->flush();
        }
    }

    private function writeXmlNode(
        \XMLReader $reader,
        \XMLWriter $writer,
        ?string $dimensionOverride = null,
        ?int $maxColumnIndex = null,
    ): void {
        switch ($reader->nodeType) {
            case \XMLReader::ELEMENT:
                $elementName = $reader->localName;
                $writer->startElement($reader->name);

                if ($reader->hasAttributes) {
                    $reader->moveToFirstAttribute();
                    do {
                        $value = $dimensionOverride !== null && $reader->name === 'ref'
                            ? $dimensionOverride
                            : ($elementName === 'col' && $reader->name === 'max' && $maxColumnIndex !== null
                                ? (string) min((int) $reader->value, $maxColumnIndex)
                                : $reader->value);
                        $writer->writeAttribute($reader->name, $value);
                    } while ($reader->moveToNextAttribute());
                    $reader->moveToElement();
                }

                if ($reader->isEmptyElement) {
                    $writer->endElement();
                }

                break;
            case \XMLReader::END_ELEMENT:
                $writer->endElement();

                break;
            case \XMLReader::TEXT:
                $writer->text($reader->value);

                break;
            case \XMLReader::CDATA:
                $writer->writeCdata($reader->value);

                break;
            case \XMLReader::WHITESPACE:
            case \XMLReader::SIGNIFICANT_WHITESPACE:
                $writer->text($reader->value);

                break;
            case \XMLReader::COMMENT:
                $writer->writeComment($reader->value);

                break;
            case \XMLReader::PROCESSING_INSTRUCTION:
                $writer->writePi($reader->name, $reader->value);

                break;
        }
    }

    /**
     * @return array<string, string>
     */
    private function worksheetParts(ZipArchive $archive): array
    {
        $workbookXml = $archive->getFromName('xl/workbook.xml');
        $relationshipsXml = $archive->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbookXml === false || $relationshipsXml === false) {
            throw new RuntimeException('La plantilla no contiene la estructura de hojas de Excel esperada.');
        }

        $workbook = new DOMDocument;
        $relationships = new DOMDocument;
        if (
            ! $workbook->loadXML($workbookXml, LIBXML_NONET)
            || ! $relationships->loadXML($relationshipsXml, LIBXML_NONET)
        ) {
            throw new RuntimeException('La estructura de hojas de la plantilla no es válida.');
        }

        $relationshipXPath = new DOMXPath($relationships);
        $relationshipNodes = $relationshipXPath->query('/*[local-name()="Relationships"]/*[local-name()="Relationship"]');
        $targets = [];
        if ($relationshipNodes !== false) {
            foreach ($relationshipNodes as $relationship) {
                $targets[$relationship->getAttribute('Id')] = $relationship->getAttribute('Target');
            }
        }

        $workbookXPath = new DOMXPath($workbook);
        $sheetNodes = $workbookXPath->query('/*[local-name()="workbook"]/*[local-name()="sheets"]/*[local-name()="sheet"]');
        $parts = [];
        if ($sheetNodes !== false) {
            foreach ($sheetNodes as $sheet) {
                $relationshipId = $sheet->getAttributeNS(
                    'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                    'id',
                );
                $target = $targets[$relationshipId] ?? null;
                if ($target === null) {
                    continue;
                }

                $parts[mb_strtolower($sheet->getAttribute('name'))] = str_starts_with($target, '/')
                    ? ltrim($target, '/')
                    : 'xl/'.ltrim($target, '/');
            }
        }

        return $parts;
    }

    private function replaceCachedFormulas(Worksheet $sheet): void
    {
        foreach ($sheet->getCoordinates() as $coordinate) {
            $cell = $sheet->getCell($coordinate);
            if (! $cell->isFormula()) {
                continue;
            }

            $cachedValue = $cell->getOldCalculatedValue();
            $cell->setValueExplicit($cachedValue, $this->cellDataType($cachedValue));
        }
    }

    /**
     * @param  list<string>  $temporaryImagePaths
     */
    private function optimizeDrawingImagesForPdf(Worksheet $sheet, array &$temporaryImagePaths): void
    {
        foreach ($sheet->getDrawingCollection() as $drawing) {
            if (! $drawing instanceof Drawing) {
                continue;
            }

            $displayWidth = $drawing->getWidth();
            $displayHeight = $drawing->getHeight();
            if ($displayWidth < 1 || $displayHeight < 1) {
                continue;
            }

            $imageContents = file_get_contents($drawing->getPath());
            if ($imageContents === false) {
                throw new RuntimeException('No se pudo leer una imagen de la plantilla del documento.');
            }

            $imageSize = getimagesizefromstring($imageContents);
            if ($imageSize === false) {
                throw new RuntimeException('Una imagen de la plantilla del documento no tiene un formato válido.');
            }

            if ($imageSize[0] <= $displayWidth && $imageSize[1] <= $displayHeight) {
                continue;
            }

            $sourceImage = imagecreatefromstring($imageContents);
            if ($sourceImage === false) {
                throw new RuntimeException('No se pudo preparar una imagen de la plantilla para el PDF.');
            }

            $resizedImage = imagecreatetruecolor($displayWidth, $displayHeight);
            if ($resizedImage === false) {
                unset($sourceImage);

                throw new RuntimeException('No se pudo reservar memoria para optimizar una imagen del PDF.');
            }

            try {
                if (! imagealphablending($resizedImage, false) || ! imagesavealpha($resizedImage, true)) {
                    throw new RuntimeException('No se pudo preservar la transparencia de una imagen del PDF.');
                }

                $transparent = imagecolorallocatealpha($resizedImage, 0, 0, 0, 127);
                if (
                    $transparent === false
                    || ! imagefilledrectangle($resizedImage, 0, 0, $displayWidth, $displayHeight, $transparent)
                    || ! imagecopyresampled(
                        $resizedImage,
                        $sourceImage,
                        0,
                        0,
                        0,
                        0,
                        $displayWidth,
                        $displayHeight,
                        $imageSize[0],
                        $imageSize[1],
                    )
                ) {
                    throw new RuntimeException('No se pudo redimensionar una imagen de la plantilla del PDF.');
                }

                $temporaryImagePath = 'facturacion/tmp/'.Str::uuid().'.png';
                $temporaryImagePaths[] = $temporaryImagePath;
                if (! imagepng($resizedImage, Storage::disk('local')->path($temporaryImagePath))) {
                    throw new RuntimeException('No se pudo guardar una imagen optimizada para el PDF.');
                }

                $drawing->setPath(Storage::disk('local')->path($temporaryImagePath));
                $drawing->setResizeProportional(false);
                $drawing->setWidth($displayWidth);
                $drawing->setHeight($displayHeight);
            } finally {
                unset($sourceImage, $resizedImage);
            }
        }
    }

    /**
     * @param  Collection<int, BillingRecord>  $records
     */
    private function populateOfficeSheet(Worksheet $sheet, Collection $records): void
    {
        foreach ($records as $index => $record) {
            $workOrder = $record->workOrder;
            $row = $index + 4;
            $values = [
                'A' => $workOrder->folio,
                'B' => Date::PHPToExcel(now()),
                'C' => $workOrder->repair_type,
                'D' => $this->excelDate($workOrder->ot_date),
                'E' => $workOrder->work_order_number,
                'F' => $workOrder->request_number,
                'G' => $workOrder->rdc_number,
                'H' => $record->office_sequence,
                'I' => $record->invoice_number,
                'J' => $this->excelDate($record->invoice_date),
                'K' => $workOrder->workshop_name,
                'L' => $workOrder->cost_center,
                'M' => $workOrder->repair_budget,
                'N' => $workOrder->verification_budget,
                'O' => $this->numericValue($workOrder->repair_amount),
                'P' => $this->numericValue($workOrder->verification_amount),
                'Q' => $this->numericValue($workOrder->total_amount),
                'R' => $record->applicant,
                'S' => $record->manual_odometer ?? $workOrder->odometer,
                'T' => $workOrder->license_plate,
                'U' => $workOrder->make,
                'V' => $workOrder->line,
                'W' => $workOrder->inventory_number,
                'X' => $workOrder->serial_number,
                'Y' => $workOrder->model,
                'Z' => $workOrder->cylinders,
                'AA' => $workOrder->vendor_name,
                'AB' => $workOrder->holding,
                'AC' => $workOrder->repair_detail,
                'AD' => $workOrder->cost_center_type,
                'AE' => $workOrder->project,
                'AF' => $record->reviewer_abbreviation,
                'AG' => $record->validated_by,
            ];

            foreach ($values as $column => $value) {
                $this->setCellValue($sheet, $column.$row, $value);
            }
        }
    }

    private function setCellValue(Worksheet $sheet, string $coordinate, mixed $value): void
    {
        $sheet->getCell($coordinate)->setValueExplicit($value, $this->cellDataType($value));
    }

    private function cellDataType(mixed $value): string
    {
        return match (true) {
            $value === null => DataType::TYPE_NULL,
            is_bool($value) => DataType::TYPE_BOOL,
            is_int($value), is_float($value) => DataType::TYPE_NUMERIC,
            default => DataType::TYPE_STRING,
        };
    }

    private function excelDate(?string $value): ?float
    {
        return $value === null || trim($value) === ''
            ? null
            : Date::PHPToExcel(Carbon::parse($value));
    }

    private function numericValue(?string $value): float|string|null
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $normalized = str_replace(',', '', trim($value));

        return is_numeric($normalized) ? (float) $normalized : $value;
    }

    /**
     * @param  list<int>  $recordIds
     * @return Collection<int, BillingRecord>
     */
    private function editorRecords(array $recordIds): Collection
    {
        $records = BillingRecord::query()
            ->with('workOrder')
            ->whereIn('id', $recordIds)
            ->orderBy('id')
            ->get();

        return $records;
    }

    /**
     * @param  Collection<int, BillingRecord>  $records
     */
    private function assertEditorRecordBoundary(
        Collection $records,
        int $expectedCount,
        ?string $expectedSequence = null,
    ): string {
        if ($records->isEmpty() || $records->count() !== $expectedCount) {
            throw ValidationException::withMessages([
                'billing_record_ids' => 'Uno o más registros de facturación ya no están disponibles.',
            ]);
        }

        $officeSequence = (string) ($records->first()?->office_sequence ?? '');
        if ($officeSequence === '' || ! ctype_digit($officeSequence)) {
            throw ValidationException::withMessages([
                'billing_record_ids' => 'Captura un número de OFICIO numérico antes de editar el documento.',
            ]);
        }
        if ($expectedSequence !== null && $officeSequence !== $expectedSequence) {
            throw ValidationException::withMessages([
                'billing_record_ids' => 'Los registros no corresponden al número de OFICIO del documento.',
            ]);
        }
        if ($records->contains(fn (BillingRecord $record): bool => $record->office_sequence !== $officeSequence)) {
            throw ValidationException::withMessages([
                'billing_record_ids' => 'Un oficio solo puede incluir registros con el mismo número de OFICIO.',
            ]);
        }
        if ($records->contains(fn (BillingRecord $record): bool => $record->workOrder === null)) {
            throw ValidationException::withMessages([
                'billing_record_ids' => 'Todos los registros del oficio deben tener una orden de trabajo asociada.',
            ]);
        }

        return $officeSequence;
    }

    /**
     * @param  Collection<int, BillingRecord>  $records
     */
    private function enrichEditorRecords(Collection $records): void
    {
        $workOrders = $records
            ->map(fn (BillingRecord $record) => $record->workOrder)
            ->filter()
            ->all();
        $this->vehicleCatalog->enrich($workOrders);
    }
}
