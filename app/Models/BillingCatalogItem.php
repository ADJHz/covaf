<?php

namespace App\Models;

use App\Services\BillingVehicleCatalogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingCatalogItem extends Model
{
    protected $fillable = [
        'import_id',
        'catalog_key',
        'source_row',
        'source_hash',
        'code',
        'label',
        'search_text',
        'attributes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(BillingImport::class, 'import_id');
    }

    protected static function booted(): void
    {
        static::saved(function (BillingCatalogItem $item): void {
            BillingVehicleCatalogService::forgetCatalog($item->catalog_key);
        });

        static::deleted(function (BillingCatalogItem $item): void {
            BillingVehicleCatalogService::forgetCatalog($item->catalog_key);
        });
    }
}
