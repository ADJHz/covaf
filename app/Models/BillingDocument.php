<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Hidden(['pdf_path', 'editor_content'])]
class BillingDocument extends Model
{
    protected $fillable = [
        'template_import_id',
        'generated_by',
        'document_type',
        'office_sequence',
        'document_year',
        'version',
        'status',
        'pdf_path',
        'settings',
        'editor_content',
    ];

    protected function casts(): array
    {
        return [
            'document_year' => 'integer',
            'settings' => 'array',
            'editor_content' => 'array',
        ];
    }

    public function templateImport(): BelongsTo
    {
        return $this->belongsTo(BillingImport::class, 'template_import_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function records(): BelongsToMany
    {
        return $this->belongsToMany(BillingRecord::class, 'billing_document_records');
    }
}
