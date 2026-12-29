<?php

use App\Enums\ApplicantStatus;
use App\Enums\PaymentStatus;
use App\Models\Applicant;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\NewSubmission;
use App\Services\AppSettings;
use App\Services\PaymentService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('visa.disk'));
    $this->admin = User::factory()->admin()->create(['email' => 'ada@boc.test']);
    $this->event = Event::factory()->create(['name' => 'Gulf Games', 'visa_fee' => 65, 'currency' => 'USD']);
});

/** A payment waiting for Tap, covering one applicant per name. */
function unpaidSubmission(array $names, string $charge = 'chg_1'): Payment
{
    $user = User::factory()->create();
    $payment = Payment::create(['user_id' => $user->id, 'event_id' => test()->event->id, 'amount' => 65 * count($names),
        'currency' => 'USD', 'status' => PaymentStatus::Initiated]);
    $payment->update(['tap_charge_id' => $charge]);
    foreach ($names as $name) {
        $payment->applicants()->attach(Applicant::factory()->for($user)->for(test()->event)
            ->status(ApplicantStatus::PendingPayment)->create(['full_name' => $name]));
    }

    return $payment;
}

function paySubmission(Payment $payment): void
{
    app(PaymentService::class)->markPaid($payment, ['status' => 'CAPTURED']);
}

function submissionMailedTo(): array
{
    $to = [];
    Notification::assertSentTo(new AnonymousNotifiable, NewSubmission::class, function ($n, $channels, $notifiable) use (&$to) {
        $to[] = $notifiable->routes['mail'];

        return true;
    });

    return $to;
}

it('rings the bell and emails every active admin once when an application is paid', function () {
    Notification::fake();
    $second = User::factory()->admin()->create(['email' => 'second@boc.test']);
    $others = [User::factory()->admin()->create(['is_active' => false]), User::factory()->finance()->create()];

    $payment = unpaidSubmission(['Sara Ahmed', 'Omar Ali']);
    paySubmission($payment);
    paySubmission($payment); // the webhook and the return page both report it

    Notification::assertSentToTimes($this->admin, NewSubmission::class, 1);
    Notification::assertSentToTimes($second, NewSubmission::class, 1);
    Notification::assertNotSentTo($others, NewSubmission::class);
    expect(submissionMailedTo())->toEqualCanonicalizing(['ada@boc.test', 'second@boc.test']);
});

it('emails the addresses saved in Settings instead of the admins', function () {
    Notification::fake();
    app(AppSettings::class)->save(['submission_emails' => 'visa@boc.bh,events@boc.bh'], $this->admin);

    paySubmission(unpaidSubmission(['Sara Ahmed']));

    expect(submissionMailedTo())->toEqualCanonicalizing(['visa@boc.bh', 'events@boc.bh']);
    Notification::assertSentTo($this->admin, NewSubmission::class); // the bell still rings
});

it('stays quiet until the payment succeeds', function () {
    Notification::fake();
    app(PaymentService::class)->markFailed(unpaidSubmission(['Sara Ahmed']), ['status' => 'FAILED']);

    Notification::assertNothingSent();
});

it('does not report applicants the payment did not submit', function () {
    Notification::fake();
    $payment = unpaidSubmission(['Sara Ahmed']);
    $payment->applicants->first()->forceFill(['status' => ApplicantStatus::Rejected])->save();
    paySubmission($payment);

    Notification::assertNotSentTo($this->admin, NewSubmission::class);
});

it('writes the bell entry for the panel, with the name escaped', function () {
    paySubmission(unpaidSubmission(['Sara <a href="https://evil.test">Ahmed</a>']));

    $data = $this->admin->notifications()->sole()->data;
    expect($data['format'])->toBe('filament')
        ->and($data['title'])->toContain('Sara &lt;a')->not->toContain('<a')
        ->and($data['actions'][0]['url'])->toContain('/admin/applicants/'.Applicant::sole()->id);
});

it('emails the details with a link, but no passport number, and no links typed into a name', function () {
    $payment = unpaidSubmission(['Sara [Ahmed](https://evil.test)', 'Omar Ali']);
    $html = (string) (new NewSubmission($payment, $payment->applicants))->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('Omar Ali')->toContain('Gulf Games')->toContain('USD 130.00')
        ->toContain($payment->applicants[1]->email)->toContain('/admin/applicants')
        ->not->toContain('href="https://evil.test')
        ->not->toContain($payment->applicants[1]->passport_number);
});

it('marks simulated payments as a test', function () {
    $payment = unpaidSubmission(['Sara Ahmed'], 'sim_1');

    expect((new NewSubmission($payment, $payment->applicants))->toMail(new AnonymousNotifiable)->subject)->toStartWith('[TEST] ');
});
