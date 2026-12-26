@extends('layouts.sales')

@section('content')
<!-- Breadcrumbs -->
<nav class="flex mb-8 text-sm font-medium text-gray-500 overflow-x-auto whitespace-nowrap pb-2">
    <ol class="inline-flex items-center gap-2">
        <li class="inline-flex items-center">
            <a href="{{ route('sales.dashboard') }}" class="hover:text-primary transition-colors">{{ __('sales.brands.breadcrumb') }}</a>
        </li>
        <li><span class="mx-1 text-gray-400">/</span></li>
        <li class="inline-flex items-center">
            <a href="{{ route('sales.brand', $brand) }}" class="hover:text-primary transition-colors">{{ $brand->name }}</a>
        </li>
        <li><span class="mx-1 text-gray-400">/</span></li>
        <li class="text-gray-900 font-semibold" aria-current="page">
            {{ $model_name }}
        </li>
    </ol>
</nav>

<div class="mb-8">
    <h1 class="text-3xl font-bold text-gray-900 tracking-tight">{{ $brand->name }} {{ $model_name }}</h1>
    <p class="text-gray-500 mt-1">{{ __('sales.models.select_code_sub') }}</p>
</div>

@if($priceEntries->isEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-12 text-center">
        <div class="w-16 h-16 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-4">
            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <h3 class="text-lg font-medium text-gray-900">{{ __('sales.models.no_inventory_title') }}</h3>
        <p class="mt-2 text-gray-500 max-w-sm mx-auto">{{ __('sales.models.no_inventory_body') }}</p>
    </div>
@else
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($priceEntries as $entry)
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden flex flex-col hover:shadow-md transition-shadow relative group">
                <!-- Accent Line -->
                <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-primary to-primary-light z-10"></div>
                
                @if(!empty($entry->images) && is_array($entry->images) && count($entry->images) > 0)
                    <div class="relative w-full h-44 bg-gray-950 overflow-hidden">
                        @php
                            $firstImg = $entry->images[0];
                            $firstImgUrl = (str_starts_with($firstImg, 'http') || str_starts_with($firstImg, '//'))
                                ? $firstImg
                                : \Illuminate\Support\Facades\Storage::disk('public')->url($firstImg);
                        @endphp
                        {{-- Ambient backdrop --}}
                        <img src="{{ $firstImgUrl }}" alt="" class="absolute inset-0 w-full h-full object-cover filter blur-md opacity-35 scale-125 pointer-events-none" aria-hidden="true">
                        {{-- Crisp foreground --}}
                        <img src="{{ $firstImgUrl }}" alt="{{ $entry->model_sales_code ?? $entry->car?->model_sales_code ?? 'Vehicle' }}" loading="lazy" class="relative z-10 w-full h-full object-contain p-2 group-hover:scale-105 transition-transform duration-300">
                        @if(count($entry->images) > 1)
                            <span class="absolute bottom-2 right-2 z-20 px-2 py-0.5 rounded-md text-[11px] font-semibold text-white bg-black/60 backdrop-blur-sm flex items-center gap-1 border border-white/10">
                                <svg class="w-3 h-3 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                                </svg>
                                <span>{{ __('sales.models.photos_count', ['count' => count($entry->images)]) }}</span>
                            </span>
                        @endif
                    </div>
                @endif

                <div class="p-6 flex-grow mt-1">
                    <div class="flex justify-between items-start gap-2 mb-4">
                        <div>
                            <h3 class="text-xl font-bold text-gray-900">{{ $entry->model_sales_code ?? $entry->car?->model_sales_code ?? $entry->crm_id ?? 'N/A' }}</h3>
                            <p class="text-sm text-gray-500">
                                {{ $entry->year ?? $entry->car?->year }}
                                @if($entry->car?->category)
                                    &bull; {{ $entry->car->category }}
                                @endif
                            </p>
                            @if($entry->warranty_info)
                                <div class="mt-2 flex items-center gap-1 text-xs text-indigo-600 bg-indigo-50 border border-indigo-100 px-2 py-1 rounded-md w-fit font-medium">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.956 11.956 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                    </svg>
                                    {{ $entry->warranty_info }}
                                </div>
                            @endif
                        </div>
                        <div class="flex flex-col items-end gap-1 shrink-0">
                            @if($entry->hold_status !== 'NO')
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $entry->hold_status === 'STOP' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800' }}">
                                    {{ $entry->hold_status }}
                                </span>
                            @endif
                            @if($entry->has_conflict)
                                <span
                                    title="{{ __('sales.models.crm_conflict_title', ['summary' => $entry->conflict_summary]) }}"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                                >
                                    <svg class="w-3 h-3 text-amber-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                    </svg>
                                    {{ __('sales.models.crm_sync_review') }}
                                </span>
                            @endif
                        </div>
                    </div>
                    
                    <div class="mt-4 pb-4 border-b border-gray-100">
                        <p class="text-sm text-gray-500 mb-1">{{ __('sales.models.execution_price') }}</p>
                        @if($entry->hold_status === 'Wishing List')
                            <p class="text-xl font-bold italic text-gray-500 mt-1">{{ __('sales.models.wishing_list') }}</p>
                        @else
                            <p class="text-2xl font-bold text-gray-900" dir="ltr">{{ number_format($entry->execution_price, 2) }} <span class="text-sm font-normal text-gray-500">{{ __('sales.currency') }}</span></p>
                        @endif
                    </div>
                    
                    @if($entry->has_sales_offers)
                        <div class="mt-4">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md text-xs font-semibold bg-green-50 text-green-700 border border-green-200">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M5 2a1 1 0 011 1v1h1a1 1 0 010 2H6v1a1 1 0 01-2 0V6H3a1 1 0 010-2h1V3a1 1 0 011-1zm0 10a1 1 0 011 1v1h1a1 1 0 110 2H6v1a1 1 0 11-2 0v-1H3a1 1 0 110-2h1v-1a1 1 0 011-1zM12 2a1 1 0 01.967.744L14.146 7.2 17.5 9.134a1 1 0 010 1.732l-3.354 1.935-1.18 4.455a1 1 0 01-1.933 0L9.854 12.8 6.5 10.866a1 1 0 010-1.732l3.354-1.935 1.18-4.455A1 1 0 0112 2z" clip-rule="evenodd" />
                                </svg>
                                {{ __('sales.models.special_offers_avail') }}
                            </span>
                        </div>
                    @endif

                    @php
                        $cardColors = $entry->card_colors ?? [];
                        $maxVisibleColors = 6;
                        $visibleColors = array_slice($cardColors, 0, $maxVisibleColors);
                        $extraColors = array_slice($cardColors, $maxVisibleColors);
                    @endphp
                    @if(count($visibleColors) > 0)
                        <div class="mt-4 pt-3.5 border-t border-gray-100">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01" />
                                    </svg>
                                    {{ __('sales.models.available_colors') }}
                                </span>
                                <span class="text-[11px] font-medium text-gray-400">{{ count($cardColors) }}</span>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                @foreach($visibleColors as $color)
                                    <span
                                        title="{{ $color['tooltip'] }}"
                                        aria-label="{{ $color['tooltip'] }}"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-gray-50 border border-gray-200 text-xs font-medium text-gray-700 hover:border-gray-300 transition-colors max-w-full"
                                    >
                                        @if(!empty($color['color_code']))
                                            <span
                                                class="w-3.5 h-3.5 rounded-full border border-gray-300 shadow-inner shrink-0"
                                                style="background-color: {{ $color['color_code'] }}"
                                            ></span>
                                        @endif
                                        <span class="truncate">{{ $color['name'] }}</span>
                                        @if($color['stock'] !== null && $color['stock'] > 0)
                                            <span class="text-[10px] font-semibold text-blue-700 bg-blue-50 border border-blue-100 px-1 rounded">{{ $color['stock'] }}</span>
                                        @endif
                                    </span>
                                @endforeach

                                @if(count($extraColors) > 0)
                                    <span
                                        title="{{ implode(', ', array_column($extraColors, 'name')) }}"
                                        class="inline-flex items-center px-2 py-1 rounded-full bg-gray-100 border border-gray-200 text-[11px] font-semibold text-gray-600"
                                    >
                                        {{ __('sales.models.more_colors', ['count' => count($extraColors)]) }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
                <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 text-right mt-auto">
                    <a href="{{ $entry->sales_portal_url }}" class="inline-flex items-center gap-1.5 px-4 py-2 border border-transparent text-sm font-medium rounded-lg shadow-sm text-white bg-primary hover:bg-primary-dark focus:outline-none transition-colors w-full justify-center">
                        <span>{{ __('sales.models.view_price_list') }}</span>
                        <span>{{ app()->getLocale() === 'ar' ? '←' : '→' }}</span>
                    </a>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
