<?php

use App\Enums\ApplicantStatus;
use App\Enums\PaymentStatus;
use App\Models\Applicant;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Storage::fake(config('visa.disk'));
    RateLimiter::clear('guest-apply:127.0.0.1');
    RateLimiter::clear('guest-apply-attempts:127.0.0.1');
});

/** A guest with one applicant whose checkout was started (applicant PendingPayment, payment Initiated). */
function guestPayment(): array
{
    $guest = User::factory()->create(['password' => null]);
    $applicant = Applicant::factory()->for($guest)->for(Event::factory()->create(['visa_fee' => 30]))->create();
    $payment = Payment::create(['user_id' => $guest->id, 'event_id' => $applicant->event_id, 'amount' => 30,
        'currency' => 'BHD', 'status' => PaymentStatus::Initiated, 'tap_charge_id' => 'chg_TEST1']);
    $payment->applicants()->attach($applicant);
    $applicant->transitionTo(ApplicantStatus::PendingPayment, $guest);

    return [$payment, $applicant->fresh()];
}

it('sends Tap a signed return url', function () {
    fakeTap();
    [$payment] = guestPayment();

    app(\App\Services\TapClient::class)->createCharge($payment, $payment->user);

    Http::assertSent(fn ($request) => str_contains($request['redirect']['url'] ?? '', "/checkout/{$payment->id}/return?signature="));
});

it('shows a guest their payment result via the signed return url', function () {
    fakeTap('CAPTURED');
    [$payment] = guestPayment();

    $this->get(URL::signedRoute('checkout.return', $payment))->assertOk()
        ->assertSee('Payment received')
        ->assertSee('emailed')
        ->assertDontSee(route('dashboard'))
        ->assertDontSee('Download invoice');
});

it('accepts the signed return url with the tap_id Tap appends', function () {
    fakeTap('CAPTURED');
    [$payment] = guestPayment();

    $this->get(URL::signedRoute('checkout.return', $payment).'&tap_id=chg_TEST1')->assertOk()->assertSee('Payment received');
});

it('rejects an unsigned or tampered guest return url', function () {
    [$payment] = guestPayment();

    $this->get(route('checkout.return', $payment))->assertForbidden();
    $this->get(URL::signedRoute('checkout.return', $payment).'x')->assertForbidden();
});

it('still lets a signed-in applicant open their own unsigned return url', function () {
    $user = User::factory()->create();
    $payment = Payment::create(['user_id' => $user->id, 'event_id' => Event::factory()->create()->id, 'amount' => 30,
        'currency' => 'BHD', 'status' => PaymentStatus::Paid]);

    $this->actingAs($user)->get(route('checkout.return', $payment))->assertOk()->assertSee('Back to dashboard');
});

it('offers Try payment again to the same guest session after a failure and restarts checkout', function () {
    Http::fake([
        'api.tap.company/v2/charges' => Http::response(['id' => 'chg_TEST2', 'transaction' => ['url' => 'https://checkout.tap.company/pay/y']]),
        'api.tap.company/v2/charges/*' => Http::response(['id' => 'chg_TEST1', 'status' => 'DECLINED']),
    ]);
    [$payment, $applicant] = guestPayment();

    $this->withSession(['guest_applicant_id' => $applicant->id])->get(URL::signedRoute('checkout.return', $payment))
        ->assertSee("Payment didn't go through", false)
        ->assertSee('Try payment again')
        ->assertSee(route('guest.retry', $applicant));

    $this->withSession(['guest_applicant_id' => $applicant->id])->post(route('guest.retry', $applicant))
        ->assertRedirect('https://checkout.tap.company/pay/y');
    expect($applicant->fresh()->status)->toBe(ApplicantStatus::PendingPayment);
});

it('does not offer a retry to another browser session', function () {
    fakeTap('DECLINED');
    [$payment] = guestPayment();

    $this->get(URL::signedRoute('checkout.return', $payment))
        ->assertSee("Payment didn't go through", false)->assertDontSee('Try payment again');
});

it('refuses a retry from another session or for an applicant that is not a draft', function () {
    [, $applicant] = guestPayment();

    $this->post(route('guest.retry', $applicant))->assertForbidden();
    $this->withSession(['guest_applicant_id' => $applicant->id])->post(route('guest.retry', $applicant))->assertForbidden(); // PendingPayment
});

it('lets a guest retry when Tap was down at submit', function () {
    Http::fake(['api.tap.company/*' => Http::response([], 503)]);

    guestForm(Event::factory()->create())->call('save')
        ->assertHasErrors('payment')
        ->assertSee('The payment gateway is unavailable. Please try again in a few minutes.')
        ->assertSee('Try payment again')
        ->assertDontSee('Continue to payment');

    $applicant = Applicant::sole();
    expect($applicant->status)->toBe(ApplicantStatus::Draft)
        ->and(session('guest_applicant_id'))->toBe($applicant->id);
});

it('shows Try payment again when the guest comes back to the form in the same session', function () {
    [, $applicant] = guestPayment();
    $applicant->update(['status' => ApplicantStatus::Draft]); // e.g. Tap tab closed, reconcile reverted it

    $this->withSession(['guest_applicant_id' => $applicant->id])->get(route('guest.apply', $applicant->event))
        ->assertOk()->assertSee('Try payment again')->assertSee(route('guest.retry', $applicant))
        ->assertDontSee('Continue to payment');

    $this->flushSession();
    $this->get(route('guest.apply', $applicant->event))->assertSee('Continue to payment'); // other browser: fresh form
});

it('shows the gateway error after a failed retry from the form', function () {
    Http::fake(['api.tap.company/*' => Http::response([], 503)]);
    [, $applicant] = guestPayment();
    $applicant->update(['status' => ApplicantStatus::Draft]);
    $form = route('guest.apply', $applicant->event);

    $this->withSession(['guest_applicant_id' => $applicant->id])->from($form)
        ->post(route('guest.retry', $applicant))->assertRedirect($form);
    $this->get($form)->assertSee('The payment gateway is unavailable. Please try again in a few minutes.')->assertSee('Try payment again');
});

it('explains instead of crashing when a guest retries after the event closed', function () {
    [, $applicant] = guestPayment();
    $applicant->update(['status' => ApplicantStatus::Draft]);
    $applicant->event->update(['is_open' => false]);

    $this->withSession(['guest_applicant_id' => $applicant->id])->from('/somewhere')
        ->post(route('guest.retry', $applicant))
        ->assertRedirect('/somewhere')
        ->assertSessionHasErrors(['payment' => 'This event is no longer accepting applications.']);
});
