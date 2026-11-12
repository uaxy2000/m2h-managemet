<?php

namespace App\Services;

use App\Models\NewsArticle;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pulls headlines from the IMI Daily public API and keeps only the ones relevant to us.
 *
 * The API returns headline, date, url and IMI categories only (no body, no country tags),
 * so country/topic tagging is done here from the headline. Terms: show "Source: IMI Daily"
 * with a link to each item, and store only the records we need (no bulk copies).
 * Rate limit 60 req/min — we make a single request per refresh, at most every 6 hours.
 */
class ImiNewsService
{
    private const ENDPOINT      = 'https://www.imidaily.com/api/v1/news';
    private const STALE_HOURS   = 6;
    private const RETRY_MINUTES = 30;   // after a failed attempt, don't retry on every page load
    private const SETTING_KEY   = 'imi_news_last_fetch_at';
    private const ATTEMPT_KEY   = 'imi_news_last_attempt_at';

    private const COUNTRY_PATTERNS = [
        'Greece'   => '/\b(Greece|Greek|Greeks|Athens)\b/iu',
        'Portugal' => '/\b(Portugal|Portuguese|Lisbon)\b/iu',
        'Malta'    => '/\b(Malta|Maltese|Valletta)\b/iu',
        'Italy'    => '/\b(Italy|Italian|Italians|Rome|Milan)\b/iu',
    ];

    private const TOPIC_PATTERNS = [
        'golden_visa' => '/golden visa|investor visa|residence[- ]by[- ]investment|residency[- ]by[- ]investment|\bRBI\b|\bMPRP\b|permanent residen|residence permit|residence program/iu',
        'tax'         => '/\btax|non[- ]dom/iu',
        'citizenship' => '/citizenship|naturali[sz]|passport|by descent/iu',
        'processing'  => '/backlog|processing|applications|approvals|statistic|\bdemand\b|record high|\bQ[1-4]\b/iu',
        'policy'      => '/propos|\bbill\b|abolish|scrap|revok|\blaw\b|amend|reform|suspend|\bban\b|\brules?\b|regulat|parliament|minister|decree|to end\b|ending|tighten|\bdrops?\b|\breview/iu',
    ];

    /** Never stored, whatever the headline says (property ads, not news). */
    private const EXCLUDED_CATEGORIES = ['Real Estate Listings'];

    /** Industry = general golden visa / RBI news, not tied to one of our countries. */
    private const INDUSTRY_PATTERN = '/golden visa|residence[- ]by[- ]investment|residency[- ]by[- ]investment|investor visa|investment migration|residence permit|\bRBI\b/iu';

    /** Never Industry: Caribbean CBI, US/EB-5, listings, people news. */
    private const INDUSTRY_EXCLUDED_CATEGORIES = [
        'Caribbean', 'North America', 'Real Estate Listings', 'IM People in The News', 'LatAm Linc', 'Latin-America',
    ];
    private const INDUSTRY_EXCLUDED_PATTERN = '/EB-5|ESTA|\bU\.?S\.?\b|America|Caribbean|St\.? Kitts|Saint Kitts|Grenada|Dominica|Antigua|St\.? Lucia|Saint Lucia|Vanuatu|Nauru/iu';

    public function lastFetchedAt(): ?Carbon
    {
        $v = Setting::get(self::SETTING_KEY);
        return $v ? Carbon::parse($v) : null;
    }

    public function isStale(): bool
    {
        $last = $this->lastFetchedAt();
        if ($last && $last->gte(now()->subHours(self::STALE_HOURS))) {
            return false;
        }

        // Back off after a failed attempt so an IMI outage doesn't slow down every page load.
        $attempt = Setting::get(self::ATTEMPT_KEY);
        return !$attempt || Carbon::parse($attempt)->lt(now()->subMinutes(self::RETRY_MINUTES));
    }

