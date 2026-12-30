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
}
