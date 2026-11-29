<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\MySessions;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Platform\Http\Middleware\ResolveTenantFromHost;
use Modules\Shared\Infrastructure\Brand\Brand;

/**
 * Provider Admin (ADR-0003): staff of the hostname's tenant only (`staff` guard), MFA (TOTP) required,
 * access needs the admin.access permission (StaffUser::canAccessPanel). Resources live under app/Filament.
 */
final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(static fn (): string => app(Brand::class)->name())
            ->brandLogo(static fn (): ?string => app(Brand::class)->logoUrl())
            ->favicon(app(Brand::class)->faviconUrl())
            ->login(Login::class)
            ->authGuard('staff')
            ->multiFactorAuthentication([AppAuthentication::make()->brandName(app(Brand::class)->name())], isRequired: true)
            ->colors(['primary' => ($primary = app(Brand::class)->primaryColor()) === null ? Color::Neutral : Color::hex($primary)])
            ->sidebarCollapsibleOnDesktop()
            ->navigationItems([
                NavigationItem::make('API documentation')
                    ->url(static fn (): string => url('/docs/api'), shouldOpenInNewTab: true)
                    ->icon('heroicon-o-code-bracket-square')
                    ->group('System'),
                NavigationItem::make('Queues (Horizon)')
                    ->url(static fn (): string => url('/horizon'), shouldOpenInNewTab: true)
                    ->icon('heroicon-o-queue-list')
                    ->group('System'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([Dashboard::class])
            ->userMenuItems([MenuItem::make()->label('My sessions')->url(static fn (): string => MySessions::getUrl())->icon('heroicon-o-computer-desktop')])
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->middleware([
                ResolveTenantFromHost::class,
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
            ->authMiddleware([Authenticate::class]);
    }
}
