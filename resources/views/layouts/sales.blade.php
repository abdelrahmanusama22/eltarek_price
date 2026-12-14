@php
    $isRtl = app()->getLocale() === 'ar';
    $nextLocale = $isRtl ? 'en' : 'ar';
    $nextLocaleLabel = $isRtl ? __('sales.nav.switch_to_en') : __('sales.nav.switch_to_ar');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#dc2626">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="El-Tarek Sales">
    <title>{{ __('sales.nav.page_title') }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/icons/icon-192x192.png') }}">

    <!-- Compiled Local Tailwind CSS (with tracked fallback when public/build is absent) -->
    @include('partials.app-styles')

    <!-- Google Fonts for clean English (Inter) and Arabic (Cairo) typography -->
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: {{ $isRtl ? "'Cairo', 'Inter', sans-serif" : "'Inter', 'Cairo', sans-serif" }}; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-gray-50 text-gray-800 antialiased min-h-screen flex flex-col pb-16 md:pb-0">

    <!-- Header Navigation -->
    <header class="bg-white border-b border-gray-200 shadow-sm sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16 gap-2">
                <!-- Logo & Branding -->
                <div class="flex-shrink-0 flex items-center">
                    <a href="{{ route('sales.dashboard') }}" class="flex items-center gap-2 group">
                        <img src="{{ asset('images/logo (2).png') }}" alt="{{ __('sales.nav.brand_logo_alt') }}" class="h-10 w-auto object-contain">
                        <span class="font-bold text-xl text-gray-900 tracking-tight hidden sm:block">{{ __('sales.nav.brand_name') }}</span>
                    </a>
                </div>

                <!-- User Profile, Language Switcher & Logout -->
                @auth('sales')
                <!-- Mobile Compact Push Notification Toggle & Language Switcher -->
                <div class="flex md:hidden items-center gap-1.5">
                    <form method="POST" action="{{ route('sales.locale.switch') }}" class="inline m-0">
                        @csrf
                        <input type="hidden" name="locale" value="{{ $nextLocale }}">
                        <button
                            type="submit"
                            data-sales-locale-switcher
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-full border text-xs font-bold bg-gray-50 text-gray-700 border-gray-200 hover:bg-red-50 hover:text-primary hover:border-red-200 transition-colors shadow-sm cursor-pointer"
                            aria-label="{{ __('sales.nav.switch_lang_aria') }}"
                            title="{{ __('sales.nav.switch_lang_aria') }}"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129" />
                            </svg>
                            <span>{{ $nextLocaleLabel }}</span>
                        </button>
                    </form>

                    <button
                        type="button"
                        data-push-trigger
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full border text-xs font-semibold bg-gray-50 text-gray-700 border-gray-200 hover:bg-red-50 hover:text-primary transition-colors shadow-sm"
                        title="{{ __('sales.nav.enable_push_tip') }}"
                    >
                        <span class="relative inline-flex">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span data-push-dot class="absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full bg-gray-400 ring-2 ring-white"></span>
                        </span>
                        <span data-push-label>{{ __('sales.nav.enable_push') }}</span>
                    </button>
                </div>

                <div class="hidden md:flex items-center gap-2.5 lg:gap-4">
                    <form method="POST" action="{{ route('sales.locale.switch') }}" class="inline m-0">
                        @csrf
                        <input type="hidden" name="locale" value="{{ $nextLocale }}">
                        <button
                            type="submit"
                            data-sales-locale-switcher
                            class="flex items-center gap-1.5 px-3 py-1.5 bg-gray-50 text-gray-700 hover:bg-red-50 hover:text-primary border-gray-200 hover:border-red-200 font-bold rounded-full transition-colors border shadow-sm cursor-pointer text-sm"
                            aria-label="{{ __('sales.nav.switch_lang_aria') }}"
                            title="{{ __('sales.nav.switch_lang_aria') }}"
                        >
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129" />
                            </svg>
                            <span>{{ $nextLocaleLabel }}</span>
                        </button>
                    </form>

                    <button
                        type="button"
                        data-push-trigger
                        class="flex items-center gap-2 px-3 py-1.5 bg-gray-50 text-gray-700 hover:bg-red-50 hover:text-primary border-gray-200 font-semibold rounded-full transition-colors border shadow-sm group cursor-pointer"
                        title="{{ __('sales.nav.enable_push_tip') }}"
                    >
                        <span class="relative inline-flex">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 group-hover:scale-110 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span data-push-dot class="absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full bg-gray-400 ring-2 ring-white"></span>
                        </span>
                        <span data-push-label class="text-sm">{{ __('sales.nav.enable_push') }}</span>
                    </button>
                    <a href="{{ route('sales.cashback-calculator') }}" class="flex items-center gap-2 px-3 py-1.5 {{ request()->routeIs('sales.cashback-calculator') ? 'bg-primary text-white border-primary' : 'bg-gray-50 text-gray-700 hover:bg-red-50 hover:text-primary border-gray-200' }} font-semibold rounded-full transition-colors border shadow-sm group">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 group-hover:scale-110 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                        </svg>
                        <span class="text-sm">{{ __('sales.nav.cashback_calc') }}</span>
                    </a>
                    <a href="{{ route('sales.offers') }}" class="flex items-center gap-2 px-3 py-1.5 bg-red-50 text-primary font-semibold rounded-full hover:bg-red-100 transition-colors border border-red-100 shadow-sm group">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 group-hover:scale-110 transition-transform" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M12.395 2.553a1 1 0 00-1.45-.385c-.345.23-.614.558-.822.88-.214.33-.403.713-.57 1.116-.334.804-.614 1.768-.84 2.734a31.365 31.365 0 00-.613 3.58 2.64 2.64 0 01-.945-1.067c-.328-.68-.398-1.534-.398-2.654A1 1 0 005.05 6.05 6.981 6.981 0 003 11a7 7 0 1011.95-4.95c-.592-.591-.98-.985-1.348-1.467-.363-.476-.724-1.063-1.207-2.03zM12.12 15.12A3 3 0 017 13s.879.5 2.5.5c0-1 .5-4 1.25-4.5.5 1 .786 1.293 1.371 1.879A2.99 2.99 0 0113 13a2.99 2.99 0 01-.879 2.121z" clip-rule="evenodd" />
                        </svg>
                        <span class="text-sm">{{ __('sales.nav.hot_deals') }}</span>
                    </a>
                    <a
                        href="{{ route('sales.profile') }}"
                        class="hidden sm:flex items-center gap-2.5 {{ $isRtl ? 'text-left border-r border-gray-200 pr-4' : 'text-right border-l border-gray-200 pl-4' }} group {{ request()->routeIs('sales.profile') ? 'text-primary' : 'text-gray-900 hover:text-primary' }} transition-colors"
                        title="{{ __('sales.nav.profile') }}"
                    >
                        <div class="flex flex-col {{ $isRtl ? 'text-right' : 'text-right' }}">
                            <span class="text-sm font-semibold group-hover:text-primary transition-colors">{{ Auth::guard('sales')->user()?->name }}</span>
                            <span class="text-xs text-gray-500">{{ __('sales.nav.profile_role') }}</span>
                        </div>
                        <span class="w-8 h-8 rounded-full {{ request()->routeIs('sales.profile') ? 'bg-primary text-white' : 'bg-red-50 text-primary group-hover:bg-primary group-hover:text-white' }} flex items-center justify-center text-xs font-bold transition-colors">
                            {{ mb_strtoupper(mb_substr((string) (Auth::guard('sales')->user()?->name ?: 'S'), 0, 1)) }}
                        </span>
                    </a>
                    <form method="POST" action="{{ route('sales.logout') }}" class="inline">
                        @csrf
                        <button type="submit" class="p-2 text-gray-500 hover:text-primary transition-colors focus:outline-none cursor-pointer" title="{{ __('sales.nav.logout_title') }}">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                            </svg>
                        </button>
                    </form>
                </div>
                @endauth
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="flex-grow max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8">
        @yield('content')
        {{ $slot ?? '' }}
    </main>

    <!-- Footer -->
    <footer class="bg-white border-t border-gray-200 mt-auto">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
            <p class="text-center text-sm text-gray-500">
                {{ __('sales.nav.copyright') }}
            </p>
        </div>
    </footer>

    <!-- Mobile Bottom Navigation -->
    @auth('sales')
    <div class="fixed bottom-0 left-0 right-0 bg-white border-t border-gray-200 shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.05)] py-3 px-6 z-50 flex justify-around items-center md:hidden">
        <a href="{{ route('sales.dashboard') }}" class="flex flex-col items-center {{ request()->routeIs('sales.dashboard') ? 'text-primary' : 'text-gray-500 hover:text-primary' }} transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
            </svg>
            <span class="text-[10px] font-medium mt-1">{{ __('sales.nav.home') }}</span>
        </a>
        <a href="{{ route('sales.offers') }}" class="flex flex-col items-center {{ request()->routeIs('sales.offers') ? 'text-primary' : 'text-gray-500 hover:text-primary' }} transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.879 16.121A3 3 0 1012.015 11L11 14H9c0 .768.293 1.536.879 2.121z" />
            </svg>
            <span class="text-[10px] font-medium mt-1 text-center leading-none">{{ __('sales.nav.hot_deals') }}</span>
        </a>
        <a href="{{ route('sales.cashback-calculator') }}" class="flex flex-col items-center {{ request()->routeIs('sales.cashback-calculator') ? 'text-primary' : 'text-gray-500 hover:text-primary' }} transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
            </svg>
            <span class="text-[10px] font-medium mt-1 text-center leading-none">{{ __('sales.nav.cashback_short') }}</span>
        </a>
        <a href="{{ route('sales.profile') }}" class="flex flex-col items-center {{ request()->routeIs('sales.profile') ? 'text-primary' : 'text-gray-500 hover:text-primary' }} transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
            </svg>
            <span class="text-[10px] font-medium mt-1 text-center leading-none">{{ __('sales.nav.profile') }}</span>
        </a>
        <form method="POST" action="{{ route('sales.logout') }}" class="flex flex-col items-center text-gray-500 hover:text-primary transition-colors cursor-pointer m-0 p-0">
            @csrf
            <button type="submit" class="flex flex-col items-center focus:outline-none bg-transparent border-none p-0">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                </svg>
                <span class="text-[10px] font-medium mt-1">{{ __('sales.nav.logout') }}</span>
            </button>
        </form>
    </div>
    @endauth

    @auth('sales')
    <!-- Push Notification Status & iOS Guidance Toast -->
    <div
        id="sales-push-toast"
        dir="{{ $isRtl ? 'rtl' : 'ltr' }}"
        class="hidden fixed bottom-20 md:bottom-6 right-4 left-4 {{ $isRtl ? 'sm:left-auto text-right' : 'sm:left-auto text-left' }} sm:w-96 z-50 rounded-2xl border border-gray-200 bg-white shadow-xl p-4 transition-all"
        role="status"
        aria-live="polite"
    >
        <div class="flex items-start justify-between gap-3">
            <div class="space-y-1">
                <p id="sales-push-toast-title" class="text-sm font-bold text-gray-900"></p>
                <p id="sales-push-toast-body" class="text-xs text-gray-700 leading-relaxed"></p>
            </div>
            <button
                id="sales-push-toast-close"
                type="button"
                class="text-gray-400 hover:text-gray-700 p-1 rounded-lg shrink-0"
                aria-label="{{ __('sales.nav.close') }}"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
        <button
            id="sales-push-toast-action"
            type="button"
            class="hidden mt-3 w-full px-3 py-2 rounded-xl text-xs font-bold text-red-700 bg-white border border-red-200 hover:bg-red-50 transition-colors cursor-pointer"
        ></button>
    </div>

    <script src="{{ asset('js/sales-push.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof window.initSalesPushManager === 'function') {
                window.initSalesPushManager({
                    vapidPublicKey: @json(config('webpush.vapid.public_key')),
                    storeUrl: @json(route('sales.push-subscriptions.store')),
                    destroyUrl: @json(route('sales.push-subscriptions.destroy')),
                    swUrl: @json(asset('sw.js')),
                    i18n: @json(__('sales.push')),
                });
            }
        });
    </script>
    @endauth

</body>
</html>
