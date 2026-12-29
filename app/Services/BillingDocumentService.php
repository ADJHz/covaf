<?php

namespace App\Services;

use App\Models\BillingDocument;
use App\Models\BillingImport;
use App\Models\BillingRecord;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Pdf\Dompdf;
use RuntimeException;
use Throwable;
use ZipArchive;

class BillingDocumentService
{
    private const OFFICE_NUMBER_PREFIX = '20603000030000L/DSGAL/';

    public function __construct(private readonly BillingVehicleCatalogService $vehicleCatalog) {}

    /**
     * @param  list<int>  $recordIds
     */
    public function generate(string $documentType, array $recordIds, User $user): BillingDocument
    {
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

        $template = BillingImport::query()
            ->where('status', 'completed')
            ->latest('id')
            ->first();

        if (! $template || ! Storage::disk('local')->exists($template->source_path)) {
            throw ValidationException::withMessages([
                'template' => 'Primero importa un libro de facturación válido para usar sus formatos oficiales.',
            ]);
        }

        Storage::disk('local')->makeDirectory('facturacion/tmp');
        $temporaryWorkbookPath = 'facturacion/tmp/'.Str::uuid().'.xlsm';
        $temporaryPdfPath = 'facturacion/tmp/'.Str::uuid().'.pdf';
        $temporaryWorkbook = Storage::disk('local')->path($temporaryWorkbookPath);
        $temporaryPdf = Storage::disk('local')->path($temporaryPdfPath);

        try {
            $lastRow = $documentType === 'oficio' ? 3 + $records->count() : 116;
            $sheetName = $documentType === 'oficio' ? 'OFICIO' : 'SOLICITUD';
            $this->createSanitizedWorkbookCopy(
                Storage::disk('local')->path($template->source_path),
                $temporaryWorkbook,
                $sheetName,
                $lastRow,
            );

            $reader = IOFactory::createReaderForFile($temporaryWorkbook);
            $reader->setLoadSheetsOnly([$sheetName]);
            $reader->setReadDataOnly(false);
            $spreadsheet = $reader->load($temporaryWorkbook);

            try {
                $sheet = $spreadsheet->getSheetByName($sheetName);
                if (! $sheet) {
                    throw new RuntimeException("No se pudo cargar la hoja {$sheetName} de la plantilla.");
                }

                $this->replaceCachedFormulas($sheet);
                if ($documentType === 'oficio') {
                    $this->populateOfficeSheet($sheet, $records);
                } else {
                    $this->populateRequestSheet($sheet, $records->first(), $officeSequence);
                }

                $writer = new Dompdf($spreadsheet);
                $writer->setSheetIndex(0);
                $writer->setPreCalculateFormulas(false);
                $writer->save($temporaryPdf);
            } finally {
                $spreadsheet->disconnectWorksheets();
            }

            $pdfContents = file_get_contents($temporaryPdf);
            if ($pdfContents === false || $pdfContents === '') {
                throw new RuntimeException('No se pudo crear el archivo PDF del documento.');
            }

            return $this->storeVersion(
                $documentType,
                $officeSequence,
                $records,
                $template,
                $user,
                $pdfContents,
            );
        } finally {
            Storage::disk('local')->delete([$temporaryWorkbookPath, $temporaryPdfPath]);
        }
    }

