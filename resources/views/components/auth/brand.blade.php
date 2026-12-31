@props(['name' => true])
{{-- From md up the partner logos sit past the form's right edge, so all three stay on one line. --}}
<div @class(['flex flex-wrap items-center gap-x-3 gap-y-4 px-6 pt-6', 'md:-mr-44 md:flex-nowrap' => $name])>
    <img src="{{ asset('images/boc-logo.png') }}" alt="Bahrain Olympic Committee" class="h-24 w-auto">
    @if ($name)
        <div class="flex flex-col gap-0.5">
            <span class="font-heading text-[15px] font-extrabold">Bahrain Olympic Committee</span>
            <span class="text-[13px] text-gray-600">Event Visa Portal</span>
        </div>
    @endif
    <x-partner-logos class="md:ml-3" />
</div>
