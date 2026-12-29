<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingRecord;
use App\Models\BillingWorkOrder;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingRecordController extends Controller
{
    private const FIELDS = [
        'folio',
        'office_sequence',
    ];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $search = trim($validated['search'] ?? '');

        $records = BillingRecord::query()
            ->with('workOrder:id,source_number,work_order_number,rdc_number,license_plate')
            ->when($search !== '', fn ($query) => $query->where(function ($recordQuery) use ($search): void {
                $recordQuery->where('folio', 'like', "%{$search}%")
                    ->orWhere('office_sequence', 'like', "%{$search}%")
                    ->orWhere('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('workOrder', fn ($workOrderQuery) => $workOrderQuery
                        ->where('work_order_number', 'like', "%{$search}%")
                        ->orWhere('source_number', 'like', "%{$search}%")
                        ->orWhere('rdc_number', 'like', "%{$search}%")
                        ->orWhere('license_plate', 'like', "%{$search}%"));
            }))
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 25);

        return response()->json(['data' => $records]);
    }

    public function store(
        Request $request,
        BillingWorkOrder $billingWorkOrder,
        ActivityLogger $audit,
    ): JsonResponse {
        $validated = $this->validatedRecord($request);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $record = DB::transaction(function () use ($billingWorkOrder, $validated, $user, $audit, $request): BillingRecord {
            $lockedWorkOrder = BillingWorkOrder::query()
                ->whereKey($billingWorkOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $record = BillingRecord::query()
                ->where('work_order_id', $lockedWorkOrder->getKey())
                ->lockForUpdate()
                ->first();

            if ($record && filled($record->getAttribute('office_sequence'))) {
                throw ValidationException::withMessages([
                    'office_sequence' => 'Este registro ya tiene un OFICIO capturado.',
                ]);
            }

            $record ??= new BillingRecord(['work_order_id' => $lockedWorkOrder->getKey()]);
            $old = $record->exists ? $record->only(self::FIELDS) : null;
            if (! $record->exists) {
                $record->setAttribute('created_by', $user->getKey());
            }

            $record->fill($validated + [
                'folio' => $lockedWorkOrder->getAttribute('folio'),
                'updated_by' => $user->getKey(),
            ]);
            $record->save();
            $record->load('workOrder');

            $audit->log(
                $old === null ? 'billing.record.created' : 'billing.record.updated',
                $record,
                $old,
                $record->only(self::FIELDS),
                $request,
            );

            return $record;
        });

        return response()->json(['data' => $record]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedRecord(Request $request): array
    {
        return $request->validate([
            'office_sequence' => ['required', 'string', 'max:40'],
        ], [
            'office_sequence.required' => 'Captura el número de OFICIO para continuar.',
            'office_sequence.max' => 'El número de OFICIO no puede superar 40 caracteres.',
        ]);
    }
}
