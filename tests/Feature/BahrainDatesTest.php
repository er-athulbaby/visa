<?php

use App\Enums\PaymentStatus;
use App\Livewire\Dashboard;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('closes applications at midnight in Bahrain, not in UTC', function () {
    $event = Event::factory()->create(['application_deadline' => '2027-01-20', 'start_date' => '2027-01-28', 'end_date' => '2027-02-01']);

    $this->travelTo('2027-01-20 20:59:00'); // 23:59 on the last day in Bahrain
    expect($event->isAcceptingApplications())->toBeTrue()
        ->and(Event::acceptingApplications()->count())->toBe(1)
        ->and($event->closesIn())->toBe('Today');

    $this->travelTo('2027-01-20 21:00:00'); // midnight in Bahrain
    expect($event->isAcceptingApplications())->toBeFalse()
        ->and(Event::acceptingApplications()->count())->toBe(0);
});

it('counts the days left from the Bahrain date', function () {
    $event = Event::factory()->make(['application_deadline' => '2027-01-20']);

    $this->travelTo('2027-01-18 20:59:00');
    expect($event->closesIn())->toBe('2 days');
    $this->travelTo('2027-01-18 21:00:00');
    expect($event->closesIn())->toBe('1 day');
});

it('dates and numbers invoices in Bahrain time', function () {
    Storage::fake(config('visa.disk'));
    $this->travelTo('2026-12-31 22:30:00'); // 01:30 on 1 January in Bahrain
    $user = User::factory()->create();
    $payment = Payment::create(['user_id' => $user->id, 'event_id' => Event::factory()->create()->id, 'amount' => 65,
        'currency' => 'USD', 'status' => PaymentStatus::Paid, 'paid_at' => now(), 'tap_charge_id' => 'chg_newyear']);

    $invoice = app(InvoiceService::class)->issue($payment);

    expect($invoice->number)->toBe('BOC-2027-00001')
        ->and(view('invoices.pdf', ['invoice' => $invoice->load('payment.user', 'payment.event', 'payment.applicants')])->render())
        ->toContain('<strong>01 Jan 2027</strong>')->toContain('01 Jan 2027 01:30 (Bahrain time)')->not->toContain('31 Dec 2026');

    Livewire::actingAs($user)->test(Dashboard::class)->assertSee('01 Jan 2027')->assertDontSee('31 Dec 2026');
});
