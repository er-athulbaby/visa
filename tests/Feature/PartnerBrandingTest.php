<?php

use App\Enums\ApplicantStatus;
use App\Filament\Resources\Applicants\Pages\ViewApplicant;
use App\Livewire\ApplicantForm;
use App\Models\Applicant;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Livewire\Livewire;

$footer = ['mailto:golf@boc.bh', 'tel:+97317176629', 'tel:+97336544401',
    '© '.now('Asia/Bahrain')->year.' <a href="https://boc.bh"', '>Bahrain Olympic Committee</a>. All rights reserved.'];

it('shows the partner logos, Bapco Energies first, and the footer', function (string $route) use ($footer) {
    $this->get(route($route))->assertOk()
        ->assertSeeInOrder(['boc-logo.png', 'bapco-energies-bahrain-championship.png', 'dp-world-tour.png'], false)
        ->assertSeeInOrder($footer, false);
})->with(['login', 'register', 'guest.events']);

it('shows the footer to signed-in applicants', function () use ($footer) {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSeeInOrder($footer, false);
});

it('puts the partner logos and contact details on the invoice', function () {
    $payment = Payment::factory()->create(['paid_at' => now()]);
    $invoice = Invoice::create(['payment_id' => $payment->id, 'number' => 'X-1', 'type' => 'invoice',
        'subtotal' => 65, 'vat_amount' => 0, 'total' => 65, 'issued_at' => now()]);

    $this->view('invoices.pdf', ['invoice' => $invoice])
        ->assertSeeInOrder(['boc-logo.png', 'bapco-energies-bahrain-championship.png', 'dp-world-tour.png', 'INVOICE', 'golf@boc.bh', '<a href="https://boc.bh"', '>Bahrain Olympic Committee</a>. All rights reserved.'], false);
});

it('lists phone codes with a flag and country name instead of the short form', function () {
    Livewire::test(ApplicantForm::class, ['event' => Event::factory()->create()])
        ->assertSee('🇧🇭 +973 Bahrain')->assertDontSee('BH +973');
});

it('fills in the login email when the box is ticked, and clears it when unticked', function () {
    $user = User::factory()->create(['email' => 'team@example.com']);

    Livewire::actingAs($user)->test(ApplicantForm::class, ['event' => Event::factory()->create()])
        ->assertSee('Use my login email')
        ->set('useAccountEmail', true)->assertSet('form.email', 'team@example.com')
        ->set('useAccountEmail', false)->assertSet('form.email', null);
});

it('keeps the box ticked when editing an applicant saved with the login email', function () {
    $user = User::factory()->create(['email' => 'team@example.com']);
    $applicant = Applicant::factory()->for($user)->create(['email' => 'team@example.com']);

    Livewire::actingAs($user)->test(ApplicantForm::class, ['applicant' => $applicant])->assertSet('useAccountEmail', true);
});

it('does not offer the login email to guests', function () {
    Livewire::test(ApplicantForm::class, ['event' => Event::factory()->create()])->assertDontSee('Use my login email');
});

it('calls it the government application number', function () {
    $applicant = Applicant::factory()->status(ApplicantStatus::Submitted)->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(ViewApplicant::class, ['record' => $applicant->id])
        ->assertSee('Government application number')->assertDontSee('Gov. reference')
        ->mountAction('issueVisa')->assertMountedActionModalSee('Government application number (optional)');
});

it('signs emails off as BOC Admin & Visa Service', function () {
    $html = (string) (new ResetPassword('token'))->toMail(User::factory()->create())->render();

    expect(html_entity_decode($html))->toMatch('/Regards,<br>\s*BOC Admin & Visa Service/');
});
