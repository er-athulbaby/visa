<?php

use App\Models\User;
use App\Services\AppSettings;
use App\Services\TapClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

it('uses saved settings over .env', function () {
    app(AppSettings::class)->save(['mail_method' => 'smtp', 'smtp_host' => 'smtp.office365.com', 'tap_test_secret_key' => 'sk_test_saved'], $this->admin);
    app(AppSettings::class)->apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.office365.com')
        ->and(config('visa.tap.secret_key'))->toBe('sk_test_saved');

    $payload = ['id' => 'chg_1', 'amount' => 30, 'currency' => 'BHD', 'status' => 'CAPTURED',
        'reference' => ['gateway' => 'g', 'payment' => 'p'], 'transaction' => ['created' => '1']];
    $expected = app(TapClient::class)->signature($payload);
    config(['visa.tap.secret_key' => 'other']);
    expect(app(TapClient::class)->signature($payload))->not->toBe($expected); // signature really depends on the applied key
});

it('stores secrets encrypted', function () {
    app(AppSettings::class)->save(['tap_test_secret_key' => 'sk_test_saved'], $this->admin);

    $raw = DB::table('settings')->where('key', 'tap_test_secret_key')->value('value');
    expect($raw)->not->toContain('sk_test_saved');
});

it('keeps a saved secret when the field is left blank', function () {
    app(AppSettings::class)->save(['smtp_password' => 'first-pass'], $this->admin);
    app(AppSettings::class)->save(['smtp_password' => '', 'smtp_host' => 'mail.example.com'], $this->admin);

    expect(app(AppSettings::class)->get('smtp_password'))->toBe('first-pass');
});

it('masks secrets to the last 4 characters', function () {
    app(AppSettings::class)->save(['tap_test_secret_key' => 'sk_test_ABCD1234'], $this->admin);

    expect(app(AppSettings::class)->masked('tap_test_secret_key'))->toBe('••••1234')
        ->and(app(AppSettings::class)->masked('smtp_password'))->toBeNull();
});

it('logs who changed which keys, without values', function () {
    app(AppSettings::class)->save(['smtp_host' => 'a.example.com', 'tap_test_secret_key' => 'sk_test_x1'], $this->admin);
    app(AppSettings::class)->save(['smtp_host' => 'a.example.com', 'tap_test_secret_key' => 'sk_test_x2'], $this->admin);

    $log = DB::table('setting_changes')->orderBy('id')->get();
    expect($log->pluck('key')->all())->toBe(['smtp_host', 'tap_test_secret_key', 'tap_test_secret_key'])
        ->and($log->pluck('user_id')->unique()->all())->toBe([$this->admin->id])
        ->and(json_encode($log))->not->toContain('sk_test_x');
});

it('falls back to .env when nothing is saved', function () {
    config(['mail.default' => 'log', 'visa.tap.secret_key' => 'sk_from_env']);

    app(AppSettings::class)->apply();

    expect(config('mail.default'))->toBe('log')->and(config('visa.tap.secret_key'))->toBe('sk_from_env');
});

it('does not crash when the settings table is missing', function () {
    Schema::drop('setting_changes');
    Schema::drop('settings');
    Cache::forget('app-settings');
    app()->forgetInstance(AppSettings::class);

    app(AppSettings::class)->apply();

    expect(app(AppSettings::class)->get('tap_test_secret_key'))->toBeNull();
});

it('ignores a value that cannot be decrypted', function () {
    config(['visa.tap.secret_key' => 'sk_from_env']);
    DB::table('settings')->insert(['key' => 'tap_test_secret_key', 'value' => 'not-encrypted-garbage', 'created_at' => now(), 'updated_at' => now()]);
    Cache::forget('app-settings');
    app()->forgetInstance(AppSettings::class); // as on the next request

    app(AppSettings::class)->apply();

    expect(app(AppSettings::class)->get('tap_test_secret_key'))->toBeNull()
        ->and(config('visa.tap.secret_key'))->toBe('sk_from_env');
});

it('restarts queue workers after saving', function () {
    $before = Cache::get('illuminate:queue:restart');
    $this->travel(2)->seconds();

    app(AppSettings::class)->save(['smtp_host' => 'b.example.com'], $this->admin);

    expect(Cache::get('illuminate:queue:restart'))->not->toBeNull()->not->toBe($before);
});

it('falls back to .env when the cache store is unreachable', function () {
    config(['visa.tap.secret_key' => 'sk_from_env']);
    Cache::shouldReceive('rememberForever')->andThrow(new RuntimeException('Connection refused'));

    app(AppSettings::class)->apply();

    expect(config('visa.tap.secret_key'))->toBe('sk_from_env');
});

it('reads the stored settings once per request', function () {
    Cache::shouldReceive('rememberForever')->once()->andReturn([]);
    $settings = new AppSettings;

    $settings->get('smtp_host');
    $settings->get('tap_test_secret_key');
    $settings->get('mail_method');
    expect(app(AppSettings::class))->toBe(app(AppSettings::class)); // one instance per request
});

it('turns off TLS when SMTP encryption is None', function () {
    app(AppSettings::class)->save(['smtp_encryption' => 'none'], $this->admin);
    app(AppSettings::class)->apply();
    expect(config('mail.mailers.smtp.auto_tls'))->toBeFalse()->and(config('mail.mailers.smtp.scheme'))->toBe('smtp');

    app(AppSettings::class)->save(['smtp_encryption' => 'ssl'], $this->admin);
    app(AppSettings::class)->apply();
    expect(config('mail.mailers.smtp.scheme'))->toBe('smtps');
});

it('uses the secret and public key of the selected Tap mode', function () {
    $s = app(AppSettings::class);
    $s->save(['tap_test_secret_key' => 'sk_test_T1', 'tap_test_public_key' => 'pk_test_T1',
        'tap_live_secret_key' => 'sk_live_L1', 'tap_live_public_key' => 'pk_live_L1'], $this->admin);

    $s->apply();
    expect(config('visa.tap.secret_key'))->toBe('sk_test_T1')->and(config('visa.tap.public_key'))->toBe('pk_test_T1'); // no mode saved: test

    $s->save(['tap_mode' => 'live'], $this->admin);
    $s->apply();
    expect(config('visa.tap.secret_key'))->toBe('sk_live_L1')->and(config('visa.tap.public_key'))->toBe('pk_live_L1');
});

it('keeps the .env Tap key when the selected mode has no saved key', function () {
    config(['visa.tap.secret_key' => 'sk_from_env']);
    app(AppSettings::class)->save(['tap_mode' => 'live', 'tap_test_secret_key' => 'sk_test_T1'], $this->admin);

    app(AppSettings::class)->apply();

    expect(config('visa.tap.secret_key'))->toBe('sk_from_env');
});

it('moves a previously saved single Tap key into the matching slot', function (string $key, string $slot, string $mode) {
    DB::table('settings')->insert(['key' => 'tap_secret_key', 'value' => Crypt::encryptString($key), 'created_at' => now(), 'updated_at' => now()]);
    Cache::forget('app-settings');

    AppSettings::moveLegacyTapKey();
    app()->forgetInstance(AppSettings::class);

    expect(app(AppSettings::class)->get($slot))->toBe($key)
        ->and(app(AppSettings::class)->get('tap_mode'))->toBe($mode)
        ->and(DB::table('settings')->where('key', 'tap_secret_key')->exists())->toBeFalse();
})->with([
    'test key' => ['sk_test_OLD1', 'tap_test_secret_key', 'test'],
    'live key' => ['sk_live_OLD1', 'tap_live_secret_key', 'live'],
]);
