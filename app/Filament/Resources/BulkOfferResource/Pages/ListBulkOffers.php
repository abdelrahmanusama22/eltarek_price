<?php

namespace App\Filament\Resources\BulkOfferResource\Pages;

use App\Filament\Concerns\InteractsWithExcelColumnFilters;
use App\Filament\Resources\BulkOfferResource;
use App\Models\BulkOffer;
use App\Services\BulkOfferManager;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListBulkOffers extends ListRecords
{
    use InteractsWithExcelColumnFilters;

    protected static string $resource = BulkOfferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('admin.bulk_offer.create_new'))
                ->icon('heroicon-o-plus')
                ->modalHeading(__('admin.bulk_offer.create_heading'))
                ->modalWidth('4xl')
                ->after(function (BulkOffer $record) {
                    $count = BulkOfferManager::apply($record);
                    Notification::make()
                        ->title(__('admin.bulk_offer.notif_created', ['title' => $record->title, 'count' => $count]))
                        ->success()
                        ->send();
                }),

            Actions\Action::make('go_to_pricing')
                ->label(__('admin.bulk_offer.go_to_pricing'))
                ->icon('heroicon-o-currency-dollar')
                ->color('gray')
                ->url(\App\Filament\Resources\PriceEntryResource::getUrl('index')),
        ];
    }
}
