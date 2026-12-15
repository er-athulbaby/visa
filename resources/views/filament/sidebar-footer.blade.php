@php
    use Filament\Support\Icons\Heroicon;

    $user = filament()->auth()->user();
@endphp
{{-- Same look as Filament's topbar user menu (name header + Sign out row), shown open in the sidebar. --}}
<div class="mt-auto px-4 pb-4">
    <div x-show="$store.sidebar.isOpen" class="divide-y divide-gray-100 rounded-lg bg-white shadow-lg ring-1 ring-gray-950/5">
        <x-filament::dropdown.header :icon="Heroicon::UserCircle">
            {{ filament()->getUserName($user) }}
        </x-filament::dropdown.header>

        <x-filament::dropdown.list>
            <x-filament::dropdown.list.item
                tag="form"
                method="post"
                :action="filament()->getLogoutUrl()"
                :icon="Heroicon::ArrowLeftEndOnRectangle"
            >
                Sign out
            </x-filament::dropdown.list.item>
        </x-filament::dropdown.list>
    </div>

    {{-- Collapsed sidebar: icon-only Sign out --}}
    <form x-show="! $store.sidebar.isOpen" x-cloak method="post" action="{{ filament()->getLogoutUrl() }}" class="flex justify-center">
        @csrf
        <button type="submit" aria-label="Sign out" class="flex size-11 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-700">
            {{ \Filament\Support\generate_icon_html(Heroicon::ArrowLeftEndOnRectangle) }}
        </button>
    </form>
</div>
