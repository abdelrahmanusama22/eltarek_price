<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\InteractsWithExcelColumnFilters;
use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    use InteractsWithExcelColumnFilters;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
