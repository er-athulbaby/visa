<x-layouts.guest>
    <div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6">
        <div class="flex flex-col gap-1">
            <h1 class="font-heading text-2xl font-extrabold">Apply for an event visa</h1>
            <p class="text-[15px] text-gray-600">No account needed. Choose your event, fill in one applicant's details and pay the visa fee. We'll contact you by email or WhatsApp.</p>
            <p class="text-[15px] text-gray-600">Applying for a team, or want to track your application? <a href="{{ route('register') }}" class="font-semibold text-[#B0102A] hover:text-[#7F0B1E]">Create an account</a> instead.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($events as $event)
                <article class="flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white">
                    <div class="h-1.5 bg-[#C8102E]"></div>
                    <div class="flex flex-1 flex-col gap-3.5 p-4">
                        <div class="flex items-center gap-3">
                            @if ($logo = $event->logoUrl())
                                <img src="{{ $logo }}" alt="{{ $event->name }} logo" class="h-10 w-auto max-w-24 shrink-0 object-contain">
                            @endif
                            <div class="flex flex-col gap-1">
                                <h2 class="text-lg font-bold">{{ $event->name }}</h2>
                                <p class="text-sm text-gray-600">{{ $event->start_date->format('d M Y') }} – {{ $event->end_date->format('d M Y') }}</p>
                            </div>
                        </div>
                        <dl class="grid grid-cols-2 gap-2">
                            <div class="rounded-[10px] bg-gray-50 px-3 py-2.5">
                                <dt class="text-xs text-gray-600">Visa fee</dt>
                                <dd class="mt-0.5 text-[15px] font-bold">{{ $event->currency }} {{ number_format($event->visa_fee, 3) }} <span class="text-xs font-normal text-gray-600">/ person</span></dd>
                            </div>
                            <div class="rounded-[10px] bg-gray-50 px-3 py-2.5">
                                <dt class="text-xs text-gray-600">Apply by</dt>
                                <dd class="mt-0.5 text-[15px] font-bold">{{ $event->application_deadline->format('d M Y') }}</dd>
                            </div>
                        </dl>
                        <a href="{{ route('guest.apply', $event) }}" class="mt-auto flex h-12 items-center justify-center rounded-xl bg-[#C8102E] text-base font-bold text-white hover:bg-[#B0102A]">Apply</a>
                    </div>
                </article>
            @empty
                <p class="text-[15px] text-gray-600">No events are open for applications right now.</p>
            @endforelse
        </div>
    </div>
</x-layouts.guest>
