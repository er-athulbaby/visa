<?php

namespace App\Providers;

use App\Enums\Role;
use App\Filament\Pages\Errors;
use App\Models\User;
use App\Services\AppSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotification;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\MicrosoftGraph\Transport\MicrosoftGraphTransportFactory;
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

        // The reset-password subject is in lang/en.json; this one shares its text with the button there.
        VerifyEmail::toMailUsing(fn ($user, string $url) => (new MailMessage)
            ->subject('Confirm your email address – BOC Visa Portal')
            ->line('Please click the button below to confirm your email address.')
            ->action('Confirm email address', $url)
            ->line('If you did not create an account, no further action is required.'));

        FilamentTimezone::set(config('visa.timezone'));

        Queue::failing(fn () => $this->alertAdmins());

        // Admin-edited email and Tap settings override .env. Not while caching config: that would write the
        // decrypted secrets into bootstrap/cache/config.php and freeze them there.
        if (! in_array($_SERVER['argv'][1] ?? null, ['config:cache', 'optimize'], true)) {
            app(AppSettings::class)->apply();
        }
    }

    /** Bell only: email may be what is broken. At most one per 15 minutes, so an outage doesn't flood the panel. */
    private function alertAdmins(): void
    {
        rescue(function () {
            if (! Cache::add('failed-job-alert', true, now()->addMinutes(15))) {
                return;
            }

            $alert = PanelNotification::make()->danger()
                ->title('An email or invoice failed')
                ->body('Open Errors to see why and try again.')
                ->actions([Action::make('open')->label('Open')->url(Errors::getUrl(panel: 'admin'))->markAsRead()]);
            // sendNow: not through the queue that just failed.
            Notification::sendNow(User::where('role', Role::Admin)->where('is_active', true)->get(), $alert->toDatabase());
        });
    }
}
