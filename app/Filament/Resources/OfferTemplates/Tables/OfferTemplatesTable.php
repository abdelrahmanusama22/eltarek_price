<?php

namespace App\Filament\Resources\OfferTemplates\Tables;

use App\Filament\Resources\OfferTemplates\OfferTemplateResource;
use App\Filament\Support\ExcelColumnFilter;
use App\Models\OfferTemplate;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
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
                \Filament\Tables\Columns\TextColumn::make('is_published_to_sales')
                    ->label(fn (): HtmlString => ExcelColumnFilter::ternaryLabel(
                        __('admin.offer_visibility.col_status'),
                        'is_published_to_sales',
                        __('admin.offer_visibility.live_only'),
                        __('admin.offer_visibility.draft_only'),
                    ))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state
                        ? __('admin.offer_visibility.status_live')
                        : __('admin.offer_visibility.status_draft'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'warning')
                    ->icon(fn (bool $state): string => $state ? 'heroicon-m-eye' : 'heroicon-m-eye-slash')
                    ->sortable(),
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

                TernaryFilter::make('is_published_to_sales')
                    ->label(__('admin.offer_visibility.col_status'))
                    ->placeholder(__('admin.excel_filter.all_entries'))
                    ->trueLabel(__('admin.offer_visibility.live_only'))
                    ->falseLabel(__('admin.offer_visibility.draft_only')),
            ], layout: FiltersLayout::Hidden)
            ->recordActions([
                Action::make('toggle_sales_visibility')
                    ->label(fn (OfferTemplate $record): string => $record->is_published_to_sales
                        ? __('admin.offer_visibility.action_unpublish')
                        : __('admin.offer_visibility.action_publish'))
                    ->icon(fn (OfferTemplate $record): string => $record->is_published_to_sales
                        ? 'heroicon-m-eye-slash'
                        : 'heroicon-m-eye')
                    ->color(fn (OfferTemplate $record): string => $record->is_published_to_sales ? 'warning' : 'success')
                    ->visible(fn (OfferTemplate $record): bool => (bool) auth()->user()?->can('update', $record))
                    ->action(function (OfferTemplate $record): void {
                        abort_unless((bool) auth()->user()?->can('update', $record), 403);

                        $nextState = ! (bool) $record->is_published_to_sales;
                        $record->is_published_to_sales = $nextState;
                        $record->save();

                        Notification::make()
                            ->title($nextState
                                ? __('admin.offer_visibility.notif_published', ['title' => $record->name])
                                : __('admin.offer_visibility.notif_unpublished', ['title' => $record->name]))
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
