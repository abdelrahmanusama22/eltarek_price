<div @if(! $showHoldModal) wire:poll.15s="refreshLiveStock" @endif>
    <!-- Breadcrumbs -->
    <nav class="flex mb-8 text-sm font-medium text-gray-500 overflow-x-auto whitespace-nowrap pb-2">
        <ol class="inline-flex items-center gap-2">
            <li class="inline-flex items-center">
                <a href="{{ route('sales.dashboard') }}" class="hover:text-primary transition-colors">{{ __('sales.brands.breadcrumb') }}</a>
            </li>
            @if($car->brand)
                <li><span class="mx-1 text-gray-400">/</span></li>
                <li class="inline-flex items-center">
                    <a href="{{ route('sales.brand', $car->brand) }}" class="hover:text-primary transition-colors">{{ $car->brand->name }}</a>
                </li>
                @if(filled($car->model_name))
                    <li><span class="mx-1 text-gray-400">/</span></li>
                    <li class="inline-flex items-center">
                        <a href="{{ route('sales.models', ['brand' => $car->brand_id, 'model_name' => $car->model_name]) }}" class="hover:text-primary transition-colors">{{ $car->model_name }}</a>
                    </li>
                @endif
            @endif
            <li><span class="mx-1 text-gray-400">/</span></li>
            <li class="text-gray-900 font-semibold" aria-current="page">
                {{ $car->model_sales_code }}
            </li>
        </ol>
    </nav>

    <!-- Header -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden mb-8 transition-all duration-300">
        <div class="bg-primary px-8 py-8 sm:py-12 flex flex-col sm:flex-row items-center justify-between gap-6">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-3xl sm:text-4xl font-bold text-white tracking-tight">{{ $car->model_sales_code }}</h1>
                    @if($car->priceEntry && $car->priceEntry->has_conflict)
                        <span
                            title="{{ __('sales.models.crm_conflict_title', ['summary' => $car->priceEntry->conflict_summary]) }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900 border border-amber-300 shadow-sm"
                        >
                            <svg class="w-3.5 h-3.5 text-amber-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                            </svg>
                            {{ __('sales.models.crm_sync_review') }}
                        </span>
                    @endif
                </div>
                <p class="text-red-100 mt-2 text-lg font-medium">{{ $car->brand?->name ?? 'N/A' }} &bull; {{ $car->model_name }} &bull; {{ $car->year }}</p>
                @if($car->priceEntry && $car->priceEntry->updated_at)
                <div class="flex flex-wrap items-center gap-1.5 mt-3 text-sm text-white/80">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>{{ __('sales.models.last_updated', ['time' => $car->priceEntry->updated_at->diffForHumans()]) }}</span>
                    
                    @if($car->priceEntry->lastUpdater)
                        <span>{{ __('sales.detail.by_user', ['name' => $car->priceEntry->lastUpdater->name]) }}</span>
                        @if($car->priceEntry->lastUpdater->roles->count() > 0)
                            <span class="bg-white/20 text-white px-2 py-0.5 rounded-full text-xs">
                                {{ $car->priceEntry->lastUpdater->roles->first()->name }}
                            </span>
                        @endif
                    @endif
                </div>
                @endif

                @if($car->priceEntry && $car->priceEntry->hold_status !== 'Wishing List')
                <div class="mt-4">
                    <a
                        href="{{ $car->exists ? route('sales.cashback-calculator', ['car' => $car->id]) : route('sales.cashback-calculator', ['price_entry' => $car->priceEntry->id]) }}"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white text-primary hover:bg-red-50 font-bold text-sm shadow-sm transition-all"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                        </svg>
                        <span>{{ __('sales.detail.calc_cashback_btn') }}</span>
                    </a>
                </div>
                @endif
            </div>
            
            @if($car->priceEntry && $car->priceEntry->total_price && $portalSettings['show_total_calculation'])
                <div class="bg-white/10 backdrop-blur-sm rounded-xl p-6 text-center border border-white/20 min-w-[200px] animate-pulse-once">
                    <p class="text-red-100 text-sm font-bold uppercase tracking-wider mb-1">{{ __('sales.detail.total_price') }}</p>
                    <div class="text-3xl font-black text-white transition-all duration-500" dir="ltr">
                        @if($car->priceEntry->hold_status === 'Wishing List')
                            <span class="text-xl italic">{{ __('sales.models.wishing_list') }}</span>
                        @else
                            {{ number_format($car->priceEntry->total_price, 2) }}
                        @endif
                    </div>
                    @if($car->priceEntry->hold_status !== 'Wishing List')
                        <p class="text-red-100 text-xs mt-2">{{ __('sales.currency') }}</p>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if(!$car->priceEntry)
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-12 text-center">
            <svg class="w-12 h-12 text-gray-300 mx-auto mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
            <h3 class="text-lg font-medium text-gray-900">{{ __('sales.detail.no_pricing_title') }}</h3>
            <p class="mt-2 text-gray-500">{{ __('sales.detail.no_pricing_body') }}</p>
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- Left Column: Gallery & Breakdown -->
            <div class="lg:col-span-2 space-y-6">
                
                <!-- Vehicle Photo Gallery -->
                <x-sales.vehicle-gallery :car="$car" />

                <!-- Price Breakdown -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/50 flex justify-between items-center">
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <svg class="w-5 h-5 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                            </svg>
                            {{ __('sales.detail.price_breakdown') }}
                        </h2>
                        <div wire:loading class="text-xs text-primary font-medium animate-pulse">
                            {{ __('sales.detail.updating') }}
                        </div>
                    </div>
                    
                    <div class="p-6">
                        <dl class="space-y-6">
                            @if($car->priceEntry->hold_status === 'Wishing List')
                                <div class="py-10 text-center">
                                    <p class="text-xl font-bold italic text-gray-400">{{ __('sales.models.wishing_list') }}</p>
                                </div>
                            @else
                                @if($portalSettings['show_official_price'])
                                <div class="flex justify-between items-center py-3 border-b border-gray-100 border-dashed">
                                    <dt class="text-sm font-medium text-gray-500">{{ __('sales.detail.official_price') }}</dt>
                                    <dd class="text-lg font-semibold text-gray-900 transition-all duration-300" dir="ltr">{{ number_format($car->priceEntry->official_price, 2) }} {{ __('sales.currency') }}</dd>
                                </div>
                                @endif
                                
                                @if($portalSettings['show_max_selling_price'])
                                <div class="flex justify-between items-center py-3 border-b border-gray-100 border-dashed">
                                    <dt class="text-sm font-medium text-gray-500">{{ __('sales.detail.max_selling_price') }}</dt>
                                    <dd class="text-lg font-semibold text-gray-900 transition-all duration-300" dir="ltr">{{ number_format($car->priceEntry->max_selling_price, 2) }} {{ __('sales.currency') }}</dd>
                                </div>
                                @endif

                                @if($portalSettings['show_execution_price'])
                                <div class="flex justify-between items-center py-3 border-b border-gray-100 border-dashed">
                                    <dt class="text-sm font-medium text-gray-500">{{ __('sales.detail.execution_price') }}</dt>
                                    <dd class="text-lg font-semibold text-primary transition-all duration-300" dir="ltr">{{ number_format($car->priceEntry->execution_price, 2) }} {{ __('sales.currency') }}</dd>
                                </div>
                                @endif

                                @if($portalSettings['show_3m_protection_price'])
                                <div class="flex justify-between items-center py-3">
                                    <dt class="text-sm font-medium text-gray-500">{{ __('sales.detail.protection_3m_price') }}</dt>
                                    <dd class="text-lg font-semibold text-gray-900 transition-all duration-300" dir="ltr">{{ number_format($car->priceEntry->protection_3m_price, 2) }} {{ __('sales.currency') }}</dd>
                                </div>
                                @endif
                            @endif
                        </dl>
                    </div>
                    @if($portalSettings['show_total_calculation'])
                    <div class="bg-gray-50 px-6 py-4 flex justify-between items-center border-t border-gray-100">
                        <span class="font-bold text-gray-900">{{ __('sales.detail.total_calculation') }}</span>
                        <span class="font-black text-xl text-gray-900 transition-all duration-300" dir="ltr">
                            @if($car->priceEntry->hold_status === 'Wishing List')
                                <span class="italic text-gray-500 text-sm">{{ __('sales.models.wishing_list') }}</span>
                            @else
                                {{ number_format($car->priceEntry->total_price, 2) }} {{ __('sales.currency') }}
                            @endif
                        </span>
                    </div>
                    @endif
                </div>

                <!-- Available Colors -->
                @if(count($normalizedColors) > 0)
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/50 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <svg class="w-5 h-5 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01" />
                            </svg>
                            {{ __('sales.detail.available_colors') }}
                        </h2>
                        @if($canInitiateHold)
                            <span class="text-xs font-medium text-gray-500">
                                {{ __('sales.reservations.hold_hint') }}
                            </span>
                        @endif
                    </div>

                    @if($holdSuccessMessage)
                        <div class="mx-6 mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-900 flex flex-wrap items-center justify-between gap-3" role="status">
                            <div class="flex items-center gap-2.5 text-sm font-bold">
                                <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>{{ $holdSuccessMessage }}</span>
                            </div>
                            <a
                                href="{{ route('sales.profile') }}#reservations"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold transition-colors"
                            >
                                {{ __('sales.reservations.go_to_my_reservations') }}
                            </a>
                        </div>
                    @endif

                    @error('holdModal')
                        <div class="mx-6 mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-red-800 text-sm font-semibold" role="alert">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="p-6">
                        <div class="flex flex-wrap gap-4">
                            @foreach($normalizedColors as $color)
                                @php
                                    $stockCount = (int) ($color['stock_count'] ?? 0);
                                @endphp
                                <div class="flex flex-col gap-2">
                                    <div class="flex flex-wrap items-center gap-2 bg-gray-50 border border-gray-200 rounded-2xl py-2 px-3 w-fit">
                                        <span class="w-4 h-4 rounded-full border border-gray-300 shadow-sm shrink-0" style="background-color: {{ $color['color_code'] ?? '#FFFFFF' }}"></span>
                                        <span class="text-sm font-medium text-gray-700">
                                            {{ $color['color_name'] ?? __('sales.detail.unknown') }}
                                            @if(!empty($color['interior_color']))
                                                <span class="text-xs text-gray-500 font-normal">({{ $color['interior_color'] }})</span>
                                            @endif
                                            @if(!empty($color['roof_color']))
                                                <span class="text-xs font-normal text-amber-800 bg-amber-100/70 px-1.5 py-0.5 rounded border border-amber-200">{{ __('sales.detail.roof_label', ['value' => $color['roof_color']]) }}</span>
                                            @endif
                                            <span class="text-xs font-semibold px-1.5 py-0.5 rounded border {{ $stockCount > 0 ? 'text-blue-800 bg-blue-100/70 border-blue-200' : 'text-gray-500 bg-gray-100 border-gray-200' }}">
                                                {{ __('sales.detail.qty_label', ['value' => $stockCount]) }}
                                            </span>
                                        </span>
                                        @if(isset($color['additional_price']) && floatval($color['additional_price']) != 0)
                                            @if($car->priceEntry->hold_status !== 'Wishing List')
                                                @if(floatval($color['additional_price']) > 0)
                                                    <span class="text-xs font-bold text-green-600 bg-green-50 px-2 py-0.5 rounded-full border border-green-100" dir="ltr">+ {{ number_format($color['additional_price']) }} {{ __('sales.currency') }}</span>
                                                @else
                                                    <span class="text-xs font-bold text-red-600 bg-red-50 px-2 py-0.5 rounded-full border border-red-100" dir="ltr">{{ number_format($color['additional_price']) }} {{ __('sales.currency') }}</span>
                                                @endif
                                            @endif
                                        @endif

                                        @if($canInitiateHold)
                                            @if($stockCount > 0)
                                                <div class="inline-flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        wire:click="openHoldModal('{{ $color['color_key'] }}')"
                                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer"
                                                    >
                                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                        </svg>
                                                        <span>{{ __('sales.reservations.hold_btn') }}</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        wire:click="openDirectBookingModal('{{ $color['color_key'] }}')"
                                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-bold shadow-xs transition-colors cursor-pointer"
                                                    >
                                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                        </svg>
                                                        <span>{{ __('sales.reservations.book_now_btn') }}</span>
                                                    </button>
                                                </div>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-xl bg-gray-200 text-gray-500 text-xs font-semibold">
                                                    {{ __('sales.reservations.out_of_stock_badge') }}
                                                </span>
                                            @endif
                                        @endif
                                    </div>
                                    
                                    @if(!empty($color['notes']))
                                        <div class="p-3 bg-yellow-50 {{ app()->getLocale() === 'ar' ? 'border-r-4 rounded-l-md' : 'border-l-4 rounded-r-md' }} border-yellow-500 flex items-start gap-3 max-w-sm">
                                            <div class="flex-shrink-0">
                                                <!-- Warning Icon -->
                                                <svg class="h-5 w-5 text-yellow-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                                </svg>
                                            </div>
                                            <div>
                                                <h3 class="text-sm font-medium text-yellow-800">{{ __('sales.detail.important_note') }}</h3>
                                                <div class="mt-1 text-sm text-yellow-700">
                                                    {{ $color['notes'] }}
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                @endif

                <!-- Additional Information -->
                @if(!empty($car->priceEntry->additional_info))
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <svg class="w-5 h-5 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            {{ __('sales.detail.additional_info') }}
                        </h2>
                    </div>
                    <div class="p-6 text-gray-700 text-sm leading-relaxed whitespace-pre-wrap">{{ $car->priceEntry->additional_info }}</div>
                </div>
                @endif

                <!-- Documentation & Warranty -->
                @if(!empty($car->priceEntry->warranty_info) || !empty($car->priceEntry->brochure_pdf))
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <svg class="w-5 h-5 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            {{ __('sales.detail.docs_warranty') }}
                        </h2>
                    </div>
                    <div class="p-6">
                        @if(!empty($car->priceEntry->warranty_info))
                        <div class="mb-4">
                            <p class="text-sm text-gray-500 font-medium mb-1">{{ __('sales.detail.warranty_info') }}</p>
                            <div class="flex items-center gap-2 text-indigo-700 bg-indigo-50 px-4 py-3 rounded-lg border border-indigo-100 font-semibold">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.956 11.956 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                </svg>
                                {{ $car->priceEntry->warranty_info }}
                            </div>
                        </div>
                        @endif
                        
                        @if(!empty($car->priceEntry->brochure_pdf))
                        <div class="mt-4">
                            <a href="{{ Storage::url($car->priceEntry->brochure_pdf) }}" target="_blank" class="inline-flex items-center justify-center gap-2 w-full sm:w-auto px-6 py-3 border border-transparent text-sm font-medium rounded-lg shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                </svg>
                                {{ __('sales.detail.download_brochure') }}
                            </a>
                        </div>
                        @endif
                    </div>
                </div>
                @endif

            </div>

            <!-- Right Column: Status & Offers -->
            <div class="space-y-6">
                
                <!-- Hold Status -->
                @if($portalSettings['show_availability_status'])
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden transition-colors duration-300">
                    <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <svg class="w-5 h-5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            {{ __('sales.detail.availability') }}
                        </h2>
                    </div>
                    <div class="p-6">
                        @if($car->priceEntry->hold_status && $car->priceEntry->hold_status !== 'NO')
                            <div class="{{ $car->priceEntry->hold_status === 'STOP' ? 'bg-red-50 text-red-700 border-red-100' : 'bg-yellow-50 text-yellow-700 border-yellow-100' }} px-4 py-3 rounded-lg border flex items-start gap-3 transition-colors duration-300">
                                <svg class="w-5 h-5 mt-0.5 shrink-0 {{ $car->priceEntry->hold_status === 'STOP' ? 'text-red-500' : 'text-yellow-500' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                                <div>
                                    <h4 class="font-bold">{{ __('sales.detail.on_hold_title') }}</h4>
                                    <p class="text-sm mt-1 {{ $car->priceEntry->hold_status === 'STOP' ? 'text-red-600' : 'text-yellow-600' }}">{{ __('sales.detail.on_hold_body') }}</p>
                                </div>
                            </div>
                        @else
                            <div class="bg-green-50 text-green-700 px-4 py-3 rounded-lg border border-green-100 flex items-start gap-3 transition-colors duration-300">
                                <svg class="w-5 h-5 mt-0.5 shrink-0 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <div>
                                    <h4 class="font-bold">{{ __('sales.detail.available_title') }}</h4>
                                    <p class="text-sm mt-1 text-green-600">{{ __('sales.detail.available_body') }}</p>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
                @endif

                <!-- Offers -->
                @if($portalSettings['show_special_offers'] && is_array($car->priceEntry->offers) && count($car->priceEntry->offers) > 0)
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <svg class="w-5 h-5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7" />
                            </svg>
                            {{ __('sales.detail.special_offers') }}
                        </h2>
                    </div>
                    <div class="p-6">
                        <ul class="space-y-4">
                            @foreach($car->priceEntry->offers as $offer)
                                @if(isset($offer['is_active']) && $offer['is_active'])
                                <li class="flex flex-col gap-1 text-sm text-gray-700 pb-3 border-b border-gray-100 last:border-0 last:pb-0 transition-all duration-300">
                                    <div class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-primary shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <div class="flex-grow flex justify-between items-start gap-2">
                                            @php
                                                $offerBasis = \App\Models\PriceEntry::normalizeOfferPriceBasis($offer['price_basis'] ?? $offer['base_price_type'] ?? null);
                                                $offerBasisLabel = \App\Models\PriceEntry::offerPriceBasisShortLabel($offerBasis);
                                                $finalOfferPrice = $car->priceEntry->calculateOfferPrice($offer);
                                            @endphp
                                            <div class="flex flex-col gap-1">
                                                <span class="font-bold text-gray-900">{{ $offer['title'] ?? __('sales.detail.special_offer_default') }}</span>
                                                <span class="inline-flex items-center w-fit px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $offerBasis === \App\Models\PriceEntry::OFFER_BASIS_OFFICIAL ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-gray-100 text-gray-600 border border-gray-200' }}">
                                                    {{ $offerBasisLabel }}
                                                </span>
                                            </div>
                                            <span class="font-bold text-primary shrink-0" dir="ltr">
                                                @if($car->priceEntry->hold_status === 'Wishing List')
                                                    <span class="italic text-gray-500 text-sm">{{ __('sales.models.wishing_list') }}</span>
                                                @else
                                                    {{ number_format($finalOfferPrice, 2) }} {{ __('sales.currency') }}
                                                @endif
                                            </span>
                                        </div>
                                    </div>
                                    @if(!empty($offer['note']))
                                        <p class="text-xs text-gray-500 {{ app()->getLocale() === 'ar' ? 'pr-8' : 'pl-8' }}">{{ $offer['note'] }}</p>
                                    @endif
                                </li>
                                @endif
                            @endforeach
                        </ul>
                    </div>
                </div>
                @endif

            </div>
        </div>
    @endif

    <!-- Color Hold / Direct Booking Reservation Modal -->
    @if($showHoldModal && $selectedColor && $car->priceEntry)
        @php
            $isDirectBooking = $modalMode === \App\Livewire\Sales\CarPriceDetail::MODE_DIRECT_BOOKING;
            $offerIsRequired = ! $isDirectBooking && $paymentType === \App\Models\VehicleReservation::PAYMENT_INSTALLMENT;
        @endphp
        <div
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-950/60 backdrop-blur-xs overflow-y-auto"
            role="dialog"
            aria-modal="true"
            aria-labelledby="hold-modal-title"
        >
            <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-lg overflow-hidden my-auto">
                <div class="{{ $isDirectBooking ? 'bg-primary' : 'bg-amber-600' }} px-6 py-4 flex items-center justify-between gap-3">
                    <div>
                        <h3 id="hold-modal-title" class="text-lg font-bold text-white">
                            {{ $isDirectBooking ? __('sales.reservations.direct_booking_modal_title') : __('sales.reservations.modal_title') }}
                        </h3>
                        <p class="text-xs text-white/90 mt-0.5">
                            {{ $car->brand?->name }} {{ $car->model_name }} {{ $car->year }}
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeHoldModal"
                        class="text-white/80 hover:text-white p-1 rounded-lg transition-colors cursor-pointer"
                        aria-label="{{ __('sales.reservations.cancel_btn') }}"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="{{ $isDirectBooking ? 'submitDirectBooking' : 'submitHold' }}" class="p-6 space-y-5 max-h-[82vh] overflow-y-auto">
                    <!-- Selected Color Summary -->
                    <div class="flex items-center justify-between gap-3 bg-gray-50 border border-gray-200 rounded-xl px-4 py-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="w-6 h-6 rounded-full border border-gray-300 shadow-xs shrink-0" style="background-color: {{ $selectedColor['color_code'] ?? '#FFFFFF' }}"></span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-gray-900 truncate">{{ $selectedColor['color_name'] ?? __('sales.detail.unknown') }}</p>
                                @if(!empty($selectedColor['interior_color']) || !empty($selectedColor['roof_color']))
                                    <p class="text-xs text-gray-500 truncate">
                                        {{ implode(' · ', array_filter([$selectedColor['interior_color'] ?? null, !empty($selectedColor['roof_color']) ? __('sales.detail.roof_label', ['value' => $selectedColor['roof_color']]) : null])) }}
                                    </p>
                                @endif
                            </div>
                        </div>
                        <span class="text-xs font-bold text-blue-800 bg-blue-100 px-2.5 py-1 rounded-full shrink-0">
                            {{ __('sales.detail.qty_label', ['value' => $selectedColor['stock_count']]) }}
                        </span>
                    </div>

                    <!-- Payment Type -->
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            {{ __('sales.reservations.payment_type_label') }} <span class="text-primary">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="flex items-center justify-center gap-2 px-4 py-3 rounded-xl border text-sm font-bold cursor-pointer transition-all {{ $paymentType === \App\Models\VehicleReservation::PAYMENT_CASH ? 'border-primary bg-red-50 text-primary ring-2 ring-primary/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' }}">
                                <input type="radio" wire:model.live="paymentType" value="{{ \App\Models\VehicleReservation::PAYMENT_CASH }}" class="sr-only" />
                                <span>{{ __('sales.reservations.payment_types.cash') }}</span>
                            </label>
                            <label class="flex items-center justify-center gap-2 px-4 py-3 rounded-xl border text-sm font-bold cursor-pointer transition-all {{ $paymentType === \App\Models\VehicleReservation::PAYMENT_INSTALLMENT ? 'border-primary bg-red-50 text-primary ring-2 ring-primary/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' }}">
                                <input type="radio" wire:model.live="paymentType" value="{{ \App\Models\VehicleReservation::PAYMENT_INSTALLMENT }}" class="sr-only" />
                                <span>{{ __('sales.reservations.payment_types.installment') }}</span>
                            </label>
                        </div>
                        @error('paymentType')
                            <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Special Offer Selector (hidden on Cash unless explicit cash-only offer exists; shown on Installment) -->
                    @if(count($visibleModalOffers) > 0 || $offerIsRequired)
                        <div>
                            <label for="hold-offer-select" class="block text-sm font-semibold text-gray-700 mb-1.5">
                                {{ $offerIsRequired ? __('sales.reservations.offer_label') : __('sales.reservations.offer_optional_label') }}
                                @if($offerIsRequired)
                                    <span class="text-primary">*</span>
                                @endif
                            </label>
                            @if(count($visibleModalOffers) > 0)
                                <select
                                    id="hold-offer-select"
                                    wire:model.live="selectedOfferId"
                                    @if($offerIsRequired) required @endif
                                    class="w-full rounded-xl border @error('selectedOfferId') border-red-400 bg-red-50/30 @else border-gray-300 @enderror px-4 py-2.5 text-sm font-medium text-gray-900 bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none"
                                >
                                    <option value="">
                                        {{ $offerIsRequired ? __('sales.reservations.select_offer_placeholder') : __('sales.reservations.no_offer_option') }}
                                    </option>
                                    @foreach($visibleModalOffers as $offer)
                                        <option value="{{ $offer['id'] }}">
                                            {{ $offer['title'] ?? __('sales.detail.special_offer_default') }} — {{ number_format((float) $offer['calculated_price'], 2) }} {{ __('sales.currency') }}
                                        </option>
                                    @endforeach
                                </select>
                            @else
                                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-800">
                                    {{ __('sales.reservations.no_active_offers_for_installment') }}
                                </div>
                            @endif
                            @error('selectedOfferId')
                                <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <!-- Booking Form Upload (Required for Direct Booking) -->
                    @if($isDirectBooking)
                        <div>
                            <label for="direct-booking-form-file" class="block text-sm font-semibold text-gray-700 mb-1.5">
                                {{ __('sales.reservations.booking_form_file_label') }} <span class="text-primary">*</span>
                            </label>
                            <input
                                id="direct-booking-form-file"
                                type="file"
                                wire:model="bookingFormFile"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                required
                                class="block w-full text-sm text-gray-700 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-primary hover:file:bg-red-100 border @error('bookingFormFile') border-red-400 bg-red-50/30 @else border-gray-300 @enderror rounded-xl p-2"
                            />
                            <p class="text-[11px] text-gray-500 mt-1.5">{{ __('sales.reservations.booking_form_hint') }}</p>
                            @error('bookingFormFile')
                                <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                            @enderror
                            <div wire:loading wire:target="bookingFormFile" class="mt-2 text-xs font-semibold text-blue-600">
                                {{ __('sales.reservations.uploading_file') }}
                            </div>
                        </div>
                    @endif

                    <!-- Locked Price Snapshot Preview -->
                    <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 space-y-2 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wide text-gray-500">{{ __('sales.reservations.locked_price_snapshot') }}</span>
                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full border {{ $isDirectBooking ? 'text-blue-700 bg-blue-50 border-blue-200' : 'text-amber-700 bg-amber-50 border-amber-200' }}">
                                {{ $isDirectBooking ? __('sales.reservations.direct_approval_badge') : __('sales.reservations.hold_24h_badge') }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-gray-600">
                            <span>{{ __('sales.detail.official_price') }}</span>
                            <span class="font-semibold tabular-nums" dir="ltr">{{ number_format((float) $car->priceEntry->official_price, 2) }} {{ __('sales.currency') }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-gray-600">
                            <span>{{ __('sales.detail.execution_price') }}</span>
                            <span class="font-semibold tabular-nums" dir="ltr">{{ number_format((float) $car->priceEntry->execution_price, 2) }} {{ __('sales.currency') }}</span>
                        </div>
                        @if($previewOfferPrice !== null && $selectedOffer)
                            <div class="flex items-center justify-between text-xs text-indigo-700 bg-indigo-50/70 px-2.5 py-1.5 rounded-lg border border-indigo-100">
                                <span class="font-semibold truncate">{{ __('sales.reservations.locked_offer_price') }} ({{ $selectedOffer['title'] ?? '' }})</span>
                                <span class="font-bold tabular-nums shrink-0" dir="ltr">{{ number_format($previewOfferPrice, 2) }} {{ __('sales.currency') }}</span>
                            </div>
                        @elseif(floatval($selectedColor['additional_price'] ?? 0) != 0)
                            <div class="flex items-center justify-between text-xs text-gray-600">
                                <span>{{ __('sales.reservations.color_adjustment') }}</span>
                                <span class="font-semibold tabular-nums" dir="ltr">
                                    {{ floatval($selectedColor['additional_price']) > 0 ? '+' : '' }}{{ number_format((float) $selectedColor['additional_price'], 2) }} {{ __('sales.currency') }}
                                </span>
                            </div>
                        @endif
                        <div class="pt-2 border-t border-gray-200 flex items-center justify-between">
                            <span class="font-bold text-gray-900">{{ __('sales.reservations.final_locked_price') }}</span>
                            <span class="text-lg font-extrabold text-primary tabular-nums" dir="ltr">
                                {{ $previewFinalPrice !== null ? number_format($previewFinalPrice, 2) : '—' }} {{ __('sales.currency') }}
                            </span>
                        </div>
                        <p class="text-[11px] text-gray-500">
                            {{ __('sales.reservations.snapshot_immutability_note') }}
                        </p>
                    </div>

                    <!-- Optional Notes -->
                    <div>
                        <label for="hold-notes" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            {{ __('sales.reservations.notes_label') }}
                        </label>
                        <textarea
                            id="hold-notes"
                            rows="2"
                            wire:model.defer="holdNotes"
                            placeholder="{{ __('sales.reservations.notes_placeholder') }}"
                            class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none"
                        ></textarea>
                        @error('holdNotes')
                            <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                        @error('colorKey')
                            <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                        <button
                            type="button"
                            wire:click="closeHoldModal"
                            class="px-4 py-2.5 rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 font-semibold text-sm transition-colors cursor-pointer"
                        >
                            {{ __('sales.reservations.cancel_btn') }}
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            @if($offerIsRequired && count($visibleModalOffers) === 0) disabled @endif
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl {{ $isDirectBooking ? 'bg-primary hover:bg-primary-dark' : 'bg-amber-600 hover:bg-amber-700' }} text-white font-bold text-sm shadow-sm transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <span wire:loading.remove wire:target="submitHold,submitDirectBooking">
                                {{ $isDirectBooking ? __('sales.reservations.confirm_direct_booking_btn') : __('sales.reservations.confirm_hold_btn') }}
                            </span>
                            <span wire:loading wire:target="submitHold,submitDirectBooking">{{ __('sales.reservations.submitting') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
