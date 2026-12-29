<?php

use App\Enums\ApplicantStatus;
use App\Enums\PaymentStatus;
use App\Models\Applicant;
use App\Models\Payment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

function pendingPayment(int $minutesAgo): Payment
{
    $payment = Payment::factory()->create(['tap_charge_id' => 'chg_R1', 'created_at' => now()->subMinutes($minutesAgo)]);
    $payment->applicants()->attach(Applicant::factory()->status(ApplicantStatus::PendingPayment)->create(['event_id' => $payment->event_id]));

    return $payment;
}

it('marks captured charges paid', function () {
    Bus::fake();
    Http::fake(['api.tap.company/v2/charges/chg_R1' => Http::response(['id' => 'chg_R1', 'status' => 'CAPTURED'])]);
    $payment = pendingPayment(10);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid);
});

it('expires abandoned checkouts after the timeout', function () {
    Http::fake(['api.tap.company/v2/charges/chg_R1' => Http::response(['id' => 'chg_R1', 'status' => 'INITIATED'])]);
    $payment = pendingPayment(31);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($payment->applicants->first()->fresh()->status)->toBe(ApplicantStatus::Draft);
});

it('leaves recent pending checkouts alone', function () {
    Http::fake(['api.tap.company/v2/charges/chg_R1' => Http::response(['id' => 'chg_R1', 'status' => 'INITIATED'])]);
    $payment = pendingPayment(10);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Initiated);
});

it('never deletes applicant documents on a schedule', function () {
    $commands = collect(app(Schedule::class)->events())->pluck('command')->implode(' ');

    expect($commands)->toContain('payments:reconcile')->not->toContain('files:purge');
});

it('keeps processing after one payment fails', function () {
    Bus::fake();
    Http::fake([
        'api.tap.company/v2/charges/chg_A' => Http::response(['message' => 'down'], 500),
        'api.tap.company/v2/charges/chg_B' => Http::response(['id' => 'chg_B', 'status' => 'CAPTURED']),
    ]);
    $first = Payment::factory()->create(['tap_charge_id' => 'chg_A', 'created_at' => now()->subMinutes(10)]);
    $second = Payment::factory()->create(['tap_charge_id' => 'chg_B', 'created_at' => now()->subMinutes(10)]);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($first->fresh()->status)->toBe(PaymentStatus::Initiated)
        ->and($second->fresh()->status)->toBe(PaymentStatus::Paid);
});
