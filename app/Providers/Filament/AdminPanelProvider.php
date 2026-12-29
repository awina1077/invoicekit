<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('InvoiceKit')
            ->brandLogo(fn () => view('filament.brand-logo'))
            ->brandLogoHeight('2.25rem')
            ->font('Inter')
            ->darkMode(false)
            ->sidebarWidth('15.5rem')
            ->login()
            ->colors([
                'primary' => Color::Indigo,
                'gray' => Color::Slate,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
                'info' => Color::Blue,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): HtmlString => new HtmlString(<<<'HTML'
                    <style>
                        body.fi-body {
                            background-color: #f8fafc !important;
                            color: #0f172a;
                            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
                        }
                        .fi-sidebar {
                            background-color: #ffffff !important;
                            border-right: 1px solid #e2e8f0 !important;
                        }
                        .fi-topbar nav {
                            background-color: #ffffff !important;
                            border-bottom: 1px solid #e2e8f0 !important;
                            box-shadow: none !important;
                        }
                        .fi-section,
                        .fi-ta-ctn,
                        .fi-wi-stats-overview-stat {
                            border-radius: 0.75rem !important;
                            border: 1px solid #e2e8f0 !important;
                            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03) !important;
                        }
                        .fi-sidebar-item-active a {
                            background-color: #f1f5f9 !important;
                            color: #0f172a !important;
                            font-weight: 600 !important;
                        }
                        .fi-sidebar-item-active svg {
                            color: #0f172a !important;
                        }
                        .invoice-summary-actions,
                        .invoice-summary-actions .fi-ac {
                            display: flex !important;
                            flex-direction: column !important;
                            align-items: stretch !important;
                            gap: 0.625rem !important;
                            width: 100% !important;
                        }
                        .invoice-summary-actions .fi-btn {
                            white-space: nowrap !important;
                            display: inline-flex !important;
                            align-items: center !important;
                            justify-content: center !important;
                            gap: 0.5rem !important;
                            padding: 0.625rem 1rem !important;
                            width: 100% !important;
                        }
                        .invoice-summary-actions .fi-btn-icon {
                            flex-shrink: 0 !important;
                        }
                    </style>
                HTML)
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
            ])
            ->middleware([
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
