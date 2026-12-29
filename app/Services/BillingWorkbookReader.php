<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BillingWorkbookReader
{
    public const REQUIRED_SHEETS = [
        'CC',
        'T',
        'REVISORES',
        'AFECTA',
        'BZ',
        'P',
        'OT',
        'NUMERO_DE_OFICIO',
        'OFICIO',
        'DATOS',
        'SOLICITUD',
    ];

    public const OT_HEADERS = [
        'NO',
        'FECHA OT',
        'OT',
        'SOLICITUD',
        'RDC',
        'FECHA DE RDC',
        'PLACA',
        'MARCA',
        'LINEA',
        'MODELO',
        'CL',
        'KM',
        'RAZON SOCIAL',
        'CENTRO DE COSTOS',
        'IMPORTE DE REPARACION',
        'IMPORTE DE VERIFICACION',
        'IMPORTE TOTAL',
        'MES',
        'NOMBRE DEL TALLER',
        'HOLDING',
        'TIPO DE REPARACION',
        'ESPECIFICO DE REPARACION',
        'RESGUARDO',
        'SERIE',
        'TIPO',
        'AUX',
        'PRESUPUESTO REPARACIONES',
        'PRESUPUESTO VERIFICACIONES',
        'TOTAL PRESUPUESTO',
        '$ DESCUENTO DE PPTO',
        '$ FONDEO PPTO',
        'FONDEO DEL 14/05/2021',
        'TIPO CC',
        'PROYECTO',
    ];

    public const MATRIX_REQUIRED_HEADERS = [
        'RDC',
        'FECHA RDC',
        'REPARACION',
        'FECHA OT',
        'OT',
        'SOLICITUD',
        'PLACA',
        'IMPORTE',
        'VERIFICACION',
        'TOTAL',
        'CENTRO DE COSTO',
        'PROYECTO',
        'TALLER',
    ];

    private const MAX_MATRIX_COLUMNS = 100;

    /**
     * @return array{
     *     headers: list<string>,
     *     layout: 'complete_workbook'|'matrix_ot',
     *     rows_detected: int,
     *     last_source_row: int,
     *     duplicate_ot_numbers: int,
     *     duplicate_rows: int,
     *     sample: list<array<string, string|null>>,
     *     sheet_name?: string
     * }
     */
    public function preview(string $path): array
    {
        $sheetNames = $this->worksheetNames($path);
        if ($this->hasRequiredSheets($sheetNames)) {
            return $this->previewCompleteWorkbook($path);
        }

        $validMatrices = [];
        $incompleteMatrices = [];

        foreach ($sheetNames as $sheetName) {
            $candidate = $this->previewMatrixSheet($path, $sheetName);
            if ($candidate === null) {
                continue;
            }

            if ($candidate['preview'] !== null) {
                $validMatrices[] = $candidate['preview'];
            } else {
                $incompleteMatrices[] = $candidate;
            }
        }

        if (count($validMatrices) > 1) {
            throw ValidationException::withMessages([
                'file' => 'El archivo contiene más de una hoja con una matriz de OT. Deja solo una matriz para continuar.',
            ]);
        }

        if (count($validMatrices) === 1) {
            return $validMatrices[0];
        }

        if ($incompleteMatrices !== []) {
            usort(
                $incompleteMatrices,
                fn (array $left, array $right): int => count($left['missing']) <=> count($right['missing']),
            );
            $candidate = $incompleteMatrices[0];
            if ($candidate['issues'] !== []) {
                $message = implode(' ', $candidate['issues']);
            } else {
                $headerLabel = count($candidate['missing']) === 1
                    ? 'el encabezado obligatorio '
                    : 'los encabezados obligatorios ';
                $message = 'La matriz de OT no incluye '.$headerLabel.implode(', ', $candidate['missing']).'.';
            }

            throw ValidationException::withMessages(['file' => $message]);
        }

        $this->assertRequiredSheets($path);

        throw ValidationException::withMessages([
            'file' => 'El archivo no contiene una matriz de OT reconocible.',
        ]);
    }

    /**
     * @return array{
     *     headers: list<string>,
     *     layout: 'complete_workbook',
     *     rows_detected: int,
     *     last_source_row: int,
     *     duplicate_ot_numbers: int,
     *     duplicate_rows: int,
     *     sample: list<array<string, string|null>>
     * }
     */
    private function previewCompleteWorkbook(string $path): array
    {
        $this->assertRequiredSheets($path);
        $sheetName = $this->findSheetName($path, 'OT');
        $reader = $this->createReader($path, $sheetName);
        $reader->setReadFilter(new class implements IReadFilter
        {
            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $worksheetName === 'OT' && ($row <= 5 || $columnAddress === 'A');
            }
        });

        $spreadsheet = $reader->load($path);

        try {
            $sheet = $spreadsheet->getSheetByName($sheetName);
            if (! $sheet) {
                throw ValidationException::withMessages(['file' => 'No se encontró la hoja OT en el libro.']);
            }

            $headers = $this->headerRow($sheet, 1, count(self::OT_HEADERS));
            if ($headers !== self::OT_HEADERS) {
                throw ValidationException::withMessages([
                    'file' => 'Los encabezados de la hoja OT no coinciden con la matriz de facturación requerida.',
                ]);
            }

            $rowsDetected = 0;
            $lastSourceRow = 1;
            $duplicateOtNumbers = 0;
            $duplicateRows = 0;
            $seenOtNumbers = [];
            $sample = [];

            for ($rowNumber = 2; $rowNumber <= $sheet->getHighestDataRow(); $rowNumber++) {
                $number = $this->cellValue($sheet, "A{$rowNumber}", 'NO');
                if ($number === null || trim($number) === '') {
                    continue;
                }

                $rowsDetected++;
                $lastSourceRow = $rowNumber;
                $otNumber = trim($number);

                if (isset($seenOtNumbers[$otNumber])) {
                    $duplicateRows++;
                    if ($seenOtNumbers[$otNumber] === 1) {
                        $duplicateOtNumbers++;
                    }
                    $seenOtNumbers[$otNumber]++;
                } else {
                    $seenOtNumbers[$otNumber] = 1;
                }

                if ($rowNumber <= 5) {
                    $sample[] = $this->rowValues($sheet, $rowNumber, self::OT_HEADERS);
                }
            }

            return [
                'headers' => $headers,
                'layout' => 'complete_workbook',
                'rows_detected' => $rowsDetected,
                'last_source_row' => $lastSourceRow,
                'duplicate_ot_numbers' => $duplicateOtNumbers,
                'duplicate_rows' => $duplicateRows,
                'sample' => $sample,
            ];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @return array{
     *     missing: list<string>,
     *     issues: list<string>,
     *     preview: array<string, mixed>|null
     * }|null
     */
    private function previewMatrixSheet(string $path, string $sheetName): ?array
    {
        $reader = $this->createReader($path, $sheetName);
        $reader->setReadFilter(new class($sheetName) implements IReadFilter
        {
            public function __construct(private readonly string $sheetName) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $worksheetName === $this->sheetName && $row <= 5;
            }
        });
        $spreadsheet = $reader->load($path);

        try {
            $sheet = $spreadsheet->getSheetByName($sheetName);
            if (! $sheet) {
                return null;
            }

            $columnCount = min(
                Coordinate::columnIndexFromString($sheet->getHighestDataColumn()),
                self::MAX_MATRIX_COLUMNS,
            );
            $headers = $this->headerRow($sheet, 1, $columnCount);
            while ($headers !== [] && end($headers) === '') {
                array_pop($headers);
            }

            $normalizedHeaders = array_map($this->normalizeMatrixHeader(...), $headers);
            if (! in_array('OT', $normalizedHeaders, true)) {
                return null;
            }

            $missingHeaders = array_values(array_diff(self::MATRIX_REQUIRED_HEADERS, $normalizedHeaders));
            $issues = [];
            if (in_array('', $normalizedHeaders, true)) {
                $issues[] = 'La matriz contiene columnas sin encabezado entre sus datos.';
            }
            if (count(array_unique($normalizedHeaders)) !== count($normalizedHeaders)) {
                $issues[] = 'La matriz contiene encabezados repetidos; cada columna debe tener un nombre único.';
            }

            if ($missingHeaders !== [] || $issues !== []) {
                return [
                    'missing' => $missingHeaders,
                    'issues' => $issues,
                    'preview' => null,
                ];
            }

            $otColumnIndex = array_search('OT', $normalizedHeaders, true);
            if (! is_int($otColumnIndex)) {
                return [
                    'missing' => self::MATRIX_REQUIRED_HEADERS,
                    'issues' => [],
                    'preview' => null,
                ];
            }
            $otColumn = Coordinate::stringFromColumnIndex($otColumnIndex + 1);
            $highestDataRow = $this->worksheetRowCount($path, $sheetName);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        $reader = $this->createReader($path, $sheetName);
        $reader->setReadFilter(new class($sheetName, $otColumn) implements IReadFilter
        {
            public function __construct(
                private readonly string $sheetName,
                private readonly string $otColumn,
            ) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $worksheetName === $this->sheetName
                    && ($row <= 5 || $columnAddress === $this->otColumn);
            }
        });
        $spreadsheet = $reader->load($path);

        try {
            $sheet = $spreadsheet->getSheetByName($sheetName);
            if (! $sheet) {
                throw ValidationException::withMessages([
                    'file' => "No se encontró la hoja {$sheetName} en el libro.",
                ]);
            }

            $rowsDetected = 0;
            $lastSourceRow = 1;
            $duplicateOtNumbers = 0;
            $duplicateRows = 0;
            $seenOtNumbers = [];
            $sample = [];

            for ($rowNumber = 2; $rowNumber <= $highestDataRow; $rowNumber++) {
                $number = $this->cellValue($sheet, "{$otColumn}{$rowNumber}", 'OT');
                if ($number === null || trim($number) === '') {
                    continue;
                }

                $rowsDetected++;
                $lastSourceRow = $rowNumber;
                $otNumber = trim($number);

                if (isset($seenOtNumbers[$otNumber])) {
                    $duplicateRows++;
                    if ($seenOtNumbers[$otNumber] === 1) {
                        $duplicateOtNumbers++;
                    }
                    $seenOtNumbers[$otNumber]++;
                } else {
                    $seenOtNumbers[$otNumber] = 1;
                }

                if ($rowNumber <= 5) {
                    $sample[] = $this->rowValues($sheet, $rowNumber, $normalizedHeaders);
                }
            }

            return [
                'missing' => [],
                'issues' => [],
                'preview' => [
                    'headers' => $normalizedHeaders,
                    'layout' => 'matrix_ot',
                    'sheet_name' => $sheetName,
                    'rows_detected' => $rowsDetected,
                    'last_source_row' => $lastSourceRow,
                    'duplicate_ot_numbers' => $duplicateOtNumbers,
                    'duplicate_rows' => $duplicateRows,
                    'sample' => $sample,
                ],
            ];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @return array{headers: list<string>, rows: list<array{source_row: int, values: array<string, string|null>}>}
     */
    public function readRows(
        string $path,
        string $sheetName,
        int $headerRow,
        int $startRow,
        int $endRow,
        int $columnCount,
    ): array {
        $actualSheetName = $this->findSheetName($path, $sheetName);
        $reader = $this->createReader($path, $actualSheetName);
        $reader->setReadFilter(new class($actualSheetName, $headerRow, $startRow, $endRow) implements IReadFilter
        {
            public function __construct(
                private readonly string $sheetName,
                private readonly int $headerRow,
                private readonly int $startRow,
                private readonly int $endRow,
            ) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $worksheetName === $this->sheetName
                    && ($row === $this->headerRow || ($row >= $this->startRow && $row <= $this->endRow));
            }
        });
        $spreadsheet = $reader->load($path);

        try {
            $sheet = $spreadsheet->getSheetByName($actualSheetName);
            if (! $sheet) {
                throw ValidationException::withMessages(['file' => "No se encontró la hoja {$sheetName} en el libro."]);
            }

            $headers = $this->headerRow($sheet, $headerRow, $columnCount);
            $rows = [];

            for ($rowNumber = $startRow; $rowNumber <= $endRow; $rowNumber++) {
                $values = [];
                $hasData = false;

                for ($column = 1; $column <= $columnCount; $column++) {
                    $columnAddress = Coordinate::stringFromColumnIndex($column);
                    $header = $headers[$column - 1] ?? $columnAddress;
                    $value = $this->cellValue($sheet, "{$columnAddress}{$rowNumber}", $header);
                    $values[$columnAddress] = $value;
                    $hasData = $hasData || ($value !== null && $value !== '');
                }

                if ($hasData) {
                    $rows[] = ['source_row' => $rowNumber, 'values' => $values];
                }
            }

            return ['headers' => $headers, 'rows' => $rows];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function lastDataRow(string $path, string $sheetName, string $keyColumn, int $headerRow): int
    {
        $actualSheetName = $this->findSheetName($path, $sheetName);
        $reader = $this->createReader($path, $actualSheetName);
        $reader->setReadFilter(new class($actualSheetName, $keyColumn, $headerRow) implements IReadFilter
        {
            public function __construct(
                private readonly string $sheetName,
                private readonly string $keyColumn,
                private readonly int $headerRow,
            ) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $worksheetName === $this->sheetName
                    && ($row === $this->headerRow || $columnAddress === $this->keyColumn);
            }
        });
        $spreadsheet = $reader->load($path);

        try {
            $sheet = $spreadsheet->getSheetByName($actualSheetName);
            if (! $sheet) {
                throw ValidationException::withMessages(['file' => "No se encontró la hoja {$sheetName} en el libro."]);
            }

            $lastRow = $headerRow;
            for ($rowNumber = $headerRow + 1; $rowNumber <= $sheet->getHighestDataRow(); $rowNumber++) {
                $value = $this->cellValue($sheet, "{$keyColumn}{$rowNumber}", $keyColumn);
                if ($value !== null && trim($value) !== '') {
                    $lastRow = $rowNumber;
                }
            }

            return $lastRow;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function assertRequiredSheets(string $path): void
    {
        $sheetNames = $this->worksheetNames($path);
        $normalizedNames = array_map(mb_strtolower(...), $sheetNames);
        $missingSheets = array_values(array_filter(self::REQUIRED_SHEETS, function (string $sheetName) use ($normalizedNames): bool {
            return ! in_array(mb_strtolower($sheetName), $normalizedNames, true);
        }));

        if ($missingSheets !== []) {
            throw ValidationException::withMessages([
                'file' => 'Faltan hojas obligatorias: '.implode(', ', $missingSheets).'.',
            ]);
        }
    }

    /**
     * @param  list<string>  $sheetNames
     */
    private function hasRequiredSheets(array $sheetNames): bool
    {
        $normalizedNames = array_map(mb_strtolower(...), $sheetNames);

        foreach (self::REQUIRED_SHEETS as $sheetName) {
            if (! in_array(mb_strtolower($sheetName), $normalizedNames, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function worksheetNames(string $path): array
    {
        try {
            return IOFactory::createReaderForFile($path)->listWorksheetNames($path);
        } catch (ReaderException $exception) {
            throw ValidationException::withMessages(['file' => 'El archivo no contiene un libro de Excel válido.']);
        }
    }

    private function worksheetRowCount(string $path, string $sheetName): int
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            foreach ($reader->listWorksheetInfo($path) as $worksheetInfo) {
                if (mb_strtolower($worksheetInfo['worksheetName']) === mb_strtolower($sheetName)) {
                    return (int) $worksheetInfo['totalRows'];
                }
            }
        } catch (ReaderException $exception) {
            throw ValidationException::withMessages(['file' => 'El archivo no contiene un libro de Excel válido.']);
        }

        throw ValidationException::withMessages([
            'file' => "No se encontró la hoja {$sheetName} en el libro.",
        ]);
    }

    private function findSheetName(string $path, string $requestedName): string
    {
        $sheetNames = $this->worksheetNames($path);

        foreach ($sheetNames as $sheetName) {
            if (mb_strtolower($sheetName) === mb_strtolower($requestedName)) {
                return $sheetName;
            }
        }

        throw ValidationException::withMessages(['file' => "El libro debe contener una hoja {$requestedName}."]);
    }

    private function createReader(string $path, string $sheetName): IReader
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
        } catch (ReaderException $exception) {
            throw ValidationException::withMessages(['file' => 'El archivo no contiene un libro de Excel válido.']);
        }

        $reader->setLoadSheetsOnly([$sheetName]);
        $reader->setReadDataOnly(false);

        return $reader;
    }

    /**
     * @return list<string>
     */
    private function headerRow(Worksheet $sheet, int $rowNumber, int $columnCount): array
    {
        $headers = [];

        for ($column = 1; $column <= $columnCount; $column++) {
            $columnAddress = Coordinate::stringFromColumnIndex($column);
            $value = $this->cellValue($sheet, "{$columnAddress}{$rowNumber}", $columnAddress);
            $headers[] = trim((string) $value);
        }

        return $headers;
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, string|null>
     */
    private function rowValues(Worksheet $sheet, int $rowNumber, array $headers): array
    {
        $values = [];

        foreach ($headers as $index => $header) {
            $columnAddress = Coordinate::stringFromColumnIndex($index + 1);
            $values[$header] = $this->cellValue($sheet, "{$columnAddress}{$rowNumber}", $header);
        }

        return $values;
    }

    private function cellValue(Worksheet $sheet, string $coordinate, string $header): ?string
    {
        $cell = $sheet->getCell($coordinate);
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        if ($value === null || $value === '') {
            return null;
        }

        if (in_array($header, ['FECHA OT', 'FECHA DE RDC', 'FECHA RDC'], true) && is_numeric($value)) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        if (! $cell->isFormula() && is_numeric($value) && in_array($header, [
            'NO', 'OT', 'SOLICITUD', 'RDC', 'PLACA', 'RESGUARDO', 'SERIE', 'PROYECTO',
        ], true)) {
            $formattedValue = trim((string) $cell->getFormattedValue());
            if (in_array($header, ['SOLICITUD', 'PROYECTO'], true)) {
                return preg_replace('/\.0+$/', '', $formattedValue) ?? $formattedValue;
            }

            return $formattedValue;
        }

        if (is_float($value)) {
            return sprintf('%.15g', $value);
        }

        return (string) $value;
    }

    private function normalizeMatrixHeader(string $header): string
    {
        $normalized = Str::ascii(mb_strtoupper(trim($header)));
        $normalized = preg_replace('/[^A-Z0-9]+/', ' ', $normalized);

        return trim(preg_replace('/\s+/', ' ', $normalized) ?? $normalized);
    }
}
