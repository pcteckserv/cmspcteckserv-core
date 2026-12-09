<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_cron_settings', function (Blueprint $table): void {
            $table->string('task_key', 64)->primary();
            $table->boolean('enabled')->default(true);
            $table->string('expression', 100)->nullable();
            $table->string('timezone', 80)->nullable();
            $table->timestamps();
        });
        Schema::create('cms_cron_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('task_key', 64)->index();
            $table->string('status', 20);
            $table->timestamp('started_at')->index();
            $table->timestamp('finished_at')->nullable();
            $table->integer('exit_code')->nullable();
        });
        Schema::create('cms_cron_heartbeats', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->timestamp('seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_cron_runs');
        Schema::dropIfExists('cms_cron_settings');
        Schema::dropIfExists('cms_cron_heartbeats');
    }
};
