<?php

namespace App\Services;

use App\Models\BillingDocument;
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

    public function __construct(
        private readonly BillingVehicleCatalogService $vehicleCatalog,
        private readonly BillingOfficePdfRenderer $officePdfRenderer,
    ) {}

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
            'authorizedProvider' => $workOrder->vendor_name ?: $workOrder->workshop_name,
        ])->render();

        $pdf = new \Dompdf\Dompdf;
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
}
