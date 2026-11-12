<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardLink extends Model
{
    protected $fillable = ['card_id', 'url', 'label', 'is_recording', 'created_by'];

    protected $casts = ['is_recording' => 'boolean'];

    public function card(): BelongsTo
    {
        return $this->belongsTo(BoardCard::class, 'card_id');
    }

    /**
     * Recognise where a link points to. Keep in sync with linkProvider() in boards/show.blade.php.
     *
     * @return array{key:string, label:string, video:bool}
     */
    public static function detect(string $url): array
    {
        $host = strtolower(preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)));
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        return match (true) {
            str_ends_with($host, 'fathom.video')                 => ['key' => 'fathom',  'label' => 'Fathom',        'video' => true],
            $host === 'drive.google.com'                         => ['key' => 'drive',   'label' => 'Google Drive',  'video' => false],
            $host === 'docs.google.com' && str_starts_with($path, '/presentation') => ['key' => 'slides', 'label' => 'Google Slides', 'video' => false],
            $host === 'docs.google.com' && str_starts_with($path, '/spreadsheets') => ['key' => 'sheets', 'label' => 'Google Sheets', 'video' => false],
            $host === 'docs.google.com'                          => ['key' => 'docs',    'label' => 'Google Docs',   'video' => false],
            in_array($host, ['youtube.com', 'm.youtube.com', 'youtu.be'], true) => ['key' => 'youtube', 'label' => 'YouTube', 'video' => true],
            str_ends_with($host, 'loom.com')                     => ['key' => 'loom',    'label' => 'Loom',          'video' => true],
            str_ends_with($host, 'vimeo.com')                    => ['key' => 'vimeo',   'label' => 'Vimeo',         'video' => true],
            str_ends_with($host, 'zoom.us')                      => ['key' => 'zoom',    'label' => 'Zoom',          'video' => str_contains($path, '/rec/')],
            $host === 'meet.google.com'                          => ['key' => 'meet',    'label' => 'Google Meet',   'video' => false],
            str_contains($host, 'teams.microsoft') || str_contains($host, 'teams.live') => ['key' => 'teams', 'label' => 'Teams', 'video' => false],
            default                                              => ['key' => 'web',     'label' => $host ?: 'Link', 'video' => false],
        };
    }

    public function provider(): array
    {
        return static::detect($this->url);
    }
}
