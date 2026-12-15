<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BrandResource\Pages;
use App\Filament\Support\ExcelColumnFilter;
use App\Models\Brand;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Filament\Actions;
use App\Filament\Imports\BrandImporter;
use App\Filament\Exports\BrandExporter;
use Filament\Actions\ImportAction;
use Filament\Actions\ExportAction;

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-building-storefront';
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.nav_groups.catalog');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.brands');
    }

    public static function getModelLabel(): string
    {
        return __('admin.nav.brand');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.nav.brands');
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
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
            // Here we are filtering the Brand model itself by its ID
            $query->whereIn('id', $assignedBrandIds);
        } else {
            // Security fallback: if no brands assigned, show nothing
            $query->whereRaw('0 = 1');
        }

        return $query;
    }

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->label(__('admin.brand.name'))
                ->required()
                ->unique(ignoreRecord: true)
                ->validationMessages([
                    'unique'   => __('admin.brand.name_unique'),
                    'required' => __('admin.brand.name_required'),
                ])
                ->maxLength(255),
            Forms\Components\FileUpload::make('logo')
                ->label(__('admin.brand.logo'))
                ->image()
                ->disk('public')
                ->directory('brands/logos')
                ->visibility('public')
                ->nullable(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('logo')
                    ->label(__('admin.brand.logo'))
                    ->square(),

                Tables\Columns\TextColumn::make('name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.brand.name'),
                        'name',
                        ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'brands.name'),
                    ))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('cars_count')
                    ->label(__('admin.brand.cars_count'))
                    ->counts('cars')
                    ->sortable(),

                Tables\Columns\TextColumn::make('users_count')
                    ->label(__('admin.brand.managers'))
                    ->counts('users')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('admin.common.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ExcelColumnFilter::selectFilter(
                    'name',
                    __('admin.brand.name'),
                    'brands.name',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'brands.name'),
                ),
            ], layout: FiltersLayout::Hidden)
            ->headerActions([
                ImportAction::make()
                    ->importer(BrandImporter::class)
                    ->label(__('admin.common.import_excel')),
                ExportAction::make()
                    ->exporter(BrandExporter::class)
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
            'index'  => Pages\ListBrands::route('/'),
            'create' => Pages\CreateBrand::route('/create'),
            'edit'   => Pages\EditBrand::route('/{record}/edit'),
        ];
    }
}
