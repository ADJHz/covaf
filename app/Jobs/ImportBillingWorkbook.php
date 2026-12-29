<?php

namespace App\Jobs;

use App\Models\BillingImport;
use App\Services\BillingImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportBillingWorkbook implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 2;

    public array $backoff = [60];

    public function __construct(public int $importId) {}

    public function handle(BillingImportService $imports): void
    {
        $imports->process($this->importId);
    }

    public function failed(?Throwable $exception): void
    {
        BillingImport::query()
            ->whereKey($this->importId)
            ->where('status', '!=', 'completed')
            ->update([
                'status' => 'failed',
                'failure_message' => $exception?->getMessage() ?? 'No se pudo completar la importación.',
                'completed_at' => now(),
            ]);

        Log::error('La importación de facturación falló.', [
            'billing_import_id' => $this->importId,
            'exception' => $exception?->getMessage(),
        ]);
    }
}
