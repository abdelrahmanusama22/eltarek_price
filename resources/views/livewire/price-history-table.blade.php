<div>
    @php($money = fn ($v) => $v === null || $v === '' ? '—' : number_format((float) $v, 2))

    <x-filament::section compact>
        <x-slot name="heading">
            {{ trim(($record->car?->brand?->name ?? '') . ' ' . ($record->car?->model_name ?? '')) ?: __('admin.common.vehicle') }}
        </x-slot>
        <x-slot name="description">{{ $record->model_sales_code }}</x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:.75rem">
            @foreach ([
                __('admin.price_history.official')      => $record->official_price,
                __('admin.price_history.execution')     => $record->execution_price,
                __('admin.price_history.max_selling')   => $record->max_selling_price,
                __('admin.price_history.protection_3m') => $record->protection_3m_price,
                __('admin.price_history.total')         => $record->total_price,
            ] as $label => $value)
                <div>
                    <div style="font-size:.6875rem;text-transform:uppercase;letter-spacing:.04em;opacity:.6">{{ $label }}</div>
                    <div style="font-weight:600;font-variant-numeric:tabular-nums" dir="ltr">{{ $money($value) }}</div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <div style="margin-top:1rem">
        {{ $this->table }}
    </div>

    <x-filament-actions::modals />
</div>
