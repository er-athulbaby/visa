{{-- From lg up the partner logos sit past the form's right edge, so all three stay on one line. --}}
<div class="flex flex-wrap items-center gap-x-3 gap-y-3 px-6 pt-6 lg:-mr-44 lg:flex-nowrap">
    <img src="{{ asset('images/boc-logo.png') }}" alt="Bahrain Olympic Committee" class="h-24 w-auto">
    <div class="flex flex-col gap-0.5">
        <span class="font-heading text-[15px] font-extrabold lg:whitespace-nowrap">Bahrain Olympic Committee</span>
        <span class="text-[13px] text-gray-600">Event Visa Portal</span>
    </div>
    <x-partner-logos class="lg:ml-3 lg:w-auto lg:shrink-0 lg:border-0 lg:pt-0" />
</div>
