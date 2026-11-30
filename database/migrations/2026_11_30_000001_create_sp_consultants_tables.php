<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service-provider consultants (e.g. IMIN sales team) with their booking pages,
 * the per-program priority order, and the link from a meeting to the consultant it was booked with.
 * Production (no artisan) gets the same tables from public/migrate-sp-consultants.php.
 *
 * No consultant data here on purpose: the repository is public, so names, e-mails and booking
 * links are entered in Settings → SP Consultants (prod: seeded by the gitignored script above).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sp_consultants', function (Blueprint $table) {
            $table->id();
            $table->char('service_provider_id', 36)->nullable()->index();
            $table->string('name', 100);
            $table->string('email', 150)->nullable();
            $table->string('booking_url', 500);
            $table->string('embed_url', 500)->nullable();
            $table->unsignedSmallInteger('meeting_minutes')->default(60);
            $table->string('color', 7)->default('#6366f1');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('sp_consultant_program', function (Blueprint $table) {
            $table->unsignedBigInteger('sp_consultant_id');
            $table->char('program_id', 36);
            $table->unsignedTinyInteger('priority');
            $table->primary(['sp_consultant_id', 'program_id']);
            $table->index(['program_id', 'priority']);
        });

        Schema::table('meetings', function (Blueprint $table) {
            $table->unsignedBigInteger('sp_consultant_id')->nullable()->after('created_by')->index();
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropIndex(['sp_consultant_id']);
            $table->dropColumn('sp_consultant_id');
        });
        Schema::dropIfExists('sp_consultant_program');
        Schema::dropIfExists('sp_consultants');
    }
};
