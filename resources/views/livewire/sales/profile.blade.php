<div class="space-y-6">
    <!-- Header Banner -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-primary px-6 py-6 sm:px-8 sm:py-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-white text-xs font-semibold mb-2">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                    <span>{{ __('sales.profile.badge') }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-bold text-white tracking-tight">{{ __('sales.profile.title') }}</h1>
                <p class="text-red-100 mt-1 text-sm sm:text-base">
                    {{ __('sales.profile.subtitle') }}
                </p>
            </div>
            <div class="self-start sm:self-center">
                <a
                    href="{{ route('sales.dashboard') }}"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white font-semibold text-sm border border-white/25 transition-colors"
                >
                    <span>{{ __('sales.profile.back_home') }}</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Feedback Alert -->
    @if($statusMessage)
        <div
            class="rounded-2xl border px-5 py-4 {{ $statusType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-blue-50 border-blue-200 text-blue-900' }}"
            role="status"
        >
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 mt-0.5 shrink-0 {{ $statusType === 'success' ? 'text-emerald-600' : 'text-blue-600' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    @if($statusType === 'success')
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    @else
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    @endif
                </svg>
                <div class="space-y-1">
                    <p class="text-sm font-bold">{{ $statusMessage }}</p>
                    @if(!empty($lastUpdatedSummary))
                        <ul class="text-xs space-y-0.5 list-disc list-inside opacity-90">
                            @foreach($lastUpdatedSummary as $line)
                                <li>{{ $line }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Account Summary Card -->
        <div class="lg:col-span-4 bg-white rounded-2xl shadow-sm border border-gray-200 p-6 space-y-5">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-primary to-primary-dark text-white flex items-center justify-center text-2xl font-black shadow-sm shrink-0">
                    {{ mb_strtoupper(mb_substr($salesUser->name, 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <h2 class="text-lg font-bold text-gray-900 truncate">{{ $salesUser->name }}</h2>
                    <p class="text-xs text-gray-500 truncate" dir="ltr">{{ $salesUser->email }}</p>
                </div>
            </div>

            <dl class="divide-y divide-gray-100 text-sm border-t border-gray-100 pt-2">
                <div class="py-3 flex items-center justify-between gap-2">
                    <dt class="text-gray-500">{{ __('sales.profile.account_status') }}</dt>
                    <dd>
                        @if($salesUser->is_approved)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                {{ __('sales.profile.status_active') }}
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                {{ __('sales.profile.status_pending') }}
                            </span>
                        @endif
                    </dd>
                </div>

                <div class="py-3 flex items-center justify-between gap-2">
                    <dt class="text-gray-500">{{ __('sales.profile.username') }}</dt>
                    <dd class="font-semibold text-gray-900" dir="ltr">{{ $salesUser->username }}</dd>
                </div>

                <div class="py-3 flex items-center justify-between gap-2">
                    <dt class="text-gray-500">{{ __('sales.profile.branch') }}</dt>
                    <dd class="font-semibold text-gray-900">{{ $salesUser->branch?->name ?? __('sales.profile.unassigned') }}</dd>
                </div>

                <div class="py-3 flex items-center justify-between gap-2">
                    <dt class="text-gray-500">{{ __('sales.profile.phone') }}</dt>
                    <dd class="font-semibold text-gray-900" dir="ltr">{{ $salesUser->phone ?: '—' }}</dd>
                </div>

                @if($salesUser->updated_at)
                <div class="py-3 flex items-center justify-between gap-2">
                    <dt class="text-gray-500">{{ __('sales.profile.last_updated') }}</dt>
                    <dd class="text-xs font-medium text-gray-600">{{ $salesUser->updated_at->diffForHumans() }}</dd>
                </div>
                @endif
            </dl>
        </div>

        <!-- Edit Profile & Change Password -->
        <div class="lg:col-span-8 space-y-6">
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 sm:p-8">
            <div class="border-b border-gray-100 pb-4 mb-6">
                <h2 class="text-lg font-bold text-gray-900">{{ __('sales.profile.edit_title') }}</h2>
                <p class="text-xs text-gray-500 mt-1">{{ __('sales.profile.edit_subtitle') }}</p>
            </div>

            <form wire:submit="save" class="space-y-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <!-- Full Name -->
                    <div>
                        <label for="profile-name" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.profile.full_name') }} <span class="text-primary">*</span>
                        </label>
                        <input
                            id="profile-name"
                            type="text"
                            wire:model.defer="name"
                            required
                            class="w-full rounded-xl border @error('name') border-red-400 bg-red-50/30 @else border-gray-300 @enderror px-4 py-3 text-sm font-medium text-gray-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                        @error('name')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Email -->
                    <div>
                        <label for="profile-email" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.profile.email') }} <span class="text-primary">*</span>
                        </label>
                        <input
                            id="profile-email"
                            type="email"
                            dir="ltr"
                            wire:model.defer="email"
                            required
                            class="w-full rounded-xl border @error('email') border-red-400 bg-red-50/30 @else border-gray-300 @enderror px-4 py-3 text-sm font-medium text-gray-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                        @error('email')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Username -->
                    <div>
                        <label for="profile-username" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.profile.username') }} <span class="text-primary">*</span>
                        </label>
                        <input
                            id="profile-username"
                            type="text"
                            dir="ltr"
                            wire:model.defer="username"
                            required
                            class="w-full rounded-xl border @error('username') border-red-400 bg-red-50/30 @else border-gray-300 @enderror px-4 py-3 text-sm font-medium text-gray-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                        @error('username')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Phone -->
                    <div>
                        <label for="profile-phone" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.profile.phone') }}
                        </label>
                        <input
                            id="profile-phone"
                            type="tel"
                            dir="ltr"
                            wire:model.defer="phone"
                            placeholder="010XXXXXXXX"
                            class="w-full rounded-xl border @error('phone') border-red-400 bg-red-50/30 @else border-gray-300 @enderror px-4 py-3 text-sm font-medium text-gray-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                        @error('phone')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Branch -->
                    <div class="sm:col-span-2">
                        <label for="profile-branch" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.profile.branch') }}
                        </label>
                        <select
                            id="profile-branch"
                            wire:model.defer="branch_id"
                            class="w-full rounded-xl border @error('branch_id') border-red-400 bg-red-50/30 @else border-gray-300 @enderror px-4 py-3 text-sm font-medium text-gray-900 bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        >
                            <option value="">{{ __('sales.profile.select_branch') }}</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        @error('branch_id')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-sm shadow-sm transition-colors cursor-pointer disabled:opacity-60"
                    >
                        <svg wire:loading.remove wire:target="save" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        <svg wire:loading wire:target="save" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <span>{{ __('sales.profile.save_btn') }}</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Change Password Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 sm:p-8">
            <div class="border-b border-gray-100 pb-4 mb-6 flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-lg font-bold text-gray-900">{{ __('sales.profile.password_title') }}</h2>
                    <p class="text-xs text-gray-500 mt-1">{{ __('sales.profile.password_subtitle') }}</p>
                </div>
                <span class="w-10 h-10 rounded-xl bg-red-50 text-primary flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </span>
            </div>

            @if($passwordStatusMessage)
                <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-900 flex items-center gap-2.5 text-sm font-bold" role="status">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>{{ $passwordStatusMessage }}</span>
                </div>
            @endif

            <form wire:submit="updatePassword" class="space-y-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <!-- Current Password -->
                    <div class="sm:col-span-2">
                        <label for="profile-current-password" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.profile.current_password') }} <span class="text-primary">*</span>
                        </label>
                        <input
                            id="profile-current-password"
                            type="password"
                            dir="ltr"
                            autocomplete="current-password"
                            wire:model.defer="current_password"
                            required
                            class="w-full rounded-xl border @error('current_password') border-red-400 bg-red-50/30 @else border-gray-300 @enderror px-4 py-3 text-sm font-medium text-gray-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                        @error('current_password')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- New Password -->
                    <div>
                        <label for="profile-new-password" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.profile.new_password') }} <span class="text-primary">*</span>
                        </label>
                        <input
                            id="profile-new-password"
                            type="password"
                            dir="ltr"
                            autocomplete="new-password"
                            wire:model.defer="new_password"
                            required
                            class="w-full rounded-xl border @error('new_password') border-red-400 bg-red-50/30 @else border-gray-300 @enderror px-4 py-3 text-sm font-medium text-gray-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                        @error('new_password')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Confirm New Password -->
                    <div>
                        <label for="profile-new-password-confirmation" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.profile.confirm_new_password') }} <span class="text-primary">*</span>
                        </label>
                        <input
                            id="profile-new-password-confirmation"
                            type="password"
                            dir="ltr"
                            autocomplete="new-password"
                            wire:model.defer="new_password_confirmation"
                            required
                            class="w-full rounded-xl border border-gray-300 px-4 py-3 text-sm font-medium text-gray-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                    </div>
                </div>

                <div class="pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-gray-900 hover:bg-gray-800 text-white font-bold text-sm shadow-sm transition-colors cursor-pointer disabled:opacity-60"
                    >
                        <svg wire:loading.remove wire:target="updatePassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                        <svg wire:loading wire:target="updatePassword" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <span>{{ __('sales.profile.update_password_btn') }}</span>
                    </button>
                </div>
            </form>
        </div>
        </div>
    </div>
</div>
