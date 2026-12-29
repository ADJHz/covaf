<?php

namespace App\Services;

use App\Models\BillingCatalogItem;
use App\Models\BillingWorkOrder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BillingVehicleCatalogService
{
    private const CACHE_TTL_SECONDS = 900;

    /**
     * @var array<string, string>
     */
    private const PADRON_FIELDS = [
        'MARCA' => 'make',
        'LINEA' => 'line',
        'MODELO' => 'model',
        'CL' => 'cylinders',
        'RESGUARDO' => 'inventory_number',
        'SERIE' => 'serial_number',
        'TIPO' => 'vehicle_type',
    ];

    /**
     * @var array<string, string>
     */
    private const AFFECTATION_FIELDS = [
        'CENTRO DE COSTO' => 'cost_center',
        'TIPO CC' => 'cost_center_type',
        'CUENTA 3551' => 'repair_budget',
        'CUENTA 3922' => 'verification_budget',
    ];

    /**
     * @param  iterable<BillingWorkOrder>  $workOrders
     */
    public function enrich(iterable $workOrders): void
    {
        $orders = [];
        $plates = [];

        foreach ($workOrders as $workOrder) {
            $orders[] = $workOrder;

            $plate = trim((string) $workOrder->getAttribute('license_plate'));
            if ($plate !== '') {
                $plates[] = $plate;
                $plates[] = strtoupper($plate);

                $normalizedPlate = strtoupper($plate);
                if (ctype_digit($normalizedPlate) && $normalizedPlate[0] !== '0') {
                    $plates[] = '0'.$normalizedPlate;
                }
            }
        }

        if ($orders === []) {
            return;
        }

        $padronItems = $plates === []
            ? collect()
            : BillingCatalogItem::query()
                ->where('catalog_key', 'P')
                ->where('is_active', true)
                ->whereIn('attributes->PLACA', array_values(array_unique($plates)))
                ->orderByDesc('source_row')
                ->orderByDesc('id')
                ->get(['id', 'attributes'])
                ->map(fn (BillingCatalogItem $item): array => $item->attributes)
                ->values();

        $itemsByPlate = [];
        foreach ($padronItems as $item) {
            $plate = strtoupper(trim((string) ($item['PLACA'] ?? '')));
            if ($plate !== '') {
                $itemsByPlate[$plate][] = $item;
            }
        }

        foreach ($orders as $workOrder) {
            $plate = strtoupper(trim((string) $workOrder->getAttribute('license_plate')));
            $matches = $plate === '' ? [] : ($itemsByPlate[$plate] ?? []);
            $matchStatus = 'matched';

            if (
                $matches === []
                && $plate !== ''
                && ctype_digit($plate)
                && $plate[0] !== '0'
            ) {
                $matches = $itemsByPlate['0'.$plate] ?? [];
                if ($matches !== []) {
                    $matchStatus = 'matched_zero_prefix';
                    $workOrder->setAttribute(
                        'license_plate',
                        trim((string) ($matches[0]['PLACA'] ?? '0'.$plate)),
                    );
                }
            }

            if ($plate === '') {
                $workOrder->setAttribute('padron_match_status', 'missing_plate');

                continue;
            }

            if ($matches === []) {
                $workOrder->setAttribute('padron_match_status', 'not_found');

                continue;
            }

            $hasConflictingValues = false;

            foreach (self::PADRON_FIELDS as $padronField => $workOrderField) {
                $values = [];
                foreach ($matches as $attributes) {
                    $value = trim((string) ($attributes[$padronField] ?? ''));
                    if ($value !== '') {
                        $values[$value] = $value;
                    }
                }

                if (\count($values) > 1) {
                    $hasConflictingValues = true;

                    continue;
                }

                $existingValue = $workOrder->getAttribute($workOrderField);
                if (\count($values) === 1 && ($existingValue === null || trim((string) $existingValue) === '')) {
                    $workOrder->setAttribute($workOrderField, reset($values));
                }
            }

            $workOrder->setAttribute(
                'padron_match_status',
                $hasConflictingValues ? 'ambiguous' : $matchStatus,
            );
        }

        $this->enrichAffectationFields($orders);
        $this->enrichHoldingFields($orders);
    }

    /**
     * @param  list<BillingWorkOrder>  $workOrders
     */
    private function enrichAffectationFields(array $workOrders): void
    {
        $catalogItems = collect($this->catalogAttributes('AFECTA'));
        $itemsByProject = [];

        foreach ($catalogItems as $item) {
            $project = $this->normalizeProject((string) ($item['PROYECTO'] ?? ''));
            if ($project !== '') {
                $itemsByProject[$project][] = $item;
            }
        }

        foreach ($workOrders as $workOrder) {
            $project = $this->normalizeProject((string) $workOrder->getAttribute('project'));
            $projectItems = $project === '' ? [] : ($itemsByProject[$project] ?? []);

            if ($projectItems !== []) {
                $costCenter = $this->normalizeCatalogText(
                    (string) $workOrder->getAttribute('cost_center'),
                );
                $matchingItems = $costCenter === ''
                    ? []
                    : array_values(array_filter(
                        $projectItems,
                        fn (array $attributes): bool => $this->normalizeCatalogText(
                            (string) ($attributes['CENTRO DE COSTO'] ?? ''),
                        ) === $costCenter,
                    ));
                $candidateItems = $matchingItems !== [] ? $matchingItems : $projectItems;

                foreach (self::AFFECTATION_FIELDS as $catalogField => $workOrderField) {
                    $values = [];
                    foreach ($candidateItems as $attributes) {
                        $value = trim((string) ($attributes[$catalogField] ?? ''));
                        if ($value !== '') {
                            $values[$value] = $value;
                        }
                    }

                    $existingValue = $workOrder->getAttribute($workOrderField);
                    if (
                        \count($values) === 1
                        && ($existingValue === null || trim((string) $existingValue) === '')
                    ) {
                        $workOrder->setAttribute($workOrderField, reset($values));
                    }
                }
            }

            $costCenterType = $workOrder->getAttribute('cost_center_type');
            if ($costCenterType === null || trim((string) $costCenterType) === '') {
                $workOrder->setAttribute('cost_center_type', '0');
            }
        }
    }

    /**
     * @param  list<BillingWorkOrder>  $workOrders
     */
    private function enrichHoldingFields(array $workOrders): void
    {
        $catalogItems = collect($this->catalogAttributes('T'));
        $holdingsByCommercialName = [];

        foreach ($catalogItems as $item) {
            $commercialName = $this->normalizeCatalogText(
                (string) ($item['NOMBRE DEL TALLER'] ?? ''),
            );
            $holding = (string) ($item['HOLDING'] ?? '');

            if ($commercialName === '' || trim($holding) === '') {
                continue;
            }

            $holdingsByCommercialName[$commercialName][$holding] = $holding;
        }

        foreach ($workOrders as $workOrder) {
            $existingHolding = $workOrder->getAttribute('holding');
            if ($existingHolding !== null && trim((string) $existingHolding) !== '') {
                continue;
            }

            $commercialName = trim((string) $workOrder->getAttribute('workshop_name'));
            if ($commercialName === '') {
                $commercialName = trim((string) $workOrder->getAttribute('vendor_name'));
            }

            $normalizedName = $this->normalizeCatalogText($commercialName);
            $holdings = $normalizedName === '' ? [] : ($holdingsByCommercialName[$normalizedName] ?? []);

            if (\count($holdings) === 1) {
                $workOrder->setAttribute('holding', reset($holdings));
            }
        }
    }

    private function normalizeProject(string $project): string
    {
        $project = trim($project);
        if ($project === '') {
            return '';
        }

        if (ctype_digit($project)) {
            $project = ltrim($project, '0');

            return $project === '' ? '0' : $project;
        }

        return strtoupper($project);
    }

    private function normalizeCatalogText(string $value): string
    {
        $asciiValue = strtoupper(Str::ascii(trim($value)));

        return preg_replace('/[^A-Z0-9]/', '', $asciiValue) ?? '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function catalogAttributes(string $catalogKey): array
    {
        return Cache::remember(
            "billing.vehicle-catalog.{$catalogKey}",
            self::CACHE_TTL_SECONDS,
            fn (): array => BillingCatalogItem::query()
                ->where('catalog_key', $catalogKey)
                ->where('is_active', true)
                ->orderByDesc('source_row')
                ->orderByDesc('id')
                ->get(['id', 'attributes'])
                ->map(fn (BillingCatalogItem $item): array => $item->attributes)
                ->all(),
        );
    }

    public static function forgetCatalog(string $catalogKey): void
    {
        Cache::forget("billing.vehicle-catalog.{$catalogKey}");
    }

    public static function forgetCatalogs(): void
    {
        foreach (['AFECTA', 'T'] as $catalogKey) {
            self::forgetCatalog($catalogKey);
        }
    }
}
