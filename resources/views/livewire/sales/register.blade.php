@php
    $isRtl = app()->getLocale() === 'ar';
    $nextLocale = $isRtl ? 'en' : 'ar';
    $nextLocaleLabel = $isRtl ? __('sales.nav.switch_to_en') : __('sales.nav.switch_to_ar');
@endphp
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

        <h1 class="text-2xl font-bold text-white tracking-tight">{{ __('sales.auth.register_title') }}</h1>
        <p class="text-red-100 mt-2 text-sm font-medium tracking-wide">{{ __('sales.auth.register_subtitle') }}</p>
    </div>

    <!-- Form Section -->
    <div class="p-8">
        @if ($registered)
            <div class="bg-green-50 {{ $isRtl ? 'border-r-4' : 'border-l-4' }} border-green-500 text-green-700 p-4 rounded text-sm mb-6 shadow-sm">
                <p class="font-medium">{{ __('sales.auth.reg_success_title') }}</p>
                <p class="mt-1">{{ __('sales.auth.reg_success_body') }}</p>
                <div class="mt-4">
                    <a href="{{ route('sales.login') }}" class="text-green-700 font-bold hover:underline">{{ __('sales.auth.return_to_login') }}</a>
                </div>
            </div>
        @else
            <form wire:submit.prevent="register" class="space-y-4" x-data="passwordCheck({{ \Illuminate\Support\Js::from([
                'weak'     => __('sales.auth.pw_weak'),
                'medium'   => __('sales.auth.pw_medium'),
                'strong'   => __('sales.auth.pw_strong'),
                'match'    => __('sales.auth.passwords_match'),
                'mismatch' => __('sales.auth.passwords_mismatch'),
            ]) }})">

                <!-- Name -->
                <div>
                    <label for="name" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('sales.auth.full_name') }}</label>
                    <input type="text" id="name" wire:model="name" required autofocus
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary placeholder-gray-400 @error('name') border-red-500 @enderror">
                    @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <!-- Email -->
                <div>
                    <label for="email" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('sales.auth.email') }}</label>
                    <input type="email" id="email" dir="ltr" wire:model="email" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary placeholder-gray-400 @error('email') border-red-500 @enderror">
                    @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <!-- Phone -->
                <div>
                    <label for="phone" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('sales.auth.phone') }}</label>
                    <input type="text" id="phone" dir="ltr" wire:model="phone" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary placeholder-gray-400 @error('phone') border-red-500 @enderror">
                    @error('phone') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <!-- Branch -->
                <div>
                    <label for="branch_id" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('sales.auth.branch') }}</label>
                    <select id="branch_id" wire:model="branch_id" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary bg-white @error('branch_id') border-red-500 @enderror">
                        <option value="">{{ __('sales.auth.select_branch') }}</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                    @error('branch_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <!-- Password -->
                <div>
                    <label for="password" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('sales.auth.password') }}</label>
                    <input type="password" id="password" dir="ltr" wire:model="password" @input="password = $event.target.value; checkStrength()" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary placeholder-gray-400 @error('password') border-red-500 @enderror">
                    
                    <!-- Strength Meter UI -->
                    <div x-cloak x-show="password.length > 0" class="mt-2 text-sm font-medium" :class="strengthColor" x-text="strengthText"></div>
                    @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <!-- Confirm Password -->
                <div>
                    <label for="password_confirmation" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('sales.auth.confirm_password') }}</label>
                    <input type="password" id="password_confirmation" dir="ltr" wire:model="password_confirmation" @input="password_confirmation = $event.target.value" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary placeholder-gray-400 @error('password_confirmation') border-red-500 @enderror">
                    
                    <!-- Match Indicator UI -->
                    <div x-cloak x-show="password_confirmation.length > 0" class="mt-2 text-sm font-medium" 
                        :class="password === password_confirmation ? 'text-green-600' : 'text-red-600'" 
                        x-text="password === password_confirmation ? labels.match : labels.mismatch">
                    </div>
                    @error('password_confirmation') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <!-- Submit -->
                <button type="submit"
                    class="w-full flex justify-center py-3 px-4 border border-transparent rounded-lg shadow-sm text-sm font-bold text-white bg-primary hover:bg-gradient-to-r hover:from-primary hover:to-primary-dark transition-all duration-300 mt-4 cursor-pointer">
                    {{ __('sales.auth.register_btn') }}
                </button>

                <div class="text-center mt-4 text-sm text-gray-600">
                    {{ __('sales.auth.have_account') }} <a href="{{ route('sales.login') }}" class="text-primary hover:underline font-bold">{{ __('sales.auth.login_here') }}</a>
                </div>
            </form>
        @endif
    </div>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('passwordCheck', (labels) => ({
            labels: labels || {},
            password: '',
            password_confirmation: '',
            strengthText: '',
            strengthColor: '',
            checkStrength() {
                let strength = 0;
                if (this.password.length >= 8) strength += 1;
                if (this.password.match(/[a-z]/) && this.password.match(/[A-Z]/)) strength += 1;
                if (this.password.match(/\d/)) strength += 1;
                if (this.password.match(/[^a-zA-Z\d]/)) strength += 1;

                if (strength <= 1) {
                    this.strengthText = this.labels.weak || 'Weak Password';
                    this.strengthColor = 'text-red-500';
                } else if (strength === 2 || strength === 3) {
                    this.strengthText = this.labels.medium || 'Medium Password';
                    this.strengthColor = 'text-yellow-500';
                } else if (strength >= 4) {
                    this.strengthText = this.labels.strong || 'Strong Password';
                    this.strengthColor = 'text-green-500';
                }
            }
        }));
    });
</script>
