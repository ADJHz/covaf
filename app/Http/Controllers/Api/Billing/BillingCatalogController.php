<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingCatalogItem;
use App\Services\ActivityLogger;
use App\Services\BillingVehicleCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BillingCatalogController extends Controller
{
    private const CATALOGS = ['CC', 'T', 'REVISORES', 'AFECTA', 'BZ', 'P'];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'catalog' => ['sometimes', 'string', Rule::in(self::CATALOGS)],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $catalog = $validated['catalog'] ?? 'CC';
        $search = trim($validated['search'] ?? '');

        $entries = BillingCatalogItem::query()
            ->where('catalog_key', $catalog)
            ->where('is_active', true)
            ->when($search !== '', fn ($query) => $query->where(function ($subQuery) use ($search): void {
                $subQuery->where('code', 'like', "%{$search}%")
                    ->orWhere('label', 'like', "%{$search}%")
                    ->orWhere('search_text', 'like', "%{$search}%");
            }))
            ->orderBy('source_row')
            ->orderBy('id')
            ->paginate($validated['per_page'] ?? 25);

        return response()->json([
            'catalogs' => self::CATALOGS,
            'catalog' => $catalog,
            'data' => $entries,
        ]);
    }

    public function store(Request $request, ActivityLogger $audit): JsonResponse
    {
        $validated = $this->validatedEntry($request);
        $sourceHash = $this->sourceHash($validated['catalog_key'], $validated['attributes']);
        $duplicate = BillingCatalogItem::query()
            ->where('catalog_key', $validated['catalog_key'])
            ->where('source_hash', $sourceHash)
            ->exists();
        if ($duplicate) {
            return response()->json([
                'message' => 'Ya existe un registro idéntico en este catálogo.',
            ], 422);
        }

        $entry = BillingCatalogItem::create([
            'catalog_key' => $validated['catalog_key'],
            'source_hash' => $sourceHash,
            'code' => $validated['code'] ?? null,
            'label' => $validated['label'] ?? null,
            'search_text' => $this->searchText($validated['attributes']),
            'attributes' => $validated['attributes'],
            'is_active' => true,
        ]);
        BillingVehicleCatalogService::forgetCatalog($entry->catalog_key);
        $audit->log('billing.catalog.created', $entry, null, $entry->only(['catalog_key', 'code', 'label']), $request);

        return response()->json(['data' => $entry], 201);
    }

    public function update(Request $request, BillingCatalogItem $billingCatalogItem, ActivityLogger $audit): JsonResponse
    {
        $validated = $this->validatedEntry($request, $billingCatalogItem->catalog_key);
        $sourceHash = $this->sourceHash($billingCatalogItem->catalog_key, $validated['attributes']);
        $duplicate = BillingCatalogItem::query()
            ->where('catalog_key', $billingCatalogItem->catalog_key)
            ->where('source_hash', $sourceHash)
            ->where('id', '!=', $billingCatalogItem->id)
            ->exists();
        if ($duplicate) {
            return response()->json([
                'message' => 'Ya existe un registro idéntico en este catálogo.',
            ], 422);
        }

        $old = $billingCatalogItem->only(['code', 'label', 'attributes', 'is_active']);
        $billingCatalogItem->update([
            'source_hash' => $sourceHash,
            'code' => $validated['code'] ?? null,
            'label' => $validated['label'] ?? null,
            'search_text' => $this->searchText($validated['attributes']),
            'attributes' => $validated['attributes'],
        ]);
        BillingVehicleCatalogService::forgetCatalog($billingCatalogItem->catalog_key);
        $audit->log('billing.catalog.updated', $billingCatalogItem, $old, $billingCatalogItem->only(['code', 'label', 'attributes']), $request);

        return response()->json(['data' => $billingCatalogItem]);
    }

    public function destroy(Request $request, BillingCatalogItem $billingCatalogItem, ActivityLogger $audit): JsonResponse
    {
        $billingCatalogItem->update(['is_active' => false]);
        BillingVehicleCatalogService::forgetCatalog($billingCatalogItem->catalog_key);
        $audit->log('billing.catalog.archived', $billingCatalogItem, ['is_active' => true], ['is_active' => false], $request);

        return response()->json(status: 204);
    }

    /**
     * @return array{catalog_key: string, code?: string|null, label?: string|null, attributes: array<string, string|null>}
     */
    private function validatedEntry(Request $request, ?string $fixedCatalog = null): array
    {
        $validated = $request->validate([
            'catalog_key' => [$fixedCatalog === null ? 'required' : 'sometimes', 'string', Rule::in(self::CATALOGS)],
            'code' => ['nullable', 'string', 'max:120'],
            'label' => ['nullable', 'string', 'max:255'],
            'attributes' => ['required', 'array', 'min:1', 'max:30'],
            'attributes.*' => ['nullable', 'string', 'max:10000'],
        ]);

        if ($fixedCatalog !== null) {
            $validated['catalog_key'] = $fixedCatalog;
        }

        if ($validated['catalog_key'] === 'REVISORES' && trim($validated['code'] ?? '') === '') {
            throw ValidationException::withMessages([
                'code' => 'La abreviación es obligatoria para el catálogo de revisores.',
            ]);
        }

        if (trim($validated['code'] ?? '') === '' && trim($validated['label'] ?? '') === '') {
            throw ValidationException::withMessages([
                'label' => 'Captura un código o nombre para el registro.',
            ]);
        }

        return $validated;
    }

    /**
     * @param  array<string, string|null>  $attributes
     */
    private function sourceHash(string $catalogKey, array $attributes): string
    {
        return hash('sha256', json_encode([
            'catalog' => $catalogKey,
            'attributes' => $attributes,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, string|null>  $attributes
     */
    private function searchText(array $attributes): string
    {
        return implode(' ', array_filter($attributes, fn (?string $value): bool => $value !== null && $value !== ''));
    }
}
