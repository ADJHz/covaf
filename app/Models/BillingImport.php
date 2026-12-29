<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Hidden(['source_path'])]
class BillingImport extends Model
{
    protected $fillable = [
        'user_id',
        'file_name',
        'source_path',
        'status',
        'strategy',
        'rows_detected',
        'last_source_row',
        'processed_rows',
        'imported_rows',
        'skipped_rows',
        'error_rows',
        'catalog_items_count',
        'source_headers',
        'error_report_path',
        'failure_message',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'source_headers' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(BillingWorkOrder::class, 'import_id');
    }

    public function catalogItems(): HasMany
    {
        return $this->hasMany(BillingCatalogItem::class, 'import_id');
    }

    public function errors(): HasMany
    {
        return $this->hasMany(BillingImportError::class);
    }
}
