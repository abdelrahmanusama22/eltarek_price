<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! auth()->user()?->hasRole('super_admin')) {
            $data['all_brands'] = false;
        }

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $allBrands = auth()->user()?->hasRole('super_admin')
            ? (bool) ($data['all_brands'] ?? false)
            : false;

        unset($data['all_brands'], $data['role']);

        $record = static::getModel()::make($data);
        $record->all_brands = $allBrands;
        $record->save();

        return $record;
    }
}
