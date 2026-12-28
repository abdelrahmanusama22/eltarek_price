<?php

namespace App\Providers\Filament;

use App\Http\Middleware\SetAdminLocale;
use Filament\Http\Middleware\Authenticate;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Blade;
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
            ->login()
            ->maxContentWidth(\Filament\Support\Enums\Width::Full)
            ->colors([
                'primary' => Color::Amber,
            ])
            ->brandName('El-Tarek Pricing')
            ->brandLogo(asset('images/tarik-logo.png'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('images/tarik-logo.png'))
            ->databaseNotifications()
            ->databaseNotificationsPolling('10s')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetAdminLocale::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make(),
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->assets([
                Js::make('drag-to-scroll', public_path('js/filament-drag-scroll.js')),
                Js::make('excel-column-filter', public_path('js/excel-column-filter.js')),
                Css::make('custom-scrollbar', public_path('css/custom-scrollbar.css')),
            ])
            // Shared single Excel-style column filter popover (prevents per-column DOM & snapshot bloat)
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.tables.excel-column-filter-popover')->render(),
            )
            // Typography: Cairo (Arabic) + Inter (English) across Admin panel & login
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => Blade::render(<<<'BLADE'
                    <link rel="preconnect" href="https://fonts.googleapis.com">
                    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
                    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
                    <style>
                        html[lang="ar"], html[lang="ar"] body {
                            font-family: 'Cairo', 'Inter', system-ui, -apple-system, sans-serif;
                        }
                    </style>
                BLADE),
            )
            // Auth login screen language switcher
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE,
                fn (): string => Blade::render(<<<'BLADE'
                    @php
                        $isAr = app()->getLocale() === 'ar';
                        $targetLocale = $isAr ? 'en' : 'ar';
                    @endphp
                    <div class="admin-locale-login-bar">
                        <form method="POST" action="{{ route('admin.locale.switch') }}" class="admin-locale-form">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $targetLocale }}">
                            <button
                                type="submit"
                                data-admin-locale-switcher
                                class="admin-locale-switcher inline-flex items-center gap-1.5 whitespace-nowrap shrink-0"
                                title="{{ __('admin.locale.switch_tooltip') }}"
                                aria-label="{{ __('admin.locale.switch_tooltip') }}"
                            >
                                <x-filament::icon icon="heroicon-m-language" class="admin-locale-switcher-icon" />
                                <span class="admin-locale-switcher-label">{{ __('admin.locale.toggle_label') }}</span>
                            </button>
                        </form>
                    </div>
                BLADE),
            )
            // Topbar quick access: Language Switcher, "Manage Bulk Offers", and "Live Sales Portal Preview"
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): string => Blade::render(<<<'BLADE'
                    @php
                        $isAr = app()->getLocale() === 'ar';
                        $targetLocale = $isAr ? 'en' : 'ar';
                    @endphp
                    <div class="admin-topbar-actions">
                        <form method="POST" action="{{ route('admin.locale.switch') }}" class="admin-locale-form">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $targetLocale }}">
                            <button
                                type="submit"
                                data-admin-locale-switcher
                                class="admin-locale-switcher inline-flex items-center gap-1.5 whitespace-nowrap shrink-0"
                                title="{{ __('admin.locale.switch_tooltip') }}"
                                aria-label="{{ __('admin.locale.switch_tooltip') }}"
                            >
                                <x-filament::icon icon="heroicon-m-language" class="admin-locale-switcher-icon" />
                                <span class="admin-locale-switcher-label">{{ __('admin.locale.toggle_label') }}</span>
                            </button>
                        </form>
                        <x-filament::icon-button
                            icon="heroicon-m-ticket"
                            icon-size="lg"
                            color="gray"
                            tag="a"
                            href="{{ \App\Filament\Resources\BulkOfferResource::getUrl() }}"
                            :label="__('admin.nav.bulk_offers')"
                            :tooltip="__('admin.nav.bulk_offers')"
                        />
                        @livewire(\App\Livewire\SalesPortalPreviewModal::class)
                    </div>
                BLADE),
            );
    }
}
