<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Free times of SP consultants, read from the provider's bot (IMIN) and turned into booking-page
 * slots with each consultant's bookable hours and slot spacing; plus the bot's view of the program
 * routing, kept to compare with ours. Production gets the same from public/migrate-sp-consultants.php.
 * Text columns, not JSON: production MySQL 5.6 has no JSON type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sp_consultants', function (Blueprint $table) {
            $table->unsignedSmallInteger('slot_minutes')->nullable()->after('meeting_minutes');
            $table->char('bookable_from', 5)->nullable()->after('slot_minutes');
            $table->char('bookable_to', 5)->nullable()->after('bookable_from');
            $table->string('availability_source', 20)->nullable()->after('bookable_to');
            $table->text('availability')->nullable()->after('availability_source');
            $table->timestamp('availability_fetched_at')->nullable()->after('availability');
            $table->timestamp('availability_checked_at')->nullable()->after('availability_fetched_at');
            $table->string('availability_error', 255)->nullable()->after('availability_checked_at');
        });

        Schema::create('sp_routing_checks', function (Blueprint $table) {
            $table->id();
            $table->string('label', 150)->unique();
            $table->string('country', 100);
            $table->text('program_ids');
            $table->text('bot_order')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sp_routing_checks');
        Schema::table('sp_consultants', function (Blueprint $table) {
            $table->dropColumn([
                'slot_minutes', 'bookable_from', 'bookable_to', 'availability_source', 'availability',
                'availability_fetched_at', 'availability_checked_at', 'availability_error',
            ]);
        });
    }
};
