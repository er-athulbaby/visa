<?php

use App\Enums\ApplicantStatus;
use App\Models\Applicant;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake(config('visa.disk'));
    RateLimiter::clear('guest-apply:127.0.0.1');
    RateLimiter::clear('guest-apply-attempts:127.0.0.1');
});

it('lists open events publicly with an Apply button', function () {
    $open = Event::factory()->create();
    $closed = Event::factory()->create(['is_open' => false]);

    $this->get(route('guest.events'))->assertOk()
        ->assertSee($open->name)->assertDontSee($closed->name)
        ->assertSee(route('guest.apply', $open));
});

it('links to the guest flow from login and register', function () {
    $this->get(route('login'))->assertSee('Apply without an account')->assertSee(route('guest.events'));
    $this->get(route('register'))->assertSee('Apply without an account')->assertSee(route('guest.events'));
});

it('sends a signed-in applicant to their dashboard instead of the guest flow', function () {
    $event = Event::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('guest.apply', $event))->assertRedirect(route('dashboard'));
    $this->actingAs(User::factory()->create())->get(route('guest.events'))->assertRedirect(route('dashboard'));
});

it('creates a guest, a draft applicant and sends them to Tap', function () {
    fakeTap();
    $event = Event::factory()->create(['visa_fee' => 30]);

    guestForm($event)->call('save')->assertHasNoErrors()->assertRedirect('https://checkout.tap.company/pay/x');

    $user = User::sole();
    $applicant = $user->applicants()->sole();
    expect($user->isGuest())->toBeTrue()
        ->and($user->email)->toBe('anna@example.com')
        ->and($applicant->status)->toBe(ApplicantStatus::PendingPayment)
        ->and(session('guest_applicant_id'))->toBe($applicant->id);
});

it('requires the email to be typed twice identically', function () {
    guestForm(Event::factory()->create())->set('emailConfirmation', 'other@example.com')
        ->call('save')->assertHasErrors('emailConfirmation');

    expect(Applicant::count())->toBe(0);
});

it('asks to sign in when the email already has an account', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    guestForm(Event::factory()->create(), email: 'taken@example.com')->call('save')
        ->assertHasErrors(['form.email'])
        ->assertSee('This email already has an account. Please sign in to apply.');

    expect(Applicant::count())->toBe(0);
});

it('limits guest submissions to 5 per hour per IP', function () {
    Http::fake(['api.tap.company/v2/charges' => fn () => Http::response(['id' => 'chg_'.Str::random(10), 'transaction' => ['url' => 'https://checkout.tap.company/pay/x']])]);
    $event = Event::factory()->create();

    foreach (range(1, 5) as $i) {
        guestForm($event, email: "g{$i}@example.com", passport: "P{$i}")->call('save')->assertHasNoErrors();
    }

    guestForm($event, email: 'g6@example.com', passport: 'P6')->call('save')
        ->assertSee('Too many applications from this network. Please try again later.');

    expect(Applicant::count())->toBe(5);
});

it('shows the guest note, the email confirmation and the event logo on the guest form', function () {
    $event = Event::factory()->create(['logo_path' => 'event-logos/x.png']);

    $this->get(route('guest.apply', $event))->assertOk()
        ->assertSee("No account needed. We'll contact you by email or WhatsApp.", false)
        ->assertSee('Confirm email')
        ->assertSee('event-logos/x.png')
        ->assertSee(route('register'));
});

it('does not ask signed-in applicants to confirm their email', function () {
    $this->actingAs(User::factory()->create())->get(route('applicants.create', Event::factory()->create()))
        ->assertOk()->assertDontSee('Confirm email')->assertDontSee('No account needed')
        ->assertSee('Saved applicants stay in draft until you pay the visa fee from your dashboard.')
        ->assertDontSee('@else');
});

it('limits all guest submission attempts to 20 per hour per IP, so the form cannot be used to look up accounts', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $form = guestForm(Event::factory()->create(), email: 'taken@example.com');

    foreach (range(1, 20) as $i) {
        $form->call('save')->assertSee('This email already has an account.');
    }

    $form->call('save')->assertSee('Too many applications from this network. Please try again later.')
        ->assertDontSee('This email already has an account.');
});

it('shows the redesigned events page: checklist, event details, countdown and account links', function () {
    $this->travelTo('2026-12-20 10:00');
    Event::factory()->create(['name' => 'Bapco Energies DP World Bahrain 2027', 'start_date' => '2027-01-28',
        'end_date' => '2027-01-31', 'application_deadline' => '2027-01-20', 'visa_fee' => 30]);

    $this->get(route('guest.events'))->assertOk()
        ->assertSee('Event visa, without an account')
        ->assertSee('Before you start, have ready')
        ->assertSee('valid for at least 6 months after the event ends')
        ->assertSee('Choose your event')
        ->assertSee('28 – 31 Jan 2027')
        ->assertSee('BHD 30.000')
        ->assertSee('20 Jan 2027')
        ->assertSee('31 days')
        ->assertSee('Create an account')
        ->assertSee(route('login'))
        ->assertSee('Documents are stored securely and deleted 30 days after the event ends.')
        ->assertDontSee('Ireland');
});

it('says when an event closes today or tomorrow', function () {
    $this->travelTo('2027-01-19 10:00');
    Event::factory()->create(['application_deadline' => '2027-01-19', 'end_date' => '2027-02-01', 'start_date' => '2027-01-28']);
    Event::factory()->create(['application_deadline' => '2027-01-20', 'end_date' => '2027-02-01', 'start_date' => '2027-01-28']);

    $this->get(route('guest.events'))->assertSee('Today')->assertSee('1 day');
});

it('explains when no events are open', function () {
    $this->get(route('guest.events'))->assertOk()->assertSee('No events are open for applications right now.');
});
