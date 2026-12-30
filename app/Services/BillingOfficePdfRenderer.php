<?php

namespace App\Services;

use App\Models\BillingRecord;
use App\Models\BillingWorkOrder;
use Dompdf\Dompdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use RuntimeException;

class BillingOfficePdfRenderer
{
    private const OFFICE_NUMBER_PREFIX = '20603000030000L/DSGAL/';

    public function __construct(
        private readonly BillingPdfStylesheetManager $pdfStylesheets,
    ) {}

    /**
     * @param  Collection<int, BillingRecord>  $records
     * @return array<string, mixed>
     */
    public function createEditorDocument(Collection $records, string $officeSequence): array
    {
        $summaryRows = $records
            ->groupBy(fn (BillingRecord $record): string => $this->holdingName($record))
            ->map(function (SupportCollection $holdingRecords, string $holding): array {
                $amountCents = $this->totalAmountCents($holdingRecords);

                return [
                    'holding' => $holding,
                    'invoiceCount' => $this->invoiceCount($holdingRecords),
                    'amount' => $this->formatAmount($amountCents),
                    'amountInWords' => $this->amountInWords($amountCents),
                ];
            })
            ->values();

        $summaryTableRows = $summaryRows
            ->map(fn (array $row, int $index): array => [
                'id' => 'vendor-'.$index,
                'cells' => [
                    (string) $row['invoiceCount'],
                    $row['holding'],
                    $row['amount'],
                    '('.$row['amountInWords'].')',
                ],
            ])
            ->all();
        $totalAmountCents = $this->totalAmountCents($records);
        $holdingNames = $records
            ->map(fn (BillingRecord $record): string => $this->holdingName($record))
            ->unique()
            ->implode(', ');

        $detailRows = [];
        foreach ($records->groupBy(fn (BillingRecord $record): string => $this->costCenterName($record)) as $costCenter => $costCenterRecords) {
            $displayedRepairTypes = [];
            $displayCostCenter = true;
            foreach ($costCenterRecords as $index => $record) {
                $workOrder = $this->workOrder($record);
                $repairType = trim((string) $workOrder->repair_type);
                $detailRows[] = [
                    'id' => 'detail-'.($record->id ?? $index),
                    'cells' => [
                        $displayCostCenter ? (string) $costCenter : '',
                        in_array($repairType, $displayedRepairTypes, true) ? '' : $repairType,
                        (string) ($workOrder->work_order_number ?: $workOrder->folio),
                        (string) ($workOrder->license_plate ?? ''),
                        (string) ($record->invoice_number ?? ''),
                        $this->formatInvoiceDate($record->invoice_date),
                        $this->formatAmount($this->recordAmountCents($record)),
                        '1',
                    ],
                ];
                $displayCostCenter = false;
                $displayedRepairTypes[] = $repairType;
            }
            $detailRows[] = [
                'id' => 'subtotal-'.count($detailRows),
                'cells' => [
                    'Total '.$costCenter,
                    '',
                    '',
                    '',
                    '',
                    '',
                    $this->formatAmount($this->totalAmountCents($costCenterRecords)),
                    (string) $this->invoiceCount($costCenterRecords),
                ],
            ];
        }
        $detailRows[] = [
            'id' => 'general-total',
            'cells' => [
                'Total general',
                '',
                '',
                '',
                '',
                '',
                $this->formatAmount($totalAmountCents),
                (string) $this->invoiceCount($records),
            ],
        ];

        $tableStyle = [
            'font_family' => 'DejaVu Sans',
            'font_size_pt' => 6.5,
            'color' => '#111111',
            'border_color' => '#555555',
            'border_width_pt' => 0.6,
            'header_background' => '#e8edf2',
        ];
        $summaryHeight = max(28, 13 + count($summaryTableRows) * 15);
        $detailTableHeight = min(204, 7 + count($detailRows) * 6);
        $signoffY = 176 + $summaryHeight;

        return [
            'schema_version' => 1,
            'page' => [
                'width_mm' => 215.9,
                'height_mm' => 279.4,
                'orientation' => 'portrait',
                'margins' => ['top' => 10, 'right' => 14, 'bottom' => 14, 'left' => 14],
            ],
            'elements' => [
                $this->imageElement('letterhead', 1, 14, 9, 187, 26, 'escudos.png'),
                $this->imageElement('front-ornament', 1, 14, 36, 187, 4, 'adorno1.png'),
                $this->textElement('annual-slogan', 1, 14, 42, 187, 7, '"2026. Año del Humanismo Mexicano en el Estado de México".', $this->textStyle(7, false, 'center')),
                $this->textElement('official-area', 1, 126, 51, 75, 14, 'Oficialía Mayor'.PHP_EOL.'Dirección de Servicios Generales'.PHP_EOL.'y Apoyo Logístico', $this->textStyle(7, true, 'right')),
                $this->textElement('office-number', 1, 126, 74, 75, 7, self::OFFICE_NUMBER_PREFIX.' '.$officeSequence.'/'.now()->year, $this->textStyle(8, true, 'right')),
                $this->textElement('date', 1, 100, 66, 101, 7, 'Toluca de Lerdo México a 29 de diciembre de 2026', $this->textStyle(8, true, 'right')),
                $this->textElement('recipient', 1, 14, 84, 105, 23, 'L.C. MAGALY DÍAZ SANTANA'.PHP_EOL.'ENCARGADA DE LA DIRECCIÓN DE FINANZAS'.PHP_EOL.'P R E S E N T E', $this->textStyle(8, true)),
                $this->textElement('salutation', 1, 14, 107, 187, 7, 'DISTINGUIDA LICENCIADA:', $this->textStyle(8, true)),
                $this->textElement(
                    'official-paragraph',
                    1,
                    14,
                    117,
                    187,
                    27,
                    'Por medio del presente, me permito solicitar atentamente se realicen las gestiones administrativas correspondientes para el trámite de pago de las facturas que se relacionan a continuación, derivadas de los servicios de mantenimiento y reparación efectuados a vehículos oficiales de esta Dependencia, conforme a las órdenes de trabajo y documentación soporte que se adjuntan.',
                    $this->textStyle(8, false, 'justify'),
                ),
                [
                    'id' => 'vendor-summary',
                    'type' => 'table',
                    'page' => 1,
                    'x' => 14,
                    'y' => 148,
                    'width' => 187,
                    'height' => $summaryHeight,
                    'columns' => [
                        ['id' => 'quantity', 'label' => 'Cantidad de Facturas', 'width_mm' => 31, 'header_group' => null],
                        ['id' => 'holding', 'label' => 'Razón Social', 'width_mm' => 48, 'header_group' => null],
                        ['id' => 'amount-number', 'label' => 'Importe', 'width_mm' => 25, 'header_group' => 'Importe'],
                        ['id' => 'amount-words', 'label' => 'Importe', 'width_mm' => 83, 'header_group' => 'Importe'],
                    ],
                    'rows' => $summaryTableRows,
                    'style' => array_replace($tableStyle, ['header_background' => 'transparent']),
                ],
                $this->textElement('closing', 1, 14, 151 + $summaryHeight + 4, 187, 15, 'Sin otro particular, agradezco la atención brindada y quedo a sus órdenes para cualquier aclaración relacionada con la documentación soporte.', $this->textStyle(8, false, 'justify')),
                $this->textElement(
                    'signoff',
                    1,
                    14,
                    $signoffY,
                    187,
                    7,
                    'ATENTAMENTE',
                    array_replace($this->textStyle(8, true), ['font_family' => 'Courier New', 'letter_spacing_pt' => 6]),
                ),
                $this->textElement(
                    'signature-name',
                    1,
                    14,
                    $signoffY + 20,
                    187,
                    7,
                    'JORGE F. FUENTES ZEPEDA',
                    array_replace($this->textStyle(9, true), ['font_family' => 'Courier New']),
                ),
                $this->textElement(
                    'signature-role',
                    1,
                    14,
                    $signoffY + 26,
                    187,
                    12,
                    'DIRECTOR DE SERVICIOS GENERALES'.PHP_EOL.'Y APOYO LOGÍSTICO',
                    array_replace($this->textStyle(8, true), ['font_family' => 'Courier New', 'line_height' => 1.35]),
                ),
                $this->textElement(
                    'cc-lines',
                    1,
                    14,
                    251,
                    187,
                    15,
                    'C.c.p.- C. José Concepción Delgado Dávila.- Jefe del Departamento de Contabilidad.'
                        .PHP_EOL.'Archivo/Minutario'
                        .PHP_EOL.'JFFZ/GARH/BRLP/TMG/lfm*',
                    array_replace($this->textStyle(5.5), ['line_height' => 1.35]),
                ),
                $this->textElement('front-sequence', 1, 160, 261, 41, 6, '', $this->textStyle(6.5, false, 'right')),
                $this->textElement(
                    'front-footer',
                    1,
                    14,
                    273,
                    187,
                    6,
                    'Calle 28 de Octubre s/n, Esq. Paseo Fidel Velázquez, Col. Vértice. C.P. 50150, Toluca, Estado de México.'
                        .PHP_EOL.'Tel.: 722 279 6200 Ext. 4069.',
                    array_replace($this->textStyle(6.5, false, 'center'), ['color' => '#666666']),
                ),
                $this->imageElement('detail-watermark', 2, 39, 67, 137, 142, 'oficio-watermark.png'),
                $this->imageElement('detail-letterhead', 2, 14, 8, 187, 25, 'escudos.png'),
                $this->imageElement('detail-ornament', 2, 14, 34, 187, 4, 'adorno1.png'),
                $this->textElement('detail-office-number', 2, 14, 42, 28, 8, $officeSequence, $this->textStyle(8, true)),
                $this->textElement('detail-holding', 2, 45, 42, 156, 8, $holdingNames, $this->textStyle(8)),
                [
                    'id' => 'detail-table',
                    'type' => 'table',
                    'page' => 2,
                    'x' => 14,
                    'y' => 52,
                    'width' => 187,
                    'height' => $detailTableHeight,
                    'columns' => [
                        ['id' => 'cost-center', 'label' => 'CENTRO DE COSTOS', 'width_mm' => 31],
                        ['id' => 'repair-type', 'label' => 'TIPO DE REPARACIÓN', 'width_mm' => 42],
                        ['id' => 'work-order', 'label' => 'OT', 'width_mm' => 22],
                        ['id' => 'plate', 'label' => 'PLACA', 'width_mm' => 21],
                        ['id' => 'invoice', 'label' => 'FACTURA', 'width_mm' => 19],
                        ['id' => 'invoice-date', 'label' => 'FECHA FACTURA', 'width_mm' => 18],
                        ['id' => 'amount', 'label' => 'IMPORTE', 'width_mm' => 20],
                        ['id' => 'count', 'label' => 'C/FAC', 'width_mm' => 14],
                    ],
                    'rows' => $detailRows,
                    'style' => [
                        'font_family' => 'DejaVu Sans',
                        'font_size_pt' => 5.5,
                        'color' => '#111111',
                        'border_color' => '#555555',
                        'border_width_pt' => 0.5,
                        'header_background' => '#d9e2f3',
                    ],
                ],
                $this->imageElement('detail-bottom-ornament', 2, 14, 269, 187, 4, 'adorno2.png'),
                $this->imageElement('front-watermark', 1, 39, 67, 137, 142, 'oficio-watermark.png'),
                $this->imageElement('front-bottom-ornament', 1, 14, 268, 187, 4.2, 'adorno2.png'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function renderDocument(array $document): string
    {
        $assets = [];
        foreach (['escudos.png', 'adorno1.png', 'adorno2.png', 'oficio-watermark.png'] as $asset) {
            $assets[$asset] = $this->publicImageDataUri($asset);
        }

        $html = view('billing.documents.editor', [
            'document' => $document,
            'assets' => $assets,
            'stylesheetDataUri' => $this->pdfStylesheets->dataUri('editor'),
        ])->render();

        $pdf = new Dompdf;
        $pdf->setPaper('letter', $document['page']['orientation']);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    /**
     * @param  Collection<int, BillingRecord>  $records
     */
    public function render(Collection $records, string $officeSequence): string
    {
        if ($records->isEmpty()) {
            throw new RuntimeException('No hay registros para generar el oficio.');
        }

        $summaryRows = $records
            ->groupBy(fn (BillingRecord $record): string => $this->vendorName($record))
            ->map(function (SupportCollection $vendorRecords, string $vendor): array {
                $amountCents = $this->totalAmountCents($vendorRecords);

                return [
                    'vendor' => $vendor,
                    'invoiceCount' => $this->invoiceCount($vendorRecords),
                    'amount' => $this->formatAmount($amountCents),
                    'amountInWords' => $this->amountInWords($amountCents),
                ];
            })
            ->values()
            ->all();

        $detailGroups = $records
            ->groupBy(fn (BillingRecord $record): string => $this->costCenterName($record))
            ->map(function (SupportCollection $costCenterRecords, string $costCenter): array {
                $rows = $costCenterRecords
                    ->map(function (BillingRecord $record): array {
                        $workOrder = $this->workOrder($record);

                        return [
                            'repairType' => $workOrder->repair_type ?? '',
                            'orderNumber' => $workOrder->work_order_number ?: $workOrder->folio,
                            'licensePlate' => $workOrder->license_plate ?? '',
                            'invoiceNumber' => $record->invoice_number ?? '',
                            'invoiceDate' => $this->formatInvoiceDate($record->invoice_date),
                            'amount' => $this->formatAmount($this->recordAmountCents($record)),
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'costCenter' => $costCenter,
                    'invoiceCount' => $this->invoiceCount($costCenterRecords),
                    'amount' => $this->formatAmount($this->totalAmountCents($costCenterRecords)),
                    'rows' => $rows,
                ];
            })
            ->values()
            ->all();

        $totalAmountCents = $this->totalAmountCents($records);
        $html = view('billing.documents.office', [
            'logoDataUri' => $this->publicImageDataUri('escudos.png'),
            'topOrnamentDataUri' => $this->publicImageDataUri('adorno1.png'),
            'bottomOrnamentDataUri' => $this->publicImageDataUri('adorno2.png'),
            'watermarkDataUri' => $this->publicImageDataUri('oficio-watermark.png'),
            'date' => Carbon::now()->locale('es')->translatedFormat('d \d\e F \d\e Y'),
            'officeNumber' => self::OFFICE_NUMBER_PREFIX.$officeSequence.'/'.now()->year,
            'summaryRows' => $summaryRows,
            'detailGroups' => $detailGroups,
            'totalInvoiceCount' => $this->invoiceCount($records),
            'totalAmount' => $this->formatAmount($totalAmountCents),
            'totalAmountInWords' => $this->amountInWords($totalAmountCents),
            'stylesheetDataUri' => $this->pdfStylesheets->dataUri('office'),
        ])->render();

        $pdf = new Dompdf;
        $pdf->setPaper('letter', 'portrait');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    private function publicImageDataUri(string $fileName): string
    {
        $contents = file_get_contents(public_path($fileName));
        if ($contents === false) {
            throw new RuntimeException("No se pudo leer el recurso público {$fileName} para el oficio.");
        }

        return 'data:image/png;base64,'.base64_encode($contents);
    }

    private function workOrder(BillingRecord $record): BillingWorkOrder
    {
        if (! $record->workOrder) {
            throw new RuntimeException('No se encontró una orden de trabajo asociada a un registro del oficio.');
        }

        return $record->workOrder;
    }

    private function vendorName(BillingRecord $record): string
    {
        $workOrder = $this->workOrder($record);
        $vendor = trim((string) ($workOrder->vendor_name ?: $workOrder->workshop_name));

        return $vendor !== '' ? $vendor : 'PROVEEDOR NO REGISTRADO';
    }

    private function holdingName(BillingRecord $record): string
    {
        $holding = trim((string) $this->workOrder($record)->holding);

        return $holding !== '' ? $holding : $this->vendorName($record);
    }

    private function costCenterName(BillingRecord $record): string
    {
        $costCenter = trim((string) $this->workOrder($record)->cost_center);

        return $costCenter !== '' ? $costCenter : 'CENTRO DE COSTOS NO REGISTRADO';
    }

    private function recordAmountCents(BillingRecord $record): int
    {
        $workOrder = $this->workOrder($record);
        if ($workOrder->total_amount !== null && trim($workOrder->total_amount) !== '') {
            return $this->parseAmountCents($workOrder->total_amount);
        }

        return $this->parseAmountCents($workOrder->repair_amount)
            + $this->parseAmountCents($workOrder->verification_amount);
    }

    /**
     * @param  SupportCollection<int, BillingRecord>  $records
     */
    private function totalAmountCents(SupportCollection $records): int
    {
        return $records->sum(fn (BillingRecord $record): int => $this->recordAmountCents($record));
    }

    /**
     * @param  SupportCollection<int, BillingRecord>  $records
     */
    private function invoiceCount(SupportCollection $records): int
    {
        return $records
            ->map(fn (BillingRecord $record): string => trim((string) $record->invoice_number))
            ->filter(fn (string $invoiceNumber): bool => $invoiceNumber !== '')
            ->unique()
            ->count();
    }

    private function parseAmountCents(?string $amount): int
    {
        if ($amount === null || trim($amount) === '') {
            return 0;
        }

        $normalizedAmount = str_replace([',', '$', ' '], '', trim($amount));
        if (! is_numeric($normalizedAmount)) {
            throw new RuntimeException('Un importe del oficio no tiene un formato numérico válido.');
        }

        return (int) round((float) $normalizedAmount * 100);
    }

    private function formatAmount(int $amountCents): string
    {
        return '$ '.number_format($amountCents / 100, 2, '.', ',');
    }

    private function amountInWords(int $amountCents): string
    {
        $isNegative = $amountCents < 0;
        $absoluteAmount = abs($amountCents);
        $wholeAmount = intdiv($absoluteAmount, 100);
        $cents = $absoluteAmount % 100;
        $wholeAmountInWords = $this->numberAsAdjective($wholeAmount);

        return ($isNegative ? 'MENOS ' : '')
            .$wholeAmountInWords
            .($wholeAmount === 1 ? ' PESO ' : ' PESOS ')
            .sprintf('%02d', $cents)
            .'/100 M.N.';
    }

    private function numberToWords(int $number): string
    {
        if ($number < 0 || $number > 999_999_999) {
            throw new RuntimeException('El importe del oficio excede el rango admitido para su conversión a letra.');
        }

        if ($number < 1000) {
            return $this->numberBelowOneThousand($number);
        }

        $millions = intdiv($number, 1_000_000);
        $thousands = intdiv($number % 1_000_000, 1000);
        $remainder = $number % 1000;
        $parts = [];

        if ($millions > 0) {
            $parts[] = $millions === 1
                ? 'UN MILLÓN'
                : $this->numberAsAdjective($millions).' MILLONES';
        }

        if ($thousands > 0) {
            $parts[] = $thousands === 1
                ? 'MIL'
                : $this->numberAsAdjective($thousands).' MIL';
        }

        if ($remainder > 0) {
            $parts[] = $this->numberBelowOneThousand($remainder);
        }

        return implode(' ', $parts);
    }

    private function numberAsAdjective(int $number): string
    {
        $words = $this->numberToWords($number);

        return str_ends_with($words, 'UNO') ? substr($words, 0, -3).'UN' : $words;
    }

    private function numberBelowOneThousand(int $number): string
    {
        $units = [
            0 => 'CERO',
            1 => 'UNO',
            2 => 'DOS',
            3 => 'TRES',
            4 => 'CUATRO',
            5 => 'CINCO',
            6 => 'SEIS',
            7 => 'SIETE',
            8 => 'OCHO',
            9 => 'NUEVE',
        ];
        $special = [
            10 => 'DIEZ',
            11 => 'ONCE',
            12 => 'DOCE',
            13 => 'TRECE',
            14 => 'CATORCE',
            15 => 'QUINCE',
            16 => 'DIECISÉIS',
            17 => 'DIECISIETE',
            18 => 'DIECIOCHO',
            19 => 'DIECINUEVE',
            20 => 'VEINTE',
            21 => 'VEINTIUNO',
            22 => 'VEINTIDÓS',
            23 => 'VEINTITRÉS',
            24 => 'VEINTICUATRO',
            25 => 'VEINTICINCO',
            26 => 'VEINTISÉIS',
            27 => 'VEINTISIETE',
            28 => 'VEINTIOCHO',
            29 => 'VEINTINUEVE',
        ];
        $tens = [
            30 => 'TREINTA',
            40 => 'CUARENTA',
            50 => 'CINCUENTA',
            60 => 'SESENTA',
            70 => 'SETENTA',
            80 => 'OCHENTA',
            90 => 'NOVENTA',
        ];
        $hundreds = [
            100 => 'CIENTO',
            200 => 'DOSCIENTOS',
            300 => 'TRESCIENTOS',
            400 => 'CUATROCIENTOS',
            500 => 'QUINIENTOS',
            600 => 'SEISCIENTOS',
            700 => 'SETECIENTOS',
            800 => 'OCHOCIENTOS',
            900 => 'NOVECIENTOS',
        ];

        if ($number < 10) {
            return $units[$number];
        }

        if ($number < 30) {
            return $special[$number];
        }

        if ($number < 100) {
            $ten = intdiv($number, 10) * 10;

            return $number % 10 === 0 ? $tens[$ten] : $tens[$ten].' Y '.$units[$number % 10];
        }

        if ($number === 100) {
            return 'CIEN';
        }

        $hundred = intdiv($number, 100) * 100;

        return $number % 100 === 0
            ? $hundreds[$hundred]
            : $hundreds[$hundred].' '.$this->numberBelowOneThousand($number % 100);
    }

    private function formatInvoiceDate(?string $date): string
    {
        if ($date === null || trim($date) === '') {
            return '';
        }

        return Carbon::parse($date)->format('d/m/Y');
    }

    /**
     * @return array<string, mixed>
     */
    private function imageElement(
        string $id,
        int $page,
        int|float $x,
        int|float $y,
        int|float $width,
        int|float $height,
        string $asset,
    ): array {
        return compact('id', 'page', 'x', 'y', 'width', 'height', 'asset') + ['type' => 'image'];
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    private function textElement(
        string $id,
        int $page,
        int|float $x,
        int|float $y,
        int|float $width,
        int|float $height,
        string $content,
        array $style,
    ): array {
        return compact('id', 'page', 'x', 'y', 'width', 'height', 'content', 'style') + ['type' => 'text'];
    }

    /**
     * @return array<string, mixed>
     */
    private function textStyle(
        int|float $fontSize = 8,
        bool $bold = false,
        string $align = 'left',
    ): array {
        return [
            'font_family' => 'DejaVu Sans',
            'font_size_pt' => $fontSize,
            'color' => '#111111',
            'bold' => $bold,
            'italic' => false,
            'underline' => false,
            'align' => $align,
            'line_height' => 1.15,
            'letter_spacing_pt' => 0,
        ];
    }
}
