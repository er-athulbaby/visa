<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Email and Tap settings that admins edit in the staff panel (Settings page). Stored encrypted; anything not saved
 * falls back to .env. apply() runs on every boot and overrides config, which everything reads at call time.
 */
class AppSettings
{
    public const SECRETS = ['smtp_password', 'm365_client_secret', 'tap_secret_key'];

    public const KEYS = ['mail_method', 'mail_from_address', 'mail_from_name', 'smtp_host', 'smtp_port',
        'smtp_encryption', 'smtp_username', 'smtp_password', 'm365_tenant_id', 'm365_client_id', 'm365_client_secret',
        'tap_secret_key'];

    private const CACHE_KEY = 'app-settings';

    /** @var array<string, string|null>|null loaded once per request (this class is a singleton) */
    private ?array $loaded = null;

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
            'tap_secret_key' => 'visa.tap.secret_key',
        ];

        config(['mail.mailers.microsoft-graph.transport' => 'microsoft-graph']);
        foreach ($map as $key => $configKey) {
            if (($value = $this->get($key)) !== null) {
                config([$configKey => $value]);
            }
        }
        if (($encryption = $this->get('smtp_encryption')) !== null) {
            config(['mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp']);
            if ($encryption === 'none') {
                config(['mail.mailers.smtp.auto_tls' => false]); // otherwise Symfony still upgrades with STARTTLS
            }
        }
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
