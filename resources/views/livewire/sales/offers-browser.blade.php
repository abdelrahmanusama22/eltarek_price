@php
    use Illuminate\Support\Js;

    $isRtl = app()->getLocale() === 'ar';
    $brandsPayload = $availableBrands->values()->all();
@endphp

<div
    class="space-y-4 sm:space-y-5"
    x-data="{
        handleShortcut(e) {
            const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
            const isEditable = tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable);

            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                this.focusSearch();
                return;
            }

            if (e.key === '/' && !isEditable && !e.ctrlKey && !e.metaKey && !e.altKey) {
                e.preventDefault();
                this.focusSearch();
            }
        },
        focusSearch() {
            if (this.$refs.searchInput) {
                this.$refs.searchInput.focus();
                this.$refs.searchInput.select();
            }
        },
        handleEscape() {
            if (this.$refs.searchInput && this.$refs.searchInput.value.trim() !== '') {
                $wire.clearSearch();
            } else if (this.$refs.searchInput) {
                this.$refs.searchInput.blur();
            }
        },
        async copyText(text, done) {
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                }
                done();
            } catch (err) {}
        }
    }"
    @keydown.window="handleShortcut($event)"
>
    @if ($totalCount === 0)
        <!-- Zero Active Offers in Portal -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-10 text-center">
            <div class="w-14 h-14 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-3">
                <svg class="w-7 h-7 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/>
                </svg>
            </div>
            <h3 class="text-base font-semibold text-gray-900">{{ __('sales.offers.empty_title') }}</h3>
            <p class="mt-1.5 text-gray-500 max-w-sm mx-auto text-xs sm:text-sm">{{ __('sales.offers.empty_body') }}</p>
        </div>
    @else
        <!-- Compact Above-the-Fold Search & Filter Bar -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200/90 p-3 sm:p-4 space-y-2.5">
            <!-- Row 1: Full-Width Search Input (No Clipped Placeholder on Mobile) -->
            <div class="relative">
                <div class="pointer-events-none absolute inset-y-0 {{ $isRtl ? 'right-0 pr-3.5' : 'left-0 pl-3.5' }} flex items-center text-gray-400">
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>

                <input
                    x-ref="searchInput"
                    type="text"
                    wire:model.live.debounce.200ms="search"
                    @keydown.escape.stop.prevent="handleEscape()"
                    placeholder="{{ __('sales.offers.search_placeholder') }}"
                    aria-label="{{ __('sales.offers.search_aria') }}"
                    data-offers-search-input
                    autocomplete="off"
                    class="w-full rounded-xl border border-gray-300 bg-gray-50/70 {{ $isRtl ? 'pr-10 pl-10 sm:pl-24' : 'pl-10 pr-10 sm:pr-24' }} py-2.5 text-sm text-gray-900 placeholder-gray-400 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition-all"
                />

                <!-- Trailing Controls -->
                <div class="absolute inset-y-0 {{ $isRtl ? 'left-2.5' : 'right-2.5' }} flex items-center gap-1.5">
                    <span
                        wire:loading.flex
                        wire:target="search,selectType,selectBrand,clearSearch,clearFilters"
                        class="items-center text-primary"
                        aria-hidden="true"
                    >
                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                    </span>

                    @if (trim($search) !== '')
                        <button
                            type="button"
                            wire:click="clearSearch"
                            data-offers-clear-search
                            title="{{ __('sales.offers.clear_search') }}"
                            aria-label="{{ __('sales.offers.clear_search') }}"
                            class="inline-flex items-center justify-center w-6 h-6 rounded-md text-gray-500 hover:text-gray-900 hover:bg-gray-200/80 transition-colors cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    @else
                        <span
                            class="hidden sm:inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-gray-100 border border-gray-200 text-[10px] font-mono font-semibold text-gray-500 select-none"
                            title="{{ __('sales.offers.shortcut_hint') }}"
                            dir="ltr"
                        >
                            / · Ctrl K
                        </span>
                    @endif
                </div>
            </div>

            <!-- Row 2: Offer Type Pills + Live Count & Clear on One Compact Row -->
            <div class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar max-w-full py-0.5">
                    <button
                        type="button"
                        wire:click="$set('selectedType', '')"
                        data-offers-type-chip="all"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold border whitespace-nowrap shrink-0 transition-all cursor-pointer {{ $selectedType === '' ? 'bg-primary text-white border-primary shadow-xs' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-red-50 hover:text-primary hover:border-red-200' }}"
                    >
                        <span>{{ __('sales.offers.chip_all') }}</span>
                        <span class="text-[10px] font-bold opacity-85 tabular-nums" dir="ltr">{{ $totalCount }}</span>
                    </button>

                    @foreach ($availableTypes as $typeChip)
                        @php $isTypeActive = $selectedType === $typeChip['key']; @endphp
                        <button
                            type="button"
                            wire:key="offer-type-chip-{{ $typeChip['key'] }}"
                            wire:click="selectType('{{ $typeChip['key'] }}')"
                            data-offers-type-chip="{{ $typeChip['key'] }}"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold border whitespace-nowrap shrink-0 transition-all cursor-pointer {{ $isTypeActive ? 'bg-primary text-white border-primary shadow-xs' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-red-50 hover:text-primary hover:border-red-200' }}"
                        >
                            <span>{{ $typeChip['label'] }}</span>
                            <span class="text-[10px] font-bold opacity-80 tabular-nums" dir="ltr">{{ $typeChip['count'] }}</span>
                        </button>
                    @endforeach
                </div>

                <!-- Live Results Counter & Reset -->
                <div class="flex items-center gap-2.5 text-[11px] sm:text-xs shrink-0 {{ $isRtl ? 'mr-auto sm:mr-0' : 'ml-auto sm:ml-0' }}">
                    <span class="inline-flex items-center gap-1.5 text-gray-600 font-medium whitespace-nowrap" data-offers-results-counter>
                        <span class="w-1.5 h-1.5 rounded-full {{ $shownCount > 0 ? 'bg-emerald-500' : 'bg-amber-400' }}"></span>
                        <span>{{ __('sales.offers.showing_count', ['shown' => $shownCount, 'total' => $totalCount]) }}</span>
                    </span>

                    @if ($hasActiveFilters)
                        <button
                            type="button"
                            wire:click="clearFilters"
                            data-offers-reset-all
                            class="inline-flex items-center gap-1 text-primary hover:text-primary-dark font-semibold whitespace-nowrap transition-colors cursor-pointer"
                        >
                            <span>{{ __('sales.offers.clear_all') }}</span>
                        </button>
                    @endif
                </div>
            </div>

            <!-- Row 3: Single-Row Horizontal Scrollable Brand Strip + Searchable Brand Picker Popover -->
            @if ($availableBrands->count() > 1)
                <div
                    class="flex items-center gap-2 pt-2 border-t border-gray-100"
                    x-data="{
                        open: false,
                        brandQuery: '',
                        brands: {{ Js::from($brandsPayload) }},
                        get filteredBrands() {
                            const q = this.brandQuery.trim().toLowerCase();
                            if (!q) return this.brands;
                            return this.brands.filter(b => b.name.toLowerCase().includes(q));
                        },
                        pickBrand(id) {
                            this.open = false;
                            this.brandQuery = '';
                            $wire.selectBrand(String(id));
                        },
                        pickAll() {
                            this.open = false;
                            this.brandQuery = '';
                            $wire.set('selectedBrand', '');
                        }
                    }"
                    @click.outside="open = false"
                    @keydown.escape.window="open = false"
                >
                    <!-- Horizontal Scroll Strip with Subtle Fade Affordance -->
                    <div class="relative flex-1 min-w-0">
                        <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar py-0.5 {{ $isRtl ? 'pl-6' : 'pr-6' }}" data-offers-brand-strip>
                            <button
                                type="button"
                                wire:click="$set('selectedBrand', '')"
                                data-offers-brand-chip="all"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold border whitespace-nowrap shrink-0 transition-all cursor-pointer {{ $selectedBrand === '' ? 'bg-gray-900 text-white border-gray-900 shadow-xs' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50 hover:border-gray-300' }}"
                            >
                                <span>{{ __('sales.offers.chip_all_brands') }}</span>
                            </button>

                            @foreach ($availableBrands as $brandChip)
                                @php $isBrandActive = $selectedBrand === $brandChip['id']; @endphp
                                <button
                                    type="button"
                                    wire:key="offer-brand-chip-{{ $brandChip['id'] }}"
                                    wire:click="selectBrand('{{ $brandChip['id'] }}')"
                                    data-offers-brand-chip="{{ $brandChip['id'] }}"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold border whitespace-nowrap shrink-0 transition-all cursor-pointer {{ $isBrandActive ? 'bg-gray-900 text-white border-gray-900 shadow-xs' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50 hover:border-gray-300' }}"
                                >
                                    <span>{{ $brandChip['name'] }}</span>
                                    <span class="text-[10px] font-bold tabular-nums {{ $isBrandActive ? 'text-gray-300' : 'text-gray-400' }}" dir="ltr">{{ $brandChip['count'] }}</span>
                                </button>
                            @endforeach
                        </div>
                        <!-- Scroll Fade Affordance -->
                        <div class="pointer-events-none absolute inset-y-0 {{ $isRtl ? 'left-0 bg-gradient-to-r' : 'right-0 bg-gradient-to-l' }} from-white via-white/80 to-transparent w-7"></div>
                    </div>

                    <!-- Compact Searchable Brand Jump Popover -->
                    <div class="relative shrink-0">
                        <button
                            type="button"
                            @click="open = !open; if (open) $nextTick(() => $refs.brandJumpInput?.focus())"
                            data-offers-brand-picker-trigger
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold border border-gray-200 bg-gray-50 hover:bg-gray-100 text-gray-700 transition-colors cursor-pointer whitespace-nowrap"
                            :aria-expanded="open ? 'true' : 'false'"
                        >
                            <span>{{ __('sales.offers.filter_brand_label') }}</span>
                            <span class="text-[10px] font-bold text-gray-400 tabular-nums" dir="ltr">({{ $availableBrands->count() }})</span>
                            <svg class="w-3.5 h-3.5 text-gray-500 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <div
                            x-show="open"
                            x-cloak
                            x-transition.opacity.duration.120ms
                            class="absolute {{ $isRtl ? 'left-0' : 'right-0' }} mt-1.5 w-60 rounded-xl bg-white border border-gray-200 shadow-xl z-40 overflow-hidden"
                        >
                            <div class="p-2 border-b border-gray-100 bg-gray-50">
                                <input
                                    x-ref="brandJumpInput"
                                    type="text"
                                    x-model="brandQuery"
                                    placeholder="{{ __('sales.offers.jump_brand_ph') }}"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 placeholder-gray-400 focus:border-primary focus:ring-1 focus:ring-primary/30 outline-none"
                                />
                            </div>
                            <div class="max-h-56 overflow-y-auto py-1 divide-y divide-gray-50">
                                <button
                                    type="button"
                                    @click="pickAll()"
                                    class="w-full px-3 py-2 text-xs font-semibold {{ $isRtl ? 'text-right' : 'text-left' }} flex items-center justify-between hover:bg-gray-50 cursor-pointer {{ $selectedBrand === '' ? 'text-primary bg-red-50/50' : 'text-gray-700' }}"
                                >
                                    <span>{{ __('sales.offers.chip_all_brands') }}</span>
                                    <span class="text-[10px] font-bold text-gray-400 tabular-nums" dir="ltr">{{ $totalCount }}</span>
                                </button>
                                <template x-for="b in filteredBrands" :key="b.id">
                                    <button
                                        type="button"
                                        @click="pickBrand(b.id)"
                                        class="w-full px-3 py-2 text-xs font-medium {{ $isRtl ? 'text-right' : 'text-left' }} flex items-center justify-between hover:bg-red-50/60 hover:text-primary cursor-pointer text-gray-700"
                                    >
                                        <span class="truncate" x-text="b.name"></span>
                                        <span class="text-[10px] font-bold text-gray-400 tabular-nums shrink-0" dir="ltr" x-text="b.count"></span>
                                    </button>
                                </template>
                                <div x-show="filteredBrands.length === 0" class="px-3 py-4 text-center text-xs text-gray-400">
                                    {{ __('sales.offers.no_brand_match') }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <!-- Zero Matches Empty State -->
        @if ($offers->isEmpty())
            <div class="bg-white rounded-2xl shadow-sm border border-dashed border-gray-300 p-8 sm:p-10 text-center" data-offers-no-matches>
                <div class="w-12 h-12 bg-red-50 text-primary rounded-2xl flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <h3 class="text-base font-bold text-gray-900">{{ __('sales.offers.no_match_title') }}</h3>
                <p class="mt-1.5 text-xs sm:text-sm text-gray-500 max-w-md mx-auto">{{ __('sales.offers.no_match_body') }}</p>
                <div class="mt-4">
                    <button
                        type="button"
                        wire:click="clearFilters"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs sm:text-sm font-bold shadow-sm transition-colors cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        <span>{{ __('sales.offers.clear_all') }}</span>
                    </button>
                </div>
            </div>
        @else
            <!-- High-Craft Compact Offer Cards Grid -->
            <div
                class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5 sm:gap-4 transition-opacity duration-150"
                wire:loading.class="opacity-60"
                wire:target="search,selectType,selectBrand,clearSearch,clearFilters"
            >
                @foreach ($offers as $card)
                    <article
                        wire:key="offer-card-{{ $card['key'] }}"
                        class="bg-white rounded-2xl border border-gray-200/90 hover:border-red-200 shadow-xs hover:shadow-md transition-all duration-200 flex flex-col overflow-hidden"
                    >
                        <div class="p-4 flex-1 flex flex-col">
                            <!-- Top Row: Brand Mark + Meta + HOT DEAL Pill -->
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <div class="w-8 h-8 rounded-lg bg-gray-50 border border-gray-100 flex items-center justify-center shrink-0 overflow-hidden p-1">
                                        @if ($card['brand_logo_url'])
                                            <img src="{{ $card['brand_logo_url'] }}" alt="{{ $card['brand_name'] }}" class="w-full h-full object-contain">
                                        @else
                                            <span class="text-xs font-extrabold text-primary">{{ $card['brand_initial'] }}</span>
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1 text-xs font-bold text-gray-800 truncate">
                                            <span>{!! $this->highlight($card['brand_name']) !!}</span>
                                            @if ($card['year'] !== '')
                                                <span class="text-gray-300">•</span>
                                                <span class="text-gray-500 font-semibold tabular-nums" dir="ltr">{!! $this->highlight($card['year']) !!}</span>
                                            @endif
                                        </div>
                                        @if ($card['model_name'] !== '')
                                            <div class="text-[11px] text-gray-500 truncate">
                                                {!! $this->highlight($card['model_name']) !!}
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-50 text-primary border border-red-200/80 text-[10px] font-bold tracking-wide shrink-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M12.395 2.553a1 1 0 00-1.45-.385c-.345.23-.614.558-.822.88-.214.33-.403.713-.57 1.116-.334.804-.614 1.768-.84 2.734a31.365 31.365 0 00-.613 3.58 2.64 2.64 0 01-.945-1.067c-.328-.68-.398-1.534-.398-2.654A1 1 0 005.05 6.05 6.981 6.981 0 003 11a7 7 0 1011.95-4.95c-.592-.591-.98-.985-1.348-1.467-.363-.476-.724-1.063-1.207-2.03zM12.12 15.12A3 3 0 017 13s.879.5 2.5.5c0-1 .5-4 1.25-4.5.5 1 .786 1.293 1.371 1.879A2.99 2.99 0 0113 13a2.99 2.99 0 01-.879 2.121z" clip-rule="evenodd" />
                                    </svg>
                                    <span>{{ __('sales.offers.hot_deal') }}</span>
                                </span>
                            </div>

                            <!-- Vehicle Trim / Sales Code & Offer Title -->
                            <div class="mt-3">
                                <h3 class="text-sm font-bold text-gray-900 leading-snug break-words">
                                    {!! $this->highlight($card['sales_code']) !!}
                                </h3>
                                <p class="mt-1 text-xs sm:text-[13px] font-semibold text-primary leading-snug">
                                    {!! $this->highlight($card['offer_title']) !!}
                                </p>

                                <!-- Compact Metadata Badges -->
                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold {{ $card['offer_basis'] === \App\Models\PriceEntry::OFFER_BASIS_OFFICIAL ? 'bg-indigo-50 text-indigo-700 border border-indigo-100' : 'bg-gray-100 text-gray-600 border border-gray-200/70' }}">
                                        {{ $card['offer_basis_label'] }}
                                    </span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold {{ $card['offer_type'] === 'percentage' ? 'bg-sky-50 text-sky-700 border border-sky-100' : 'bg-emerald-50 text-emerald-700 border border-emerald-100' }}">
                                        {{ $card['offer_type_label'] }}
                                    </span>
                                    @if ($card['has_conflict'])
                                        <span
                                            title="{{ __('sales.models.crm_conflict_title', ['summary' => $card['conflict_summary']]) }}"
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                                        >
                                            {{ __('sales.models.crm_sync_review') }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <!-- Structured Price / Offer Highlight Strip -->
                            <div class="mt-3 rounded-xl bg-gray-50 border border-gray-100 px-3 py-2.5">
                                @if ($card['is_wishing_list'])
                                    <div class="flex items-center justify-between">
                                        <span class="text-sm font-bold italic text-gray-600">{{ __('sales.models.wishing_list') }}</span>
                                    </div>
                                @else
                                    <div class="flex items-baseline justify-between gap-2 flex-wrap">
                                        <div class="flex items-baseline gap-1" dir="ltr">
                                            <span class="text-lg sm:text-xl font-extrabold text-gray-900 tabular-nums tracking-tight">{{ number_format((float) $card['final_price'], 0) }}</span>
                                            <span class="text-[11px] font-bold text-gray-500">{{ __('sales.currency') }}</span>
                                        </div>

                                        @if ($card['delta_label'])
                                            <span
                                                dir="ltr"
                                                class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-bold tabular-nums {{ $card['is_discount'] ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-primary border border-red-200' }}"
                                            >
                                                {{ $card['delta_label'] }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="mt-0.5 text-[11px] text-gray-400 line-through tabular-nums">
                                        {{ __('sales.offers.was_price', ['price' => number_format((float) $card['base_price'], 0)]) }}
                                    </div>
                                @endif
                            </div>

                            <!-- Compact Offer Note -->
                            @if ($card['offer_note'] !== '')
                                <p class="mt-2.5 px-2.5 py-1.5 rounded-lg bg-red-50/70 border border-red-100/80 text-[11px] text-red-800 leading-relaxed">
                                    {!! $this->highlight($card['offer_note']) !!}
                                </p>
                            @endif

                            <!-- Inline Compact Color Swatches -->
                            @if (! empty($card['colors']))
                                <div class="mt-3 flex items-center gap-1.5 flex-wrap">
                                    <span class="text-[10px] font-semibold text-gray-400">{{ __('sales.models.available_colors') }}:</span>
                                    <div class="flex items-center gap-1 flex-wrap">
                                        @foreach (array_slice($card['colors'], 0, 8) as $color)
                                            <span
                                                class="inline-block w-4 h-4 rounded-full border border-white shadow-xs ring-1 ring-gray-300"
                                                style="background-color: {{ $color['code'] }}"
                                                title="{{ $color['name'] ?: 'Color' }}"
                                            ></span>
                                        @endforeach
                                        @if (count($card['colors']) > 8)
                                            <span class="text-[10px] font-bold text-gray-500 tabular-nums" dir="ltr">+{{ count($card['colors']) - 8 }}</span>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            <!-- Clean Compact Footer Actions -->
                            <div class="mt-auto pt-3 mt-3 border-t border-gray-100 flex items-center gap-2">
                                <a
                                    href="{{ $card['detail_url'] }}"
                                    class="flex-1 inline-flex justify-center items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold text-white bg-gray-900 hover:bg-black transition-colors"
                                >
                                    <span>{{ __('sales.offers.view_details') }}</span>
                                    <svg class="w-3.5 h-3.5 {{ $isRtl ? 'rotate-180' : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                </a>

                                <button
                                    type="button"
                                    x-data="{ copied: false, quote: {{ Js::from($card['quote_text']) }} }"
                                    @click="copyText(quote, () => { copied = true; setTimeout(() => copied = false, 2000); })"
                                    title="{{ __('sales.offers.copy_quote_title') }}"
                                    aria-label="{{ __('sales.offers.copy_quote_title') }}"
                                    class="inline-flex items-center justify-center gap-1 px-2.5 py-2 rounded-lg text-xs font-semibold border transition-colors cursor-pointer shrink-0"
                                    :class="copied ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50 hover:border-gray-300'"
                                >
                                    <svg x-show="!copied" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2" />
                                    </svg>
                                    <svg x-show="copied" x-cloak class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <span x-text="copied ? {{ Js::from(__('sales.offers.copied')) }} : {{ Js::from(__('sales.offers.copy_quote')) }}"></span>
                                </button>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    @endif
</div>
