<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingImportError extends Model
{
    protected $fillable = [
        'billing_import_id',
        'source_row',
        'field',
        'message',
    ];

    public function import(): BelongsTo
    {
        return $this->belongsTo(BillingImport::class, 'billing_import_id');
    }
}
