<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\SpConsultant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Free times of SP consultants for the lead-page meeting card.
 *
 * The IMIN bot reads each consultant's Google Calendar and reports free time in its own 60-minute
 * blocks between 9:00 and 18:00 — not the consultant's booking page. So we store only the merged
 * free windows and build the booking-page slots ourselves: start at the consultant's bookable-from
 * time, step by their slot spacing, and keep a slot only when the whole meeting fits in a window and
 * before bookable-to. Checked against the four IMIN pages on 2026-11-30: no slot that the page does
 * not offer; a few the page offers can be missing when the bot misses an hour.
 *
 * An external cron (cron-job.org) calls runCron() every ~10 minutes in working hours; each call
 * refreshes the consultants whose data is oldest, within a time budget that fits the cron's timeout.
 */
class SpAvailability
{
    public const SOURCE_IMIN_BOT = 'imin_bot';
    public const SOURCES = [self::SOURCE_IMIN_BOT => 'IMIN bot'];

    /** Business days shown, starting tomorrow (IMIN does not take same-day meetings). */
    public const DAYS = 5;
    /** A consultant's data is refreshed when older than this. */
    public const REFRESH_AFTER_MINUTES = 40;
    /** After a failed attempt, try again sooner. */
    public const RETRY_AFTER_MINUTES = 15;
    /** Older data is not shown at all. */
    public const FRESH_FOR_MINUTES = 75;
    /** The bot's view of the program routing is asked again after this. */
    public const ROUTING_CHECK_DAYS = 7;
    /** The cron does nothing outside these hours (app timezone, Mon–Fri), to spare the bot. */
    public const CRON_FROM = '07:30';
    public const CRON_TO   = '19:30';
    /** Every question to the bot is logged (sp_availability_logs); older rows are deleted by the cron. */
    public const LOG_DAYS = 30;

    /** How each logged outcome is shown in Settings. */
    public const OUTCOMES = [
        'ok'                             => 'Answered',
        IminBotException::TIMEOUT        => 'No answer in time',
        IminBotException::UNREACHABLE    => 'Could not reach the bot',
        IminBotException::REFUSED        => 'Login refused',
        IminBotException::BOT_ERROR      => 'Bot error',
        IminBotException::UNUSABLE       => 'Answer not usable',
        IminBotException::NOT_CONFIGURED => 'Bot not set up',
    ];

    public function __construct(private IminBot $bot)
    {
    }

    public function botConfigured(): bool
    {
        return $this->bot->configured();
    }

    // ── Dates and slots ──────────────────────────────────────────────────────

    /** The next business days after $from's date, as Y-m-d in the app timezone. */
    public static function nextBusinessDays(?Carbon $from = null, int $count = self::DAYS): array
    {
        $day   = ($from ?? now())->copy()->setTimezone(config('app.timezone'))->startOfDay();
        $dates = [];
        while (count($dates) < $count) {
            $day->addDay();
            if (!$day->isWeekend()) {
                $dates[] = $day->format('Y-m-d');
            }
        }

        return $dates;
    }

    public static function isFresh(SpConsultant $c, ?Carbon $now = null): bool
    {
        return $c->availability_source
            && $c->availability
            && $c->availability_fetched_at
            && $c->availability_fetched_at->gt(($now ?? now())->copy()->subMinutes(self::FRESH_FOR_MINUTES));
    }

    /**
     * Booking-page slots from the stored free windows: [Y-m-d => ['H:i', …]] in the app timezone.
     * Dates up to today are left out. Empty when the consultant has no bookable hours or no data.
     */
    public static function slots(SpConsultant $c, ?Carbon $now = null): array
    {
        if (!$c->bookable_from || !$c->bookable_to || !$c->meeting_minutes) {
            return [];
        }
        $data = json_decode((string) $c->availability, true);
        if (!is_array($data) || !is_array($data['windows'] ?? null)) {
            return [];
        }

        $length = (int) $c->meeting_minutes;
        $step   = (int) ($c->slot_minutes ?: $length);
        $from   = self::minutes($c->bookable_from);
        $to     = self::minutes($c->bookable_to);
        $today  = ($now ?? now())->copy()->setTimezone(config('app.timezone'))->format('Y-m-d');

        $out = [];
        foreach ((array) ($data['dates'] ?? array_keys($data['windows'])) as $date) {
            if (!is_string($date) || $date <= $today) {
                continue;
            }
            $windows = array_map(fn ($w) => [self::minutes($w[0]), self::minutes($w[1])], $data['windows'][$date] ?? []);

            $list = [];
            for ($start = $from; $start + $length <= $to; $start += $step) {
                foreach ($windows as [$wStart, $wEnd]) {
                    if ($start >= $wStart && $start + $length <= $wEnd) {
                        $list[] = sprintf('%02d:%02d', intdiv($start, 60), $start % 60);
                        break;
                    }
                }
            }
            $out[$date] = $list;
        }

        return $out;
    }

