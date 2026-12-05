<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Car;
use Illuminate\Http\JsonResponse;

class CatalogExportController extends Controller
{
    public function export(): JsonResponse
    {
        // Exclude internal STOP (Do Not Sell) records from external catalog exports
        $cars = Car::with(['brand', 'priceEntry'])
            ->get()
            ->filter(function (Car $car): bool {
                $status = strtoupper((string) ($car->priceEntry?->hold_status ?? $car->crm_hold_status ?? 'NO'));
                return $status !== 'STOP';
            })
            ->values();

        // Group Car-backed rows AND standalone PriceEntries (when cars is empty or deleted)
        $records = $cars->map(function (Car $car): array {
            $priceEgp = $car->priceEntry?->official_price ?? $car->official_price;
            $active = $car->priceEntry
                ? strtoupper((string) $car->priceEntry->hold_status) === 'NO'
                : strtoupper((string) $car->crm_hold_status) === 'NO';

            return [
                'brand_id'   => $car->brand_id,
                'brand_name' => $car->brand?->name ?? '',
                'model'      => $car->model_name,
                'year'       => $car->year,
                'category'   => $car->category,
                'sales_code' => $car->model_sales_code,
                'crm_id'     => $car->crm_id ?? $car->priceEntry?->crm_id,
                'price_egp'  => (float) $priceEgp,
                'active'     => $active,
            ];
        });

        // Include PriceEntries whose linked Car was deleted or never created (excluding STOP)
        $coveredSalesCodes = $cars->pluck('model_sales_code')->filter()->all();
        $standaloneEntries = \App\Models\PriceEntry::with('brand')
            ->where(function ($q) {
                $q->whereNull('hold_status')
                    ->orWhere('hold_status', '!=', 'STOP');
            })
            ->where(function ($q) use ($coveredSalesCodes) {
                $q->whereNull('car_id');
                if (! empty($coveredSalesCodes)) {
                    $q->where(function ($sub) use ($coveredSalesCodes) {
                        $sub->whereNull('model_sales_code')
                            ->orWhereNotIn('model_sales_code', $coveredSalesCodes);
                    });
                }
            })
            ->get();

        foreach ($standaloneEntries as $entry) {
            $records->push([
                'brand_id'   => $entry->brand_id,
                'brand_name' => $entry->brand?->name ?? '',
                'model'      => $entry->model_name ?? ($entry->model_sales_code ?? $entry->crm_id ?? ''),
                'year'       => $entry->year,
                'category'   => null,
                'sales_code' => $entry->model_sales_code ?? $entry->crm_id ?? '',
                'crm_id'     => $entry->crm_id,
                'price_egp'  => (float) $entry->official_price,
                'active'     => strtoupper((string) $entry->hold_status) === 'NO',
            ]);
        }

        $grouped = $records->groupBy(function (array $item) {
            return $item['brand_id'] . '_' . $item['model'] . '_' . $item['year'] . '_' . $item['category'];
        });

        $data = [];

        foreach ($grouped as $groupItems) {
            $first = $groupItems->first();

            $trims = $groupItems->map(fn (array $item): array => [
                'name'      => $item['sales_code'],
                'crm_id'    => $item['crm_id'],
                'price_egp' => $item['price_egp'],
                'active'    => $item['active'],
            ])->values()->toArray();

            $data[] = [
                'brand_id'   => $first['brand_id'],
                'brand_name' => $first['brand_name'],
                'model'      => $first['model'],
                'model_ar'   => $first['model'],
                'year'       => $first['year'],
                'category'   => $first['category'],
                'trims'      => $trims,
            ];
        }

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }
}
