{{--
    Book a meeting with a service-provider consultant (e.g. IMIN) while on the phone with the lead.
    Card: consultants for the lead's programs in priority order + bookings still ahead.
    Modal: the consultant's booking page inside the CRM, the lead's details to copy into it,
    and a short form to record what was booked (creates a Meeting + timeline entry).
    Expects $spBooking from LeadController::spBookingData().
--}}
@php
    $spName     = $spBooking['sp_name'];
    $spPrograms = $spBooking['programs'];
    $spUpcoming = $spBooking['upcoming'];
    $spLead = [
        'first_name' => (string) $lead->first_name,
        'last_name'  => (string) $lead->last_name,
        'email'      => (string) $lead->email,
        'phone'      => (string) $lead->phone,
    ];
    // Reopen the modal with what was typed when the booking form came back with an error
    $spReopen = [
        'open'          => (bool) (old('sp_consultant_id') && ($errors->any() || session('sp_booking_error'))),
        'program_key'   => old('program_key'),
        'consultant_id' => old('sp_consultant_id') ? (int) old('sp_consultant_id') : null,
        'date'          => old('date', ''),
        'time'          => old('time', ''),
        'duration'      => old('duration') ? (int) old('duration') : null,
        'note'          => old('note', ''),
        'booked'        => (bool) old('booked_confirmed'),
    ];
    $spGoogleConnected = (bool) auth()->user()->google_refresh_token;
@endphp

