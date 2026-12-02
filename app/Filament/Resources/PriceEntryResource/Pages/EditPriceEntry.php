<?php

namespace App\Filament\Resources\PriceEntryResource\Pages;

use App\Filament\Resources\PriceEntryResource;
use App\Policies\PriceEntryPolicy;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPriceEntry extends EditRecord
{
    protected static string $resource = PriceEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Server-side guard: offers-only users can ONLY persist changes to `offers`
        if (PriceEntryPolicy::isOffersOnlyUser(auth()->user())) {
            return [
                'offers' => is_array($data['offers'] ?? null) ? $data['offers'] : [],
            ];
        }

        $car = \App\Services\CrmPriceSyncService::resolveOrCreateCarSafely($data);
        $data['car_id'] = $car?->id;

        return $data;
    }
}
