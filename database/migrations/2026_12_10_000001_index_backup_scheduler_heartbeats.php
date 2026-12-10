<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cms_backup_scheduler_heartbeats') && ! Schema::hasIndex('cms_backup_scheduler_heartbeats', ['ran_at'])) {
            Schema::table('cms_backup_scheduler_heartbeats', fn (Blueprint $table) => $table->index('ran_at', 'cms_backup_heartbeats_ran_at_index'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cms_backup_scheduler_heartbeats') && Schema::hasIndex('cms_backup_scheduler_heartbeats', 'cms_backup_heartbeats_ran_at_index')) {
            Schema::table('cms_backup_scheduler_heartbeats', fn (Blueprint $table) => $table->dropIndex('cms_backup_heartbeats_ran_at_index'));
        }
    }
};
