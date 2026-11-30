{{-- Consultant form fields; $c is the consultant being edited or null when adding --}}
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
    <div>
        <label class="block text-xs text-gray-500 mb-1">Name *</label>
        <input name="name" value="{{ $c?->name }}" required maxlength="100"
               class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400"
               placeholder="e.g. Fatma Aktan">
    </div>
    <div>
        <label class="block text-xs text-gray-500 mb-1">Service provider</label>
        <select name="service_provider_id"
                class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400">
            <option value="">—</option>
            @foreach($serviceProviders as $sp)
            <option value="{{ $sp->id }}" @selected(($c?->service_provider_id ?? ($serviceProviders->count() === 1 ? $sp->id : null)) === $sp->id)>{{ $sp->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs text-gray-500 mb-1">Email</label>
        <input name="email" type="email" value="{{ $c?->email }}" maxlength="150"
               class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400"
               placeholder="name@provider.com">
    </div>
    <div class="grid grid-cols-2 gap-3">
        <div>
            <label class="block text-xs text-gray-500 mb-1">Meeting length</label>
            <select name="meeting_minutes"
                    class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400">
                @foreach(\App\Models\SpConsultant::DURATIONS as $min)
                <option value="{{ $min }}" @selected(($c?->meeting_minutes ?? 60) === $min)>{{ $min }} min</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">Color</label>
            <input name="color" type="color" value="{{ $c?->color ?? '#6366f1' }}" required
                   class="w-full h-9 border border-gray-300 rounded-lg px-1 py-1 cursor-pointer">
        </div>
    </div>
    <div class="sm:col-span-2 grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div>
            <label class="block text-xs text-gray-500 mb-1">Slot every</label>
            <select name="slot_minutes"
                    class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400">
                <option value="">Meeting length</option>
                @foreach(\App\Models\SpConsultant::DURATIONS as $min)
                <option value="{{ $min }}" @selected((int) ($c?->slot_minutes) === $min)>{{ $min }} min</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">Bookable from</label>
            <input name="bookable_from" type="time" step="900" value="{{ $c?->bookable_from }}"
                   class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400">
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">Bookable until</label>
            <input name="bookable_to" type="time" step="900" value="{{ $c?->bookable_to }}"
                   class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400">
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">Free times from</label>
            <select name="availability_source"
                    class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400">
                <option value="">— (booking page only)</option>
                @foreach(\App\Services\SpAvailability::SOURCES as $key => $label)
                <option value="{{ $key }}" @selected($c?->availability_source === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <p class="col-span-2 sm:col-span-4 text-[11px] text-gray-400 -mt-1">
            Copy these from the booking page: the first and last time it offers (until = last start + meeting length),
            and the gap between two starts. Free time from the bot is cut to these hours and split the same way.
        </p>
    </div>
    <div class="sm:col-span-2">
        <label class="block text-xs text-gray-500 mb-1">Booking page link *</label>
        <input name="booking_url" type="url" value="{{ $c?->booking_url }}" required maxlength="500"
               class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:border-indigo-400"
               placeholder="https://calendar.app.google/…">
        <p class="text-[11px] text-gray-400 mt-1">Google Calendar booking pages open inside the CRM; other links open in a new tab.</p>
    </div>
</div>
