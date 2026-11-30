<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Program;
use App\Models\SpConsultant;
use App\Services\GoogleCalendarService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Meetings that our reps book on a service provider consultant's own booking page
 * (e.g. IMIN's Google appointment schedules). The provider sends the real invitation;
 * here we only record what was booked so it shows on the lead, in Meetings and on the dashboard.
 */
class SpMeetingController extends Controller
{
    public function __construct(private GoogleCalendarService $gcal) {}

    /** Program → consultants in priority order, for looking up without a lead. */
    public function directory(): View
    {
        abort_unless(auth()->user()->isInternalStaff(), 403);

        $programs = Program::where('is_active', true)
            ->with(['spConsultants' => fn ($q) => $q->where('is_active', true)->with('serviceProvider')])
            ->orderBy('country')->orderBy('name')
            ->get();

        [$covered, $uncovered] = $programs->partition(fn ($p) => $p->spConsultants->isNotEmpty());

        // One row per country + identical consultant order, so e.g. all Caribbean options of a
        // country share a line instead of repeating the same consultant.
        $rows = $covered
            ->groupBy(fn ($p) => $p->country . '|' . $p->spConsultants->pluck('id')->implode(','))
            ->map(fn ($group) => [
                'country'     => $group->first()->country,
                'programs'    => $group->pluck('name')->all(),
                'program_id'  => $group->first()->id,
                'consultants' => $group->first()->spConsultants,
            ])
            ->values();

        return view('consultant-calendars.index', [
            'rows'      => $rows,
            'uncovered' => $uncovered->groupBy('country')->map(fn ($g) => $g->pluck('name')->all()),
        ]);
    }

    public function store(Request $request, Lead $lead): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user->isInternalStaff(), 403);

        $lead->loadMissing('collaborators');
        $forceOwn = !$user->isInternalAdmin() && $user->company?->type === 'internal';
        if ($forceOwn) {
            abort_unless($lead->isAccessibleBy($user), 403);
        }

        $data = $request->validate([
            'sp_consultant_id' => 'required|integer|exists:sp_consultants,id',
            'program_id'       => 'nullable|string|exists:programs,id',
            'program_label'    => 'nullable|string|max:150',
            'date'             => 'required|date_format:Y-m-d',
            'time'             => 'required|date_format:H:i',
            'duration'         => 'required|integer|in:' . implode(',', SpConsultant::DURATIONS),
            'tz'               => 'nullable|timezone:all',
            'attend'           => 'nullable|boolean',
            'note'             => 'nullable|string|max:2000',
            // Saving here only records the meeting in the CRM — the consultant and the lead are invited
            // only when the rep books it on the provider's booking page, so that has to happen first.
            'booked_confirmed' => 'accepted',
        ], [
            'booked_confirmed.accepted' => 'Book the meeting on the Google booking page first, then save it here.',
        ]);

        $consultant = SpConsultant::with('serviceProvider')->findOrFail($data['sp_consultant_id']);
        $program    = !empty($data['program_id']) ? Program::find($data['program_id']) : null;
        // A country-tag option ("Malta") has no single program; its label is kept instead
        $topic      = $program?->displayName() ?? (($data['program_label'] ?? null) ?: null);
        $spName     = $consultant->serviceProvider?->name ?? 'SP';
        $appTz      = config('app.timezone');

        // The rep types the time exactly as the booking page showed it, i.e. in their browser's timezone
        $start = Carbon::createFromFormat('Y-m-d H:i', $data['date'] . ' ' . $data['time'], ($data['tz'] ?? null) ?: $appTz)
            ->setTimezone($appTz);
        $end = $start->copy()->addMinutes((int) $data['duration']);

        if ($start->lt(now()->subHour())) {
            return back()->with('sp_booking_error', 'That time is in the past — check the date you booked.')->withInput();
        }

        $duplicate = Meeting::spBookingsForLead($lead->id)
            ->where('sp_consultant_id', $consultant->id)
            ->where('start_at', $start->format('Y-m-d H:i:s'))
            ->exists();
        if ($duplicate) {
            return back()->with('warning', 'This booking was already recorded.');
        }

        $attend = $request->boolean('attend');
        $when   = $start->format('D d.m.Y H:i');

        $meeting = DB::transaction(function () use ($lead, $user, $consultant, $program, $topic, $spName, $start, $end, $attend, $data, $when) {
            $description = collect([
                "Booked on {$consultant->name}'s booking page by {$user->name}.",
                $topic ? 'Program: ' . $topic : null,
                'Lead: ' . $lead->fullName() . ($lead->email ? " ({$lead->email})" : '') . ($lead->phone ? ' · ' . $lead->phone : ''),
                "The video link is in the invitation {$spName} sent to the lead.",
                !empty($data['note']) ? 'Note: ' . $data['note'] : null,
            ])->filter()->implode("\n");

            $meeting = Meeting::create([
                'title'            => "{$spName} meeting: {$lead->fullName()} × {$consultant->name}",
                'description'      => $description,
                'start_at'         => $start,
                'end_at'           => $end,
                'is_online'        => true,
                'created_by'       => $user->id,
                'sp_consultant_id' => $consultant->id,
            ]);

            $participants = [
                ['lead', (string) $lead->id, $lead->fullName(), $lead->email],
                ['service_provider', (string) $consultant->id, $consultant->name, $consultant->email],
            ];
            if ($attend) {
                $participants[] = ['internal_user', (string) $user->id, $user->name, $user->email];
            }
            foreach ($participants as [$type, $id, $name, $email]) {
                MeetingParticipant::create([
                    'meeting_id'        => $meeting->id,
                    'participant_type'  => $type,
                    'participant_id'    => $id,
                    'participant_name'  => $name,
                    'participant_email' => $email,
                ]);
            }

            LeadActivity::create([
                'lead_id'      => $lead->id,
                'user_id'      => $user->id,
                'type'         => 'sp_meeting_booked',
                'description'  => "{$spName} meeting booked with {$consultant->name} — {$when}"
                                . ($topic ? ' (' . $topic . ')' : ''),
                'subject_type' => 'meeting',
                'subject_id'   => (string) $meeting->id,
                'meta'         => [
                    'meeting_id'       => $meeting->id,
                    'sp_consultant_id' => $consultant->id,
                    'consultant'       => $consultant->name,
                    'start_at'         => $start->toIso8601String(),
                    'program_id'       => $program?->id,
                    'program'          => $topic,
                    'note'             => $data['note'] ?? null,
                ],
                'visible_to'   => ['internal'],
                'created_at'   => now(),
            ]);

            return $meeting;
        });

        // Private copy in the rep's own Google Calendar (no guests — see GoogleCalendarService::buildBody)
        if ($attend && $user->google_refresh_token) {
            $meeting->load('participants');
            $eventId = $this->gcal->createForUser($user, $meeting);
            if ($eventId) {
                $meeting->participants()
                    ->where('participant_type', 'internal_user')
                    ->where('participant_id', $user->id)
                    ->update(['google_event_id' => $eventId]);
            }
        }

        return back()->with('success', "Meeting with {$consultant->name} recorded for {$when}.");
    }
}
