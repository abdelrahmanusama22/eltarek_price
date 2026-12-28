<div
    x-data="excelFilterPopover()"
    x-on:excel-filter-toggle.window="handleToggle($event.detail)"
    x-on:keydown.escape.window="if (open) close()"
    x-on:resize.window="if (open) updatePosition()"
>
    <div
        x-show="open"
        x-cloak
        x-transition.opacity.duration.120ms
        @click.outside="close()"
        @mousedown.stop
        @click.stop
        @keydown.stop
        class="excel-col-filter-popover"
        :class="{ 'is-wide': wide }"
        :style="`top: ${posTop}px; left: ${posLeft}px;`"
        role="dialog"
        :aria-label="title"
        :data-excel-filter-popover="filterName"
        :data-excel-filter-mode="type"
    >
        <div class="excel-col-filter-head">
            <span class="excel-col-filter-head-title">
                <span>{{ __('admin.excel_filter.filter_prefix') }}</span>
                <span x-text="title"></span>
            </span>
            <button
                type="button"
                class="excel-col-filter-clear-link"
                x-show="isActive"
                @click="clearFilter()"
            >{{ __('admin.excel_filter.clear') }}</button>
        </div>

        <div class="excel-col-filter-body">
            <!-- Searchable Multi-Select Dropdown -->
            <template x-if="type === 'multi-select'">
                <div>
                    <div class="excel-col-filter-search-wrap">
                        <input
                            type="text"
                            x-ref="focusInput"
                            x-model="search"
                            :placeholder="@js(__('admin.excel_filter.search_placeholder', ['title' => '__TITLE__'])).replace('__TITLE__', title)"
                            class="excel-col-filter-input"
                        />
                        <button
                            type="button"
                            class="excel-col-filter-search-clear"
                            x-show="search.length > 0"
                            @click="search = ''"
                            aria-label="{{ __('admin.excel_filter.clear') }}"
                        >&times;</button>
                    </div>

                    <div class="excel-col-filter-bulk-row">
                        <button type="button" class="excel-col-filter-link" @click="selectAllFiltered()">
                            {{ __('admin.excel_filter.select_all') }} (<span x-text="filteredOptions.length"></span>)
                        </button>
                        <button type="button" class="excel-col-filter-link" @click="clearSelection()">
                            {{ __('admin.excel_filter.none') }}
                        </button>
                    </div>

                    <div class="excel-col-filter-list">
                        <div x-show="loading" class="excel-col-filter-empty">...</div>
                        <template x-for="opt in filteredOptions" :key="opt.value">
                            <label class="excel-col-filter-option">
                                <input
                                    type="checkbox"
                                    :checked="selected.includes(opt.value)"
                                    @change="toggleOption(opt.value)"
                                />
                                <span x-text="opt.label" :title="opt.label"></span>
                            </label>
                        </template>
                        <div x-show="!loading && filteredOptions.length === 0" class="excel-col-filter-empty">
                            {{ __('admin.excel_filter.no_matches') }}
                        </div>
                    </div>

                    <div class="excel-col-filter-footer">
                        <span class="excel-col-filter-count" x-text="selected.length > 0 ? (selected.length + ' ' + @js(__('admin.excel_filter.selected_word'))) : @js(__('admin.excel_filter.all_entries'))"></span>
                        <div class="excel-col-filter-actions">
                            <button type="button" class="excel-col-filter-btn-secondary" @click="close()">{{ __('admin.excel_filter.cancel') }}</button>
                            <button type="button" class="excel-col-filter-btn-primary" @click="apply()">{{ __('admin.excel_filter.apply') }}</button>
                        </div>
                    </div>
                </div>
            </template>

            <!-- Searchable Ternary Dropdown -->
            <template x-if="type === 'ternary'">
                <div>
                    <div class="excel-col-filter-search-wrap">
                        <input
                            type="text"
                            x-ref="focusInput"
                            x-model="search"
                            :placeholder="@js(__('admin.excel_filter.search_placeholder', ['title' => '__TITLE__'])).replace('__TITLE__', title)"
                            class="excel-col-filter-input"
                        />
                    </div>
                    <div class="excel-col-filter-list excel-col-filter-list--compact">
                        <template x-for="item in filteredTernaryItems" :key="item.value">
                            <button
                                type="button"
                                class="excel-col-filter-choice"
                                :class="{ 'is-selected': ternaryValue === item.value }"
                                @click="selectTernary(item.value)"
                            >
                                <span x-text="item.label"></span>
                            </button>
                        </template>
                        <div x-show="filteredTernaryItems.length === 0" class="excel-col-filter-empty">
                            {{ __('admin.excel_filter.no_matches') }}
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
