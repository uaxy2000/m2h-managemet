@extends('layouts.app')
@section('title', 'SP Consultants')
@section('heading', 'Settings')

@section('content')
@include('settings._nav_crm')

<div class="max-w-5xl space-y-5">

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 rounded-lg px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm">{{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm">{{ $errors->first() }}</div>
    @endif

    <p class="text-sm text-gray-500">
        Service-provider consultants whose booking pages our team uses to set a meeting for a lead.
        The program routing below decides who is offered first on a lead page; leads whose programs have
        no consultant don't see the meeting card.
    </p>

    {{-- Consultants --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Consultants ({{ $consultants->count() }})</h3>
        </div>
        <div class="divide-y divide-gray-50">
            @forelse($consultants as $c)
            <div x-data="{ editing: false }" class="px-5 py-3">
                <div x-show="!editing" class="flex items-center gap-4">
                    <span class="w-8 h-8 rounded-full flex items-center justify-center text-white text-xs font-semibold flex-shrink-0"
                          style="background:{{ $c->color }}">{{ $c->initials() }}</span>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-800">
                            {{ $c->name }}
                            @if($c->serviceProvider)<span class="text-xs text-gray-400 font-normal">· {{ $c->serviceProvider->name }}</span>@endif
                        </p>
                        <p class="text-xs text-gray-400 truncate">
                            {{ $c->email ?: 'No email' }} · {{ $c->meeting_minutes }} min ·
                            <a href="{{ $c->booking_url }}" target="_blank" rel="noopener" class="text-indigo-500 hover:text-indigo-700">booking page ↗</a>
                            @if(!$c->embed_url)
                            <span class="text-amber-600">· opens in a new tab</span>
                            @endif
                        </p>
                        @if($c->availability_source)
                        <p class="text-xs text-gray-400 mt-0.5">
                            Free times: {{ \App\Services\SpAvailability::SOURCES[$c->availability_source] ?? $c->availability_source }}
                            @if($c->bookable_from && $c->bookable_to)
                            · {{ $c->bookable_from }}–{{ $c->bookable_to }}, a slot every {{ $c->slotSpacing() }} min ·
                            @if($c->availability_error)
                            <span class="text-red-600">{{ $c->availability_error }} ({{ $c->availability_checked_at?->diffForHumans() }})</span>
                            @elseif($slotCounts[$c->id] !== null)
                            <span class="text-green-700">{{ $slotCounts[$c->id] }} free slots, updated {{ $c->availability_fetched_at->format('H:i') }}</span>
                            @elseif($c->availability_fetched_at)
                            <span class="text-amber-600">last update {{ $c->availability_fetched_at->diffForHumans() }} — too old to show</span>
                            @else
                            <span>waiting for the first update</span>
                            @endif
                            @else
                            · <span class="text-amber-600">set the bookable hours</span>
                            @endif
                        </p>
                        @endif
                    </div>
                    @if($c->availability_source && $c->bookable_from && $sync['bot_configured'])
                    <form method="POST" action="{{ route('settings.sp-consultants.refresh-availability', $c) }}" x-data="{ busy: false }" @submit="busy = true">
                        @csrf
                        <button type="submit" :disabled="busy" title="Ask the bot for this consultant's free times now"
                                class="text-xs text-gray-500 hover:text-gray-800 border border-gray-200 px-3 py-1.5 rounded-lg hover:bg-gray-50 disabled:opacity-50 transition-colors"
                                x-text="busy ? 'Asking…' : 'Refresh'">Refresh</button>
                    </form>
                    @endif
                    <span class="text-[11px] px-2 py-0.5 rounded-full font-medium {{ $c->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-400' }}">
                        {{ $c->is_active ? 'Active' : 'Inactive' }}
                    </span>
                    <button @click="editing = true" type="button"
                            class="text-xs text-gray-500 hover:text-gray-800 border border-gray-200 px-3 py-1.5 rounded-lg hover:bg-gray-50 transition-colors">
                        Edit
                    </button>
                    <form method="POST" action="{{ route('settings.sp-consultants.destroy', $c) }}"
                          onsubmit="return confirm('Delete {{ addslashes($c->name) }}?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="p-1.5 text-gray-400 hover:text-red-500 rounded-lg hover:bg-red-50 transition-colors" title="Delete">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/>
                            </svg>
                        </button>
                    </form>
                </div>

                <form x-show="editing" x-cloak method="POST" action="{{ route('settings.sp-consultants.update', $c) }}">
                    @csrf @method('PUT')
                    @include('settings.sp-consultants._fields', ['c' => $c])
                    <div class="flex items-center gap-3 mt-3">
                        <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                            <input name="is_active" type="checkbox" value="1" {{ $c->is_active ? 'checked' : '' }}
                                   class="w-4 h-4 rounded border-gray-300 text-indigo-600">
                            Active
                        </label>
                        <div class="flex-1"></div>
                        <button type="button" @click="editing = false"
                                class="text-sm text-gray-500 px-3 py-1.5 rounded-lg hover:bg-gray-100 transition-colors">Cancel</button>
                        <button type="submit"
                                class="text-sm bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-1.5 rounded-lg transition-colors">Save</button>
                    </div>
                </form>
            </div>
            @empty
            <p class="px-5 py-4 text-sm text-gray-400">No consultants yet.</p>
            @endforelse
        </div>
    </div>

    {{-- Add consultant --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5" x-data="{ open: {{ $consultants->isEmpty() ? 'true' : 'false' }} }">
        <button @click="open = !open" type="button"
                class="flex items-center gap-2 text-sm font-medium text-indigo-600 hover:text-indigo-800 transition-colors">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            Add Consultant
        </button>
        <form x-show="open" x-cloak method="POST" action="{{ route('settings.sp-consultants.store') }}" class="mt-4">
            @csrf
            @include('settings.sp-consultants._fields', ['c' => null])
            <div class="flex justify-end gap-2 mt-3">
                <button type="button" @click="open = false"
                        class="text-sm text-gray-500 px-3 py-1.5 rounded-lg hover:bg-gray-100 transition-colors">Cancel</button>
                <button type="submit"
                        class="text-sm bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-1.5 rounded-lg transition-colors">Add Consultant</button>
            </div>
        </form>
    </div>

    {{-- Program routing --}}
    @if($consultants->isNotEmpty())
    <form method="POST" action="{{ route('settings.sp-consultants.routing') }}"
          class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        @csrf @method('PUT')
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <div>
                <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Program routing</h3>
                <p class="text-xs text-gray-400 mt-0.5">Order per program: 1 = first choice. Leave "—" for consultants who don't handle it.</p>
            </div>
            <button type="submit"
                    class="text-sm bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-1.5 rounded-lg transition-colors flex-shrink-0">Save routing</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs text-gray-500 border-b border-gray-100">
                        <th class="text-left font-medium px-5 py-2">Program</th>
                        @foreach($consultants as $c)
                        <th class="font-medium px-2 py-2 text-center whitespace-nowrap {{ $c->is_active ? '' : 'opacity-50' }}">
                            <span class="inline-block w-2 h-2 rounded-full mr-1" style="background:{{ $c->color }}"></span>{{ $c->name }}
                        </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($programs->groupBy('country') as $country => $countryPrograms)
                    <tr class="bg-gray-50/70">
                        <td colspan="{{ $consultants->count() + 1 }}" class="px-5 py-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">{{ $country }}</td>
                    </tr>
                    @foreach($countryPrograms as $p)
                    @php $row = $priorities->get($p->id, collect()); @endphp
                    <tr class="border-b border-gray-50 {{ $row->isEmpty() ? 'text-gray-400' : 'text-gray-800' }}">
                        <td class="px-5 py-1.5">
                            <input type="hidden" name="programs[]" value="{{ $p->id }}">
                            {{ $p->name }}
                        </td>
                        @foreach($consultants as $c)
                        @php $current = $row->get($c->id); @endphp
                        <td class="px-2 py-1 text-center">
                            <select name="routing[{{ $p->id }}][{{ $c->id }}]"
                                    class="rounded-md border-gray-200 text-xs py-1 pl-2 pr-7 focus:ring-indigo-500 focus:border-indigo-500 {{ $current ? 'bg-indigo-50 border-indigo-200 font-semibold text-indigo-700' : '' }}">
                                <option value="">—</option>
                                @for($i = 1; $i <= $consultants->count(); $i++)
                                <option value="{{ $i }}" @selected((int) $current === $i)>{{ $i }}</option>
                                @endfor
                            </select>
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 flex justify-end">
            <button type="submit"
                    class="text-sm bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-1.5 rounded-lg transition-colors">Save routing</button>
        </div>
    </form>
    @endif

    {{-- Routing as the bot sees it (asked weekly by the cron) --}}
    @if($routingGroups->isNotEmpty())
    @php $nameKey = fn ($n) => \App\Services\SpAvailability::nameKey($n); @endphp
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Routing check with the IMIN bot</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                The bot is asked once a week who handles each country. It is only a hint — the bot has contradicted itself
                before — so differences are shown here and the routing above is never changed automatically.
            </p>
        </div>
        <table class="w-full text-sm">
            <thead>
                <tr class="text-xs text-gray-500 border-b border-gray-100">
                    <th class="text-left font-medium px-5 py-2">Country</th>
                    <th class="text-left font-medium px-3 py-2">Our order</th>
                    <th class="text-left font-medium px-3 py-2">IMIN bot says</th>
                    <th class="text-right font-medium px-5 py-2">Checked</th>
                </tr>
            </thead>
            <tbody>
                @foreach($routingGroups as $g)
                @php
                    $check    = $routingChecks->get($g['label']);
                    $botOrder = $check && $check->bot_order ? (json_decode($check->bot_order, true) ?: []) : null;
                    $ours     = $g['our_order'];
                    $differs  = $botOrder !== null && $ours !== null
                        && array_map($nameKey, $botOrder) !== array_map($nameKey, $ours);
                @endphp
                <tr class="border-b border-gray-50 {{ $differs ? 'bg-amber-50/60' : '' }}">
                    <td class="px-5 py-2 text-gray-800">{{ $g['label'] }}</td>
                    <td class="px-3 py-2 text-gray-600">{{ $ours ? implode(' › ', $ours) : 'differs per program' }}</td>
                    <td class="px-3 py-2">
                        @if($botOrder !== null)
                        <span class="{{ $differs ? 'text-amber-700 font-medium' : 'text-gray-600' }}">{{ implode(' › ', $botOrder) }}</span>
                        @if($differs)<span class="ml-1 text-[11px] text-amber-700">· differs</span>@endif
                        @elseif($check && $check->error)
                        <span class="text-xs text-red-600">{{ $check->error }}</span>
                        @else
                        <span class="text-xs text-gray-400">not asked yet</span>
                        @endif
                    </td>
                    <td class="px-5 py-2 text-right text-xs text-gray-400 whitespace-nowrap">
                        {{ $check && $check->checked_at ? \Carbon\Carbon::parse($check->checked_at)->diffForHumans() : '—' }}
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    {{-- How free times are kept up to date --}}
    @if($sync['uses_bot'])
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Free-time updates</h3>
        <dl class="grid grid-cols-1 sm:grid-cols-[10rem_1fr] gap-x-4 gap-y-2 text-sm">
            <dt class="text-gray-500">IMIN bot</dt>
            <dd>
                @if($sync['bot_configured'])
                <span class="text-green-700">Connected</span>
                @else
                <span class="text-red-600">Not set up</span>
                <span class="text-xs text-gray-400">— add IMIN_BOT_URL, IMIN_BOT_USER, IMIN_BOT_PASSWORD and IMIN_BOT_INSTANCE_ID to .env</span>
                @endif
            </dd>
            <dt class="text-gray-500">Cron call</dt>
            <dd class="min-w-0">
                <code class="text-xs bg-gray-50 border border-gray-200 rounded px-1.5 py-0.5 break-all">GET {{ $sync['url'] }}</code>
                <span class="block text-xs text-gray-400 mt-1">
                    Header <code>X-Cron-Token</code> = the SP_CRON_TOKEN value in .env
                    @if($sync['token_configured'])
                    <span class="text-green-700">(set)</span>
                    @else
                    <span class="text-red-600">(missing — calls are refused)</span>
                    @endif
                </span>
            </dd>
            <dt class="text-gray-500">Schedule</dt>
            <dd class="text-gray-700">
                Every 10 minutes, Monday–Friday
                <span class="text-xs text-gray-400">— calls outside {{ \App\Services\SpAvailability::CRON_FROM }}–{{ \App\Services\SpAvailability::CRON_TO }} ({{ config('app.timezone') }}) do nothing.
                Each consultant is refreshed about every {{ \App\Services\SpAvailability::REFRESH_AFTER_MINUTES }} minutes; data older than {{ \App\Services\SpAvailability::FRESH_FOR_MINUTES }} minutes is not shown.</span>
            </dd>
            <dt class="text-gray-500">Last call</dt>
            <dd class="text-gray-700">
                {{ $sync['last_run'] ? \Carbon\Carbon::parse($sync['last_run'])->format('d.m.Y H:i') . ' (' . \Carbon\Carbon::parse($sync['last_run'])->diffForHumans() . ')' : 'never' }}
            </dd>
        </dl>
    </div>

    {{-- Every question to the bot: last 7 days per consultant / country, then the latest questions --}}
    @php
        $outcomeLabels = \App\Services\SpAvailability::OUTCOMES;
        $outcomeClass  = fn ($o) => $o === 'ok' ? 'bg-green-100 text-green-700' : ($o === 'unusable' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-700');
        $shownFirst    = 15;
    @endphp
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden" x-data="{ all: false }">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Recent bot activity</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Every question to the IMIN bot, from the cron or the Refresh button. Kept for {{ \App\Services\SpAvailability::LOG_DAYS }} days.
            </p>
        </div>

        @if($activity['recent']->isEmpty())
        <p class="px-5 py-4 text-sm text-gray-400">No questions yet — they appear here once the cron runs or someone presses Refresh.</p>
        @else
        <table class="w-full text-sm">
            <thead>
                <tr class="text-xs text-gray-500 border-b border-gray-100">
                    <th class="text-left font-medium px-5 py-2">Last 7 days</th>
                    <th class="text-right font-medium px-3 py-2">Answered</th>
                    <th class="text-right font-medium px-3 py-2">Failed</th>
                    <th class="text-right font-medium px-3 py-2">Avg. time</th>
                    <th class="text-left font-medium px-5 py-2">Last problem</th>
                </tr>
            </thead>
            <tbody>
                @foreach($activity['summary'] as $s)
                <tr class="border-b border-gray-50">
                    <td class="px-5 py-2 text-gray-800">
                        @if($s->kind === 'routing')<span class="text-gray-400">Routing ·</span>@endif {{ $s->label }}
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums text-green-700">{{ $s->answered }}</td>
                    <td class="px-3 py-2 text-right tabular-nums {{ $s->failed ? 'text-red-600 font-medium' : 'text-gray-400' }}">{{ $s->failed }}</td>
                    <td class="px-3 py-2 text-right tabular-nums text-gray-500">{{ number_format($s->avg_ms / 1000, 1) }} s</td>
                    <td class="px-5 py-2 text-xs text-gray-500">
                        @if($s->last_problem)
                        {{ \Illuminate\Support\Str::limit($s->last_problem, 90) }}
                        <span class="text-gray-400">· {{ \Carbon\Carbon::parse($s->last_problem_at)->format('d.m H:i') }}</span>
                        @else
                        <span class="text-gray-300">—</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <div class="border-t border-gray-100 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs text-gray-500 border-b border-gray-100">
                        <th class="text-left font-medium px-5 py-2 whitespace-nowrap">Time</th>
                        <th class="text-left font-medium px-3 py-2">From</th>
                        <th class="text-left font-medium px-3 py-2">Question</th>
                        <th class="text-left font-medium px-3 py-2">Result</th>
                        <th class="text-left font-medium px-3 py-2">Detail</th>
                        <th class="text-right font-medium px-5 py-2">Took</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($activity['recent'] as $i => $row)
                    <tr class="border-b border-gray-50" @if($i >= $shownFirst) x-show="all" x-cloak @endif>
                        <td class="px-5 py-1.5 text-xs text-gray-500 tabular-nums whitespace-nowrap">{{ \Carbon\Carbon::parse($row->created_at)->format('d.m H:i:s') }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-500">{{ $row->trigger === 'manual' ? 'Refresh' : 'Cron' }}</td>
                        <td class="px-3 py-1.5 text-gray-800 whitespace-nowrap">
                            @if($row->kind === 'routing')<span class="text-gray-400">Routing ·</span>@endif {{ $row->label }}
                        </td>
                        <td class="px-3 py-1.5">
                            <span class="text-[11px] px-2 py-0.5 rounded-full font-medium whitespace-nowrap {{ $outcomeClass($row->outcome) }}">{{ $outcomeLabels[$row->outcome] ?? $row->outcome }}</span>
                        </td>
                        <td class="px-3 py-1.5 text-xs text-gray-500">{{ $row->message }}</td>
                        <td class="px-5 py-1.5 text-right text-xs text-gray-400 tabular-nums">{{ number_format($row->duration_ms / 1000, 1) }} s</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @if($activity['recent']->count() > $shownFirst)
            <div class="px-5 py-2.5">
                <button type="button" @click="all = !all" class="text-xs text-indigo-600 hover:text-indigo-800"
                        x-text="all ? 'Show fewer' : 'Show all {{ $activity['recent']->count() }}'"></button>
            </div>
            @endif
        </div>
        @endif
    </div>
    @endif

</div>
@endsection
