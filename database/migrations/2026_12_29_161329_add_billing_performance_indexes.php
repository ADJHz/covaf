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
        Schema::table('billing_catalog_items', function (Blueprint $table) {
            $table->index(['catalog_key', 'is_active', 'source_row', 'id'], 'billing_catalog_active_list');
        });

        Schema::table('billing_work_orders', function (Blueprint $table) {
            $table->index(['work_order_number', 'source_row', 'id'], 'billing_work_orders_list');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('billing_catalog_items', function (Blueprint $table) {
            $table->dropIndex('billing_catalog_active_list');
        });

        Schema::table('billing_work_orders', function (Blueprint $table) {
            $table->dropIndex('billing_work_orders_list');
        });
    }
};
