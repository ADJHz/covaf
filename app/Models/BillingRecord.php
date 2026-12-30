<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BillingRecord extends Model
{
    protected $fillable = [
        'work_order_id',
        'created_by',
        'updated_by',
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
    ];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(BillingWorkOrder::class, 'work_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(BillingDocument::class, 'billing_document_records');
    }
}
