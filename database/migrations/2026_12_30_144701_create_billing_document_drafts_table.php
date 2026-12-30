<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('billing_document_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_document_id')->nullable()->constrained('billing_documents')->nullOnDelete();
            $table->string('office_sequence', 40);
            $table->unsignedSmallInteger('document_year');
            $table->json('content');
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('billing_document_draft_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_document_draft_id')->constrained()->cascadeOnDelete();
            $table->foreignId('billing_record_id')->constrained('billing_records')->cascadeOnDelete();
            $table->unique(['billing_document_draft_id', 'billing_record_id'], 'billing_doc_draft_rec_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_document_draft_records');
        Schema::dropIfExists('billing_document_drafts');
    }
};
