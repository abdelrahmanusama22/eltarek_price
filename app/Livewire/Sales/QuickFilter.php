<?php

namespace App\Livewire\Sales;

use App\Models\Brand;
use App\Models\Car;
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

    public function updatedSelectedBrand($value)
    {
        $this->selectedModelName = null;
    }

    public function updatedSelectedModelName($value)
    {
        if ($value) {
            $entry = PriceEntry::where('model_name', $value)
                ->orWhereHas('car', function ($query) use ($value) {
                    $query->where('model_name', $value);
                })
                ->first();
            
            if ($entry) {
                $this->selectedBrand = $entry->brand_id;
            }
        }
    }

    public function render()
    {
        $modelsQuery = PriceEntry::whereIn('hold_status', ['NO', 'Wishing List'])->with('car');
        
        if ($this->selectedBrand) {
            $modelsQuery->where('brand_id', $this->selectedBrand);
        }

        $availableModelNames = $modelsQuery->get()
            ->map(fn (PriceEntry $entry): ?string => filled($entry->model_name) ? trim($entry->model_name) : (filled($entry->car?->model_name) ? trim($entry->car->model_name) : null))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->toArray();

        $results = [];
        $displayBrands = collect($this->brands);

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
                ->sortBy(function ($entry) {
                    return $entry->model_sales_code ?? $entry->car?->model_sales_code ?? '';
                })
                ->values();
        }

        return view('livewire.sales.quick-filter', [
            'availableModelNames' => $availableModelNames,
            'results' => $results,
            'displayBrands' => $displayBrands,
        ]);
    }
}
