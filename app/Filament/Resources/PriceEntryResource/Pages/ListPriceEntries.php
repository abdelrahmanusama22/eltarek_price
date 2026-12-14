<?php

namespace App\Filament\Resources\PriceEntryResource\Pages;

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
    protected static string $resource = PriceEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            Actions\Action::make('custom_export')
                ->label('Export Dynamic Price List')
                ->icon('heroicon-o-document-arrow-down')
                ->color('success')
                ->action(function () {
                    return Excel::download(new \App\Exports\DynamicPriceListExport(), 'price_list_'.now()->format('Y-m-d').'.xlsx');
                }),
            Actions\Action::make('export_global_history')
                ->label('Export Price History')
                ->icon('heroicon-m-document-arrow-down')
                ->color('gray')
                ->modalHeading('Export Price History')
                ->modalDescription('Exports all price changes for the vehicles you manage within the selected dates.')
                ->modalSubmitActionLabel('Export')
                ->form([
                    \Filament\Forms\Components\DatePicker::make('start_date')
                        ->label('From Date')
                        ->default(now()->toDateString())
                        ->maxDate(now())
                        ->required()
                        ->live(),
                    \Filament\Forms\Components\DatePicker::make('end_date')
                        ->label('To Date')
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
                ->label('Manage Bulk Offers')
                ->icon('heroicon-m-ticket')
                ->color('info')
                ->visible(fn (): bool => auth()->user()?->hasRole('super_admin') || (bool) auth()->user()?->can('ViewAny:BulkOffer'))
                ->url(\App\Filament\Resources\BulkOfferResource::getUrl('index')),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'requires_review' => Tab::make('Requires Review')
                ->modifyQueryUsing(fn (Builder $query): Builder => PriceEntryResource::applyConflictConstraint($query, true)),
        ];
    }

    /**
     * Applies state from an Excel-style column header filter directly into Filament's
     * native `$tableFilters` array so indicators, pagination, tabs, and exports stay in sync.
     *
     * @param  array<string, mixed>  $state
     */
    public function applyColumnFilter(string $filterName, array $state): void
    {
        if (! $this->getTable()->getFilter($filterName)) {
            return;
        }

        $normalized = [];

        if (array_key_exists('values', $state)) {
            $normalized['values'] = array_values(array_filter(
                array_map(static fn ($v): string => trim((string) $v), (array) $state['values']),
                static fn (string $v): bool => $v !== '',
            ));
        }

        if (array_key_exists('value', $state)) {
            $val = $state['value'];
            if (is_bool($val)) {
                $normalized['value'] = $val;
            } elseif ($val === null || trim((string) $val) === '') {
                $normalized['value'] = null;
            } else {
                $normalized['value'] = trim((string) $val);
            }
        }

        if (array_key_exists('min', $state) || array_key_exists('max', $state)) {
            $min = $state['min'] ?? null;
            $max = $state['max'] ?? null;
            $normalized['min'] = (filled($min) && is_numeric($min)) ? (string) $min : null;
            $normalized['max'] = (filled($max) && is_numeric($max)) ? (string) $max : null;
        }

        $this->tableFilters ??= [];
        $this->tableFilters[$filterName] = $normalized;

        $this->updatedTableFilters();
    }

    /**
     * Clears a single Excel-style column header filter via Filament's native filter removal.
     */
    public function clearColumnFilter(string $filterName): void
    {
        if (! $this->getTable()->getFilter($filterName)) {
            return;
        }

        $this->removeTableFilter($filterName);
    }
}
