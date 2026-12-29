<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Jobs\ImportBillingWorkbook;
use App\Models\BillingImport;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\BillingImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingImportController extends Controller
{
    public function preview(Request $request, BillingImportService $imports): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xlsm', 'extensions:xlsx,xlsm', 'max:51200'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $result = $imports->createPreview($validated['file'], $user);

        return response()->json([
            'data' => [
                'import_id' => $result['import']->id,
                'file_name' => $result['import']->file_name,
                'status' => $result['import']->status,
                ...$result['preview'],
            ],
        ]);
    }

    public function confirm(Request $request, BillingImport $billingImport, ActivityLogger $audit): JsonResponse
    {
        $importId = DB::transaction(function () use ($billingImport): int {
            $import = BillingImport::query()->lockForUpdate()->findOrFail($billingImport->id);

            if ($import->status !== 'preview') {
                throw ValidationException::withMessages([
                    'import' => 'Esta importación ya fue confirmada o no está disponible para procesarse.',
                ]);
            }

            $import->update(['status' => 'queued']);

            return $import->id;
        });

        ImportBillingWorkbook::dispatch($importId)
            ->onConnection('billing')
            ->onQueue('billing-imports');

        $audit->log('billing.import.queued', $billingImport, null, [
            'file_name' => $billingImport->file_name,
            'rows_detected' => $billingImport->rows_detected,
        ], $request);

        return response()->json([
            'data' => BillingImport::query()->findOrFail($importId),
        ], 202);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'data' => BillingImport::query()
                ->with('user:id,name')
                ->latest('id')
                ->paginate($validated['per_page'] ?? 20),
        ]);
    }

    public function show(BillingImport $billingImport): JsonResponse
    {
        return response()->json([
            'data' => $billingImport->load('user:id,name'),
        ]);
    }

    public function errors(BillingImport $billingImport): StreamedResponse
    {
        abort_unless(
            $billingImport->error_report_path && Storage::disk('local')->exists($billingImport->error_report_path),
            404,
        );

        return Storage::disk('local')->download(
            $billingImport->error_report_path,
            "errores-importacion-{$billingImport->id}.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
