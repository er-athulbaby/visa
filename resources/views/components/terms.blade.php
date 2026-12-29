{{-- Visa terms and conditions, worded by BOC. The same for every event, so review the event name and fee when either changes. --}}
@php
    $heading = 'mt-4 font-bold text-gray-900';
    $list = 'mt-1.5 flex list-disc flex-col gap-1 pl-5';
@endphp
<details {{ $attributes->class('group rounded-[14px] border border-gray-200 bg-white text-sm leading-normal text-gray-700') }}>
    <summary class="flex min-h-[52px] cursor-pointer list-none items-center justify-between gap-3 px-4 font-bold text-gray-900 [&::-webkit-details-marker]:hidden">
        Terms and Conditions
        <svg class="flex-none transition-transform group-open:rotate-180" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"></path></svg>
    </summary>
    <div class="border-t border-gray-200 px-4 pb-4">
        <h3 class="{{ $heading }}">Service Description</h3>
        <p class="mt-1.5">This visa is available for visitors who are planning to attend and participate in Bahrain Championship 2027 presented by Bapco Energies, within the applicable rules and regulations of the Kingdom of Bahrain.</p>

        <h3 class="{{ $heading }}">Required Terms of Service</h3>
        <ul class="{{ $list }}">
            <li>The application must be submitted by a guarantor or authorized person</li>
            <li>Each application must be submitted separately, along with all relevant documents</li>
            <li>The applicant must be located outside the Kingdom of Bahrain to submit the application</li>
        </ul>

        <h3 class="{{ $heading }}">Procedure</h3>
        <ul class="{{ $list }}">
            <li>Apply through pay.boc.bh</li>
            <li>Pay the administrative fee(s) and receive the receipt</li>
        </ul>

        <h3 class="{{ $heading }}">Processing Time</h3>
        <ul class="{{ $list }}">
            <li>Visa Issuance: 3-5 working days</li>
            <li>Visa Extension: 1-3 working days</li>
        </ul>

        <h3 class="{{ $heading }}">Required Documents</h3>
        <p class="mt-1.5">Issuance:</p>
        <ul class="{{ $list }}">
            <li>Applicant's passport copy, valid for more than 6 months</li>
            <li>The administration has the right to request any additional necessary documents and information at any time</li>
            <li>The visa is valid for 30 days from the approval date and the security clearance from Ministry of Interior - Nationality, Passports and Residence Affairs</li>
        </ul>

        <h3 class="{{ $heading }}">Fees</h3>
        <ul class="{{ $list }}">
            <li>Administrative Processing Fee USD 65.00 (Non-refundable)</li>
        </ul>

        <h3 class="{{ $heading }}">Note</h3>
        <ul class="{{ $list }}">
            <li>Visitors are not allowed to engage in any form of work, whether paid or unpaid, during their visit</li>
            <li>Visa will be invalid if not used within three months of issuance</li>
        </ul>
    </div>
</details>
