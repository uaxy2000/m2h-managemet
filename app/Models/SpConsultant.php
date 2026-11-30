<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * A service provider's sales consultant (e.g. IMIN) whose public booking page our reps use
 * to set a meeting for a lead. Programs are routed to consultants in priority order.
 */
class SpConsultant extends Model
{
    protected $fillable = [
        'service_provider_id', 'name', 'email', 'booking_url', 'embed_url',
        'meeting_minutes', 'slot_minutes', 'bookable_from', 'bookable_to', 'availability_source',
        'color', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'is_active'               => 'boolean',
        'sort_order'              => 'integer',
        'meeting_minutes'         => 'integer',
        'slot_minutes'            => 'integer',
        'availability_fetched_at' => 'datetime',
        'availability_checked_at' => 'datetime',
    ];

    /** Meeting lengths a booking can be recorded with (also the choices in Settings). */
    public const DURATIONS = [15, 30, 45, 60, 90];

    public function serviceProvider(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'service_provider_id');
    }

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'sp_consultant_program')->withPivot('priority');
    }

    public function frameUrl(): string
    {
        return $this->embed_url ?: $this->booking_url;
    }

    /** Minutes between two slot starts on the booking page (longer than the meeting when it has a buffer). */
    public function slotSpacing(): int
    {
        return (int) ($this->slot_minutes ?: $this->meeting_minutes);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        return mb_strtoupper(collect($parts)->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    }

    /**
     * Active consultants for each program, in priority order: [program_id => Collection<SpConsultant>].
     * When a service provider is given, only that provider's consultants are returned.
     * Programs with no consultant are left out.
     */
    public static function routesFor(iterable $programIds, ?string $serviceProviderId = null): Collection
    {
        $programIds = collect($programIds)->filter()->values();
        if ($programIds->isEmpty()) {
            return collect();
        }

        $rows = static::query()
            ->join('sp_consultant_program as scp', 'scp.sp_consultant_id', '=', 'sp_consultants.id')
            ->whereIn('scp.program_id', $programIds)
            ->where('sp_consultants.is_active', true)
            ->when($serviceProviderId, fn ($q) => $q->where('sp_consultants.service_provider_id', $serviceProviderId))
            ->orderBy('scp.priority')
            ->orderBy('sp_consultants.sort_order')
            ->get(['sp_consultants.*', 'scp.program_id as route_program_id', 'scp.priority as route_priority']);

        return $rows->groupBy('route_program_id');
    }

    /**
     * Google appointment-schedule pages can be framed only on Google's embed path:
     * /calendar/appointments/schedules/{id}?gv=true. The short link (calendar.app.google/…)
     * redirects to /appointments/schedules/{id}, which sends X-Frame-Options: SAMEORIGIN,
     * so the schedule id is taken from either form and rebuilt on the embed path.
     * Returns null for any other kind of page, which is then opened as it is.
     */
    public static function resolveEmbedUrl(string $bookingUrl): ?string
    {
        $url = $bookingUrl;

        if (preg_match('#^https://calendar\.app\.google/#i', $url)) {
            try {
                $response = Http::withoutRedirecting()->timeout(8)->get($url);
                $location = $response->header('Location');
                if (!$location) {
                    return null;
                }
                $url = $location;
            } catch (\Throwable) {
                return null;
            }
        }

        if (!preg_match('#^https://calendar\.google\.com/(?:calendar/)?appointments/schedules/([A-Za-z0-9_-]+)#', $url, $m)) {
            return null;
        }

        return 'https://calendar.google.com/calendar/appointments/schedules/' . $m[1] . '?gv=true';
    }
}
