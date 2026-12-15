<?php

namespace App\Filament\Resources\ActivityLogResource\Pages;

use App\Filament\Concerns\InteractsWithExcelColumnFilters;
use App\Filament\Resources\ActivityLogResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListActivityLogs extends ListRecords
{
    use InteractsWithExcelColumnFilters;

    protected static string $resource = ActivityLogResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
