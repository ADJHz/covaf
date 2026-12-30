<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingWorkOrder;
use App\Services\BillingVehicleCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingWorkOrderController extends Controller
{
    public function index(Request $request, BillingVehicleCatalogService $vehicleCatalog): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'pending_only' => ['sometimes', 'boolean'],
            'after_id' => ['sometimes', 'integer', 'min:1'],
            'direction' => ['sometimes', 'in:next,previous'],
        ]);
        $search = trim($validated['search'] ?? '');
        $unprefixedNumericPlate = ctype_digit($search) && $search[0] === '0'
            ? substr($search, 1)
            : '';
        $pendingOnly = (bool) ($validated['pending_only'] ?? false);
        $direction = $validated['direction'] ?? 'next';

        $workOrders = BillingWorkOrder::query()
            ->with([
                'billingRecord' => fn ($query) => $query->select([
                    'id',
                    'work_order_id',
                    'folio',
                    'office_sequence',
                    'elaboration_date',
                    'invoice_number',
                    'invoice_date',
                    'applicant',
                    'manual_odometer',
                    'concept',
                    'invoice_description',
                    'reviewer_abbreviation',
                    'validated_by',
                    'created_at',
                    'updated_at',
                ]),
                'billingRecord.documents' => fn ($query) => $query
                    ->where('document_type', 'oficio')
                    ->orderByDesc('billing_documents.created_at')
                    ->select([
                        'billing_documents.id',
                        'billing_documents.document_type',
                        'billing_documents.office_sequence',
                        'billing_documents.document_year',
                        'billing_documents.version',
                        'billing_documents.settings',
                        'billing_documents.created_at',
                    ])
                    ->limit(1),
            ])
            ->when($pendingOnly, fn ($query) => $query->whereDoesntHave(
                'billingRecord',
                fn ($recordQuery) => $recordQuery
                    ->whereNotNull('office_sequence')
                    ->where('office_sequence', '!=', ''),
            ))
            ->when($search !== '', fn ($query) => $query->where(function ($subQuery) use ($search, $unprefixedNumericPlate): void {
                $subQuery->where('source_number', 'like', "%{$search}%")
                    ->orWhere('work_order_number', 'like', "%{$search}%")
                    ->orWhere('request_number', 'like', "%{$search}%")
                    ->orWhere('license_plate', 'like', "%{$search}%")
                    ->when(
                        $unprefixedNumericPlate !== '',
                        fn ($plateQuery) => $plateQuery->orWhere('license_plate', $unprefixedNumericPlate),
                    )
                    ->orWhere('vendor_name', 'like', "%{$search}%")
                    ->orWhere('workshop_name', 'like', "%{$search}%");
            }))
            ->when(
                $pendingOnly && isset($validated['after_id']),
                fn ($query) => $query->where(
                    'id',
                    $direction === 'previous' ? '<' : '>',
                    $validated['after_id'],
                ),
            );

        if ($pendingOnly) {
            $workOrders->orderBy('id', $direction === 'previous' ? 'desc' : 'asc');
        } else {
            $workOrders
                ->orderBy('work_order_number')
                ->orderBy('source_row')
                ->orderBy('id');
        }

        $workOrders = $workOrders->paginate($validated['per_page'] ?? 25);
        $vehicleCatalog->enrich($workOrders->getCollection());

        return response()->json(['data' => $workOrders]);
    }

    public function show(
        BillingWorkOrder $billingWorkOrder,
        BillingVehicleCatalogService $vehicleCatalog,
    ): JsonResponse {
        $billingWorkOrder->load('billingRecord');
        $vehicleCatalog->enrich([$billingWorkOrder]);

        return response()->json([
            'data' => $billingWorkOrder,
        ]);
    }
}
