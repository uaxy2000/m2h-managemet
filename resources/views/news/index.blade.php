@extends('layouts.app')

@section('title', 'News')
@section('heading', 'News')

@php
    $flags  = ['Greece' => 'gr', 'Portugal' => 'pt', 'Malta' => 'mt', 'Italy' => 'it'];
    $topics = \App\Models\NewsArticle::TOPICS;
    $filterUrl = fn (array $override) => route('news.index', array_filter(array_merge(
        ['country' => $country, 'topic' => $topic, 'scope' => $scope], $override
    ), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
<div x-data="newsPageApp()" class="space-y-5">

    {{-- Header --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h2 class="text-base font-semibold text-gray-800">Market News</h2>
            <p class="text-sm text-gray-500 mt-0.5">
                Headlines for Greece, Portugal, Malta, Italy and the wider golden visa industry.
                Articles open on <a href="https://www.imidaily.com" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">IMI Daily</a>.
            </p>
        </div>
        <div class="flex items-center gap-3 text-xs text-gray-400 flex-shrink-0">
            <span>
                @if($lastFetchedAt)
                    Updated {{ $lastFetchedAt->diffForHumans() }}
                @else
                    Not fetched yet
                @endif
                · auto-refresh every 6h
            </span>
            @if($isAdmin)
            <form method="POST" action="{{ route('news.refresh') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50 text-xs font-medium">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    Refresh
                </button>
            </form>
            @endif
        </div>
    </div>

    @if(session('news_success'))
    <div class="rounded-lg bg-green-50 border border-green-200 px-4 py-2.5 text-sm text-green-700">{{ session('news_success') }}</div>
    @endif
    @if(session('news_error'))
    <div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-700">{{ session('news_error') }}</div>
    @endif

    {{-- Filters --}}
    <div class="bg-white rounded-xl border border-gray-200 px-5 py-3.5 flex flex-wrap items-center gap-x-5 gap-y-3">
        <div class="flex flex-wrap items-center gap-1.5">
            @php $pill = 'px-2.5 py-1 rounded-full text-xs font-medium border transition-colors'; @endphp
            <a href="{{ $filterUrl(['country' => null, 'scope' => $scope === 'industry' ? null : $scope]) }}"
               class="{{ $pill }} {{ !$country && $scope !== 'industry' ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">All</a>
            @foreach($flags as $c => $code)
            <a href="{{ $filterUrl(['country' => $c, 'scope' => $scope === 'industry' ? null : $scope]) }}"
               class="{{ $pill }} inline-flex items-center gap-1.5 {{ $country === $c ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">
                <span class="fi fi-{{ $code }} rounded-sm"></span>{{ $c }}
            </a>
            @endforeach
            <a href="{{ $filterUrl(['country' => null, 'scope' => 'industry']) }}"
               class="{{ $pill }} {{ $scope === 'industry' ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">Industry</a>
        </div>

        <div class="flex items-center gap-1.5">
            <a href="{{ $filterUrl(['scope' => $scope === 'must_read' ? null : 'must_read']) }}"
               class="{{ $pill }} {{ $scope === 'must_read' ? 'bg-red-600 border-red-600 text-white' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">Must Read</a>
            <a href="{{ $filterUrl(['scope' => $scope === 'unread' ? null : 'unread']) }}"
               class="{{ $pill }} inline-flex items-center gap-1 {{ $scope === 'unread' ? 'bg-red-600 border-red-600 text-white' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">
                Unread
                @if($unreadMustRead > 0)
                <span class="text-[10px] font-bold px-1.5 rounded-full {{ $scope === 'unread' ? 'bg-white text-red-600' : 'bg-red-100 text-red-700' }}">{{ $unreadMustRead }}</span>
                @endif
            </a>
            @if($isAdmin)
            <a href="{{ $filterUrl(['scope' => $scope === 'hidden' ? null : 'hidden']) }}"
               class="{{ $pill }} {{ $scope === 'hidden' ? 'bg-gray-700 border-gray-700 text-white' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}">Hidden</a>
            @endif
        </div>

        <form method="GET" action="{{ route('news.index') }}" class="md:ml-auto">
            @if($country)<input type="hidden" name="country" value="{{ $country }}">@endif
            @if($scope)<input type="hidden" name="scope" value="{{ $scope }}">@endif
            <select name="topic" onchange="this.form.submit()"
                    class="text-xs border-gray-200 rounded-lg py-1.5 pl-2.5 pr-8 text-gray-600 focus:ring-indigo-500 focus:border-indigo-500">
                <option value="">All topics</option>
                @foreach($topics as $key => $label)
                <option value="{{ $key }}" @selected($topic === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    {{-- List --}}
    <div class="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">
        @forelse($articles as $article)
        @php
            $myRead   = $article->reads->first();
            $countries = $article->countries ?? [];
            $articleTopics = $article->topics ?? [];
        @endphp
        <div id="news-{{ $article->id }}"
             x-data="{ opened: {{ $myRead?->opened_at ? 'true' : 'false' }}, readAt: @js($myRead?->read_at?->format('d M Y H:i')), busy: false }"
             class="px-5 py-4 scroll-mt-24 {{ $article->is_must_read ? 'bg-red-50/40' : '' }}">
            <div class="flex flex-col lg:flex-row lg:items-start gap-3">

                <div class="w-14 flex-shrink-0 text-xs text-gray-400 leading-tight pt-0.5">
                    <span class="block font-semibold text-gray-600">{{ $article->published_at?->format('d M') }}</span>
                    {{ $article->published_at?->format('Y') }}
                </div>

                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5 mb-1">
                        @if($article->is_must_read)
                        <span class="text-[10px] font-bold tracking-wide uppercase px-1.5 py-0.5 rounded bg-red-600 text-white">Must Read</span>
                        @endif
                        @foreach($countries as $c)
                        <span class="inline-flex items-center gap-1 text-[11px] font-medium px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700">
                            @isset($flags[$c])<span class="fi fi-{{ $flags[$c] }} rounded-sm"></span>@endisset{{ $c }}
                        </span>
                        @endforeach
                        @if($article->is_industry)
                        <span class="text-[11px] font-medium px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">Industry</span>
                        @endif
                        @foreach($articleTopics as $t)
                        <span class="text-[11px] px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ $topics[$t] ?? $t }}</span>
                        @endforeach
                        @if($article->is_hidden)
                        <span class="text-[11px] px-1.5 py-0.5 rounded bg-gray-700 text-white">Hidden</span>
                        @endif
                    </div>

                    <a href="{{ route('news.open', $article) }}" target="_blank" rel="noopener"
                       @click="opened = true"
                       class="text-sm font-semibold text-gray-800 hover:text-indigo-600 leading-snug">
                        {{ $article->title }}
                        <svg class="inline w-3 h-3 ml-0.5 text-gray-400 -mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                    </a>
                    <p class="text-[11px] text-gray-400 mt-0.5">
                        Source: <a href="{{ $article->url }}" target="_blank" rel="noopener" class="hover:underline">IMI Daily</a>
                        @if($article->categories) · {{ implode(', ', $article->categories) }} @endif
                    </p>

                    @if($article->is_must_read && ($article->must_read_note || $article->markedBy))
                    <div class="mt-2 text-xs rounded-lg bg-white border border-red-100 px-3 py-2 text-gray-700">
                        <span class="font-semibold text-red-700">{{ $article->markedBy?->name ?? 'Admin' }}:</span>
                        {{ $article->must_read_note ?: 'Please read this article.' }}
                    </div>
                    @endif
                </div>

                {{-- Actions --}}
                <div class="flex flex-wrap items-center gap-2 lg:justify-end flex-shrink-0">
                    @if($article->is_must_read)
                    <template x-if="readAt">
                        <span class="inline-flex items-center gap-1 text-xs font-medium text-green-700 bg-green-50 border border-green-200 rounded-lg px-2.5 py-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                            Read <span class="font-normal text-green-600" x-text="readAt"></span>
                        </span>
                    </template>
                    <template x-if="!readAt">
                        <button type="button"
                                @click="markRead('{{ route('news.read', $article) }}', $data)"
                                :disabled="!opened || busy"
                                :title="opened ? '' : 'Open the article first'"
                                class="text-xs font-semibold rounded-lg px-2.5 py-1.5 border transition-colors"
                                :class="opened ? 'bg-red-600 border-red-600 text-white hover:bg-red-700' : 'bg-white border-gray-200 text-gray-400 cursor-not-allowed'">
                            Mark as read
                        </button>
                    </template>
                    @endif

                    <button type="button" @click="copy(@js($article->shareText()))"
                            class="text-xs text-gray-600 rounded-lg px-2.5 py-1.5 border border-gray-200 hover:bg-gray-50 inline-flex items-center gap-1"
                            title="Copy headline, link and disclaimer to send to a client">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184"/></svg>
                        Copy for client
                    </button>

                    @if($isAdmin)
                        @if($article->is_must_read)
                        <button type="button" @click="openReport('{{ route('news.report', $article) }}')"
                                class="text-xs text-indigo-600 rounded-lg px-2.5 py-1.5 border border-indigo-100 bg-indigo-50 hover:bg-indigo-100">
                            Read {{ $article->read_count ?? 0 }}/{{ max(0, $internalCount - ($article->must_read_by ? 1 : 0)) }}
                        </button>
                        <form method="POST" action="{{ route('news.must-read', $article) }}"
                              onsubmit="return confirm('Remove from Must Read? Pending notifications for this article will be removed.')">
                            @csrf
                            <button type="submit" title="Remove from Must Read"
                                    class="p-1.5 rounded-lg text-amber-500 hover:bg-amber-50">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.006 5.404.434c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354 7.373 21.18c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.434 2.082-5.005Z" clip-rule="evenodd"/></svg>
                            </button>
                        </form>
                        @else
                        <button type="button" title="Mark as Must Read and notify the team"
                                @click="openMustRead('{{ route('news.must-read', $article) }}', @js($article->title))"
                                class="p-1.5 rounded-lg text-gray-300 hover:text-amber-500 hover:bg-amber-50">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z"/></svg>
                        </button>
                        @endif
                        <button type="button" title="Edit tags / hide"
                                @click="openTags('{{ route('news.tags', $article) }}', @js([
                                    'countries' => $countries, 'topics' => $articleTopics,
                                    'is_industry' => $article->is_industry, 'is_hidden' => $article->is_hidden,
                                ]))"
                                class="p-1.5 rounded-lg text-gray-300 hover:text-gray-600 hover:bg-gray-100">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6Z"/></svg>
                        </button>
                    @endif
                </div>
            </div>
        </div>
        @empty
        <div class="px-5 py-12 text-center text-sm text-gray-400">
            @if(!$lastFetchedAt)
                Fetching the latest headlines from IMI Daily — reload the page in a few seconds.
            @else
                No headlines match these filters.
            @endif
        </div>
        @endforelse
    </div>

    @if($articles->hasPages())
    <div>{{ $articles->links() }}</div>
    @endif

    <p class="text-[11px] text-gray-400 leading-relaxed px-1">
        Source: <a href="https://www.imidaily.com" target="_blank" rel="noopener" class="hover:underline">IMI Daily</a>.
        Headlines and links only — read the full article on imidaily.com. General information only, not legal, tax or investment advice;
        rules change often, so confirm with the official source before acting. For client offers always use our own verified pricing.
    </p>

    {{-- Toast --}}
    <div x-show="toast" x-cloak x-transition.opacity
         class="fixed bottom-6 right-6 z-50 bg-gray-900 text-white text-sm rounded-lg px-4 py-2.5 shadow-lg" x-text="toast"></div>

    @if($isAdmin)
    {{-- Must Read modal --}}
    <div x-show="mustRead.open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @keydown.escape.window="mustRead.open = false">
        <form method="POST" :action="mustRead.action" @click.outside="mustRead.open = false"
              class="bg-white rounded-xl shadow-xl w-full max-w-lg p-5 space-y-4">
            @csrf
            <div>
                <h3 class="text-sm font-semibold text-gray-800">Mark as Must Read</h3>
                <p class="text-xs text-gray-500 mt-1" x-text="mustRead.title"></p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Note for the team <span class="text-gray-400 font-normal">(optional)</span></label>
                <textarea name="note" rows="3" maxlength="1000"
                          class="w-full text-sm border-gray-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500"
                          placeholder="e.g. Portugal leads should be informed about the new fund rules."></textarea>
            </div>
            <p class="text-xs text-gray-500">Every internal user (except you) gets a notification and is asked to confirm they have read it.</p>
            <div class="flex justify-end gap-2">
                <button type="button" @click="mustRead.open = false" class="text-sm px-3 py-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50">Cancel</button>
                <button type="submit" class="text-sm px-3 py-1.5 rounded-lg bg-red-600 text-white font-semibold hover:bg-red-700">Mark &amp; notify</button>
            </div>
        </form>
    </div>

    {{-- Tags modal --}}
    <div x-show="tags.open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @keydown.escape.window="tags.open = false">
        <form method="POST" :action="tags.action" @click.outside="tags.open = false"
              class="bg-white rounded-xl shadow-xl w-full max-w-md p-5 space-y-4">
            @csrf
            <h3 class="text-sm font-semibold text-gray-800">Edit tags</h3>
            <div>
                <p class="text-xs font-medium text-gray-600 mb-1.5">Countries</p>
                <div class="flex flex-wrap gap-3">
                    @foreach($flags as $c => $code)
                    <label class="inline-flex items-center gap-1.5 text-sm text-gray-700">
                        <input type="checkbox" name="countries[]" value="{{ $c }}" x-model="tags.countries" class="rounded border-gray-300 text-indigo-600">
                        {{ $c }}
                    </label>
                    @endforeach
                </div>
            </div>
            <div>
                <p class="text-xs font-medium text-gray-600 mb-1.5">Topics</p>
                <div class="grid grid-cols-2 gap-2">
                    @foreach($topics as $key => $label)
                    <label class="inline-flex items-center gap-1.5 text-sm text-gray-700">
                        <input type="checkbox" name="topics[]" value="{{ $key }}" x-model="tags.topics" class="rounded border-gray-300 text-indigo-600">
                        {{ $label }}
                    </label>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-col gap-2 border-t border-gray-100 pt-3">
                <label class="inline-flex items-center gap-1.5 text-sm text-gray-700">
                    <input type="hidden" name="is_industry" value="0">
                    <input type="checkbox" name="is_industry" value="1" x-model="tags.is_industry" class="rounded border-gray-300 text-indigo-600">
                    Industry (general golden visa / RBI news)
                </label>
                <label class="inline-flex items-center gap-1.5 text-sm text-gray-700">
                    <input type="hidden" name="is_hidden" value="0">
                    <input type="checkbox" name="is_hidden" value="1" x-model="tags.is_hidden" class="rounded border-gray-300 text-gray-700">
                    Hide this headline (not relevant)
                </label>
            </div>
            <p class="text-xs text-gray-400">Edited tags are kept — automatic refreshes won't overwrite them.</p>
            <div class="flex justify-end gap-2">
                <button type="button" @click="tags.open = false" class="text-sm px-3 py-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50">Cancel</button>
                <button type="submit" class="text-sm px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-700">Save</button>
            </div>
        </form>
    </div>

    {{-- Read report modal --}}
    <div x-show="report.open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @keydown.escape.window="report.open = false">
        <div @click.outside="report.open = false" class="bg-white rounded-xl shadow-xl w-full max-w-lg p-5 space-y-4">
            <div>
                <h3 class="text-sm font-semibold text-gray-800">Read report</h3>
                <p class="text-xs text-gray-500 mt-1" x-text="report.title"></p>
            </div>
            <template x-if="report.loading"><p class="text-sm text-gray-400">Loading…</p></template>
            <table x-show="!report.loading" class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                        <th class="py-1.5 font-medium">User</th>
                        <th class="py-1.5 font-medium">Opened</th>
                        <th class="py-1.5 font-medium">Read</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="row in report.rows" :key="row.name">
                        <tr class="border-b border-gray-50">
                            <td class="py-1.5 text-gray-800">
                                <span x-text="row.name"></span>
                                <span x-show="row.is_marker" class="text-[10px] text-gray-400 ml-1">(marked it)</span>
                            </td>
                            <td class="py-1.5 text-xs" :class="row.opened_at ? 'text-gray-600' : 'text-gray-300'" x-text="row.opened_at || '—'"></td>
                            <td class="py-1.5 text-xs" :class="row.read_at ? 'text-green-700 font-medium' : 'text-gray-300'" x-text="row.read_at || '—'"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <p class="text-[11px] text-gray-400">Opened = clicked through to IMI Daily. Read = the user confirmed with "Mark as read".</p>
            <div class="flex justify-end">
                <button type="button" @click="report.open = false" class="text-sm px-3 py-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50">Close</button>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function newsPageApp() {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    return {
        toast: '',
        mustRead: { open: false, action: '', title: '' },
        tags:     { open: false, action: '', countries: [], topics: [], is_industry: false, is_hidden: false },
        report:   { open: false, loading: false, title: '', rows: [] },

        flash(msg) {
            this.toast = msg;
            clearTimeout(this._t);
            this._t = setTimeout(() => this.toast = '', 2500);
        },

        async copy(text) {
            try {
                await navigator.clipboard.writeText(text);
            } catch (e) {
                const ta = document.createElement('textarea');
                ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select();
                document.execCommand('copy'); ta.remove();
            }
            this.flash('Copied — ready to paste for your client');
        },

        async markRead(url, row) {
            row.busy = true;
            try {
                const r = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } });
                const d = await r.json();
                if (!r.ok) { this.flash(d.message || 'Could not save'); return; }
                row.readAt = d.read_at;
                window.dispatchEvent(new CustomEvent('news-unread-changed', { detail: d.unread_count }));
                this.flash('Marked as read');
            } catch (e) {
                this.flash('Could not save — please try again');
            } finally {
                row.busy = false;
            }
        },

        openMustRead(action, title) {
            this.mustRead = { open: true, action, title };
        },

        openTags(action, t) {
            this.tags = { open: true, action, countries: [...t.countries], topics: [...t.topics], is_industry: !!t.is_industry, is_hidden: !!t.is_hidden };
        },

        async openReport(url) {
            this.report = { open: true, loading: true, title: '', rows: [] };
            try {
                const d = await (await fetch(url, { headers: { 'Accept': 'application/json' } })).json();
                this.report.title = d.title;
                this.report.rows = d.rows;
            } finally {
                this.report.loading = false;
            }
        },
    };
}
</script>
@endpush
