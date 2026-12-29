<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Email, Tap and WhatsApp support settings that admins edit in the staff panel (Settings page). Stored encrypted; anything not saved
 * falls back to .env. apply() runs on every boot and overrides config, which everything reads at call time.
 */
class AppSettings
{
    public const SECRETS = ['smtp_password', 'm365_client_secret', 'tap_test_secret_key', 'tap_live_secret_key'];

    public const KEYS = ['mail_method', 'mail_from_address', 'mail_from_name', 'smtp_host', 'smtp_port',
        'smtp_encryption', 'smtp_username', 'smtp_password', 'm365_tenant_id', 'm365_client_id', 'm365_client_secret',
        'tap_mode', 'tap_test_secret_key', 'tap_test_public_key', 'tap_live_secret_key', 'tap_live_public_key',
        'tap_simulate', 'whatsapp_technical', 'whatsapp_general', 'submission_emails'];

    private const CACHE_KEY = 'app-settings';

    /** @var array<string, string|null>|null loaded once per request (this class is a singleton) */
    private ?array $loaded = null;

    /** Test-only: pay without Tap. Never in live mode, whatever is saved. */
    public function simulatesPayments(): bool
    {
        return $this->get('tap_mode') !== 'live' && $this->get('tap_simulate') === '1';
    }

    public function get(string $key): ?string
    {
        $encrypted = $this->all()[$key] ?? null;
        if ($encrypted === null) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null; // e.g. APP_KEY changed: fall back to .env rather than failing every request
        }
    }

    public function masked(string $key): ?string
    {
        $value = $this->get($key);

        return $value === null ? null : '••••'.mb_substr($value, -4);
    }

    /** Saves the given keys; blank secrets keep their saved value. Logs who changed which key (never the value). */
    public function save(array $values, User $by): void
    {
        DB::transaction(function () use ($values, $by) {
            foreach (array_intersect_key($values, array_flip(self::KEYS)) as $key => $value) {
                $value = is_string($value) ? trim($value) : $value;
                if (in_array($key, self::SECRETS, true) && blank($value)) {
                    continue;
                }
                $value = blank($value) ? null : (string) $value;
                if ($value === $this->get($key)) {
                    continue;
                }

                DB::table('settings')->updateOrInsert(['key' => $key],
                    ['value' => $value === null ? null : Crypt::encryptString($value), 'updated_at' => now(), 'created_at' => now()]);
                DB::table('setting_changes')->insert(['key' => $key, 'user_id' => $by->id, 'created_at' => now()]);
            }
        });

        Cache::forget(self::CACHE_KEY);
        $this->loaded = null;
        Artisan::call('queue:restart'); // workers boot once; make them pick up the new settings
    }

    public function apply(): void
    {
        $map = [
            'mail_method' => 'mail.default',
            'mail_from_address' => 'mail.from.address',
            'mail_from_name' => 'mail.from.name',
            'smtp_host' => 'mail.mailers.smtp.host',
            'smtp_port' => 'mail.mailers.smtp.port',
            'smtp_username' => 'mail.mailers.smtp.username',
            'smtp_password' => 'mail.mailers.smtp.password',
            'm365_tenant_id' => 'mail.mailers.microsoft-graph.tenant_id',
            'm365_client_id' => 'mail.mailers.microsoft-graph.client_id',
            'm365_client_secret' => 'mail.mailers.microsoft-graph.client_secret',
        ];

        config(['mail.mailers.microsoft-graph.transport' => 'microsoft-graph']);
        foreach ($map as $key => $configKey) {
            if (($value = $this->get($key)) !== null) {
                config([$configKey => $value]);
            }
        }
        // Tap: the keys of the selected mode (test unless live is chosen); missing ones keep .env.
        $mode = $this->get('tap_mode') === 'live' ? 'live' : 'test';
        foreach (['secret_key', 'public_key'] as $kind) {
            if (($value = $this->get("tap_{$mode}_{$kind}")) !== null) {
                config(["visa.tap.{$kind}" => $value]);
            }
        }

        if (($encryption = $this->get('smtp_encryption')) !== null) {
            config(['mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp']);
            if ($encryption === 'none') {
                config(['mail.mailers.smtp.auto_tls' => false]); // otherwise Symfony still upgrades with STARTTLS
            }
        }
    }

    /**
     * Before test/live modes there was one `tap_secret_key`. Move it into the test or live slot by its prefix and
     * select that mode, unless those are already set. Run once by a migration.
     */
    public static function moveLegacyTapKey(): void
    {
        $legacy = DB::table('settings')->where('key', 'tap_secret_key')->value('value');
        if ($legacy === null) {
            return;
        }

        try {
            $mode = str_starts_with(Crypt::decryptString($legacy), 'sk_live_') ? 'live' : 'test';
            foreach (["tap_{$mode}_secret_key" => $legacy, 'tap_mode' => Crypt::encryptString($mode)] as $key => $value) {
                if (! DB::table('settings')->where('key', $key)->exists()) {
                    DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        } catch (DecryptException) {
            // unreadable (APP_KEY changed): nothing to move; the admin re-enters the key
        }

        DB::table('settings')->where('key', 'tap_secret_key')->delete();
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, string|null> encrypted values by key; empty when the table doesn't exist yet */
    private function all(): array
    {
        try {
            return $this->loaded ??= Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('settings')->pluck('value', 'key')->all());
        } catch (\Throwable) {
            return $this->loaded = []; // table not migrated yet, or the cache/database is unreachable: fall back to .env
        }
    }
}
