<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Meeting extends Model
{
    protected $fillable = [
        'title', 'description', 'start_at', 'end_at',
        'room_id', 'is_online', 'online_url', 'google_event_id', 'created_by',
        'ical_uid', 'ical_sequence', 'ical_status', 'sp_consultant_id',
    ];

    protected $casts = [
        'start_at'      => 'datetime',
        'end_at'        => 'datetime',
        'is_online'     => 'boolean',
        'ical_sequence' => 'integer',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(MeetingRoom::class, 'room_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function spConsultant(): BelongsTo
    {
        return $this->belongsTo(SpConsultant::class);
    }

    /**
     * Booked on a service-provider consultant's own booking page: the provider already sent
     * the real invitation (with its own video link), so our calendar copy must not invite anyone.
     */
    public function isSpBooking(): bool
    {
        return !empty($this->sp_consultant_id);
    }

    /** Meetings booked with a service-provider consultant for this lead. */
    public function scopeSpBookingsForLead($query, string $leadId)
    {
        return $query->whereNotNull('sp_consultant_id')
            ->whereHas('participants', fn ($p) => $p->where('participant_type', 'lead')->where('participant_id', $leadId));
    }

    public function overlaps(string $startAt, string $endAt, ?int $excludeId = null): bool
    {
        $q = static::where('start_at', '<', $endAt)
            ->where('end_at', '>', $startAt);
        if ($excludeId) {
            $q->where('id', '!=', $excludeId);
        }
        return $q->exists();
    }
}
