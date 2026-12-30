<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BillingDocumentDraft extends Model
{
    protected $fillable = [
        'user_id',
        'source_document_id',
        'office_sequence',
        'document_year',
        'content',
    ];

    protected function casts(): array
    {
        return [
            'document_year' => 'integer',
            'content' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(BillingDocument::class, 'source_document_id');
    }

    public function records(): BelongsToMany
    {
        return $this->belongsToMany(BillingRecord::class, 'billing_document_draft_records');
    }
}
