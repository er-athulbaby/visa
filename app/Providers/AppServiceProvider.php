<?php

namespace App\Providers;

use App\Services\AppSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Bridge\MicrosoftGraph\Transport\MicrosoftGraphTransportFactory;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AppSettings::class); // settings are read once per request
        $this->app->bindIf(HttpClientInterface::class, fn () => HttpClient::create()); // Microsoft 365 mail
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Microsoft 365 email via Graph (settings: tenant, client id, client secret; sends as the From address).
        Mail::extend('microsoft-graph', fn (array $config) => (new MicrosoftGraphTransportFactory(null, app(HttpClientInterface::class)))->create(
            new Dsn('microsoftgraph+api', 'default', $config['client_id'] ?? null, $config['client_secret'] ?? null,
                null, ['tenantId' => $config['tenant_id'] ?? null])));

        // Admin-edited email and Tap settings override .env. Not while caching config: that would write the
        // decrypted secrets into bootstrap/cache/config.php and freeze them there.
        if (! in_array($_SERVER['argv'][1] ?? null, ['config:cache', 'optimize'], true)) {
            app(AppSettings::class)->apply();
        }
    }
}
