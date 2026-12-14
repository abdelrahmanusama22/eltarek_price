<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CarResource\Pages;
use App\Models\Car;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Schemas;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Imports\CarImporter;
use App\Filament\Exports\CarExporter;
use Filament\Actions\ImportAction;
use Filament\Actions\ExportAction;

class CarResource extends Resource
{
    protected static ?string $model = Car::class;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-truck';
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.nav_groups.catalog');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.cars');
    }

    public static function getModelLabel(): string
    {
        return __('admin.nav.car');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.nav.cars');
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    // -------------------------------------------------------------------------
    // Multi-Tenancy Scoping (PRD Section 4.1)
    // Brand Managers see ONLY cars belonging to their authorized brands.
    // Super Admins see everything.
    // -------------------------------------------------------------------------

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        // Bypass scoping for super admins or users with All Brands access
        if ($user && ($user->hasRole('super_admin') || (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess()))) {
            return $query;
        }

        // Scope by assigned brands
        $assignedBrandIds = $user ? $user->brands->pluck('id')->toArray() : [];

        if (!empty($assignedBrandIds)) {
            $query->whereIn('brand_id', $assignedBrandIds);
        } else {
            // User with no assigned brands sees nothing
            $query->whereRaw('0 = 1');
        }

        return $query;
    }

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Schemas\Components\Section::make(__('admin.car.sec_identity'))->schema([
                Forms\Components\TextInput::make('crm_id')
                    ->label(__('admin.car.crm_car_id'))
                    ->nullable()
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique' => __('admin.car.crm_id_unique'),
                    ])
                    ->helperText(__('admin.car.crm_id_helper'))
                    ->visible(fn () => auth()->user()?->can('manage_crm_id_car')),

                Forms\Components\Select::make('brand_id')
                    ->label(__('admin.car.brand'))
                    ->relationship(
                        name: 'brand',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query) {
                            $user = auth()->user();
                            if ($user && $user->isBrandManager() && ! $user->hasAllBrandsAccess()) {
                                $query->whereIn('id', $user->brands->pluck('id'));
                            }
                        }
                    )
                    ->required()
                    ->searchable()
                    ->preload()
                    ->native(false),

                Forms\Components\TextInput::make('model_name')
                    ->label(__('admin.car.model_name'))
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('category')
                    ->label(__('admin.car.category'))
                    ->nullable()
                    ->maxLength(255),

                Forms\Components\TextInput::make('year')
                    ->label(__('admin.car.year'))
                    ->required()
                    ->numeric()
                    ->minValue(1900)
                    ->maxValue(2100),

                Forms\Components\TextInput::make('model_sales_code')
                    ->label(__('admin.car.model_sales_code'))
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique'   => __('admin.car.sales_code_unique'),
                        'required' => __('admin.car.sales_code_required'),
                    ])
                    ->maxLength(500),

                Forms\Components\TextInput::make('official_price')
                    ->label(__('admin.car.official_price'))
                    ->required()
                    ->numeric()
                    ->prefix('EGP')
                    ->minValue(0),

                Forms\Components\TextInput::make('execution_price')
                    ->label(__('admin.car.execution_price'))
                    ->numeric()
                    ->prefix('EGP')
                    ->minValue(0),

                Forms\Components\Select::make('crm_hold_status')
                    ->label(__('admin.car.crm_hold_status'))
                    ->options([
                        'NO'           => __('admin.hold.no_available'),
                        'YES'          => __('admin.hold.yes_hidden'),
                        'Wishing List' => __('admin.hold.wishing_list_full'),
                        'STOP'         => __('admin.hold.stop_full'),
                    ])
                    ->default('NO')
                    ->required()
                    ->native(false),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label(__('admin.car.internal_id'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('crm_id')
                    ->label(__('admin.price_entry.crm_id'))
                    ->placeholder(__('admin.car.not_synced'))
                    ->badge()
                    ->color(fn (?string $state): string => $state === null ? 'warning' : 'success')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('brand.name')
                    ->label(__('admin.car.brand'))
                    ->badge()
                    ->sortable()
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('model_name')
                    ->label(__('admin.price_entry.model'))
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('model_sales_code')
                    ->label(__('admin.price_entry.sales_code'))
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('year')
                    ->label(__('admin.car.year'))
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('category')
                    ->label(__('admin.car.category'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('official_price')
                    ->label(__('admin.car.official_price_short'))
                    ->money('EGP')
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\SelectColumn::make('crm_hold_status')
                    ->label(__('admin.car.crm_hold'))
                    ->options([
                        'NO'           => __('admin.hold.no_available'),
                        'YES'          => __('admin.hold.yes_hidden'),
                        'Wishing List' => __('admin.hold.wishing_list'),
                        'STOP'         => __('admin.hold.stop'),
                    ])
                    ->disabled(fn (Car $record): bool => ! (bool) auth()->user()?->can('update', $record))
                    ->beforeStateUpdated(function (Car $record): void {
                        abort_unless((bool) auth()->user()?->can('update', $record), 403);
                    })
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\IconColumn::make('has_price_entry')
                    ->label(__('admin.car.has_price_entry'))
                    ->boolean()
                    ->getStateUsing(fn (Car $record) => $record->priceEntry !== null)
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('brand')
                    ->label(__('admin.car.brand'))
                    ->relationship('brand', 'name')
                    ->searchable()
                    ->preload(),

                Tables\Filters\SelectFilter::make('crm_hold_status')
                    ->label(__('admin.car.crm_hold_status'))
                    ->options([
                        'NO'           => __('admin.hold.no_available'),
                        'YES'          => __('admin.hold.yes_hidden'),
                        'Wishing List' => __('admin.hold.wishing_list'),
                        'STOP'         => __('admin.hold.stop'),
                    ]),
            ])
            ->headerActions([
                ImportAction::make()
                    ->importer(CarImporter::class)
                    ->label(__('admin.common.import_excel'))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('create', Car::class)),
                ExportAction::make()
                    ->exporter(CarExporter::class)
                    ->label(__('admin.common.export_excel')),
            ])
            ->actions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListCars::route('/'),
            'create' => Pages\CreateCar::route('/create'),
            'edit'   => Pages\EditCar::route('/{record}/edit'),
        ];
    }
}
