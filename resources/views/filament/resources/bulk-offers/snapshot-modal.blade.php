@php
    $isRtl = app()->getLocale() === 'ar';
@endphp
<div class="space-y-4">
    {{-- Header Overview Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="p-3 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
            <span class="text-xs text-gray-500 dark:text-gray-400 block font-medium">{{ __('admin.bulk_offer.modal_offer_type') }}</span>
            <span class="text-sm font-semibold text-gray-900 dark:text-white">
                {{ $bulkOffer->offer_type === 'percentage' ? __('admin.offer_type.percentage') : __('admin.offer_type.fixed') }}
            </span>
        </div>
        <div class="p-3 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
            <span class="text-xs text-gray-500 dark:text-gray-400 block font-medium">{{ __('admin.bulk_offer.modal_offer_value') }}</span>
            <span class="text-sm font-semibold text-primary-600 dark:text-primary-400" dir="ltr">
                {{ $bulkOffer->offer_type === 'percentage' ? $bulkOffer->value . '%' : number_format($bulkOffer->value) . ' EGP' }}
            </span>
        </div>
        <div class="p-3 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
            <span class="text-xs text-gray-500 dark:text-gray-400 block font-medium">{{ __('admin.bulk_offer.modal_price_basis') }}</span>
            <span class="text-sm font-semibold text-gray-900 dark:text-white">
                {{ \App\Models\PriceEntry::offerPriceBasisLabel($bulkOffer->price_basis) }}
            </span>
        </div>
        <div class="p-3 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
            <span class="text-xs text-gray-500 dark:text-gray-400 block font-medium">{{ __('admin.bulk_offer.modal_bound_vehicles') }}</span>
            <span class="text-sm font-semibold text-success-600 dark:text-success-400">
                {{ __('admin.bulk_offer.vehicles_count', ['count' => $vehicles->count()]) }}
            </span>
        </div>
    </div>

    @if (!empty($bulkOffer->note))
        <div class="p-3 bg-blue-50 dark:bg-blue-950/40 {{ $isRtl ? 'border-r-4 rounded-l' : 'border-l-4 rounded-r' }} border-blue-500 text-xs text-blue-800 dark:text-blue-300">
            <strong>{{ __('admin.bulk_offer.modal_terms_note') }}</strong> {{ $bulkOffer->note }}
        </div>
    @endif

    {{-- Vehicles Table --}}
    <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden max-h-[60vh] overflow-y-auto">
        <table class="w-full {{ $isRtl ? 'text-right' : 'text-left' }} text-xs divide-y divide-gray-200 dark:divide-gray-700">
            <thead class="bg-gray-100 dark:bg-gray-800 sticky top-0 z-10 text-gray-700 dark:text-gray-300 uppercase font-semibold text-[11px]">
                <tr>
                    <th class="px-3 py-2.5">{{ __('admin.price_entry.brand') }}</th>
                    <th class="px-3 py-2.5">{{ __('admin.price_entry.model') }}</th>
                    <th class="px-3 py-2.5">{{ __('admin.price_entry.sales_code') }}</th>
                    <th class="px-3 py-2.5 text-end">{{ __('admin.bulk_offer.modal_base_price') }}</th>
                    <th class="px-3 py-2.5 text-end">{{ __('admin.bulk_offer.modal_calc_price') }}</th>
                    <th class="px-3 py-2.5 text-center">{{ __('admin.bulk_offer.modal_action') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-800 bg-white dark:bg-gray-900">
                @forelse ($vehicles as $entry)
                    @php
                        $offerSpec = [
                            'price_basis' => $bulkOffer->price_basis,
                            'offer_type'  => $bulkOffer->offer_type,
                            'value'       => (float) $bulkOffer->value,
                        ];
                        $base = $entry->resolveOfferBasePrice($offerSpec);
                        $calc = $entry->calculateOfferPrice($offerSpec);
                    @endphp
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                        <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">
                            {{ $entry->brand?->name ?? '—' }}
                        </td>
                        <td class="px-3 py-2 text-gray-800 dark:text-gray-200">
                            {{ $entry->model_name ?? $entry->car?->model_name ?? '—' }}
                        </td>
                        <td class="px-3 py-2 font-mono text-gray-500 dark:text-gray-400" dir="ltr">
                            {{ $entry->model_sales_code ?? '—' }}
                        </td>
                        <td class="px-3 py-2 text-end font-medium text-gray-700 dark:text-gray-300" dir="ltr">
                            {{ number_format($base) }} EGP
                        </td>
                        <td class="px-3 py-2 text-end font-bold text-success-600 dark:text-success-400" dir="ltr">
                            {{ number_format($calc) }} EGP
                        </td>
                        <td class="px-3 py-2 text-center">
                            <a
                                href="{{ \App\Filament\Resources\PriceEntryResource::getUrl('edit', ['record' => $entry->id]) }}"
                                target="_blank"
                                class="inline-flex items-center text-primary-600 hover:text-primary-500 font-semibold text-xs"
                            >
                                {{ __('admin.bulk_offer.modal_edit_vehicle') }} {{ $isRtl ? '←' : '→' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">
                            {{ __('admin.bulk_offer.modal_empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
