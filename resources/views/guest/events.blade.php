@php
    $checklist = [
        ['A passport', 'valid for at least 6 months after the event ends'],
        ['A photo or scan', 'of the passport page with your picture (JPG, PNG or PDF, up to 5 MB)'],
        ['A personal photo', 'on a white background'],
        ['An email and mobile number', ', ideally on WhatsApp'],
        ['A way to pay', 'the visa fee online'],
    ];
@endphp
<x-layouts.guest>
    <div class="mx-auto flex max-w-[1160px] flex-wrap items-start gap-8 px-4 py-10 sm:px-6 lg:py-12">
        <aside class="flex flex-[1_1_340px] flex-col gap-5">
            <div class="flex flex-col gap-3">
                <h1 class="font-heading text-[32px] leading-[1.12] font-extrabold tracking-tight sm:text-[38px]">Event visa, without an account</h1>
                <p class="text-base leading-relaxed text-gray-700">Apply for one person, pay the fee online, and get your visa by email. We'll contact you by email or WhatsApp if anything is needed.</p>
            </div>

            <section class="flex flex-col gap-3.5 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-heading text-[17px] font-extrabold">Before you start, have ready</h2>
                <ul class="flex flex-col gap-3">
                    @foreach ($checklist as [$item, $detail])
                        <li class="flex items-start gap-2.5">
                            <svg class="mt-px flex-none" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#C8102E" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"></path></svg>
                            <span class="text-[15px] leading-snug"><strong>{{ $item }}</strong>{{ str_starts_with($detail, ',') ? '' : ' ' }}{{ $detail }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>

            <p class="text-sm leading-normal text-gray-600">Applying for a team? <a href="{{ route('register') }}" class="font-bold text-[#B0102A] hover:text-[#7F0B1E]">Create an account</a> to add everyone, pay once and track every visa.</p>
        </aside>

        <div class="flex min-w-0 flex-[999_1_520px] flex-col gap-3.5">
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <h2 class="font-heading text-[22px] font-extrabold">Choose your event</h2>
                <span class="text-sm text-gray-600">Open for applications</span>
            </div>

            @forelse ($events as $event)
                <article class="flex flex-col gap-4 rounded-[18px] border border-gray-200 bg-white p-5">
                    <div class="flex flex-wrap items-center gap-4">
                        @if ($logo = $event->logoUrl())
                            <img src="{{ $logo }}" alt="{{ $event->name }} logo" class="h-[72px] w-[140px] flex-none object-contain">
                        @endif
                        <div class="flex min-w-0 flex-[1_1_240px] flex-col gap-1">
                            <h3 class="font-heading text-[21px] leading-tight font-extrabold">{{ $event->name }}</h3>
                            <span class="text-[15px] text-gray-600">{{ $event->dateRange() }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-4">
                        <dl class="flex flex-[1_1_280px] flex-wrap gap-6">
                            <div class="flex flex-col gap-0.5"><dt class="text-xs text-gray-600">Visa fee</dt><dd class="text-base font-bold">{{ $event->currency }} {{ number_format($event->visa_fee, 3) }} <span class="text-[13px] font-normal text-gray-600">/ person</span></dd></div>
                            <div class="flex flex-col gap-0.5"><dt class="text-xs text-gray-600">Apply by</dt><dd class="text-base font-bold">{{ $event->application_deadline->format('j M Y') }}</dd></div>
                            <div class="flex flex-col gap-0.5"><dt class="text-xs text-gray-600">Closes in</dt><dd class="text-base font-bold text-[#9F1239]">{{ $event->closesIn() }}</dd></div>
                        </dl>
                        <a href="{{ route('guest.apply', $event) }}" aria-label="Apply for {{ $event->name }}" class="flex min-h-12 items-center justify-center gap-2 rounded-xl bg-[#C8102E] px-6 text-base font-bold text-white hover:bg-[#B0102A]">
                            Apply
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg>
                        </a>
                    </div>
                </article>
            @empty
                <div class="rounded-[18px] border-[1.5px] border-dashed border-gray-300 p-5 text-sm leading-normal text-gray-600">No events are open for applications right now. They appear here when BOC opens applications.</div>
            @endforelse

            @if ($events->isNotEmpty())
                <div class="rounded-[18px] border-[1.5px] border-dashed border-gray-300 px-5 py-4 text-sm leading-normal text-gray-600">More events appear here when BOC opens applications for them.</div>
            @endif

            <p class="mt-2 text-[13px] leading-normal text-gray-600">Documents are stored securely and deleted {{ config('visa.file_retention_days') }} days after the event ends. Already applied? <a href="{{ route('login') }}" class="text-[#B0102A] hover:text-[#7F0B1E]">Sign in</a> or check your email for updates.</p>
        </div>
    </div>
</x-layouts.guest>
