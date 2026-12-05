<?php

namespace App\Filament\Resources\SalesResource\Pages;

use App\Filament\Resources\SalesResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSales extends EditRecord
{
    protected static string $resource = SalesResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $hasApproval = array_key_exists('is_approved', $data);
        $isApproved = $hasApproval ? (bool) $data['is_approved'] : null;
        unset($data['is_approved']);

        $record->fill($data);
        if ($hasApproval) {
            $record->is_approved = $isApproved;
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

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
