<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Car;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PortalController extends Controller
{
    /**
     * Step 1: List all Brands.
     */
    public function index()
    {
        // Business Logic: Sales users see ALL brands.
        $brands = Brand::orderBy('name', 'asc')->get();

        return view('sales.portal.brands', compact('brands'));
    }

    /**
     * Step 2: Show unique Model Names under the selected Brand.
     * Sources models directly from PriceEntry (with Car fallback) so conflicted or
     * car-less entries remain visible in the Price List.
     */
    public function showBrand(Brand $brand)
    {
        $entries = \App\Models\PriceEntry::where('brand_id', $brand->id)
            ->whereIn('hold_status', ['NO', 'Wishing List'])
            ->with('car')
            ->get();

        $models = $entries
            ->map(fn (\App\Models\PriceEntry $entry): ?string => filled($entry->model_name) ? trim($entry->model_name) : (filled($entry->car?->model_name) ? trim($entry->car->model_name) : null))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return view('sales.portal.models', compact('brand', 'models'));
    }

    /**
     * Step 3: Show Model Sales Codes for a specific Model Name under the Brand.
     * Includes conflicted and car-less PriceEntries without dropping rows.
     */
    public function showModels(Brand $brand, string $model_name)
    {
        $priceEntries = \App\Models\PriceEntry::where('brand_id', $brand->id)
            ->whereIn('hold_status', ['NO', 'Wishing List'])
            ->where(function ($query) use ($model_name) {
                $query->where('model_name', $model_name)
                    ->orWhereHas('car', function ($carQuery) use ($model_name) {
                        $carQuery->where('model_name', $model_name);
                    });
            })
            ->with(['car', 'brand'])
            ->get()
            ->sortBy(function ($entry) {
                return $entry->model_sales_code ?? $entry->car?->model_sales_code ?? '';
            })
            ->values();

        // Prepare normalized available colors per entry without any extra queries
        $priceEntries->each(function (\App\Models\PriceEntry $entry): void {
            $rawColors = is_array($entry->available_colors) ? $entry->available_colors : [];

            $normalized = collect($rawColors)
                ->filter(fn ($color): bool => is_array($color))
                ->map(function (array $color): ?array {
                    $name = trim((string) ($color['color_name'] ?? ''));
                    $rawCode = trim((string) ($color['color_code'] ?? ''));
                    $hexCode = preg_match('/^#(?:[0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/', $rawCode) ? $rawCode : null;

                    if ($name === '' && $hexCode === null) {
                        return null;
                    }

                    $interior = trim((string) ($color['interior_color'] ?? ''));
                    $roof     = trim((string) ($color['roof_color'] ?? ''));
                    $stock    = isset($color['stock_count']) && $color['stock_count'] !== '' && $color['stock_count'] !== null
                        ? (int) $color['stock_count']
                        : null;

                    $tooltipParts = [
                        $name !== '' ? $name : $hexCode,
                    ];
                    if ($interior !== '') {
                        $tooltipParts[] = "Interior: {$interior}";
                    }
                    if ($roof !== '') {
                        $tooltipParts[] = "Roof: {$roof}";
                    }
                    if ($stock !== null) {
                        $tooltipParts[] = "Qty: {$stock}";
                    }

                    return [
                        'name'       => $name !== '' ? $name : $hexCode,
                        'color_code' => $hexCode,
                        'interior'   => $interior !== '' ? $interior : null,
                        'roof'       => $roof !== '' ? $roof : null,
                        'stock'      => $stock,
                        'tooltip'    => implode(' • ', $tooltipParts),
                    ];
                })
                ->filter()
                ->values()
                ->all();

            $entry->setAttribute('card_colors', $normalized);
        });

        return view('sales.portal.sales_codes', compact('brand', 'model_name', 'priceEntries'));
    }



    /**
     * Show all active special offers for the assigned brands.
     */
    public function offers()
    {
        $priceEntries = \App\Models\PriceEntry::whereNotNull('offers')
            ->where('offers', '!=', '[]')
            ->whereIn('hold_status', ['NO', 'Wishing List'])
            ->with(['car', 'brand'])
            ->get()
            ->filter(function ($entry) {
                // Filter down to entries that have at least one active offer
                $activeOffers = array_filter($entry->offers ?? [], function ($offer) {
                    return isset($offer['is_active']) && $offer['is_active'] == true;
                });
                return count($activeOffers) > 0;
            });

        return view('sales.portal.offers', compact('priceEntries'));
    }
}
