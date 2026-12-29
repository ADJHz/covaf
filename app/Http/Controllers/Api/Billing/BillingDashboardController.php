<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingDocument;
use App\Models\BillingImport;
use App\Models\BillingRecord;
use App\Models\BillingWorkOrder;
use Illuminate\Http\JsonResponse;

class BillingDashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => [
                'work_orders_total' => BillingWorkOrder::query()->count(),
                'pending_office_records' => BillingWorkOrder::query()
                    ->whereDoesntHave('billingRecord', fn ($query) => $query
                        ->whereNotNull('office_sequence')
                        ->where('office_sequence', '!=', ''))
                    ->count(),
                'office_records' => BillingRecord::query()
                    ->whereNotNull('office_sequence')
                    ->where('office_sequence', '!=', '')
                    ->count(),
                'generated_offices' => BillingDocument::query()->where('document_type', 'oficio')->count(),
                'generated_requests' => BillingDocument::query()->where('document_type', 'solicitud')->count(),
                'recent_imports' => BillingImport::query()
                    ->with('user:id,name')
                    ->latest('id')
                    ->limit(5)
                    ->get(['id', 'user_id', 'file_name', 'status', 'rows_detected', 'imported_rows', 'created_at']),
                'recent_documents' => BillingDocument::query()
                    ->with('user:id,name')
                    ->latest('id')
                    ->limit(5)
                    ->get(['id', 'generated_by', 'document_type', 'office_sequence', 'document_year', 'version', 'created_at']),
            ],
        ]);
    }
}
