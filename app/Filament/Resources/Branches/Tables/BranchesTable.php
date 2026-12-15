<?php

namespace App\Filament\Resources\Branches\Tables;

use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Support\ExcelColumnFilter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class BranchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.branch.name'),
                        'name',
                        ExcelColumnFilter::distinctColumnOptions(BranchResource::getEloquentQuery(), 'branches.name'),
                    ))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('admin.common.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('admin.common.updated_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ExcelColumnFilter::selectFilter(
                    'name',
                    __('admin.branch.name'),
                    'branches.name',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(BranchResource::getEloquentQuery(), 'branches.name'),
                ),
            ], layout: FiltersLayout::Hidden)
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
