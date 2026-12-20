<?php

namespace App\Providers;

use App\Services\AppSettings;
use Illuminate\Support\ServiceProvider;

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
        // Admin-edited email and Tap settings override .env. Not while caching config: that would write the
        // decrypted secrets into bootstrap/cache/config.php and freeze them there.
        if (! in_array($_SERVER['argv'][1] ?? null, ['config:cache', 'optimize'], true)) {
            app(AppSettings::class)->apply();
        }
    }
}
