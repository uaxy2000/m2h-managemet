<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') — Eksper Management</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flag-icons@7.2.3/css/flag-icons.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.css">
    <style>
        @keyframes bell-ring {
            0%,100% { transform: rotate(0deg); }
            10%      { transform: rotate(18deg); }
            25%      { transform: rotate(-15deg); }
            40%      { transform: rotate(12deg); }
            55%      { transform: rotate(-9deg); }
            70%      { transform: rotate(5deg); }
            85%      { transform: rotate(-2deg); }
        }
        .bell-ring { animation: bell-ring 0.9s ease-in-out; }
    </style>
    @stack('styles')
</head>
<body class="h-full"
      x-data="{
          sidebar: localStorage.getItem('sidebar') !== 'closed',
          mobileNav: false,
          toggleSidebar() {
              if (window.innerWidth >= 1024) {
                  this.sidebar = !this.sidebar;
                  localStorage.setItem('sidebar', this.sidebar ? 'open' : 'closed');
              } else {
                  this.mobileNav = !this.mobileNav;
              }
          }
      }">

<div class="flex h-screen overflow-hidden">

    {{-- Mobile backdrop --}}
    <div x-show="mobileNav" x-cloak
         class="fixed inset-0 bg-black/50 z-40 lg:hidden"
         @click="mobileNav = false"></div>

    {{-- Sidebar --}}
    <aside class="fixed lg:relative inset-y-0 left-0 z-50 lg:z-auto
                  w-64 bg-slate-900 flex-shrink-0 flex flex-col
                  transition-all duration-200 ease-in-out overflow-hidden
                  lg:translate-x-0"
           :class="{
               '-translate-x-full': !mobileNav,
               'translate-x-0': mobileNav,
               'lg:w-64': sidebar,
               'lg:w-16': !sidebar,
           }">

        {{-- Brand --}}
        <div class="h-16 flex items-center border-b border-slate-700/60 flex-shrink-0"
             :class="sidebar ? 'px-6' : 'lg:justify-center lg:px-0 px-6'">
            <span x-show="sidebar || mobileNav" class="text-white font-bold text-lg tracking-tight whitespace-nowrap">Eksper Management</span>
            <span x-show="!sidebar && !mobileNav" class="text-white font-bold text-lg hidden lg:block">E</span>
        </div>

        {{-- Navigation --}}
        <nav class="flex-1 px-2 py-5 space-y-0.5 overflow-y-auto overflow-x-hidden">

            <a href="{{ route('dashboard') }}"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                      {{ request()->routeIs('dashboard') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'Dashboard' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Dashboard</span>
            </a>

            @php
                try {
                    $inboxCount = auth()->id()
                        ? \App\Models\LeadActivity::where('type', 'whatsapp_incoming')
                            ->where('is_read', false)
                            ->whereHas('lead', fn ($q) => $q->where('assigned_to', auth()->id()))
                            ->count()
                        : 0;
                } catch (\Throwable $e) {
                    $inboxCount = 0;
                }
            @endphp
            <a href="{{ route('inbox') }}"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors relative
                      {{ request()->routeIs('inbox') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'Inbox' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H6.911a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661Z" />
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Inbox</span>
                @if($inboxCount > 0)
                <span x-show="sidebar || mobileNav"
                      class="ml-auto text-xs bg-green-500 text-white font-bold px-1.5 py-0.5 rounded-full min-w-[1.25rem] text-center">
                    {{ $inboxCount }}
                </span>
                <span x-show="!sidebar && !mobileNav"
                      class="hidden lg:block absolute top-1 right-1 w-2 h-2 bg-green-500 rounded-full"></span>
                @endif
            </a>

            @php
                try {
                    $newsNavUser = auth()->user()?->loadMissing('company');
                    $showNewsNav = $newsNavUser && $newsNavUser->company?->type === 'internal';
                    $newsUnreadCount = $showNewsNav ? \App\Models\NewsArticle::unreadMustReadCount($newsNavUser->id) : 0;
                } catch (\Throwable $e) {
                    $showNewsNav = $showNewsNav ?? false;
                    $newsUnreadCount = 0;
                }
            @endphp
            @if($showNewsNav)
            <a href="{{ route('news.index', $newsUnreadCount > 0 ? ['scope' => 'unread'] : []) }}"
               x-data="{ newsUnread: {{ (int) $newsUnreadCount }} }"
               @news-unread-changed.window="newsUnread = $event.detail"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors relative
                      {{ request()->routeIs('news.*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'News' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 0 1-2.25 2.25M16.5 7.5V18a2.25 2.25 0 0 0 2.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 0 0 2.25 2.25h13.5M6 7.5h3v3H6v-3Z" />
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">News</span>
                <span x-show="newsUnread > 0 && (sidebar || mobileNav)" x-text="newsUnread" x-cloak
                      class="ml-auto text-xs bg-red-500 text-white font-bold px-1.5 py-0.5 rounded-full min-w-[1.25rem] text-center"
                      title="Must Read articles waiting for you"></span>
                <span x-show="newsUnread > 0 && !sidebar && !mobileNav" x-cloak
                      class="hidden lg:block absolute top-1 right-1 w-2 h-2 bg-red-500 rounded-full"></span>
            </a>
            @endif

            <a href="{{ route('leads.index') }}"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                      {{ request()->is('leads*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'Leads' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Leads</span>
            </a>

            @php
                try {
                    $boardsUnreadCount = 0;
                    if (auth()->id()) {
                        $user = auth()->user()->loadMissing('company');
                        $boards = \App\Models\Board::with(['members', 'cards.notes', 'cards.tasks', 'userReads'])
                            ->get()
                            ->filter(fn ($b) => $b->canRead($user));
                        foreach ($boards as $b) {
                            if ($b->hasUnreadFor($user)) $boardsUnreadCount++;
                        }
                    }
                } catch (\Throwable $e) {
                    $boardsUnreadCount = 0;
                }
            @endphp
            <a href="{{ route('boards.index') }}"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors relative
                      {{ request()->is('boards*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'Boards' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Boards</span>
                @if($boardsUnreadCount > 0)
                <span x-show="sidebar || mobileNav"
                      class="ml-auto text-xs bg-indigo-500 text-white font-bold px-1.5 py-0.5 rounded-full min-w-[1.25rem] text-center">
                    {{ $boardsUnreadCount }}
                </span>
                <span x-show="!sidebar && !mobileNav"
                      class="hidden lg:block absolute top-1 right-1 w-2 h-2 bg-indigo-500 rounded-full"></span>
                @endif
            </a>

            <a href="{{ route('tasks.index') }}"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                      {{ request()->routeIs('tasks.index') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'Tasks' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Tasks</span>
            </a>

            <a href="{{ route('meetings.index') }}"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                      {{ request()->is('meetings*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'Meetings' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z"/>
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Meetings</span>
            </a>

            <a href="{{ route('todo-lists.index') }}"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                      {{ request()->is('todo-lists*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'ToDo Lists' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 12h.007v.008H3.75V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm-.375 5.25h.007v.008H3.75v-.008Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/>
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">ToDo Lists</span>
            </a>

            <a href="{{ route('cost-calculator.index') }}"
               :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
               class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                      {{ request()->routeIs('cost-calculator.*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
               :title="(!sidebar && !mobileNav) ? 'Cost Calculator' : ''">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 15.75V18m-7.5-6.75h.008v.008H8.25v-.008Zm0 2.25h.008v.008H8.25V13.5Zm0 2.25h.008v.008H8.25v-.008Zm0 2.25h.008v.008H8.25V18Zm2.498-6.75h.007v.008h-.007v-.008Zm0 2.25h.007v.008h-.007V13.5Zm0 2.25h.007v.008h-.007v-.008Zm0 2.25h.007v.008h-.007V18Zm2.504-6.75h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V13.5Zm0 2.25h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V18Zm2.498-6.75h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V13.5ZM8.25 6h7.5v2.25h-7.5V6ZM12 2.25c-1.892 0-3.758.11-5.593.322C5.307 2.7 4.5 3.65 4.5 4.757V19.5a2.25 2.25 0 0 0 2.25 2.25h10.5a2.25 2.25 0 0 0 2.25-2.25V4.757c0-1.108-.806-2.057-1.907-2.185A48.507 48.507 0 0 0 12 2.25Z"/>
                </svg>
                <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Cost Calculator</span>
            </a>

            @if(auth()->user()->isInternalAdmin())
            <div class="pt-4 mt-4 border-t border-slate-700/60 space-y-0.5">
                <a href="{{ route('reports.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->routeIs('reports.index') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Reports' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Reports</span>
                </a>
                <a href="{{ route('reports.daily') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->routeIs('reports.daily') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Daily Report' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Daily Report</span>
                </a>
                <a href="{{ route('reports.emails') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->routeIs('reports.emails') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Email Activity' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Email Activity</span>
                </a>
                <a href="{{ route('reports.meeting-imports') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->routeIs('reports.meeting-imports*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Meeting Imports' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5M9 12h6m-3-3v6"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Meeting Imports</span>
                </a>
                <a href="{{ route('reports.meta-ads') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->routeIs('reports.meta-ads') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Meta Ads' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Meta Ads</span>
                </a>
                <a href="{{ route('performance.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('performance*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Performance' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 8v8m-8-5v5m4-9v9M4.5 19.5h15a.75.75 0 0 0 .75-.75V5.25a.75.75 0 0 0-.75-.75h-15a.75.75 0 0 0-.75.75v13.5c0 .414.336.75.75.75Z"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Performance</span>
                </a>
                <a href="{{ route('payments.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('payments*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Payments' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Payments</span>
                </a>
                <a href="{{ route('finance.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('finance*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Finance' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Finance</span>
                </a>
            </div>
            @elseif(auth()->user()->isInternal())
            <div class="pt-4 mt-4 border-t border-slate-700/60 space-y-0.5">
                <a href="{{ route('performance.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('performance*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Performance' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 8v8m-8-5v5m4-9v9M4.5 19.5h15a.75.75 0 0 0 .75-.75V5.25a.75.75 0 0 0-.75-.75h-15a.75.75 0 0 0-.75.75v13.5c0 .414.336.75.75.75Z"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Performance</span>
                </a>
                <a href="{{ route('reports.daily') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->routeIs('reports.daily') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Daily Report' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Daily Report</span>
                </a>
                <a href="{{ route('reports.emails') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->routeIs('reports.emails') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Email Activity' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Email Activity</span>
                </a>
                <a href="{{ route('reports.meeting-imports') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->routeIs('reports.meeting-imports*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Meeting Imports' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5M9 12h6m-3-3v6"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Meeting Imports</span>
                </a>
            </div>
            @endif

            @if(auth()->user()->isAdmin())
            <div class="pt-4 mt-4 border-t border-slate-700/60 space-y-0.5">

                {{-- Automations --}}
                <a href="{{ route('automations.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('automations*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Automations' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m3.75 13.5 10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75Z"/>
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Automations</span>
                </a>

                {{-- Users --}}
                <a href="{{ route('settings.users.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('settings/users*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Users' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Users</span>
                </a>

                {{-- CRM Settings --}}
                <a href="{{ route('settings.companies.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('settings/program*', 'settings/tag*', 'settings/compan*', 'settings/user*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'CRM Settings' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">CRM Settings</span>
                </a>

                {{-- System Settings --}}
                <a href="{{ route('settings.pipelines.index') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('settings/pipeline*', 'settings/custom-fields*', 'settings/meta*', 'settings/wa-templates*') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'System Settings' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">System Settings</span>
                </a>

                {{-- Permissions --}}
                <a href="{{ route('settings.permissions') }}"
                   :class="(sidebar || mobileNav) ? 'px-3 gap-3' : 'lg:justify-center lg:px-0 px-3 gap-3'"
                   class="group flex items-center py-2 rounded-lg text-sm font-medium transition-colors
                          {{ request()->is('settings/permissions') ? 'bg-slate-700 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' }}"
                   :title="(!sidebar && !mobileNav) ? 'Permissions' : ''">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                    </svg>
                    <span x-show="sidebar || mobileNav" class="whitespace-nowrap">Permissions</span>
                </a>
            </div>
            @endif

        </nav>

        {{-- User section --}}
        <div class="border-t border-slate-700/60 flex-shrink-0"
             :class="(sidebar || mobileNav) ? 'p-4' : 'lg:p-2 p-4'">
            <div class="flex items-center"
                 :class="(sidebar || mobileNav) ? 'gap-3' : 'lg:justify-center gap-3'">
                <a href="{{ route('profile.edit') }}" class="w-8 h-8 rounded-full bg-indigo-500 flex items-center justify-center text-white text-sm font-semibold flex-shrink-0 hover:bg-indigo-400 transition-colors" title="Profile">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </a>
                <div class="flex-1 min-w-0" x-show="sidebar || mobileNav">
                    <a href="{{ route('profile.edit') }}" class="block text-sm font-medium text-white truncate hover:text-indigo-300 transition-colors">{{ auth()->user()->name }}</a>
                    <p class="text-xs text-slate-400 truncate">{{ auth()->user()->roleLabel() }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}" x-show="sidebar || mobileNav">
                    @csrf
                    <button type="submit" title="Sign out"
                            class="text-slate-400 hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 9V5.25A2.25 2.25 0 0 1 10.5 3h6a2.25 2.25 0 0 1 2.25 2.25v13.5A2.25 2.25 0 0 1 16.5 21h-6a2.25 2.25 0 0 1-2.25-2.25V15m-3 0-3-3m0 0 3-3m-3 3H15" />
                        </svg>
                    </button>
                </form>
            </div>
        </div>

    </aside>

    {{-- Main area --}}
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">

        {{-- Top bar --}}
        <header class="h-16 bg-white border-b border-gray-200 flex items-center gap-3 px-4 flex-shrink-0">
            <button @click="toggleSidebar()" type="button"
                    class="text-gray-400 hover:text-gray-600 transition-colors flex-shrink-0 p-1 rounded-md hover:bg-gray-100">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                </svg>
            </button>
            <h1 class="text-lg font-semibold text-gray-800 flex-1 truncate">@yield('heading', 'Dashboard')</h1>
            <div class="flex items-center gap-3 flex-shrink-0">

                {{-- Notification Bell --}}
                <div x-data="{
                        open: false,
                        unread: 0,
                        ringing: false,
                        items: [],
                        audioCtx: null,
                        pollUrl: '{{ route('notifications.poll') }}',
                        readAllUrl: '{{ route('notifications.read-all') }}',
                        csrfToken: '{{ csrf_token() }}',
                        initAudio() {
                            if (!this.audioCtx) {
                                try { this.audioCtx = new (window.AudioContext || window.webkitAudioContext)(); } catch(e) {}
                            }
                        },
                        poll() {
                            fetch(this.pollUrl, {headers: {'X-Requested-With': 'XMLHttpRequest'}})
                                .then(r => r.ok ? r.json() : null)
                                .then(d => {
                                    if (!d) return;
                                    const prev = this.unread;
                                    this.unread = d.unread;
                                    this.items = d.notifications;
                                    if (d.unread > prev) {
                                        this.ringing = true;
                                        this.playSound();
                                        setTimeout(() => this.ringing = false, 900);
                                    }
                                    if (d.advance_alerts && d.advance_alerts.length) {
                                        const shown = JSON.parse(sessionStorage.getItem('_shown_alerts') || '[]');
                                        const fresh = d.advance_alerts.filter(a => !shown.includes(a.id));
                                        if (fresh.length) {
                                            fresh.forEach(a => shown.push(a.id));
                                            sessionStorage.setItem('_shown_alerts', JSON.stringify(shown));
                                            window.dispatchEvent(new CustomEvent('task-alert', {detail: fresh}));
                                        }
                                    }
                                })
                                .catch(() => {});
                        },
                        playSound() {
                            if (!this.audioCtx) return;
                            try {
                                const ctx = this.audioCtx;
                                if (ctx.state === 'suspended') ctx.resume();
                                const now = ctx.currentTime;
                                [880, 660].forEach((freq, i) => {
                                    const o = ctx.createOscillator();
                                    const g = ctx.createGain();
                                    o.connect(g); g.connect(ctx.destination);
                                    o.type = 'sine';
                                    o.frequency.setValueAtTime(freq, now + i * 0.13);
                                    g.gain.setValueAtTime(0.2, now + i * 0.13);
                                    g.gain.exponentialRampToValueAtTime(0.001, now + i * 0.13 + 0.6);
                                    o.start(now + i * 0.13);
                                    o.stop(now + i * 0.13 + 0.7);
                                });
                            } catch(e) {}
                        },
                        markRead(id) {
                            const item = this.items.find(n => n.id === id);
                            if (item && !item.read) {
                                item.read = true;
                                this.unread = Math.max(0, this.unread - 1);
                                fetch('/api/notifications/' + id + '/read', {
                                    method: 'POST',
                                    headers: {'X-CSRF-TOKEN': this.csrfToken, 'X-Requested-With': 'XMLHttpRequest'}
                                }).catch(() => {});
                            }
                        },
                        markAllRead() {
                            this.items.forEach(n => n.read = true);
                            this.unread = 0;
                            fetch(this.readAllUrl, {
                                method: 'POST',
                                headers: {'X-CSRF-TOKEN': this.csrfToken, 'X-Requested-With': 'XMLHttpRequest'}
                            }).catch(() => {});
                        },
                        clickNotification(n) {
                            this.markRead(n.id);
                            this.open = false;
                            if (n.url) window.location.href = n.url;
                        },
                        init() {
                            // AudioContext requires a user gesture — initialize on first click
                            document.addEventListener('click', () => this.initAudio(), {once: true});
                            this.poll();
                            setInterval(() => this.poll(), 50000);
                        }
                    }"
                     @click.outside="open = false"
                     class="relative">

                    <button @click="open = !open" type="button"
                            class="relative p-2 rounded-full hover:bg-gray-100 transition-colors"
                            :class="unread > 0 ? 'text-indigo-500' : 'text-gray-400 hover:text-gray-600'">
                        <svg class="w-5 h-5 transition-transform"
                             :class="ringing ? 'bell-ring' : ''"
                             fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                             style="transform-origin: 50% 0%">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/>
                        </svg>
                        <span x-text="unread > 99 ? '99+' : unread"
                              :style="unread > 0 ? 'position:absolute;top:-4px;right:-4px;z-index:20;font-size:9px;font-weight:700;background:#ef4444;color:#fff;border-radius:9999px;min-width:1rem;height:1rem;display:flex;align-items:center;justify-content:center;padding:0 2px;line-height:1;pointer-events:none;' : 'display:none'"></span>
                    </button>

                    {{-- Dropdown --}}
                    <div x-show="open" x-cloak
                         class="absolute right-0 top-full mt-2 w-80 bg-white rounded-xl shadow-xl border border-gray-200 z-50">
                        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                            <span class="text-sm font-semibold text-gray-700">Notifications</span>
                            <button @click="markAllRead()" x-show="unread > 0" type="button"
                                    class="text-xs text-indigo-600 hover:text-indigo-800 font-medium transition-colors">
                                Mark all read
                            </button>
                        </div>
                        <ul class="max-h-96 overflow-y-auto divide-y divide-gray-50">
                            <template x-if="items.length === 0">
                                <li class="px-4 py-8 text-center text-sm text-gray-400">No notifications</li>
                            </template>
                            <template x-for="n in items" :key="n.id">
                                <li @click="clickNotification(n)"
                                    class="px-4 py-3 cursor-pointer hover:bg-gray-50 transition-colors"
                                    :class="!n.read ? 'bg-indigo-50/40' : ''">
                                    <div class="flex items-start gap-2.5">
                                        <div class="w-1.5 h-1.5 rounded-full mt-2 flex-shrink-0 transition-colors"
                                             :class="!n.read ? 'bg-indigo-500' : 'bg-transparent'"></div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-gray-800 leading-snug" x-text="n.title"></p>
                                            <p class="text-xs text-gray-500 mt-0.5 line-clamp-2" x-show="n.body" x-text="n.body"></p>
                                            <p class="text-[11px] text-gray-400 mt-1" x-text="n.created_at"></p>
                                        </div>
                                    </div>
                                </li>
                            </template>
                        </ul>
                    </div>

                </div>

                <span class="text-xs font-medium px-2.5 py-1 rounded-full {{ auth()->user()->roleBadgeColor() }}">
                    {{ auth()->user()->roleLabel() }}
                </span>
            </div>
        </header>

        {{-- Page content --}}
        <main class="flex-1 @yield('main-class', 'overflow-y-auto p-4 lg:p-6')">
            @yield('content')
        </main>

    </div>

</div>

{{-- Task Advance Alert Modal --}}
<div x-data="{
        alerts: [],
        csrfToken: '{{ csrf_token() }}',
        dismiss() {
            this.alerts.forEach(a => {
                fetch('/api/notifications/' + a.id + '/read', {
                    method: 'POST',
                    headers: {'X-CSRF-TOKEN': this.csrfToken, 'X-Requested-With': 'XMLHttpRequest'}
                }).catch(() => {});
            });
            this.alerts = [];
        }
     }"
     @task-alert.window="alerts = [...alerts, ...($event.detail.filter(a => !alerts.find(x => x.id === a.id)))]"
     @keydown.escape.window="if(alerts.length) dismiss()">

    <template x-if="alerts.length > 0">
        <div style="position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.45);">
            <div style="background:#fff;border-radius:14px;width:min(440px,92vw);box-shadow:0 24px 60px rgba(0,0,0,.25);overflow:hidden;">

                {{-- Header --}}
                <div style="padding:16px 20px;border-bottom:1px solid #f3f4f6;display:flex;align-items:center;gap:10px;">
                    <svg style="width:18px;height:18px;color:#f59e0b;flex-shrink:0;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0z"/>
                    </svg>
                    <span style="font-size:14px;font-weight:600;color:#111827;">Task Reminder</span>
                    <button @click="dismiss()" type="button"
                            style="margin-left:auto;padding:4px;border-radius:6px;color:#9ca3af;background:none;border:none;cursor:pointer;line-height:1;"
                            onmouseover="this.style.color='#374151'" onmouseout="this.style.color='#9ca3af'">
                        <svg style="width:16px;height:16px;" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                {{-- Alert list --}}
                <ul style="max-height:320px;overflow-y:auto;">
                    <template x-for="a in alerts" :key="a.id">
                        <li style="padding:14px 20px;border-bottom:1px solid #f3f4f6;display:flex;align-items:flex-start;gap:10px;">
                            <span style="flex-shrink:0;margin-top:4px;width:8px;height:8px;border-radius:50%;"
                                  :style="a.type==='task_overdue'?'background:#ef4444;':(a.type==='task_due_5min'?'background:#f97316;':'background:#f59e0b;')"></span>
                            <div style="flex:1;min-width:0;">
                                <p style="font-size:13px;font-weight:600;color:#111827;line-height:1.4;margin:0 0 2px;" x-text="a.body"></p>
                                <template x-if="a.description">
                                    <p style="font-size:12px;color:#6b7280;margin:0 0 3px;line-height:1.4;" x-text="a.description"></p>
                                </template>
                                <template x-if="a.lead">
                                    <p style="font-size:12px;color:#6b7280;margin:0 0 2px;">
                                        <span x-text="a.lead.name" style="font-weight:500;color:#374151;"></span>
                                        <template x-if="a.lead.pipeline || a.lead.stage">
                                            <span>
                                                <span style="margin:0 4px;color:#d1d5db;">·</span>
                                                <span x-text="[a.lead.pipeline, a.lead.stage].filter(Boolean).join(' › ')"></span>
                                            </span>
                                        </template>
                                    </p>
                                </template>
                                <p style="font-size:11px;margin:0;"
                                   :style="a.type==='task_overdue'?'color:#ef4444;':(a.type==='task_due_5min'?'color:#f97316;':'color:#f59e0b;')"
                                   x-text="a.type==='task_overdue'?'Overdue':(a.type==='task_due_5min'?'Due in ~5 minutes':'Due in ~30 minutes')"></p>
                            </div>
                            <a x-show="a.url" :href="a.url"
                               style="flex-shrink:0;font-size:11px;font-weight:600;color:#6366f1;text-decoration:none;white-space:nowrap;padding:4px 10px;border:1px solid #e0e7ff;border-radius:6px;background:transparent;"
                               onmouseover="this.style.background='#eef2ff'" onmouseout="this.style.background='transparent'">
                                View →
                            </a>
                        </li>
                    </template>
                </ul>

                {{-- Footer --}}
                <div style="padding:14px 20px;display:flex;justify-content:flex-end;">
                    <button @click="dismiss()" type="button"
                            style="padding:8px 22px;border-radius:8px;font-size:13px;font-weight:600;background:#f3f4f6;color:#374151;border:none;cursor:pointer;"
                            onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">
                        Dismiss
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>

@include('partials.date-pickers')
@stack('scripts')
</body>
</html>
