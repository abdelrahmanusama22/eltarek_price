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
    <title>{{ __('sales.auth.login_title') }}</title>
    @include('partials.app-styles')
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: {{ $isRtl ? "'Cairo', 'Inter', sans-serif" : "'Inter', 'Cairo', sans-serif" }}; }</style>
</head>
<body class="bg-gray-50 flex items-center justify-center min-h-screen p-4">

    <div class="max-w-md w-full bg-white rounded-2xl shadow-xl overflow-hidden border border-gray-100 animate-fade-in-down">
        
        <!-- Header Section -->
        <div class="bg-primary px-8 py-10 text-center relative">
            <form method="POST" action="{{ route('sales.locale.switch') }}" class="absolute top-4 {{ $isRtl ? 'left-4' : 'right-4' }} m-0">
                @csrf
                <input type="hidden" name="locale" value="{{ $nextLocale }}">
                <button
                    type="submit"
                    data-sales-locale-switcher
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/15 hover:bg-white/25 text-white text-xs font-bold border border-white/25 transition-colors cursor-pointer"
                    aria-label="{{ __('sales.nav.switch_lang_aria') }}"
                >
                    <span>{{ $nextLocaleLabel }}</span>
                </button>
            </form>

            <img src="{{ asset('images/logo (2).png') }}" alt="{{ __('sales.nav.brand_logo_alt') }}" class="h-12 w-auto mx-auto object-contain bg-white p-1 rounded mb-4 shadow-md">
            <h1 class="text-2xl font-bold text-white tracking-tight">{{ __('sales.nav.brand_name') }}</h1>
            <p class="text-red-100 mt-2 text-sm font-medium tracking-wide uppercase">{{ __('sales.nav.portal_subtitle') }}</p>
        </div>

        <!-- Form Section -->
        <div class="p-8">
            <form method="POST" action="{{ route('sales.login.post') }}" class="space-y-6">
                @csrf
                
                @if ($errors->any())
                    <div class="bg-red-50 {{ $isRtl ? 'border-r-4' : 'border-l-4' }} border-primary text-primary-dark p-4 rounded text-sm mb-6 shadow-sm">
                        <ul class="list-disc list-inside space-y-1 font-medium">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <!-- Email -->
                <div>
                    <label for="email" class="block text-sm font-semibold text-gray-700 mb-2">{{ __('sales.auth.email') }}</label>
                    <input type="email" name="email" id="email" dir="ltr" value="{{ old('email') }}" required autofocus
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary focus:scale-[1.02] hover:shadow-md transition-all duration-300 placeholder-gray-400"
                        placeholder="you@eltarek.com">
                </div>

                <!-- Password -->
                <div>
                    <label for="password" class="block text-sm font-semibold text-gray-700 mb-2">{{ __('sales.auth.password') }}</label>
                    <input type="password" name="password" id="password" dir="ltr" required
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary focus:scale-[1.02] hover:shadow-md transition-all duration-300 placeholder-gray-400"
                        placeholder="••••••••">
                </div>
                
                <!-- Remember Me -->
                <div class="flex items-center gap-2">
                    <input id="remember" name="remember" type="checkbox" class="h-4 w-4 text-primary focus:ring-primary border-gray-300 rounded">
                    <label for="remember" class="block text-sm text-gray-600">
                        {{ __('sales.auth.remember_me') }}
                    </label>
                </div>

                <!-- Submit -->
                <button type="submit"
                    class="w-full flex justify-center py-3 px-4 border border-transparent rounded-lg shadow-sm text-sm font-bold text-white bg-primary hover:bg-gradient-to-r hover:from-primary hover:to-primary-dark hover:-translate-y-1 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary transition-all duration-300 mt-2 cursor-pointer">
                    {{ __('sales.auth.sign_in') }}
                </button>

                <!-- Registration Link -->
                <div class="mt-4 text-center text-sm text-gray-600">
                    {{ __('sales.auth.no_account') }}
                    <a href="{{ route('sales.register') }}" class="font-medium text-primary hover:text-primary-dark hover:underline transition-colors duration-200">
                        {{ __('sales.auth.register_here') }}
                    </a>
                </div>
            </form>
        </div>

        <div class="bg-gray-50 px-8 py-4 border-t border-gray-100 text-center">
            <p class="text-xs text-gray-400">{{ __('sales.nav.copyright') }}</p>
        </div>
    </div>

</body>
</html>
