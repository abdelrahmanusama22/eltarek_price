<?php

namespace App\Filament\Resources\OfferTemplates\Tables;

use App\Filament\Resources\OfferTemplates\OfferTemplateResource;
use App\Filament\Support\ExcelColumnFilter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class OfferTemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.offer_template.name'),
                        'name',
                        ExcelColumnFilter::distinctColumnOptions(OfferTemplateResource::getEloquentQuery(), 'offer_templates.name'),
                    ))
                    ->searchable()
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('slug')
                    ->label(__('admin.offer_template.slug'))
                    ->searchable(),
                \Filament\Tables\Columns\TextColumn::make('offer_type')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.offer_template.offer_type'),
                        'offer_type',
                        [
                            'percentage' => __('admin.offer_type.percentage'),
                            'fixed'      => __('admin.offer_type.fixed'),
                        ],
                    ))
                    ->formatStateUsing(fn (?string $state): string => $state === 'percentage' ? __('admin.offer_type.percentage') : __('admin.offer_type.fixed'))
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('value')
                    ->label(__('admin.offer_template.value'))
                    ->sortable(),
                \Filament\Tables\Columns\IconColumn::make('is_active')
                    ->label(fn (): HtmlString => ExcelColumnFilter::ternaryLabel(
                        __('admin.offer_template.is_active'),
                        'is_active',
                        __('admin.offer_template.active_only'),
                        __('admin.offer_template.inactive_only'),
                    ))
                    ->boolean(),
            ])
            ->filters([
                ExcelColumnFilter::selectFilter(
                    'name',
                    __('admin.offer_template.name'),
                    'offer_templates.name',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(OfferTemplateResource::getEloquentQuery(), 'offer_templates.name'),
                ),

                ExcelColumnFilter::selectFilter(
                    'offer_type',
                    __('admin.offer_template.offer_type'),
                    'offer_templates.offer_type',
                    fn (): array => [
                        'percentage' => __('admin.offer_type.percentage'),
                        'fixed'      => __('admin.offer_type.fixed'),
                    ],
                ),

                TernaryFilter::make('is_active')
                    ->label(__('admin.offer_template.is_active'))
                    ->placeholder(__('admin.excel_filter.all_entries'))
                    ->trueLabel(__('admin.offer_template.active_only'))
                    ->falseLabel(__('admin.offer_template.inactive_only')),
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
