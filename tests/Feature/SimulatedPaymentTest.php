<?php

use App\Enums\ApplicantStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Livewire\Dashboard;
use App\Models\Applicant;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\AppSettings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    Http::fake();
    Notification::fake();
    Storage::fake(config('visa.disk'));
    $this->admin = User::factory()->admin()->create();
    $this->user = User::factory()->create();
    $this->event = Event::factory()->create(['visa_fee' => 30]);
    $this->drafts = Applicant::factory()->count(2)->for($this->user)->for($this->event)->create();
});

function simulate(bool $on = true, string $mode = 'test'): void
{
    app(AppSettings::class)->save(['tap_mode' => $mode, 'tap_simulate' => $on ? '1' : ''], test()->admin);
    app(AppSettings::class)->apply();
}

function startSimulated(): Payment
{
    Livewire::actingAs(test()->user)->test(Dashboard::class)
        ->set('selected', test()->drafts->pluck('id')->all())->call('pay', test()->event->id);

    return Payment::sole();
}

it('sends the payer to the simulated checkout instead of Tap when switched on in test mode', function () {
    simulate();

    Livewire::actingAs($this->user)->test(Dashboard::class)
        ->set('selected', $this->drafts->pluck('id')->all())->call('pay', $this->event->id)
        ->assertRedirectContains('/checkout/');

    $payment = Payment::sole();
    expect($payment->tap_charge_id)->toStartWith('sim_')->and($payment->isSimulated())->toBeTrue();
    Http::assertNothingSent();
});

it('shows the simulated checkout and marks the payment paid with a TEST invoice', function () {
    simulate();
    $payment = startSimulated();
    $url = URL::temporarySignedRoute('checkout.simulate', now()->addHour(), $payment);

    $this->actingAs($this->user)->get($url)->assertOk()->assertSee('Simulated payment')->assertSee('No card is charged')->assertSee('BHD 60.000');
    $this->actingAs($this->user)->post($url, ['outcome' => 'paid'])->assertRedirectContains("/checkout/{$payment->id}/return");

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->fresh()->payment_method)->toBe('SIMULATED')
        ->and($this->drafts->first()->fresh()->status)->toBe(ApplicantStatus::Submitted)
        ->and(Invoice::sole()->number)->toBe('TEST-'.now()->year.'-00001');
    Http::assertNothingSent();
});

it('returns applicants to draft when the simulated payment fails', function () {
    simulate();
    $payment = startSimulated();

    $this->actingAs($this->user)->post(URL::temporarySignedRoute('checkout.simulate', now()->addHour(), $payment), ['outcome' => 'failed']);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($this->drafts->first()->fresh()->status)->toBe(ApplicantStatus::Draft)
        ->and(Invoice::count())->toBe(0);
});

it('never simulates in live mode, even if the switch was left on', function () {
    app(AppSettings::class)->save(['tap_mode' => 'live', 'tap_simulate' => '1', 'tap_live_secret_key' => 'sk_live_X1'], $this->admin);
    app(AppSettings::class)->apply();
    Http::swap(new \Illuminate\Http\Client\Factory); // drop the catch-all fake from beforeEach
    fakeTap();

    Livewire::actingAs($this->user)->test(Dashboard::class)
        ->set('selected', $this->drafts->pluck('id')->all())->call('pay', $this->event->id)
        ->assertRedirect('https://checkout.tap.company/pay/x');

    expect(Payment::sole()->isSimulated())->toBeFalse();
});

it('refuses the simulated checkout when the link is unsigned or simulation is off', function () {
    simulate();
    $payment = startSimulated();
    $signed = URL::temporarySignedRoute('checkout.simulate', now()->addHour(), $payment);

    $this->post(route('checkout.simulate', $payment), ['outcome' => 'paid'])->assertForbidden();

    simulate(false);
    $this->post($signed, ['outcome' => 'paid'])->assertForbidden();
    expect($payment->fresh()->status)->toBe(PaymentStatus::Initiated);
});

it('never asks Tap about simulated payments, and still expires abandoned ones', function () {
    simulate();
    $payment = startSimulated();
    $payment->forceFill(['created_at' => now()->subHours(2)])->save();

    $this->artisan('payments:reconcile')->assertSuccessful();
    $this->actingAs($this->user)->get(URL::signedRoute('checkout.return', $payment))->assertOk();

    Http::assertNothingSent();
    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed);
});

it('turns simulation off when an admin switches Tap to live', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    simulate();

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->assertSet('data.tap_simulate', true)
        ->fillForm(['mail_method' => 'default', 'tap_mode' => 'live', 'tap_live_secret_key' => 'sk_live_GOOD1234'])
        ->call('save')->assertHasNoFormErrors();

    expect(app(AppSettings::class)->simulatesPayments())->toBeFalse()
        ->and(app(AppSettings::class)->get('tap_simulate'))->toBeNull();
});

it('marks simulated payments for staff', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    simulate();
    $simulated = startSimulated();
    $real = Payment::factory()->create(['tap_charge_id' => 'chg_REAL1']);

    Livewire::actingAs($this->admin)->test(ListPayments::class)
        ->assertTableColumnStateSet('simulated', 'Simulated', $simulated)
        ->assertTableColumnStateNotSet('simulated', 'Simulated', $real);
});
