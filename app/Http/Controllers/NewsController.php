<?php

namespace App\Http\Controllers;

use App\Models\NewsArticle;
use App\Models\NewsRead;
use App\Models\Notification;
use App\Models\User;
use App\Services\ImiNewsService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class NewsController extends Controller
{
    public const NOTIFICATION_TYPE = 'news_must_read';

    public function __construct(private ImiNewsService $news) {}

    public function index(Request $request): View
    {
        $user = $this->authorizeInternal();
        $isAdmin = $user->isInternalAdmin();

        $this->news->refreshInBackgroundIfStale();

        $country = in_array($request->query('country'), NewsArticle::COUNTRIES, true) ? $request->query('country') : null;
        $topic   = array_key_exists((string) $request->query('topic'), NewsArticle::TOPICS) ? $request->query('topic') : null;
        $scope   = in_array($request->query('scope'), ['industry', 'must_read', 'unread', 'hidden'], true) ? $request->query('scope') : null;
        if ($scope === 'hidden' && !$isAdmin) {
            $scope = null;
        }

        $articles = NewsArticle::query()
            ->when($scope === 'hidden', fn ($q) => $q->where('is_hidden', true), fn ($q) => $q->visible())
            // Tags are stored as JSON text (prod DB has no JSON type/functions) — match the quoted value.
            ->when($country, fn ($q) => $q->where('countries', 'like', '%"' . $country . '"%'))
            ->when($topic, fn ($q) => $q->where('topics', 'like', '%"' . str_replace('_', '\_', $topic) . '"%'))
            ->when($scope === 'industry', fn ($q) => $q->where('is_industry', true))
            ->when($scope === 'must_read', fn ($q) => $q->where('is_must_read', true))
            ->when($scope === 'unread', fn ($q) => $q->where('is_must_read', true)
                ->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $user->id)->whereNotNull('read_at')))
            ->with([
                'reads' => fn ($q) => $q->where('user_id', $user->id),
                'markedBy:id,name',
            ])
            ->when($isAdmin, fn ($q) => $q->withCount([
                // the admin who marked it is not expected to confirm
                'reads as read_count' => fn ($r) => $r->whereNotNull('read_at')
                    ->whereIn('user_id', $this->internalUserIds())
                    ->whereColumn('news_reads.user_id', '!=', 'news_articles.must_read_by'),
            ]))
            ->orderByDesc('published_at')
            ->paginate(30)
            ->withQueryString();

        return view('news.index', [
            'articles'       => $articles,
            'isAdmin'        => $isAdmin,
            'country'        => $country,
            'topic'          => $topic,
            'scope'          => $scope,
            'lastFetchedAt'  => $this->news->lastFetchedAt(),
            'internalCount'  => $isAdmin ? count($this->internalUserIds()) : 0,
            'unreadMustRead' => NewsArticle::unreadMustReadCount($user->id),
        ]);
    }

    /** Logs the click-through, then sends the user to the article on IMI Daily. */
    public function open(NewsArticle $article): RedirectResponse
    {
        $user = $this->authorizeInternal();

        try {
            NewsRead::insertOrIgnore([
                'news_article_id' => $article->id,
                'user_id'         => $user->id,
                'opened_at'       => now(),
            ]);
            NewsRead::where('news_article_id', $article->id)
                ->where('user_id', $user->id)
                ->whereNull('opened_at')
                ->update(['opened_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('News open tracking failed', ['article' => $article->id, 'error' => $e->getMessage()]);
        }

        return redirect()->away($article->url);
    }

    /** User confirms they have read a Must Read article. */
    public function markRead(NewsArticle $article): JsonResponse
    {
        $user = $this->authorizeInternal();

        $read = NewsRead::where('news_article_id', $article->id)->where('user_id', $user->id)->first();
        if (!$read?->opened_at) {
            return response()->json(['message' => 'Open the article first, then mark it as read.'], 422);
        }

        if (!$read->read_at) {
            NewsRead::where('news_article_id', $article->id)
                ->where('user_id', $user->id)
                ->update(['read_at' => now()]);
        }

        Notification::where('user_id', $user->id)
            ->where('type', self::NOTIFICATION_TYPE)
            ->whereNull('read_at')
            ->where('meta', 'LIKE', '%' . $this->notificationKey($article) . '%')
            ->update(['read_at' => now()]);

        return response()->json([
            'read_at'       => now()->format('d M Y H:i'),
            'unread_count'  => NewsArticle::unreadMustReadCount($user->id),
        ]);
    }

    /** Admin: mark / unmark as Must Read. Marking notifies every other internal user. */
    public function toggleMustRead(Request $request, NewsArticle $article): RedirectResponse
    {
        $admin = $this->authorizeAdmin();

        if ($article->is_must_read) {
            $article->update([
                'is_must_read'   => false,
                'must_read_note' => null,
                'must_read_by'   => null,
                'must_read_at'   => null,
            ]);

            // Pending notifications would now point at a normal headline.
            Notification::where('type', self::NOTIFICATION_TYPE)
                ->whereNull('read_at')
                ->where('meta', 'LIKE', '%' . $this->notificationKey($article) . '%')
                ->delete();

            return back()->with('news_success', 'Removed from Must Read.');
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $note = trim((string) ($data['note'] ?? '')) ?: null;

        $article->update([
            'is_must_read'   => true,
            'is_hidden'      => false,
            'must_read_note' => $note,
            'must_read_by'   => $admin->id,
            'must_read_at'   => now(),
        ]);

        $recipients = array_values(array_diff($this->internalUserIds(), [$admin->id]));

        NotificationService::sendToAll(
            $recipients,
            self::NOTIFICATION_TYPE,
            'Must Read: ' . \Illuminate\Support\Str::limit($article->title, 90),
            $note ? $admin->name . ': ' . \Illuminate\Support\Str::limit($note, 160) : 'Marked by ' . $admin->name . ' — please read and confirm.',
            route('news.index', ['scope' => 'unread']) . '#news-' . $article->id,
            ['news_key' => $this->notificationKey($article)],
        );

        return back()->with('news_success', 'Marked as Must Read — ' . count($recipients) . ' internal user(s) notified.');
    }

    /** Admin: correct the automatic tags or hide an irrelevant headline. */
    public function updateTags(Request $request, NewsArticle $article): RedirectResponse
    {
        $this->authorizeAdmin();

        $data = $request->validate([
            'countries'   => ['nullable', 'array'],
            'countries.*' => ['string', 'in:' . implode(',', NewsArticle::COUNTRIES)],
            'topics'      => ['nullable', 'array'],
            'topics.*'    => ['string', 'in:' . implode(',', array_keys(NewsArticle::TOPICS))],
            'is_industry' => ['nullable', 'boolean'],
            'is_hidden'   => ['nullable', 'boolean'],
        ]);

        $article->update([
            'countries'   => array_values($data['countries'] ?? []),
            'topics'      => array_values($data['topics'] ?? []),
            'is_industry' => (bool) ($data['is_industry'] ?? false),
            'is_hidden'   => (bool) ($data['is_hidden'] ?? false),
            'tags_edited' => true,
        ]);

        return back()->with('news_success', $article->is_hidden ? 'Headline hidden.' : 'Tags updated.');
    }

    /** Admin: fetch now instead of waiting for the 6-hour refresh. */
    public function refresh(): RedirectResponse
    {
        $this->authorizeAdmin();

        try {
            $result = $this->news->refresh();
        } catch (\Throwable $e) {
            Log::warning('IMI news manual refresh failed', ['error' => $e->getMessage()]);
            return back()->with('news_error', 'Could not reach IMI Daily: ' . $e->getMessage());
        }

        if ($result === null) {
            return back()->with('news_success', 'A refresh is already running — reload in a few seconds.');
        }

        return back()->with('news_success', "Checked {$result['fetched']} headlines — {$result['created']} new, {$result['updated']} updated.");
    }

    /** Admin: who opened / confirmed a Must Read article. */
    public function report(NewsArticle $article): JsonResponse
    {
        $this->authorizeAdmin();

        $reads = NewsRead::where('news_article_id', $article->id)->get()->keyBy('user_id');

        $rows = User::whereIn('id', $this->internalUserIds())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($u) => [
                'name'      => $u->name,
                'opened_at' => $reads->get($u->id)?->opened_at?->format('d M Y H:i'),
                'read_at'   => $reads->get($u->id)?->read_at?->format('d M Y H:i'),
                'is_marker' => $u->id === $article->must_read_by,
            ])
            ->values();

        return response()->json([
            'title' => $article->title,
            'rows'  => $rows,
        ]);
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function authorizeInternal(): User
    {
        $user = auth()->user()->loadMissing('company');
        abort_unless($user->company?->type === 'internal', 403);
        return $user;
    }

    private function authorizeAdmin(): User
    {
        $user = $this->authorizeInternal();
        abort_unless($user->isInternalAdmin(), 403);
        return $user;
    }

    /** @return string[] UUIDs of users in internal companies */
    private function internalUserIds(): array
    {
        static $ids = null;
        return $ids ??= User::whereHas('company', fn ($q) => $q->where('type', 'internal'))
            ->pluck('id')
            ->all();
    }

    /** Unique token stored in notification meta (dedup in NotificationService uses LIKE on meta values). */
    private function notificationKey(NewsArticle $article): string
    {
        return 'news#' . $article->id . '#';
    }
}