    /** Slot starts as ISO-8601 strings with offset, so the browser can show them in its own timezone. */
    public static function slotStarts(SpConsultant $c, ?Carbon $now = null): array
    {
        $tz  = config('app.timezone');
        $out = [];
        foreach (self::slots($c, $now) as $date => $times) {
            foreach ($times as $time) {
                $out[] = Carbon::createFromFormat('Y-m-d H:i', $date . ' ' . $time, $tz)->toIso8601String();
            }
        }

        return $out;
    }

    // ── Talking to the bot ───────────────────────────────────────────────────

    /**
     * Asks the bot for one consultant's free time and stores it. Returns null on success, else the error.
     * $trigger is logged: 'cron' or 'manual' (the Refresh button in Settings).
     */
    public function refresh(SpConsultant $c, string $trigger = 'manual'): ?string
    {
        $started = microtime(true);
        $dates   = self::nextBusinessDays();
        $c->forceFill(['availability_checked_at' => now()])->save();

        try {
            $reply   = $this->bot->ask($this->slotsQuestion($c->name, $dates));
            $windows = self::parseFreeWindows($reply, $c->name, $dates);
        } catch (RuntimeException $e) {
            $c->forceFill(['availability_error' => Str::limit($e->getMessage(), 250)])->save();
            $this->log('slots', $trigger, $c->name, IminBotException::outcomeOf($e), $e->getMessage(), $started, $c->id);

            return $e->getMessage();
        }

        $c->forceFill([
            'availability'            => json_encode(['dates' => $dates, 'windows' => $windows]),
            'availability_fetched_at' => now(),
            'availability_error'      => null,
        ])->save();

        $slots = collect(self::slots($c))->flatten()->count();
        $this->log('slots', $trigger, $c->name, 'ok', $slots . ' free slots in ' . count($dates) . ' days', $started, $c->id, $slots);

        return null;
    }

    public function slotsQuestion(string $consultantName, array $dates): string
    {
        return 'Reply with JSON only, no prose. List every free meeting slot of consultant ' . $consultantName
            . ' on these dates: ' . implode(', ', $dates) . '. Use an empty list for a date without slots. '
            . 'Format: {"consultant":"","timezone":"IANA name","days":[{"date":"YYYY-MM-DD","slots":[{"start":"HH:MM","end":"HH:MM"}]}]}';
    }

