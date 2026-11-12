<?php

namespace App\Http\Controllers;

use App\Models\CardTask;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\NewsArticle;
use App\Models\Notification;
use App\Models\Task;
use App\Services\ImiNewsService;
use Carbon\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $user     = auth()->user()->loadMissing('company');
        $ownOnly  = $this->ownLeadsOnly($user);

        $leadQuery = Lead::query()
            ->when($ownOnly, fn ($q) => $q->where('assigned_to', $user->id));

        $totalLeads  = (clone $leadQuery)->count();
        $metaLeads   = (clone $leadQuery)->where('source', 'meta_ad')->count();
        $duplicates  = (clone $leadQuery)->where('is_duplicate_flag', true)->count();
        $newThisWeek = (clone $leadQuery)->where('created_at', '>=', now()->startOfWeek())->count();

        $taskBase = Task::where('is_done', false)
            ->when($ownOnly, fn ($q) => $q->where('assigned_to', $user->id));

        $openTasks   = (clone $taskBase)->count();
        $todayTasks  = (clone $taskBase)->whereDate('due_at', today())->count();
        $overdueTasks = (clone $taskBase)->whereDate('due_at', '<', today())->count();

        $recentLeads = (clone $leadQuery)
            ->with(['stage', 'assignedTo', 'tags'])
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        // This week's tasks for the current user
        $weekStart = now()->startOfWeek(Carbon::MONDAY);
        $weekEnd   = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
        $userFilter = fn ($q) => $q->where(fn ($q2) => $q2->where('assigned_to', $user->id)->orWhere('created_by', $user->id));

        $weekLeadTasks = Task::with(['lead:id,first_name,last_name'])
            ->whereNotNull('due_at')
            ->whereBetween('due_at', [$weekStart, $weekEnd])
            ->where($userFilter)
            ->get()
            ->map(fn ($t) => [
                'title'       => $t->title,
                'is_done'     => (bool) $t->is_done,
                'due_at'      => $t->due_at,
                'context'     => $t->lead ? trim(($t->lead->first_name ?? '') . ' ' . ($t->lead->last_name ?? '')) : null,
                'context_url' => $t->lead_id ? route('leads.show', $t->lead_id) : null,
            ]);

        $weekBoardTasks = CardTask::with(['card:id,board_id,title', 'card.board:id,title'])
            ->whereNotNull('due_at')
            ->whereBetween('due_at', [$weekStart, $weekEnd])
            ->where($userFilter)
            ->get()
            ->map(fn ($t) => [
                'title'       => $t->title,
                'is_done'     => (bool) $t->is_done,
                'due_at'      => $t->due_at,
                'context'     => $t->card?->board?->title ? ($t->card->board->title . ' · ' . ($t->card->title ?? '')) : null,
                'context_url' => $t->card?->board_id ? route('boards.show', $t->card->board_id) : null,
            ]);

        $weekTasks  = $weekLeadTasks->concat($weekBoardTasks)->sortBy('due_at')->values();
        $weekDayMap = [];
        foreach ($weekTasks as $t) {
            $key = $t['due_at']->format('Y-m-d');
            $weekDayMap[$key][] = $t;
        }

        // This week's meetings
        $weekMeetings = Meeting::with(['room'])
            ->whereBetween('start_at', [$weekStart, $weekEnd])
            ->when(!$user->isInternalAdmin(), fn ($q) => $q->whereHas('participants', fn ($p) =>
                $p->where('participant_type', 'internal_user')->where('participant_id', $user->id)
            ))
            ->orderBy('start_at')
            ->get();

        $weekMeetingDayMap = [];
        foreach ($weekMeetings as $m) {
            $weekMeetingDayMap[$m->start_at->format('Y-m-d')][] = $m;
        }

        $unreadNotifications = Notification::where('user_id', $user->id)
            ->whereNull('read_at')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        [$showNews, $newsItems] = $this->newsCard($user);

        return view('dashboard', compact(
            'totalLeads', 'metaLeads', 'duplicates', 'newThisWeek',
            'openTasks', 'todayTasks', 'overdueTasks', 'recentLeads', 'ownOnly',
            'weekStart', 'weekEnd', 'weekTasks', 'weekDayMap',
            'weekMeetings', 'weekMeetingDayMap',
            'unreadNotifications', 'showNews', 'newsItems'
        ));
    }

    /**
     * Market News card (internal users only): unconfirmed Must Read items first, then the latest headlines.
     * Also kicks off the 6-hourly IMI Daily refresh after the response is sent (no cron on the server).
     */
    private function newsCard($user): array
    {
        if ($user->company?->type !== 'internal') {
            return [false, collect()];
        }

        try {
            app(ImiNewsService::class)->refreshInBackgroundIfStale();

            $withMyRead = ['reads' => fn ($q) => $q->where('user_id', $user->id)];

            $unreadMustRead = NewsArticle::visible()
                ->where('is_must_read', true)
                ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('read_at'))
                ->with($withMyRead)
                ->orderByDesc('must_read_at')
                ->limit(3)
                ->get();

            $latest = NewsArticle::visible()
                ->with($withMyRead)
                ->orderByDesc('published_at')
                ->limit(5)
                ->get();

            return [true, $unreadMustRead->concat($latest)->unique('id')->take(5)->values()];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Dashboard news card failed', ['error' => $e->getMessage()]);
            return [true, collect()];
        }
    }

    private function ownLeadsOnly($user): bool
    {
        if ($user->isInternalAdmin()) {
            return false;
        }

        return $user->company?->type === 'internal';
    }
}
