<?php

namespace App\Livewire\Sales;

use App\Models\Car;
use App\Models\PriceEntry;
use Livewire\Component;

class CarPriceDetail extends Component
{
    public ?int $carId = null;

    public ?int $priceEntryId = null;

    public function mount(?int $car = null, ?int $priceEntry = null): void
    {
        if ($priceEntry !== null) {
            $this->priceEntryId = $priceEntry;
            return;
        }

        if ($car !== null) {
            if (Car::whereKey($car)->exists()) {
                $this->carId = $car;
            } elseif (PriceEntry::whereKey($car)->exists()) {
                $this->priceEntryId = $car;
            } else {
                abort(404);
            }
        }
    }

    public function render()
    {
        $car = null;

        if ($this->carId !== null) {
            $car = Car::with(['brand', 'priceEntry.lastUpdater.roles'])->find($this->carId);

            if ($car) {
                $resolvedEntry = $car->resolvePriceEntry();
                if ($resolvedEntry) {
                    $resolvedEntry->loadMissing(['lastUpdater.roles', 'brand']);
                    $car->setRelation('priceEntry', $resolvedEntry);
                    if (! $car->brand && $resolvedEntry->brand) {
                        $car->setRelation('brand', $resolvedEntry->brand);
                    }
                }
            }
        }

        if (! $car && $this->priceEntryId !== null) {
            $entry = PriceEntry::with(['brand', 'car', 'lastUpdater.roles'])->findOrFail($this->priceEntryId);

            if ($entry->car) {
                $car = $entry->car;
                $car->setRelation('brand', $entry->brand ?? $car->brand);
                $car->setRelation('priceEntry', $entry);
            } else {
                // Synthesize a lightweight in-memory Car view-model so car-less PriceEntries render identically
                $car = new Car([
                    'brand_id'         => $entry->brand_id,
                    'model_name'       => $entry->model_name ?? '',
                    'model_sales_code' => $entry->model_sales_code ?? $entry->crm_id ?? '',
                    'year'             => $entry->year,
                    'official_price'   => $entry->official_price,
                    'execution_price'  => $entry->execution_price,
                    'crm_id'           => $entry->crm_id,
                ]);
                $car->setRelation('brand', $entry->brand);
                $car->setRelation('priceEntry', $entry);
            }
        }

        if (! $car) {
            abort(404);
        }

        // Enforce Sales Portal visibility rules: never expose hidden (YES) or stopped (STOP) vehicles
        $visibleStatuses = ['NO', 'Wishing List'];
        if ($car->priceEntry) {
            $status = (string) ($car->priceEntry->hold_status ?? 'NO');
            if (! in_array($status, $visibleStatuses, true)) {
                abort(404);
            }
        } elseif (filled($car->crm_hold_status)) {
            $crmStatus = (string) $car->crm_hold_status;
            if (! in_array($crmStatus, $visibleStatuses, true)) {
                abort(404);
            }
        }

        $portalSettings = \App\Models\SystemSetting::getSalesPortalSettings();

        return view('livewire.sales.car-price-detail', [
            'car'            => $car,
            'portalSettings' => $portalSettings,
        ])->layout('layouts.sales');
    }
}
