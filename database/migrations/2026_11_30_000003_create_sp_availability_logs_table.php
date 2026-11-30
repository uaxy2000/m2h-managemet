<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per question to the SP bot (free times or routing), for the "Recent activity" panel in
 * Settings → SP Consultants. Rows older than 30 days are deleted by the cron.
 * Production gets the same table from public/migrate-sp-consultants.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sp_availability_logs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);                 // slots | routing
            $table->string('trigger', 10);              // cron | manual
            $table->unsignedBigInteger('sp_consultant_id')->nullable()->index();
            $table->string('label', 150);               // consultant name or country
            $table->string('outcome', 20);              // ok | timeout | unreachable | refused | bot_error | unusable | not_configured
            $table->string('message', 255)->nullable();
            $table->unsignedSmallInteger('slots')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sp_availability_logs');
    }
};
