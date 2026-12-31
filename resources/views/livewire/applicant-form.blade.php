@php
    $correcting = $applicant?->status === \App\Enums\ApplicantStatus::NeedsCorrection;
    $input = 'h-12 w-full min-w-0 rounded-[10px] border border-gray-300 bg-white px-3 text-base text-gray-900';
    $label = 'text-sm font-semibold text-gray-900';
    $card = 'flex flex-col gap-3.5 rounded-2xl border border-gray-200 bg-white p-4';
    $badge = 'flex size-[26px] items-center justify-center rounded-full bg-[#C8102E] text-[13px] font-bold text-white';
    $err = 'text-sm text-red-600';
@endphp

<div class="font-sans text-gray-900">
    <header class="mx-auto flex max-w-2xl items-center gap-1 px-2 pt-4">
        <a href="{{ $guest ? route('guest.events') : route('dashboard') }}" wire:navigate aria-label="{{ $guest ? 'Back to events' : 'Back to dashboard' }}" class="flex size-11 items-center justify-center text-gray-900">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"></path></svg>
        </a>
        @if ($logo = $event->logoUrl())
            <img src="{{ $logo }}" alt="{{ $event->name }} logo" class="mr-2 h-8 w-auto max-w-20 shrink-0 object-contain">
        @endif
        <div class="flex flex-col">
            <h1 class="font-heading text-base font-extrabold">{{ $correcting ? 'Fix application' : ($applicant ? 'Edit applicant' : 'Add applicant') }}</h1>
            <span class="text-xs text-gray-600">{{ $event->name }}</span>
        </div>
    </header>

    <div class="mx-auto max-w-2xl px-4 pt-5 pb-8">
        @if ($guest)
            <p class="mb-5 rounded-2xl border border-gray-200 bg-white p-4 text-[15px] leading-normal text-gray-700">
                No account needed. We'll contact you by email or WhatsApp. Want to track your application?
                <a href="{{ route('register') }}" class="font-semibold text-[#B0102A] hover:text-[#7F0B1E]">Create an account</a> instead.
            </p>
        @endif

        @if ($correcting && $applicant->correction_note)
            <section class="mb-5 flex flex-col gap-2.5 rounded-2xl border border-amber-200 bg-amber-50 p-4" role="alert">
                <div class="flex items-center gap-2.5">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#92400E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l9.5 16.5h-19z"></path><path d="M12 10v4M12 17h.01"></path></svg>
                    <h2 class="text-base font-bold text-amber-900">Our team asked for a correction</h2>
                </div>
                <p class="text-[15px] leading-normal text-amber-900"><strong>Correction requested:</strong> {{ $applicant->correction_note }}</p>
                <span class="text-xs text-amber-800">No extra payment needed</span>
            </section>
        @endif

        @if ($retryApplicantId)
            <form method="POST" action="{{ route('guest.retry', $retryApplicantId) }}" class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4">
                @csrf
                @error('payment') <p class="{{ $err }}" role="alert">{{ $message }}</p> @enderror
                <p class="text-[15px] leading-normal text-gray-700">Your application is saved and you haven't been charged.</p>
                <button type="submit" class="h-[52px] rounded-xl bg-[#C8102E] text-base font-bold text-white hover:bg-[#B0102A]">Try payment again</button>
            </form>
        @else
        <form wire:submit="save" class="flex flex-col gap-5">
            <p class="text-sm text-gray-600">Fields marked <span class="font-semibold text-red-600">*</span> are mandatory.</p>
            <section class="{{ $card }}">
                <div class="flex items-center gap-2.5">
                    <span class="{{ $badge }}">1</span>
                    <h2 class="text-base font-bold">Passport bio page</h2>
                </div>
                <x-file-upload id="passportScan" :required="! $applicant" wire:model="passportScan" accept=".jpg,.jpeg,.png,.pdf" :file="$passportScan" label="Passport bio page (JPG, PNG or PDF, max 5 MB)" hint="Tap to choose a photo or scan of the passport page with your picture" />
                @if ($passportScan)
                    <button type="button" wire:click="readPassport" wire:loading.attr="disabled" wire:target="readPassport" class="flex h-12 items-center justify-center gap-2 rounded-xl border-[1.5px] border-[#C8102E] bg-white text-[15px] font-bold text-[#9F1239]">
                        Read details from passport
                    </button>
                @endif
                <div wire:loading wire:target="passportScan,readPassport" class="text-sm text-gray-500">Reading passport…</div>
                @if ($ocrMessage)
                    <div role="status" class="flex items-start gap-2.5 rounded-[10px] border px-3 py-2.5 text-sm leading-snug {{ $ocrRaw ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-gray-200 bg-gray-50 text-gray-700' }}">
                        @if ($ocrRaw)
                            <svg class="mt-px flex-none" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"></path></svg>
                        @endif
                        <span>{{ $ocrMessage }}</span>
                    </div>
                @endif
                @error('passportScan') <p class="{{ $err }}">{{ $message }}</p> @enderror
            </section>

            <section class="{{ $card }}">
                <div class="flex items-center gap-2.5">
                    <span class="{{ $badge }}">2</span>
                    <h2 class="text-base font-bold">Check details</h2>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="{{ $label }}" for="full_name">Full name <span class="font-medium text-gray-600">(as in passport)</span> <x-required /></label>
                    <input id="full_name" aria-required="true" type="text" wire:model="form.full_name" class="{{ $input }}">
                    @error('form.full_name') <p class="{{ $err }}">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @foreach (['nationality' => 'Nationality', 'issuing_country' => 'Country of issue'] as $field => $text)
                        <div class="flex flex-col gap-1.5">
                            <label class="{{ $label }}" for="{{ $field }}">{{ $text }} <x-required /></label>
                            <select id="{{ $field }}" aria-required="true" wire:model="form.{{ $field }}" class="{{ $input }}">
                                <option value="">Select…</option>
                                @foreach ($countries as $c)
                                    <option value="{{ $c['alpha3'] }}">{{ $c['name'] }}</option>
                                @endforeach
                            </select>
                            @error("form.$field") <p class="{{ $err }}">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    <div class="flex flex-col gap-1.5">
                        <label class="{{ $label }}" for="date_of_birth">Date of birth <x-required /></label>
                        <input id="date_of_birth" aria-required="true" type="date" wire:model="form.date_of_birth" class="{{ $input }}">
                        @error('form.date_of_birth') <p class="{{ $err }}">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="{{ $label }}" for="passport_number">Passport number <x-required /></label>
                        <input id="passport_number" aria-required="true" type="text" wire:model="form.passport_number" class="{{ $input }}">
                        @error('form.passport_number') <p class="{{ $err }}">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="{{ $label }}" for="passport_issue_date">Date of issue <span class="font-medium text-gray-600">(optional)</span></label>
                        <input id="passport_issue_date" type="date" wire:model="form.passport_issue_date" class="{{ $input }}">
                        @error('form.passport_issue_date') <p class="{{ $err }}">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="{{ $label }}" for="passport_expiry_date">Date of expiry <x-required /></label>
                        <input id="passport_expiry_date" aria-required="true" type="date" wire:model="form.passport_expiry_date" class="{{ $input }}">
                        <span class="text-xs text-gray-600">Valid 6+ months after the event</span>
                        @error('form.passport_expiry_date') <p class="{{ $err }}">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="{{ $card }}">
                <div class="flex items-center gap-2.5">
                    <span class="{{ $badge }}">3</span>
                    <h2 class="text-base font-bold">Contact</h2>
                </div>

                @unless ($guest)
                    <label class="flex min-h-11 items-center gap-2.5 text-sm text-gray-700">
                        <input type="checkbox" wire:model.live="useAccountEmail" class="size-5 flex-none accent-[#C8102E]">
                        <span class="min-w-0 break-words">Use my login email ({{ auth()->user()->email }})</span>
                    </label>
                @endunless

                <div class="flex flex-col gap-1.5">
                    <label class="{{ $label }}" for="email">Email <x-required /></label>
                    <input id="email" aria-required="true" type="email" wire:model="form.email" placeholder="applicant@example.com" @readonly($useAccountEmail) class="{{ $input }} read-only:bg-gray-50 read-only:text-gray-600">
                    @error('form.email')
                        <p class="{{ $err }}">{{ $message }}
                            @if ($guest && str_contains($message, 'sign in')) <a href="{{ route('login') }}" class="font-semibold underline">Sign in</a> @endif
                        </p>
                    @enderror
                </div>

                @if ($guest)
                    <div class="flex flex-col gap-1.5">
                        <label class="{{ $label }}" for="emailConfirmation">Confirm email <x-required /></label>
                        <input id="emailConfirmation" aria-required="true" type="email" wire:model="emailConfirmation" autocomplete="off" placeholder="Type the email again" class="{{ $input }}">
                        @error('emailConfirmation') <p class="{{ $err }}">{{ $message }}</p> @enderror
                    </div>
                @endif

                @foreach (['mobile' => 'Mobile', 'whatsapp' => 'WhatsApp'] as $key => $text)
                    @continue($key === 'whatsapp' && $sameAsMobile)
                    <fieldset class="flex flex-col gap-1.5">
                        <legend class="mb-1.5 {{ $label }}">{{ $text }} <x-required /></legend>
                        <div class="flex gap-2">
                            <label for="{{ $key }}Region" class="sr-only">{{ $text }} country code</label>
                            <select id="{{ $key }}Region" aria-required="true" wire:model="{{ $key }}Region" class="{{ $input }} font-flags !w-[136px] flex-none text-ellipsis !px-2 sm:!w-[230px]">
                                <option value="">Select</option>
                                @foreach ($phoneCodes as $code)
                                    <option value="{{ $code['region'] }}">{{ $code['label'] }}</option>
                                @endforeach
                            </select>
                            <label for="{{ $key }}Number" class="sr-only">{{ $text }} number</label>
                            <input id="{{ $key }}Number" aria-required="true" type="tel" inputmode="tel" wire:model="{{ $key }}Number" @error("{$key}Number") aria-invalid="true" aria-describedby="{{ $key }}Number-error" @enderror class="{{ $input }} flex-1">
                        </div>
                        @error("{$key}Number") <p id="{{ $key }}Number-error" class="{{ $err }}">{{ $message }}</p> @enderror
                    </fieldset>

                    @if ($key === 'mobile')
                        {{-- Between Mobile and WhatsApp: ticking it hides the WhatsApp fields below. --}}
                        <label class="-mt-1 flex min-h-11 items-center gap-2.5 text-sm text-gray-700">
                            <input type="checkbox" wire:model.live="sameAsMobile" class="size-5 accent-[#C8102E]">
                            WhatsApp is the same as mobile
                        </label>
                    @endif
                @endforeach
            </section>

            <section class="{{ $card }}">
                <div class="flex items-center gap-2.5">
                    <span class="{{ $badge }}">4</span>
                    <h2 class="text-base font-bold">Personal photo</h2>
                </div>
                <div class="flex items-center gap-3.5">
                    <div class="flex h-[108px] w-[84px] flex-none items-center justify-center rounded-[10px] border-[1.5px] border-dashed border-gray-400">
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#6B7280" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"></circle><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"></path></svg>
                    </div>
                    <ul class="list-disc space-y-1 pl-[18px] text-[13px] leading-snug text-gray-700">
                        <li>Plain white background</li>
                        <li>Face centred, looking straight ahead</li>
                        <li>No glasses or hat</li>
                        <li>JPG or PNG, max 5 MB</li>
                    </ul>
                </div>
                <x-file-upload id="photo" :required="! $applicant" wire:model="photo" accept=".jpg,.jpeg,.png" :file="$photo" label="Personal photo (white background, JPG or PNG)" hint="Tap to choose a photo" />
                @error('photo') <p class="{{ $err }}">{{ $message }}</p> @enderror
            </section>

            <div>
                <label class="flex cursor-pointer items-start gap-3 rounded-[14px] border border-gray-200 bg-white px-4 py-3.5 text-sm leading-normal text-gray-700">
                    <input type="checkbox" wire:model="confirmed" aria-required="true" @error('confirmed') aria-invalid="true" aria-describedby="confirmed-error" @enderror class="mt-px size-[22px] flex-none accent-[#C8102E]">
                    <span>I confirm the details above match the passport and are correct. I understand wrong details can delay or cancel the visa. <x-required /></span>
                </label>
                @error('confirmed') <p id="confirmed-error" class="mt-1 {{ $err }}">{{ $message }}</p> @enderror
            </div>

            {{-- The box can only be ticked after scrolling through the terms. --}}
            <div x-data="{ termsRead: false }" class="flex flex-col gap-3">
                <x-terms />
                <div>
                    <label class="flex items-start gap-3 rounded-[14px] border border-gray-200 bg-white px-4 py-3.5 text-sm leading-normal text-gray-700" :class="termsRead ? 'cursor-pointer' : 'cursor-not-allowed'">
                        <input type="checkbox" wire:model="termsAccepted" aria-required="true" x-bind:disabled="! termsRead" aria-describedby="terms-hint terms-error" @error('termsAccepted') aria-invalid="true" @enderror class="mt-px size-[22px] flex-none accent-[#C8102E] disabled:cursor-not-allowed disabled:opacity-50">
                        <span>I have read and agree to the Terms and Conditions. <x-required />
                            <span id="terms-hint" x-show="! termsRead" class="block text-[13px] text-gray-600">Scroll to the end of the terms to tick this box.</span>
                        </span>
                    </label>
                    @error('termsAccepted') <p id="terms-error" class="mt-1 {{ $err }}">{{ $message }}</p> @enderror
                </div>
            </div>

            <p class="text-[13px] leading-normal text-gray-600">Your passport and other documents will be deleted within 30 days after the event ends.</p>

            @error('guest') <p class="{{ $err }}" role="alert">{{ $message }}</p> @enderror
            <button type="submit" wire:loading.attr="disabled" class="h-[52px] rounded-xl bg-[#C8102E] text-base font-bold text-white hover:bg-[#B0102A] disabled:opacity-60">
                {{ $correcting ? 'Resubmit application' : ($guest ? 'Continue to payment' : 'Save applicant') }}
            </button>
            @if ($guest)
                <p class="text-center text-[13px] leading-normal text-gray-600">You'll pay the Administrative Processing Fee of {{ \App\Support\Money::format($event->currency, $event->visa_fee) }} (Non-refundable) on the next page. The receipt and invoice are emailed to you.</p>
            @elseif (! $correcting)
                <p class="text-center text-[13px] leading-normal text-gray-600">Saved applicants stay in draft until you pay the Administrative Processing Fee from your dashboard.</p>
            @endif
        </form>
        @endif
    </div>
</div>
