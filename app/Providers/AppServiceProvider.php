<?php

namespace App\Providers;

use App\Services\AppSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Bridge\MicrosoftGraph\Transport\MicrosoftGraphTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Microsoft 365 email via Graph (settings: tenant, client id, client secret; sends as the From address).
        Mail::extend('microsoft-graph', fn (array $config) => app(MicrosoftGraphTransportFactory::class)->create(
            new Dsn('microsoftgraph+api', 'default', $config['client_id'] ?? null, $config['client_secret'] ?? null,
                null, ['tenantId' => $config['tenant_id'] ?? null])));

        // Admin-edited email and Tap settings override .env. Not while caching config: that would write the
        // decrypted secrets into bootstrap/cache/config.php and freeze them there.
        if (! in_array($_SERVER['argv'][1] ?? null, ['config:cache', 'optimize'], true)) {
            app(AppSettings::class)->apply();
        }
    }
}
