@php($link = 'font-semibold text-[#B0102A] hover:text-[#7F0B1E]')
<footer class="flex flex-col gap-1.5 border-t border-gray-200 px-6 py-5 text-center text-[13px] leading-normal text-gray-600">
    <p>For enquiries or assistance, please contact us at <a href="mailto:golf@boc.bh" class="{{ $link }}">golf@boc.bh</a>
        or call <a href="tel:+97317176629" class="{{ $link }} whitespace-nowrap">+973 17176629</a> / <a href="tel:+97336544401" class="{{ $link }} whitespace-nowrap">+973 36544401</a>.</p>
    <p>© {{ now(config('visa.timezone'))->year }} Bahrain Olympic Committee. All rights reserved. <a href="https://boc.bh" target="_blank" rel="noopener" class="{{ $link }}">boc.bh</a></p>
</footer>
