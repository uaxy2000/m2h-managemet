<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Meeting;
use App\Models\Program;
use App\Models\Setting;
use App\Models\SpConsultant;
use App\Services\SpAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SpConsultantController extends Controller
{
    public function index(SpAvailability $availability)
    {
        $consultants      = SpConsultant::with('serviceProvider')->orderBy('sort_order')->orderBy('name')->get();
        $serviceProviders = Company::where('type', 'service_provider')->orderBy('name')->get();
        $programs         = Program::where('is_active', true)->orderBy('country')->orderBy('name')->get();

        // [program_id => [consultant_id => priority]]
        $priorities = DB::table('sp_consultant_program')->get()
            ->groupBy('program_id')
            ->map(fn ($rows) => $rows->pluck('priority', 'sp_consultant_id'));

        // Free-time updates: bot + cron status, slots per consultant, and the bot's view of our routing
        $slotCounts = $consultants->mapWithKeys(fn ($c) => [
            $c->id => SpAvailability::isFresh($c) ? collect(SpAvailability::slots($c))->flatten()->count() : null,
        ]);
        $routingChecks = DB::table('sp_routing_checks')->orderBy('label')->get()->keyBy('label');
        $routingGroups = SpAvailability::routingGroups();
        $sync = [
            'bot_configured'   => $availability->botConfigured(),
            'token_configured' => (string) config('services.imin_bot.cron_token') !== '',
            'url'              => route('sp-availability.sync'),
            'last_run'         => Setting::get('sp_availability_cron_at'),
            'uses_bot'         => $consultants->contains(fn ($c) => $c->availability_source),
        ];

        $activity = SpAvailability::activity();

        return view('settings.sp-consultants.index', compact(
            'consultants', 'serviceProviders', 'programs', 'priorities',
            'slotCounts', 'routingChecks', 'routingGroups', 'sync', 'activity'
        ));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['embed_url']  = SpConsultant::resolveEmbedUrl($data['booking_url']);
        $data['sort_order'] = (int) SpConsultant::max('sort_order') + 1;
        $data['is_active']  = true;

        SpConsultant::create($data);

        return back()->with('success', 'Consultant added.' . ($data['embed_url'] ? '' : ' The booking page will open in a new tab (it cannot be shown inside the CRM).'));
    }

    public function update(Request $request, SpConsultant $spConsultant)
    {
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');

        if ($data['booking_url'] !== $spConsultant->booking_url || !$spConsultant->embed_url) {
            $data['embed_url'] = SpConsultant::resolveEmbedUrl($data['booking_url']);
        }

        $spConsultant->update($data);

        return back()->with('success', 'Consultant updated.');
    }

    public function destroy(SpConsultant $spConsultant)
    {
        if (Meeting::where('sp_consultant_id', $spConsultant->id)->exists()) {
            return back()->with('error', 'This consultant has booked meetings. Make them inactive instead.');
        }

        DB::transaction(function () use ($spConsultant) {
            DB::table('sp_consultant_program')->where('sp_consultant_id', $spConsultant->id)->delete();
            $spConsultant->delete();
        });

        return back()->with('success', 'Consultant deleted.');
    }

    /** Asks the bot for this consultant's free times right away (otherwise the cron does it). */
    public function refreshAvailability(SpConsultant $spConsultant, SpAvailability $availability)
    {
        if (!$spConsultant->availability_source) {
            return back()->with('error', 'Choose where free times come from first.');
        }
        if (!$spConsultant->bookable_from || !$spConsultant->bookable_to) {
            return back()->with('error', 'Set the bookable hours first.');
        }

        $error = $availability->refresh($spConsultant, 'manual');
        if ($error) {
            return back()->with('error', $spConsultant->name . ': ' . $error);
        }

        $count = collect(SpAvailability::slots($spConsultant->fresh()))->flatten()->count();

        return back()->with('success', $spConsultant->name . ': free times updated — ' . $count . ' slots in the next ' . SpAvailability::DAYS . ' business days.');
    }

    /**
     * Saves the program × consultant priority matrix. Each program row is renumbered 1..n
     * (ties keep the consultants' list order), and empty rows remove the program's routing.
     */
    public function saveRouting(Request $request)
    {
        $request->validate([
            'programs'     => 'required|array',
            'programs.*'   => 'string|max:36',
            'routing'      => 'nullable|array',
            'routing.*'    => 'array',
            'routing.*.*'  => 'nullable|integer|min:1|max:20',
        ]);

        $consultantOrder = SpConsultant::orderBy('sort_order')->orderBy('name')->pluck('id')->flip();
        $programIds      = Program::whereIn('id', $request->input('programs'))->pluck('id');
        $routing         = (array) $request->input('routing', []);

        DB::transaction(function () use ($programIds, $routing, $consultantOrder) {
            DB::table('sp_consultant_program')->whereIn('program_id', $programIds)->delete();

            foreach ($programIds as $programId) {
                $picked = collect($routing[$programId] ?? [])
                    ->filter(fn ($priority, $consultantId) => $priority !== null && $priority !== '' && $consultantOrder->has($consultantId))
                    ->map(fn ($priority, $consultantId) => ['id' => (int) $consultantId, 'priority' => (int) $priority])
                    ->sortBy([['priority', 'asc'], fn ($a, $b) => $consultantOrder[$a['id']] <=> $consultantOrder[$b['id']]])
                    ->values();

                foreach ($picked as $i => $row) {
                    DB::table('sp_consultant_program')->insert([
                        'sp_consultant_id' => $row['id'],
                        'program_id'       => $programId,
                        'priority'         => $i + 1,
                    ]);
                }
            }
        });

        return back()->with('success', 'Program routing saved.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'service_provider_id' => 'nullable|string|exists:companies,id',
            'name'                => 'required|string|max:100',
            'email'               => 'nullable|email|max:150',
            'booking_url'         => 'required|url|max:500',
            'meeting_minutes'     => 'required|integer|in:' . implode(',', SpConsultant::DURATIONS),
            'slot_minutes'        => 'nullable|integer|in:' . implode(',', SpConsultant::DURATIONS),
            'bookable_from'       => 'nullable|date_format:H:i|required_with:bookable_to|required_with:availability_source',
            'bookable_to'         => 'nullable|date_format:H:i|required_with:bookable_from|after:bookable_from',
            'availability_source' => 'nullable|in:' . implode(',', array_keys(SpAvailability::SOURCES)),
            'color'               => 'required|string|size:7',
        ], [
            'bookable_from.required_with' => 'Set the bookable hours (as on the booking page) to show free times.',
            'bookable_to.after'           => 'Bookable hours must end after they start.',
        ]);

        // Spacing equal to the meeting length is the default — store it as empty
        if ((int) ($data['slot_minutes'] ?? 0) === (int) $data['meeting_minutes']) {
            $data['slot_minutes'] = null;
        }
        $data['availability_source'] = $data['availability_source'] ?? null;

        return $data;
    }
}
