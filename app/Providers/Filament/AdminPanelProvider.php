<?php

namespace App\Providers\Filament;

use App\Filament\Auth\StaffProfile;
use App\Filament\Pages\Login;
use App\Http\Middleware\RestrictAdminIp;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Enums\UserMenuPosition;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login(Login::class)
            ->brandName('BOC Visa Portal')
            ->darkMode(false)
            ->font('Inter')
            ->sidebarCollapsibleOnDesktop()
            ->brandLogo(asset('images/boc-logo.png'))
            ->brandLogoHeight('4.5rem')
            ->favicon(asset('images/boc-logo.png'))
            ->colors([
                // BOC red is the 600 shade, so buttons are solid #C8102E with white text (Color::hex() made a
                // lighter 600 that failed Filament's contrast check, which fell back to pale 400 buttons).
                'primary' => array_map(Color::convertToOklch(...), [
                    50 => '#FEF2F2', 100 => '#FDE3E5', 200 => '#FBCBD0', 300 => '#F6A3AC', 400 => '#EE6B7A',
                    500 => '#E03A4E', 600 => '#C8102E', 700 => '#B0102A', 800 => '#8E0E24', 900 => '#761022', 950 => '#42050F',
                ]),
                'gray' => Color::Neutral,
                'indigo' => Color::Indigo,
            ])
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: (bool) config('visa.admin_require_2fa'))
            ->databaseNotifications()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            // User menu (Profile, Sign out) at the bottom of the sidebar; Profile shows name/email and changes password.
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->profile(StaffProfile::class, isSimple: false)
            ->middleware([
                RestrictAdminIp::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