    /**
     * Called from page loads (no cron on the server). Runs in the terminate phase; on PHP-FPM
     * that is after the response is sent. On IIS/FastCGI the first visitor after 6 hours
     * waits for the single request (short timeouts keep that under a few seconds).
     */
    public function refreshInBackgroundIfStale(): void
    {
        try {
            if (!$this->isStale()) {
                return;
            }
            Setting::set(self::ATTEMPT_KEY, now()->toDateTimeString());
            app()->terminating(function () {
                try {
                    $this->refresh();
                } catch (\Throwable $e) {
                    Log::warning('IMI news background refresh failed', ['error' => $e->getMessage()]);
                }
            });
        } catch (\Throwable $e) {
            Log::warning('IMI news stale check failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Fetch the latest headlines and upsert relevant ones.
     *
     * @return array{fetched:int, created:int, updated:int}|null  null when another refresh holds the lock
     */
    public function refresh(): ?array
    {
        $lock = Cache::lock('imi_news_refresh', 60);
        if (!$lock->get()) {
            return null;
        }

        try {
            $response = Http::connectTimeout(3)
                ->timeout(6)
                ->withHeaders(['User-Agent' => 'CRM-NewsFetcher/1.0', 'Accept' => 'application/json'])
                ->get(self::ENDPOINT, ['limit' => 100]);

            if (!$response->successful()) {
                throw new \RuntimeException('IMI Daily API returned HTTP ' . $response->status());
            }

            $data     = $response->json('data');
            $articles = is_array($data) && array_is_list($data) ? $data : ($data['articles'] ?? []);

            $created = $updated = 0;
            foreach ($articles as $a) {
                $result = $this->upsert($a);
                if ($result === 'created') $created++;
                if ($result === 'updated') $updated++;
            }

            // Only mark as fetched after a successful call, so a failure is retried on the next page load.
            Setting::set(self::SETTING_KEY, now()->toDateTimeString());

            return ['fetched' => count($articles), 'created' => $created, 'updated' => $updated];
        } finally {
            $lock->release();
        }
    }

    private function upsert(array $a): ?string
    {
        $url   = trim((string) ($a['url'] ?? ''));
        $title = trim(html_entity_decode((string) ($a['title'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || $title === '' || !str_starts_with($url, 'https://www.imidaily.com/')) {
            return null;
        }

        $categories = array_values(array_filter((array) ($a['categories'] ?? []), 'is_string'));
        $tags       = static::classify($title, $categories);
        $existing   = NewsArticle::where('url_hash', sha1($url))->first();

        // Not relevant to us → don't store (terms: only keep records we need).
        if (!$existing && !$tags['countries'] && !$tags['is_industry']) {
            return null;
        }

        $publishedAt = !empty($a['published_at'])
            ? Carbon::parse($a['published_at'])->setTimezone(config('app.timezone'))
            : null;

        $base = [
            'url'          => mb_substr($url, 0, 1000),
            'title'        => mb_substr($title, 0, 500),
            'published_at' => $publishedAt,
            'categories'   => $categories,
        ];

        if ($existing) {
            $existing->fill($base);
            if (!$existing->tags_edited) {
                $existing->fill($tags);
            }
            if (!$existing->isDirty()) {
                return null;
            }
            $existing->save();
            return 'updated';
        }

        NewsArticle::create($base + $tags + ['url_hash' => sha1($url)]);
        return 'created';
    }

    /**
     * Tag a headline with our countries, topics and the Industry flag.
     *
     * @return array{countries: string[], topics: string[], is_industry: bool}
     */
    public static function classify(string $title, array $categories = []): array
    {
        if (array_intersect($categories, self::EXCLUDED_CATEGORIES)) {
            return ['countries' => [], 'topics' => [], 'is_industry' => false];
        }

        $countries = [];
        foreach (self::COUNTRY_PATTERNS as $country => $re) {
            if (preg_match($re, $title)) {
                $countries[] = $country;
            }
        }

        $topics = [];
        foreach (self::TOPIC_PATTERNS as $topic => $re) {
            if (preg_match($re, $title)) {
                $topics[] = $topic;
            }
        }

        $isIndustry = !$countries
            && preg_match(self::INDUSTRY_PATTERN, $title)
            && !array_intersect($categories, self::INDUSTRY_EXCLUDED_CATEGORIES)
            && !preg_match(self::INDUSTRY_EXCLUDED_PATTERN, $title);

        return ['countries' => $countries, 'topics' => $topics, 'is_industry' => (bool) $isIndustry];
    }
}
