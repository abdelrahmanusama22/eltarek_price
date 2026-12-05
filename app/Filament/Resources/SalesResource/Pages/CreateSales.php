<?php

namespace App\Filament\Resources\SalesResource\Pages;

use App\Filament\Resources\SalesResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateSales extends CreateRecord
{
    protected static string $resource = SalesResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $isApproved = (bool) ($data['is_approved'] ?? false);
        unset($data['is_approved']);

        $record = static::getModel()::make($data);
        $record->is_approved = $isApproved;
        $record->save();

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
