@php
    $user = auth()->user();
    $initials = collect(explode(' ', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp
<div class="mt-auto flex items-center gap-3 border-t border-gray-200 px-4 py-4">
    <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-gray-100 text-sm font-bold text-gray-900">{{ $initials }}</span>
    <div x-show="$store.sidebar.isOpen" class="flex min-w-0 flex-col">
        <span class="truncate text-sm font-semibold text-gray-900">{{ $user->name }}</span>
        <span class="truncate text-xs text-gray-600">{{ $user->role->label() }}</span>
    </div>
    <form method="post" action="{{ filament()->getLogoutUrl() }}" class="ms-auto">
        @csrf
        <button type="submit" class="flex h-11 items-center gap-2 rounded-lg px-3 text-sm font-semibold text-gray-700 hover:bg-gray-100 hover:text-gray-900">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
            <span x-show="$store.sidebar.isOpen">Sign out</span>
            <span x-show="! $store.sidebar.isOpen" class="sr-only">Sign out</span>
        </button>
    </form>
</div>
