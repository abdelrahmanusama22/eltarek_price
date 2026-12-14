<?php

namespace App\Filament\Resources;

use App\Filament\Exports\PriceEntryExporter;
use App\Filament\Imports\PriceEntryImporter;
use App\Filament\Resources\PriceEntryResource\Pages;
use App\Filament\Resources\PriceEntryResource\RelationManagers\ActivityLogsRelationManager;
use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Policies\PriceEntryPolicy;
use Filament\Forms;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Schemas;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Actions;
use Filament\Actions\ExportAction;
use Filament\Actions\ImportAction;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class PriceEntryResource extends Resource
{
    protected static ?string $model = PriceEntry::class;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-currency-dollar';
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Pricing';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    // -------------------------------------------------------------------------
    // Super Admins have unrestricted access.
    // -------------------------------------------------------------------------

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['brand', 'car']);
        $user = auth()->user();

        // Bypass scoping for super admins
        if ($user && $user->hasRole('super_admin')) {
            return $query;
        }

        // Scope by assigned brands unless the user has explicit All Brands access
        if (! ($user && method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())) {
            $assignedBrandIds = $user ? $user->brands->pluck('id')->toArray() : [];

            if (! empty($assignedBrandIds)) {
                $query->whereIn('brand_id', $assignedBrandIds);
            } else {
                // User with no assigned brands sees nothing
                $query->whereRaw('0 = 1');
            }
        }

        // Hide 'STOP' entries for everyone except the super_admin
        $query->where('hold_status', '!=', 'STOP');

        return $query;
    }

    /**
     * Applies the CRM conflict predicate (shared between the `Requires Review` tab
     * and the `Conflict` column filter so both use identical mismatch semantics).
     */
    public static function applyConflictConstraint(Builder $query, bool $hasConflict): Builder
    {
        $columnMap = [
            'official_price'   => 'official_price',
            'model_name'       => 'model_name',
            'model_sales_code' => 'model_sales_code',
            'year'             => 'year',
            'brand_id'         => 'brand_id',
            'crm_hold_status'  => 'hold_status',
        ];

        $carMismatchClosure = static function (Builder $carQuery) use ($columnMap): void {
            $carQuery->where(function (Builder $q) use ($columnMap): void {
                foreach ($columnMap as $crmField => $priceField) {
                    $q->orWhere(function (Builder $subQ) use ($crmField, $priceField): void {
                        if ($priceField === 'official_price') {
                            $subQ->whereRaw("ROUND(CAST(COALESCE(cars.{$crmField}, 0) AS DECIMAL(15,2)), 2) != ROUND(CAST(COALESCE(price_entries.{$priceField}, 0) AS DECIMAL(15,2)), 2)");
                        } elseif (in_array($priceField, ['model_name', 'model_sales_code', 'hold_status'], true)) {
                            $subQ->whereRaw("TRIM(LOWER(COALESCE(cars.{$crmField}, ''))) != TRIM(LOWER(COALESCE(price_entries.{$priceField}, '')))");
                        } else {
                            $subQ->whereRaw("COALESCE(cars.{$crmField}, 0) != COALESCE(price_entries.{$priceField}, 0)");
                        }

                        // Ensure this specific field hasn't been ignored
                        $subQ->whereNull("price_entries.ignored_crm_updates->{$priceField}");
                    });
                }
            });
        };

        return $hasConflict
            ? $query->whereHas('car', $carMismatchClosure)
            : $query->whereDoesntHave('car', $carMismatchClosure);
    }

    /**
     * Scoped Brand options for the Excel-style Brand column header filter.
     *
     * @return array<int|string, string>
     */
    public static function getBrandFilterOptions(): array
    {
        $user = auth()->user();

        if (! $user) {
            return [];
        }

        $query = Brand::query()->orderBy('name');

        if (! $user->hasRole('super_admin') && ! (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())) {
            $brandIds = $user->accessibleBrandIds();
            if (empty($brandIds)) {
                return [];
            }
            $query->whereIn('id', $brandIds);
        }

        return $query->pluck('name', 'id')->all();
    }

    /**
     * Scoped distinct Model options for the Excel-style Model column header filter.
     *
     * @return array<string, string>
     */
    public static function getModelFilterOptions(): array
    {
        return static::getEloquentQuery()
            ->reorder()
            ->whereNotNull('model_name')
            ->where('model_name', '!=', '')
            ->distinct()
            ->orderBy('model_name')
            ->pluck('model_name', 'model_name')
            ->all();
    }

    /**
     * Scoped distinct CRM ID options (from `price_entries.crm_id` and linked `cars.crm_id`).
     *
     * @return array<string, string>
     */
    public static function getCrmIdFilterOptions(): array
    {
        $directIds = static::getEloquentQuery()
            ->reorder()
            ->whereNotNull('price_entries.crm_id')
            ->where('price_entries.crm_id', '!=', '')
            ->distinct()
            ->pluck('price_entries.crm_id')
            ->all();

        $carIds = static::getEloquentQuery()
            ->reorder()
            ->where(function (Builder $q): void {
                $q->whereNull('price_entries.crm_id')
                    ->orWhere('price_entries.crm_id', '');
            })
            ->whereNotNull('price_entries.car_id')
            ->distinct()
            ->pluck('price_entries.car_id')
            ->all();

        $fallbackCarCrmIds = empty($carIds)
            ? []
            : Car::query()
                ->whereIn('id', $carIds)
                ->whereNotNull('crm_id')
                ->where('crm_id', '!=', '')
                ->distinct()
                ->pluck('crm_id')
                ->all();

        $merged = array_values(array_unique(array_filter(
            array_map(static fn ($v): string => trim((string) $v), array_merge($directIds, $fallbackCarCrmIds)),
            static fn (string $v): bool => $v !== '',
        )));

        sort($merged, SORT_NATURAL | SORT_FLAG_CASE);

        return empty($merged) ? [] : array_combine($merged, $merged);
    }

    /**
     * Scoped distinct Sales Code options for the Excel-style Sales Code dropdown filter.
     *
     * @return array<string, string>
     */
    public static function getSalesCodeFilterOptions(): array
    {
        return static::getEloquentQuery()
            ->reorder()
            ->whereNotNull('model_sales_code')
            ->where('model_sales_code', '!=', '')
            ->distinct()
            ->orderBy('model_sales_code')
            ->pluck('model_sales_code', 'model_sales_code')
            ->all();
    }

    /**
     * Scoped distinct formatted numeric price options for Excel-style price dropdown filters.
     *
     * @return array<string, string>
     */
    public static function getPriceFilterOptions(string $column): array
    {
        $allowedColumns = ['official_price', 'execution_price', 'max_selling_price'];
        if (! in_array($column, $allowedColumns, true)) {
            return [];
        }

        $rawValues = static::getEloquentQuery()
            ->reorder()
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();

        $options = [];
        foreach ($rawValues as $value) {
            if (! is_numeric($value)) {
                continue;
            }
            $numeric = round((float) $value, 2);
            $key = number_format($numeric, 2, '.', '');
            $options[$key] = number_format($numeric, 2) . ' EGP';
        }

        return $options;
    }

    /**
     * Role-scoped Hold status options (hides STOP for non-super_admin users).
     *
     * @return array<string, string>
     */
    public static function getHoldStatusFilterOptions(): array
    {
        $options = [
            'NO'           => 'No (Available)',
            'YES'          => 'Yes (Hidden)',
            'Wishing List' => 'Wishing List',
        ];

        if (auth()->user()?->hasRole('super_admin')) {
            $options['STOP'] = 'STOP';
        }

        return $options;
    }

    /**
     * Renders an Excel-style interactive column header filter trigger + teleported popover
     * bound directly to Filament's native `$tableFilters` state.
     *
     * @param  array<string, mixed>  $config
     */
    protected static function excelColumnLabel(string $title, string $filterName, string $type, array $config = []): HtmlString
    {
        return new HtmlString(
            view('filament.tables.excel-column-filter-header', [
                'title'      => $title,
                'filterName' => $filterName,
                'type'       => $type,
                'config'     => $config,
            ])->render()
        );
    }

    // -------------------------------------------------------------------------
    // Form Definition
    // -------------------------------------------------------------------------

    public static function form(Schema $form): Schema
    {
        $isOffersOnly = static fn (): bool => PriceEntryPolicy::isOffersOnlyUser(auth()->user());
        $viewOnlyNote = 'للعرض فقط — صلاحية دورك تسمح بتعديل قسم العروض الديناميكية (Dynamic Offers) فقط.';

        return $form->schema([

            // ── Offers-Only Role Notice ───────────────────────────────────────
            Schemas\Components\Callout::make('صلاحية تعديل العروض الديناميكية فقط (Dynamic Offers Only)')
                ->description('جميع بيانات السيارة والأسعار وحالة التوفر والألوان للعرض فقط ولا يمكن تعديلها لدورك الحالي. يمكنك الإضافة أو التعديل فقط في قسم العروض الديناميكية (Dynamic Offers).')
                ->icon('heroicon-o-lock-closed')
                ->warning()
                ->columnSpanFull()
                ->visible($isOffersOnly),

            // ── Core Pricing Section ──────────────────────────────────────────
            Schemas\Components\Section::make('Price Entry')
                ->description(fn (): string => $isOffersOnly()
                    ? $viewOnlyNote
                    : 'Enter official and execution prices. The engine will automatically compute max selling price and 3M protection price on save.')
                ->schema([
                    Forms\Components\TextInput::make('crm_id')
                        ->label('CRM ID')
                        ->maxLength(255)
                        ->disabled(fn (): bool => $isOffersOnly() || !auth()->check() || !auth()->user()->hasRole('super_admin'))
                        ->dehydrated(fn (): bool => ! $isOffersOnly()),
                    Forms\Components\Select::make('brand_id')
                        ->label('Brand')
                        ->options(function () use ($isOffersOnly) {
                            $user = auth()->user();
                            if (!$user) {
                                return [];
                            }
                            if (
                                $isOffersOnly()
                                || $user->hasRole('super_admin')
                                || (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())
                            ) {
                                return \App\Models\Brand::pluck('name', 'id');
                            }
                            // Using the brand_user pivot table via the User's brands() relationship
                            return $user->brands()->pluck('name', 'brands.id');
                        })
                        ->searchable()
                        ->preload()
                        ->required()
                        ->disabled(fn (?\Illuminate\Database\Eloquent\Model $record): bool => $isOffersOnly() || ($record !== null && !empty($record->crm_id) && !auth()->user()?->hasRole('super_admin')))
                        ->dehydrated(fn (): bool => ! $isOffersOnly()),

                    Forms\Components\TextInput::make('model_name')
                        ->label('Model Name')
                        ->maxLength(255)
                        ->required()
                        ->disabled(fn (?\Illuminate\Database\Eloquent\Model $record): bool => $isOffersOnly() || ($record !== null && !empty($record->crm_id) && !auth()->user()?->hasRole('super_admin')))
                        ->dehydrated(fn (): bool => ! $isOffersOnly()),

                    Forms\Components\TextInput::make('model_sales_code')
                        ->label('Sales Code')
                        ->maxLength(255)
                        ->required()
                        ->unique(table: 'price_entries', column: 'model_sales_code', ignoreRecord: true)
                        ->validationMessages([
                            'unique'   => 'كود البيع (Sales Code) مسجّل بالفعل في قائمة الأسعار. يرجى تعديل السجل الموجود بدلاً من إضافة سجل مكرر.',
                            'required' => 'يرجى إدخال كود البيع (Sales Code).',
                        ])
                        ->disabled(fn (?\Illuminate\Database\Eloquent\Model $record): bool => $isOffersOnly() || ($record !== null && !empty($record->crm_id) && !auth()->user()?->hasRole('super_admin')))
                        ->helperText(fn (?\Illuminate\Database\Eloquent\Model $record): ?string => $isOffersOnly()
                            ? $viewOnlyNote
                            : (($record !== null && !empty($record->crm_id) && !auth()->user()?->hasRole('super_admin'))
                                ? 'مقفول لغير مدير النظام (Super Admin) لارتباط السيارة بالـ CRM.'
                                : null))
                        ->dehydrated(fn (): bool => ! $isOffersOnly()),

                    Forms\Components\TextInput::make('year')
                        ->label('Year')
                        ->numeric()
                        ->minValue(1900)
                        ->maxValue(2100)
                        ->nullable()
                        ->disabled(fn (?\Illuminate\Database\Eloquent\Model $record): bool => $isOffersOnly() || ($record !== null && !empty($record->crm_id) && !auth()->user()?->hasRole('super_admin')))
                        ->dehydrated(fn (): bool => ! $isOffersOnly()),

                ])->columns(2),

            // ── Price Inputs ──────────────────────────────────────────────────
            Schemas\Components\Section::make('Pricing Inputs')
                ->description(fn (): ?string => $isOffersOnly() ? $viewOnlyNote : null)
                ->schema([
                    Forms\Components\Select::make('pricing_strategy')
                        ->label('Overprice Strategy')
                        ->options([
                            'standard' => 'Standard (Up to 5% on Retail, rest on 3M)',
                            'all_3m'   => 'All Overprice on 3M (Retail = Official)',
                        ])
                        ->default('standard')
                        ->required()
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::updateComputedPrices($get, $set)),

                    Forms\Components\TextInput::make('official_price')
                        ->label('Official Price (EGP)')
                        ->required()
                        ->numeric()
                        ->prefix('EGP')
                        ->minValue(0)
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::updateComputedPrices($get, $set))
                        ->helperText(fn (): string => $isOffersOnly() ? $viewOnlyNote : 'Sourced from the CRM. Used as the 5% ceiling base.'),

                    Forms\Components\TextInput::make('execution_price')
                        ->label('total retail price')
                        ->required()
                        ->numeric()
                        ->prefix('EGP')
                        ->minValue(0)
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::updateComputedPrices($get, $set))
                        ->helperText(fn (): string => $isOffersOnly() ? $viewOnlyNote : 'Enter the actual selling price. The engine will split it on save.'),

                ])->columns(3),

            // ── Computed Fields (Read-only or Manual Override) ─────────────────
            Schemas\Components\Section::make('Computed Outputs (Auto-Calculated)')
                ->description(fn (): string => $isOffersOnly()
                    ? $viewOnlyNote
                    : 'These fields are computed automatically by the Pricing Engine when you save, unless Manual Override is enabled.')
                ->schema([

                    Forms\Components\Toggle::make('is_manual_override')
                        ->label('Enable Manual Override (تعديل يدوي للحسابات)')
                        ->helperText(fn (): string => $isOffersOnly()
                            ? $viewOnlyNote
                            : 'Enable to manually set retail price or 3M protection price without applying auto-calculated formulas.')
                        ->default(false)
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->live()
                        ->afterStateUpdated(function ($state, Get $get, Set $set) {
                            if (! $state) {
                                self::updateComputedPrices($get, $set);
                            }
                        })
                        ->columnSpanFull(),

                    Forms\Components\TextInput::make('max_selling_price')
                        ->label('retail price "5%"')
                        ->prefix('EGP')
                        ->numeric()
                        ->minValue(0)
                        ->disabled(fn (Get $get): bool => $isOffersOnly() || ! (bool) $get('is_manual_override'))
                        ->dehydrated(fn (Get $get): bool => ! $isOffersOnly() && (bool) $get('is_manual_override'))
                        ->helperText(fn (Get $get): string => $isOffersOnly()
                            ? $viewOnlyNote
                            : ((bool) $get('is_manual_override')
                                ? 'Manual Override Active: enter custom retail price.'
                                : '= MIN(execution_price, official_price × 1.05)')
                        ),

                    Forms\Components\TextInput::make('protection_3m_price')
                        ->label('3M Protection Price')
                        ->prefix('EGP')
                        ->numeric()
                        ->minValue(0)
                        ->disabled(fn (Get $get): bool => $isOffersOnly() || ! (bool) $get('is_manual_override'))
                        ->dehydrated(fn (Get $get): bool => ! $isOffersOnly() && (bool) $get('is_manual_override'))
                        ->helperText(fn (Get $get): string => $isOffersOnly()
                            ? $viewOnlyNote
                            : ((bool) $get('is_manual_override')
                                ? 'Manual Override Active: enter custom 3M protection price.'
                                : '= MAX(0, execution_price − official_price × 1.05)')
                        ),

                ])->columns(2),

            // ── Offers Builder ────────────────────────────────────────────────
            Schemas\Components\Section::make('Dynamic Offers')
                ->description('Build installment or promotional offers for this car. Only active offers appear on the Sales Portal.')
                ->schema([
                    Forms\Components\Repeater::make('offers')
                        ->schema([
                            Forms\Components\Select::make('offer_template_id')
                                ->label('Offer Template')
                                ->options(\App\Models\OfferTemplate::where('is_active', true)->pluck('name', 'id'))
                                ->live()
                                ->afterStateUpdated(function ($state, callable $set) {
                                    if ($state) {
                                        $template = \App\Models\OfferTemplate::find($state);
                                        if ($template) {
                                            $set('id', $template->slug);
                                            $set('title', $template->name);
                                            $set('offer_type', $template->offer_type);
                                            $set('price_basis', PriceEntry::normalizeOfferPriceBasis($template->price_basis ?? null) === PriceEntry::OFFER_BASIS_OFFICIAL
                                                ? PriceEntry::OFFER_BASIS_OFFICIAL
                                                : PriceEntry::OFFER_BASIS_EXECUTION);
                                            $set('value', $template->value);
                                        }
                                    }
                                }),
                            Forms\Components\TextInput::make('id')
                                ->label('Offer ID (slug)')
                                ->required()
                                ->readOnly()
                                ->dehydrated()
                                ->placeholder('e.g. offer_9_percent')
                                ->helperText('A unique machine-readable key. No spaces. (Auto-filled from template)'),

                            Forms\Components\TextInput::make('title')
                                ->label('Title')
                                ->required()
                                ->readOnly()
                                ->placeholder('e.g. 9% Installment Offer'),

                            Forms\Components\Select::make('price_basis')
                                ->label('Price Basis (حساب العرض على)')
                                ->options(PriceEntry::OFFER_PRICE_BASIS_OPTIONS)
                                ->default(PriceEntry::OFFER_BASIS_EXECUTION)
                                ->formatStateUsing(fn (?string $state): string => PriceEntry::normalizeOfferPriceBasis($state) === PriceEntry::OFFER_BASIS_OFFICIAL
                                    ? PriceEntry::OFFER_BASIS_OFFICIAL
                                    : PriceEntry::OFFER_BASIS_EXECUTION)
                                ->required()
                                ->native(false)
                                ->live(),

                            Forms\Components\Select::make('offer_type')
                                ->options([
                                    'percentage' => 'Percentage (%)',
                                    'fixed' => 'Fixed Amount (EGP)'
                                ])
                                ->required()
                                ->live(),
                            Forms\Components\TextInput::make('value')
                                ->label('Value')
                                ->numeric()
                                ->required()
                                ->live(),
                            Forms\Components\Placeholder::make('calculated_price')
                                ->label('Final Offer Price')
                                ->content(function (\Filament\Schemas\Components\Utilities\Get $get, ?PriceEntry $record) {
                                    $official = $get('../../official_price');
                                    $execution = $get('../../execution_price');
                                    $maxSelling = $get('../../max_selling_price');

                                    $computed = PriceEntry::computeOfferPrice(
                                        officialPrice: (float) ($official ?? $record?->official_price ?? 0),
                                        executionPrice: (float) ($execution ?? $record?->execution_price ?? 0),
                                        offer: [
                                            'price_basis' => $get('price_basis') ?? PriceEntry::OFFER_BASIS_EXECUTION,
                                            'offer_type'  => $get('offer_type') ?? 'fixed',
                                            'value'       => $get('value') ?? 0,
                                        ],
                                        maxSellingPrice: ($maxSelling ?? $record?->max_selling_price) !== null
                                            ? (float) ($maxSelling ?? $record?->max_selling_price)
                                            : null,
                                    );

                                    return number_format($computed['final_price'], 2) . ' EGP (' . PriceEntry::offerPriceBasisShortLabel($computed['price_basis']) . ': ' . number_format($computed['base_price'], 2) . ')';
                                }),

                            Forms\Components\Toggle::make('is_active')
                                ->label('Active')
                                ->default(true)
                                ->inline(false),

                            Forms\Components\Textarea::make('note')
                                ->label('Note / Terms')
                                ->rows(2)
                                ->placeholder('e.g. Requires 30% down payment')
                                ->columnSpanFull(),
                        ])
                        ->columns(4)
                        ->itemLabel(fn (array $state): ?string => ! empty($state['title'])
                            ? ($state['title'] . ' — ' . PriceEntry::offerPriceBasisShortLabel($state['price_basis'] ?? null))
                            : null)
                        ->collapsible()
                        ->defaultItems(0)
                        ->addActionLabel('Add Offer'),
                ]),

            // ── Hold Status ───────────────────────────────────────────────────
            Schemas\Components\Section::make('Availability')
                ->description(fn (): ?string => $isOffersOnly() ? $viewOnlyNote : null)
                ->schema([
                    Forms\Components\Select::make('hold_status')
                        ->label('Hold Status')
                        ->options([
                            'NO'           => 'No (Available)',
                            'YES'          => 'Yes (Hidden)',
                            'Wishing List' => 'Wishing List (Visible but Prices Hidden)',
                            'STOP'         => 'STOP — Do Not Sell',
                        ])
                        ->default('NO')
                        ->required()
                        ->native(false)
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->helperText(fn (): ?string => $isOffersOnly() ? $viewOnlyNote : null),
                ]),

            // ── Additional Info ───────────────────────────────────────────────
            Schemas\Components\Section::make('Additional Information')
                ->description(fn (): ?string => $isOffersOnly() ? $viewOnlyNote : null)
                ->schema([
                    Forms\Components\Textarea::make('additional_info')
                        ->label('Custom Notes')
                        ->rows(3)
                        ->placeholder('Enter any additional notes for this car...')
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('warranty_info')
                        ->label('Warranty')
                        ->placeholder('e.g., 7 Years or 150,000 KM')
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->columnSpanFull(),
                    Forms\Components\FileUpload::make('brochure_pdf')
                        ->label('Brochure (PDF)')
                        ->acceptedFileTypes(['application/pdf'])
                        ->disk('public')
                        ->directory('price_entries/brochures')
                        ->visibility('public')
                        ->preserveFilenames()
                        ->maxSize(51200)
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->deletable(fn (): bool => ! $isOffersOnly())
                        ->columnSpanFull(),
                ]),

            // ── Vehicle Photo Gallery ──────────────────────────────────────────
            Schemas\Components\Section::make('Vehicle Photo Gallery (معرض الصور)')
                ->description(fn (): string => $isOffersOnly()
                    ? $viewOnlyNote
                    : 'Upload multiple photos for this vehicle. All images are automatically compressed and converted to modern WebP format for fast loading on the Sales Portal.')
                ->collapsible()
                ->schema([
                    Forms\Components\FileUpload::make('images')
                        ->label('Gallery Photos (صور المعرض)')
                        ->multiple()
                        ->image()
                        ->disk('public')
                        ->directory('car-gallery')
                        ->visibility('public')
                        ->reorderable(fn (): bool => ! $isOffersOnly())
                        ->deletable(fn (): bool => ! $isOffersOnly())
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->appendFiles()
                        ->openable()
                        ->downloadable()
                        ->imageEditor()
                        ->maxSize(20480)
                        ->helperText(fn (): string => $isOffersOnly()
                            ? $viewOnlyNote
                            : 'Upload vehicle images (JPG, PNG, WebP). Files are automatically compressed and converted into .webp.')
                        ->columnSpanFull()
                        ->saveUploadedFileUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file): string {
                            return \App\Services\ImageWebpConverter::convertAndStore($file, 'car-gallery', 'public');
                        }),
                ]),

            // ── Available Colors ──────────────────────────────────────────────
            Schemas\Components\Section::make('Available Colors')
                ->description(fn (): ?string => $isOffersOnly() ? $viewOnlyNote : null)
                ->schema([
                    Forms\Components\Repeater::make('available_colors')
                        ->disabled($isOffersOnly)
                        ->dehydrated(fn (): bool => ! $isOffersOnly())
                        ->addable(fn (): bool => ! $isOffersOnly())
                        ->deletable(fn (): bool => ! $isOffersOnly())
                        ->reorderable(fn (): bool => ! $isOffersOnly())
                        ->schema(function () {
                            $colorMap = [
                                'ابيض' => '#FFFFFF',
                                'ابيض لؤلؤى' => '#F3E5AB',
                                'احمر' => '#FF0000',
                                'احمر دارك' => '#8B0000',
                                'اخضر' => '#008000',
                                'ازرق' => '#0000FF',
                                'ازرق بيبسى' => '#004B93',
                                'ازرق زهرى' => '#6495ED',
                                'اسود' => '#000000',
                                'اسود كاربون' => '#040404',
                                'اصفر' => '#FFFF00',
                                'برتقالى' => '#FFA500',
                                'باذنجانى' => '#4B0082',
                                'بترولى' => '#005F69',
                                'بترولى غامق' => '#003F46',
                                'بترولى فاتح' => '#00808C',
                                'بنى' => '#A52A2A',
                                'بنى غامق' => '#5C4033',
                                'بنى فاتح' => '#D2B48C',
                                'برونزى' => '#CD7F32',
                                'موكا' => '#493D26',
                                'بلاتينيوم' => '#E5E4E2',
                                'بيج' => '#F5F5DC',
                                'جرافيتى بلو' => '#2B3542',
                                'جرانيتى' => '#676767',
                                'ذهبى' => '#FFD700',
                                'ذهبى غامق' => '#B8860B',
                                'ذهبى فاتح' => '#EEE8AA',
                                'رصاصى' => '#808080',
                                'رمادى' => '#A9A9A9',
                                'زهرى' => '#FFC0CB',
                                'زيتونى' => '#808000',
                                'زيتى' => '#556B2F',
                                'زيتى فاتح' => '#8FBC8F',
                                'سماوى' => '#87CEEB',
                                'شامبين' => '#F7E7CE',
                                'فانتوم جراى' => '#444C5C',
                                'فضى' => '#C0C0C0',
                                'فضى فاتح' => '#D3D3D3',
                                'فضى مدخن' => '#708090',
                                'فضى ميتالك' => '#AAA9AD',
                                'فيرانى' => '#4F4F4F',
                                'فيرانى غامق' => '#2F4F4F',
                                'فيرانى فاتح' => '#778899',
                                'كحلى' => '#000080',
                                'كحلى غامق' => '#000033',
                                'كحلى فاتح' => '#4169E1',
                                'موف' => '#E0B0FF',
                                'مون ستون جراى' => '#73777B',
                                'نبيتى' => '#800000',
                                'نبيتى غامق' => '#4A0404',
                                'نحاسى' => '#B87333',
                                'بستاج' => '#93C572',
                                'بكينى' => '#F4C2C2',
                                'تركواز' => '#40E0D0',
                                'اسمنتى' => '#A2A2A2',
                                'فستقى' => '#93C572',
                                'رمادى فاتح' => '#D3D3D3',
                                'رمادى غامق' => '#696969',
                                'فضى غامق' => '#8C92AC',
                                'رملى' => '#F4A460',
                                'فيرانى مط' => '#4F4F4F',
                                'كريمى' => '#FFFDD0',
                                'فسدقى مط' => '#93C572',
                            ];

                            return [
                                Forms\Components\Select::make('color_name')
                                    ->label('Color Name/Description')
                                    ->options(array_combine(array_keys($colorMap), array_keys($colorMap)))
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(fn ($state, Set $set) => $set('color_code', $colorMap[$state] ?? null))
                                    ->required()
                                    ->columnSpan(4),
                                Forms\Components\ColorPicker::make('color_code')
                                    ->label('Color Hex Code')
                                    ->required()
                                    ->columnSpan(2),
                                Forms\Components\TextInput::make('interior_color')
                                    ->label('Interior Color')
                                    ->placeholder('e.g. Black, Beige')
                                    ->nullable()
                                    ->columnSpan(3),
                                Forms\Components\TextInput::make('additional_price')
                                    ->label('Price Adjustment')
                                    ->numeric()
                                    ->prefix('±')
                                    ->placeholder('Use - for discount, + for extra')
                                    ->suffix('EGP')
                                    ->nullable()
                                    ->columnSpan(5),
                                Schemas\Components\Grid::make(2)
                                    ->schema([
                                        Forms\Components\TextInput::make('roof_color')
                                            ->label('Roof Color (Two-Tone)')
                                            ->placeholder('e.g., Black Roof')
                                            ->nullable(),
                                        Forms\Components\TextInput::make('stock_count')
                                            ->label('Stock Quantity')
                                            ->numeric()
                                            ->default(0)
                                            ->minValue(0),
                                    ])
                                    ->columnSpanFull(),
                                Forms\Components\Textarea::make('notes')
                                    ->label('ملاحظات / إقرار (Notes)')
                                    ->placeholder('Enter any specific issues, scratches, or required declarations for this color...')
                                    ->rows(2)
                                    ->nullable()
                                    ->columnSpanFull(),
                            ];
                        })
                        ->columns(12)
                        ->itemLabel(fn (array $state): ?string => ($state['color_name'] ?? null)
                            ? ($state['color_name'] . (!empty($state['roof_color']) ? ' + ' . $state['roof_color'] : '') . (isset($state['stock_count']) && $state['stock_count'] !== '' ? ' (Qty: ' . $state['stock_count'] . ')' : ''))
                            : null)
                        ->collapsible()
                        ->addActionLabel('Add Color')
                ]),
        ]);
    }

    // -------------------------------------------------------------------------
    // Table Definition
    // -------------------------------------------------------------------------

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\IconColumn::make('conflict')
                    ->label(fn (): HtmlString => static::excelColumnLabel('Conflict', 'conflict', 'ternary', [
                        'placeholder' => 'All Entries',
                        'trueLabel'   => 'Has Conflict',
                        'falseLabel'  => 'No Conflict',
                    ]))
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->falseIcon('heroicon-o-check-circle')
                    ->trueColor('warning')
                    ->falseColor('success')
                    ->getStateUsing(fn (PriceEntry $record): bool => $record->has_conflict)
                    ->tooltip(fn (PriceEntry $record): string => $record->has_conflict
                        ? 'CRM Conflict: ' . $record->conflict_summary
                        : 'Synced / No Conflict')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('crm_id')
                    ->label(fn (): HtmlString => static::excelColumnLabel('CRM ID', 'crm_id', 'multi-select', [
                        'options' => static::getCrmIdFilterOptions(),
                    ]))
                    ->getStateUsing(fn (PriceEntry $record): ?string => filled($record->crm_id) ? $record->crm_id : $record->car?->crm_id)
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('model_name')
                    ->label(fn (): HtmlString => static::excelColumnLabel('Model', 'model_name', 'multi-select', [
                        'options' => static::getModelFilterOptions(),
                    ]))
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('model_sales_code')
                    ->label(fn (): HtmlString => static::excelColumnLabel('Sales Code', 'model_sales_code', 'multi-select', [
                        'options' => static::getSalesCodeFilterOptions(),
                        'wide'    => true,
                    ]))
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('brand.name')
                    ->label(fn (): HtmlString => static::excelColumnLabel('Brand', 'brand', 'multi-select', [
                        'options' => static::getBrandFilterOptions(),
                    ]))
                    ->badge()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextInputColumn::make('official_price')
                    ->label(fn (): HtmlString => static::excelColumnLabel('Official Price (EGP)', 'official_price', 'multi-select', [
                        'options' => static::getPriceFilterOptions('official_price'),
                    ]))
                    ->type('number')
                    ->sortable()
                    ->rules(['required', 'numeric', 'min:0'])
                    ->disabled(fn (): bool => ! PriceEntryPolicy::canFullyUpdate(auth()->user()))
                    ->toggleable(),

                Tables\Columns\TextInputColumn::make('execution_price')
                    ->label(fn (): HtmlString => static::excelColumnLabel('total retail price', 'execution_price', 'multi-select', [
                        'options' => static::getPriceFilterOptions('execution_price'),
                    ]))
                    ->type('number')
                    ->sortable()
                    ->rules(['required', 'numeric', 'min:0'])
                    ->disabled(fn (): bool => ! PriceEntryPolicy::canFullyUpdate(auth()->user()))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('max_selling_price')
                    ->label(fn (): HtmlString => static::excelColumnLabel('retail price "5%"', 'max_selling_price', 'multi-select', [
                        'options' => static::getPriceFilterOptions('max_selling_price'),
                    ]))
                    ->money('EGP')
                    ->sortable()
                    ->color('success')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('protection_3m_price')
                    ->label('3M Protection')
                    ->money('EGP')
                    ->sortable()
                    ->color(fn ($state) => $state > 0 ? 'warning' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\SelectColumn::make('hold_status')
                    ->label(fn (): HtmlString => static::excelColumnLabel('Hold', 'hold_status', 'multi-select', [
                        'options' => static::getHoldStatusFilterOptions(),
                    ]))
                    ->options([
                        'NO'           => 'No (Available)',
                        'YES'          => 'Yes (Hidden)',
                        'Wishing List' => 'Wishing List',
                        'STOP'         => 'STOP',
                    ])
                    ->disabled(fn (): bool => ! PriceEntryPolicy::canFullyUpdate(auth()->user()))
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\IconColumn::make('offers_count')
                    ->label(fn (): HtmlString => static::excelColumnLabel('Has Offers', 'has_offers', 'ternary', [
                        'placeholder' => 'All Entries',
                        'trueLabel'   => 'With Offers',
                        'falseLabel'  => 'Without Offers',
                    ]))
                    ->getStateUsing(fn (PriceEntry $record) => ! empty($record->offers))
                    ->boolean()
                    ->toggleable(),

                Tables\Columns\IconColumn::make('is_manual_override')
                    ->label(fn (): HtmlString => static::excelColumnLabel('Manual Override', 'is_manual_override', 'ternary', [
                        'placeholder' => 'All Entries',
                        'trueLabel'   => 'Manual Overrides Only',
                        'falseLabel'  => 'Auto-Calculated Only',
                    ]))
                    ->boolean()
                    ->trueIcon('heroicon-o-wrench-screwdriver')
                    ->falseIcon('heroicon-o-calculator')
                    ->trueColor('warning')
                    ->falseColor('gray')
                    ->tooltip(fn (PriceEntry $record): string => $record->is_manual_override ? 'Manual Override Active' : 'Auto-Calculated')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Last Updated')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('brand')
                    ->label('Brand')
                    ->relationship(
                        name: 'brand',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query): Builder {
                            $user = auth()->user();

                            if (! $user) {
                                return $query->whereRaw('0 = 1');
                            }

                            if (! $user->hasRole('super_admin') && ! (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())) {
                                $brandIds = $user->accessibleBrandIds();
                                if (empty($brandIds)) {
                                    return $query->whereRaw('0 = 1');
                                }
                                $query->whereIn('brands.id', $brandIds);
                            }

                            return $query->orderBy('brands.name');
                        },
                    )
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->placeholder('All Brands'),

                Tables\Filters\SelectFilter::make('model_name')
                    ->label('Model')
                    ->multiple()
                    ->searchable()
                    ->placeholder('All Models')
                    ->options(fn (): array => static::getModelFilterOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $values = array_values(array_filter((array) ($data['values'] ?? []), static fn ($v): bool => filled($v)));

                        return empty($values) ? $query : $query->whereIn('price_entries.model_name', $values);
                    }),

                Tables\Filters\SelectFilter::make('model_sales_code')
                    ->label('Sales Code')
                    ->multiple()
                    ->searchable()
                    ->placeholder('All Sales Codes')
                    ->options(fn (): array => static::getSalesCodeFilterOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $values = array_values(array_filter((array) ($data['values'] ?? []), static fn ($v): bool => filled($v)));

                        return empty($values) ? $query : $query->whereIn('price_entries.model_sales_code', $values);
                    }),

                Tables\Filters\SelectFilter::make('crm_id')
                    ->label('CRM ID')
                    ->multiple()
                    ->searchable()
                    ->placeholder('All CRM IDs')
                    ->options(fn (): array => static::getCrmIdFilterOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $values = array_values(array_filter(
                            array_map(static fn ($v): string => trim((string) $v), (array) ($data['values'] ?? [])),
                            static fn (string $v): bool => $v !== '',
                        ));

                        if (empty($values)) {
                            return $query;
                        }

                        return $query->where(function (Builder $sub) use ($values): void {
                            $sub->whereIn('price_entries.crm_id', $values)
                                ->orWhere(function (Builder $fallback) use ($values): void {
                                    $fallback->where(function (Builder $emptyCrm): void {
                                        $emptyCrm->whereNull('price_entries.crm_id')
                                            ->orWhere('price_entries.crm_id', '');
                                    })->whereHas('car', fn (Builder $carQuery): Builder => $carQuery->whereIn('cars.crm_id', $values));
                                });
                        });
                    }),

                Tables\Filters\SelectFilter::make('hold_status')
                    ->label('Hold')
                    ->multiple()
                    ->placeholder('All Hold Statuses')
                    ->options(fn (): array => static::getHoldStatusFilterOptions()),

                Tables\Filters\TernaryFilter::make('conflict')
                    ->label('Conflict')
                    ->placeholder('All Entries')
                    ->trueLabel('Has Conflict')
                    ->falseLabel('No Conflict')
                    ->queries(
                        true: fn (Builder $query): Builder => static::applyConflictConstraint($query, true),
                        false: fn (Builder $query): Builder => static::applyConflictConstraint($query, false),
                        blank: fn (Builder $query): Builder => $query,
                    ),

                Tables\Filters\SelectFilter::make('official_price')
                    ->label('Official Price (EGP)')
                    ->multiple()
                    ->searchable()
                    ->placeholder('All Official Prices')
                    ->options(fn (): array => static::getPriceFilterOptions('official_price'))
                    ->query(function (Builder $query, array $data): Builder {
                        $values = array_values(array_map(
                            static fn ($v): float => round((float) $v, 2),
                            array_filter((array) ($data['values'] ?? []), static fn ($v): bool => filled($v) && is_numeric($v)),
                        ));

                        return empty($values) ? $query : $query->whereIn('price_entries.official_price', $values);
                    }),

                Tables\Filters\SelectFilter::make('execution_price')
                    ->label('Total Retail Price')
                    ->multiple()
                    ->searchable()
                    ->placeholder('All Total Retail Prices')
                    ->options(fn (): array => static::getPriceFilterOptions('execution_price'))
                    ->query(function (Builder $query, array $data): Builder {
                        $values = array_values(array_map(
                            static fn ($v): float => round((float) $v, 2),
                            array_filter((array) ($data['values'] ?? []), static fn ($v): bool => filled($v) && is_numeric($v)),
                        ));

                        return empty($values) ? $query : $query->whereIn('price_entries.execution_price', $values);
                    }),

                Tables\Filters\SelectFilter::make('max_selling_price')
                    ->label('Retail Price "5%"')
                    ->multiple()
                    ->searchable()
                    ->placeholder('All 5% Retail Prices')
                    ->options(fn (): array => static::getPriceFilterOptions('max_selling_price'))
                    ->query(function (Builder $query, array $data): Builder {
                        $values = array_values(array_map(
                            static fn ($v): float => round((float) $v, 2),
                            array_filter((array) ($data['values'] ?? []), static fn ($v): bool => filled($v) && is_numeric($v)),
                        ));

                        return empty($values) ? $query : $query->whereIn('price_entries.max_selling_price', $values);
                    }),

                Tables\Filters\TernaryFilter::make('has_offers')
                    ->label('Has Offers')
                    ->placeholder('All Entries')
                    ->trueLabel('With Offers')
                    ->falseLabel('Without Offers')
                    ->queries(
                        true: fn (Builder $query): Builder => $query
                            ->whereNotNull('price_entries.offers')
                            ->where('price_entries.offers', '!=', '[]')
                            ->where('price_entries.offers', '!=', ''),
                        false: fn (Builder $query): Builder => $query->where(function (Builder $sub): void {
                            $sub->whereNull('price_entries.offers')
                                ->orWhere('price_entries.offers', '[]')
                                ->orWhere('price_entries.offers', '');
                        }),
                        blank: fn (Builder $query): Builder => $query,
                    ),

                Tables\Filters\TernaryFilter::make('is_manual_override')
                    ->label('Manual Override')
                    ->placeholder('All Entries')
                    ->trueLabel('Manual Overrides Only')
                    ->falseLabel('Auto-Calculated Only'),
            ], layout: FiltersLayout::Hidden)
            ->headerActions([
                ImportAction::make()
                    ->importer(PriceEntryImporter::class)
                    ->label('Import from Excel/CSV')
                    ->excel()
                    ->visible(fn (): bool => PriceEntryPolicy::canFullyUpdate(auth()->user()) && (bool) auth()->user()?->can('Create:PriceEntry')),

                \Filament\Actions\Action::make('export_excel')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('primary')
                    ->action(function (\Filament\Resources\Pages\ListRecords $livewire) {
                        return \Maatwebsite\Excel\Facades\Excel::download(
                            new \App\Exports\PriceEntriesExport($livewire->getFilteredTableQuery()),
                            'price_entries.xlsx'
                        );
                    }),
            ])
            ->actions([
                Actions\Action::make('manage_colors')
                    ->label('Colors')
                    ->icon('heroicon-m-swatch')
                    ->color('info')
                    ->visible(fn (): bool => PriceEntryPolicy::canFullyUpdate(auth()->user()))
                    ->fillForm(fn (PriceEntry $record): array => ['available_colors' => $record->available_colors ?? []])
                    ->form([
                        Forms\Components\Repeater::make('available_colors')
                            ->schema(function () {
                                $colorMap = [
                                    'ابيض' => '#FFFFFF',
                                    'ابيض لؤلؤى' => '#F3E5AB',
                                    'احمر' => '#FF0000',
                                    'احمر دارك' => '#8B0000',
                                    'اخضر' => '#008000',
                                    'ازرق' => '#0000FF',
                                    'ازرق بيبسى' => '#004B93',
                                    'ازرق زهرى' => '#6495ED',
                                    'اسود' => '#000000',
                                    'اسود كاربون' => '#040404',
                                    'اصفر' => '#FFFF00',
                                    'برتقالى' => '#FFA500',
                                    'باذنجانى' => '#4B0082',
                                    'بترولى' => '#005F69',
                                    'بترولى غامق' => '#003F46',
                                    'بترولى فاتح' => '#00808C',
                                    'بنى' => '#A52A2A',
                                    'بنى غامق' => '#5C4033',
                                    'بنى فاتح' => '#D2B48C',
                                    'برونزى' => '#CD7F32',
                                    'موكا' => '#493D26',
                                    'بلاتينيوم' => '#E5E4E2',
                                    'بيج' => '#F5F5DC',
                                    'جرافيتى بلو' => '#2B3542',
                                    'جرانيتى' => '#676767',
                                    'ذهبى' => '#FFD700',
                                    'ذهبى غامق' => '#B8860B',
                                    'ذهبى فاتح' => '#EEE8AA',
                                    'رصاصى' => '#808080',
                                    'رمادى' => '#A9A9A9',
                                    'زهرى' => '#FFC0CB',
                                    'زيتونى' => '#808000',
                                    'زيتى' => '#556B2F',
                                    'زيتى فاتح' => '#8FBC8F',
                                    'سماوى' => '#87CEEB',
                                    'شامبين' => '#F7E7CE',
                                    'فانتوم جراى' => '#444C5C',
                                    'فضى' => '#C0C0C0',
                                    'فضى فاتح' => '#D3D3D3',
                                    'فضى مدخن' => '#708090',
                                    'فضى ميتالك' => '#AAA9AD',
                                    'فيرانى' => '#4F4F4F',
                                    'فيرانى غامق' => '#2F4F4F',
                                    'فيرانى فاتح' => '#778899',
                                    'كحلى' => '#000080',
                                    'كحلى غامق' => '#000033',
                                    'كحلى فاتح' => '#4169E1',
                                    'موف' => '#E0B0FF',
                                    'مون ستون جراى' => '#73777B',
                                    'نبيتى' => '#800000',
                                    'نبيتى غامق' => '#4A0404',
                                    'نحاسى' => '#B87333',
                                    'بستاج' => '#93C572',
                                    'بكينى' => '#F4C2C2',
                                    'تركواز' => '#40E0D0',
                                    'اسمنتى' => '#A2A2A2',
                                    'فستقى' => '#93C572',
                                    'رمادى فاتح' => '#D3D3D3',
                                    'رمادى غامق' => '#696969',
                                    'فضى غامق' => '#8C92AC',
                                    'رملى' => '#F4A460',
                                    'فيرانى مط' => '#4F4F4F',
                                    'كريمى' => '#FFFDD0',
                                    'فسدقى مط' => '#93C572',
                                ];
                                return [
                                    Forms\Components\Select::make('color_name')
                                        ->label('Color Name/Description')
                                        ->options(array_combine(array_keys($colorMap), array_keys($colorMap)))
                                        ->searchable()
                                        ->live()
                                        ->afterStateUpdated(fn ($state, \Filament\Schemas\Components\Utilities\Set $set) => $set('color_code', $colorMap[$state] ?? null))
                                        ->required()
                                        ->columnSpan(4),
                                    Forms\Components\ColorPicker::make('color_code')
                                        ->label('Color Hex Code')
                                        ->required()
                                        ->columnSpan(2),
                                    Forms\Components\TextInput::make('interior_color')
                                        ->label('Interior Color')
                                        ->placeholder('e.g. Black, Beige')
                                        ->nullable()
                                        ->columnSpan(3),
                                    Forms\Components\TextInput::make('additional_price')
                                        ->label('Price Adjustment')
                                        ->numeric()
                                        ->prefix('±')
                                        ->placeholder('Use - for discount, + for extra')
                                        ->suffix('EGP')
                                        ->nullable()
                                        ->columnSpan(3),
                                    Schemas\Components\Grid::make(2)
                                        ->schema([
                                            Forms\Components\TextInput::make('roof_color')
                                                ->label('Roof Color (Two-Tone)')
                                                ->placeholder('e.g., Black Roof')
                                                ->nullable(),
                                            Forms\Components\TextInput::make('stock_count')
                                                ->label('Stock Quantity')
                                                ->numeric()
                                                ->default(0)
                                                ->minValue(0),
                                        ])
                                        ->columnSpanFull(),
                                    Forms\Components\Textarea::make('notes')
                                        ->label('ملاحظات / إقرار (Notes)')
                                        ->placeholder('Enter any specific issues, scratches, or required declarations for this color...')
                                        ->rows(2)
                                        ->nullable()
                                        ->columnSpanFull(),
                                ];
                            })
                            ->columns(12)
                            ->itemLabel(fn (array $state): ?string => ($state['color_name'] ?? null)
                            ? ($state['color_name'] . (!empty($state['roof_color']) ? ' + ' . $state['roof_color'] : '') . (isset($state['stock_count']) && $state['stock_count'] !== '' ? ' (Qty: ' . $state['stock_count'] . ')' : ''))
                            : null)
                            ->collapsible()
                            ->addActionLabel('Add Color')
                    ])
                    ->action(function (PriceEntry $record, array $data): void {
                        abort_unless(PriceEntryPolicy::canFullyUpdate(auth()->user()), 403);
                        $record->update(['available_colors' => $data['available_colors']]);
                    }),

                Actions\Action::make('manage_offers')
                    ->label('Offers')
                    ->icon('heroicon-m-ticket')
                    ->color('warning')
                    ->visible(fn (): bool => PriceEntryPolicy::canUpdateDynamicOffers(auth()->user()))
                    ->fillForm(fn (PriceEntry $record): array => ['offers' => $record->offers ?? []])
                    ->form([
                        Forms\Components\Repeater::make('offers')
                            ->schema([
                                Forms\Components\Select::make('offer_template_id')
                                    ->label('Offer Template')
                                    ->options(\App\Models\OfferTemplate::where('is_active', true)->pluck('name', 'id'))
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set) {
                                        if ($state) {
                                            $template = \App\Models\OfferTemplate::find($state);
                                            if ($template) {
                                                $set('id', $template->slug);
                                                $set('title', $template->name);
                                                $set('offer_type', $template->offer_type);
                                                $set('price_basis', PriceEntry::normalizeOfferPriceBasis($template->price_basis ?? null) === PriceEntry::OFFER_BASIS_OFFICIAL
                                                    ? PriceEntry::OFFER_BASIS_OFFICIAL
                                                    : PriceEntry::OFFER_BASIS_EXECUTION);
                                                $set('value', $template->value);
                                            }
                                        }
                                    }),
                                Forms\Components\TextInput::make('id')
                                    ->label('Offer ID (slug)')
                                    ->required()
                                    ->readOnly()
                                    ->dehydrated()
                                    ->placeholder('e.g. offer_9_percent')
                                    ->helperText('A unique machine-readable key. No spaces. (Auto-filled from template)'),
                                Forms\Components\TextInput::make('title')
                                    ->label('Title')
                                    ->required()
                                    ->placeholder('e.g. 9% Installment Offer'),
                                Forms\Components\Select::make('price_basis')
                                    ->label('Price Basis (حساب العرض على)')
                                    ->options(PriceEntry::OFFER_PRICE_BASIS_OPTIONS)
                                    ->default(PriceEntry::OFFER_BASIS_EXECUTION)
                                    ->formatStateUsing(fn (?string $state): string => PriceEntry::normalizeOfferPriceBasis($state) === PriceEntry::OFFER_BASIS_OFFICIAL
                                        ? PriceEntry::OFFER_BASIS_OFFICIAL
                                        : PriceEntry::OFFER_BASIS_EXECUTION)
                                    ->required()
                                    ->native(false)
                                    ->live(),
                                Forms\Components\Select::make('offer_type')
                                    ->options([
                                        'percentage' => 'Percentage (%)',
                                        'fixed' => 'Fixed Amount (EGP)'
                                    ])
                                    ->required()
                                    ->live(),
                                Forms\Components\TextInput::make('value')
                                    ->label('Value')
                                    ->numeric()
                                    ->required()
                                    ->live(),
                                Forms\Components\Placeholder::make('calculated_price')
                                    ->label('Final Offer Price')
                                    ->content(function (\Filament\Schemas\Components\Utilities\Get $get, ?\App\Models\PriceEntry $record) {
                                        $computed = PriceEntry::computeOfferPrice(
                                            officialPrice: $record ? (float) $record->official_price : 0.0,
                                            executionPrice: $record ? (float) $record->execution_price : 0.0,
                                            offer: [
                                                'price_basis' => $get('price_basis') ?? PriceEntry::OFFER_BASIS_EXECUTION,
                                                'offer_type'  => $get('offer_type') ?? 'fixed',
                                                'value'       => $get('value') ?? 0,
                                            ],
                                            maxSellingPrice: ($record && $record->max_selling_price !== null) ? (float) $record->max_selling_price : null,
                                        );

                                        return number_format($computed['final_price'], 2) . ' EGP (' . PriceEntry::offerPriceBasisShortLabel($computed['price_basis']) . ': ' . number_format($computed['base_price'], 2) . ')';
                                    }),
                                Forms\Components\Toggle::make('is_active')
                                    ->label('Active')
                                    ->default(true)
                                    ->inline(false),
                                Forms\Components\Textarea::make('note')
                                    ->label('Note / Terms')
                                    ->rows(2)
                                    ->placeholder('e.g. Requires 30% down payment')
                                    ->columnSpanFull(),
                            ])
                            ->columns(4)
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->collapsible()
                            ->defaultItems(0)
                            ->addActionLabel('Add Offer')
                    ])
                    ->action(function (PriceEntry $record, array $data): void {
                        abort_unless(PriceEntryPolicy::canUpdateDynamicOffers(auth()->user()), 403);
                        $record->update(['offers' => $data['offers']]);
                    }),

                Actions\Action::make('resolveConflict')
                    ->label('Resolve Conflict')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->color('danger')
                    ->visible(function (PriceEntry $record) {
                        if (! PriceEntryPolicy::canResolveConflict(auth()->user())) {
                            return false;
                        }
                        
                        return count($record->getConflictsWithCar($record->car)) > 0;
                    })
                    ->modalHeading('Resolve Mismatches')
                    ->form(function (PriceEntry $record) {
                        $conflicts = $record->getConflictsWithCar($record->car);
                        $mismatches = [];
                        
                        foreach ($conflicts as $field => $data) {
                            $mismatches[] = ucfirst(str_replace('_', ' ', $field)) . ": " . 
                                ($data['original_entry_value'] ?? 'None') . " -> " . 
                                ($data['original_car_value'] ?? 'None');
                        }
                        
                        return [
                            Forms\Components\Placeholder::make('mismatch_info')
                                ->label('Discrepancies Detected')
                                ->content(implode(" | ", $mismatches)),
                            Forms\Components\Radio::make('decision')
                                ->label('Decision')
                                ->options([
                                    'approve'   => 'Option A: Approve & Sync All (Matches CRM)',
                                    'ignore'    => 'Option B: Ignore CRM Update(s)',
                                    'overwrite' => 'Option C: Overwrite CRM (Force Local Price)',
                                ])
                                ->required(),
                        ];
                    })
                    ->action(function (array $data, PriceEntry $record) {
                        abort_unless(PriceEntryPolicy::canResolveConflict(auth()->user()), 403);
                        if (!$record->car) {
                            return;
                        }
                        
                        $columnMap = [
                            'official_price'   => 'official_price',
                            'model_name'       => 'model_name',
                            'model_sales_code' => 'model_sales_code',
                            'year'             => 'year',
                            'brand_id'         => 'brand_id',
                            'crm_hold_status'  => 'hold_status',
                        ];
                        $ignored = $record->ignored_crm_updates ?? [];
                        
                        if ($data['decision'] === 'approve') {
                            $updates = [];
                            foreach ($columnMap as $crmField => $priceField) {
                                $updates[$priceField] = $record->car->$crmField;
                            }
                            $record->update($updates);
                            $record->update(['ignored_crm_updates' => null]);
                            
                        } elseif ($data['decision'] === 'ignore') {
                            foreach ($columnMap as $crmField => $priceField) {
                                if ($record->car->$crmField != $record->$priceField) {
                                    $ignored[$priceField] = $record->car->$crmField;
                                }
                            }
                            $record->update(['ignored_crm_updates' => $ignored]);
                            
                        } elseif ($data['decision'] === 'overwrite') {
                            $car = $record->car;
                            foreach ($columnMap as $crmField => $priceField) {
                                // Only push non-null values to the car (car fields are NOT NULL)
                                if (!is_null($record->{$priceField})) {
                                    $car->{$crmField} = $record->{$priceField};
                                } else {
                                    // If price field is null, we can't overwrite CRM. We must accept the CRM value into our PriceEntry
                                    // or ignore it. For now, let's sync the CRM value down so they match and don't loop forever.
                                    $record->update([$priceField => $car->{$crmField}]);
                                }
                            }
                            $car->save();
                            $record->update(['ignored_crm_updates' => null]);
                        }
                    })
                    ->after(function ($livewire) {
                        // Redirect back to the exact same URL (including query parameters like ?tab=...)
                        // using wire:navigate for a seamless, instant SPA refresh.
                        $livewire->redirect(request()->header('Referer'), navigate: true);
                    }),
                Actions\Action::make('price_history')
                    ->label('Price History')
                    ->icon('heroicon-m-clock')
                    ->color('info')
                    ->slideOver()
                    ->modalWidth('6xl')
                    ->modalHeading(fn (PriceEntry $record): string => 'Price History: ' . ($record->car?->brand?->name ?? 'Vehicle') . ' ' . ($record->car?->model_name ?? '') . ' (' . ($record->model_sales_code ?? '') . ')')
                    ->modalDescription('Audit trail of price revisions. Filter by date, then export the filtered result to Excel.')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(fn (PriceEntry $record): \Illuminate\Contracts\View\View => view('livewire.price-history-modal', [
                        'recordId' => $record->getKey(),
                    ])),

                Actions\EditAction::make()
                    ->label(fn (): string => PriceEntryPolicy::isOffersOnlyUser(auth()->user()) ? 'Edit Offers' : 'Edit'),
                Actions\DeleteAction::make(),

            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    \Filament\Actions\ExportBulkAction::make()
                        ->exporter(\App\Filament\Exports\PriceEntryExporter::class)
                        ->label('Export (Import Template)'),
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    private static function updateComputedPrices(Get $get, Set $set): void
    {
        // Never overwrite custom values when Manual Override is enabled
        if ((bool) $get('is_manual_override')) {
            return;
        }

        $official = (float) $get('official_price');
        $execution = (float) $get('execution_price');
        $strategy = $get('pricing_strategy') ?? 'standard';
        
        if ($official > 0 && $execution > 0) {
            if ($strategy === 'all_3m') {
                $maxSelling = min($execution, $official);
            } else {
                $maxSelling = min($execution, $official * 1.05);
            }
            
            $protection3M = max(0, $execution - $maxSelling);
            
            $set('max_selling_price', $maxSelling);
            $set('protection_3m_price', $protection3M);
        } else {
            $set('max_selling_price', null);
            $set('protection_3m_price', null);
        }
    }

    public static function getRelations(): array
    {
        return [
            ActivityLogsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListPriceEntries::route('/'),
            'create' => Pages\CreatePriceEntry::route('/create'),
            'edit'   => Pages\EditPriceEntry::route('/{record}/edit'),
        ];
    }
}