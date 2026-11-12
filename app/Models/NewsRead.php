<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsRead extends Model
{
    public $timestamps   = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['news_article_id', 'user_id', 'opened_at', 'read_at'];

    protected $casts = [
        'opened_at' => 'datetime',
        'read_at'   => 'datetime',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(NewsArticle::class, 'news_article_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
