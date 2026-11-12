@extends('layouts.app')

@section('title', $board->title)
@section('heading', $board->title)

@section('content')
@php $since = $board->userReads->firstWhere('user_id', $user->id)?->last_read_at; @endphp

<div class="max-w-6xl mx-auto px-4 py-6 space-y-4"
     x-data="boardPage({{ json_encode($board->cards->map(function ($card) use ($user, $since, $board) {
         $canWrite       = $card->canWrite($user);
         $isInternalAdmin = $user->isInternalAdmin();
         return [
             'id'         => $card->id,
             'title'      => $card->title,
             'body'       => $card->body,
             'can_write'  => $canWrite,
             'notes'      => $card->notes->map(fn ($n) => [
                 'id'         => $n->id,
                 'content'    => $n->content,
                 'author'     => $n->author->name ?? '?',
                 'author_initial' => strtoupper(substr($n->author->name ?? '?', 0, 1)),
                 'ago'        => $n->created_at->diffForHumans(),
                 'is_new'     => $since && $n->created_at > $since && $n->created_by !== $user->id,
                 'can_delete' => $user->isAdmin() || ($n->created_by === $user->id && $n->created_at->diffInHours(now()) < 24),
                 'delete_url' => route('boards.cards.notes.destroy', [$board, $card, $n]),
             ])->values()->all(),
             'tasks'      => $card->tasks->map(fn ($t) => [
                 'id'          => $t->id,
                 'title'       => $t->title,
                 'is_done'     => (bool) $t->is_done,
                 'assigned'    => $t->assignedTo->name ?? null,
                 'due'         => $t->due_at?->format('d M Y'),
                 'due_past'    => $t->due_at && $t->due_at->isPast() && !$t->is_done,
                 'is_new'      => $since && $t->created_at > $since && $t->created_by !== $user->id,
                 'toggle_url'  => ($isInternalAdmin || $t->assigned_to === $user->id)
                     ? route('boards.cards.tasks.toggle', [$board, $card, $t]) : null,
                 'delete_url'  => ($isInternalAdmin || $t->assigned_to === $user->id)
                     ? route('boards.cards.tasks.destroy', [$board, $card, $t]) : null,
             ])->values()->all(),
             'meeting_date'       => $card->meeting_date?->format('Y-m-d'),
             'meeting_date_label' => $card->meeting_date?->format('D, d M Y'),
             'links'      => $card->links->map(function ($l) use ($board, $card) {
                 $p = $l->provider();
                 return [
                     'id'             => $l->id,
                     'url'            => $l->url,
                     'label'          => $l->label,
                     'provider'       => $p['key'],
                     'provider_label' => $p['label'],
                     'is_recording'   => $l->is_recording,
                     'toggle_url'     => route('boards.cards.links.recording', [$board, $card, $l]),
                     'delete_url'     => route('boards.cards.links.destroy', [$board, $card, $l]),
                 ];
             })->values()->all(),
             'has_recording'  => $card->links->contains('is_recording', true),
             'link_store_url' => route('boards.cards.links.store', [$board, $card]),
             'note_count' => $card->notes->count(),
             'task_count' => $card->tasks->count(),
             'has_new'    => $since
                 ? ($card->notes->where('created_by', '!=', $user->id)->where('created_at', '>', $since)->isNotEmpty()
                 || $card->tasks->where('created_by', '!=', $user->id)->where('created_at', '>', $since)->isNotEmpty())
                 : false,
             'note_store_url' => route('boards.cards.notes.store', [$board, $card]),
             'task_store_url' => route('boards.cards.tasks.store', [$board, $card]),
             'update_url' => route('boards.cards.update', [$board, $card]),
             'delete_url' => $card->canDelete($user) ? route('boards.cards.destroy', [$board, $card]) : null,
             'delete_confirm' => 'Delete "' . $card->title . '"?' . "\n\n"
                 . 'This also deletes ' . $card->notes->count() . ' note(s), ' . $card->tasks->count() . ' task(s) and '
                 . $card->links->count() . ' link(s). This cannot be undone.',
         ];
     })->values()) }}, '{{ csrf_token() }}', {{ session('opened_card') ?? 'null' }}, '{{ route('boards.mark-read', $board) }}', '{{ session('opened_tab', 'notes') }}')">

    @if(session('success') || session('note_success') || session('task_success') || session('link_success'))
    <div class="px-4 py-3 bg-green-50 border border-green-200 text-green-700 rounded-lg text-sm">
        {{ session('success') ?? session('note_success') ?? session('task_success') ?? session('link_success') }}
    </div>
    @endif
    @if($errors->has('url'))
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">
        {{ $errors->first('url') }}
    </div>
    @endif

    {{-- Board Header --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-semibold text-gray-800">{{ $board->title }}</h2>
                @if($board->description)
                <p class="mt-1 text-sm text-gray-500">{{ $board->description }}</p>
                @endif
                @if($board->members->isNotEmpty())
                <p class="mt-2 text-xs text-gray-400">
                    <svg class="w-3 h-3 inline mr-0.5 -mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"/>
                    </svg>
                    {{ $board->memberSummary() }}
                </p>
                @endif
            </div>
            @if($user->isAdmin())
            <a href="{{ route('boards.edit', $board) }}"
               class="flex-shrink-0 text-xs text-gray-400 hover:text-indigo-600 transition-colors flex items-center gap-1">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/>
                </svg>
                Edit Board
            </a>
            @endif
        </div>
    </div>

    {{-- ===================== CARD GRID (no card selected) ===================== --}}
    <div x-show="activeCard === null">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            <template x-for="card in cards" :key="card.id">
                <button type="button"
                        @click="openCard(card)"
                        class="text-left bg-white rounded-xl border border-gray-200 hover:border-indigo-300 hover:shadow-sm p-4 transition-all group"
                        :class="card.has_new ? 'border-indigo-300 shadow-sm shadow-indigo-50' : ''">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="font-medium text-gray-800 group-hover:text-indigo-600 transition-colors text-sm leading-snug" x-text="card.title"></h3>
                        <span x-show="card.has_new" class="w-2 h-2 bg-indigo-500 rounded-full flex-shrink-0 mt-1"></span>
                    </div>
                    <p x-show="card.meeting_date_label" x-text="card.meeting_date_label"
                       class="mt-0.5 text-xs font-medium text-indigo-500"></p>
                    <p x-show="card.body" x-text="card.body"
                       class="mt-1 text-xs text-gray-400 line-clamp-2"></p>
                    <div class="mt-3 flex items-center gap-3 text-xs text-gray-400">
                        <span x-text="card.note_count + ' note' + (card.note_count !== 1 ? 's' : '')"></span>
                        <span>·</span>
                        <span x-text="card.task_count + ' task' + (card.task_count !== 1 ? 's' : '')"></span>
                        <span x-show="card.has_recording" class="ml-auto inline-flex items-center gap-1 text-rose-500 font-medium" title="Has a recording">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M2.25 12c0-5.385 4.365-9.75 9.75-9.75s9.75 4.365 9.75 9.75-4.365 9.75-9.75 9.75S2.25 17.385 2.25 12Zm14.024-.983a1.125 1.125 0 0 1 0 1.966l-5.603 3.113A1.125 1.125 0 0 1 9 15.113V8.887c0-.857.921-1.4 1.671-.983l5.603 3.113Z" clip-rule="evenodd"/></svg>
                            Recording
                        </span>
                    </div>
                </button>
            </template>

            {{-- Add Card button --}}
            @if($board->canWrite($user))
            <button type="button" @click="addCardOpen = true"
                    class="text-left bg-white rounded-xl border border-dashed border-gray-300 hover:border-indigo-400 p-4 transition-all flex items-center gap-2 text-sm text-gray-400 hover:text-indigo-600">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                Add Card
            </button>
            @endif
        </div>

        {{-- Empty state --}}
        <template x-if="cards.length === 0">
            <div class="text-center py-12 text-gray-400">
                <p class="text-sm">No cards yet.</p>
            </div>
        </template>
    </div>

    {{-- ===================== SPLIT PANEL (card selected) ===================== --}}
    <div x-show="activeCard !== null" x-cloak class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

        {{-- LEFT: Selected card content (2/3) --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 overflow-hidden">

            {{-- Card Header --}}
            <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4 border-b border-gray-100">
                <div class="flex-1 min-w-0">
                    <h2 class="text-base font-semibold text-gray-800" x-text="activeCard?.title"></h2>
                    <p x-show="activeCard?.meeting_date_label"
                       class="mt-1 inline-flex items-center gap-1.5 text-xs font-medium text-indigo-600 bg-indigo-50 rounded-md px-2 py-0.5">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/></svg>
                        <span x-text="activeCard?.meeting_date_label"></span>
                    </p>
                    <p x-show="activeCard?.body" x-html="linkify(activeCard?.body)"
                       class="mt-1 text-sm text-gray-500 whitespace-pre-wrap break-words"></p>

                    {{-- Recording(s) + other links --}}
                    <div x-show="activeCard?.links?.length" class="mt-3 flex flex-wrap items-center gap-2">
                        <template x-for="link in (activeCard?.links ?? []).filter(l => l.is_recording)" :key="'rec' + link.id">
                            <a :href="link.url" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold px-3 py-1.5 transition-colors">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M2.25 12c0-5.385 4.365-9.75 9.75-9.75s9.75 4.365 9.75 9.75-4.365 9.75-9.75 9.75S2.25 17.385 2.25 12Zm14.024-.983a1.125 1.125 0 0 1 0 1.966l-5.603 3.113A1.125 1.125 0 0 1 9 15.113V8.887c0-.857.921-1.4 1.671-.983l5.603 3.113Z" clip-rule="evenodd"/></svg>
                                <span x-text="link.label || 'Watch recording'"></span>
                                <span class="font-normal opacity-80" x-text="'· ' + link.provider_label"></span>
                            </a>
                        </template>
                        <template x-for="link in (activeCard?.links ?? []).filter(l => !l.is_recording)" :key="'lnk' + link.id">
                            <a :href="link.url" target="_blank" rel="noopener noreferrer" :title="link.url"
                               class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 hover:border-indigo-300 hover:text-indigo-600 text-gray-600 text-xs px-2.5 py-1.5 transition-colors max-w-[16rem]">
                                <span class="w-1.5 h-1.5 rounded-full flex-shrink-0" :class="providerDot(link.provider)"></span>
                                <span class="truncate" x-text="link.label || link.provider_label"></span>
                            </a>
                        </template>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    @if($user->isAdmin())
                    <button type="button" @click="editCardOpen = true"
                            class="text-xs text-gray-400 hover:text-indigo-600 transition-colors flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/>
                        </svg>
                        Edit
                    </button>
                    @endif
                    <template x-if="activeCard?.delete_url">
                        <form :action="activeCard.delete_url" method="POST"
                              @submit="if (!confirm(activeCard.delete_confirm)) $event.preventDefault()">
                            @csrf @method('DELETE')
                            <button type="submit" title="Delete card"
                                    class="text-xs text-gray-400 hover:text-red-600 transition-colors flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>
                                Delete
                            </button>
                        </form>
                    </template>
                    <button type="button" @click="closeCard()"
                            class="text-gray-400 hover:text-gray-600 transition-colors p-1" title="Back to cards">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>

            {{-- Tabs --}}
            <div class="px-6 pt-3 pb-1 flex gap-4 border-b border-gray-100">
                <button @click="modalTab = 'notes'"
                        :class="modalTab === 'notes' ? 'text-indigo-600 font-semibold border-b-2 border-indigo-600' : 'text-gray-400 hover:text-gray-600'"
                        class="text-xs pb-1 transition-colors">
                    Notes (<span x-text="activeCard?.notes?.length ?? 0"></span>)
                </button>
                <button @click="modalTab = 'tasks'"
                        :class="modalTab === 'tasks' ? 'text-indigo-600 font-semibold border-b-2 border-indigo-600' : 'text-gray-400 hover:text-gray-600'"
                        class="text-xs pb-1 transition-colors">
                    Tasks (<span x-text="activeCard?.tasks?.length ?? 0"></span>)
                </button>
                <button @click="modalTab = 'links'"
                        :class="modalTab === 'links' ? 'text-indigo-600 font-semibold border-b-2 border-indigo-600' : 'text-gray-400 hover:text-gray-600'"
                        class="text-xs pb-1 transition-colors">
                    Links (<span x-text="activeCard?.links?.length ?? 0"></span>)
                </button>
            </div>

            {{-- Notes Tab --}}
            <div x-show="modalTab === 'notes'" class="px-6 py-4 space-y-3">
                <template x-if="activeCard?.notes?.length === 0">
                    <p class="text-sm text-gray-400">No notes yet.</p>
                </template>
                <template x-for="note in activeCard?.notes ?? []" :key="note.id">
                    <div class="flex gap-3" :class="note.is_new ? 'bg-indigo-50 -mx-2 px-2 py-1 rounded-lg' : ''">
                        <div class="w-7 h-7 rounded-full bg-indigo-100 flex items-center justify-center
                                    text-indigo-600 text-xs font-semibold flex-shrink-0 mt-0.5"
                             x-text="note.author_initial"></div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-baseline gap-2 flex-wrap">
                                <span class="text-xs font-medium text-gray-700" x-text="note.author"></span>
                                <span class="text-xs text-gray-400" x-text="note.ago"></span>
                                <span x-show="note.is_new" class="text-xs text-indigo-500 font-medium">new</span>
                            </div>
                            <div class="mt-1 bg-white border border-gray-100 rounded-lg px-3 py-2">
                                <p class="text-sm text-gray-700 whitespace-pre-wrap leading-relaxed break-words" x-html="linkify(note.content)"></p>
                            </div>
                            {{-- Links found in the note → pin to the card --}}
                            <template x-if="activeCard?.can_write && extractUrls(note.content).length">
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    <template x-for="url in extractUrls(note.content)" :key="url">
                                        <div>
                                            <template x-if="isPinned(url)">
                                                <span class="inline-flex items-center gap-1 text-[11px] text-green-700 bg-green-50 border border-green-100 rounded-md px-2 py-0.5">
                                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                                                    <span x-text="linkProvider(url).label + ' pinned'"></span>
                                                </span>
                                            </template>
                                            <template x-if="!isPinned(url)">
                                                <form :action="activeCard.link_store_url" method="POST">
                                                    @csrf
                                                    <input type="hidden" name="url" :value="url">
                                                    <input type="hidden" name="recording" value="auto">
                                                    <input type="hidden" name="tab" value="notes">
                                                    <button type="submit" :title="'Pin to card: ' + url"
                                                            class="inline-flex items-center gap-1 text-[11px] text-gray-500 hover:text-indigo-600 bg-gray-50 hover:bg-indigo-50 border border-gray-200 hover:border-indigo-200 rounded-md px-2 py-0.5 transition-colors">
                                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                                        <span x-text="'Pin ' + linkProvider(url).label + (linkProvider(url).video ? ' as recording' : ' to card')"></span>
                                                    </button>
                                                </form>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <form x-show="note.can_delete" :action="note.delete_url" method="POST" class="mt-1"
                                  onsubmit="return confirm('Delete this note?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-xs text-gray-300 hover:text-red-500 transition-colors">Delete</button>
                            </form>
                        </div>
                    </div>
                </template>

                <template x-if="activeCard?.can_write">
                    <form :action="activeCard?.note_store_url" method="POST" class="mt-3 pt-3 border-t border-gray-100">
                        @csrf
                        <textarea name="content" rows="3" placeholder="Add a note..."
                                  class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 resize-none"></textarea>
                        <button type="submit"
                                class="mt-2 px-3 py-1.5 text-xs font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition-colors">
                            Add Note
                        </button>
                    </form>
                </template>
            </div>

            {{-- Tasks Tab --}}
            <div x-show="modalTab === 'tasks'" class="px-6 py-4 space-y-2">
                <template x-if="activeCard?.tasks?.length === 0">
                    <p class="text-sm text-gray-400">No tasks yet.</p>
                </template>
                <template x-for="task in activeCard?.tasks ?? []" :key="task.id">
                    <div class="flex items-start gap-3" :class="task.is_new ? 'bg-indigo-50 -mx-2 px-2 py-1 rounded-lg' : ''"
                         x-data="{ done: task.is_done }">
                        <button type="button"
                                @click="if (task.toggle_url) { fetch(task.toggle_url, {method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(r=>r.json()).then(d=>{ done=d.is_done; task.is_done=d.is_done; }) }"
                                :class="done ? 'bg-emerald-500 border-emerald-500 text-white' : (task.toggle_url ? 'border-gray-300 bg-white hover:border-indigo-400' : 'border-gray-200 bg-gray-50 opacity-60 cursor-default')"
                                class="w-5 h-5 flex-shrink-0 rounded border-2 flex items-center justify-center transition-all mt-0.5">
                            <svg x-show="done" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                            </svg>
                        </button>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-gray-700" :class="done ? 'line-through text-gray-400' : ''" x-text="task.title"></p>
                            <div class="flex items-center gap-2 mt-0.5 text-xs text-gray-400 flex-wrap">
                                <span x-show="task.assigned" x-text="task.assigned"></span>
                                <span x-show="task.due" :class="task.due_past ? 'text-red-500' : ''" x-text="task.due"></span>
                                <span x-show="task.is_new" class="text-indigo-500 font-medium">new</span>
                            </div>
                        </div>
                        <form x-show="task.delete_url" :action="task.delete_url" method="POST"
                              onsubmit="return confirm('Delete this task?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-gray-300 hover:text-red-500 transition-colors p-1">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </form>
                    </div>
                </template>

                <template x-if="activeCard?.can_write">
                    <form :action="activeCard?.task_store_url" method="POST" class="mt-3 pt-3 border-t border-gray-100 space-y-2">
                        @csrf
                        <input type="text" name="title" placeholder="Task title..." required
                               class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <div class="flex gap-2">
                            <select name="assigned_to"
                                    class="flex-1 border border-gray-200 rounded-lg px-3 py-1.5 text-sm text-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <option value="">Assign to (optional)</option>
                                @foreach($assignableUsers as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}</option>
                                @endforeach
                            </select>
                            <input type="date" name="due_at"
                                   class="border border-gray-200 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <button type="submit"
                                    class="px-3 py-1.5 text-xs font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition-colors whitespace-nowrap">
                                Add Task
                            </button>
                        </div>
                    </form>
                </template>

                <div class="pb-2"></div>
            </div>

            {{-- Links Tab --}}
            <div x-show="modalTab === 'links'" class="px-6 py-4 space-y-2">
                <template x-if="(activeCard?.links?.length ?? 0) === 0">
                    <p class="text-sm text-gray-400">No links yet. Add the meeting recording, slides or documents here — or pin a link from a note.</p>
                </template>
                <template x-for="link in activeCard?.links ?? []" :key="link.id">
                    <div class="flex items-center gap-3 rounded-lg border px-3 py-2"
                         :class="link.is_recording ? 'border-rose-200 bg-rose-50/50' : 'border-gray-100'">
                        <span class="w-2 h-2 rounded-full flex-shrink-0" :class="providerDot(link.provider)"></span>
                        <div class="flex-1 min-w-0">
                            <a :href="link.url" target="_blank" rel="noopener noreferrer"
                               class="text-sm font-medium text-gray-800 hover:text-indigo-600 block truncate"
                               x-text="link.label || link.provider_label"></a>
                            <p class="text-[11px] text-gray-400 truncate" :title="link.url" x-text="shortUrl(link.url, 80)"></p>
                        </div>
                        <span x-show="link.is_recording" class="text-[10px] font-bold uppercase tracking-wide text-rose-600 flex-shrink-0">Recording</span>
                        <template x-if="activeCard?.can_write">
                            <div class="flex items-center gap-1 flex-shrink-0">
                                <form :action="link.toggle_url" method="POST">
                                    @csrf
                                    <button type="submit" :title="link.is_recording ? 'Unmark as recording' : 'Mark as recording'"
                                            class="p-1 rounded transition-colors"
                                            :class="link.is_recording ? 'text-rose-500 hover:bg-rose-100' : 'text-gray-300 hover:text-rose-500 hover:bg-rose-50'">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M2.25 12c0-5.385 4.365-9.75 9.75-9.75s9.75 4.365 9.75 9.75-4.365 9.75-9.75 9.75S2.25 17.385 2.25 12Zm14.024-.983a1.125 1.125 0 0 1 0 1.966l-5.603 3.113A1.125 1.125 0 0 1 9 15.113V8.887c0-.857.921-1.4 1.671-.983l5.603 3.113Z" clip-rule="evenodd"/></svg>
                                    </button>
                                </form>
                                <form :action="link.delete_url" method="POST" onsubmit="return confirm('Remove this link from the card?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Remove link" class="p-1 rounded text-gray-300 hover:text-red-500 hover:bg-red-50 transition-colors">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                    </button>
                                </form>
                            </div>
                        </template>
                    </div>
                </template>

                <template x-if="activeCard?.can_write">
                    <form :action="activeCard?.link_store_url" method="POST" class="mt-3 pt-3 border-t border-gray-100 space-y-2"
                          x-data="{ newUrl: '', recTouched: false, rec: false }"
                          x-effect="if (!recTouched) rec = linkProvider(newUrl).video">
                        @csrf
                        <input type="hidden" name="tab" value="links">
                        <input type="url" name="url" x-model="newUrl" required placeholder="https://fathom.video/share/… or a Google Drive link"
                               class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="text" name="label" maxlength="191" placeholder="Label (optional) — e.g. Slides, Part 2"
                                   class="flex-1 min-w-[12rem] border border-gray-200 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <input type="hidden" name="recording" :value="rec ? '1' : '0'">
                            <label class="inline-flex items-center gap-1.5 text-xs text-gray-600 whitespace-nowrap">
                                <input type="checkbox" x-model="rec" @change="recTouched = true" class="rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                                Meeting recording
                            </label>
                            <button type="submit"
                                    class="px-3 py-1.5 text-xs font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition-colors whitespace-nowrap">
                                Add Link
                            </button>
                        </div>
                    </form>
                </template>
            </div>

        </div>

        {{-- RIGHT: Card list + Add Card (1/3) --}}
        <div class="lg:col-span-1 space-y-2">

            {{-- Add Card button --}}
            @if($board->canWrite($user))
            <button type="button" @click="addCardOpen = true"
                    class="w-full text-left bg-white rounded-xl border border-dashed border-gray-300 hover:border-indigo-400 px-4 py-3 transition-all flex items-center gap-2 text-sm text-gray-400 hover:text-indigo-600">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                Add Card
            </button>
            @endif

            <template x-for="card in cards" :key="card.id">
                <button type="button"
                        @click="openCard(card)"
                        class="w-full text-left bg-white rounded-xl border px-4 py-3 transition-all group"
                        :class="activeCard?.id === card.id
                            ? 'border-indigo-400 bg-indigo-50 shadow-sm'
                            : (card.has_new ? 'border-indigo-200 hover:border-indigo-300' : 'border-gray-200 hover:border-indigo-300 hover:shadow-sm')">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="font-medium text-sm leading-snug"
                            :class="activeCard?.id === card.id ? 'text-indigo-700' : 'text-gray-800 group-hover:text-indigo-600 transition-colors'"
                            x-text="card.title"></h3>
                        <span x-show="card.has_new" class="w-2 h-2 bg-indigo-500 rounded-full flex-shrink-0 mt-1"></span>
                    </div>
                    <p x-show="card.meeting_date_label" x-text="card.meeting_date_label"
                       class="mt-0.5 text-[11px] font-medium text-indigo-500"></p>
                    <div class="mt-1.5 flex items-center gap-3 text-xs text-gray-400">
                        <span x-text="card.note_count + ' note' + (card.note_count !== 1 ? 's' : '')"></span>
                        <span>·</span>
                        <span x-text="card.task_count + ' task' + (card.task_count !== 1 ? 's' : '')"></span>
                        <svg x-show="card.has_recording" class="ml-auto w-4 h-4 text-rose-500" viewBox="0 0 24 24" fill="currentColor">
                            <title>Has a recording</title>
                            <path fill-rule="evenodd" d="M2.25 12c0-5.385 4.365-9.75 9.75-9.75s9.75 4.365 9.75 9.75-4.365 9.75-9.75 9.75S2.25 17.385 2.25 12Zm14.024-.983a1.125 1.125 0 0 1 0 1.966l-5.603 3.113A1.125 1.125 0 0 1 9 15.113V8.887c0-.857.921-1.4 1.671-.983l5.603 3.113Z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </button>
            </template>

        </div>

    </div>

    {{-- ===================== TODO LISTS ===================== --}}
    @if($todoLists->isNotEmpty())
    <div class="space-y-3">
        <h3 class="text-xs font-bold uppercase tracking-wider text-gray-400 px-1">ToDo Lists</h3>

        @foreach($todoLists as $list)
        @php
            $listDone  = $list->items->where('is_done', true)->count();
            $listTotal = $list->items->count();
            $listPct   = $listTotal > 0 ? round($listDone / $listTotal * 100) : 0;
            $canAddItem = $list->canRead($user);
        @endphp
        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden"
             x-data="{ addOpen: false, body: '' }">

            {{-- List header --}}
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                <div class="flex items-center gap-3 min-w-0">
                    <a href="{{ route('todo-lists.show', $list) }}"
                       class="text-sm font-semibold text-gray-800 hover:text-indigo-600 transition-colors truncate">
                        {{ $list->title }}
                    </a>
                    @if($listTotal > 0)
                    <span class="text-xs text-gray-400 flex-shrink-0">{{ $listDone }}/{{ $listTotal }}</span>
                    @endif
                </div>
                <div class="flex items-center gap-3 flex-shrink-0">
                    @if($listTotal > 0)
                    <div class="w-20 bg-gray-100 rounded-full h-1">
                        <div class="h-1 rounded-full {{ $listPct === 100 ? 'bg-emerald-500' : 'bg-indigo-500' }}"
                             style="width: {{ $listPct }}%"></div>
                    </div>
                    @endif
                    @if($canAddItem)
                    <button type="button" @click="addOpen = !addOpen"
                            class="text-xs text-gray-400 hover:text-indigo-600 transition-colors flex items-center gap-1"
                            :class="addOpen ? 'text-indigo-600' : ''">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                        </svg>
                        Add item
                    </button>
                    @endif
                </div>
            </div>

            {{-- Items --}}
            @if($list->items->isNotEmpty())
            <div class="divide-y divide-gray-50">
                @foreach($list->items->where('is_done', false) as $item)
                <div class="flex items-start gap-3 px-4 py-2.5 group">
                    <form method="POST" action="{{ route('todo-lists.items.toggle', [$list, $item]) }}" class="mt-0.5 flex-shrink-0">
                        @csrf
                        <button type="submit"
                                class="w-4 h-4 rounded border-2 border-gray-300 hover:border-indigo-400 flex items-center justify-center transition-all">
                        </button>
                    </form>
                    <p class="text-sm text-gray-700 flex-1 min-w-0">{!! nl2br(e($item->body)) !!}</p>
                    <div class="relative group/info flex-shrink-0 opacity-0 group-hover:opacity-100 transition-all">
                        <button type="button" class="text-gray-300 hover:text-gray-400">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/>
                            </svg>
                        </button>
                        <div class="absolute right-0 top-5 z-20 hidden group-hover/info:block w-44 bg-gray-800 text-white text-xs rounded-lg p-2.5 shadow-lg">
                            <p>{{ $item->creator->name }}</p>
                            <p class="text-gray-300">{{ $item->created_at->format('d M, H:i') }}</p>
                        </div>
                    </div>
                </div>
                @endforeach

                @if($list->items->where('is_done', true)->count() > 0)
                <div class="px-4 py-2 text-xs text-gray-400 border-t border-gray-50">
                    <span class="opacity-60">{{ $list->items->where('is_done', true)->count() }} completed</span>
                    <a href="{{ route('todo-lists.show', $list) }}" class="ml-2 text-indigo-400 hover:text-indigo-600">View all →</a>
                </div>
                @endif
            </div>
            @elseif($listTotal === 0)
            <p class="px-4 py-3 text-xs text-gray-400">No items yet.</p>
            @endif

            {{-- Add item form (inline, toggled) --}}
            @if($canAddItem)
            <div x-show="addOpen" x-cloak class="border-t border-gray-100 px-4 py-3 bg-gray-50">
                <form method="POST" action="{{ route('todo-lists.items.store', $list) }}"
                      x-data="{ rows: 1 }"
                      @submit="addOpen = false">
                    @csrf
                    <textarea name="body" x-model="body"
                              @input="rows = Math.min(4, body.split('\n').length || 1)"
                              :rows="rows"
                              @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $el.closest('form').submit() }"
                              placeholder="New item… (Enter to add)"
                              required
                              autofocus
                              class="w-full rounded-lg border-gray-200 text-sm focus:ring-indigo-500 focus:border-indigo-500 bg-white resize-none"></textarea>
                    <div class="flex items-center justify-between mt-2">
                        <button type="button" @click="addOpen = false; body = ''"
                                class="text-xs text-gray-400 hover:text-gray-600">Cancel</button>
                        <button type="submit"
                                class="px-3 py-1.5 bg-indigo-600 text-white text-xs font-semibold rounded-lg hover:bg-indigo-700 transition-colors">
                            Add item
                        </button>
                    </div>
                </form>
            </div>
            @endif

        </div>
        @endforeach
    </div>
    @endif

    {{-- ===== ADD CARD MODAL ===== --}}
    @if($board->canWrite($user))
    <div x-show="addCardOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
         @click.self="addCardOpen = false">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <h3 class="font-semibold text-gray-800 mb-4">Add Card</h3>
            <form method="POST" action="{{ route('boards.cards.store', $board) }}" class="space-y-3">
                @csrf
                <input type="text" name="title" placeholder="Card title..." required
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <textarea name="body" rows="2" placeholder="Description (optional)..."
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 resize-none"></textarea>
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <span class="whitespace-nowrap">Meeting date</span>
                    <input type="date" name="meeting_date"
                           class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <span class="text-xs text-gray-400 whitespace-nowrap">optional</span>
                </label>
                <div class="flex gap-2 pt-1">
                    <button type="submit"
                            class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition-colors">
                        Add
                    </button>
                    <button type="button" @click="addCardOpen = false"
                            class="px-4 py-2 text-sm text-gray-500 hover:text-gray-700 transition-colors">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- ===== EDIT CARD MODAL (admin only) ===== --}}
    @if($user->isAdmin())
    <div x-show="editCardOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
         @click.self="editCardOpen = false">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <h3 class="font-semibold text-gray-800 mb-4">Edit Card</h3>

            <form id="card-update-form" :action="activeCard?.update_url" method="POST" class="space-y-3">
                @csrf @method('PUT')
                <input type="text" name="title" :value="activeCard?.title" required
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <textarea name="body" rows="3"
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 resize-none"
                          x-text="activeCard?.body"></textarea>
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <span class="whitespace-nowrap">Meeting date</span>
                    <input type="date" name="meeting_date" :value="activeCard?.meeting_date ?? ''"
                           class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </label>
            </form>

            <div class="flex justify-between items-center pt-3">
                <form x-show="activeCard?.delete_url" :action="activeCard?.delete_url" method="POST"
                      @submit="if (!confirm(activeCard.delete_confirm)) $event.preventDefault()">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs text-red-500 hover:text-red-700">Delete Card</button>
                </form>
                <span x-show="!activeCard?.delete_url"></span>
                <div class="flex gap-2">
                    <button type="button" @click="editCardOpen = false"
                            class="px-3 py-1.5 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit" form="card-update-form"
                            class="px-3 py-1.5 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700">
                        Save
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

</div>

<script>
const BOARD_URL_RE = /https?:\/\/[^\s<>"']+/g;

function boardEscape(s) {
    return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// Finds http(s) links in plain text; trailing punctuation is not part of the link.
function boardFindUrls(text) {
    const found = [];
    for (const m of String(text ?? '').matchAll(BOARD_URL_RE)) {
        const url = m[0].replace(/[.,;:!?)\]}>]+$/, '');
        found.push({ url, index: m.index });
    }
    return found;
}

