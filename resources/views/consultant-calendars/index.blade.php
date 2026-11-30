@extends('layouts.app')
@section('title', 'Consultant Calendars')
@section('heading', 'Meetings')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-6 space-y-4"
     x-data="{
        viewerOpen: false, frameUrl: '', pageUrl: '', who: '', embeddable: true,
        show(c) {
            this.who = c.name; this.pageUrl = c.booking_url; this.frameUrl = c.frame_url; this.embeddable = c.embeddable;
            if (!c.embeddable) { window.open(c.booking_url, '_blank', 'noopener'); return; }
            this.viewerOpen = true; document.body.style.overflow = 'hidden';
        },
        hide() { this.viewerOpen = false; this.frameUrl = ''; document.body.style.overflow = ''; }
     }"
     @keydown.escape.window="hide()">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-lg font-semibold text-gray-800">Consultant Calendars</h2>
            <p class="text-sm text-gray-500">Who to book for each program, in priority order. To record a booking, open the lead and use its meeting card.</p>
        </div>
        <div class="flex items-center gap-2">
            @if(auth()->user()->isInternalAdmin())
            <a href="{{ route('settings.sp-consultants.index') }}" class="text-xs text-gray-500 hover:text-indigo-600 border border-gray-200 rounded-lg px-3 py-1.5">Edit routing</a>
            @endif
            <a href="{{ route('meetings.index') }}" class="text-xs text-gray-500 hover:text-indigo-600 border border-gray-200 rounded-lg px-3 py-1.5">← Meetings</a>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-xs text-gray-500 border-b border-gray-100 bg-gray-50/70">
                    <th class="text-left font-medium px-5 py-2 w-1/3">Program</th>
                    <th class="text-left font-medium px-5 py-2">Consultants (first choice first)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rows as $row)
                <tr class="align-top">
                    <td class="px-5 py-3">
                        <p class="font-medium text-gray-800">{{ $row['country'] }}</p>
                        <p class="text-xs text-gray-400">{{ implode(' · ', $row['programs']) }}</p>
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex flex-wrap gap-2">
                            @foreach($row['consultants'] as $i => $c)
                            @php
                                $cJs = ['name' => $c->name, 'booking_url' => $c->booking_url, 'frame_url' => $c->frameUrl(), 'embeddable' => (bool) $c->embed_url];
                            @endphp
                            <button type="button" @click="show(@js($cJs))"
                                    class="inline-flex items-center gap-2 pl-1 pr-3 py-1 rounded-full border transition-colors
                                           {{ $i === 0 ? 'border-emerald-300 bg-emerald-50 hover:bg-emerald-100' : 'border-gray-200 hover:bg-gray-50' }}">
                                <span class="w-6 h-6 rounded-full flex items-center justify-center text-white text-[10px] font-semibold"
                                      style="background:{{ $c->color }}">{{ $c->initials() }}</span>
                                <span class="text-xs text-gray-400">{{ $i + 1 }}.</span>
                                <span class="text-sm {{ $i === 0 ? 'text-emerald-800 font-medium' : 'text-gray-700' }}">{{ $c->name }}</span>
                            </button>
                            @endforeach
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="2" class="px-5 py-6 text-center text-sm text-gray-400">No program is routed to a consultant yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($uncovered->isNotEmpty())
    <div class="text-xs text-gray-400">
        <span class="font-medium text-gray-500">Not covered:</span>
        @foreach($uncovered as $country => $names)
        <span class="whitespace-nowrap">{{ $country }} ({{ implode(', ', $names) }}){{ $loop->last ? '' : ' ·' }}</span>
        @endforeach
    </div>
    @endif

    {{-- Booking page viewer --}}
    <template x-teleport="body">
        <div x-show="viewerOpen" x-cloak class="fixed inset-0 z-50 bg-gray-900/50 p-2 sm:p-4" @click.self="hide()">
            <div class="bg-white rounded-xl shadow-2xl h-full flex flex-col overflow-hidden">
                <div class="flex items-center gap-3 px-4 py-2.5 border-b border-gray-200">
                    <span class="text-sm font-semibold text-gray-800" x-text="who"></span>
                    <div class="flex-1"></div>
                    <a :href="pageUrl" target="_blank" rel="noopener" class="text-xs text-gray-500 hover:text-indigo-600">Open in new tab ↗</a>
                    <button type="button" @click="hide()" class="p-1 text-gray-400 hover:text-gray-700 rounded-lg hover:bg-gray-100" title="Close">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="flex-1 min-h-0 relative bg-gray-50">
                    <template x-if="viewerOpen && frameUrl">
                        <iframe :src="frameUrl" class="absolute inset-0 w-full h-full border-0 bg-white" title="Booking page"></iframe>
                    </template>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection
