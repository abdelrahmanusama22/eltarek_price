<?php

namespace App\Filament\Resources\OfferTemplates\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Table;

class OfferTemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('name')
                    ->label(__('admin.offer_template.name'))
                    ->searchable()
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('slug')
                    ->label(__('admin.offer_template.slug'))
                    ->searchable(),
                \Filament\Tables\Columns\TextColumn::make('offer_type')
                    ->label(__('admin.offer_template.offer_type'))
                    ->formatStateUsing(fn (?string $state): string => $state === 'percentage' ? __('admin.offer_type.percentage') : __('admin.offer_type.fixed'))
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('value')
                    ->label(__('admin.offer_template.value'))
                    ->sortable(),
                \Filament\Tables\Columns\IconColumn::make('is_active')
                    ->label(__('admin.offer_template.is_active'))
                    ->boolean(),
            ])
            ->filters([
                //
            ])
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
