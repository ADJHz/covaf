<?php

namespace App\Services;

use App\Models\BillingCatalogItem;
use App\Models\BillingImport;
use App\Models\BillingImportError;
use App\Models\BillingWorkOrder;
use App\Models\User;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use RuntimeException;
use Throwable;

class BillingImportService
{
    private const CHUNK_SIZE = 500;

    /**
     * @var array<string, array{header_row: int, first_row: int, columns: int}>
     */
    private const CATALOG_SHEETS = [
        'CC' => ['header_row' => 1, 'first_row' => 2, 'columns' => 6],
        'T' => ['header_row' => 1, 'first_row' => 2, 'columns' => 4],
        'REVISORES' => ['header_row' => 1, 'first_row' => 2, 'columns' => 2],
        'AFECTA' => ['header_row' => 3, 'first_row' => 4, 'columns' => 8],
        'BZ' => ['header_row' => 1, 'first_row' => 1, 'columns' => 3],
        'P' => ['header_row' => 1, 'first_row' => 2, 'columns' => 23],
    ];

    /**
     * @var array<string, string>
     */
    private const WORK_ORDER_FIELDS = [
        'NO' => 'source_number',
        'FECHA OT' => 'ot_date',
        'OT' => 'work_order_number',
        'SOLICITUD' => 'request_number',
        'RDC' => 'rdc_number',
        'FECHA DE RDC' => 'rdc_date',
        'PLACA' => 'license_plate',
        'MARCA' => 'make',
        'LINEA' => 'line',
        'MODELO' => 'model',
        'CL' => 'cylinders',
        'KM' => 'odometer',
        'RAZON SOCIAL' => 'vendor_name',
        'CENTRO DE COSTOS' => 'cost_center',
        'IMPORTE DE REPARACION' => 'repair_amount',
        'IMPORTE DE VERIFICACION' => 'verification_amount',
        'IMPORTE TOTAL' => 'total_amount',
        'MES' => 'month',
        'NOMBRE DEL TALLER' => 'workshop_name',
        'HOLDING' => 'holding',
        'TIPO DE REPARACION' => 'repair_type',
        'ESPECIFICO DE REPARACION' => 'repair_detail',
        'RESGUARDO' => 'inventory_number',
        'SERIE' => 'serial_number',
        'TIPO' => 'vehicle_type',
        'AUX' => 'auxiliary',
        'PRESUPUESTO REPARACIONES' => 'repair_budget',
        'PRESUPUESTO VERIFICACIONES' => 'verification_budget',
        'TOTAL PRESUPUESTO' => 'total_budget',
        '$ DESCUENTO DE PPTO' => 'budget_discount',
        '$ FONDEO PPTO' => 'budget_funding',
        'FONDEO DEL 14/05/2021' => 'funding_2021_05_14',
        'TIPO CC' => 'cost_center_type',
        'PROYECTO' => 'project',
    ];

    /**
     * @var array<string, string>
     */
    private const MATRIX_WORK_ORDER_FIELDS = [
        'NO' => 'source_number',
        'FECHA OT' => 'ot_date',
        'OT' => 'work_order_number',
        'SOLICITUD' => 'request_number',
        'RDC' => 'rdc_number',
        'FECHA RDC' => 'rdc_date',
        'PLACA' => 'license_plate',
        'REPARACION' => 'repair_detail',
        'IMPORTE' => 'repair_amount',
        'VERIFICACION' => 'verification_amount',
        'TOTAL' => 'total_amount',
        'CENTRO DE COSTO' => 'cost_center',
        'PROYECTO' => 'project',
        'TALLER' => 'vendor_name',
    ];

    public function __construct(private readonly BillingWorkbookReader $workbookReader) {}

    /**
     * @return array{import: BillingImport, preview: array<string, mixed>}
     */
    public function createPreview(UploadedFile $file, User $user): array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $path = $file->storeAs('facturacion/imports', Str::uuid().'.'.$extension, 'local');

        if ($path === false) {
            throw new RuntimeException('No fue posible guardar el libro para su revisión.');
        }

