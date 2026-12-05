<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        // Prevent non-super_admin users from modifying a super_admin account
        if ($this->getRecord()->hasRole('super_admin') && ! auth()->user()?->hasRole('super_admin')) {
            abort(403, 'غير مصرّح بتعديل حساب مدير النظام (Super Admin).');
        }
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! auth()->user()?->hasRole('super_admin')) {
            unset($data['all_brands']);
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $canSetAllBrands = auth()->user()?->hasRole('super_admin') && array_key_exists('all_brands', $data);
        $allBrands = $canSetAllBrands ? (bool) $data['all_brands'] : null;

        unset($data['all_brands'], $data['role']);

        $record->fill($data);
        if ($canSetAllBrands) {
            $record->all_brands = $allBrands;
        }
        $record->save();

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
