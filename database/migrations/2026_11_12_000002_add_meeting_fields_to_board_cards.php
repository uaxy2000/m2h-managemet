<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('board_cards', function (Blueprint $table) {
            $table->date('meeting_date')->nullable()->after('body');
        });

        // Links attached to a card (meeting recording, slides, docs…). One or more can be flagged as recording.
        Schema::create('card_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->constrained('board_cards')->cascadeOnDelete();
            $table->string('url', 1000);
            $table->string('label', 191)->nullable();
            $table->boolean('is_recording')->default(false);
            $table->char('created_by', 36)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_links');
        Schema::table('board_cards', function (Blueprint $table) {
            $table->dropColumn('meeting_date');
        });
    }
};
