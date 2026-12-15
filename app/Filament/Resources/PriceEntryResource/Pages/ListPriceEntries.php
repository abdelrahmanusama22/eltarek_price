<?php

namespace App\Filament\Resources\PriceEntryResource\Pages;

use App\Filament\Concerns\InteractsWithExcelColumnFilters;
use App\Filament\Resources\PriceEntryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Imports\PriceEntryImporter;
use Filament\Actions\ImportAction;
use Illuminate\Support\Facades\Storage;
use App\Exports\PriceEntryExcelExport;
use Filament\Notifications\Notification;
use Maatwebsite\Excel\Facades\Excel;

class ListPriceEntries extends ListRecords
{
    use InteractsWithExcelColumnFilters;

    protected static string $resource = PriceEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            Actions\Action::make('custom_export')
                ->label(__('admin.price_entry.export_dynamic_list'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('success')
                ->action(function () {
                    return Excel::download(new \App\Exports\DynamicPriceListExport(), 'price_list_'.now()->format('Y-m-d').'.xlsx');
                }),
            Actions\Action::make('export_global_history')
                ->label(__('admin.price_entry.export_price_history'))
                ->icon('heroicon-m-document-arrow-down')
                ->color('gray')
                ->modalHeading(__('admin.price_entry.export_price_history'))
                ->modalDescription(__('admin.price_entry.export_history_desc'))
                ->modalSubmitActionLabel(__('admin.price_entry.export_btn'))
                ->form([
                    \Filament\Forms\Components\DatePicker::make('start_date')
                        ->label(__('admin.price_entry.from_date'))
                        ->default(now()->toDateString())
                        ->maxDate(now())
                        ->required()
                        ->live(),
                    \Filament\Forms\Components\DatePicker::make('end_date')
                        ->label(__('admin.price_entry.to_date'))
                        ->default(now()->toDateString())
                        ->maxDate(now())
                        ->required()
                        ->afterOrEqual('start_date'),
                ])
                ->action(function (array $data) {
                    return Excel::download(
                        new \App\Exports\GlobalPriceHistoryExport($data['start_date'], $data['end_date']),
                        'price_history_' . $data['start_date'] . '_to_' . $data['end_date'] . '.xlsx'
                    );
                }),

            Actions\Action::make('manage_bulk_offers')
                ->label(__('admin.nav.bulk_offers'))
                ->icon('heroicon-m-ticket')
                ->color('info')
                ->visible(fn (): bool => auth()->user()?->hasRole('super_admin') || (bool) auth()->user()?->can('ViewAny:BulkOffer'))
                ->url(\App\Filament\Resources\BulkOfferResource::getUrl('index')),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('admin.price_entry.tab_all')),
            'requires_review' => Tab::make(__('admin.price_entry.tab_requires_review'))
                ->modifyQueryUsing(fn (Builder $query): Builder => PriceEntryResource::applyConflictConstraint($query, true)),
        ];
    }
}
