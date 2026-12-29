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
        Schema::create('billing_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_name');
            $table->string('source_path');
            $table->string('status', 30)->default('preview');
            $table->string('strategy', 40)->default('skip_exact_rows');
            $table->unsignedInteger('rows_detected')->default(0);
            $table->unsignedInteger('last_source_row')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('catalog_items_count')->default(0);
            $table->json('source_headers')->nullable();
            $table->string('error_report_path')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('billing_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->nullable()->constrained('billing_imports')->nullOnDelete();
            $table->string('catalog_key', 40);
            $table->unsignedInteger('source_row')->nullable();
            $table->char('source_hash', 64);
            $table->string('code')->nullable();
            $table->string('label')->nullable();
            $table->text('search_text')->nullable();
            $table->json('attributes');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['catalog_key', 'source_hash']);
            $table->index(['catalog_key', 'code']);
        });

        Schema::create('billing_work_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->nullable()->constrained('billing_imports')->nullOnDelete();
            $table->unsignedInteger('source_row');
            $table->char('source_hash', 64)->unique();
            $table->string('source_number', 80)->nullable()->index();
            $table->string('ot_date', 40)->nullable();
            $table->string('work_order_number', 80)->nullable()->index();
            $table->string('request_number', 80)->nullable();
            $table->string('rdc_number', 80)->nullable();
            $table->string('rdc_date', 40)->nullable();
            $table->string('license_plate', 80)->nullable()->index();
            $table->text('make')->nullable();
            $table->text('line')->nullable();
            $table->string('model', 40)->nullable();
            $table->string('cylinders', 40)->nullable();
            $table->string('odometer', 80)->nullable();
            $table->text('vendor_name')->nullable();
            $table->text('cost_center')->nullable();
            $table->string('repair_amount', 80)->nullable();
            $table->string('verification_amount', 80)->nullable();
            $table->string('total_amount', 80)->nullable();
            $table->string('month', 40)->nullable();
            $table->text('workshop_name')->nullable();
            $table->text('holding')->nullable();
            $table->text('repair_type')->nullable();
            $table->text('repair_detail')->nullable();
            $table->string('inventory_number', 100)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->text('vehicle_type')->nullable();
            $table->text('auxiliary')->nullable();
            $table->string('repair_budget', 100)->nullable();
            $table->string('verification_budget', 100)->nullable();
            $table->string('total_budget', 100)->nullable();
            $table->string('budget_discount', 100)->nullable();
            $table->string('budget_funding', 100)->nullable();
            $table->string('funding_2021_05_14', 100)->nullable();
            $table->string('cost_center_type', 80)->nullable();
            $table->string('project', 80)->nullable();
            $table->timestamps();
            $table->index(['work_order_number', 'source_number']);
        });

        Schema::create('billing_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->unique()->constrained('billing_work_orders')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('folio', 80)->nullable();
            $table->string('office_sequence', 40)->nullable()->index();
            $table->string('invoice_number', 120)->nullable();
            $table->string('invoice_date', 40)->nullable();
            $table->text('applicant')->nullable();
            $table->string('manual_odometer', 80)->nullable();
            $table->text('concept')->nullable();
            $table->text('invoice_description')->nullable();
            $table->string('reviewer_abbreviation', 30)->nullable();
            $table->string('validated_by', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('billing_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_import_id')->nullable()->constrained('billing_imports')->nullOnDelete();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('document_type', 30);
            $table->string('office_sequence', 40)->nullable();
            $table->unsignedSmallInteger('document_year')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 30)->default('generated');
            $table->string('pdf_path');
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->unique(['document_type', 'office_sequence', 'document_year', 'version'], 'billing_documents_version_unique');
            $table->index(['document_type', 'created_at']);
        });

        Schema::create('billing_document_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_document_id')->constrained('billing_documents')->cascadeOnDelete();
            $table->foreignId('billing_record_id')->constrained('billing_records')->cascadeOnDelete();
            $table->unique(['billing_document_id', 'billing_record_id'], 'billing_doc_rec_unique');
        });

        Schema::create('billing_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_import_id')->constrained('billing_imports')->cascadeOnDelete();
            $table->unsignedInteger('source_row')->nullable();
            $table->string('field', 120)->nullable();
            $table->text('message');
            $table->timestamps();
            $table->index(['billing_import_id', 'source_row']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_import_errors');
        Schema::dropIfExists('billing_document_records');
        Schema::dropIfExists('billing_documents');
        Schema::dropIfExists('billing_records');
        Schema::dropIfExists('billing_work_orders');
        Schema::dropIfExists('billing_catalog_items');
        Schema::dropIfExists('billing_imports');
    }
};
