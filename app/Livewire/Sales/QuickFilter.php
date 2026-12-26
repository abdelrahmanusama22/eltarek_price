<?php

namespace App\Livewire\Sales;

use App\Models\Brand;
use App\Models\PriceEntry;
use Livewire\Component;

class QuickFilter extends Component
{
    public $brands;

    public $selectedBrand = null;

    public $selectedModelName = null;

    public function mount($brands = null): void
    {
        $this->brands = $brands ?? Brand::orderBy('name', 'asc')->get();
    }

    public function updatedSelectedBrand($value): void
    {
        $this->selectedBrand = filled($value) ? $value : null;
        $this->selectedModelName = null;
    }

    public function updatedSelectedModelName($value): void
    {
        $this->selectedModelName = filled($value) ? $value : null;

        if ($this->selectedModelName) {
            $entry = PriceEntry::whereIn('hold_status', ['NO', 'Wishing List'])
                ->where(function ($query) {
                    $query->where('model_name', $this->selectedModelName)
                        ->orWhereHas('car', function ($carQuery) {
                            $carQuery->where('model_name', $this->selectedModelName);
                        });
                })
                ->when($this->selectedBrand, fn ($query) => $query->where('brand_id', $this->selectedBrand))
                ->first();

            if ($entry) {
                $this->selectedBrand = $entry->brand_id;
            }
        }
    }

    public function selectModel(string $modelName): void
    {
        $this->updatedSelectedModelName($modelName);
    }

    public function clearModel(): void
    {
        $this->selectedModelName = null;
    }

    public function clearFilters(): void
    {
        $this->selectedBrand = null;
        $this->selectedModelName = null;
    }

    public function render()
    {
        $modelsQuery = PriceEntry::whereIn('hold_status', ['NO', 'Wishing List'])->with('car');

        if ($this->selectedBrand) {
            $modelsQuery->where('brand_id', $this->selectedBrand);
        }

        $visibleEntries = $modelsQuery->get();

        $groupedByModel = $visibleEntries
            ->map(function (PriceEntry $entry): ?array {
                $resolvedModel = filled($entry->model_name)
                    ? trim((string) $entry->model_name)
                    : (filled($entry->car?->model_name) ? trim((string) $entry->car->model_name) : null);

                if (! filled($resolvedModel)) {
                    return null;
                }

                return [
                    'model_name' => $resolvedModel,
                    'entry'      => $entry,
                ];
            })
            ->filter()
            ->groupBy('model_name')
            ->sortKeys();

        $availableModelNames = $groupedByModel->keys()->values()->toArray();

        $unpublishedLookup = PriceEntry::unpublishedOfferLookup();

        $brandModels = $this->selectedBrand
            ? $groupedByModel->map(function ($items, string $modelName) use ($unpublishedLookup): array {
                $entries = $items->pluck('entry');

                $activeOffersCount = $entries->sum(fn (PriceEntry $entry): int => count($entry->salesVisibleOffers($unpublishedLookup)));

                // Only expose starting price from publicly priced (`NO`) entries; never leak Wishing List prices.
                $publicPrices = $entries
                    ->filter(fn (PriceEntry $entry): bool => $entry->hold_status === 'NO' && $entry->execution_price !== null)
                    ->pluck('execution_price')
                    ->map(fn ($price): float => (float) $price);

                $isWishingListOnly = $entries->isNotEmpty()
                    && $entries->every(fn (PriceEntry $entry): bool => $entry->hold_status === 'Wishing List');

                return [
                    'name'                 => $modelName,
                    'entries_count'        => $entries->count(),
                    'has_offers'           => $activeOffersCount > 0,
                    'is_wishing_list_only' => $isWishingListOnly,
                    'starting_price'       => $publicPrices->isNotEmpty() ? $publicPrices->min() : null,
                ];
            })->values()->all()
            : [];

        $results = [];
        $displayBrands = collect($this->brands);
        $activeBrand = $this->selectedBrand
            ? $displayBrands->first(fn ($brand): bool => (string) (is_array($brand) ? ($brand['id'] ?? '') : $brand->id) === (string) $this->selectedBrand)
            : null;

        if ($this->selectedModelName) {
            $selectedModel = $this->selectedModelName;
            $resultsQuery = PriceEntry::whereIn('hold_status', ['NO', 'Wishing List'])
                ->where(function ($query) use ($selectedModel) {
                    $query->where('model_name', $selectedModel)
                        ->orWhereHas('car', function ($carQuery) use ($selectedModel) {
                            $carQuery->where('model_name', $selectedModel);
                        });
                });

            if ($this->selectedBrand) {
                $resultsQuery->where('brand_id', $this->selectedBrand);
            }

            $results = $resultsQuery->with(['car', 'brand'])
                ->get()
                ->each(fn (PriceEntry $entry) => $entry->setAttribute('has_sales_offers', count($entry->salesVisibleOffers($unpublishedLookup)) > 0))
                ->sortBy(function ($entry) {
                    return $entry->model_sales_code ?? $entry->car?->model_sales_code ?? '';
                })
                ->values();
        }

        return view('livewire.sales.quick-filter', [
            'availableModelNames' => $availableModelNames,
            'brandModels'         => $brandModels,
            'activeBrand'         => $activeBrand,
            'results'             => $results,
            'displayBrands'       => $displayBrands,
        ]);
    }
}
