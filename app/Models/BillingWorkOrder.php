<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BillingWorkOrder extends Model
{
    protected $appends = ['folio'];

    protected $fillable = [
        'import_id',
        'source_row',
        'source_hash',
        'source_number',
        'ot_date',
        'work_order_number',
        'request_number',
        'rdc_number',
        'rdc_date',
        'license_plate',
        'make',
        'line',
        'model',
        'cylinders',
        'odometer',
        'vendor_name',
        'cost_center',
        'repair_amount',
        'verification_amount',
        'total_amount',
        'month',
        'workshop_name',
        'holding',
        'repair_type',
        'repair_detail',
        'inventory_number',
        'serial_number',
        'vehicle_type',
        'auxiliary',
        'repair_budget',
        'verification_budget',
        'total_budget',
        'budget_discount',
        'budget_funding',
        'funding_2021_05_14',
        'cost_center_type',
        'project',
    ];

    protected function folio(): Attribute
    {
        return Attribute::get(fn (): string => '2020/'.$this->getKey());
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(BillingImport::class, 'import_id');
    }

    public function billingRecord(): HasOne
    {
        return $this->hasOne(BillingRecord::class, 'work_order_id');
    }
}
