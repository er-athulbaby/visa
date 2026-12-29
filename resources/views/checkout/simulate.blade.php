@php
    $btn = 'flex h-[52px] w-full items-center justify-center rounded-xl text-base font-bold';
    $count = $payment->applicants()->count();
@endphp
<x-dynamic-component :component="auth()->check() ? 'layouts.app' : 'layouts.guest'" :title="__('Simulated payment')">
    <div class="mx-auto flex max-w-md flex-col gap-6 px-6 py-10 lg:py-16">
        <div role="note" class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-[15px] leading-normal text-amber-900">
            <strong>Simulated payment. No card is charged.</strong>
            This page stands in for Tap while the payment keys are being set up. Turn it off in Settings → Payment (Tap).
        </div>

        <div class="flex flex-col gap-1 text-center">
            <h1 class="font-heading text-[26px] font-extrabold">Pay the Administrative Processing Fee</h1>
            <p class="text-[15px] text-gray-600">{{ $payment->event->name }} · {{ $count }} {{ Str::plural('applicant', $count) }}</p>
            <p class="mt-2 text-3xl font-extrabold">{{ \App\Support\Money::format($payment->currency, $payment->amount) }}</p>
        </div>

        <form method="POST" action="{{ $action }}" class="flex flex-col gap-2.5">
            @csrf
            <button type="submit" name="outcome" value="paid" class="{{ $btn }} bg-[#C8102E] text-white hover:bg-[#B0102A]">Pay (simulate success)</button>
            <button type="submit" name="outcome" value="failed" class="{{ $btn }} border-[1.5px] border-gray-300 text-gray-900 hover:bg-gray-50">Fail (simulate a declined card)</button>
        </form>
    </div>
</x-dynamic-component>
