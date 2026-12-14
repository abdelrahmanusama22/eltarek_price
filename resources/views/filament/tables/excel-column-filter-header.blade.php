@php
    use Illuminate\Support\Js;

    $isWide = (bool) ($config['wide'] ?? false);

    $optionsList = [];
    if ($type === 'multi-select') {
        foreach (($config['options'] ?? []) as $val => $label) {
            $optionsList[] = [
                'value' => (string) $val,
                'label' => (string) $label,
            ];
        }
    }

    $ternaryItems = $type === 'ternary'
        ? [
            ['value' => '', 'label' => (string) ($config['placeholder'] ?? __('admin.excel_filter.all_entries'))],
            ['value' => '1', 'label' => (string) ($config['trueLabel'] ?? __('admin.excel_filter.yes'))],
            ['value' => '0', 'label' => (string) ($config['falseLabel'] ?? __('admin.excel_filter.no'))],
        ]
        : [];
@endphp

<span
    class="excel-col-header"
    x-data="{
        open: false,
        wide: {{ Js::from($isWide) }},
        filterName: {{ Js::from($filterName) }},
        type: {{ Js::from($type) }},
        title: {{ Js::from($title) }},
        options: {{ Js::from($optionsList) }},
        ternaryItems: {{ Js::from($ternaryItems) }},
        search: '',
        selected: [],
        ternaryValue: '',
        posTop: 0,
        posLeft: 0,

        currentFilterState() {
            const filters = $wire.tableFilters || {};
            return filters[this.filterName] || {};
        },

        get isActive() {
            const state = this.currentFilterState();
            if (this.type === 'multi-select') {
                return Array.isArray(state.values) && state.values.filter((v) => v !== null && v !== '').length > 0;
            }
            if (this.type === 'ternary') {
                return state.value !== undefined && state.value !== null && String(state.value) !== '';
            }
            return false;
        },

        get activeCount() {
            if (this.type !== 'multi-select') {
                return 0;
            }
            const state = this.currentFilterState();
            return Array.isArray(state.values)
                ? state.values.filter((v) => v !== null && v !== '').length
                : 0;
        },

        matchesQuery(label, value, q) {
            const normalizedLabel = label.toLowerCase();
            const normalizedValue = value.toLowerCase();
            if (normalizedLabel.includes(q) || normalizedValue.includes(q)) {
                return true;
            }
            // Allow searching formatted numbers without commas (e.g. '2000000' matches '2,000,000.00 EGP')
            const strippedQuery = q.replace(/,/g, '');
            return strippedQuery !== '' && normalizedLabel.replace(/,/g, '').includes(strippedQuery);
        },

        get filteredOptions() {
            const q = this.search.trim().toLowerCase();
            if (!q) {
                return this.options;
            }
            return this.options.filter((opt) => this.matchesQuery(opt.label, opt.value, q));
        },

        get filteredTernaryItems() {
            const q = this.search.trim().toLowerCase();
            if (!q) {
                return this.ternaryItems;
            }
            return this.ternaryItems.filter((item) => item.label.toLowerCase().includes(q));
        },

        syncFromWire() {
            const state = this.currentFilterState();
            this.search = '';
            if (this.type === 'multi-select') {
                this.selected = Array.isArray(state.values)
                    ? state.values.map((v) => String(v)).filter((v) => v !== '')
                    : [];
            } else if (this.type === 'ternary') {
                if (state.value === true || state.value === 1 || state.value === '1') {
                    this.ternaryValue = '1';
                } else if (state.value === false || state.value === 0 || state.value === '0') {
                    this.ternaryValue = '0';
                } else {
                    this.ternaryValue = '';
                }
            }
        },

        updatePosition() {
            const trigger = this.$refs.trigger;
            if (!trigger) return;
            const rect = trigger.getBoundingClientRect();
            const popoverWidth = this.wide ? 352 : 288;
            const estimatedHeight = this.type === 'multi-select' ? 360 : 230;
            const viewportWidth = window.innerWidth;
            const viewportHeight = window.innerHeight;
            const isRtl = document.documentElement.dir === 'rtl';

            let left = isRtl ? (rect.right - popoverWidth) : rect.left;
            if (!isRtl && left + popoverWidth > viewportWidth - 12) {
                left = Math.max(12, rect.right - popoverWidth);
            } else if (isRtl && left < 12) {
                left = Math.min(rect.left, viewportWidth - popoverWidth - 12);
            }
            left = Math.max(12, Math.min(left, viewportWidth - popoverWidth - 12));

            let top = rect.bottom + 6;
            if (top + estimatedHeight > viewportHeight - 12 && rect.top > estimatedHeight) {
                top = Math.max(12, rect.top - estimatedHeight - 6);
            }

            this.posTop = Math.round(top);
            this.posLeft = Math.round(left);
        },

        toggle() {
            if (this.open) {
                this.open = false;
                return;
            }
            window.dispatchEvent(new CustomEvent('excel-filter-open', { detail: { name: this.filterName } }));
            this.syncFromWire();
            this.updatePosition();
            this.open = true;
            this.$nextTick(() => {
                if (this.$refs.focusInput) {
                    this.$refs.focusInput.focus();
                }
            });
        },

        close() {
            this.open = false;
        },

        toggleOption(val) {
            const key = String(val);
            if (this.selected.includes(key)) {
                this.selected = this.selected.filter((item) => item !== key);
            } else {
                this.selected = [...this.selected, key];
            }
        },

        selectAllFiltered() {
            const visibleValues = this.filteredOptions.map((o) => o.value);
            this.selected = Array.from(new Set([...this.selected, ...visibleValues]));
        },

        clearSelection() {
            this.selected = [];
        },

        apply() {
            this.open = false;
            if (this.type === 'multi-select') {
                if (this.selected.length === 0) {
                    $wire.call('clearColumnFilter', this.filterName);
                } else {
                    $wire.call('applyColumnFilter', this.filterName, { values: [...this.selected] });
                }
            }
        },

        selectTernary(val) {
            this.ternaryValue = val;
            this.open = false;
            if (val === '') {
                $wire.call('clearColumnFilter', this.filterName);
            } else {
                $wire.call('applyColumnFilter', this.filterName, { value: val === '1' });
            }
        },

        clearFilter() {
            this.open = false;
            this.selected = [];
            this.ternaryValue = '';
            this.search = '';
            $wire.call('clearColumnFilter', this.filterName);
        },
    }"
    x-on:excel-filter-open.window="if ($event.detail && $event.detail.name !== filterName) open = false"
    x-on:keydown.escape.window="if (open) close()"
    x-on:resize.window="if (open) updatePosition()"
