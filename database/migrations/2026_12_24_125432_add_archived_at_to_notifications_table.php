<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('notifications', 'archived_at')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable()->after('read_at');
            });
        }

        if (! Schema::hasIndex('notifications', 'notifications_recipient_state_index')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->index(
                    ['notifiable_type', 'notifiable_id', 'archived_at', 'read_at'],
                    'notifications_recipient_state_index',
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('notifications', 'notifications_recipient_state_index')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropIndex('notifications_recipient_state_index');
            });
        }

        if (Schema::hasColumn('notifications', 'archived_at')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropColumn('archived_at');
            });
        }
    }
};
