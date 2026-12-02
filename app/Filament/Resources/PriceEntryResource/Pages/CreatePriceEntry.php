<?php

namespace App\Filament\Resources\PriceEntryResource\Pages;

use App\Filament\Resources\PriceEntryResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePriceEntry extends CreateRecord
{
    protected static string $resource = PriceEntryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $car = \App\Services\CrmPriceSyncService::resolveOrCreateCarSafely($data);
        $data['car_id'] = $car?->id;

        return $data;
    }
}
