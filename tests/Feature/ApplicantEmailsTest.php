<?php

use App\Enums\ApplicantStatus;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Applicants\Pages\ViewApplicant;
use App\Models\Applicant;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\ApplicantStatusChanged;
use App\Notifications\PaymentConfirmed;
use App\Services\InvoiceService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake(config('visa.disk')));

function statusEmail(ApplicantStatus $status, ?User $user = null): MailMessage
{
    $applicant = Applicant::factory()->for($user ?? User::factory()->create())->status($status)->create(['full_name' => 'SARA AHMED']);

    return (new ApplicantStatusChanged($applicant))->toMail($applicant->user);
}

function paymentEmail(User $user, int $applicants = 1): MailMessage
{
    $event = Event::factory()->create(['name' => 'DEMO EVENT 2027']);
    $payment = Payment::factory()->for($user)->for($event)->create(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
    $payment->applicants()->attach(Applicant::factory()->count($applicants)->for($user)->for($event)->create());

    return (new PaymentConfirmed(app(InvoiceService::class)->issue($payment)))->toMail($user);
}

it('says what happened in the subject of each status email', function (ApplicantStatus $status, string $subject) {
    expect(statusEmail($status)->subject)->toBe($subject);
})->with([
    'in review' => [ApplicantStatus::InReview, 'Your visa application is under review and in process – SARA AHMED'],
    'applied' => [ApplicantStatus::Applied, 'Your visa application is under review and in process – SARA AHMED'],
    'needs correction' => [ApplicantStatus::NeedsCorrection, 'Action needed: Please correct your visa application – SARA AHMED'],
    'visa issued' => [ApplicantStatus::VisaIssued, 'Your visa has been issued – SARA AHMED'],
    'rejected' => [ApplicantStatus::Rejected, 'Update on your visa application: Not approved – SARA AHMED'],
]);

it('sends the in-process email when staff click Issue visa', function () {
    Notification::fake();
    $user = User::factory()->create();
    $applicant = Applicant::factory()->for($user)->status(ApplicantStatus::Submitted)->create(['full_name' => 'SARA AHMED', 'email' => $user->email]);

    Livewire::actingAs(User::factory()->processor()->create())->test(ViewApplicant::class, ['record' => $applicant->id])
        ->callAction('issueVisa', data: ['gov_reference_no' => 'EV-1'])->assertHasNoActionErrors();

    Notification::assertSentToTimes($user, ApplicantStatusChanged::class, 1);
    $mail = (new ApplicantStatusChanged($applicant->fresh()))->toMail($user);
    expect($mail->subject)->toBe('Your visa application is under review and in process – SARA AHMED')
        ->and($mail->introLines[0])->toContain('is under review and in process.');
});

it('does not send the in-process email twice when an admin override sets In Review first', function () {
    Notification::fake();
    $applicant = Applicant::factory()->status(ApplicantStatus::Submitted)->create();

    $applicant->transitionTo(ApplicantStatus::InReview);
    $applicant->transitionTo(ApplicantStatus::Applied);

    Notification::assertSentToTimes($applicant->user, ApplicantStatusChanged::class, 1);
});

it('names the Administrative Processing Fee in the payment email', function (int $people, string $count) {
    $mail = paymentEmail(User::factory()->create(), $people);

    expect($mail->subject)->toBe('Payment received: Admin Fee – DEMO EVENT 2027')
        ->and(implode(' ', $mail->introLines))->toContain('Administrative Processing Fee', "for {$count}.")
        ->not->toContain('at each step');
})->with([[1, '1 visa application'], [2, '2 visa applications']]);

it('uses portal subjects for the confirm-email and reset-password emails', function () {
    $user = User::factory()->unverified()->create();
    $verify = (new VerifyEmail)->toMail($user);

    expect($verify->subject)->toBe('Confirm your email address – BOC Visa Portal')
        ->and($verify->actionUrl)->toContain('/verify-email/'.$user->id.'/')->toContain('signature=')
        ->and((new ResetPassword('token'))->toMail($user)->subject)->toBe('Reset your password – BOC Visa Portal');
});

it('sends guests to set a password, since the dashboard needs a login', function () {
    $guest = User::factory()->create(['password' => null]);

    foreach ([statusEmail(ApplicantStatus::NeedsCorrection, $guest), paymentEmail($guest)] as $mail) {
        expect($mail->actionText)->toBe('Set your password')
            ->and($mail->actionUrl)->toBe(route('password.request'))
            ->and(implode(' ', $mail->introLines))->toContain('the email address you applied with');
    }
});

it('sends account holders straight to the dashboard', function () {
    $user = User::factory()->create();

    foreach ([statusEmail(ApplicantStatus::NeedsCorrection, $user), paymentEmail($user)] as $mail) {
        expect($mail->actionUrl)->toBe(route('dashboard'))
            ->and(implode(' ', $mail->introLines))->not->toContain('password');
    }
});