    /**
     * Checks the bot's reply and returns merged free windows in the app timezone for the asked dates:
     * [Y-m-d => [['H:i', 'H:i'], …]]. Anything malformed inside is skipped; an unusable reply throws.
     */
    public static function parseFreeWindows(string $reply, string $consultantName, array $dates): array
    {
        $data = IminBot::extractJson($reply);
        if (!$data || !is_array($data['days'] ?? null)) {
            throw new IminBotException('Bot reply had no usable free-time list', IminBotException::UNUSABLE);
        }
        if (!empty($data['consultant']) && is_string($data['consultant'])
            && self::nameKey($data['consultant']) !== self::nameKey($consultantName)) {
            throw new IminBotException('Bot answered for ' . Str::limit($data['consultant'], 60) . ' instead', IminBotException::UNUSABLE);
        }

        $appTz = config('app.timezone');
        $botTz = is_string($data['timezone'] ?? null) && $data['timezone'] !== '' ? $data['timezone'] : $appTz;
        if (!in_array($botTz, timezone_identifiers_list(), true)) {
            throw new IminBotException('Bot gave an unknown timezone', IminBotException::UNUSABLE);
        }

        $time    = '/^([01]?\d|2[0-3]):[0-5]\d$/';
        $pad     = fn (string $t) => strlen($t) === 4 ? '0' . $t : $t;   // "9:00" → "09:00"
        $wanted  = array_flip($dates);
        $windows = array_fill_keys($dates, []);

        foreach ($data['days'] as $day) {
            $date = is_array($day) ? ($day['date'] ?? null) : null;
            if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }
            foreach ((array) ($day['slots'] ?? []) as $slot) {
                $s = is_array($slot) ? ($slot['start'] ?? null) : null;
                $e = is_array($slot) ? ($slot['end'] ?? null) : null;
                if (!is_string($s) || !is_string($e) || !preg_match($time, $s) || !(preg_match($time, $e) || $e === '24:00')) {
                    continue;
                }
                [$s, $e] = [$pad($s), $pad($e)];
                $start = Carbon::createFromFormat('Y-m-d H:i', $date . ' ' . $s, $botTz)->setTimezone($appTz);
                $end   = $e === '24:00'
                    ? Carbon::createFromFormat('Y-m-d H:i', $date . ' 00:00', $botTz)->addDay()->setTimezone($appTz)
                    : Carbon::createFromFormat('Y-m-d H:i', $date . ' ' . $e, $botTz)->setTimezone($appTz);

                $localDate = $start->format('Y-m-d');
                // Only asked dates, and only windows inside one day (meetings never cross midnight)
                if ($end->lte($start) || !isset($wanted[$localDate]) || !$end->copy()->subSecond()->isSameDay($start)) {
                    continue;
                }
                $windows[$localDate][] = [$start->format('H:i'), $end->format('H:i') === '00:00' ? '24:00' : $end->format('H:i')];
            }
        }