function boardPage(cards, csrf, openCardId, markReadUrl, openTab) {
    return {
        cards,
        activeCard: null,
        modalTab: 'notes',
        addCardOpen: false,
        editCardOpen: false,
        init() {
            if (openCardId) {
                const card = this.cards.find(c => c.id === openCardId);
                if (card) {
                    this.openCard(card);
                    if (['notes', 'tasks', 'links'].includes(openTab)) this.modalTab = openTab;
                }
            }
        },

        // Escapes the text, then turns http(s) URLs into links (only http/https — never javascript: etc.).
        linkify(text) {
            if (!text) return '';
            const str = String(text);
            let out = '', last = 0;
            for (const { url, index } of boardFindUrls(str)) {
                out += boardEscape(str.slice(last, index));
                out += '<a href="' + boardEscape(url) + '" target="_blank" rel="noopener noreferrer" '
                     + 'class="text-indigo-600 hover:underline break-all" title="' + boardEscape(url) + '">'
                     + boardEscape(this.shortUrl(url)) + '</a>';
                last = index + url.length;
            }
            return out + boardEscape(str.slice(last));
        },
        extractUrls(text) {
            return [...new Set(boardFindUrls(text).map(f => f.url))];
        },
        shortUrl(url, max = 60) {
            const s = String(url).replace(/^https?:\/\/(www\.)?/i, '');
            return s.length > max ? s.slice(0, max - 1) + '…' : s;
        },
        isPinned(url) {
            return (this.activeCard?.links ?? []).some(l => l.url === url);
        },
        // Keep in sync with CardLink::detect()
        linkProvider(url) {
            let host = '', path = '';
            try { const u = new URL(url); host = u.hostname.toLowerCase().replace(/^www\./, ''); path = u.pathname.toLowerCase(); } catch (e) {}
            if (host.endsWith('fathom.video')) return { key: 'fathom', label: 'Fathom', video: true };
            if (host === 'drive.google.com') return { key: 'drive', label: 'Google Drive', video: false };
            if (host === 'docs.google.com') {
                if (path.startsWith('/presentation')) return { key: 'slides', label: 'Google Slides', video: false };
                if (path.startsWith('/spreadsheets')) return { key: 'sheets', label: 'Google Sheets', video: false };
                return { key: 'docs', label: 'Google Docs', video: false };
            }
            if (['youtube.com', 'm.youtube.com', 'youtu.be'].includes(host)) return { key: 'youtube', label: 'YouTube', video: true };
            if (host.endsWith('loom.com')) return { key: 'loom', label: 'Loom', video: true };
            if (host.endsWith('vimeo.com')) return { key: 'vimeo', label: 'Vimeo', video: true };
            if (host.endsWith('zoom.us')) return { key: 'zoom', label: 'Zoom', video: path.includes('/rec/') };
            if (host === 'meet.google.com') return { key: 'meet', label: 'Google Meet', video: false };
            if (host.includes('teams.microsoft') || host.includes('teams.live')) return { key: 'teams', label: 'Teams', video: false };
            return { key: 'web', label: host || 'link', video: false };
        },
        providerDot(key) {
            return ({
                fathom: 'bg-violet-500', drive: 'bg-emerald-500', docs: 'bg-blue-500', slides: 'bg-amber-500',
                sheets: 'bg-green-600', youtube: 'bg-red-500', loom: 'bg-indigo-500', vimeo: 'bg-sky-500',
                zoom: 'bg-blue-600', meet: 'bg-teal-500', teams: 'bg-purple-600',
            })[key] ?? 'bg-gray-400';
        },
        openCard(card) {
            this.activeCard = card;
            this.modalTab = 'notes';
            this.editCardOpen = false;
            fetch(markReadUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf } });
        },
        closeCard() {
            this.activeCard = null;
            this.editCardOpen = false;
        },
    };
}
</script>
@endsection
