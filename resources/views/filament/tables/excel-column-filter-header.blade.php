@php
    use Illuminate\Support\Js;

    $isWide = (bool) ($config['wide'] ?? false);
    $ternaryItems = $type === 'ternary'
        ? [
            ['value' => '', 'label' => (string) ($config['placeholder'] ?? __('admin.excel_filter.all_entries'))],
            ['value' => '1', 'label' => (string) ($config['trueLabel'] ?? __('admin.excel_filter.yes'))],
            ['value' => '0', 'label' => (string) ($config['falseLabel'] ?? __('admin.excel_filter.no'))],
        ]
        : [];
    $ariaLabel = __('admin.excel_filter.filter_aria', ['title' => $title]);
    $titleTooltip = __('admin.excel_filter.filter_prefix') . ' ' . $title;
@endphp
<span class="excel-col-header" x-data="excelFilterTrigger({{ Js::from($filterName) }},{{ Js::from($type) }},{{ Js::from($title) }},{{ Js::from($isWide) }},{{ Js::from($ternaryItems) }})" x-on:excel-filter-state.window="syncOpen($event.detail)"><span class="excel-col-header-title">{{ $title }}</span><button type="button" class="excel-col-filter-trigger" :class="{'is-active':isActive,'is-open':open}" @mousedown.stop @click.stop.prevent="toggle($el)" @keydown.enter.stop.prevent="toggle($el)" @keydown.space.stop.prevent="toggle($el)" aria-label="{{ $ariaLabel }}" :aria-expanded="open?'true':'false'" title="{{ $titleTooltip }}" data-excel-filter-trigger="{{ $filterName }}" data-excel-filter-mode="{{ $type }}"><svg viewBox="0 0 20 20" fill="currentColor" style="width:.85rem;height:.85rem"><path fill-rule="evenodd" d="M2.628 1.601C5.028 1.206 7.49 1 10 1s4.973.206 7.372.601a.75.75 0 0 1 .628.74v2.288a2.25 2.25 0 0 1-.659 1.59l-4.682 4.683a2.25 2.25 0 0 0-.659 1.59v3.037c0 .684-.31 1.33-.844 1.757l-1.937 1.55A.75.75 0 0 1 8 18.25v-5.757a2.25 2.25 0 0 0-.659-1.591L2.659 6.22A2.25 2.25 0 0 1 2 4.629V2.34a.75.75 0 0 1 .628-.74Z" clip-rule="evenodd"/></svg><span x-show="type==='multi-select'&&activeCount>0" x-text="activeCount" class="excel-col-filter-badge" style="display:none"></span></button></span>