        return array_map(fn ($list) => self::merge($list), $windows);
    }

    // ── Cron ─────────────────────────────────────────────────────────────────

    public static function inCronHours(?Carbon $now = null): bool
    {
        $now = ($now ?? now())->copy()->setTimezone(config('app.timezone'));

        return !$now->isWeekend() && $now->format('H:i') >= self::CRON_FROM && $now->format('H:i') < self::CRON_TO;
    }

    /**
     * One cron tick: refresh the stalest consultants while the time budget lasts; when nobody
     * needed it, compare one program group's routing with the bot instead.
     */
    public function runCron(int $budgetSeconds = 10, bool $force = false): array
    {
        Setting::set('sp_availability_cron_at', now()->toDateTimeString());

        if (!$this->bot->configured()) {
            return ['skipped' => 'IMIN bot is not configured'];
        }
        if (!$force && !self::inCronHours()) {
            return ['skipped' => 'outside working hours'];
        }

        $started = microtime(true);
        $report  = ['refreshed' => [], 'routing' => null];
        $this->pruneLog();

        while (microtime(true) - $started < $budgetSeconds && ($c = $this->claimStale())) {
            $error = $this->refresh($c, 'cron');
            $report['refreshed'][] = ['consultant' => $c->name, 'ok' => $error === null] + ($error ? ['error' => $error] : []);
        }

        if (!$report['refreshed'] && microtime(true) - $started < $budgetSeconds) {
            $report['routing'] = $this->checkNextRouting();
        }

        return $report;
    }

    /** The consultant whose data is oldest and due, claimed so a parallel call won't ask too. */
    private function claimStale(): ?SpConsultant
    {
        $due = SpConsultant::query()
            ->where('is_active', true)
            ->where('availability_source', self::SOURCE_IMIN_BOT)
            ->whereNotNull('bookable_from')->whereNotNull('bookable_to')
            ->where(function ($q) {
                $q->whereNull('availability_checked_at')
                  ->orWhere(fn ($q) => $q->whereNull('availability_error')->where('availability_checked_at', '<', now()->subMinutes(self::REFRESH_AFTER_MINUTES)))
                  ->orWhere(fn ($q) => $q->whereNotNull('availability_error')->where('availability_checked_at', '<', now()->subMinutes(self::RETRY_AFTER_MINUTES)));
            })
            ->orderBy('availability_checked_at')
            ->orderBy('sort_order')
            ->limit(5)
            ->get();

        foreach ($due as $c) {
            $claim = SpConsultant::whereKey($c->id);
            $c->availability_checked_at
                ? $claim->where('availability_checked_at', $c->availability_checked_at)
                : $claim->whereNull('availability_checked_at');
            if ($claim->update(['availability_checked_at' => now()]) === 1) {
                return $c;
            }
        }

        return null;
    }

    // ── Routing check ────────────────────────────────────────────────────────

    /**
     * Program groups to compare with the bot, one per country: the country's routed programs and
     * our consultant order (null when the programs of that country are routed differently).
     */
    public static function routingGroups(): Collection
    {
        $rows = DB::table('sp_consultant_program as scp')
            ->join('programs as p', 'p.id', '=', 'scp.program_id')
            ->join('sp_consultants as c', 'c.id', '=', 'scp.sp_consultant_id')
            ->where('p.is_active', true)
            ->where('c.is_active', true)
            ->where('c.availability_source', self::SOURCE_IMIN_BOT)
            ->orderBy('p.country')->orderBy('p.name')->orderBy('scp.priority')
            ->get(['p.id as program_id', 'p.country', 'p.name as program', 'c.name as consultant']);

        return $rows->groupBy('country')->map(function ($countryRows, $country) {
            $orders = $countryRows->groupBy('program_id')->map(fn ($r) => $r->pluck('consultant')->all());
            $unique = $orders->map(fn ($o) => implode('|', $o))->unique();

            return [
                'label'       => $country,
                'country'     => $country,
                'program_ids' => $orders->keys()->all(),
                'programs'    => $countryRows->unique('program_id')->pluck('program')->all(),
                'our_order'   => $unique->count() === 1 ? $orders->first() : null,
            ];
        })->values();
    }

    /** Asks the bot about the program group checked longest ago (if due). Returns a short report. */
    public function checkNextRouting(): ?array
    {
        $groups = self::routingGroups()->keyBy('label');
        if ($groups->isEmpty()) {
            return null;
        }

        DB::table('sp_routing_checks')->whereNotIn('label', $groups->keys())->delete();
        foreach ($groups as $label => $g) {
            DB::table('sp_routing_checks')->updateOrInsert(
                ['label' => $label],
                ['country' => $g['country'], 'program_ids' => implode(',', $g['program_ids']), 'updated_at' => now()]
            );
        }

        $due = DB::table('sp_routing_checks')
            ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subDays(self::ROUTING_CHECK_DAYS)))
            ->orderBy('checked_at')
            ->first();
        if (!$due) {
            return null;
        }
        $claimed = DB::table('sp_routing_checks')->where('id', $due->id)
            ->where(fn ($q) => $due->checked_at ? $q->where('checked_at', $due->checked_at) : $q->whereNull('checked_at'))
            ->update(['checked_at' => now()]);
        if (!$claimed) {
            return null;
        }

        $g       = $groups[$due->label];
        $started = microtime(true);
        try {
            $reply = $this->bot->ask($this->routingQuestion($g['country'], $g['programs']));
            $names = self::parseRouting($reply);
            DB::table('sp_routing_checks')->where('id', $due->id)->update(['bot_order' => json_encode($names), 'error' => null]);
            $this->log('routing', 'cron', $due->label, 'ok', implode(' › ', $names), $started);

            return ['label' => $due->label, 'bot_order' => $names];
        } catch (RuntimeException $e) {
            DB::table('sp_routing_checks')->where('id', $due->id)->update(['error' => Str::limit($e->getMessage(), 250)]);
            $this->log('routing', 'cron', $due->label, IminBotException::outcomeOf($e), $e->getMessage(), $started);

            return ['label' => $due->label, 'error' => $e->getMessage()];
        }
    }

    // ── Activity log ─────────────────────────────────────────────────────────

    /**
     * One row per question to the bot; failures also go to the Laravel log.
     * A broken log never breaks the feature itself.
     */
    private function log(string $kind, string $trigger, string $label, string $outcome, ?string $message, float $started, ?int $consultantId = null, ?int $slots = null): void
    {
        $ms = (int) round((microtime(true) - $started) * 1000);
        if ($outcome !== 'ok') {
            Log::warning("SP free times: {$kind} question for {$label} failed ({$outcome}): {$message}", ['trigger' => $trigger, 'ms' => $ms]);
        }

        try {
            DB::table('sp_availability_logs')->insert([
                'kind'             => $kind,
                'trigger'          => $trigger,
                'sp_consultant_id' => $consultantId,
                'label'            => Str::limit($label, 150, ''),
                'outcome'          => $outcome,
                'message'          => $message !== null ? Str::limit($message, 250) : null,
                'slots'            => $slots,
                'duration_ms'      => $ms,
                'created_at'       => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('SP free times: could not write the activity log: ' . $e->getMessage());
        }
    }

    private function pruneLog(): void
    {
        try {
            DB::table('sp_availability_logs')->where('created_at', '<', now()->subDays(self::LOG_DAYS))->delete();
        } catch (\Throwable) {
            // no log table yet: nothing to prune
        }
    }

    /**
     * For Settings: the last 7 days per consultant / country (answered, failed, last problem)
     * and the latest $limit questions.
     */
    public static function activity(int $limit = 50): array
    {
        try {
            $week   = DB::table('sp_availability_logs')->where('created_at', '>=', now()->subDays(7))->orderByDesc('id')->get();
            $recent = DB::table('sp_availability_logs')->orderByDesc('id')->limit($limit)->get();
        } catch (\Throwable) {
            return ['summary' => collect(), 'recent' => collect()];
        }

        $summary = $week->groupBy(fn ($r) => $r->kind . '|' . $r->label)->map(function ($rows) {
            $failed = $rows->where('outcome', '!=', 'ok');
            $last   = $failed->first();

            return (object) [
                'kind'            => $rows->first()->kind,
                'label'           => $rows->first()->label,
                'answered'        => $rows->where('outcome', 'ok')->count(),
                'failed'          => $failed->count(),
                'avg_ms'          => (int) round($rows->avg('duration_ms')),
                'last_problem'    => $last ? (self::OUTCOMES[$last->outcome] ?? $last->outcome) . ($last->message ? ' — ' . $last->message : '') : null,
                'last_problem_at' => $last?->created_at,
            ];
        })->sortBy([['kind', 'desc'], ['label', 'asc']])->values();

        return ['summary' => $summary, 'recent' => $recent];
    }

    public function routingQuestion(string $country, array $programs): string
    {
        return 'Reply with JSON only, no prose. Which IMIN consultants handle clients interested in ' . $country
            . ' (' . implode(', ', $programs) . '), in priority order, first choice first? Format: {"consultants":["Full Name"]}';
    }

    public static function parseRouting(string $reply): array
    {
        $data  = IminBot::extractJson($reply);
        $names = collect($data['consultants'] ?? null)->filter(fn ($n) => is_string($n) && trim($n) !== '')
            ->map(fn ($n) => Str::limit(trim($n), 80, ''))->values()->all();
        if (!$names) {
            throw new IminBotException('Bot reply had no consultant list', IminBotException::UNUSABLE);
        }

        return $names;
    }

    /** Same person whatever the spelling of Turkish letters or spacing ("Yurdakuloğlu" = "Yurdakuloglu"). */
    public static function nameKey(string $name): string
    {
        return preg_replace('/\s+/', ' ', strtolower(trim(Str::ascii($name))));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hhmm, 0, 5)));

        return $h * 60 + $m;
    }

    /** Sorts windows and joins the ones that touch or overlap. */
    private static function merge(array $windows): array
    {
        usort($windows, fn ($a, $b) => strcmp($a[0], $b[0]));
        $merged = [];
        foreach ($windows as $w) {
            $last = count($merged) - 1;
            if ($last >= 0 && $w[0] <= $merged[$last][1]) {
                if ($w[1] > $merged[$last][1]) {
                    $merged[$last][1] = $w[1];
                }
            } else {
                $merged[] = $w;
            }
        }

        return $merged;
    }
}
