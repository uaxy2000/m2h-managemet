<div class="flex gap-0 mb-6 border-b border-gray-200 -mt-1 overflow-x-auto">
    <a href="{{ route('settings.programs.index') }}"
       class="flex-shrink-0 px-4 py-2.5 text-sm font-medium border-b-2 mr-1 transition-colors
              {{ request()->is('settings/program*') ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
        Programs
    </a>
    <a href="{{ route('settings.tags.index') }}"
       class="flex-shrink-0 px-4 py-2.5 text-sm font-medium border-b-2 transition-colors
              {{ request()->is('settings/tag*') ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
        Tags
    </a>
    <a href="{{ route('settings.companies.index') }}"
       class="flex-shrink-0 px-4 py-2.5 text-sm font-medium border-b-2 transition-colors
              {{ request()->is('settings/compan*') ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
        Companies
    </a>
    <a href="{{ route('settings.sp-consultants.index') }}"
       class="flex-shrink-0 px-4 py-2.5 text-sm font-medium border-b-2 transition-colors
              {{ request()->is('settings/sp-consultants*') ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
        SP Consultants
    </a>
    <a href="{{ route('settings.users.index') }}"
       class="flex-shrink-0 px-4 py-2.5 text-sm font-medium border-b-2 transition-colors
              {{ request()->is('settings/user*') ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
        Users
    </a>
</div>
