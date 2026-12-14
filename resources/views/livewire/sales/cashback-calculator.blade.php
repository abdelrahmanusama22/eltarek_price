@php
    $isRtl = app()->getLocale() === 'ar';
@endphp
<div
    x-data="cashbackCalculator({
        vehicles: {{ Js::from($vehicles) }},
        quickTenures: {{ Js::from($quickTenures) }},
        defaults: {{ Js::from($defaults) }},
        whatsAppConfig: {{ Js::from($whatsAppConfig) }},
        initialCarId: {{ Js::from($selectedCarId) }},
        initialCarPrice: {{ Js::from($initialCarPrice) }},
        initialVehicleLabel: {{ Js::from($initialVehicleLabel) }},
        i18n: {{ Js::from(__('sales.calculator')) }},
    })"
    class="space-y-6"
>
    <!-- Header Banner -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-primary px-6 py-6 sm:px-8 sm:py-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-white text-xs font-semibold mb-2">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    </svg>
                    <span>{{ __('sales.calculator.badge') }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-bold text-white tracking-tight">{{ __('sales.calculator.title') }}</h1>
                <p class="text-red-100 mt-1 text-sm sm:text-base">
                    {{ __('sales.calculator.subtitle') }}
                </p>
            </div>

            <div class="flex items-center gap-3 self-start sm:self-center">
                <button
                    type="button"
                    @click="clearAll()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white/15 hover:bg-white/25 text-white font-semibold text-sm border border-white/25 transition-colors cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span>{{ __('sales.calculator.clear_all') }}</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Main 2-Column Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- Inputs Column -->
        <div class="lg:col-span-7 space-y-6">

            <!-- 1. Vehicle Selector / Prefill -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 sm:p-6">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <label class="text-sm font-bold text-gray-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <span>{{ __('sales.calculator.vehicle_selector') }}</span>
                    </label>
                    <span class="text-xs text-gray-400">{{ __('sales.calculator.vehicle_prefill') }}</span>
                </div>

                <div class="relative" @click.outside="dropdownOpen = false">
                    <div class="relative">
                        <input
                            type="text"
                            x-model="vehicleSearch"
                            @focus="dropdownOpen = true"
                            @input="dropdownOpen = true"
                            placeholder="{{ __('sales.calculator.vehicle_search_ph') }}"
                            class="w-full rounded-xl border border-gray-300 bg-gray-50/50 px-4 py-3 text-sm text-gray-900 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                        <button
                            type="button"
                            x-show="vehicleSearch !== '' || selectedVehicle"
                            x-cloak
                            @click="clearVehicleSelection()"
                            class="absolute {{ $isRtl ? 'left-3' : 'right-3' }} top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700 p-1"
                            title="{{ __('sales.calculator.clear_vehicle') }}"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Search Results Dropdown -->
                    <div
                        x-show="dropdownOpen && filteredVehicles.length > 0"
                        x-cloak
                        x-transition
                        class="absolute z-30 mt-2 w-full max-h-64 overflow-y-auto rounded-xl bg-white border border-gray-200 shadow-xl divide-y divide-gray-100"
                    >
                        <template x-for="v in filteredVehicles" :key="v.id + '_' + v.sales_code">
                            <button
                                type="button"
                                @click="selectVehicle(v)"
                                class="w-full {{ $isRtl ? 'text-right' : 'text-left' }} px-4 py-3 hover:bg-red-50/70 transition-colors flex items-center justify-between gap-3 cursor-pointer"
                            >
                                <div class="min-w-0">
                                    <div class="text-sm font-semibold text-gray-900 truncate" x-text="v.sales_code || v.model"></div>
                                    <div class="text-xs text-gray-500 truncate" x-text="[v.brand, v.model, v.year].filter(Boolean).join(' • ')"></div>
                                </div>
                                <div class="shrink-0 text-left" dir="ltr">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-gray-100 text-gray-900 font-bold text-xs tabular-nums" x-text="formatInt(v.price) + ' EGP'"></span>
                                </div>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Selected Vehicle Pill -->
                <div
                    x-show="selectedVehicleLabel !== ''"
                    x-cloak
                    class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-red-50 border border-red-100 px-3.5 py-2 text-xs text-red-900"
                >
                    <div class="flex items-center gap-2 font-semibold">
                        <span class="w-2 h-2 rounded-full bg-primary"></span>
                        <span x-text="selectedVehicleLabel"></span>
                    </div>
                    <template x-if="selectedVehicle && selectedVehicle.official_price > 0 && selectedVehicle.official_price !== selectedVehicle.price">
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="applyPrice(selectedVehicle.price)"
                                class="px-2 py-0.5 rounded bg-white border border-red-200 hover:bg-primary hover:text-white transition-colors font-medium cursor-pointer"
                            >
                                {{ __('sales.calculator.total_label') }} <span dir="ltr" x-text="formatInt(selectedVehicle.price)"></span>
                            </button>
                            <button
                                type="button"
                                @click="applyPrice(selectedVehicle.official_price)"
                                class="px-2 py-0.5 rounded bg-white border border-red-200 hover:bg-primary hover:text-white transition-colors font-medium cursor-pointer"
                            >
                                {{ __('sales.calculator.official_label') }} <span dir="ltr" x-text="formatInt(selectedVehicle.official_price)"></span>
                            </button>
                        </div>
                    </template>
                </div>
            </div>

            <!-- 2. Vehicle Price & Down Payment -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 sm:p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-bold text-gray-900">{{ __('sales.calculator.price_dp_section') }}</h2>
                    <span class="text-xs font-medium text-gray-400">{{ __('sales.calculator.price_dp_sub') }}</span>
                </div>

                <!-- Car Price (TextBox1) -->
                <div>
                    <label for="cb-car-price" class="flex items-center justify-between text-sm font-semibold text-gray-700 mb-1.5">
                        <span>{{ __('sales.calculator.car_price') }} <span class="text-primary">*</span></span>
                        <span class="text-xs font-normal text-gray-400">{{ __('sales.calculator.car_price_sub') }}</span>
                    </label>
                    <div class="relative">
                        <input
                            id="cb-car-price"
                            type="text"
                            inputmode="decimal"
                            dir="ltr"
                            x-model="carPriceInput"
                            @input="onCarPriceInput()"
                            @blur="formatCarPriceOnBlur()"
                            placeholder="1,500,000"
                            class="w-full rounded-xl border border-gray-300 px-4 py-3 pl-16 text-lg font-bold text-gray-900 tabular-nums focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-xs font-bold text-gray-400">EGP</span>
                    </div>
                </div>

                <!-- Down Payment % (TextBox2) & Value (TextBox3) 2-Way Sync -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="cb-dp-pct" class="flex items-center justify-between text-sm font-semibold text-gray-700 mb-1.5">
                            <span>{{ __('sales.calculator.dp_percent') }}</span>
                            <span class="text-xs font-normal text-gray-400">%</span>
                        </label>
                        <div class="relative">
                            <input
                                id="cb-dp-pct"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                x-model="downPaymentPctInput"
                                @input="onDownPaymentPctInput()"
                                @blur="formatPercentOnBlur('downPaymentPctInput')"
                                placeholder="30.00"
                                class="w-full rounded-xl border border-gray-300 px-4 py-3 pl-10 text-base font-semibold text-gray-900 tabular-nums focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                            />
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-sm font-bold text-gray-400">%</span>
                        </div>
                    </div>

                    <div>
                        <label for="cb-dp-val" class="flex items-center justify-between text-sm font-semibold text-gray-700 mb-1.5">
                            <span>{{ __('sales.calculator.dp_value') }}</span>
                            <span class="text-xs font-normal text-gray-400">{{ __('sales.calculator.dp_value_sub') }}</span>
                        </label>
                        <div class="relative">
                            <input
                                id="cb-dp-val"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                x-model="downPaymentValInput"
                                @input="onDownPaymentValInput()"
                                @blur="formatCurrencyOnBlur('downPaymentValInput')"
                                placeholder="450,000"
                                class="w-full rounded-xl border border-gray-300 px-4 py-3 pl-14 text-base font-semibold text-gray-900 tabular-nums focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                            />
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-xs font-bold text-gray-400">EGP</span>
                        </div>
                    </div>
                </div>

                <!-- Effective Down Payment Banner when Admin/Code Fees are added -->
                <div
                    x-show="result.has_result && result.total_fees > 0"
                    x-cloak
                    class="rounded-xl bg-amber-50/90 border border-amber-200 px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs"
                >
                    <div class="text-amber-900">
                        <span class="font-bold">{{ __('sales.calculator.effective_dp_title') }}</span>
                        <span class="block text-[11px] text-amber-800/90 mt-0.5">
                            {{ __('sales.calculator.base_dp_label') }} (<span dir="ltr" class="font-semibold" x-text="formatInt(result.base_down_payment_value)"></span>)
                            + {{ __('sales.calculator.fees_label') }} (<span dir="ltr" class="font-semibold" x-text="formatInt(result.total_fees)"></span>)
                        </span>
                    </div>
                    <div class="shrink-0 text-left" dir="ltr">
                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-white border border-amber-300 text-amber-900 font-extrabold text-sm tabular-nums">
                            <span x-text="formatInt(result.down_payment_value)"></span>
                            <span class="text-[11px] font-semibold text-amber-700">EGP</span>
                            <span class="text-[11px] font-semibold text-amber-600" x-text="'(' + formatPercentDisplay(result.down_payment_percent) + '%)'"></span>
                        </span>
                    </div>
                </div>
            </div>

            <!-- 3. Cashback & Fees -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 sm:p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-bold text-gray-900">{{ __('sales.calculator.cashback_fees_section') }}</h2>
                    <span class="text-xs font-medium text-gray-400">% / EGP</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <!-- Cashback % (TextBox4) -->
                    <div>
                        <label for="cb-cashback-pct" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.calculator.cashback_pct') }}
                            <span class="block text-[11px] font-normal text-gray-400">%</span>
                        </label>
                        <div class="relative">
                            <input
                                id="cb-cashback-pct"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                x-model="cashbackPctInput"
                                @blur="formatPercentOnBlur('cashbackPctInput')"
                                placeholder="0.00"
                                class="w-full rounded-xl border border-gray-300 px-3.5 py-3 pl-9 text-base font-semibold text-gray-900 tabular-nums focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                            />
                            <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-bold text-gray-400">%</span>
                        </div>
                    </div>

                    <!-- Admin Fees % (TextBox12) -->
                    <div>
                        <label for="cb-admin-pct" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.calculator.admin_fees_pct') }}
                            <span class="block text-[11px] font-normal text-gray-400">%</span>
                        </label>
                        <div class="relative">
                            <input
                                id="cb-admin-pct"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                x-model="adminFeePctInput"
                                @blur="formatPercentOnBlur('adminFeePctInput')"
                                placeholder="0.00"
                                class="w-full rounded-xl border border-gray-300 px-3.5 py-3 pl-9 text-base font-semibold text-gray-900 tabular-nums focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                            />
                            <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-bold text-gray-400">%</span>
                        </div>
                    </div>

                    <!-- Code Fees (TextBox13) -->
                    <div>
                        <label for="cb-code-fees" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.calculator.code_fees') }}
                            <span class="block text-[11px] font-normal text-gray-400">{{ __('sales.calculator.code_fees_sub') }}</span>
                        </label>
                        <div class="relative">
                            <input
                                id="cb-code-fees"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                x-model="codeFeesInput"
                                @blur="formatCurrencyOnBlur('codeFeesInput')"
                                placeholder="0"
                                class="w-full rounded-xl border border-gray-300 px-3.5 py-3 pl-12 text-base font-semibold text-gray-900 tabular-nums focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                            />
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-gray-400">EGP</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Bank Installment Plan -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 sm:p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-bold text-gray-900">{{ __('sales.calculator.bank_plan_section') }}</h2>
                    <span class="text-xs font-medium text-gray-400">{{ __('sales.calculator.bank_plan_sub') }}</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Bank Interest Rate (TextBox8) -->
                    <div>
                        <label for="cb-bank-rate" class="flex items-center justify-between text-sm font-semibold text-gray-700 mb-1.5">
                            <span>{{ __('sales.calculator.bank_rate') }}</span>
                            <span class="text-xs font-normal text-gray-400">{{ __('sales.calculator.bank_rate_sub') }}</span>
                        </label>
                        <div class="relative">
                            <input
                                id="cb-bank-rate"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                x-model="bankInterestInput"
                                @blur="formatPercentOnBlur('bankInterestInput')"
                                placeholder="16.00"
                                class="w-full rounded-xl border border-gray-300 px-4 py-3 pl-10 text-base font-semibold text-gray-900 tabular-nums focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                            />
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-sm font-bold text-gray-400">%</span>
                        </div>
                    </div>

                    <!-- Installment Months (TextBox9) -->
                    <div>
                        <label for="cb-months" class="flex items-center justify-between text-sm font-semibold text-gray-700 mb-1.5">
                            <span>{{ __('sales.calculator.months') }}</span>
                            <span class="text-xs font-normal text-gray-400">{{ __('sales.calculator.months_sub') }}</span>
                        </label>
                        <input
                            id="cb-months"
                            type="number"
                            min="1"
                            step="1"
                            dir="ltr"
                            x-model="monthsInput"
                            placeholder="60"
                            class="w-full rounded-xl border border-gray-300 px-4 py-3 text-base font-semibold text-gray-900 tabular-nums focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                        />
                    </div>
                </div>

                <!-- Quick-pick installment months -->
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <span class="text-xs font-semibold text-gray-500 {{ $isRtl ? 'ml-1' : 'mr-1' }}">{{ __('sales.calculator.quick_tenure') }}</span>
                    <template x-for="m in quickTenures" :key="m">
                        <button
                            type="button"
                            @click="monthsInput = String(m)"
                            :class="Number(monthsInput) === m
                                ? 'bg-primary text-white border-primary shadow-sm'
                                : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-red-50 hover:text-primary hover:border-red-200'"
                            class="px-3.5 py-1.5 rounded-lg border text-xs font-bold transition-all cursor-pointer tabular-nums"
                        >
                            <span x-text="m"></span> {{ __('sales.calculator.month_unit') }}
                            <span class="opacity-75 font-normal" x-text="'(' + (m / 12) + i18n.year_short + ')'"></span>
                        </button>
                    </template>
                </div>
            </div>
        </div>

        <!-- Live Results Column (Sticky on Desktop) -->
        <div class="lg:col-span-5 lg:sticky lg:top-20 space-y-5">
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full" :class="result.has_result ? 'bg-green-500' : 'bg-gray-300'"></span>
                        <span>{{ __('sales.calculator.live_results') }}</span>
                    </h2>
                    <span class="text-xs font-medium text-gray-400">{{ __('sales.calculator.live_results_sub') }}</span>
                </div>

                <div class="p-5 sm:p-6 space-y-4">

                    <!-- Empty Prompt -->
                    <template x-if="!result.has_result">
                        <div class="py-10 text-center space-y-2">
                            <div class="w-12 h-12 rounded-2xl bg-red-50 text-primary flex items-center justify-center mx-auto">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <p class="text-sm font-semibold text-gray-800">{{ __('sales.calculator.empty_title') }}</p>
                            <p class="text-xs text-gray-500">{{ __('sales.calculator.empty_subtitle') }}</p>
                        </div>
                    </template>

                    <!-- Active Results -->
                    <template x-if="result.has_result">
                        <div class="space-y-4">
                            <!-- 3 Primary KPI Cards (Cashback, Invoice Price, Monthly Installment) -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <!-- Cashback Value (TextBox5) -->
                                <div class="rounded-xl bg-red-50/80 border border-red-200 p-4">
                                    <div class="flex items-center justify-between text-xs font-semibold text-red-700 mb-1">
                                        <span>{{ __('sales.calculator.cashback_value') }}</span>
                                        <span class="opacity-70">{{ __('sales.calculator.cashback_short') }}</span>
                                    </div>
                                    <div class="text-2xl font-black text-primary tabular-nums" dir="ltr">
                                        <span x-text="formatInt(result.cashback_value)"></span>
                                        <span class="text-xs font-semibold text-red-500">EGP</span>
                                    </div>
                                </div>

                                <!-- Car Invoice Price (TextBox7) -->
                                <div class="rounded-xl bg-gray-900 border border-gray-800 p-4 text-white">
                                    <div class="flex items-center justify-between text-xs font-semibold text-gray-300 mb-1">
                                        <span>{{ __('sales.calculator.invoice_price') }}</span>
                                        <span class="opacity-70">{{ __('sales.calculator.invoice_short') }}</span>
                                    </div>
                                    <div class="text-2xl font-black text-white tabular-nums" dir="ltr">
                                        <span x-text="formatInt(result.invoice_price)"></span>
                                        <span class="text-xs font-semibold text-gray-400">EGP</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Monthly Installment Banner (TextBox10) -->
                            <div
                                class="rounded-xl p-4 border transition-all"
                                :class="result.monthly_installment !== null
                                    ? 'bg-emerald-50 border-emerald-200'
                                    : 'bg-gray-50 border-dashed border-gray-200'"
                            >
                                <div class="flex items-center justify-between">
                                    <div>
                                        <div class="text-xs font-bold" :class="result.monthly_installment !== null ? 'text-emerald-800' : 'text-gray-500'">
                                            {{ __('sales.calculator.monthly_installment') }}
                                        </div>
                                        <template x-if="result.monthly_installment !== null">
                                            <div class="text-[11px] text-emerald-700 mt-0.5">
                                                {{ __('sales.calculator.for_months') }} <span class="font-bold" x-text="parsedMonths"></span> {{ __('sales.calculator.months_word') }}
                                                {{ __('sales.calculator.at_annual_rate') }} <span class="font-bold" dir="ltr" x-text="parsedBankInterest + '%'"></span>
                                            </div>
                                        </template>
                                        <template x-if="result.monthly_installment === null">
                                            <div class="text-[11px] text-gray-400 mt-0.5">
                                                {{ __('sales.calculator.enter_rate_months') }}
                                            </div>
                                        </template>
                                    </div>
                                    <div class="text-left" dir="ltr">
                                        <template x-if="result.monthly_installment !== null">
                                            <div class="text-2xl sm:text-3xl font-black text-emerald-700 tabular-nums">
                                                <span x-text="formatInt(result.monthly_installment)"></span>
                                                <span class="text-xs font-bold text-emerald-600">EGP</span>
                                            </div>
                                        </template>
                                        <template x-if="result.monthly_installment === null">
                                            <span class="text-lg font-bold text-gray-300">—</span>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <!-- Detailed Breakdown Rows -->
                            <dl class="divide-y divide-gray-100 text-sm border-t border-gray-100 pt-2">
                                <div class="py-2.5 flex items-center justify-between gap-2">
                                    <dt class="text-gray-700 font-semibold">
                                        <span x-text="result.total_fees > 0 ? i18n.total_dp_with_fees : i18n.dp_value"></span>
                                        <span class="text-xs font-normal text-gray-400" x-text="'(' + formatPercentDisplay(result.down_payment_percent) + '%)'"></span>
                                    </dt>
                                    <dd class="font-extrabold text-gray-900 tabular-nums" dir="ltr" x-text="formatInt(result.down_payment_value) + ' EGP'"></dd>
                                </div>

                                <div class="py-2.5 flex items-center justify-between gap-2">
                                    <dt class="text-gray-600 font-medium">{{ __('sales.calculator.finance_amount') }}</dt>
                                    <dd class="font-bold text-gray-900 tabular-nums" dir="ltr" x-text="formatInt(result.finance_amount) + ' EGP'"></dd>
                                </div>

                                <div class="py-2.5 flex items-center justify-between gap-2">
                                    <dt class="text-gray-600 font-medium">
                                        {{ __('sales.calculator.net_after_fees') }}
                                        <span class="inline-block text-[10px] font-bold bg-red-50 text-red-700 border border-red-100 px-1.5 py-0.5 rounded {{ $isRtl ? 'mr-1' : 'ml-1' }}">{{ __('sales.calculator.cashback_base_badge') }}</span>
                                    </dt>
                                    <dd class="font-bold text-red-600 tabular-nums" dir="ltr" x-text="formatInt(result.net_after_fees) + ' EGP'"></dd>
                                </div>

                                <div class="py-2.5 flex items-center justify-between gap-2">
                                    <dt class="text-gray-500">{{ __('sales.calculator.base_remaining') }} <span class="text-xs text-gray-400">{{ __('sales.calculator.base_remaining_sub') }}</span></dt>
                                    <dd class="font-semibold text-gray-700 tabular-nums" dir="ltr" x-text="formatInt(result.base_remaining) + ' EGP'"></dd>
                                </div>

                                <template x-if="result.total_fees > 0">
                                    <div class="py-2.5 flex items-center justify-between gap-2">
                                        <dt class="text-gray-500">
                                            {{ __('sales.calculator.total_fees') }}
                                            <span class="text-xs text-gray-400" x-text="'(' + i18n.admin_short + ' ' + formatInt(result.admin_fee_amount) + ' + ' + i18n.code_short + ' ' + formatInt(result.code_fees) + ')'"></span>
                                        </dt>
                                        <dd class="font-semibold text-gray-700 tabular-nums" dir="ltr" x-text="formatInt(result.total_fees) + ' EGP'"></dd>
                                    </div>
                                </template>

                                <template x-if="result.total_interest !== null">
                                    <div class="py-2.5 flex items-center justify-between gap-2">
                                        <dt class="text-gray-500">{{ __('sales.calculator.total_interest') }}</dt>
                                        <dd class="font-semibold text-gray-700 tabular-nums" dir="ltr" x-text="formatInt(result.total_interest) + ' EGP'"></dd>
                                    </div>
                                </template>

                                <template x-if="result.total_with_interest !== null">
                                    <div class="py-2.5 flex items-center justify-between gap-2">
                                        <dt class="text-gray-500">{{ __('sales.calculator.total_with_interest') }}</dt>
                                        <dd class="font-semibold text-gray-900 tabular-nums" dir="ltr" x-text="formatInt(result.total_with_interest) + ' EGP'"></dd>
                                    </div>
                                </template>
                            </dl>

                            <!-- WhatsApp Direct Send & Copy Actions -->
                            <div class="pt-3 border-t border-gray-100 space-y-3">
                                <!-- Customer Phone Input -->
                                <div>
                                    <label for="cb-customer-phone" class="flex items-center justify-between text-xs font-bold text-gray-700 mb-1.5">
                                        <span>{{ __('sales.calculator.customer_phone') }}</span>
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="cb-customer-phone"
                                            x-ref="customerPhoneField"
                                            type="tel"
                                            inputmode="tel"
                                            dir="ltr"
                                            x-model="customerPhoneInput"
                                            @input="phoneError = ''"
                                            @keydown.enter.prevent="sendOnWhatsApp()"
                                            placeholder="{{ __('sales.calculator.phone_ph') }}"
                                            :class="phoneError
                                                ? 'border-red-400 bg-red-50/40 focus:border-red-500 focus:ring-red-200'
                                                : 'border-gray-300 bg-gray-50/50 focus:bg-white focus:border-green-600 focus:ring-green-600/20'"
                                            class="w-full rounded-xl border px-4 py-2.5 pl-10 text-sm font-semibold text-gray-900 tabular-nums focus:ring-2 outline-none transition-all"
                                        />
                                        <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                            </svg>
                                        </span>
                                    </div>

                                    <!-- Inline Validation Error -->
                                    <p
                                        x-show="phoneError !== ''"
                                        x-cloak
                                        class="mt-1.5 text-xs font-semibold text-red-600 flex items-center gap-1"
                                    >
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <span x-text="phoneError"></span>
                                    </p>

                                    <!-- Helper / Normalized Target Preview -->
                                    <div x-show="phoneError === ''" class="mt-1 flex items-center justify-between gap-2 text-[11px] text-gray-400">
                                        <span>{{ __('sales.calculator.phone_hint_prefix') }} <span dir="ltr" class="font-mono">010XXXXXXXX</span> {{ __('sales.calculator.phone_hint_suffix') }}</span>
                                        <template x-if="normalizedPhonePreview">
                                            <span dir="ltr" class="font-mono font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded" x-text="'+' + normalizedPhonePreview"></span>
                                        </template>
                                    </div>
                                </div>

                                <!-- Action Buttons: Send on WhatsApp + Copy Quote -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <button
                                        type="button"
                                        @click="sendOnWhatsApp()"
                                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl font-bold text-sm text-white bg-green-600 hover:bg-green-700 transition-all shadow-sm cursor-pointer"
                                    >
                                        <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                            <path d="M12.031 2C6.51 2 2.02 6.486 2.02 12c0 1.763.46 3.485 1.335 5.003L2 22l5.127-1.343A9.96 9.96 0 0012.031 22c5.52 0 10.01-4.486 10.01-10S17.551 2 12.031 2zm5.847 14.122c-.245.69-1.43 1.318-1.976 1.402-.505.076-1.147.108-1.851-.116-.427-.136-.974-.317-1.676-.62-2.948-1.272-4.872-4.236-5.02-4.432-.147-.196-1.198-1.594-1.198-3.042 0-1.448.758-2.16 1.028-2.455.27-.295.588-.368.785-.368.196 0 .392.002.564.01.181.009.424-.069.663.505.245.59.834 2.036.908 2.184.073.147.122.319.024.515-.098.196-.147.319-.294.49-.147.172-.31.384-.442.515-.147.147-.3.307-.129.602.172.295.764 1.26 1.64 2.04 1.126 1.003 2.075 1.314 2.37 1.461.294.147.466.123.638-.074.172-.196.736-.859.932-1.154.196-.294.392-.245.662-.147.27.098 1.718.81 2.012.957.295.147.491.221.564.344.074.122.074.712-.172 1.401z" />
                                        </svg>
                                        <span>{{ __('sales.calculator.send_whatsapp') }}</span>
                                    </button>

                                    <button
                                        type="button"
                                        @click="copyWhatsAppQuote()"
                                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl font-bold text-sm transition-all border shadow-sm cursor-pointer"
                                        :class="copied
                                            ? 'bg-emerald-600 text-white border-emerald-600 hover:bg-emerald-700'
                                            : 'bg-white text-gray-800 border-gray-300 hover:bg-gray-50 hover:border-gray-400'"
                                    >
                                        <template x-if="!copied">
                                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
                                            </svg>
                                        </template>
                                        <template x-if="copied">
                                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                            </svg>
                                        </template>
                                        <span x-text="copied ? i18n.copied_success : i18n.copy_quote"></span>
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    @click="showQuotePreview = !showQuotePreview"
                                    class="w-full text-center text-xs font-medium text-gray-500 hover:text-primary transition-colors cursor-pointer py-1"
                                    x-text="showQuotePreview ? i18n.preview_hide : i18n.preview_show"
                                ></button>

                                <div
                                    x-show="showQuotePreview"
                                    x-cloak
                                    x-transition
                                    dir="rtl"
                                    class="rounded-xl bg-gray-50 border border-gray-200 p-3.5 text-xs text-gray-700 whitespace-pre-line leading-relaxed font-mono"
                                    x-text="buildWhatsAppMessage()"
                                ></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.cashbackCalculator = window.cashbackCalculator || function (config) {
        return {
            vehicles: config.vehicles || [],
            quickTenures: config.quickTenures || [12, 24, 36, 48, 60],
            defaults: config.defaults || {},
            whatsAppConfig: config.whatsAppConfig || {},
            i18n: config.i18n || {},

            // Vehicle search state
            vehicleSearch: '',
            dropdownOpen: false,
            selectedVehicle: null,
            selectedVehicleLabel: config.initialVehicleLabel || '',

            // Form inputs (string-backed so users can type commas/decimals smoothly)
            carPriceInput: config.initialCarPrice ? Number(config.initialCarPrice).toLocaleString('en-US') : '',
            downPaymentPctInput: '',
            downPaymentValInput: '',
            cashbackPctInput: '',
            adminFeePctInput: '',
            codeFeesInput: '',
            bankInterestInput: '',
            monthsInput: '',
            customerPhoneInput: '',

            // UI feedback
            copied: false,
            showQuotePreview: false,
            phoneError: '',

            init() {
                if (config.initialCarId) {
                    const match = this.vehicles.find(v => Number(v.id) === Number(config.initialCarId));
                    if (match) {
                        this.selectedVehicle = match;
                        this.selectedVehicleLabel = match.label;
                        if (!this.carPriceInput && match.price > 0) {
                            this.carPriceInput = this.formatInt(match.price);
                        }
                    }
                }
            },

            // Banker's rounding (half-to-even) matching VBA Round(x, 0) & PHP_ROUND_HALF_EVEN
            vbaRound(value) {
                if (!Number.isFinite(value)) return 0;
                const scaled = Number(value.toPrecision(12));
                const floor = Math.floor(scaled);
                const diff = scaled - floor;
                if (Math.abs(diff - 0.5) < 1e-10) {
                    return floor % 2 === 0 ? floor : floor + 1;
                }
                return Math.round(scaled);
            },

            // Floor cashback down to the nearest multiple of 100 EGP (clamping <= 0 to 0)
            // Mirrors App\Services\CashbackCalculator::floorCashback() 100%
            floorCashback(value) {
                if (!Number.isFinite(value) || value <= 0) return 0;
                const normalized = Math.round(value * 1e6) / 1e6;
                return Math.floor(normalized / 100) * 100;
            },

            // Convert Arabic-Indic (٠-٩) and Persian (۰-۹) digits to ASCII 0-9
            normalizeDigits(raw) {
                return String(raw ?? '')
                    .replace(/[\u0660-\u0669]/g, d => String(d.charCodeAt(0) - 0x0660))
                    .replace(/[\u06F0-\u06F9]/g, d => String(d.charCodeAt(0) - 0x06F0));
            },

            parseNum(raw) {
                if (raw === null || raw === undefined) return 0;
                const cleaned = this.normalizeDigits(raw).replace(/[,%\s]/g, '');
                if (cleaned === '') return 0;
                const n = Number(cleaned);
                return Number.isFinite(n) ? n : 0;
            },

            isBlank(raw) {
                return raw === null || raw === undefined || String(raw).trim() === '';
            },

            formatInt(num) {
                if (num === null || num === undefined || !Number.isFinite(Number(num))) return '0';
                return Math.round(Number(num)).toLocaleString('en-US');
            },

            get filteredVehicles() {
                const q = this.vehicleSearch.trim().toLowerCase();
                if (!q) return this.vehicles.slice(0, 30);
                return this.vehicles
                    .filter(v =>
                        (v.label && v.label.toLowerCase().includes(q)) ||
                        (v.sales_code && v.sales_code.toLowerCase().includes(q)) ||
                        (v.brand && v.brand.toLowerCase().includes(q)) ||
                        (v.model && v.model.toLowerCase().includes(q))
                    )
                    .slice(0, 30);
            },

            selectVehicle(v) {
                this.selectedVehicle = v;
                this.selectedVehicleLabel = v.label;
                this.vehicleSearch = '';
                this.dropdownOpen = false;
                this.applyPrice(v.price);
            },

            applyPrice(price) {
                this.carPriceInput = this.formatInt(price);
                this.onCarPriceInput();
            },

            clearVehicleSelection() {
                this.vehicleSearch = '';
                this.selectedVehicle = null;
                this.selectedVehicleLabel = '';
                this.dropdownOpen = false;
            },

            // Exact VBA TextBox1_Change behavior
            onCarPriceInput() {
                const carPrice = this.parseNum(this.carPriceInput);
                if (!this.isBlank(this.downPaymentPctInput) && carPrice > 0) {
                    const dpPct = this.parseNum(this.downPaymentPctInput) / 100;
                    const dpVal = this.vbaRound(carPrice * dpPct);
                    this.downPaymentValInput = this.formatInt(dpVal);
                }
            },

            // Exact VBA TextBox2_Change behavior
            onDownPaymentPctInput() {
                const carPrice = this.parseNum(this.carPriceInput);
                if (carPrice <= 0) return;
                if (this.isBlank(this.downPaymentPctInput)) {
                    this.downPaymentValInput = '';
                    return;
                }
                const dpPct = this.parseNum(this.downPaymentPctInput) / 100;
                const dpVal = this.vbaRound(carPrice * dpPct);
                this.downPaymentValInput = this.formatInt(dpVal);
            },

            // Exact VBA TextBox3_Change behavior
            onDownPaymentValInput() {
                const carPrice = this.parseNum(this.carPriceInput);
                if (carPrice <= 0) return;
                if (this.isBlank(this.downPaymentValInput)) {
                    this.downPaymentPctInput = '';
                    return;
                }
                const dpVal = this.parseNum(this.downPaymentValInput);
                const dpPct = (dpVal / carPrice) * 100;
                this.downPaymentPctInput = dpPct.toFixed(2);
            },

            formatCarPriceOnBlur() {
                if (!this.isBlank(this.carPriceInput)) {
                    this.carPriceInput = this.formatInt(this.parseNum(this.carPriceInput));
                }
            },

            formatCurrencyOnBlur(field) {
                if (!this.isBlank(this[field])) {
                    this[field] = this.formatInt(this.parseNum(this[field]));
                }
            },

            formatPercentOnBlur(field) {
                if (!this.isBlank(this[field])) {
                    this[field] = this.parseNum(this[field]).toFixed(2);
                }
            },

            clearAll() {
                this.clearVehicleSelection();
                this.carPriceInput = '';
                this.downPaymentPctInput = '';
                this.downPaymentValInput = '';
                this.cashbackPctInput = '';
                this.adminFeePctInput = '';
                this.codeFeesInput = '';
                this.bankInterestInput = '';
                this.monthsInput = '';
                this.customerPhoneInput = '';
                this.phoneError = '';
                this.copied = false;
                this.showQuotePreview = false;
            },

            get parsedBankInterest() {
                return this.parseNum(this.bankInterestInput);
            },

            get parsedMonths() {
                return Math.floor(this.parseNum(this.monthsInput));
            },

            // Mirrors App\Services\CashbackCalculator::calculate() 100%
            get result() {
                const carPrice = this.parseNum(this.carPriceInput);
                if (carPrice <= 0) {
                    return {
                        has_result: false,
                        car_price: 0,
                        base_down_payment_percent: 0,
                        base_down_payment_value: 0,
                        down_payment_percent: 0,
                        down_payment_value: 0,
                        base_remaining: 0,
                        admin_fee_amount: 0,
                        code_fees: 0,
                        total_fees: 0,
                        net_after_fees: 0,
                        cashback_value: 0,
                        finance_amount: 0,
                        invoice_price: 0,
                        total_interest: null,
                        total_with_interest: null,
                        monthly_installment: null,
                    };
                }

                // 1. Base Down Payment & Base Remaining (I20 = H18 - H20)
                const h18 = carPrice;
                const h20 = Math.max(0, this.parseNum(this.downPaymentValInput));
                const i20 = Math.max(0, h18 - h20);

                // 2. Admin Fees & Code Fees (I21, I22)
                const h21 = Math.max(0, this.parseNum(this.adminFeePctInput)) / 100;
                const i21 = i20 * h21;
                const h22 = Math.max(0, this.parseNum(this.codeFeesInput));
                const i22 = i21 + h22;

                // 3. Total Down Payment paid by customer = Base Down Payment + Admin Fees + Code Fees
                const totalDownPayment = h20 + i22;

                // 4. Net Remaining After Fees (I23 = I20 - I22 = H18 - totalDownPayment) -> rounded Label13 -> H23
                const i23 = Math.max(0, i20 - i22);
                const h23 = this.vbaRound(i23);

                // 5. Cashback Value: floor-to-100(H23 * r * (1 - r))
                const h24 = Math.max(0, this.parseNum(this.cashbackPctInput)) / 100;
                const i24 = h23 * h24;
                const i25 = i24 * h24;
                const h25 = this.floorCashback(i24 - i25);

                // 6. Finance Amount = Net Remaining After Fees - Cashback (fees already added to down payment)
                const financeVal = Math.max(0, h23 - h25);

                // 7. Invoice Car Price = Total Down Payment + Finance Amount (= Car Price - Cashback)
                const totalInvoice = totalDownPayment + financeVal;

                // 8. Flat-Rate Bank Loan & Monthly Installment
                let totalInterest = null;
                let totalWithInterest = null;
                let monthlyInstallment = null;

                const hasInterest = !this.isBlank(this.bankInterestInput);
                const hasMonths = !this.isBlank(this.monthsInput);
                const totalMonths = this.parseNum(this.monthsInput);

                if (hasInterest && hasMonths && totalMonths > 0 && financeVal > 0) {
                    const bankRate = this.parseNum(this.bankInterestInput) / 100;
                    const totalInterestRaw = financeVal * bankRate * (totalMonths / 12);
                    const totalWithInterestRaw = financeVal + totalInterestRaw;
                    const monthlyRaw = totalWithInterestRaw / totalMonths;

                    totalInterest = this.vbaRound(totalInterestRaw);
                    totalWithInterest = this.vbaRound(totalWithInterestRaw);
                    monthlyInstallment = this.vbaRound(monthlyRaw);
                }

                return {
                    has_result: true,
                    car_price: this.vbaRound(h18),
                    base_down_payment_percent: Number(((h20 / h18) * 100).toFixed(2)),
                    base_down_payment_value: this.vbaRound(h20),
                    down_payment_percent: Number(((totalDownPayment / h18) * 100).toFixed(2)),
                    down_payment_value: this.vbaRound(totalDownPayment),
                    base_remaining: this.vbaRound(i20),
                    admin_fee_amount: this.vbaRound(i21),
                    code_fees: this.vbaRound(h22),
                    total_fees: this.vbaRound(i22),
                    net_after_fees: h23,
                    cashback_value: h25,
                    finance_amount: this.vbaRound(financeVal),
                    invoice_price: this.vbaRound(totalInvoice),
                    total_interest: totalInterest,
                    total_with_interest: totalWithInterest,
                    monthly_installment: monthlyInstallment,
                };
            },

            // Normalize & validate customer WhatsApp phone number (Egyptian & International)
            normalizeWhatsAppPhone(raw) {
                const text = this.normalizeDigits(raw).trim();
                if (!text) {
                    return {
                        valid: false,
                        phone: '',
                        error: this.i18n.phone_err_empty || 'Please enter the customer phone number first (e.g., 01012345678).',
                    };
                }

                // Reject unexpected letters/symbols outside digits and standard phone separators
                if (/[^0-9+\s\-().]/.test(text)) {
                    return {
                        valid: false,
                        phone: '',
                        error: this.i18n.phone_err_chars || 'Phone number contains invalid letters or symbols.',
                    };
                }

                // Strip spaces, dashes, parentheses, dots, and plus signs
                let digits = text.replace(/[\s\-().+]/g, '');

                // Strip international dialing prefix "00"
                if (digits.startsWith('00')) {
                    digits = digits.slice(2);
                }

                // Handle accidental "+20 01XXXXXXXXX" -> "201XXXXXXXXX"
                if (/^2001[0125]\d{8}$/.test(digits)) {
                    digits = '20' + digits.slice(3);
                }

                // Egyptian local format: 11 digits starting with 0 (e.g. 010XXXXXXXX -> 2010XXXXXXXX)
                if (digits.startsWith('0')) {
                    if (digits.length === 11) {
                        digits = '20' + digits.slice(1);
                    } else {
                        return {
                            valid: false,
                            phone: '',
                            error: this.i18n.phone_err_egypt || 'Egyptian local numbers must be 11 digits starting with 0 (e.g., 01012345678).',
                        };
                    }
                }

                // E.164 international phone range for wa.me (10–15 digits, no leading 0)
                if (digits.length < 10 || digits.length > 15 || digits.startsWith('0')) {
                    return {
                        valid: false,
                        phone: '',
                        error: this.i18n.phone_err_invalid || 'Phone number is incomplete or invalid. Please check the number and country code.',
                    };
                }

                return { valid: true, phone: digits, error: '' };
            },

            get normalizedPhonePreview() {
                if (this.isBlank(this.customerPhoneInput)) return '';
                const res = this.normalizeWhatsAppPhone(this.customerPhoneInput);
                return res.valid ? res.phone : '';
            },

            formatPercentDisplay(pct) {
                return Number(pct).toFixed(2).replace(/\.00$/, '');
            },

            // Easily customizable WhatsApp quote template
            buildWhatsAppMessage() {
                const r = this.result;
                if (!r.has_result) return '';

                const currency = this.whatsAppConfig.currency || 'ج.م';
                const header = this.whatsAppConfig.header || 'عرض سعر وتقسيط - الطارق للسيارات';
                const footer = this.whatsAppConfig.footer || '';

                const lines = [`*${header}*`];

                if (this.selectedVehicleLabel) {
                    lines.push(`السيارة: ${this.selectedVehicleLabel}`);
                }

                lines.push('');
                lines.push(`• ثمن السيارة: ${this.formatInt(r.car_price)} ${currency}`);
                if (r.total_fees > 0) {
                    lines.push(`• المقدم (شامل المصاريف - ${this.formatPercentDisplay(r.down_payment_percent)}%): ${this.formatInt(r.down_payment_value)} ${currency}`);
                } else {
                    lines.push(`• المقدم (${this.formatPercentDisplay(r.down_payment_percent)}%): ${this.formatInt(r.down_payment_value)} ${currency}`);
                }

                if (r.cashback_value > 0) {
                    lines.push(`• قيمة الكاش باك: ${this.formatInt(r.cashback_value)} ${currency}`);
                }

                lines.push(`• سعر السيارة بعد الكاش باك : ${this.formatInt(r.invoice_price)} ${currency}`);
                lines.push(`• قيمة التمويل: ${this.formatInt(r.finance_amount)} ${currency}`);

                if (r.monthly_installment !== null) {
                    lines.push(`• عدد الأقساط: ${this.parsedMonths} شهر`);
                    lines.push(`• القسط الشهري: *${this.formatInt(r.monthly_installment)} ${currency}*`);
                }

                if (footer) {
                    lines.push('');
                    lines.push(`_${footer}_`);
                }

                return lines.join('\n');
            },

            sendOnWhatsApp() {
                const quoteText = this.buildWhatsAppMessage();
                if (!quoteText) return;

                const check = this.normalizeWhatsAppPhone(this.customerPhoneInput);
                if (!check.valid) {
                    this.phoneError = check.error;
                    this.$nextTick(() => {
                        if (this.$refs.customerPhoneField) {
                            this.$refs.customerPhoneField.focus();
                        }
                    });
                    return;
                }

                this.phoneError = '';
                const url = `https://wa.me/${check.phone}?text=${encodeURIComponent(quoteText)}`;
                window.open(url, '_blank', 'noopener,noreferrer');
            },

            async copyWhatsAppQuote() {
                const text = this.buildWhatsAppMessage();
                if (!text) return;

                try {
                    if (navigator.clipboard && window.isSecureContext) {
                        await navigator.clipboard.writeText(text);
                    } else {
                        const textarea = document.createElement('textarea');
                        textarea.value = text;
                        textarea.style.position = 'fixed';
                        textarea.style.opacity = '0';
                        document.body.appendChild(textarea);
                        textarea.select();
                        document.execCommand('copy');
                        document.body.removeChild(textarea);
                    }
                    this.copied = true;
                    setTimeout(() => { this.copied = false; }, 2500);
                } catch (e) {
                    this.showQuotePreview = true;
                }
            },
        };
        };
    </script>
</div>
