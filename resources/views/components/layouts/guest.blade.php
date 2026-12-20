{{-- Portal pages for people applying without an account: brand header, no account menu. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[#F6F6F7] font-sans text-gray-900">
        <header class="sticky top-0 z-20 border-b border-gray-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-2">
                <a href="{{ route('guest.events') }}" class="flex items-center gap-2.5">
                    <img src="{{ asset('images/boc-logo.png') }}" alt="Bahrain Olympic Committee" class="h-10 w-auto">
                    <span class="flex flex-col">
                        <span class="font-heading text-[15px] font-extrabold">Bahrain Olympic Committee</span>
                        <span class="text-[13px] text-gray-600">Event Visa Portal</span>
                    </span>
                </a>
                <a href="{{ route('login') }}" class="ml-auto flex min-h-11 items-center rounded-[10px] px-3 text-sm font-semibold text-[#B0102A] hover:bg-gray-50">Sign in</a>
            </div>
        </header>

        <main>
            {{ $slot }}
        </main>

        @fluxScripts
    </body>
</html>
