{{-- Portal pages for people applying without an account: brand header, no account menu. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[#F6F6F7] font-sans text-gray-900">
        <div class="h-1.5 bg-[#C8102E]"></div>
        <header class="border-b border-gray-200 bg-white">
            <div class="mx-auto flex max-w-[1160px] flex-wrap items-center gap-3 px-4 py-3 sm:px-6">
                <a href="{{ route('guest.events') }}" class="flex min-w-0 flex-1 items-center gap-3 lg:flex-none">
                    <img src="{{ asset('images/boc-logo.png') }}" alt="Bahrain Olympic Committee" class="h-[72px] w-auto flex-none">
                    <span class="flex flex-col">
                        <span class="font-heading text-[15px] font-extrabold">Bahrain Olympic Committee</span>
                        <span class="text-[13px] text-gray-600">Event Visa Portal</span>
                    </span>
                </a>
                <x-partner-logos class="order-last lg:order-none lg:mx-auto lg:w-auto lg:border-0 lg:pt-0" />
                <nav aria-label="Account" class="flex flex-none gap-2">
                    {{-- Hidden on phones to keep one line: the apply pages link to it in their text. --}}
                    <a href="{{ route('register') }}" class="hidden min-h-11 items-center px-3.5 text-sm font-semibold text-[#B0102A] hover:text-[#7F0B1E] sm:flex">Create an account</a>
                    <a href="{{ route('login') }}" class="flex min-h-11 items-center rounded-[10px] bg-gray-900 px-4 text-sm font-semibold text-white hover:bg-gray-800">Sign in</a>
                </nav>
            </div>
        </header>

        <main>
            {{ $slot }}
        </main>

        <x-site-footer />

        <x-whatsapp-support />

        @fluxScripts
    </body>
</html>
