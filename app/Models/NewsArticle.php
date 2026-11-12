<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NewsArticle extends Model
{
    public const COUNTRIES = ['Greece', 'Portugal', 'Malta', 'Italy'];

    public const TOPICS = [
        'golden_visa' => 'Golden Visa / RBI',
        'tax'         => 'Tax',
        'citizenship' => 'Citizenship',
        'processing'  => 'Processing & Stats',
        'policy'      => 'Policy Change',
    ];

    protected $fillable = [
        'url_hash', 'url', 'title', 'published_at', 'categories', 'countries', 'topics',
        'is_industry', 'is_hidden', 'tags_edited',
        'is_must_read', 'must_read_note', 'must_read_by', 'must_read_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'must_read_at' => 'datetime',
        'categories'   => 'array',
        'countries'    => 'array',
        'topics'       => 'array',
        'is_industry'  => 'boolean',
        'is_hidden'    => 'boolean',
        'tags_edited'  => 'boolean',
        'is_must_read' => 'boolean',
    ];

    public function reads(): HasMany
    {
        return $this->hasMany(NewsRead::class);
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'must_read_by');
    }

    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('is_hidden', false);
    }

    /** Must Read articles the user has not confirmed as read. */
    public static function unreadMustReadCount(string $userId): int
    {
        return static::visible()
            ->where('is_must_read', true)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $userId)->whereNotNull('read_at'))
            ->count();
    }

    /** Text an advisor can paste into WhatsApp / e-mail for a client. */
    public function shareText(): string
    {
        return $this->title . "\n" . $this->url . "\n\n"
            . "Source: IMI Daily\n"
            . "General information only, not legal, tax or investment advice.";
    }
}
