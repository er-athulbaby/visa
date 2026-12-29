{{--
    Visa terms and conditions, worded by BOC. The same for every event, so review the event name and fee when either changes.
    Must sit inside an x-data with `termsRead`: it turns true once the end of the box has been scrolled into view.
--}}
@php
    $heading = 'mt-5 font-bold text-gray-900';
    $list = 'mt-1.5 flex flex-col gap-1.5 pl-5';
@endphp
<section aria-labelledby="terms-title" class="rounded-[14px] border border-gray-200 bg-white text-sm leading-normal text-gray-700">
    <h2 id="terms-title" class="border-b border-gray-200 px-4 py-3.5 font-bold text-gray-900">Terms and Conditions</h2>
    {{-- tabindex: keyboard users can focus the box and scroll it with the arrow keys. --}}
    <div tabindex="0" role="region" aria-labelledby="terms-title" class="max-h-80 overflow-y-auto rounded-b-[14px] px-4 pb-4">
        <h3 class="{{ $heading }}">Service Description</h3>
        <p class="mt-1.5">This visa service is available to visitors planning to attend or participate in the Bahrain Championship 2027, presented by Bapco Energies, in accordance with the applicable laws, rules, and regulations of the Kingdom of Bahrain.</p>

        <h3 class="{{ $heading }}">Eligibility and Terms of Service</h3>
        <ul class="{{ $list }} list-disc">
            <li>Visa applications must be submitted by a guarantor or an authorized representative.</li>
            <li>Each applicant must submit a separate application, accompanied by all required supporting documents.</li>
            <li>Applicants must be physically located outside the Kingdom of Bahrain at the time of application submission and must remain outside the Kingdom throughout the entire application processing period until the visa is approved.</li>
            <li>If an applicant enters the Kingdom of Bahrain during the application processing period, including through a visa-on-arrival facility, the pending visa application will be rejected by the relevant authorities.</li>
            <li>All applications are subject to the approval and security clearance of the Ministry of Interior – Nationality, Passports and Residence Affairs (NPRA).</li>
        </ul>

        <h3 class="{{ $heading }}">Application Procedure</h3>
        <ol class="{{ $list }} list-decimal">
            <li>Submit the visa application through pay.boc.bh.</li>
            <li>Pay the applicable administrative processing fee.</li>
            <li>Receive confirmation of payment and the corresponding receipt.</li>
            <li>The application will be processed and submitted to the relevant authorities for approval.</li>
        </ol>

        <h3 class="{{ $heading }}">Processing Time</h3>
        <ul class="{{ $list }} list-disc">
            <li>Visa Issuance: 3–5 working days.</li>
            <li>Visa Extension: 1–3 working days.</li>
        </ul>
        <p class="mt-1.5">Processing times are indicative and may vary depending on the applicant's nationality, security clearance requirements, and the relevant authorities' procedures.</p>

        <h3 class="{{ $heading }}">Required Documents</h3>
        <p class="mt-1.5 font-semibold">Visa Issuance</p>
        <ul class="{{ $list }} list-disc">
            <li>A clear copy of the applicant's passport, with a minimum remaining validity of six (6) months.</li>
            <li>Any additional documents or information requested by the administration or relevant authorities.</li>
        </ul>
        <p class="mt-1.5">The visa issuance is subject to approval and security clearance by the Ministry of Interior – Nationality, Passports and Residence Affairs (NPRA).</p>

        <h3 class="{{ $heading }}">Visa Validity</h3>
        <ul class="{{ $list }} list-disc">
            <li>The visa permits a stay of up to 30 days, subject to the conditions specified upon approval.</li>
            <li>The visa must be used within three (3) months from the date of issuance. Otherwise, it will become invalid.</li>
        </ul>

        <h3 class="{{ $heading }}">Fees</h3>
        <p class="mt-1.5 font-semibold">Administrative Processing Fee: USD 65.00 (Non-refundable)</p>
        <p class="mt-1.5">The administrative processing fee is non-refundable under all circumstances, including application rejection, withdrawal, or failure to obtain approval from the relevant authorities.</p>

        <h3 class="{{ $heading }}">Important Notes</h3>
        <ul class="{{ $list }} list-disc">
            <li>Visitors are strictly prohibited from engaging in any form of employment or work, whether paid or unpaid, during their stay in the Kingdom of Bahrain.</li>
            <li>Visa approval is subject to the discretion of the relevant authorities.</li>
            <li>Submission of an application and payment of the administrative fee do not guarantee visa approval.</li>
            <li>Applicants are responsible for ensuring that all submitted information and supporting documents are accurate and valid.</li>
        </ul>

        <h3 class="{{ $heading }}">Important Notice – Applicants Must Remain Outside Bahrain</h3>
        <p class="mt-1.5">Applicants must remain outside the Kingdom of Bahrain from the date of application submission until the visa application has been approved.</p>
        <p class="mt-1.5">Entering Bahrain while the application is still under processing, whether through a visa-on-arrival facility or any other entry arrangement, will result in rejection of the pending visa application by the relevant authorities.</p>
        <div x-intersect.once="termsRead = true" class="h-px" aria-hidden="true"></div>
    </div>
</section>