>
    <span class="excel-col-header-title">{{ $title }}</span>

    <button
        type="button"
        x-ref="trigger"
        class="excel-col-filter-trigger"
        :class="{ 'is-active': isActive, 'is-open': open }"
        @mousedown.stop
        @click.stop.prevent="toggle()"
        @keydown.enter.stop.prevent="toggle()"
        @keydown.space.stop.prevent="toggle()"
        aria-label="{{ __('admin.excel_filter.filter_aria', ['title' => $title]) }}"
        :aria-expanded="open ? 'true' : 'false'"
        title="{{ __('admin.excel_filter.filter_aria', ['title' => $title]) }}"
        data-excel-filter-trigger="{{ $filterName }}"
    >
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width: 0.85rem; height: 0.85rem;">
            <path fill-rule="evenodd" d="M2.628 1.601C5.028 1.206 7.49 1 10 1s4.973.206 7.372.601a.75.75 0 0 1 .628.74v2.288a2.25 2.25 0 0 1-.659 1.59l-4.682 4.683a2.25 2.25 0 0 0-.659 1.59v3.037c0 .684-.31 1.33-.844 1.757l-1.937 1.55A.75.75 0 0 1 8 18.25v-5.757a2.25 2.25 0 0 0-.659-1.591L2.659 6.22A2.25 2.25 0 0 1 2 4.629V2.34a.75.75 0 0 1 .628-.74Z" clip-rule="evenodd" />
        </svg>
        <span
            x-show="type === 'multi-select' && activeCount > 0"
            x-text="activeCount"
            class="excel-col-filter-badge"
            style="display: none;"
        ></span>
    </button>

    <template x-teleport="body">
        <div
            x-show="open"
            x-transition.opacity.duration.120ms
            @click.outside="close()"
            @mousedown.stop
            @click.stop
            @keydown.stop
            class="excel-col-filter-popover {{ $isWide ? 'is-wide' : '' }}"
            :style="`top: ${posTop}px; left: ${posLeft}px;`"
            role="dialog"
            aria-label="{{ __('admin.excel_filter.filter_aria', ['title' => $title]) }}"
            data-excel-filter-popover="{{ $filterName }}"
            data-excel-filter-mode="{{ $type }}"
            style="display: none;"
        >
            <div class="excel-col-filter-popover-head">
                <span class="excel-col-filter-popover-title">{{ __('admin.excel_filter.filter_prefix') }} {{ $title }}</span>
                <button
                    type="button"
                    x-show="isActive"
                    @click.prevent="clearFilter()"
                    class="excel-col-filter-link"
                    style="display: none;"
                >
                    {{ __('admin.excel_filter.clear') }}
                </button>
            </div>

            @if ($type === 'multi-select')
                <div class="excel-col-filter-body">
                    <input
                        type="text"
                        x-ref="focusInput"
                        x-model="search"
                        placeholder="{{ __('admin.excel_filter.search_placeholder', ['title' => $title]) }}"
                        class="excel-col-filter-input"
                    />

                    <div class="excel-col-filter-quick-row">
                        <span x-text="`${selected.length} ${@js(__('admin.excel_filter.selected_word'))} (${filteredOptions.length}/${options.length})`"></span>
                        <div style="display: inline-flex; gap: 0.625rem;">
                            <button type="button" @click.prevent="selectAllFiltered()" class="excel-col-filter-link">{{ __('admin.excel_filter.select_all') }}</button>
                            <button type="button" @click.prevent="clearSelection()" class="excel-col-filter-link">{{ __('admin.excel_filter.none') }}</button>
                        </div>
                    </div>

                    <div class="excel-col-filter-options">
                        <template x-for="opt in filteredOptions" :key="opt.value">
                            <label class="excel-col-filter-option" :class="{ 'is-selected': selected.includes(opt.value) }">
                                <input
                                    type="checkbox"
                                    class="excel-col-filter-checkbox"
                                    :checked="selected.includes(opt.value)"
                                    @change="toggleOption(opt.value)"
                                />
                                <span class="excel-col-filter-option-text" x-text="opt.label" :title="opt.label"></span>
                            </label>
                        </template>
                        <div x-show="filteredOptions.length === 0" class="excel-col-filter-empty" style="display: none;">
                            {{ __('admin.excel_filter.no_matches') }}
                        </div>
                    </div>
                </div>

                <div class="excel-col-filter-foot">
                    <button type="button" @click.prevent="close()" class="excel-col-filter-btn excel-col-filter-btn-secondary">{{ __('admin.excel_filter.cancel') }}</button>
                    <button type="button" @click.prevent="apply()" class="excel-col-filter-btn excel-col-filter-btn-primary">{{ __('admin.excel_filter.apply') }}</button>
                </div>
            @elseif ($type === 'ternary')
                <div class="excel-col-filter-body">
                    <input
                        type="text"
                        x-ref="focusInput"
                        x-model="search"
                        placeholder="{{ __('admin.excel_filter.search_placeholder', ['title' => $title]) }}"
                        class="excel-col-filter-input"
                    />

                    <div class="excel-col-filter-options">
                        <template x-for="item in filteredTernaryItems" :key="item.value">
                            <button
                                type="button"
                                @click.prevent="selectTernary(item.value)"
                                class="excel-col-filter-option"
                                :class="{ 'is-selected': ternaryValue === item.value }"
                                style="justify-content: space-between;"
                            >
                                <span x-text="item.label"></span>
                                <svg
                                    x-show="ternaryValue === item.value"
                                    xmlns="http://www.w3.org/2000/svg"
                                    viewBox="0 0 20 20"
                                    fill="currentColor"
                                    style="width: 0.9rem; height: 0.9rem; flex-shrink: 0; display: none;"
                                >
                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                </svg>
                            </button>
                        </template>
                        <div x-show="filteredTernaryItems.length === 0" class="excel-col-filter-empty" style="display: none;">
                            {{ __('admin.excel_filter.no_matches') }}
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </template>
</span>