    /**
     * @param  Collection<int, BillingRecord>  $records
     */
    private function storeVersion(
        string $documentType,
        string $officeSequence,
        Collection $records,
        BillingImport $template,
        User $user,
        string $pdfContents,
    ): BillingDocument {
        $year = (int) now()->year;
        $officeNumber = self::OFFICE_NUMBER_PREFIX.$officeSequence.'/'.$year;
        $storedPath = null;

        try {
            return DB::transaction(function () use (
                $documentType,
                $officeSequence,
                $records,
                $template,
                $user,
                $pdfContents,
                $year,
                $officeNumber,
                &$storedPath,
            ): BillingDocument {
                BillingRecord::query()
                    ->where('office_sequence', $officeSequence)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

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
                    'template_import_id' => $template->id,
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
            $archive->close();
            $this->writeSanitizedWorksheet(
                $sourcePath,
                $worksheetPath,
                $temporaryXmlPath,
                'A1:'.$lastColumn.$lastRow,
                $lastRow,
            );

            if ($archive->open($temporaryPath) !== true) {
                throw new RuntimeException('No se pudo reabrir la copia temporal de la plantilla.');
            }

            if (! $archive->addFile($temporaryXmlPath, $worksheetPath)) {
                throw new RuntimeException('No se pudo guardar la copia optimizada de la plantilla.');
            }
        } finally {
            $archive->close();
            if (is_file($temporaryXmlPath)) {
                unlink($temporaryXmlPath);
            }
        }
    }

    private function writeSanitizedWorksheet(
        string $sourcePath,
        string $worksheetPath,
        string $temporaryXmlPath,
        string $dimension,
        int $lastRow,
    ): void {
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
        $skippedRowDepth = null;

        try {
            while ($reader->read()) {
                if ($skippedRowDepth !== null) {
                    if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $skippedRowDepth) {
                        $skippedRowDepth = null;
                    }

                    continue;
                }

                if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'row') {
                    preg_match('/\br="(\d+)"/', $reader->readOuterXML(), $rowMatch);
                    $rowNumber = (int) ($rowMatch[1] ?? 0);
                    if ($rowNumber > $lastRow) {
                        $skippedRowDepth = $reader->isEmptyElement ? null : $reader->depth;

                        continue;
                    }
                }

                $dimensionOverride = $reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'dimension'
                    ? $dimension
                    : null;
                $this->writeXmlNode($reader, $writer, $dimensionOverride);
            }

            $writer->endDocument();
            $writer->flush();
        } finally {
            $reader->close();
            $writer->flush();
        }
    }

    private function writeXmlNode(\XMLReader $reader, \XMLWriter $writer, ?string $dimensionOverride = null): void
    {
        switch ($reader->nodeType) {
            case \XMLReader::ELEMENT:
                $writer->startElement($reader->name);

                if ($reader->hasAttributes) {
                    $reader->moveToFirstAttribute();
                    do {
                        $value = $dimensionOverride !== null && $reader->name === 'ref'
                            ? $dimensionOverride
                            : $reader->value;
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
                $writer->writeWhitespace($reader->value);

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

    private function populateRequestSheet(Worksheet $sheet, ?BillingRecord $record, string $officeSequence): void
    {
        if (! $record) {
            throw new RuntimeException('No se encontró el registro seleccionado para generar la solicitud.');
        }

        $workOrder = $record->workOrder;
        $values = [
            'F6' => Date::PHPToExcel(now()),
            'H6' => self::OFFICE_NUMBER_PREFIX.$officeSequence.'/'.now()->year,
            'C10' => $workOrder->repair_type,
            'G10' => $workOrder->request_number,
            'C11' => $workOrder->work_order_number,
            'C13' => $record->applicant ?? '',
            'A17' => $workOrder->inventory_number,
            'D17' => $workOrder->license_plate,
            'E17' => $workOrder->make,
            'F17' => $workOrder->line,
            'G17' => $workOrder->model,
            'D19' => $workOrder->serial_number,
            'F19' => $workOrder->cylinders,
            'G19' => $record->manual_odometer ?? $workOrder->odometer,
            'A23' => $workOrder->cost_center,
            'D23' => $workOrder->repair_budget,
            'G23' => $this->numericValue($workOrder->repair_amount),
            'D24' => $workOrder->verification_budget,
            'G24' => $this->numericValue($workOrder->verification_amount),
            'G28' => $this->numericValue($workOrder->total_amount),
            'F28' => $record->invoice_number,
            'F29' => $this->excelDate($record->invoice_date),
            'C30' => $workOrder->vendor_name,
            'B40' => $record->reviewer_abbreviation,
            'B42' => $record->validated_by,
            'B98' => $record->folio,
            'C98' => $record->folio === null ? null : now()->year.'/'.$record->folio,
        ];

        $descriptionLines = [];
        if ($record->concept !== null && trim($record->concept) !== '') {
            $descriptionLines[] = 'Concepto: '.trim($record->concept);
        }
        if ($record->invoice_description !== null && trim($record->invoice_description) !== '') {
            $descriptionLines[] = 'Descripción: '.trim($record->invoice_description);
        }
        if ($descriptionLines !== []) {
            $label = trim((string) $sheet->getCell('A28')->getValue());
            $values['A28'] = implode("\n", array_filter([$label, ...$descriptionLines], fn (string $line): bool => $line !== ''));
        }

        foreach ($values as $coordinate => $value) {
            $this->setCellValue($sheet, $coordinate, $value);
        }

        if ($descriptionLines !== []) {
            $sheet->getStyle('A28')->getAlignment()->setWrapText(true);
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
}
