<?php

namespace App\Filament\Imports;

use App\Models\Car;
use App\Models\PriceEntry;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;

class PriceEntryImporter extends Importer
{
    protected static ?string $model = PriceEntry::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('crm_id')
                ->label('CRM ID')
                ->guess(['crm_id', 'CRM ID', 'crm id', 'CRM Car ID', 'رقم CRM'])
                ->castStateUsing(fn (mixed $state): ?string => \App\Services\CrmPriceSyncService::normalizeCrmId($state))
                ->rules(['nullable', 'string', 'max:255']),

            ImportColumn::make('brand')
                ->relationship(resolveUsing: function (mixed $state): ?\App\Models\Brand {
                    $clean = trim((string) ($state ?? ''));
                    if ($clean === '') {
                        return null;
                    }

                    return \App\Models\Brand::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($clean)])->first()
                        ?? \App\Models\Brand::firstOrCreate(['name' => $clean]);
                })
                ->rules(['nullable']),

            ImportColumn::make('model_sales_code')
                ->label('Model Sales Code')
                ->guess(['model_sales_code', 'Sales Code', 'Model Sales Code', 'كود البيع'])
                ->castStateUsing(fn (mixed $state): ?string => \App\Services\CrmPriceSyncService::normalizeSalesCode($state))
                ->rules(['nullable', 'string']),

            ImportColumn::make('official_price')
                ->label('Official Price')
                ->castStateUsing(function (mixed $state): float {
                    $val = \App\Services\NumericValueNormalizer::normalize($state);
                    return blank($val) ? 0.00 : (float)$val;
                })
                ->rules(['nullable', 'numeric', 'min:0']),

            ImportColumn::make('execution_price')
                ->label('Execution Price')
                ->castStateUsing(function (mixed $state): float {
                    $val = \App\Services\NumericValueNormalizer::normalize($state);
                    return blank($val) ? 0.00 : (float)$val;
                })
                ->rules(['nullable', 'numeric', 'min:0']),

            ImportColumn::make('is_manual_override')
                ->label('Manual Override')
                ->guess(['is_manual_override', 'manual_override', 'Manual Override', 'تعديل يدوي'])
                ->castStateUsing(function (mixed $state): bool {
                    if (blank($state)) {
                        return false;
                    }
                    if (is_bool($state)) {
                        return $state;
                    }
                    $normalized = strtolower(trim((string) $state));
                    return in_array($normalized, ['1', 'true', 'yes', 'y', 'نعم', 'on'], true);
                })
                ->rules(['nullable', 'boolean']),

            ImportColumn::make('hold_status')
                ->label('Hold Status')
                ->guess(['hold_status', 'crm_hold_status', 'Hold Status', 'CRM Hold Status'])
                ->rules(['nullable', 'in:NO,YES,Wishing List,STOP']),

            ImportColumn::make('additional_info')
                ->label('Additional Info')
                ->rules(['nullable', 'string']),

            ImportColumn::make('available_colors')
                ->label('Available Colors')
                ->castStateUsing(function (?string $state): ?array {
                    if (empty($state)) return null;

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

                    if (str_starts_with(trim($state), '[') && is_array($json = json_decode($state, true))) {
                        return array_map(function ($item) use ($colorMap) {
                            return [
                                'color_name' => $item['color_name'] ?? '',
                                'color_code' => $item['color_code'] ?? ($colorMap[$item['color_name'] ?? ''] ?? '#FFFFFF'),
                                'interior_color' => $item['interior_color'] ?? null,
                                'roof_color' => $item['roof_color'] ?? null,
                                'stock_count' => isset($item['stock_count']) && $item['stock_count'] !== '' ? (int)$item['stock_count'] : 0,
                                'additional_price' => isset($item['additional_price']) ? \App\Services\NumericValueNormalizer::normalize($item['additional_price']) : null,
                                'notes' => $item['notes'] ?? null,
                            ];
                        }, $json);
                    }

                    $parsedColors = [];
                    $colorBlocks = array_map('trim', explode('|', $state));

                    foreach ($colorBlocks as $block) {
                        if (preg_match('/^(.*?)(?:\s*\((.*?)\))?$/', $block, $matches)) {
                            $colorName = trim($matches[1]);
                            $detailsStr = $matches[2] ?? '';

                            if (empty($colorName)) continue;

                            $interior = null;
                            $roofColor = null;
                            $stockCount = null;
                            $adj = null;
                            $notes = null;

                            if (!empty($detailsStr)) {
                                $detailParts = array_map('trim', explode(',', $detailsStr));
                                foreach ($detailParts as $part) {
                                    if (str_starts_with($part, 'Interior:')) {
                                        $interior = trim(str_replace('Interior:', '', $part));
                                    } elseif (str_starts_with($part, 'Roof:')) {
                                        $roofColor = trim(str_replace('Roof:', '', $part));
                                    } elseif (str_starts_with($part, 'Stock:')) {
                                        $stockCount = trim(str_replace('Stock:', '', $part));
                                    } elseif (str_starts_with($part, 'Price Adj:')) {
                                        $adj = trim(str_replace('Price Adj:', '', $part));
                                    } elseif (str_starts_with($part, 'Notes:')) {
                                        $notes = trim(str_replace('Notes:', '', $part));
                                        $notes = rtrim($notes, ') ');
                                    }
                                }
                            }

                            $colorHex = $colorMap[$colorName] ?? null;

                            $parsedColors[] = [
                                'color_name' => $colorName,
                                'color_code' => $colorHex,
                                'interior_color' => $interior,
                                'roof_color' => $roofColor,
                                'stock_count' => $stockCount !== null && $stockCount !== '' ? (int)$stockCount : 0,
                                'additional_price' => \App\Services\NumericValueNormalizer::normalize($adj),
                                'notes' => $notes,
                            ];
                        }
                    }
                    
                    return empty($parsedColors) ? null : $parsedColors;
                }),

            ImportColumn::make('max_selling_price')
                ->label('Max Selling Price')
                ->castStateUsing(fn (mixed $state): mixed => \App\Services\NumericValueNormalizer::normalize($state))
                ->rules(['nullable', 'numeric', 'min:0']),

            ImportColumn::make('protection_3m_price')
                ->label('3M Protection Price')
                ->castStateUsing(fn (mixed $state): mixed => \App\Services\NumericValueNormalizer::normalize($state))
                ->rules(['nullable', 'numeric', 'min:0']),

            ImportColumn::make('model_name')
                ->label('Model Name')
                ->rules(['nullable', 'string']),

            ImportColumn::make('year')
                ->label('Year')
                ->castStateUsing(fn (mixed $state): mixed => \App\Services\NumericValueNormalizer::normalize($state))
                ->rules(['nullable', 'integer']),

            ImportColumn::make('images')
                ->label('Gallery Images')
                ->guess(['images', 'gallery', 'photos', 'Gallery Images', 'صور المعرض'])
                ->castStateUsing(function (mixed $state): ?array {
                    if (blank($state)) {
                        return null;
                    }
                    if (is_array($state)) {
                        return $state;
                    }
                    $paths = array_map('trim', preg_split('/[|,]/', (string) $state));
                    return array_values(array_filter($paths));
                })
                ->rules(['nullable']),
        ];
    }

    /**
     * Resolve the record to create or update for each imported row.
     * Supports syncing by CRM ID and/or Model Sales Code even when `cars` is empty or deleted.
     */
    public function resolveRecord(): ?PriceEntry
    {
        $crmId     = \App\Services\CrmPriceSyncService::normalizeCrmId($this->data['crm_id'] ?? null);
        $salesCode = \App\Services\CrmPriceSyncService::normalizeSalesCode($this->data['model_sales_code'] ?? null);

        if ($crmId === null && $salesCode === null) {
            $this->addError('crm_id', 'يرجى توفير CRM ID أو كود البيع (Model Sales Code) لكل صف.');
            return null;
        }

        // Non-blocking lookup in `cars` (works cleanly even if `cars` is empty or records were deleted)
        $car = \App\Services\CrmPriceSyncService::findExistingCar($crmId, $salesCode);
        if ($car) {
            $this->data['car_id'] = $car->id;
        }

        // Match existing PriceEntry by CRM ID first, then Model Sales Code
        $existingEntry = \App\Services\CrmPriceSyncService::findExistingPriceEntry($crmId, $salesCode);

        // Enforce Brand Manager multi-tenancy against whichever brand is known
        $resolvedBrandId = $car?->brand_id ?? $existingEntry?->brand_id;
        if ($resolvedBrandId && auth()->user()?->isBrandManager() && ! auth()->user()?->hasAllBrandsAccess()) {
            $authorizedBrandIds = auth()->user()->brands->pluck('id');

            if (! $authorizedBrandIds->contains($resolvedBrandId)) {
                $identifier = $crmId ?? $salesCode;
                $this->addError(
                    $crmId !== null ? 'crm_id' : 'model_sales_code',
                    "غير مصرّح: السجل [{$identifier}] ينتمي إلى ماركة غير مسندة لحسابك."
                );
                return null;
            }
        }

        if ($existingEntry) {
            return $existingEntry;
        }

        $entry = new PriceEntry();
        if ($crmId !== null) {
            $entry->crm_id = $crmId;
        }
        if ($salesCode !== null) {
            $entry->model_sales_code = $salesCode;
        }

        return $entry;
    }

    /**
     * After successful row resolution, fill in computed/denormalized fields safely without requiring `cars`.
     */
    protected function beforeCreate(): void
    {
        $this->hydrateRecordRelationsSafely();
    }

    protected function beforeSave(): void
    {
        $this->hydrateRecordRelationsSafely();
    }

    protected function hydrateRecordRelationsSafely(): void
    {
        /** @var PriceEntry $record */
        $record = $this->record;

        $crmId     = \App\Services\CrmPriceSyncService::normalizeCrmId($record->crm_id ?? $this->data['crm_id'] ?? null);
        $salesCode = \App\Services\CrmPriceSyncService::normalizeSalesCode($record->model_sales_code ?? $this->data['model_sales_code'] ?? null);

        if ($crmId !== null) {
            $record->crm_id = $crmId;
        }
        if ($salesCode !== null) {
            $record->model_sales_code = $salesCode;
        }

        $car = isset($this->data['car_id'])
            ? Car::find($this->data['car_id'])
            : \App\Services\CrmPriceSyncService::findExistingCar($crmId, $salesCode);

        if ($car) {
            if (empty($record->crm_id) && filled($car->crm_id)) {
                $record->crm_id = $car->crm_id;
            }
            if (empty($record->model_sales_code) && filled($car->model_sales_code)) {
                $record->model_sales_code = $car->model_sales_code;
            }
            if (empty($record->model_name) && filled($car->model_name)) {
                $record->model_name = $car->model_name;
            }
            if (empty($record->year) && filled($car->year)) {
                $record->year = $car->year;
            }
        }

        $record->brand_id = \App\Services\CrmPriceSyncService::resolveBrandId(
            explicitBrandId: ! empty($record->brand_id) ? (int) $record->brand_id : null,
            brandName: is_string($this->data['brand'] ?? null) ? $this->data['brand'] : null,
            car: $car,
            existingEntry: $record->exists ? $record : null,
            actor: auth()->user(),
        );

        // Safely auto-link or create `Car` when full identity exists; otherwise keep `car_id = null` cleanly
        if (! $car) {
            $car = \App\Services\CrmPriceSyncService::resolveOrCreateCarSafely([
                'crm_id'           => $record->crm_id,
                'brand_id'         => $record->brand_id,
                'model_name'       => $record->model_name,
                'model_sales_code' => $record->model_sales_code,
                'year'             => $record->year,
                'official_price'   => $record->official_price,
                'execution_price'  => $record->execution_price,
                'hold_status'      => $record->hold_status,
            ]);
        }

        $record->car_id = $car?->id;

        if (empty($record->hold_status)) {
            $record->hold_status = 'NO';
        }
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $successCount = number_format($import->successful_rows);
        $body = "تمت مزامنة واستيراد {$successCount} سجل بنجاح ({$successCount} "
            . str('row')->plural($import->successful_rows)
            . ' synced).';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $failedFormatted = number_format($failedRowsCount);
            $body .= " تعذّر استيراد {$failedFormatted} صف ({$failedFormatted} failed — يرجى مراجعة ملف الأخطاء).";
        }

        return $body;
    }
}
