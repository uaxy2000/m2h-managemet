<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CustomField;
use App\Models\Lead;
use App\Services\AutomationService;
use App\Services\NotificationService;
use App\Models\LeadActivity;
use App\Models\LeadCustomValue;
use App\Models\LeadStatusHistory;
use App\Models\Meeting;
use App\Models\Pipeline;
use App\Models\Program;
use App\Models\ProgramPricing;
use App\Models\SpConsultant;
use App\Services\SpAvailability;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\TagGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $pipelines = Pipeline::where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $currentPipelineId = $request->get('pipeline', $pipelines->first()?->id);
        $authUser          = auth()->user();

        $filterableFields = CustomField::where('is_active', true)
            ->whereIn('type', ['select', 'multi_select'])
            ->with('options')
            ->orderBy('sort_order')
            ->get();

        $filters = $this->parseFilters($request);

        $currentPipeline = $currentPipelineId
            ? Pipeline::with([
                'stages'       => fn ($q) => $q->orderBy('sort_order'),
                'stages.leads' => function ($q) use ($filters, $filterableFields) {
                    $this->applyLeadBaseFilters($q, $filters, $filterableFields);
                    $this->withLeadKanbanEagers($q, $filters['sort']);
                    $q->limit(50);
                },
            ])->find($currentPipelineId)
            : null;

        // Total counts per stage (for shown/total badge) — single grouped query
        $stageTotals = collect();
        if ($currentPipeline) {
            $stageIds = $currentPipeline->stages->pluck('id')->toArray();
            if ($stageIds) {
                $tq = Lead::whereIn('stage_id', $stageIds);
                $this->applyLeadBaseFilters($tq, $filters, $filterableFields);
                $stageTotals = $tq->selectRaw('stage_id, COUNT(*) as total')
                    ->groupBy('stage_id')
                    ->pluck('total', 'stage_id');
            }
        }

        $tagGroups     = TagGroup::with(['tags' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get();
        $ungroupedTags = Tag::whereNull('tag_group_id')->orderBy('name')->get();
        $hasTags       = $tagGroups->contains(fn ($g) => $g->tags->isNotEmpty()) || $ungroupedTags->isNotEmpty();

        $internalUsers = $this->forceOwnLeads($authUser)
            ? collect([$authUser])
            : User::where(function ($q) {
                $q->whereNull('company_id')
                  ->orWhereHas('company', fn ($q) => $q->where('type', 'internal'));
            })->orderBy('name')->get();

        $programsByCountry = Program::where('is_active', true)
            ->orderBy('country')->orderBy('name')
            ->get()->groupBy('country');

        $ownOnly = $this->forceOwnLeads($authUser);

        // Across all pipelines, so a handover in another pipeline is not missed
        $pendingHandovers = Lead::handoverPendingFor($authUser->id)
            ->with(['handoverFrom', 'stage', 'pipeline'])
            ->orderByDesc('handover_at')
            ->get();

        return view('leads.index', compact(
            'pipelines', 'currentPipeline', 'filters',
            'tagGroups', 'ungroupedTags', 'hasTags',
            'internalUsers', 'programsByCountry', 'ownOnly',
            'filterableFields', 'stageTotals', 'pendingHandovers'
        ));
    }

    public function create(Request $request): View
    {
        $pipelines = Pipeline::where('is_active', true)
            ->with(['stages' => fn ($q) => $q->orderBy('sort_order')->with(['subStages' => fn ($q) => $q->orderBy('sort_order')])])
            ->orderBy('sort_order')
            ->get();

        $users = User::where(function ($q) {
            $q->whereNull('company_id')
              ->orWhereHas('company', fn ($q) => $q->where('type', 'internal'));
        })->orderBy('name')->get();

        $defaultPipelineId = $request->get('pipeline', $pipelines->first()?->id);
        $defaultStageId    = $request->get('stage');

        return view('leads.create', compact('pipelines', 'users', 'defaultPipelineId', 'defaultStageId'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'first_name'          => ['required', 'string', 'max:100'],
            'last_name'           => ['nullable', 'string', 'max:100'],
            'email'               => ['nullable', 'email', 'max:191'],
            'phone'               => ['nullable', 'string', 'max:50'],
            'whatsapp'            => ['nullable', 'string', 'max:50'],
            'country_of_origin'   => ['nullable', 'string', 'max:100'],
            'nationality'         => ['nullable', 'string', 'max:100'],
            'language'            => ['nullable', 'string', 'max:50'],
            'pipeline_id'         => ['required', 'uuid', 'exists:pipelines,id'],
            'stage_id'            => ['required', 'uuid', 'exists:stages,id'],
            'sub_stage_id'        => ['nullable', 'uuid', 'exists:sub_stages,id'],
            'assigned_to'         => ['nullable', 'uuid', 'exists:users,id'],
            'potential_value'     => ['nullable', 'numeric', 'min:0'],
            'our_commission'      => ['nullable', 'numeric', 'min:0'],
            'expected_close_date' => ['nullable', 'date'],
        ]);

        $isDuplicate = false;
        if (!empty($validated['email']) || !empty($validated['phone'])) {
            $isDuplicate = Lead::where(function ($q) use ($validated) {
                if (!empty($validated['email'])) {
                    $q->orWhere('email', $validated['email']);
                }
                if (!empty($validated['phone'])) {
                    $q->orWhere('phone', $validated['phone']);
                }
            })->exists();
        }

        $validated['company_id']        = auth()->user()->company_id;
        $validated['is_duplicate_flag'] = $isDuplicate;

        $lead = Lead::create($validated);

        LeadStatusHistory::create([
            'lead_id'     => $lead->id,
            'changed_by'  => auth()->id(),
            'to_stage_id' => $lead->stage_id,
            'to_sub_stage_id' => $lead->sub_stage_id,
            'changed_at'  => now(),
        ]);

        AutomationService::evaluate($lead, 'lead_created');

        $message = $isDuplicate
            ? 'Lead created — flagged as potential duplicate (matching email or phone found).'
            : 'Lead created.';

        return redirect()->route('leads.show', $lead)
            ->with($isDuplicate ? 'warning' : 'success', $message);
    }

    public function updateCustomValues(Request $request, Lead $lead): \Illuminate\Http\RedirectResponse
    {
        $fields = CustomField::where('is_active', true)->with('options')->get()->keyBy('key');

        $existingValues = LeadCustomValue::where('lead_id', $lead->id)
            ->get()
            ->keyBy('custom_field_id');

        $changes = [];

        foreach ($fields as $key => $field) {
            $raw = $request->input("custom.{$key}");

            if ($field->type === 'multi_select') {
                $values = array_values(array_filter((array) ($raw ?? [])));
                $value  = empty($values) ? null : json_encode($values);
            } elseif ($field->type === 'date') {
                $value = $raw ? trim($raw) : null;
                if ($value && !preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', $value)) {
                    $value = null;
                }
            } else {
                $value = $raw ? trim($raw) : null;
            }

            $oldValue = $existingValues->get($field->id)?->value;

            if ($oldValue !== $value) {
                $optionLabels = $field->options->pluck('label', 'value');

                if ($field->type === 'multi_select') {
                    $oldArr = $oldValue ? (json_decode($oldValue, true) ?? []) : [];
                    $newArr = $value   ? (json_decode($value,    true) ?? []) : [];
                    $oldStr = $oldArr ? implode(', ', array_map(fn ($v) => $optionLabels[$v] ?? $v, $oldArr)) : '—';
                    $newStr = $newArr ? implode(', ', array_map(fn ($v) => $optionLabels[$v] ?? $v, $newArr)) : '—';
                } elseif ($field->type === 'select') {
                    $oldStr = $oldValue ? ($optionLabels[$oldValue] ?? $oldValue) : '—';
                    $newStr = $value    ? ($optionLabels[$value]    ?? $value)    : '—';
                } else {
                    $oldStr = $oldValue ?? '—';
                    $newStr = $value    ?? '—';
                }

                $changes[] = "{$field->label}: {$oldStr} → {$newStr}";
            }

            if ($value === null) {
                LeadCustomValue::where('lead_id', $lead->id)
                    ->where('custom_field_id', $field->id)
                    ->delete();
            } else {
                LeadCustomValue::updateOrCreate(
                    ['lead_id' => $lead->id, 'custom_field_id' => $field->id],
                    ['value' => $value]
                );
            }
        }

        if (!empty($changes)) {
            LeadActivity::create([
                'lead_id'     => $lead->id,
                'user_id'     => auth()->id(),
                'type'        => 'custom_field_updated',
                'description' => implode(' · ', $changes),
                'created_at'  => now(),
            ]);
        }

        return back()->with('success', 'Custom fields saved.');
    }

    public function show(Lead $lead): View
    {
        $user = auth()->user();

        // Load collaborators early so isAccessibleBy() can check them
        $lead->load('collaborators');

        if ($this->forceOwnLeads($user)) {
            abort_unless($lead->isAccessibleBy($user), 403);
        }

        $isCollaborator = !$user->isInternalAdmin()
            && $lead->assigned_to !== $user->id
            && $lead->collaborators->contains('id', $user->id);

        $lead->load([
            'pipeline', 'stage', 'subStage', 'assignedTo', 'handoverFrom',
            'serviceProvider', 'agent',
            'statusHistory.changedBy',
            'statusHistory.fromStage',
            'statusHistory.toStage',
            'notes.createdBy',
            'tasks.assignedTo',
            'tasks.createdBy',
            'programs',
            'tags',
            'customValues.field.options',
            'activities.user',
        ]);

        // Build unified timeline: notes + tasks + activities, sorted oldest → newest
        $timelineItems = collect();

        foreach ($lead->notes as $note) {
            $timelineItems->push(['type' => 'note', 'sort_at' => $note->created_at, 'item' => $note]);
        }
        foreach ($lead->tasks as $task) {
            $timelineItems->push(['type' => 'task', 'sort_at' => $task->due_at ?? $task->created_at, 'item' => $task]);
        }
        foreach ($lead->activities as $activity) {
            $timelineItems->push(['type' => 'activity', 'sort_at' => $activity->created_at, 'item' => $activity]);
        }

        $sorted = $timelineItems->sortBy('sort_at')->values()->all();

        // Group consecutive WA messages of the same direction into a single bubble
        $grouped = collect();
        $i = 0;
        while ($i < count($sorted)) {
            $entry = $sorted[$i];
            $isWa  = $entry['type'] === 'activity'
                  && in_array($entry['item']->type, ['whatsapp_incoming', 'whatsapp_outgoing']);

            if ($isWa) {
                $waType   = $entry['item']->type;
                $messages = [$entry['item']];
                $j        = $i + 1;
                while ($j < count($sorted)
                    && $sorted[$j]['type'] === 'activity'
                    && $sorted[$j]['item']->type === $waType) {
                    $messages[] = $sorted[$j]['item'];
                    $j++;
                }
                $grouped->push([
                    'type'      => 'wa_group',
                    'sort_at'   => end($messages)->created_at,
                    'direction' => $waType,
                    'messages'  => $messages,
                ]);
                $i = $j;
            } else {
                $grouped->push($entry);
                $i++;
            }
        }

        $timeline = $grouped;

        // Banner stays for a week so the note is still at hand after the first visit
        $showHandover = $lead->handover_at && $lead->handover_at->gt(now()->subDays(7));

        // Mark unread incoming messages as read if the assigned user is viewing
        if (auth()->id() === $lead->assigned_to) {
            if ($lead->isHandoverPending()) {
                Lead::whereKey($lead->id)->update(['handover_seen_at' => now()]);
            }

            LeadActivity::where('lead_id', $lead->id)
                ->where('type', 'whatsapp_incoming')
                ->where('is_read', false)
                ->update([
                    'is_read' => true,
                    'read_at' => now(),
                    'read_by' => auth()->id(),
                ]);
        }

        $internalUsers = User::where(function ($q) {
            $q->whereNull('company_id')
              ->orWhereHas('company', fn ($q) => $q->where('type', 'internal'));
        })->orderBy('name')->get();

        $serviceProviders = Company::where('type', 'service_provider')->orderBy('name')->get();
        $agents           = Company::where('type', 'agent')->orderBy('name')->get();

        $allTags = Tag::with('group')->orderBy('name')->get();

        $attachedProgramIds = $lead->programs->pluck('id');
        $availablePrograms  = Program::where('is_active', true)
            ->whereNotIn('id', $attachedProgramIds)
            ->orderBy('country')
            ->orderBy('name')
            ->get();

        $customFields      = CustomField::where('is_active', true)->with('options')->orderBy('sort_order')->get();
        $customValuesByKey = $lead->customValues->keyBy(fn ($cv) => $cv->field?->key);

        $waTemplatesQuery = \App\Models\WaTemplate::where('is_active', true);
        if (!$user->isInternalAdmin()) {
            $waTemplatesQuery->whereHas('allowedUsers', fn ($q) => $q->where('users.id', $user->id));
        }
        $waTemplates = $waTemplatesQuery->orderBy('display_name')->orderBy('name')->get();

        $pipelines = Pipeline::with(['stages' => fn ($q) => $q->orderBy('sort_order')])->orderBy('sort_order')->get();

        $canManageAssignment      = $user->isInternalAdmin();
        $canChangeServiceProvider = $canManageAssignment || $lead->assigned_to === $user->id;

        // Collaborator-eligible users (internal, not already assignee)
        $collaboratorCandidates = $canManageAssignment
            ? User::where('role', 'member')
                ->whereHas('company', fn ($q) => $q->where('type', 'internal'))
                ->where('id', '!=', $lead->assigned_to)
                ->orderBy('name')->get()
            : collect();

        $spBooking = $user->isInternalStaff() ? $this->spBookingData($lead) : null;

        // Find leads sharing the same email or phone
        $duplicateMatches = collect();
        if ($lead->is_duplicate_flag && ($lead->email || $lead->phone)) {
            $duplicateMatches = Lead::where('id', '!=', $lead->id)
                ->where(function ($q) use ($lead) {
                    if ($lead->email) $q->orWhere('email', $lead->email);
                    if ($lead->phone) $q->orWhere('phone', $lead->phone);
                })
                ->select(['id', 'first_name', 'last_name', 'email', 'phone', 'created_at'])
                ->latest()
                ->get();
        }

        return view('leads.show', compact(
            'lead', 'internalUsers', 'serviceProviders', 'agents', 'allTags', 'availablePrograms',
            'customFields', 'customValuesByKey', 'timeline', 'waTemplates', 'pipelines',
            'canManageAssignment', 'canChangeServiceProvider', 'duplicateMatches',
            'isCollaborator', 'collaboratorCandidates', 'showHandover', 'spBooking'
        ));
    }

    /**
     * Consultants to book for this lead and the bookings still ahead. Null when nothing about the
     * lead is routed to a consultant — the card is then hidden.
     *
     * Options come from the lead's attached programs (primary first) and, because most leads only
     * carry a country tag ("Italy", "Malta" …) rather than an attached program, from tags named like
     * a program country. A country with an attached program is taken from that program only.
     * A lead already handed to a service provider only sees that provider's consultants.
     */
    private function spBookingData(Lead $lead): ?array
    {
        $spId     = $lead->service_provider_id;
        $attached = $lead->programs->sortByDesc('pivot.is_primary')->values();

        $tagCountries = Program::where('is_active', true)
            ->whereIn('country', $lead->tags->pluck('name')->map(fn ($n) => trim($n))->filter())
            ->whereNotIn('country', $attached->pluck('country'))
            ->get(['id', 'country', 'name']);

        $routes = SpConsultant::routesFor($attached->pluck('id')->merge($tagCountries->pluck('id')), $spId);

        $options = collect();
        foreach ($attached as $p) {
            if ($routes->has($p->id)) {
                $options->push(['key' => $p->id, 'program_id' => $p->id, 'label' => $p->displayName(), 'consultants' => $routes[$p->id]]);
            }
        }
        // One option per country tag and consultant order: "Italy" for both Italy programs,
        // "Portugal — Golden Visa" when only that Portugal program is routed.
        foreach ($tagCountries->filter(fn ($p) => $routes->has($p->id))->groupBy('country') as $country => $programs) {
            $groups = $programs->groupBy(fn ($p) => $routes[$p->id]->pluck('id')->implode(','));
            $total  = $tagCountries->where('country', $country)->count();
            foreach ($groups as $group) {
                $single = $group->count() === 1;
                $whole  = $groups->count() === 1 && $group->count() === $total;
                $options->push([
                    'key'         => 'country:' . $country . ':' . $group->first()->id,
                    'program_id'  => $single ? $group->first()->id : null,
                    'label'       => $whole && !$single ? $country : ($single ? $country . ' — ' . $group->first()->name : $country . ' — ' . $group->pluck('name')->implode(', ')),
                    'consultants' => $routes[$group->first()->id],
                ]);
            }
        }

        $upcoming = Meeting::spBookingsForLead($lead->id)
            ->where('end_at', '>=', now())
            ->with('spConsultant.serviceProvider')
            ->orderBy('start_at')
            ->get();

        if ($options->isEmpty() && $upcoming->isEmpty()) {
            return null;
        }

        $spIds  = $routes->flatten(1)->pluck('service_provider_id')->filter()->unique();
        $spName = $lead->serviceProvider?->name
            ?? (($spIds->count() === 1) ? Company::find($spIds->first())?->name : null)
            ?? $upcoming->first()?->spConsultant?->serviceProvider?->name
            ?? 'Consultant';

        return [
            'sp_name'  => $spName,
            'programs' => $options->map(fn ($o) => [
                'key'         => $o['key'],
                'program_id'  => $o['program_id'],
                'label'       => $o['label'],
                'consultants' => $o['consultants']->map(fn ($c) => [
                    'id'         => $c->id,
                    'name'       => $c->name,
                    'email'      => $c->email,
                    'color'      => $c->color,
                    'initials'   => $c->initials(),
                    'priority'   => (int) $c->route_priority,
                    'minutes'    => (int) $c->meeting_minutes,
                    'frame_url'  => $c->frameUrl(),
                    'booking_url'=> $c->booking_url,
                    'embeddable' => (bool) $c->embed_url,
                    // Free slots from the provider's bot (null = no recent data → booking page only)
                    'availability' => SpAvailability::isFresh($c) ? [
                        'updated_at' => $c->availability_fetched_at->toIso8601String(),
                        'slots'      => SpAvailability::slotStarts($c),
                    ] : null,
                ])->values()->all(),
            ])->values()->all(),
            'days'     => SpAvailability::nextBusinessDays(),
            'upcoming' => $upcoming,
        ];
    }

    public function edit(Lead $lead): View
    {
        $user = auth()->user();
        $lead->loadMissing('collaborators');
        abort_if(
            !$user->isInternalAdmin() && $lead->assigned_to !== $user->id && $lead->collaborators->contains('id', $user->id),
            403
        );

        $pipelines = Pipeline::where('is_active', true)
            ->with(['stages' => fn ($q) => $q->orderBy('sort_order')->with(['subStages' => fn ($q) => $q->orderBy('sort_order')])])
            ->orderBy('sort_order')
            ->get();

        $users = User::where(function ($q) {
            $q->whereNull('company_id')
              ->orWhereHas('company', fn ($q) => $q->where('type', 'internal'));
        })->orderBy('name')->get();

        $lead->loadMissing('programs');

        return view('leads.edit', compact('lead', 'pipelines', 'users'));
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $user = auth()->user();
        $lead->loadMissing('collaborators');
        // Collaborators can only edit custom fields, not core lead data
        abort_if(
            !$user->isInternalAdmin() && $lead->assigned_to !== $user->id && $lead->collaborators->contains('id', $user->id),
            403
        );

        $validated = $request->validate([
            'first_name'          => ['required', 'string', 'max:100'],
            'last_name'           => ['nullable', 'string', 'max:100'],
            'email'               => ['nullable', 'email', 'max:191'],
            'phone'               => ['nullable', 'string', 'max:50'],
            'whatsapp'            => ['nullable', 'string', 'max:50'],
            'country_of_origin'   => ['nullable', 'string', 'max:100'],
            'nationality'         => ['nullable', 'string', 'max:100'],
            'language'            => ['nullable', 'string', 'max:50'],
            'pipeline_id'         => ['required', 'uuid', 'exists:pipelines,id'],
            'stage_id'            => ['required', 'uuid', 'exists:stages,id'],
            'sub_stage_id'        => ['nullable', 'uuid', 'exists:sub_stages,id'],
            'assigned_to'         => ['nullable', 'uuid', 'exists:users,id'],
            'potential_value'     => ['nullable', 'numeric', 'min:0'],
            'our_commission'      => ['nullable', 'numeric', 'min:0'],
            'expected_close_date' => ['nullable', 'date'],
        ]);

        if (!$user->isInternalAdmin()) {
            unset($validated['potential_value'], $validated['our_commission']);
        }

        $fromStageId    = $lead->stage_id;
        $fromSubStageId = $lead->sub_stage_id;
        $fromAssignee   = $lead->assigned_to;
        $emailChanged   = ($validated['email'] ?? null) !== $lead->email;
        $phoneChanged   = ($validated['phone'] ?? null) !== $lead->phone;

        $lead->update($validated);

        // Re-check duplicate flag if email or phone changed
        if ($emailChanged || $phoneChanged) {
            $isDuplicate = ($lead->email || $lead->phone) && Lead::where('id', '!=', $lead->id)
                ->where(function ($q) use ($lead) {
                    if ($lead->email) $q->orWhere('email', $lead->email);
                    if ($lead->phone) $q->orWhere('phone', $lead->phone);
                })->exists();
            $lead->update(['is_duplicate_flag' => $isDuplicate]);
        }

        if ($fromStageId !== $lead->stage_id) {
            LeadStatusHistory::create([
                'lead_id'           => $lead->id,
                'changed_by'        => auth()->id(),
                'from_stage_id'     => $fromStageId,
                'to_stage_id'       => $lead->stage_id,
                'from_sub_stage_id' => $fromSubStageId,
                'to_sub_stage_id'   => $lead->sub_stage_id,
                'changed_at'        => now(),
            ]);

            if ($lead->assigned_to && $lead->assigned_to !== auth()->id()) {
                $stageName = Stage::find($lead->stage_id)?->name ?? 'new stage';
                NotificationService::send(
                    userId: $lead->assigned_to,
                    type:   'lead_stage_changed',
                    title:  'Lead stage changed',
                    body:   $lead->first_name . ' ' . $lead->last_name . ' → ' . $stageName,
                    url:    route('leads.show', $lead->id),
                    meta:   ['lead_id' => $lead->id],
                );
            }
        }

        if (array_key_exists('assigned_to', $validated)) {
            $this->recordAssignment($lead, $fromAssignee, $lead->assigned_to, null);
        }

        AutomationService::evaluate($lead, 'lead_updated');

        return redirect()->route('leads.show', $lead)->with('success', 'Lead updated.');
    }

    public function assignUser(Request $request, Lead $lead): RedirectResponse
    {
        abort_unless(auth()->user()->isInternalAdmin(), 403);

        $validated = $request->validate([
            'assigned_to'   => ['nullable', 'uuid', 'exists:users,id'],
            'handover_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldId = $lead->assigned_to;
        $newId = $validated['assigned_to'] ?? null;

        $lead->update(['assigned_to' => $newId]);

        $this->recordAssignment($lead, $oldId, $newId, $validated['handover_note'] ?? null);

        return back()->with('success', 'Assignment updated.');
    }

    // Manual (re)assignment: timeline entry, notification and the pending-handover marker
    // that pins the lead on top of the new assignee's pipeline until they open it.
    private function recordAssignment(Lead $lead, ?string $oldId, ?string $newId, ?string $note): void
    {
        if ($oldId === $newId) {
            return;
        }

        $note    = trim((string) $note) ?: null;
        $oldName = $oldId ? User::find($oldId)?->name : null;
        $newName = $newId ? User::find($newId)?->name : null;

        LeadActivity::create([
            'lead_id'     => $lead->id,
            'user_id'     => auth()->id(),
            'type'        => 'assigned',
            'description' => $newName
                ? 'Assigned to ' . $newName . ($oldName ? ' (was: ' . $oldName . ')' : '')
                : 'Assignment removed' . ($oldName ? ' (was: ' . $oldName . ')' : ''),
            'meta'        => $note ? ['handover_note' => $note] : null,
            'visible_to'  => ['internal'],
            'created_at'  => now(),
        ]);

        $isHandover = $newId && $newId !== auth()->id();

        $lead->update([
            'handover_at'      => $isHandover ? now() : null,
            'handover_from'    => $isHandover ? $oldId : null,
            'handover_note'    => $isHandover ? $note : null,
            'handover_seen_at' => null,
        ]);

        if ($isHandover) {
            NotificationService::send(
                userId: $newId,
                type:   'lead_assigned',
                title:  $oldName ? 'Lead handed over to you' : 'Lead assigned to you',
                body:   $lead->first_name . ' ' . $lead->last_name
                    . ($oldName ? ' (from ' . $oldName . ')' : '')
                    . ($note ? ' — ' . \Illuminate\Support\Str::limit($note, 120) : ''),
                url:    route('leads.show', $lead->id),
                meta:   ['lead_id' => $lead->id],
            );
        }
    }

    public function assignCompany(Request $request, Lead $lead): RedirectResponse
    {
        $user = auth()->user();
        if ($request->input('field') === 'agent_id') {
            abort_unless($user->isInternalAdmin(), 403);
        } else {
            abort_unless($user->isInternalAdmin() || $lead->assigned_to === $user->id, 403);
        }

        $validated = $request->validate([
            'field'      => ['required', 'in:service_provider_id,agent_id'],
            'company_id' => ['nullable', 'uuid', 'exists:companies,id'],
        ]);

        $field = $validated['field'];
        $oldId = $lead->$field;
        $newId = $validated['company_id'] ?: null;

        $lead->update([$field => $newId]);

        if ($oldId !== $newId) {
            $isAgent = ($field === 'agent_id');
            $oldName = $oldId ? Company::find($oldId)?->name : null;
            $newName = $newId ? Company::find($newId)?->name : null;
            $label   = $isAgent ? 'Agent' : 'Service Provider';

            LeadActivity::create([
                'lead_id'     => $lead->id,
                'user_id'     => auth()->id(),
                'type'        => $isAgent ? 'agent_changed' : 'sp_changed',
                'description' => $newName
                    ? "{$label} set to {$newName}" . ($oldName ? " (was: {$oldName})" : '')
                    : "{$label} removed" . ($oldName ? " (was: {$oldName})" : ''),
                'visible_to'  => ['internal'],
                'created_at'  => now(),
            ]);
        }

        $successMsg = 'Lead updated.';

        // Auto-fill deal values when SP is set and a primary program exists
        if ($field === 'service_provider_id' && $newId) {
            $primaryProgram = $lead->programs()->wherePivot('is_primary', true)->first();
            if ($primaryProgram) {
                $pricing = ProgramPricing::latestFor($primaryProgram->id, $newId);
                if ($pricing) {
                    $lead->update([
                        'potential_value' => $pricing->client_legal_fees,
                        'our_commission'  => $pricing->partner_share,
                    ]);
                    $symbol = $pricing->currency === 'EUR' ? '€' : '$';
                    $successMsg = "Lead updated. Deal auto-filled: {$symbol}" . number_format((float) $pricing->client_legal_fees) . " / commission {$symbol}" . number_format((float) $pricing->partner_share) . '.';
                }
            }
        }

        return back()->with('success', $successMsg);
    }

    public function clearDuplicateFlag(Lead $lead): RedirectResponse
    {
        abort_unless(auth()->user()->isInternalAdmin(), 403);

        // Re-check: if another lead still shares the same email or phone, refuse
        $stillDuplicate = ($lead->email || $lead->phone) && Lead::where('id', '!=', $lead->id)
            ->where(function ($q) use ($lead) {
                if ($lead->email) $q->orWhere('email', $lead->email);
                if ($lead->phone) $q->orWhere('phone', $lead->phone);
            })->exists();

        if ($stillDuplicate) {
            return back()->with('error', 'Cannot clear flag — another lead still shares the same email or phone.');
        }

        $lead->update(['is_duplicate_flag' => false]);

        return back()->with('success', 'Duplicate flag cleared.');
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        $pipelineId = $lead->pipeline_id;
        $redirectTo = request()->input('redirect_to');
        $lead->delete();

        if ($redirectTo && str_starts_with($redirectTo, url('/'))) {
            return redirect($redirectTo)->with('success', 'Lead deleted.');
        }

        return redirect()->route('leads.index', ['pipeline' => $pipelineId])
            ->with('success', 'Lead deleted.');
    }

    public function move(Request $request, Lead $lead): JsonResponse
    {
        $validated = $request->validate([
            'stage_id' => ['required', 'uuid', 'exists:stages,id'],
        ]);

        if ($lead->stage_id === $validated['stage_id']) {
            return response()->json(['ok' => true]);
        }

        $fromStageId = $lead->stage_id;
        $fromStage   = Stage::find($fromStageId);
        $toStage     = Stage::find($validated['stage_id']);

        $lead->update([
            'stage_id'     => $validated['stage_id'],
            'sub_stage_id' => null,
        ]);

        LeadStatusHistory::create([
            'lead_id'       => $lead->id,
            'changed_by'    => auth()->id(),
            'from_stage_id' => $fromStageId,
            'to_stage_id'   => $validated['stage_id'],
            'changed_at'    => now(),
        ]);

        LeadActivity::create([
            'lead_id'     => $lead->id,
            'user_id'     => auth()->id(),
            'type'        => 'stage_changed',
            'description' => 'Stage changed to ' . $toStage->name
                . ($fromStage ? ' (from: ' . $fromStage->name . ')' : ''),
            'visible_to'  => ['internal'],
            'created_at'  => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function kanbanCards(Request $request, Stage $stage): JsonResponse
    {
        $filterableFields = CustomField::where('is_active', true)
            ->whereIn('type', ['select', 'multi_select'])
            ->with('options')
            ->orderBy('sort_order')
            ->get();

        $filters = $this->parseFilters($request);
        $page    = max(1, (int) $request->get('page', 1));
        $perPage = 50;

        // Total count with filters
        $countQ = $stage->leads();
        $this->applyLeadBaseFilters($countQ, $filters, $filterableFields);
        $total = $countQ->count();

        // Paginated leads with all eager loads
        $leadsQ = $stage->leads();
        $this->applyLeadBaseFilters($leadsQ, $filters, $filterableFields);
        $this->withLeadKanbanEagers($leadsQ, $filters['sort']);
        $leads = $leadsQ->forPage($page, $perPage)->get();

        $sort = $filters['sort'];
        $html = '';
        foreach ($leads as $lead) {
            $html .= view('leads._kanban_card', compact('lead', 'sort'))->render();
        }

        $shown = min(($page - 1) * $perPage + $leads->count(), $total);

        return response()->json([
            'html'      => $html,
            'total'     => $total,
            'shown'     => $shown,
            'next_page' => $shown < $total ? $page + 1 : null,
        ]);
    }

    // Internal non-admin users (role=member in an internal company) are restricted to their own leads.
    private function forceOwnLeads(User $user): bool
    {
        if ($user->isInternalAdmin()) return false;
        $company = $user->relationLoaded('company') ? $user->company : $user->load('company')->company;
        return $company?->type === 'internal';
    }

    private function parseFilters(Request $request): array
    {
        $authUser     = auth()->user();
        $forceOwn     = $this->forceOwnLeads($authUser);
        $rawCf        = (array) $request->get('cf', []);

        // For non-admin: default to "assigned to me" unless they explicitly chose collaborated
        $assignedToMe   = $forceOwn ? ($request->boolean('assigned_to_me', true)) : false;
        $collaboratedByMe = $forceOwn ? $request->boolean('collaborated_by_me', false) : false;

        return [
            'search'            => trim((string) $request->get('search')),
            'assigned_to'       => (!$forceOwn) ? $request->get('assigned_to') : null,
            'assigned_to_me'    => $assignedToMe,
            'collaborated_by_me'=> $collaboratedByMe,
            'handed_over'       => $request->boolean('handed_over'),
            'own_only'          => $forceOwn,
            'source'            => $request->get('source'),
            'duplicate'         => $request->boolean('duplicate'),
            'program_id'        => $request->get('program_id'),
            'tags'              => array_values(array_filter((array) $request->get('tags', []))),
            'cf'                => array_filter($rawCf, fn ($v) => $v !== '' && $v !== null),
            'meta_campaign_id'  => $request->get('meta_campaign_id'),
            'meta_adset_id'     => $request->get('meta_adset_id'),
            'meta_ad_id'        => $request->get('meta_ad_id'),
            'date_from'         => $request->get('date_from'),
            'date_to'           => $request->get('date_to'),
            'sort'              => in_array($request->get('sort'), ['stage_entered_at'])
                                     ? 'stage_entered_at'
                                     : 'application_date',
        ];
    }

    private function applyLeadBaseFilters($q, array $filters, $filterableFields)
    {
        return $q
            ->when($filters['tags'], fn ($q, $ids) =>
                $q->whereHas('tags', fn ($q) => $q->whereIn('tags.id', $ids))
            )
            ->when($filters['search'], fn ($q, $s) =>
                $q->where(fn ($q) => $q
                    ->where('first_name', 'like', "%{$s}%")
                    ->orWhere('last_name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                )
            )
            ->when($filters['assigned_to'], fn ($q, $uid) =>
                $q->where('assigned_to', $uid)
            )
            ->when($filters['assigned_to_me'] ?? false, function ($q) use ($filters) {
                $uid = auth()->id();
                if ($filters['collaborated_by_me'] ?? false) {
                    // Both checked: assigned OR collaborated
                    $q->where(fn ($q) => $q
                        ->where('assigned_to', $uid)
                        ->orWhereHas('collaborators', fn ($q) => $q->where('users.id', $uid))
                    );
                } else {
                    $q->where('assigned_to', $uid);
                }
            })
            ->when(($filters['collaborated_by_me'] ?? false) && !($filters['assigned_to_me'] ?? false), function ($q) {
                $uid = auth()->id();
                $q->whereHas('collaborators', fn ($q) => $q->where('users.id', $uid));
            })
            // Taken over from another user (kept after the lead is opened, replaced on the next reassignment)
            ->when($filters['handed_over'] ?? false, fn ($q) => $q
                ->whereNotNull('handover_from')
                ->when($filters['own_only'] ?? false, fn ($q) => $q->where('assigned_to', auth()->id()))
            )
            ->when($filters['source'] === 'meta_ad',
                fn ($q) => $q->where('source', 'meta_ad')
            )
            ->when($filters['source'] === 'manual',
                fn ($q) => $q->whereNull('source')->whereNull('agent_id')
            )
            ->when($filters['source'] === 'agent',
                fn ($q) => $q->whereNotNull('agent_id')
            )
            ->when($filters['duplicate'], fn ($q) =>
                $q->where('is_duplicate_flag', true)
            )
            ->when($filters['meta_campaign_id'] ?? null, fn ($q, $v) =>
                $q->where('meta_campaign_id', $v)
            )
            ->when($filters['meta_adset_id'] ?? null, fn ($q, $v) =>
                $q->where('meta_adset_id', $v)
            )
            ->when($filters['meta_ad_id'] ?? null, fn ($q, $v) =>
                $q->where('meta_ad_id', $v)
            )
            ->when($filters['date_from'] ?? null, fn ($q, $v) =>
                $q->whereDate('created_at', '>=', $v)
            )
            ->when($filters['date_to'] ?? null, fn ($q, $v) =>
                $q->whereDate('created_at', '<=', $v)
            )
            ->when($filters['program_id'], fn ($q, $progId) =>
                str_starts_with($progId, 'country:')
                    ? $q->whereHas('programs', fn ($q) => $q->where('country', substr($progId, 8)))
                    : $q->whereHas('programs', fn ($q) => $q->where('programs.id', $progId))
            )
            ->when($filters['cf'], function ($q) use ($filters, $filterableFields) {
                foreach ($filters['cf'] as $key => $value) {
                    $field = $filterableFields->firstWhere('key', $key);
                    if (!$field) continue;
                    if ($field->type === 'multi_select') {
                        $q->whereHas('customValues', fn ($q2) =>
                            $q2->where('custom_field_id', $field->id)
                               ->where('value', 'like', '%"' . $value . '"%')
                        );
                    } else {
                        $q->whereHas('customValues', fn ($q2) =>
                            $q2->where('custom_field_id', $field->id)
                               ->where('value', $value)
                        );
                    }
                }
            });
    }

    private function withLeadKanbanEagers($q, string $sort = 'application_date')
    {
        $q->addSelect(['leads.*', DB::raw(
            '(SELECT MAX(lsh.changed_at) FROM lead_status_history lsh WHERE lsh.lead_id = leads.id AND lsh.to_stage_id = leads.stage_id) as stage_entered_at'
        )])
        ->withCount(['tasks as overdue_count' => fn ($q) => $q
                ->where('is_done', false)
                ->whereNotNull('due_at')
                ->where('due_at', '<', now())
            ])
            ->withExists(['activities as has_wa_messages' => fn ($q) => $q
                ->whereIn('type', ['whatsapp_incoming', 'whatsapp_outgoing'])
            ])
            ->withExists(['activities as has_unread_wa' => fn ($q) => $q
                ->where('type', 'whatsapp_incoming')
                ->where('is_read', false)
            ])
            ->with([
                'assignedTo',
                'handoverFrom',
                'collaborators',
                'tags',
                'subStage',
                'programs' => fn ($q) => $q->wherePivot('is_primary', true),
            ])
            ->orderByRaw('(exists(select 1 from `lead_activities` where `lead_activities`.`lead_id` = `leads`.`id` and `lead_activities`.`type` = \'whatsapp_incoming\' and `lead_activities`.`is_read` = 0)) DESC')
            // Handed over to the viewer and not opened yet: right after unread WhatsApp
            ->orderByRaw('(leads.assigned_to = ? AND leads.handover_at IS NOT NULL AND leads.handover_seen_at IS NULL) DESC', [auth()->id()]);

        if ($sort === 'stage_entered_at') {
            $q->orderByRaw('(SELECT MAX(lsh.changed_at) FROM lead_status_history lsh WHERE lsh.lead_id = leads.id AND lsh.to_stage_id = leads.stage_id) DESC');
        } else {
            $q->orderByDesc('leads.created_at');
        }

        return $q;
    }
}
