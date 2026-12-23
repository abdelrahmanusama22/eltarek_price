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

    <!-- My Vehicle Reservations & Holds Section -->
    <div id="reservations" @if(! $uploadingReservationId) wire:poll.15s="refreshLiveReservations" @endif class="space-y-6 pt-2">
        <!-- Reservation KPIs -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-2xl border border-amber-200/80 shadow-xs p-4 flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold text-gray-500">{{ __('sales.reservations.kpi_active_holds') }}</p>
                    <p class="text-2xl font-extrabold text-amber-600 tabular-nums mt-1">{{ $reservationKpis['on_hold'] }}</p>
                </div>
                <span class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
            </div>

            <div class="bg-white rounded-2xl border border-blue-200/80 shadow-xs p-4 flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold text-gray-500">{{ __('sales.reservations.kpi_pending_approval') }}</p>
                    <p class="text-2xl font-extrabold text-blue-600 tabular-nums mt-1">{{ $reservationKpis['pending_approval'] }}</p>
                </div>
                <span class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </span>
            </div>

            <div class="bg-white rounded-2xl border border-emerald-200/80 shadow-xs p-4 flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold text-gray-500">{{ __('sales.reservations.kpi_booked') }}</p>
                    <p class="text-2xl font-extrabold text-emerald-600 tabular-nums mt-1">{{ $reservationKpis['booked'] }}</p>
                </div>
                <span class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs p-4 flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold text-gray-500">{{ __('sales.reservations.kpi_closed') }}</p>
                    <p class="text-2xl font-extrabold text-gray-700 tabular-nums mt-1">{{ $reservationKpis['closed'] }}</p>
                </div>
                <span class="w-10 h-10 rounded-xl bg-gray-100 text-gray-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                    </svg>
                </span>
            </div>
        </div>

        <!-- Reservations List Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-5 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-gray-900">{{ __('sales.reservations.my_reservations_title') }}</h2>
                    <p class="text-xs text-gray-500 mt-0.5">{{ __('sales.reservations.my_reservations_subtitle') }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach([
                        'all' => __('sales.reservations.filter_all'),
                        \App\Models\VehicleReservation::STATUS_ON_HOLD => __('sales.reservations.statuses.on_hold'),
                        \App\Models\VehicleReservation::STATUS_PENDING_APPROVAL => __('sales.reservations.statuses.pending_approval'),
                        \App\Models\VehicleReservation::STATUS_BOOKED => __('sales.reservations.statuses.booked'),
                        'closed' => __('sales.reservations.filter_closed'),
                    ] as $filterKey => $filterLabel)
                        <button
                            type="button"
                            wire:click="$set('reservationStatusFilter', '{{ $filterKey }}')"
                            class="px-3 py-1.5 rounded-full text-xs font-semibold transition-colors cursor-pointer {{ $reservationStatusFilter === $filterKey ? 'bg-primary text-white shadow-xs' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}"
                        >
                            {{ $filterLabel }}
                        </button>
                    @endforeach
                </div>
            </div>

            @if($reservationStatusMessage)
                <div class="mx-6 mt-4 rounded-xl border px-4 py-3 text-sm font-bold {{ $reservationStatusType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-red-50 border-red-200 text-red-900' }}" role="status">
                    {{ $reservationStatusMessage }}
                </div>
            @endif

            <div class="p-6">
                @if($reservations->isEmpty())
                    <div class="text-center py-10">
                        <p class="text-sm font-semibold text-gray-600">{{ __('sales.reservations.empty_title') }}</p>
                        <p class="text-xs text-gray-400 mt-1">{{ __('sales.reservations.empty_subtitle') }}</p>
                    </div>
                @else
                    <div class="space-y-4">
                        @foreach($reservations as $reservation)
                            @php
                                $statusBadgeClass = match($reservation->status) {
                                    \App\Models\VehicleReservation::STATUS_ON_HOLD => 'bg-amber-50 text-amber-800 border-amber-200',
                                    \App\Models\VehicleReservation::STATUS_PENDING_APPROVAL => 'bg-blue-50 text-blue-800 border-blue-200',
                                    \App\Models\VehicleReservation::STATUS_BOOKED => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                    \App\Models\VehicleReservation::STATUS_REJECTED => 'bg-red-50 text-red-800 border-red-200',
                                    \App\Models\VehicleReservation::STATUS_CANCELLED => 'bg-rose-50 text-rose-800 border-rose-200',
                                    default => 'bg-gray-100 text-gray-700 border-gray-200',
                                };
                            @endphp
                            <div class="rounded-2xl border border-gray-200 p-4 sm:p-5 hover:border-gray-300 transition-colors">
                                <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                                    <div class="space-y-2.5 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs font-mono font-bold text-gray-500">#{{ $reservation->id }}</span>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $statusBadgeClass }}">
                                                {{ __('sales.reservations.statuses.' . $reservation->status) }}
                                            </span>
                                            @if($reservation->isOverdue())
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-red-100 text-red-800 border border-red-200">
                                                    {{ __('sales.reservations.overdue_badge') }}
                                                </span>
                                            @endif
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700 border border-gray-200">
                                                {{ __('sales.reservations.payment_types.' . $reservation->payment_type) }}
                                            </span>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-base font-bold text-gray-900">
                                                {{ $reservation->vehicleLabel() }}
                                            </h3>
                                            @if($reservation->model_sales_code_snapshot)
                                                <span class="text-xs font-mono text-gray-500 bg-gray-100 px-2 py-0.5 rounded" dir="ltr">
                                                    {{ $reservation->model_sales_code_snapshot }}
                                                </span>
                                            @endif
                                        </div>

                                        <div class="flex flex-wrap items-center gap-3 text-xs text-gray-600">
                                            <span class="inline-flex items-center gap-1.5 font-semibold text-gray-800">
                                                <span class="w-3.5 h-3.5 rounded-full border border-gray-300 shrink-0" style="background-color: {{ $reservation->color_code ?: '#FFFFFF' }}"></span>
                                                {{ $reservation->color_name }}
                                                @if($reservation->interior_color)
                                                    <span class="text-gray-400 font-normal">({{ $reservation->interior_color }})</span>
                                                @endif
                                            </span>
                                            @if($reservation->selected_offer_title)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-semibold">
                                                    {{ __('sales.reservations.offer_prefix') }}: {{ $reservation->selected_offer_title }}
                                                </span>
                                            @endif
                                            @if($reservation->expires_at && $reservation->status === \App\Models\VehicleReservation::STATUS_ON_HOLD)
                                                <span class="text-gray-500">
                                                    {{ __('sales.reservations.hold_expires_at', ['date' => $reservation->expires_at->format('Y-m-d H:i')]) }}
                                                </span>
                                            @endif
                                        </div>

                                        @if($reservation->notes)
                                            <p class="text-xs text-gray-600 bg-gray-50 rounded-lg px-3 py-2 border border-gray-100">
                                                <span class="font-semibold">{{ __('sales.reservations.notes_label') }}:</span> {{ $reservation->notes }}
                                            </p>
                                        @endif

                                        @if($reservation->release_reason)
                                            <p class="text-xs text-red-700 bg-red-50 rounded-lg px-3 py-2 border border-red-100">
                                                <span class="font-semibold">{{ __('sales.reservations.release_reason_label') }}:</span> {{ $reservation->release_reason }}
                                            </p>
                                        @endif
                                    </div>

                                    <!-- Price Snapshot & Actions -->
                                    <div class="flex flex-col sm:items-end justify-between gap-3 shrink-0">
                                        <div class="bg-gray-50 border border-gray-200 rounded-xl px-3.5 py-2.5 text-xs space-y-1 min-w-[210px]">
                                            <div class="flex items-center justify-between gap-4 text-gray-500">
                                                <span>{{ __('sales.detail.official_price') }}</span>
                                                <span class="font-semibold tabular-nums" dir="ltr">{{ number_format((float) $reservation->official_price_snapshot, 2) }}</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-4 text-gray-500">
                                                <span>{{ __('sales.detail.execution_price') }}</span>
                                                <span class="font-semibold tabular-nums" dir="ltr">{{ number_format((float) $reservation->execution_price_snapshot, 2) }}</span>
                                            </div>
                                            @if($reservation->offer_price_snapshot !== null)
                                                <div class="flex items-center justify-between gap-4 text-indigo-700">
                                                    <span class="font-semibold">{{ __('sales.reservations.locked_offer_price') }}</span>
                                                    <span class="font-bold tabular-nums" dir="ltr">{{ number_format((float) $reservation->offer_price_snapshot, 2) }}</span>
                                                </div>
                                            @endif
                                            <div class="flex items-center justify-between gap-4 pt-1 border-t border-gray-200 text-gray-900">
                                                <span class="font-bold">{{ __('sales.reservations.final_locked_price') }}</span>
                                                <span class="font-extrabold text-primary tabular-nums" dir="ltr">{{ number_format((float) $reservation->final_price_snapshot, 2) }} {{ __('sales.currency') }}</span>
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2">
                                            @if($reservation->canSubmitBookingForm())
                                                <button
                                                    type="button"
                                                    wire:click="openUploadBookingForm({{ $reservation->id }})"
                                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold shadow-xs transition-colors cursor-pointer"
                                                >
                                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                                    </svg>
                                                    <span>{{ __('sales.reservations.submit_booking_form_btn') }}</span>
                                                </button>
                                            @endif

                                            @if($reservation->booking_form_path)
                                                <a
                                                    href="{{ route('sales.reservations.booking-form', ['reservation' => $reservation->id, 'preview' => 1]) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 text-xs font-semibold transition-colors"
                                                >
                                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                    </svg>
                                                    <span>{{ __('sales.reservations.view_booking_form_btn') }}</span>
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <!-- Personal Reservation Audit Activity -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100">
                <h2 class="text-base font-bold text-gray-900">{{ __('sales.reservations.audit_title') }}</h2>
                <p class="text-xs text-gray-500 mt-0.5">{{ __('sales.reservations.audit_subtitle') }}</p>
            </div>
            <div class="p-6">
                @if($reservationActivities->isEmpty())
                    <p class="text-xs text-gray-500">{{ __('sales.reservations.audit_empty') }}</p>
                @else
                    <ol class="divide-y divide-gray-100 text-xs">
                        @foreach($reservationActivities as $activity)
                            @php
                                $eventKey = (string) ($activity->event ?: $activity->description);
                                $props = is_array($activity->properties?->toArray()) ? $activity->properties->toArray() : [];
                            @endphp
                            <li class="py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono font-bold text-gray-500">#{{ $activity->subject_id }}</span>
                                    <span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-800 font-semibold">
                                        {{ __('sales.reservations.audit_actions.' . $eventKey) }}
                                    </span>
                                    @if(!empty($props['color_name']))
                                        <span class="text-gray-600">{{ $props['color_name'] }}</span>
                                    @endif
                                    @if(!empty($props['release_reason']))
                                        <span class="text-red-600">— {{ $props['release_reason'] }}</span>
                                    @endif
                                </div>
                                <span class="text-gray-400 shrink-0" dir="ltr">
                                    {{ $activity->created_at?->format('Y-m-d H:i') }}
                                </span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>
    </div>

    <!-- Submit Booking Form Modal -->
    @if($uploadingReservationId && $uploadingReservation)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-950/60 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            aria-labelledby="upload-booking-form-title"
        >
            <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-md overflow-hidden">
                <div class="bg-primary px-6 py-4 flex items-center justify-between gap-3">
                    <div>
                        <h3 id="upload-booking-form-title" class="text-base font-bold text-white">
                            {{ __('sales.reservations.upload_modal_title') }}
                        </h3>
                        <p class="text-xs text-red-100 mt-0.5">
                            #{{ $uploadingReservation->id }} — {{ $uploadingReservation->vehicleLabel() }} ({{ $uploadingReservation->color_name }})
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeUploadBookingForm"
                        class="text-white/80 hover:text-white p-1 rounded-lg transition-colors cursor-pointer"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="submitBookingForm" class="p-6 space-y-5">
                    <div>
                        <label for="booking-form-file" class="block text-sm font-semibold text-gray-700 mb-2">
                            {{ __('sales.reservations.booking_form_file_label') }} <span class="text-primary">*</span>
                        </label>
                        <input
                            id="booking-form-file"
                            type="file"
                            wire:model="bookingFormFile"
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                            required
                            class="block w-full text-sm text-gray-700 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-primary hover:file:bg-red-100 border border-gray-300 rounded-xl p-2"
                        />
                        <p class="text-[11px] text-gray-500 mt-1.5">{{ __('sales.reservations.booking_form_hint') }}</p>
                        @error('bookingFormFile')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                        <div wire:loading wire:target="bookingFormFile" class="mt-2 text-xs font-semibold text-blue-600">
                            {{ __('sales.reservations.uploading_file') }}
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                        <button
                            type="button"
                            wire:click="closeUploadBookingForm"
                            class="px-4 py-2.5 rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 font-semibold text-sm transition-colors cursor-pointer"
                        >
                            {{ __('sales.reservations.cancel_btn') }}
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-sm shadow-sm transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <span wire:loading.remove wire:target="submitBookingForm">{{ __('sales.reservations.upload_submit_btn') }}</span>
                            <span wire:loading wire:target="submitBookingForm">{{ __('sales.reservations.submitting') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
