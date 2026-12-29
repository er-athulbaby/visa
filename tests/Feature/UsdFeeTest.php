<?php

use App\Enums\PaymentStatus;
use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Widgets\PaymentStats;
use App\Models\Applicant;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('shows the Administrative Processing Fee in USD on the apply pages, never "visa fee"', function () {
    $event = Event::factory()->create(['visa_fee' => 65, 'currency' => 'USD']);

    foreach ([route('guest.events'), route('guest.apply', $event)] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('Administrative Processing Fee')->assertSee('USD 65.00')->assertDontSee('USD 65.000')
            ->assertSee('Non-refundable')->assertDontSee('visa fee', false)->assertDontSee('Visa fee', false);
    }

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertSee('Administrative Processing Fee')->assertSee('USD 65.00')->assertDontSee('Visa fee', false);
});

it('charges Tap in the currency of the event', function () {
    fakeTap();
    $event = Event::factory()->create(['visa_fee' => 65, 'currency' => 'USD']);

    guestForm($event)->call('save')->assertHasNoErrors();

    Http::assertSent(fn ($r) => $r['currency'] === 'USD' && $r['amount'] == 65
        && $r['description'] === "Administrative Processing Fee - {$event->name}");
});

it('prints USD amounts with two decimals on the invoice', function () {
    $payment = Payment::factory()->for(Event::factory()->state(['currency' => 'USD', 'vat_rate' => 0]))
        ->create(['amount' => 65, 'currency' => 'USD', 'status' => PaymentStatus::Paid]);
    $payment->applicants()->attach(Applicant::factory()->create(['event_id' => $payment->event_id]));

    $html = view('invoices.pdf', ['invoice' => app(InvoiceService::class)->issue($payment)->load('payment.applicants')])->render();

    expect($html)->toContain('Administrative Processing Fee —')->toContain('USD 65.00')->not->toContain('65.000')->not->toContain('Visa fee');
});

it('lets admins choose the currency and never adds currencies together', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateEvent::class)->assertSee('Administrative Processing Fee')->fillForm([
        'name' => 'Championship', 'slug' => 'championship', 'start_date' => '2027-03-01', 'end_date' => '2027-03-10',
        'application_deadline' => '2027-02-01', 'currency' => 'USD', 'visa_fee' => 65, 'vat_rate' => 0, 'is_open' => true,
    ])->call('create')->assertHasNoFormErrors();
    expect(Event::firstWhere('slug', 'championship')->currency)->toBe('USD');
    Livewire::test(ListEvents::class)->assertSee('USD 65.00');

    Payment::factory()->create(['amount' => 65, 'currency' => 'USD', 'status' => PaymentStatus::Paid]);
    Payment::factory()->create(['amount' => 30, 'currency' => 'BHD', 'status' => PaymentStatus::Paid]);
    Livewire::test(PaymentStats::class)->assertSee('BHD 30.000 + USD 65.00');
    Livewire::test(ListPayments::class)->assertSee('USD 65.00')->assertSee('BHD 30.000')->assertDontSee('95.00');
});
