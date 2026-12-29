<?php

use App\Filament\Pages\Settings;
use App\Mail\TestEmail;
use App\Models\User;
use App\Services\AppSettings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'email' => 'ada@boc.test']);
});

$smtp = fn () => ['mail_method' => 'smtp', 'mail_from_address' => 'visa@boc.bh', 'mail_from_name' => 'BOC Visa Portal',
    'smtp_host' => 'smtp.office365.com', 'smtp_port' => '587', 'smtp_encryption' => 'tls', 'smtp_username' => 'visa@boc.bh',
    'smtp_password' => 'mail-pass-1'];

it('is only for admins', function (string $role) {
    Livewire::actingAs(User::factory()->{$role}()->create())->test(Settings::class)->assertForbidden();
    expect(Settings::canAccess())->toBeFalse();
})->with(['processor', 'finance']);

it('opens for admins', function () {
    Livewire::actingAs($this->admin)->test(Settings::class)->assertOk()->assertSee('Email')->assertSee('Payment (Tap)');
});

it('saves SMTP settings', function () use ($smtp) {
    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm($smtp())->call('save')->assertHasNoFormErrors();

    $s = app(AppSettings::class);
    expect($s->get('mail_method'))->toBe('smtp')->and($s->get('smtp_host'))->toBe('smtp.office365.com')
        ->and($s->get('smtp_password'))->toBe('mail-pass-1');
});

it('never shows a saved secret, only its last 4 characters', function () {
    app(AppSettings::class)->save(['tap_test_secret_key' => 'sk_test_SECRETVALUE1234'], $this->admin);

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->assertDontSee('sk_test_SECRETVALUE1234')->assertSee('••••1234')
        ->assertSet('data.tap_test_secret_key', null);
});

it('keeps a saved secret when its field is left blank', function () use ($smtp) {
    app(AppSettings::class)->save($smtp(), $this->admin);

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['smtp_host' => 'mail.boc.bh', 'smtp_password' => ''])->call('save')->assertHasNoFormErrors();

    expect(app(AppSettings::class)->get('smtp_password'))->toBe('mail-pass-1')
        ->and(app(AppSettings::class)->get('smtp_host'))->toBe('mail.boc.bh');
});

it('refuses Microsoft 365 without tenant, client and secret', function () {
    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['mail_method' => 'microsoft-graph', 'mail_from_address' => 'visa@boc.bh'])
        ->call('save')
        ->assertHasFormErrors(['m365_tenant_id', 'm365_client_id', 'm365_client_secret']);

    expect(app(AppSettings::class)->get('mail_method'))->toBeNull();
});

it('sends a test email to the signed-in admin', function () {
    Mail::fake();

    Livewire::actingAs($this->admin)->test(Settings::class)->callAction('sendTestEmail')->assertNotified('Test email sent to ada@boc.test');

    Mail::assertSent(TestEmail::class, fn ($m) => $m->hasTo('ada@boc.test') && $m->envelope()->subject === 'BOC Visa Portal test email');
});

it('reports Tap\'s error for a bad key', function () {
    Http::fake(['api.tap.company/*' => Http::response(['errors' => [['code' => '2104', 'description' => 'Invalid API Key']]], 401)]);

    Livewire::actingAs($this->admin)->test(Settings::class)->callAction('testTap')->assertNotified('Tap: Invalid API Key');
});

it('reports a working Tap key', function () {
    Http::fake(['api.tap.company/*' => Http::response(['charges' => []])]);

    Livewire::actingAs($this->admin)->test(Settings::class)->callAction('testTap')->assertNotified('Tap connection OK');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v2/charges/list'));
});

it('lists recent changes with who made them', function () {
    app(AppSettings::class)->save(['tap_test_secret_key' => 'sk_test_x9999'], $this->admin);

    Livewire::actingAs($this->admin)->test(Settings::class)->assertSee('Recent changes')->assertSee('Tap test secret key')->assertSee('Ada Admin');
});

it('saves only the Tap key while email keeps the server default', function () {
    config(['mail.default' => 'ses']);

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->assertSet('data.mail_method', 'default')
        ->fillForm(['tap_test_secret_key' => 'sk_test_NEWKEY5678'])->call('save')->assertHasNoFormErrors();

    expect(app(AppSettings::class)->get('tap_test_secret_key'))->toBe('sk_test_NEWKEY5678')
        ->and(app(AppSettings::class)->get('mail_method'))->toBeNull();
});

it('goes back to the server default when chosen', function () {
    app(AppSettings::class)->save(['mail_method' => 'smtp'], $this->admin);

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['mail_method' => 'default'])->call('save')->assertHasNoFormErrors();

    expect(app(AppSettings::class)->get('mail_method'))->toBeNull();
});

it('rejects a Tap key put in the wrong field', function (string $field, string $value) {
    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['mail_method' => 'default', $field => $value])->call('save')
        ->assertHasFormErrors([$field]);
})->with([
    'live secret in test field' => ['tap_test_secret_key', 'sk_live_WRONG1'],
    'public key in secret field' => ['tap_test_secret_key', 'pk_test_WRONG1'],
    'test secret in live field' => ['tap_live_secret_key', 'sk_test_WRONG1'],
    'test public in live public field' => ['tap_live_public_key', 'pk_test_WRONG1'],
]);

it('needs a live secret key before switching to live', function () {
    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['mail_method' => 'default', 'tap_mode' => 'live'])->call('save')
        ->assertHasFormErrors(['tap_live_secret_key']);

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['mail_method' => 'default', 'tap_mode' => 'live', 'tap_live_secret_key' => 'sk_live_GOOD1234'])->call('save')
        ->assertHasNoFormErrors();
    expect(app(AppSettings::class)->get('tap_mode'))->toBe('live');
});

it('shows public keys in full, secret keys masked, and warns in live mode', function () {
    app(AppSettings::class)->save(['tap_mode' => 'live', 'tap_live_secret_key' => 'sk_live_SECRETVALUE9876',
        'tap_live_public_key' => 'pk_live_PUBLIC1234'], $this->admin);

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->assertSet('data.tap_live_public_key', 'pk_live_PUBLIC1234')
        ->assertSet('data.tap_live_secret_key', null)
        ->assertDontSee('sk_live_SECRETVALUE9876')->assertSee('••••9876')
        ->assertSee('Live mode: real cards are charged');
});

it('saves the new-application emails and refuses a bad address', function () {
    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['submission_emails' => ['visa@boc.bh', 'nope']])->call('save')->assertHasFormErrors(['submission_emails.1']);

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['submission_emails' => ['visa@boc.bh', 'events@boc.bh']])->call('save')->assertHasNoFormErrors();
    expect(app(AppSettings::class)->get('submission_emails'))->toBe('visa@boc.bh,events@boc.bh');

    Livewire::actingAs($this->admin)->test(Settings::class)->assertFormSet(['submission_emails' => ['visa@boc.bh', 'events@boc.bh']])
        ->fillForm(['submission_emails' => []])->call('save')->assertHasNoFormErrors();
    expect(app(AppSettings::class)->get('submission_emails'))->toBeNull();
});