<div class="bg-white rounded-xl border border-emerald-200 p-5"
     x-data="spBookingCard(@js($spPrograms), @js($spLead), @js($spReopen), @js($spBooking['days']))"
     @keydown.escape.window="closeModal()">

    <div class="flex items-center justify-between mb-3">
        <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">{{ $spName }} Meeting</h3>
        <a href="{{ route('consultant-calendars') }}" class="text-xs text-gray-400 hover:text-indigo-600 transition-colors">All calendars →</a>
    </div>

    @if(session('sp_booking_error'))
    <p class="text-xs text-red-600 bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3">{{ session('sp_booking_error') }}</p>
    @endif

    {{-- Bookings still ahead --}}
    @foreach($spUpcoming as $m)
    <a href="{{ route('meetings.show', $m) }}"
       class="flex items-center gap-2.5 mb-2 px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-100 hover:bg-emerald-100 transition-colors">
        <svg class="w-4 h-4 text-emerald-600 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008Z"/>
        </svg>
        <span class="text-sm text-emerald-800 min-w-0">
            <span class="font-semibold">Booked:</span>
            {{ $m->spConsultant?->name ?? 'Consultant' }} · {{ $m->start_at->format('D d.m H:i') }}
            <span class="text-emerald-600 text-xs">({{ $m->start_at->diffForHumans() }})</span>
        </span>
    </a>
    @endforeach

    @if(!empty($spPrograms))
    {{-- Program switch when several of the lead's programs are covered --}}
    <template x-if="programs.length > 1">
        <div class="flex flex-wrap gap-1.5 mb-3">
            <template x-for="p in programs" :key="p.key">
                <button type="button" @click="optionKey = p.key"
                        :class="optionKey === p.key ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200 hover:border-indigo-300'"
                        class="text-xs px-2.5 py-1 rounded-full border transition-colors" x-text="p.label"></button>
            </template>
        </div>
    </template>
    <p x-show="programs.length === 1" class="text-xs text-gray-400 mb-3" x-text="currentProgram ? currentProgram.label : ''"></p>

    {{-- Consultants in priority order --}}
    <div class="space-y-1.5">
        <template x-for="c in consultants" :key="c.id">
            <div class="flex items-center gap-2.5">
                <span class="w-5 text-xs font-semibold text-gray-400 text-right flex-shrink-0" x-text="c.priority + '.'"></span>
                <span class="w-7 h-7 rounded-full flex items-center justify-center text-white text-[11px] font-semibold flex-shrink-0"
                      :style="'background:' + c.color" x-text="c.initials"></span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-800 truncate" x-text="c.name"></p>
                    <p class="text-[11px] text-gray-400 truncate" x-show="c.priority === 1 || nextSlot(c)"
                       x-text="[c.priority === 1 ? 'First choice' : '', nextSlot(c) ? 'next free ' + slotLabel(nextSlot(c)) : ''].filter(Boolean).join(' · ')"></p>
                </div>
                <button type="button" @click="openCalendar(c)"
                        class="flex-shrink-0 text-xs font-medium px-2.5 py-1.5 rounded-lg transition-colors"
                        :class="c.priority === 1 && !hasAvailability ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'border border-gray-200 text-gray-600 hover:bg-gray-50'">
                    Open calendar
                </button>
            </div>
        </template>
    </div>

    <button type="button" x-show="hasAvailability" @click="openGrid()"
            class="mt-3 w-full flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium py-2 rounded-lg transition-colors">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
        </svg>
        See free times
    </button>
    @endif

    {{-- Booking modal --}}
    <template x-teleport="body">
        <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 bg-gray-900/50 p-2 sm:p-4" @click.self="closeModal()">
            <div class="bg-white rounded-xl shadow-2xl h-full flex flex-col overflow-hidden">

                {{-- Header: consultant switch --}}
                <div class="flex items-center gap-3 px-4 py-2.5 border-b border-gray-200 flex-wrap">
                    <span class="text-sm font-semibold text-gray-800">{{ $spName }} meeting</span>
                    <span class="text-xs text-gray-400" x-text="currentProgram ? currentProgram.label : ''"></span>
                    <div x-show="hasAvailability" class="flex items-center rounded-lg border border-gray-200 p-0.5 text-xs">
                        <button type="button" @click="view = 'grid'"
                                :class="view === 'grid' ? 'bg-emerald-600 text-white' : 'text-gray-600 hover:bg-gray-50'"
                                class="px-2.5 py-1 rounded-md transition-colors">Free times</button>
                        <button type="button" @click="view = 'page'"
                                :class="view === 'page' ? 'bg-emerald-600 text-white' : 'text-gray-600 hover:bg-gray-50'"
                                class="px-2.5 py-1 rounded-md transition-colors">Booking page</button>
                    </div>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <template x-for="c in consultants" :key="c.id">
                            <button type="button" @click="activate(c); view = 'page'"
                                    :class="view === 'page' && activeId === c.id ? 'border-gray-800 bg-gray-800 text-white' : 'border-gray-200 text-gray-600 hover:bg-gray-50'"
                                    class="inline-flex items-center gap-1.5 text-xs px-2.5 py-1 rounded-full border transition-colors">
                                <span class="w-2 h-2 rounded-full" :style="'background:' + c.color"></span>
                                <span x-text="c.priority + '. ' + c.name"></span>
                                <span class="opacity-60" x-text="c.minutes + 'm'"></span>
                            </button>
                        </template>
                    </div>
                    <div class="flex-1"></div>
                    <a :href="active ? active.booking_url : '#'" target="_blank" rel="noopener"
                       class="text-xs text-gray-500 hover:text-indigo-600 transition-colors">Open in new tab ↗</a>
                    <button type="button" @click="closeModal()" class="p-1 text-gray-400 hover:text-gray-700 rounded-lg hover:bg-gray-100" title="Close">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="flex-1 min-h-0 flex flex-col lg:flex-row">

                    {{-- Booking page (with the free-times grid laid over it) --}}
                    <div class="flex-1 min-h-[420px] lg:min-h-0 bg-gray-50 relative flex flex-col">
                        <div x-show="view === 'page' && picked && picked.consultantId === activeId"
                             class="flex items-center gap-2 px-4 py-2 bg-emerald-50 border-b border-emerald-100 text-sm text-emerald-800">
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                            {{-- Google's page always opens on today and takes no date in its link (tested 2026-11-30) --}}
                            <span class="flex-1 min-w-0">
                                Please select the appropriate date and time from the calendar below
                                (<strong x-text="picked ? slotLabel(picked.iso) : ''"></strong>).
                                Move between weeks if necessary. The form on the right is already filled in.
                            </span>
                            <button type="button" @click="picked = null" class="text-emerald-600 hover:text-emerald-900" title="Hide">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                        <div class="flex-1 relative">
                            <template x-if="active && active.embeddable && modalOpen">
                                <iframe :src="active.frame_url" class="absolute inset-0 w-full h-full border-0 bg-white"
                                        title="Booking page"></iframe>
                            </template>
                            <template x-if="active && !active.embeddable">
                                <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 text-center px-6">
                                    <p class="text-sm text-gray-600">This booking page cannot be shown inside the CRM.</p>
                                    <a :href="active.booking_url" target="_blank" rel="noopener"
                                       class="text-sm bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg">Open booking page ↗</a>
                                </div>
                            </template>
                        </div>

                        {{-- Free times: consultants × next business days --}}
                        <div x-show="view === 'grid'" class="absolute inset-0 z-10 bg-white overflow-auto p-4 sm:p-5">
                            <div class="flex items-baseline justify-between gap-3 mb-3 flex-wrap">
                                <h4 class="text-sm font-semibold text-gray-800">Free times — next {{ count($spBooking['days']) }} business days</h4>
                                <p class="text-xs text-gray-400">Click a time to open that consultant's page with the form filled in.</p>
                            </div>
                            <table class="w-full text-sm border-separate border-spacing-0">
                                <thead>
                                    <tr>
                                        <th class="w-44"></th>
                                        <template x-for="d in days" :key="d">
                                            <th class="text-left text-xs font-medium text-gray-500 pb-2 px-1.5 whitespace-nowrap" x-text="dayLabel(d)"></th>
                                        </template>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="c in consultants" :key="c.id">
                                        <tr class="align-top">
                                            <td class="py-3 pr-3 border-t border-gray-100">
                                                <div class="flex items-center gap-2">
                                                    <span class="w-7 h-7 rounded-full flex items-center justify-center text-white text-[11px] font-semibold flex-shrink-0"
                                                          :style="'background:' + c.color" x-text="c.initials"></span>
                                                    <div class="min-w-0">
                                                        <p class="text-sm font-medium text-gray-800 truncate" x-text="c.priority + '. ' + c.name"></p>
                                                        <p class="text-[11px] text-gray-400" x-text="c.minutes + ' min' + (c.priority === 1 ? ' · first choice' : '')"></p>
                                                    </div>
                                                </div>
                                                <p x-show="!c.availability" class="mt-1.5 text-[11px] text-amber-700">
                                                    No recent free times —
                                                    <button type="button" @click="activate(c); view = 'page'" class="underline hover:text-amber-900">open the booking page</button>
                                                </p>
                                            </td>
                                            <template x-for="d in days" :key="c.id + '-' + d">
                                                <td class="py-3 px-1.5 border-t border-gray-100">
                                                    <div x-show="c.availability" class="flex flex-wrap gap-1">
                                                        <template x-for="s in slotsOn(c, d)" :key="s">
                                                            <button type="button" @click="pickSlot(c, s)"
                                                                    :class="picked && picked.consultantId === c.id && picked.iso === s ? 'bg-emerald-600 border-emerald-600 text-white' : 'border-emerald-200 text-emerald-800 hover:bg-emerald-50'"
                                                                    class="text-xs tabular-nums px-2 py-1 rounded-md border transition-colors" x-text="timeLabel(s)"></button>
                                                        </template>
                                                        <span x-show="!slotsOn(c, d).length" class="text-xs text-gray-300 py-1">—</span>
                                                    </div>
                                                </td>
                                            </template>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                            <p class="mt-4 text-[11px] text-gray-400 leading-relaxed">
                                From the {{ $spName }} bot, updated <span x-text="updatedLabel"></span>. Times in <span x-text="tz"></span>.
                                The booking page has the final say — a time may have been taken since, and the bot sometimes misses a free slot.
                            </p>
                        </div>
                    </div>

                    {{-- Lead details + record the booking --}}
                    <div class="w-full lg:w-80 flex-shrink-0 border-t lg:border-t-0 lg:border-l border-gray-200 overflow-y-auto p-4 space-y-5">

                        <div>
                            <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">1 · Book with the lead's details</h4>
                            <div class="space-y-1.5">
                                <template x-for="f in leadFields" :key="f.key">
                                    <div class="flex items-center gap-2" x-show="f.value">
                                        <span class="w-16 text-[11px] text-gray-400 flex-shrink-0" x-text="f.label"></span>
                                        <span class="flex-1 min-w-0 text-sm text-gray-800 truncate" x-text="f.value"></span>
                                        <button type="button" @click="copyValue(f)"
                                                class="flex-shrink-0 text-[11px] px-2 py-0.5 rounded border transition-colors"
                                                :class="copiedKey === f.key ? 'border-emerald-300 text-emerald-700 bg-emerald-50' : 'border-gray-200 text-gray-500 hover:bg-gray-50'"
                                                x-text="copiedKey === f.key ? 'Copied' : 'Copy'"></button>
                                    </div>
                                </template>
                            </div>
                            <p x-show="!lead.email" class="mt-2 text-xs text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-2.5 py-1.5">
                                This lead has no email — the invitation goes to the email you type on the booking page.
                            </p>
                        </div>

                        <form method="POST" action="{{ route('leads.sp-meetings.store', $lead) }}" class="space-y-3"
                              @submit="submitBooking($event)">
                            @csrf
                            <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">2 · Record what you booked</h4>
                            <input type="hidden" name="program_key" :value="optionKey">
                            <input type="hidden" name="program_id" :value="currentProgram && currentProgram.program_id ? currentProgram.program_id : ''">
                            <input type="hidden" name="program_label" :value="currentProgram ? currentProgram.label : ''">
                            <input type="hidden" name="tz" :value="tz">

                            <div>
                                <label class="block text-xs text-gray-500 mb-1">Consultant</label>
                                <select name="sp_consultant_id" x-model.number="formConsultantId" required
                                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                                    <template x-for="c in consultants" :key="c.id">
                                        <option :value="c.id" x-text="c.name" :selected="c.id === formConsultantId"></option>
                                    </template>
                                </select>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs text-gray-500 mb-1">Date</label>
                                    <input type="date" name="date" x-model="date" required
                                           class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-xs text-gray-500 mb-1">Time</label>
                                    <input type="time" name="time" x-model="time" required step="300"
                                           class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                                </div>
                            </div>
                            <p class="text-[11px] text-gray-400 -mt-1">As shown on the booking page (<span x-text="tz"></span>).</p>

                            <div>
                                <label class="block text-xs text-gray-500 mb-1">Duration</label>
                                <select name="duration" x-model.number="duration"
                                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                                    @foreach(\App\Models\SpConsultant::DURATIONS as $min)
                                    <option value="{{ $min }}">{{ $min }} min</option>
                                    @endforeach
                                </select>
                            </div>

                            <label class="flex items-start gap-2 text-sm text-gray-700 cursor-pointer">
                                <input type="checkbox" name="attend" value="1" checked
                                       class="mt-0.5 w-4 h-4 rounded border-gray-300 text-indigo-600">
                                <span>
                                    I'll join this meeting
                                    <span class="block text-[11px] text-gray-400">
                                        {{ $spGoogleConnected ? 'Adds it to your Google Calendar (no invitations are sent).' : 'Shows it on your dashboard.' }}
                                    </span>
                                </span>
                            </label>

                            <div>
                                <label class="block text-xs text-gray-500 mb-1">Note (optional)</label>
                                <textarea name="note" rows="2" maxlength="2000" x-model="note"
                                          class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                                          placeholder="e.g. client prefers Turkish"></textarea>
                            </div>

                            {{-- Saving here does not invite anyone: the real booking happens on the page on the left --}}
                            <div class="rounded-lg border px-3 py-2.5 transition-colors"
                                 :class="bookedWarning && !bookedConfirmed ? 'border-red-300 bg-red-50' : (bookedConfirmed ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50')">
                                <label class="flex items-start gap-2 text-sm text-gray-800 cursor-pointer">
                                    <input type="checkbox" name="booked_confirmed" value="1" x-model="bookedConfirmed"
                                           class="mt-0.5 w-4 h-4 rounded border-gray-300 text-emerald-600">
                                    <span>
                                        <span class="font-medium">I booked this time on the Google Booking Calendar Section</span>
                                        <span class="block text-[11px] text-gray-500 leading-snug mt-0.5">
                                            The consultant and the lead are invited only when you press Book on the Google booking page.
                                            Saving here just records it in our own CRM.
                                        </span>
                                    </span>
                                </label>
                                <p x-show="bookedWarning && !bookedConfirmed" x-cloak class="mt-2 text-xs font-medium text-red-700">
                                    Book the meeting on the Google booking page first, then save it here.
                                </p>
                            </div>

                            @if($errors->has('date') || $errors->has('time') || $errors->has('sp_consultant_id') || $errors->has('duration') || $errors->has('booked_confirmed'))
                            <p class="text-xs text-red-600">{{ $errors->first('booked_confirmed') ?: $errors->first('date') ?: $errors->first('time') ?: $errors->first('sp_consultant_id') ?: $errors->first('duration') }}</p>
                            @endif

                            <button type="submit" :disabled="submitting"
                                    class="w-full bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white text-sm font-medium py-2 rounded-lg transition-colors">
                                Save booking
                            </button>
                            <p class="text-[11px] text-gray-400 leading-relaxed">
                                Saves the meeting to the lead's timeline and to Meetings. The lead's stage does not change.
                            </p>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

@push('scripts')
<script>
function spBookingCard(programs, lead, reopen, days) {
    const firstOption = programs.find(p => p.key === reopen.program_key) || programs[0] || null;
    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone || undefined;
    // Slots arrive as ISO times; show them in the browser's timezone, like the booking page does
    const fmtDate = new Intl.DateTimeFormat('en-CA', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' });
    const fmtTime = new Intl.DateTimeFormat('en-GB', { timeZone: tz, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
    const fmtDay  = new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' });
    return {
        programs,
        lead,
        days,
        optionKey: firstOption ? firstOption.key : null,
        modalOpen: false,
        view: 'page',
        picked: null,
        activeId: null,
        formConsultantId: reopen.consultant_id,
        date: reopen.date,
        time: reopen.time,
        duration: reopen.duration || 60,
        note: reopen.note,
        tz: tz || '',
        copiedKey: null,
        submitting: false,
        bookedConfirmed: !!reopen.booked,
        bookedWarning: false,

        init() {
            // Each consultant's booking page has its own slot length; follow the chosen consultant
            this.$watch('formConsultantId', id => {
                const c = this.consultants.find(x => x.id === id);
                if (c && c.minutes) this.duration = c.minutes;
            });
            if (reopen.open && this.consultants.length) {
                const c = this.consultants.find(x => x.id === reopen.consultant_id) || this.consultants[0];
                this.activeId = c.id;
                this.modalOpen = true;
                document.body.style.overflow = 'hidden';
            }
        },
        get currentProgram() {
            return this.programs.find(p => p.key === this.optionKey) || null;
        },
        get consultants() {
            return this.currentProgram ? this.currentProgram.consultants : [];
        },
        get active() {
            return this.consultants.find(c => c.id === this.activeId) || null;
        },
        get leadFields() {
            return [
                { key: 'first', label: 'First name', value: this.lead.first_name },
                { key: 'last',  label: 'Last name',  value: this.lead.last_name },
                { key: 'email', label: 'Email',      value: this.lead.email },
                { key: 'phone', label: 'Phone',      value: this.lead.phone },
            ];
        },
        get hasAvailability() {
            return this.consultants.some(c => c.availability);
        },
        get updatedLabel() {
            // The oldest update among the consultants shown
            const times = this.consultants.filter(c => c.availability).map(c => new Date(c.availability.updated_at));
            if (!times.length) return '';
            return fmtTime.format(new Date(Math.min(...times)));
        },
        slotsOn(c, day) {
            return c.availability ? c.availability.slots.filter(s => fmtDate.format(new Date(s)) === day) : [];
        },
        nextSlot(c) {
            return c.availability && c.availability.slots.length ? c.availability.slots[0] : null;
        },
        timeLabel(iso) {
            return fmtTime.format(new Date(iso));
        },
        dayLabel(day) {
            return fmtDay.format(new Date(day + 'T12:00:00Z'));
        },
        slotLabel(iso) {
            const d = new Date(iso);
            return fmtDay.format(new Date(fmtDate.format(d) + 'T12:00:00Z')) + ', ' + fmtTime.format(d);
        },        openGrid() {
            if (!this.active && this.consultants.length) this.activate(this.consultants[0]);
            this.view = 'grid';
            this.modalOpen = true;
            document.body.style.overflow = 'hidden';
        },
        // A time from the grid: open that consultant's page and fill the record form with it
        pickSlot(c, iso) {
            this.activate(c);
            this.duration = c.minutes;
            this.date = fmtDate.format(new Date(iso));
            this.time = fmtTime.format(new Date(iso));
            this.picked = { consultantId: c.id, iso };
            // A new time has to be booked again before it can be saved
            this.bookedConfirmed = false;
            this.bookedWarning = false;
            if (!c.embeddable) window.open(c.booking_url, '_blank', 'noopener');
            this.view = 'page';
        },
        // Saving only records the meeting; refuse until the rep confirms it was booked on the page
        submitBooking(e) {
            if (!this.bookedConfirmed) {
                e.preventDefault();
                this.bookedWarning = true;
                return;
            }
            this.submitting = true;
        },
        openCalendar(c) {
            this.activate(c);
            this.view = 'page';
            if (!c.embeddable) window.open(c.booking_url, '_blank', 'noopener');
            this.modalOpen = true;
            document.body.style.overflow = 'hidden';
        },
        activate(c) {
            this.activeId = c.id;
            this.formConsultantId = c.id;
        },
        closeModal() {
            if (!this.modalOpen) return;
            this.modalOpen = false;
            document.body.style.overflow = '';
        },
        copyValue(f) {
            const done = () => { this.copiedKey = f.key; setTimeout(() => { if (this.copiedKey === f.key) this.copiedKey = null; }, 1500); };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(f.value).then(done);
            } else {
                const t = document.createElement('textarea');
                t.value = f.value; document.body.appendChild(t); t.select();
                document.execCommand('copy'); t.remove(); done();
            }
        },
    };
}
</script>
@endpush
