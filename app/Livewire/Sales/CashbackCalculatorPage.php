<?php

namespace App\Livewire\Sales;

use App\Models\Car;
use App\Models\PriceEntry;
use App\Services\CashbackCalculator;
use Illuminate\Http\Request;
use Livewire\Component;

class CashbackCalculatorPage extends Component
{
    public ?int $selectedCarId = null;

    public ?float $initialCarPrice = null;

    public string $initialVehicleLabel = '';

    public function mount(Request $request): void
    {
        $carId = $request->integer('car') ?: null;
        $priceEntryId = $request->integer('price_entry') ?: null;

        if ($carId) {
            $car = Car::with(['brand', 'priceEntry'])->find($carId);

            if ($car) {
                $entry = $car->resolvePriceEntry();
                // Only expose pricing for publicly available (`NO`) vehicles; never leak Wishing List / YES / STOP prices
                if ($entry && $entry->hold_status === 'NO') {
                    $this->selectedCarId = $car->id;
                    $this->initialVehicleLabel = trim(implode(' • ', array_filter([
                        $car->brand?->name,
                        $car->model_name,
                        $car->model_sales_code,
                        $car->year,
                    ])));

                    $resolvedPrice = $entry->total_price > 0
                        ? (float) $entry->total_price
                        : (float) $entry->execution_price;

                    if ($resolvedPrice > 0) {
                        $this->initialCarPrice = (float) CashbackCalculator::vbaRound($resolvedPrice);
                    }
                }
            }
        } elseif ($priceEntryId) {
            $entry = PriceEntry::with(['brand', 'car'])->find($priceEntryId);

            if ($entry && $entry->hold_status === 'NO') {
                $this->selectedCarId = $entry->car?->id ?? $entry->id;
                $this->initialVehicleLabel = trim(implode(' • ', array_filter([
                    $entry->brand?->name,
                    $entry->model_name ?? $entry->car?->model_name,
                    $entry->model_sales_code ?? $entry->car?->model_sales_code,
                    $entry->year ?? $entry->car?->year,
                ])));

                $resolvedPrice = $entry->total_price > 0
                    ? (float) $entry->total_price
                    : (float) $entry->execution_price;

                if ($resolvedPrice > 0) {
                    $this->initialCarPrice = (float) CashbackCalculator::vbaRound($resolvedPrice);
                }
            }
        }

        // Allow explicit ?price=... override if provided
        if ($request->filled('price') && is_numeric($request->input('price'))) {
            $price = (float) $request->input('price');
            if ($price > 0) {
                $this->initialCarPrice = (float) CashbackCalculator::vbaRound($price);
            }
        }
    }

    public function render()
    {
        // Only serialize publicly priced (`NO`) vehicles into client-side JS (never leak Wishing List / YES / STOP prices)
        $vehicles = PriceEntry::query()
            ->with(['brand', 'car'])
            ->where('hold_status', 'NO')
            ->get()
            ->map(function (PriceEntry $entry): ?array {
                $price = $entry->total_price > 0
                    ? (float) $entry->total_price
                    : (float) $entry->execution_price;

                if ($price <= 0) {
                    return null;
                }

                $brandName = $entry->brand?->name ?? $entry->car?->brand?->name ?? '';
                $modelName = $entry->car?->model_name ?? $entry->model_name ?? '';
                $salesCode = $entry->car?->model_sales_code ?? $entry->model_sales_code ?? '';
                $year      = $entry->car?->year ?? $entry->year ?? '';

                return [
                    'id'              => $entry->car?->id ?? $entry->id,
                    'brand'           => $brandName,
                    'model'           => $modelName,
                    'sales_code'      => $salesCode,
                    'year'            => (string) $year,
                    'price'           => CashbackCalculator::vbaRound($price),
                    'execution_price' => CashbackCalculator::vbaRound((float) $entry->execution_price),
                    'official_price'  => CashbackCalculator::vbaRound((float) $entry->official_price),
                    'label'           => trim(implode(' • ', array_filter([$brandName, $modelName, $salesCode, $year]))),
                ];
            })
            ->filter()
            ->sortBy('label')
            ->values()
            ->all();

        return view('livewire.sales.cashback-calculator', [
            'vehicles'            => $vehicles,
            'quickTenures'        => CashbackCalculator::QUICK_TENURES,
            'defaults'            => CashbackCalculator::DEFAULTS,
            'whatsAppConfig'      => CashbackCalculator::whatsAppTemplateConfig(),
            'selectedCarId'       => $this->selectedCarId,
            'initialCarPrice'     => $this->initialCarPrice,
            'initialVehicleLabel' => $this->initialVehicleLabel,
        ])->layout('layouts.sales');
    }
}
