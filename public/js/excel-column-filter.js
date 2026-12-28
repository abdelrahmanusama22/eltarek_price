(function () {
    function registerExcelFilterAlpine() {
        if (!window.Alpine || window.__excelFilterAlpineRegistered) {
            return;
        }
        window.__excelFilterAlpineRegistered = true;

        window.Alpine.data('excelFilterTrigger', function (filterName, type, title, wide, ternaryItems) {
            return {
                open: false,
                filterName: filterName,
                type: type,
                title: title,
                wide: Boolean(wide),
                ternaryItems: Array.isArray(ternaryItems) ? ternaryItems : [],

                currentFilterState() {
                    const filters = (this.$wire && this.$wire.tableFilters) ? this.$wire.tableFilters : {};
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

                syncOpen(detail) {
                    this.open = Boolean(detail && detail.open && detail.filterName === this.filterName && detail.wireId === this.resolveWireId());
                },

                resolveWireId() {
                    if (this.$wire && this.$wire.$id) {
                        return this.$wire.$id;
                    }
                    const host = this.$el ? this.$el.closest('[wire\\:id]') : null;
                    return host ? host.getAttribute('wire:id') : null;
                },

                toggle(triggerEl) {
                    window.dispatchEvent(new CustomEvent('excel-filter-toggle', {
                        detail: {
                            filterName: this.filterName,
                            type: this.type,
                            title: this.title,
                            wide: this.wide,
                            ternaryItems: this.ternaryItems,
                            triggerEl: triggerEl,
                            wireId: this.resolveWireId(),
                        },
                    }));
                },
            };
        });

        window.Alpine.data('excelFilterPopover', function () {
            return {
                open: false,
                loading: false,
                wide: false,
                filterName: '',
                type: 'multi-select',
                title: '',
                wireId: null,
                triggerEl: null,
                options: [],
                ternaryItems: [],
                search: '',
                selected: [],
                ternaryValue: '',
                posTop: 0,
                posLeft: 0,
                optionsCache: {},

                getWire() {
                    if (!this.wireId || !window.Livewire || typeof window.Livewire.find !== 'function') {
                        return null;
                    }
                    return window.Livewire.find(this.wireId);
                },

                currentFilterState() {
                    const wire = this.getWire();
                    if (!wire) return {};
                    const filters = (typeof wire.get === 'function' ? wire.get('tableFilters') : wire.tableFilters) || {};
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

                matchesQuery(label, value, q) {
                    const normalizedLabel = String(label || '').toLowerCase();
                    const normalizedValue = String(value || '').toLowerCase();
                    if (normalizedLabel.includes(q) || normalizedValue.includes(q)) {
                        return true;
                    }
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
                    return this.ternaryItems.filter((item) => String(item.label || '').toLowerCase().includes(q));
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
                    if (!this.triggerEl) return;
                    const rect = this.triggerEl.getBoundingClientRect();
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

                emitState() {
                    window.dispatchEvent(new CustomEvent('excel-filter-state', {
                        detail: {
                            open: this.open,
                            filterName: this.filterName,
                            wireId: this.wireId,
                        },
                    }));
                },

                async handleToggle(detail) {
                    if (!detail) return;
                    if (this.open && this.filterName === detail.filterName && this.wireId === detail.wireId) {
                        this.close();
                        return;
                    }

                    this.filterName = detail.filterName;
                    this.type = detail.type;
                    this.title = detail.title;
                    this.wide = Boolean(detail.wide);
                    this.ternaryItems = Array.isArray(detail.ternaryItems) ? detail.ternaryItems : [];
                    this.triggerEl = detail.triggerEl;
                    this.wireId = detail.wireId;

                    this.syncFromWire();
                    this.updatePosition();
                    this.open = true;
                    this.emitState();

                    if (this.type === 'multi-select') {
                        await this.loadOptions();
                    }

                    this.$nextTick(() => {
                        if (this.$refs.focusInput) {
                            this.$refs.focusInput.focus();
                        }
                    });
                },

                async loadOptions() {
                    const cacheKey = `${this.wireId || ''}:${this.filterName}`;
                    const cached = this.optionsCache[cacheKey];
                    const now = Date.now();

                    if (cached && (now - cached.at) < 30000) {
                        this.options = cached.items;
                        this.loading = false;
                        return;
                    }

                    const wire = this.getWire();
                    if (!wire || typeof wire.call !== 'function') {
                        this.options = [];
                        this.loading = false;
                        return;
                    }

                    this.loading = true;
                    this.options = [];
                    const requestedKey = cacheKey;

                    try {
                        const result = await wire.call('loadExcelFilterOptions', this.filterName);
                        const items = Array.isArray(result) ? result : [];
                        this.optionsCache[requestedKey] = { items: items, at: Date.now() };
                        if (`${this.wireId || ''}:${this.filterName}` === requestedKey) {
                            this.options = items;
                        }
                    } catch (e) {
                        if (`${this.wireId || ''}:${this.filterName}` === requestedKey) {
                            this.options = [];
                        }
                    } finally {
                        if (`${this.wireId || ''}:${this.filterName}` === requestedKey) {
                            this.loading = false;
                        }
                    }
                },

                close() {
                    this.open = false;
                    this.loading = false;
                    this.emitState();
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
                    const visibleValues = this.filteredOptions.map((o) => String(o.value));
                    this.selected = Array.from(new Set([...this.selected, ...visibleValues]));
                },

                clearSelection() {
                    this.selected = [];
                },

                apply() {
                    const wire = this.getWire();
                    const filterName = this.filterName;
                    const selected = [...this.selected];
                    this.close();
                    if (!wire) return;

                    if (this.type === 'multi-select') {
                        if (selected.length === 0) {
                            wire.call('clearColumnFilter', filterName);
                        } else {
                            wire.call('applyColumnFilter', filterName, { values: selected });
                        }
                    }
                },

                selectTernary(val) {
                    const wire = this.getWire();
                    const filterName = this.filterName;
                    this.ternaryValue = val;
                    this.close();
                    if (!wire) return;

                    if (val === '') {
                        wire.call('clearColumnFilter', filterName);
                    } else {
                        wire.call('applyColumnFilter', filterName, { value: val === '1' });
                    }
                },

                clearFilter() {
                    const wire = this.getWire();
                    const filterName = this.filterName;
                    this.selected = [];
                    this.ternaryValue = '';
                    this.search = '';
                    this.close();
                    if (!wire) return;
                    wire.call('clearColumnFilter', filterName);
                },
            };
        });
    }

    if (window.Alpine) {
        registerExcelFilterAlpine();
    } else {
        document.addEventListener('alpine:init', registerExcelFilterAlpine);
    }
})();
