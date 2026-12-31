<?php

namespace App\Livewire;

use App\Enums\ApplicantStatus;
use App\Http\Controllers\GuestRetryController;
use App\Models\Applicant;
use App\Models\Event;
use App\Services\ApplicantFiles;
use App\Services\GuestAccount;
use App\Services\PassportOcr;
use App\Services\PaymentService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use League\ISO3166\ISO3166;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class ApplicantForm extends Component
{
    use WithFileUploads;

    private const GUEST_SUBMISSIONS_PER_HOUR = 5;

    private const GUEST_ATTEMPTS_PER_HOUR = 20;

    private const FIELDS = [
        'full_name', 'email', 'nationality', 'date_of_birth', 'passport_number', 'issuing_country',
        'passport_issue_date', 'passport_expiry_date',
    ];

    public Event $event;

    public ?Applicant $applicant = null;

    public array $form = [];

    public $passportScan = null;

    public $photo = null;

    public ?string $ocrMessage = null;

    #[Locked]
    public ?array $ocrRaw = null;

    public ?string $mobileRegion = null;

    public ?string $mobileNumber = null;

    public ?string $whatsappRegion = null;

    public ?string $whatsappNumber = null;

    public bool $sameAsMobile = false;

    /** Signed-in applicants: contact this person on the account's own email. */
    public bool $useAccountEmail = false;

    public bool $confirmed = false;

    public bool $termsAccepted = false;

    /** Guests type their email twice: a typo would send the invoice and visa to a stranger. */
    public ?string $emailConfirmation = null;

    /** Set when a guest's application was saved but Tap was unreachable. */
    #[Locked]
    public ?int $retryApplicantId = null;

    public function mount(?Event $event = null, ?Applicant $applicant = null): void
    {
        if ($applicant?->exists) {
            Gate::authorize('update', $applicant);
            $this->applicant = $applicant;
            $this->event = $applicant->event;
            foreach (self::FIELDS as $field) {
                $value = $applicant->{$field};
                $this->form[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
            }
            $this->useAccountEmail = strcasecmp($applicant->email, auth()->user()->email) === 0;
            [$this->mobileRegion, $this->mobileNumber] = $this->splitPhone($applicant->mobile);
            [$this->whatsappRegion, $this->whatsappNumber] = $this->splitPhone($applicant->whatsapp);

            return;
        }

        abort_unless($event?->exists && $event->isAcceptingApplications(), 403, 'This event is not accepting applications.');
        $this->event = $event;
        $this->form = array_fill_keys(self::FIELDS, null);

        // A guest back on the form with an unpaid application from this browser: offer the retry, not a fresh form
        // (re-submitting would fail on the passport-unique rule).
        $pending = $this->isGuest() && session('guest_applicant_id')
            ? Applicant::where('id', session('guest_applicant_id'))->where('event_id', $event->id)->where('status', ApplicantStatus::Draft)->first()
            : null;
        if ($pending?->user->isGuest()) {
            $this->retryApplicantId = $pending->id;
            if ($error = session('errors')?->first('payment')) {
                $this->addError('payment', $error);
            }
        }
    }

    public function updatedUseAccountEmail(bool $on): void
    {
        $this->form['email'] = $on ? auth()->user()?->email : null;
    }

    public function updatedPassportScan(): void
    {
        $this->ocrRaw = null;
        $this->ocrMessage = null;
        $this->validateOnly('passportScan');
    }

    public function readPassport(): void
    {
        $this->validateOnly('passportScan');

        if (! $this->passportScan) {
            return;
        }

        $result = app(PassportOcr::class)->read($this->passportScan->getRealPath());

        if ($result === null) {
            $this->ocrMessage = "Couldn't read the passport automatically. Please fill in the details.";

            return;
        }

        $this->ocrRaw = $result;
        $this->form = array_merge($this->form, array_filter($result));
        $this->ocrMessage = 'Passport read. Please check every field.';
    }

    /** @return array{0: ?string, 1: ?string} region and national number from an E.164 string */
    private function splitPhone(?string $e164): array
    {
        try {
            $number = PhoneNumberUtil::getInstance()->parse((string) $e164);
            $region = PhoneNumberUtil::getInstance()->getRegionCodeForNumber($number);

            return [$region, PhoneNumberUtil::getInstance()->getNationalSignificantNumber($number)];
        } catch (NumberParseException) {
            return [null, null];
        }
    }

    private function toE164(?string $region, ?string $number): ?string
    {
        if (! $region || ! $number) {
            return null;
        }
        try {
            $util = PhoneNumberUtil::getInstance();
            $parsed = $util->parse($number, $region);

            return $util->isValidNumberForRegion($parsed, $region) ? $util->format($parsed, PhoneNumberFormat::E164) : null;
        } catch (NumberParseException) {
            return null;
        }
    }

    private function phoneRule(string $regionProp, string $label): \Closure
    {
        return function ($attribute, $value, $fail) use ($regionProp, $label) {
            if ($this->toE164($this->{$regionProp}, $value) === null) {
                $fail("Enter a valid {$label} number for the selected country.");
            }
        };
    }

    protected function rules(): array
    {
        $countries = array_column((new ISO3166)->all(), 'alpha3');
        $editing = $this->applicant !== null;

        return [
            'form.full_name' => ['required', 'string', 'max:255'],
            'form.email' => ['required', 'email', 'max:255'],
            'form.nationality' => ['required', Rule::in($countries)],
            'form.issuing_country' => ['required', Rule::in($countries)],
            'form.date_of_birth' => ['required', 'date', 'before:today'],
            'form.passport_number' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/',
                Rule::unique('applicants', 'passport_number')->where('event_id', $this->event->id)->ignore($this->applicant?->id)],
            'form.passport_issue_date' => ['nullable', 'date', 'before_or_equal:today'],
            'form.passport_expiry_date' => ['required', 'date', ...(($this->form['passport_issue_date'] ?? null) ? ['after:form.passport_issue_date'] : []),
                'after_or_equal:'.$this->event->minimumPassportExpiry()->toDateString()],
            'mobileNumber' => ['required', $this->phoneRule('mobileRegion', 'mobile')],
            'whatsappNumber' => $this->sameAsMobile ? [] : ['required', $this->phoneRule('whatsappRegion', 'WhatsApp')],
            'confirmed' => ['accepted'],
            'termsAccepted' => ['accepted'],
            'emailConfirmation' => $this->isGuest() ? ['required', 'same:form.email'] : [],
            'passportScan' => [$editing ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'photo' => [$editing ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }

    protected function messages(): array
    {
        return [
            'form.passport_expiry_date.after_or_equal' => 'The passport must be valid for at least 6 months after the event ends.',
            'form.passport_number.unique' => 'This passport is already registered for this event.',
            'confirmed.accepted' => 'Please confirm the details are correct.',
            'termsAccepted.accepted' => 'Please accept the Terms and Conditions.',
            'emailConfirmation.required' => 'Please type the email address again.',
            'emailConfirmation.same' => 'The two email addresses do not match.',
            'mobileNumber.required' => 'Enter a valid mobile number for the selected country.',
            'whatsappNumber.required' => 'Enter a valid WhatsApp number for the selected country.',
        ];
    }

    public function save()
    {
        if ($this->applicant) {
            $this->applicant = $this->applicant->fresh();
            Gate::authorize('update', $this->applicant);
        } else {
            abort_unless($this->event->fresh()->isAcceptingApplications(), 403);
        }

        $limiter = 'guest-apply:'.request()->ip();
        $attempts = 'guest-apply-attempts:'.request()->ip(); // every try counts: stops probing which emails/passports exist
        if ($this->isGuest()) {
            if (RateLimiter::tooManyAttempts($limiter, self::GUEST_SUBMISSIONS_PER_HOUR)
                || RateLimiter::tooManyAttempts($attempts, self::GUEST_ATTEMPTS_PER_HOUR)) {
                $this->resetErrorBag();
                $this->addError('guest', 'Too many applications from this network. Please try again later.');

                return null;
            }
            RateLimiter::hit($attempts, 3600);
        }

        $this->form['passport_number'] = strtoupper(trim((string) ($this->form['passport_number'] ?? '')));
        $this->form['passport_issue_date'] = ($this->form['passport_issue_date'] ?? null) ?: null; // a cleared date input sends ''
        $this->validate();

        $owner = $this->isGuest()
            ? app(GuestAccount::class)->forEmail($this->form['email'], $this->form['full_name'])
            : auth()->user();

        if (! $owner) {
            $this->addError('form.email', 'This email already has an account. Please sign in to apply.');

            return null;
        }

        $data = array_intersect_key($this->form, array_flip(self::FIELDS));
        $data['mobile'] = $this->toE164($this->mobileRegion, $this->mobileNumber);
        $data['whatsapp'] = $this->sameAsMobile ? $data['mobile'] : $this->toE164($this->whatsappRegion, $this->whatsappNumber);
        $old = [];

        if ($this->passportScan) {
            $old[] = $this->applicant?->passport_scan_path;
            $data['passport_scan_path'] = ApplicantFiles::store($this->passportScan);
        }
        if ($this->photo) {
            $old[] = $this->applicant?->photo_path;
            $data['photo_path'] = ApplicantFiles::store($this->photo);
        }
        if ($this->ocrRaw) {
            $data['ocr_raw'] = $this->ocrRaw;
        }

        if ($this->applicant) {
            $this->applicant->update($data);
            if ($this->applicant->status === ApplicantStatus::NeedsCorrection) {
                $this->applicant->transitionTo(ApplicantStatus::Submitted, auth()->user(), 'Corrected by applicant');
            }
        } else {
            $created = $owner->applicants()->create($data + ['event_id' => $this->event->id]);
        }

        Storage::disk(config('visa.disk'))->delete(array_filter($old));

        if ($this->isGuest()) {
            RateLimiter::hit($limiter, 3600);
            session(['guest_applicant_id' => $created->id]);

            try {
                return $this->redirect(app(PaymentService::class)->start($owner, $this->event, collect([$created->refresh()])));
            } catch (RequestException|ConnectionException $e) {
                report($e);
                $this->retryApplicantId = $created->id; // saved as a draft: offer "Try payment again", not a re-submit
                $this->addError('payment', GuestRetryController::GATEWAY_DOWN);

                return null;
            }
        }

        return $this->redirectRoute('dashboard');
    }

    /** Applying without an account (see the guest.apply route). */
    public function isGuest(): bool
    {
        return ! auth()->check();
    }

    private function phoneCodes(): array
    {
        static $codes = null;

        return $codes ??= (function () {
            $util = PhoneNumberUtil::getInstance();
            $regions = array_filter($util->getSupportedRegions(), fn ($r) => strlen($r) === 2);
            // The two regional-indicator characters for a code, e.g. BH, make its flag.
            $flag = fn (string $r) => mb_chr(0x1F1E6 + ord($r[0]) - 65).mb_chr(0x1F1E6 + ord($r[1]) - 65);
            $names = array_combine($regions, array_map(fn ($r) => \Locale::getDisplayRegion("-{$r}", 'en'), $regions));
            asort($names);

            return array_map(fn ($r, $name) => ['region' => $r, 'label' => $flag($r).' +'.$util->getCountryCodeForRegion($r).' '.$name],
                array_keys($names), $names);
        })();
    }

    public function render()
    {
        return view('livewire.applicant-form', [
            'countries' => (new ISO3166)->all(),
            'phoneCodes' => $this->phoneCodes(),
            'guest' => $this->isGuest(),
        ])->layout($this->isGuest() ? 'components.layouts.guest' : 'components.layouts.app');
    }
}
