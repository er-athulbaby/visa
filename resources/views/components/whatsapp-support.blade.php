{{-- WhatsApp help on applicant pages: one number per category, set by admins in Settings. Hidden until one is set. --}}
@php
    $settings = app(\App\Services\AppSettings::class);
    $chats = array_filter([
        ['Technical support', 'Problems with the form, uploads or payment', $settings->get('whatsapp_technical'), 'Hello, I need technical support with the BOC Event Visa Portal.'],
        ['General enquiries', 'Questions about events, visas or your application', $settings->get('whatsapp_general'), 'Hello, I have a question about a BOC event visa.'],
    ], fn (array $chat) => filled($chat[2]));
@endphp
@if ($chats)
    {{-- Room at the end of the page, so the button never covers a form's submit button. --}}
    <div class="h-24" aria-hidden="true"></div>
    <details class="fixed right-4 bottom-4 z-30" x-data x-on:keydown.escape="$el.open = false" x-on:click.outside="$el.open = false">
        <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 rounded-full bg-[#075E54] px-5 text-[15px] font-bold text-white shadow-lg hover:bg-[#054C44] [&::-webkit-details-marker]:hidden">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-12.6 7.4L3 21l2.1-5.4A8.5 8.5 0 1 1 21 11.5z"></path></svg>
            WhatsApp help
        </summary>
        <div class="absolute right-0 bottom-full mb-2 flex w-72 max-w-[calc(100vw-2rem)] flex-col gap-1 rounded-2xl border border-gray-200 bg-white p-2 shadow-lg">
            @foreach ($chats as [$label, $about, $number, $message])
                <a href="https://wa.me/{{ preg_replace('/\D/', '', $number) }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener"
                   class="flex min-h-11 flex-col rounded-[10px] px-3 py-2.5 hover:bg-gray-50">
                    <span class="text-[15px] font-bold text-gray-900">{{ $label }}</span>
                    <span class="text-[13px] leading-snug text-gray-600">{{ $about }}</span>
                </a>
            @endforeach
        </div>
    </details>
@endif
