<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BulkOfferResource\Pages;
use App\Filament\Support\ExcelColumnFilter;
use App\Models\Brand;
use App\Models\BulkOffer;
use App\Models\Car;
use App\Services\BulkOfferManager;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class BulkOfferResource extends Resource
{
    protected static ?string $model = BulkOffer::class;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-ticket';
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.nav_groups.pricing');
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.bulk_offers');
    }

    public static function getModelLabel(): string
    {
        return __('admin.nav.bulk_offer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.nav.bulk_offers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            \Filament\Schemas\Components\Section::make(__('admin.bulk_offer.sec_identity'))
                ->description(__('admin.bulk_offer.sec_identity_desc'))
                ->schema([
                    Forms\Components\TextInput::make('offer_id')
                        ->label(__('admin.bulk_offer.offer_slug'))
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->validationMessages([
                            'unique'   => __('admin.bulk_offer.offer_slug_unique'),
                            'required' => __('admin.bulk_offer.offer_slug_required'),
                        ])
                        ->disabled(fn (?BulkOffer $record) => $record !== null)
                        ->dehydrated()
                        ->placeholder(__('admin.bulk_offer.offer_slug_ph'))
                        ->helperText(__('admin.bulk_offer.offer_slug_helper')),

                    Forms\Components\TextInput::make('title')
                        ->label(__('admin.bulk_offer.display_title'))
                        ->required()
                        ->placeholder(__('admin.bulk_offer.display_title_ph'))
                        ->helperText(__('admin.bulk_offer.display_title_helper')),

                    Forms\Components\Select::make('price_basis')
                        ->label(__('admin.bulk_offer.base_price'))
                        ->options([
                            'execution_price'   => __('admin.offer_basis.execution_price'),
                            'official_price'    => __('admin.offer_basis.official_price'),
                            'max_selling_price' => __('admin.offer_basis.max_selling_price'),
                        ])
                        ->default('execution_price')
                        ->required()
                        ->helperText(__('admin.bulk_offer.base_price_helper')),

                    Forms\Components\Radio::make('offer_type')
                        ->label(__('admin.bulk_offer.offer_type'))
                        ->options([
                            'fixed'      => __('admin.offer_type.fixed'),
                            'percentage' => __('admin.offer_type.percentage'),
                        ])
                        ->default('fixed')
                        ->inline()
                        ->live()
                        ->columnSpanFull(),

                    Forms\Components\TextInput::make('value')
                        ->label(fn (\Filament\Schemas\Components\Utilities\Get $get) =>
                            $get('offer_type') === 'percentage'
                                ? __('admin.bulk_offer.value_pct')
                                : __('admin.bulk_offer.value_fixed')
                        )
                        ->required()
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(fn (\Filament\Schemas\Components\Utilities\Get $get) =>
                            $get('offer_type') === 'percentage' ? 100 : PHP_INT_MAX
                        )
                        ->suffix(fn (\Filament\Schemas\Components\Utilities\Get $get) =>
                            $get('offer_type') === 'percentage' ? '%' : 'EGP'
                        ),

                    Forms\Components\Toggle::make('is_active')
                        ->label(__('admin.bulk_offer.offer_active'))
                        ->helperText(__('admin.bulk_offer.offer_active_helper'))
                        ->default(true),

                    Forms\Components\Toggle::make('is_published_to_sales')
                        ->label(__('admin.offer_visibility.publish_toggle'))
                        ->helperText(__('admin.offer_visibility.publish_helper'))
                        ->default(true),

                    Forms\Components\Textarea::make('note')
                        ->label(__('admin.bulk_offer.note'))
                        ->placeholder(__('admin.bulk_offer.note_ph'))
                        ->rows(2)
                        ->columnSpanFull(),
                ])->columns(2),

            \Filament\Schemas\Components\Section::make(__('admin.bulk_offer.sec_scope'))
                ->description(__('admin.bulk_offer.sec_scope_desc'))
                ->schema([
                    Forms\Components\Select::make('scope')
                        ->label(__('admin.bulk_offer.target_scope'))
                        ->options([
                            'all'    => __('admin.bulk_offer.scope_all_full'),
                            'brands' => __('admin.bulk_offer.scope_brands'),
                            'models' => __('admin.bulk_offer.scope_models'),
                        ])
                        ->default('all')
                        ->required()
                        ->live()
                        ->columnSpanFull(),

                    Forms\Components\Select::make('brands')
                        ->label(__('admin.bulk_offer.target_brands'))
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->live()
                        ->options(fn (): array => Brand::orderBy('name')->pluck('name', 'id')->all())
                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('scope') === 'brands')
                        ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('scope') === 'brands')
                        ->columnSpanFull(),

                    Forms\Components\Select::make('models')
                        ->label(__('admin.bulk_offer.target_models'))
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->optionsLimit(500)
                        ->options(fn (?array $state): array => static::getModelOptions(preserveValues: $state))
                        ->getSearchResultsUsing(fn (string $search): array => static::getModelOptions(search: $search))
                        ->getOptionLabelsUsing(fn (array $values): array => static::resolveModelOptionLabels($values))
                        ->dehydrateStateUsing(fn (?array $state): array => static::normalizeModelState($state))
                        ->validationMessages([
                            'in' => __('admin.bulk_offer.invalid_model'),
                        ])
                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('scope') === 'models')
                        ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('scope') === 'models')
                        ->columnSpanFull(),

                    Forms\Components\Select::make('exclude_brands')
                        ->label(__('admin.bulk_offer.exclude_brands'))
                        ->helperText(__('admin.bulk_offer.exclude_brands_help'))
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->options(fn (): array => Brand::orderBy('name')->pluck('name', 'id')->all())
                        ->nullable()
                        ->columnSpan(1),

                    Forms\Components\Select::make('exclude_models')
                        ->label(__('admin.bulk_offer.exclude_models'))
                        ->helperText(__('admin.bulk_offer.exclude_models_help'))
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->optionsLimit(500)
                        ->options(fn (\Filament\Schemas\Components\Utilities\Get $get, ?array $state): array => static::getModelOptions(
                            onlyBrandIds: $get('scope') === 'brands' ? array_filter((array) $get('brands')) : null,
                            preserveValues: $state,
                        ))
                        ->getSearchResultsUsing(fn (string $search, \Filament\Schemas\Components\Utilities\Get $get): array => static::getModelOptions(
                            search: $search,
                            onlyBrandIds: $get('scope') === 'brands' ? array_filter((array) $get('brands')) : null,
                        ))
                        ->getOptionLabelsUsing(fn (array $values): array => static::resolveModelOptionLabels($values))
                        ->dehydrateStateUsing(fn (?array $state): array => static::normalizeModelState($state))
                        ->validationMessages([
                            'in' => __('admin.bulk_offer.invalid_ex_model'),
                        ])
                        ->nullable()
                        ->columnSpan(1),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.bulk_offer.col_title'),
                        'title',
                        ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'bulk_offers.title'),
                        wide: true,
                    ))
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (BulkOffer $record) => $record->offer_id)
                    ->copyable()
                    ->copyMessage(__('admin.bulk_offer.col_copied')),

                Tables\Columns\TextColumn::make('offer_type')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.bulk_offer.col_type'),
                        'offer_type',
                        [
                            'fixed'      => __('admin.offer_type.fixed'),
                            'percentage' => __('admin.offer_type.percentage'),
                        ],
                    ))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state === 'percentage' ? __('admin.offer_type.percentage') : __('admin.offer_type.fixed'))
                    ->color(fn ($state) => $state === 'percentage' ? 'info' : 'success'),

                Tables\Columns\TextColumn::make('value')
                    ->label(__('admin.bulk_offer.col_value'))
                    ->sortable()
                    ->formatStateUsing(fn (BulkOffer $record) =>
                        $record->offer_type === 'percentage'
                            ? $record->value . '%'
                            : number_format((float) $record->value) . ' EGP'
                    )
                    ->weight('semibold'),

                Tables\Columns\TextColumn::make('price_basis')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.bulk_offer.col_basis'),
                        'price_basis',
                        [
                            'execution_price'   => __('admin.offer_basis.execution_price'),
                            'official_price'    => __('admin.offer_basis.official_price'),
                            'max_selling_price' => __('admin.offer_basis.max_selling_price'),
                        ],
                    ))
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => \App\Models\PriceEntry::offerPriceBasisLabel($state))
                    ->color(fn (?string $state) => \App\Models\PriceEntry::normalizeOfferPriceBasis($state) === \App\Models\PriceEntry::OFFER_BASIS_OFFICIAL ? 'info' : 'gray')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('formatted_scope')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.bulk_offer.col_scope'),
                        'scope',
                        [
                            'all'    => __('admin.bulk_offer.scope_all'),
                            'brands' => __('admin.bulk_offer.scope_brands'),
                            'models' => __('admin.bulk_offer.scope_models'),
                        ],
                    ))
                    ->badge()
                    ->color('primary')
                    ->tooltip(function (BulkOffer $record) {
                        if ($record->scope === 'brands' && !empty($record->brands)) {
                            return Brand::whereIn('id', (array) $record->brands)->pluck('name')->implode(', ');
                        }
                        if ($record->scope === 'models' && !empty($record->models)) {
                            return implode(', ', (array) $record->models);
                        }
                        return __('admin.bulk_offer.col_all_tooltip');
                    }),

                Tables\Columns\TextColumn::make('formatted_exclusions')
                    ->label(__('admin.bulk_offer.col_exclusions'))
                    ->badge()
                    ->color(fn ($state) => $state === 'None' ? 'gray' : 'warning')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('vehicles_count')
                    ->label(__('admin.bulk_offer.col_bound_vehicles'))
                    ->sortable()
                    ->badge()
                    ->icon('heroicon-m-truck')
                    ->color(fn ($state) => $state > 0 ? 'success' : 'danger')
                    ->formatStateUsing(fn ($state) => __('admin.bulk_offer.cars_count', ['count' => $state])),

                Tables\Columns\ToggleColumn::make('is_active')
                    ->label(fn (): HtmlString => ExcelColumnFilter::ternaryLabel(
                        __('admin.common.active'),
                        'is_active',
                        __('admin.bulk_offer.filter_active_only'),
                        __('admin.bulk_offer.filter_inactive_only'),
                        __('admin.bulk_offer.filter_all_offers'),
                    ))
                    ->disabled(fn (BulkOffer $record): bool => ! (bool) auth()->user()?->can('update', $record))
                    ->beforeStateUpdated(function (BulkOffer $record): void {
                        abort_unless((bool) auth()->user()?->can('update', $record), 403);
                    })
                    ->afterStateUpdated(function (BulkOffer $record, $state) {
                        // BulkOfferObserver::updated() already deactivated/synced affected vehicles
                        $record->refresh();
                        Notification::make()
                            ->title($state
                                ? __('admin.bulk_offer.notif_activated', ['count' => $record->vehicles_count])
                                : __('admin.bulk_offer.notif_deactivated', ['count' => $record->vehicles_count]))
                            ->success()
                            ->send();
                    }),

                Tables\Columns\TextColumn::make('is_published_to_sales')
                    ->label(fn (): HtmlString => ExcelColumnFilter::ternaryLabel(
                        __('admin.offer_visibility.col_status'),
                        'is_published_to_sales',
                        __('admin.offer_visibility.live_only'),
                        __('admin.offer_visibility.draft_only'),
                        __('admin.bulk_offer.filter_all_offers'),
                    ))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state
                        ? __('admin.offer_visibility.status_live')
                        : __('admin.offer_visibility.status_draft'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'warning')
                    ->icon(fn (bool $state): string => $state ? 'heroicon-m-eye' : 'heroicon-m-eye-slash')
                    ->sortable(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('admin.common.last_updated'))
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                ExcelColumnFilter::selectFilter(
                    'title',
                    __('admin.bulk_offer.col_title'),
                    'bulk_offers.title',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'bulk_offers.title'),
                ),

                ExcelColumnFilter::selectFilter(
                    'offer_type',
                    __('admin.bulk_offer.col_type'),
                    'bulk_offers.offer_type',
                    fn (): array => [
                        'fixed'      => __('admin.offer_type.fixed'),
                        'percentage' => __('admin.offer_type.percentage'),
                    ],
                ),

                ExcelColumnFilter::selectFilter(
                    'price_basis',
                    __('admin.bulk_offer.col_basis'),
                    'bulk_offers.price_basis',
                    fn (): array => [
                        'execution_price'   => __('admin.offer_basis.execution_price'),
                        'official_price'    => __('admin.offer_basis.official_price'),
                        'max_selling_price' => __('admin.offer_basis.max_selling_price'),
                    ],
                ),

                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('admin.bulk_offer.filter_active_status'))
                    ->placeholder(__('admin.bulk_offer.filter_all_offers'))
                    ->trueLabel(__('admin.bulk_offer.filter_active_only'))
                    ->falseLabel(__('admin.bulk_offer.filter_inactive_only')),

                Tables\Filters\TernaryFilter::make('is_published_to_sales')
                    ->label(__('admin.offer_visibility.col_status'))
                    ->placeholder(__('admin.bulk_offer.filter_all_offers'))
                    ->trueLabel(__('admin.offer_visibility.live_only'))
                    ->falseLabel(__('admin.offer_visibility.draft_only')),

                Tables\Filters\SelectFilter::make('scope')
                    ->label(__('admin.bulk_offer.target_scope'))
                    ->multiple()
                    ->options([
                        'all'    => __('admin.bulk_offer.scope_all'),
                        'brands' => __('admin.bulk_offer.scope_brands'),
                        'models' => __('admin.bulk_offer.scope_models'),
                    ]),
            ], layout: FiltersLayout::Hidden)
            ->actions([
                // ── 1. View Details / Snapshot ────────────────────────────────
                Actions\Action::make('snapshot')
                    ->label(__('admin.bulk_offer.action_snapshot'))
                    ->icon('heroicon-m-eye')
                    ->color('info')
                    ->modalHeading(fn (BulkOffer $record): string => __('admin.bulk_offer.snapshot_heading', ['title' => $record->title]))
                    ->modalDescription(fn (BulkOffer $record): string => __('admin.bulk_offer.snapshot_desc', ['count' => $record->vehicles_count]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.common.close'))
                    ->modalWidth('5xl')
                    ->modalContent(fn (BulkOffer $record): View => view('filament.resources.bulk-offers.snapshot-modal', [
                        'bulkOffer' => $record,
                        'vehicles'  => $record->getBoundVehiclesQuery()->get(),
                    ])),

                // ── 1b. Publish / Hide from Sales Portal ──────────────────────
                Actions\Action::make('toggle_sales_visibility')
                    ->label(fn (BulkOffer $record): string => $record->is_published_to_sales
                        ? __('admin.offer_visibility.action_unpublish')
                        : __('admin.offer_visibility.action_publish'))
                    ->icon(fn (BulkOffer $record): string => $record->is_published_to_sales
                        ? 'heroicon-m-eye-slash'
                        : 'heroicon-m-eye')
                    ->color(fn (BulkOffer $record): string => $record->is_published_to_sales ? 'warning' : 'success')
                    ->visible(fn (BulkOffer $record): bool => (bool) auth()->user()?->can('update', $record))
                    ->action(function (BulkOffer $record): void {
                        abort_unless((bool) auth()->user()?->can('update', $record), 403);

                        $nextState = ! (bool) $record->is_published_to_sales;
                        $record->is_published_to_sales = $nextState;
                        $record->save();

                        Notification::make()
                            ->title($nextState
                                ? __('admin.offer_visibility.notif_published', ['title' => $record->title])
                                : __('admin.offer_visibility.notif_unpublished', ['title' => $record->title]))
                            ->success()
                            ->send();
                    }),

                // ── 2. Edit & Dynamically Sync ────────────────────────────────
                Actions\EditAction::make()
                    ->label(__('admin.common.edit'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(fn (BulkOffer $record) => __('admin.bulk_offer.edit_heading', ['title' => $record->title]))
                    ->modalWidth('4xl')
                    ->after(function (BulkOffer $record) {
                        // BulkOfferObserver::updated() already synced on save; ensure fresh count if unchanged
                        $record->refresh();
                        Notification::make()
                            ->title(__('admin.bulk_offer.notif_updated', ['count' => $record->vehicles_count]))
                            ->success()
                            ->send();
                    }),

                // ── 3. One-Click Re-Sync ──────────────────────────────────────
                Actions\Action::make('resync')
                    ->label(__('admin.bulk_offer.action_resync'))
                    ->icon('heroicon-m-arrow-path')
                    ->color('success')
                    ->tooltip(__('admin.bulk_offer.resync_tooltip'))
                    ->visible(fn (BulkOffer $record): bool => (bool) auth()->user()?->can('update', $record))
                    ->requiresConfirmation()
                    ->modalHeading(__('admin.bulk_offer.resync_heading'))
                    ->modalDescription(__('admin.bulk_offer.resync_desc'))
                    ->action(function (BulkOffer $record) {
                        abort_unless((bool) auth()->user()?->can('update', $record), 403);
                        $count = BulkOfferManager::sync($record);
                        Notification::make()
                            ->title(__('admin.bulk_offer.notif_resynced', ['count' => $count]))
                            ->success()
                            ->send();
                    }),

                // ── 4. Delete & Safe Revert ───────────────────────────────────
                Actions\Action::make('revert_and_delete')
                    ->label(__('admin.bulk_offer.action_revert_delete'))
                    ->icon('heroicon-m-trash')
                    ->color('danger')
                    ->visible(fn (BulkOffer $record): bool => (bool) auth()->user()?->can('delete', $record))
                    ->requiresConfirmation()
                    ->modalHeading(fn (BulkOffer $record) => __('admin.bulk_offer.revert_heading', ['title' => $record->title]))
                    ->modalDescription(fn (BulkOffer $record) => __('admin.bulk_offer.revert_desc', ['count' => $record->vehicles_count]))
                    ->action(function (BulkOffer $record) {
                        abort_unless((bool) auth()->user()?->can('delete', $record), 403);
                        $revertedCount = BulkOfferManager::revert($record);
                        $record->delete();

                        Notification::make()
                            ->title(__('admin.bulk_offer.notif_reverted', ['count' => $revertedCount]))
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\BulkAction::make('revert_selected')
                        ->label(__('admin.bulk_offer.revert_selected'))
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->visible(fn (): bool => (bool) auth()->user()?->can('deleteAny', BulkOffer::class))
                        ->requiresConfirmation()
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            abort_unless((bool) auth()->user()?->can('deleteAny', BulkOffer::class), 403);
                            $totalReverted = 0;
                            foreach ($records as $record) {
                                abort_unless((bool) auth()->user()?->can('delete', $record), 403);
                                $totalReverted += BulkOfferManager::revert($record);
                                $record->delete();
                            }

                            Notification::make()
                                ->title(__('admin.bulk_offer.notif_bulk_reverted', ['count' => $totalReverted]))
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBulkOffers::route('/'),
        ];
    }

    /**
     * Collects all valid model_name options across both `cars` and `price_entries`,
     * preserving exact case variants (avoiding MySQL case-insensitive DISTINCT drops)
     * and annotating each label with its brand name when available.
     *
     * @param  array<int|string>|null  $onlyBrandIds
     * @param  array<int|string>|null  $preserveValues
     * @return array<string, string>
     */
    public static function getModelOptions(
        ?string $search = null,
        ?array $onlyBrandIds = null,
        ?array $preserveValues = null,
    ): array {
        $brandNames = Brand::pluck('name', 'id')->all();
        $models = [];

        $carQuery = Car::query()
            ->select(['model_name', 'brand_id'])
            ->whereNotNull('model_name')
            ->where('model_name', '!=', '');

        $priceQuery = \App\Models\PriceEntry::query()
            ->select(['model_name', 'brand_id'])
            ->whereNotNull('model_name')
            ->where('model_name', '!=', '');

        if (! empty($onlyBrandIds)) {
            $carQuery->whereIn('brand_id', $onlyBrandIds);
            $priceQuery->whereIn('brand_id', $onlyBrandIds);
        }

        foreach ([$carQuery->get(), $priceQuery->get()] as $rows) {
            foreach ($rows as $row) {
                $name = trim((string) $row->model_name);
                if ($name === '') {
                    continue;
                }

                $brandName = $brandNames[$row->brand_id] ?? null;
                $label = $brandName ? "{$name} ({$brandName})" : $name;

                if (! isset($models[$name])) {
                    $models[$name] = $label;
                }
            }
        }

        // Preserve any currently selected values (e.g. when editing an existing offer)
        if (! empty($preserveValues)) {
            $preservedLabels = static::resolveModelOptionLabels($preserveValues);
            foreach ($preservedLabels as $key => $label) {
                if (! isset($models[$key])) {
                    $models[$key] = $label;
                }
            }
        }

        if ($search !== null && trim($search) !== '') {
            $needle = mb_strtolower(trim($search));
            $models = array_filter(
                $models,
                static fn (string $label, int|string $key): bool => str_contains(mb_strtolower($label), $needle)
                    || str_contains(mb_strtolower((string) $key), $needle),
                ARRAY_FILTER_USE_BOTH,
            );
        }

        natcasesort($models);

        return $models;
    }

    /**
     * Resolves display labels for selected model values (used by Filament's Select
     * hydration AND validation). Matches against all models in `cars` and `price_entries`
     * regardless of brand filter or case-insensitive MySQL DISTINCT collisions.
     *
     * @param  array<int|string>  $values
     * @return array<string, string>
     */
    public static function resolveModelOptionLabels(array $values): array
    {
        $cleanValues = static::normalizeModelState($values);
        if (empty($cleanValues)) {
            return [];
        }

        $allOptions = static::getModelOptions();

        // Build case-insensitive lookup so valid variants (e.g. "Arona" / "ARONA") resolve cleanly
        $lowerLookup = [];
        foreach ($allOptions as $key => $label) {
            $lowerLookup[mb_strtolower((string) $key)] = $label;
        }

        $resolved = [];
        foreach ($cleanValues as $val) {
            if (isset($allOptions[$val])) {
                $resolved[$val] = $allOptions[$val];
            } elseif (isset($lowerLookup[mb_strtolower($val)])) {
                $resolved[$val] = $lowerLookup[mb_strtolower($val)];
            }
        }

        return $resolved;
    }

    /**
     * Normalizes selected model names to clean unique strings (prevents PHP int casting
     * issues on numeric model names like "2008", "3008", "5008").
     *
     * @param  array<int|string>|null  $state
     * @return array<int, string>
     */
    public static function normalizeModelState(?array $state): array
    {
        if (empty($state)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): string => trim((string) $v), $state),
            static fn (string $v): bool => $v !== '',
        )));
    }
}