        try {
            $preview = $this->workbookReader->preview(Storage::disk('local')->path($path));
        } catch (ValidationException $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        $import = BillingImport::create([
            'user_id' => $user->id,
            'file_name' => $file->getClientOriginalName(),
            'source_path' => $path,
            'status' => 'preview',
            'strategy' => $preview['layout'] === 'matrix_ot' ? 'matrix_ot' : 'skip_exact_rows',
            'rows_detected' => $preview['rows_detected'],
            'last_source_row' => $preview['last_source_row'],
            'source_headers' => $preview['layout'] === 'matrix_ot'
                ? ['sheet_name' => $preview['sheet_name'], 'headers' => $preview['headers']]
                : $preview['headers'],
        ]);

        return ['import' => $import, 'preview' => $preview];
    }

    public function process(int $importId): void
    {
        $import = BillingImport::query()->findOrFail($importId);

        if ($import->status !== 'queued') {
            throw new RuntimeException("La importación {$import->id} no está en estado de cola.");
        }

        $path = Storage::disk('local')->path($import->source_path);
        if (! is_file($path)) {
            throw new RuntimeException('No se encontró el archivo original de la importación.');
        }

        $import->update([
            'status' => 'processing',
            'started_at' => now(),
            'failure_message' => null,
        ]);

        $isMatrixImport = $import->strategy === 'matrix_ot';
        $matrixSource = $isMatrixImport ? $import->source_headers : null;
        if ($isMatrixImport && (
            ! is_array($matrixSource)
            || ! is_string($matrixSource['sheet_name'] ?? null)
            || ! is_array($matrixSource['headers'] ?? null)
        )) {
            throw new RuntimeException('La importación de matriz no conserva la hoja y los encabezados originales.');
        }

        $sheetName = $isMatrixImport ? $matrixSource['sheet_name'] : 'OT';
        $headers = $isMatrixImport ? $matrixSource['headers'] : BillingWorkbookReader::OT_HEADERS;
        if (count($headers) !== count(array_unique($headers))) {
            throw new RuntimeException('La importación contiene encabezados duplicados y no se puede procesar.');
        }

        $catalogStats = $isMatrixImport ? [] : $this->importCatalogs($import, $path);
        $catalogItemsCount = array_sum(array_column($catalogStats, 'imported'));
        $counts = [
            'processed_rows' => 0,
            'imported_rows' => 0,
            'skipped_rows' => 0,
            'error_rows' => 0,
        ];

        for ($startRow = 2; $startRow <= $import->last_source_row; $startRow += self::CHUNK_SIZE) {
            $endRow = min($startRow + self::CHUNK_SIZE - 1, $import->last_source_row);
            $chunk = $this->workbookReader->readRows(
                $path,
                $sheetName,
                1,
                $startRow,
                $endRow,
                count($headers),
            );
            $insertRows = [];
            $errors = [];

            foreach ($chunk['rows'] as $row) {
                $cells = $row['values'];
                $valuesByHeader = array_combine($headers, array_values($cells));
                if (! is_array($valuesByHeader)) {
                    $errors[] = [
                        'billing_import_id' => $import->id,
                        'source_row' => $row['source_row'],
                        'field' => 'OT',
                        'message' => 'No fue posible asociar la fila con los encabezados de OT.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    continue;
                }

                $workOrderNumber = $valuesByHeader['OT'] ?? null;
                $sourceNumber = $isMatrixImport
                    ? ($valuesByHeader['NO'] ?? $workOrderNumber)
                    : ($cells['A'] ?? null);

                if ($isMatrixImport && ($workOrderNumber === null || trim($workOrderNumber) === '')) {
                    continue;
                }

                if ($sourceNumber === null || trim($sourceNumber) === '') {
                    if (count(array_filter($cells, fn (?string $value): bool => $value !== null && $value !== '')) > 0) {
                        $errors[] = [
                            'billing_import_id' => $import->id,
                            'source_row' => $row['source_row'],
                            'field' => 'NO',
                            'message' => 'La fila tiene datos, pero no contiene el identificador de origen.',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }

                    continue;
                }

                $sourceHash = hash('sha256', json_encode([
                    'sheet' => $sheetName,
                    'row' => $row['source_row'],
                    'values' => $valuesByHeader,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

                $model = [
                    'import_id' => $import->id,
                    'source_row' => $row['source_row'],
                    'source_hash' => $sourceHash,
                ];
                $fieldMap = $isMatrixImport ? self::MATRIX_WORK_ORDER_FIELDS : self::WORK_ORDER_FIELDS;
                foreach ($fieldMap as $header => $field) {
                    $model[$field] = $valuesByHeader[$header] ?? null;
                }
                if ($isMatrixImport) {
                    $model['source_number'] = $sourceNumber;
                    $model['workshop_name'] = $valuesByHeader['TALLER'] ?? null;
                }
                $insertRows[] = $model + ['created_at' => now(), 'updated_at' => now()];
            }

            $hashes = array_column($insertRows, 'source_hash');
            $existingHashes = BillingWorkOrder::query()
                ->whereIn('source_hash', $hashes)
                ->pluck('source_hash')
                ->all();
            $existingLookup = array_fill_keys($existingHashes, true);
            $newRows = [];

            foreach ($insertRows as $insertRow) {
                if (isset($existingLookup[$insertRow['source_hash']])) {
                    $counts['skipped_rows']++;

                    continue;
                }

                $newRows[] = $insertRow;
            }

            foreach (array_chunk($newRows, 200) as $batch) {
                BillingWorkOrder::query()->insert($batch);
            }

            $counts['processed_rows'] += count($insertRows) + count($errors);
            $counts['imported_rows'] += count($newRows);
            $counts['error_rows'] += count($errors);

            if ($errors !== []) {
                BillingImportError::query()->insert($errors);
            }

            $import->update($counts + ['catalog_items_count' => $catalogItemsCount]);
        }

        $errorReportPath = $this->writeErrorReport($import);
        $import->update([
            'status' => 'completed',
            'completed_at' => now(),
            'error_report_path' => $errorReportPath,
            'catalog_items_count' => $catalogItemsCount,
        ]);
    }

    /**
     * @return array{
     *     import_id: int,
     *     catalogs: array<string, array{processed: int, imported: int, skipped: int}>
     * }
     */
    public function importCatalogsFromFile(string $sourcePath): array
    {
        $extension = mb_strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw new RuntimeException('No se encontró un archivo Excel legible en la ruta indicada.');
        }
        if (! in_array($extension, ['xlsx', 'xlsm'], true)) {
            throw new RuntimeException('El archivo debe tener extensión .xlsx o .xlsm.');
        }

        $storedPath = Storage::disk('local')->putFileAs(
            'facturacion/imports',
            new File($sourcePath),
            Str::uuid().'.'.$extension,
        );
        if ($storedPath === false) {
            throw new RuntimeException('No fue posible guardar una copia privada del libro para la importación.');
        }

        $import = BillingImport::create([
            'file_name' => basename($sourcePath),
            'source_path' => $storedPath,
            'status' => 'processing',
            'strategy' => 'catalogs_only',
            'started_at' => now(),
        ]);

        try {
            $catalogStats = $this->importCatalogs(
                $import,
                Storage::disk('local')->path($storedPath),
            );
            $processedRows = array_sum(array_column($catalogStats, 'processed'));
            $importedRows = array_sum(array_column($catalogStats, 'imported'));
            $skippedRows = array_sum(array_column($catalogStats, 'skipped'));

            $import->update([
                'status' => 'completed',
                'rows_detected' => $processedRows,
                'processed_rows' => $processedRows,
                'imported_rows' => $importedRows,
                'skipped_rows' => $skippedRows,
                'catalog_items_count' => $importedRows,
                'completed_at' => now(),
            ]);

            return [
                'import_id' => $import->id,
                'catalogs' => $catalogStats,
            ];
        } catch (Throwable $exception) {
            $import->update([
                'status' => 'failed',
                'failure_message' => Str::limit($exception->getMessage(), 2000),
                'completed_at' => now(),
            ]);

            throw $exception;
        }
    }

    /**
     * @return array<string, array{processed: int, imported: int, skipped: int}>
     */
    private function importCatalogs(BillingImport $import, string $path): array
    {
        $lastRows = [];
        foreach (self::CATALOG_SHEETS as $catalogKey => $definition) {
            $lastRows[$catalogKey] = $this->workbookReader->lastDataRow(
                $path,
                $catalogKey,
                'A',
                $definition['header_row'],
            );
        }

        $catalogStats = array_fill_keys(array_keys(self::CATALOG_SHEETS), [
            'processed' => 0,
            'imported' => 0,
            'skipped' => 0,
        ]);
        foreach (self::CATALOG_SHEETS as $catalogKey => $definition) {
            $lastRow = $lastRows[$catalogKey];

            for ($startRow = $definition['first_row']; $startRow <= $lastRow; $startRow += self::CHUNK_SIZE) {
                $endRow = min($startRow + self::CHUNK_SIZE - 1, $lastRow);
                $chunk = $this->workbookReader->readRows(
                    $path,
                    $catalogKey,
                    $definition['header_row'],
                    $startRow,
                    $endRow,
                    $definition['columns'],
                );
                $insertRows = [];

                foreach ($chunk['rows'] as $row) {
                    $attributes = $this->catalogAttributes($catalogKey, $chunk['headers'], $row['values']);
                    if (count(array_filter($attributes, fn (?string $value): bool => $value !== null && $value !== '')) === 0) {
                        continue;
                    }

                    $sourceHash = hash('sha256', json_encode([
                        'catalog' => $catalogKey,
                        'row' => $row['source_row'],
                        'attributes' => $attributes,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                    $values = array_values(array_filter($attributes, fn (?string $value): bool => $value !== null && $value !== ''));
                    $reviewer = $catalogKey === 'REVISORES';

                    $insertRows[] = [
                        'import_id' => $import->id,
                        'catalog_key' => $catalogKey,
                        'source_row' => $row['source_row'],
                        'source_hash' => $sourceHash,
                        'code' => $reviewer ? ($row['values']['A'] ?? null) : null,
                        'label' => $reviewer ? ($row['values']['B'] ?? null) : ($values[0] ?? null),
                        'search_text' => implode(' ', $values),
                        'attributes' => json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                $hashes = array_column($insertRows, 'source_hash');
                $existingHashes = BillingCatalogItem::query()
                    ->where('catalog_key', $catalogKey)
                    ->whereIn('source_hash', $hashes)
                    ->pluck('source_hash')
                    ->all();
                $existingLookup = array_fill_keys($existingHashes, true);
                $newRows = array_values(array_filter(
                    $insertRows,
                    fn (array $row): bool => ! isset($existingLookup[$row['source_hash']]),
                ));

                foreach (array_chunk($newRows, 200) as $batch) {
                    BillingCatalogItem::query()->insert($batch);
                }

                $catalogStats[$catalogKey]['processed'] += count($insertRows);
                $catalogStats[$catalogKey]['imported'] += count($newRows);
                $catalogStats[$catalogKey]['skipped'] += count($insertRows) - count($newRows);
            }
        }

        BillingVehicleCatalogService::forgetCatalogs();

        return $catalogStats;
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, string|null>  $cells
     * @return array<string, string|null>
     */
    private function catalogAttributes(string $catalogKey, array $headers, array $cells): array
    {
        $attributes = [];

        foreach ($headers as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $key = $catalogKey === 'BZ' ? $column : (trim($header) !== '' ? trim($header) : "COLUMNA_{$column}");

            if (array_key_exists($key, $attributes)) {
                $key .= " ({$column})";
            }

            $attributes[$key] = $cells[$column] ?? null;
        }

        return $attributes;
    }

    private function writeErrorReport(BillingImport $import): ?string
    {
        if ($import->errors()->doesntExist()) {
            return null;
        }

        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new RuntimeException('No se pudo crear el reporte de errores.');
        }

        fputcsv($stream, ['Fila de origen', 'Campo', 'Error']);
        foreach ($import->errors()->orderBy('source_row')->get(['source_row', 'field', 'message']) as $error) {
            fputcsv($stream, [$error->source_row, $error->field, $error->message]);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        if ($contents === false) {
            throw new RuntimeException('No se pudo leer el reporte de errores generado.');
        }

        $path = "facturacion/imports/{$import->id}/errores.csv";
        if (! Storage::disk('local')->put($path, $contents)) {
            throw new RuntimeException('No se pudo guardar el reporte de errores.');
        }

        return $path;
    }
}
