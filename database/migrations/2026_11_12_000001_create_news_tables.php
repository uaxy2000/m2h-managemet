<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Headlines from IMI Daily (headline + link only — the article body is never stored).
        Schema::create('news_articles', function (Blueprint $table) {
            $table->id();
            $table->char('url_hash', 40)->unique();      // sha1(url) — url itself is too long for a safe unique index
            $table->string('url', 1000);
            $table->string('title', 500);
            $table->timestamp('published_at')->nullable()->index();
            $table->text('categories')->nullable();      // JSON text (prod DB has no JSON type). IMI's own categories (Europe, Analysis, Tax…)
            $table->text('countries')->nullable();       // JSON text: our tags: Greece, Portugal, Malta, Italy
            $table->text('topics')->nullable();          // JSON text: our tags: golden_visa, tax, citizenship, processing, policy
            $table->boolean('is_industry')->default(false);
            $table->boolean('is_hidden')->default(false);
            $table->boolean('tags_edited')->default(false); // admin edited tags → refresh must not overwrite them

            $table->boolean('is_must_read')->default(false)->index();
            $table->text('must_read_note')->nullable();
            $table->char('must_read_by', 36)->nullable();
            $table->timestamp('must_read_at')->nullable();

            $table->timestamps();
        });

        // Per-user tracking: opened = clicked through to IMI Daily, read = user confirmed (Must Read only).
        Schema::create('news_reads', function (Blueprint $table) {
            $table->unsignedBigInteger('news_article_id');
            $table->char('user_id', 36);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->primary(['news_article_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_reads');
        Schema::dropIfExists('news_articles');
    }
};
