<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Activitylog\Models\Concerns\LogsActivity;


class PriceEntry extends Model
{
    use LogsActivity;

    public const OFFER_BASIS_EXECUTION = 'execution';
    public const OFFER_BASIS_OFFICIAL  = 'official';

    public const OFFER_PRICE_BASIS_OPTIONS = [
        self::OFFER_BASIS_EXECUTION => 'السعر التنفيذي (Execution Price)',
        self::OFFER_BASIS_OFFICIAL  => 'السعر الرسمي (Official Price)',
    ];

    protected $fillable = [
        'car_id',
        'crm_id',
        'brand_id',
        'official_price',
        'execution_price',
        'pricing_strategy',
        'max_selling_price',
        'protection_3m_price',
        'ignored_crm_updates',
        'model_name',
        'model_sales_code',
        'year',
        'offers',
        'hold_status',
        'additional_info',
        'available_colors',
        'warranty_info',
        'brochure_pdf',
        'images',
        'last_updated_by',
        'is_manual_override',
    ];

    protected function casts(): array
    {
        return [
            'is_manual_override'  => 'boolean',
            // JSON offers column is auto-cast to/from PHP array
            'offers'              => 'array',
            'available_colors'    => 'array',
            'ignored_crm_updates' => 'array',
            'images'              => 'array',
            'year'                => 'integer',
            'official_price'      => 'decimal:2',
            'execution_price'     => 'decimal:2',
            'max_selling_price'   => 'decimal:2',
            'protection_3m_price' => 'decimal:2',
        ];
    }

    protected static function booted()
    {
        static::creating(function ($entry) {
            if (empty($entry->crm_id) && !empty($entry->model_sales_code)) {
                $car = \App\Models\Car::where('model_sales_code', $entry->model_sales_code)->first();
                if ($car && !empty($car->crm_id)) {
                    $entry->crm_id = $car->crm_id;
                }
            }
        });

        static::updating(function ($priceEntry) {
            // Check if it already has a CRM ID and user is NOT super_admin
            $hasCrmId = !empty($priceEntry->getOriginal('crm_id'));
            $isNotSuperAdmin = auth()->check() && !auth()->user()->hasRole('super_admin');

            if ($hasCrmId && $isNotSuperAdmin) {
                // Fields to lock/ignore changes for
                $protectedFields = ['brand_id', 'model_name', 'model_sales_code', 'year', 'crm_id'];

                foreach ($protectedFields as $field) {
                    if ($priceEntry->isDirty($field)) {
                        // Silently revert the change (ignore it)
                        $priceEntry->{$field} = $priceEntry->getOriginal($field);
                    }
                }
            }

            if (auth()->check()) {
                $priceEntry->last_updated_by = auth()->id();
            }
        });
    }

    /**
     * Applies the exact Admin scoping rules for PriceEntry records:
     * - `super_admin`: unrestricted
     * - Users with `all_brands`: all brands, excluding `STOP`
     * - Scoped users: only `brands` assigned via `brand_user`, excluding `STOP`
     * - Unauthenticated or zero assigned brands: empty set
     */
    public function scopeVisibleToAdmin(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('0 = 1');
        }

        if ($user->hasRole('super_admin')) {
            return $query;
        }

        if (! (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())) {
            $assignedBrandIds = $user->accessibleBrandIds();

            if (! empty($assignedBrandIds)) {
                $query->whereIn($query->qualifyColumn('brand_id'), $assignedBrandIds);
            } else {
                return $query->whereRaw('0 = 1');
            }
        }

        return $query->where($query->qualifyColumn('hold_status'), '!=', 'STOP');
    }

    // -------------------------------------------------------------------------
    // Spatie Activitylog Configuration (PRD Section 6.1)
    // Tracks all mutations, stores old vs. new values for causer/subject audit.
    // -------------------------------------------------------------------------

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()                   // Log ALL attributes, not just fillable
            ->logOnlyDirty()             // Only emit a log entry when something actually changed
            ->dontLogEmptyChanges()      // Skip if the dirty set is empty after comparison
            ->useLogName('enterprise_audit');
    }

    /**
     * Spatie Activitylog v5 hook (this was `tapActivity()` in v4).
     *
     * Stamps the immutable business keys onto every activity's `properties`,
     * so the history stays linked to the vehicle even if this row is hard-deleted
     * and re-created (new auto-increment id) by an Excel re-upload.
     */
    public function beforeActivityLogged(\Spatie\Activitylog\Models\Activity $activity, string $event): void
    {
        $activity->properties = collect($activity->properties ?? [])->merge(array_filter([
            'model_sales_code' => $this->model_sales_code,
            'crm_id'           => $this->crm_id,
        ], fn ($v) => $v !== null && $v !== ''));
    }


    // -------------------------------------------------------------------------
    // Business Logic Accessor: Computed Total Price for Sales Portal
    // Formula: max_selling_price + protection_3m_price  (PRD Section 5.2)
    // -------------------------------------------------------------------------

    /**
     * Returns the final total price displayed to Sales Representatives.
     */
    public function getTotalPriceAttribute(): float
    {
        return (float) $this->max_selling_price + (float) $this->protection_3m_price;
    }

    // -------------------------------------------------------------------------
    // Offer Price Calculation Helpers (Single Source of Truth)
    // -------------------------------------------------------------------------

    /**
     * Normalizes an offer's price_basis value for consistent calculation and backward compatibility.
     */
    public static function normalizeOfferPriceBasis(?string $basis): string
    {
        $normalized = strtolower(trim((string) $basis));

        return match ($normalized) {
            'official', 'official_price'     => self::OFFER_BASIS_OFFICIAL,
            'max_selling_price'              => 'max_selling_price',
            'execution', 'execution_price', '' => self::OFFER_BASIS_EXECUTION,
            default                          => self::OFFER_BASIS_EXECUTION,
        };
    }

    /**
     * Human-friendly label for an offer's price basis.
     */
    public static function offerPriceBasisLabel(?string $basis): string
    {
        return match (self::normalizeOfferPriceBasis($basis)) {
            self::OFFER_BASIS_OFFICIAL => 'السعر الرسمي (Official)',
            'max_selling_price'        => 'سعر التجزئة 5% (Retail 5%)',
            default                    => 'السعر التنفيذي (Execution)',
        };
    }

    /**
     * Short Arabic label for compact Sales Portal badges.
     */
    public static function offerPriceBasisShortLabel(?string $basis): string
    {
        return match (self::normalizeOfferPriceBasis($basis)) {
            self::OFFER_BASIS_OFFICIAL => 'على السعر الرسمي',
            'max_selling_price'        => 'على سعر الـ 5%',
            default                    => 'على السعر التنفيذي',
        };
    }

    /**
     * Pure calculation helper usable by both Filament form reactive closures and server-side models/views.
     *
     * @param  array<string, mixed>  $offer
     * @return array{price_basis: string, base_price: float, final_price: float, label: string}
     */
    public static function computeOfferPrice(
        float $officialPrice,
        float $executionPrice,
        array $offer,
        ?float $maxSellingPrice = null,
    ): array {
        $basis = self::normalizeOfferPriceBasis($offer['price_basis'] ?? $offer['base_price_type'] ?? null);

        $basePrice = match ($basis) {
            self::OFFER_BASIS_OFFICIAL => $officialPrice,
            'max_selling_price'        => ($maxSellingPrice !== null && $maxSellingPrice > 0) ? $maxSellingPrice : $executionPrice,
            default                    => $executionPrice,
        };

        $offerType = strtolower((string) ($offer['offer_type'] ?? 'fixed'));
        $value     = (float) ($offer['value'] ?? $offer['price'] ?? 0);

        $finalPrice = $offerType === 'percentage'
            ? $basePrice + ($basePrice * ($value / 100))
            : $basePrice + $value;

        return [
            'price_basis' => $basis,
            'base_price'  => round($basePrice, 2),
            'final_price' => round($finalPrice, 2),
            'label'       => self::offerPriceBasisLabel($basis),
        ];
    }

    /**
     * Resolves the baseline price (Official, Execution, or Max Selling) for an offer on this entry.
     *
     * @param  array<string, mixed>  $offer
     */
    public function resolveOfferBasePrice(array $offer): float
    {
        return self::computeOfferPrice(
            officialPrice: (float) ($this->official_price ?? 0),
            executionPrice: (float) ($this->execution_price ?? 0),
            offer: $offer,
            maxSellingPrice: $this->max_selling_price !== null ? (float) $this->max_selling_price : null,
        )['base_price'];
    }

    /**
     * Computes the final offer price for a single offer item on this PriceEntry.
     *
     * @param  array<string, mixed>  $offer
     */
    public function calculateOfferPrice(array $offer): float
    {
        return self::computeOfferPrice(
            officialPrice: (float) ($this->official_price ?? 0),
            executionPrice: (float) ($this->execution_price ?? 0),
            offer: $offer,
            maxSellingPrice: $this->max_selling_price !== null ? (float) $this->max_selling_price : null,
        )['final_price'];
    }

    /**
     * Normalizes an array of offer payloads, ensuring each item carries an explicit
     * `price_basis`, `is_published_to_sales`, and server-computed `calculated_price`.
     *
     * @param  array<int, array<string, mixed>>  $offers
     * @return array<int, array<string, mixed>>
     */
    public function normalizeOffersPayload(array $offers): array
    {
        $official   = (float) ($this->official_price ?? 0);
        $execution  = (float) ($this->execution_price ?? 0);
        $maxSelling = $this->max_selling_price !== null ? (float) $this->max_selling_price : null;

        return array_values(array_map(function ($offer) use ($official, $execution, $maxSelling) {
            if (! is_array($offer)) {
                return $offer;
            }

            $computed = self::computeOfferPrice($official, $execution, $offer, $maxSelling);
            $offer['price_basis']           = $computed['price_basis'];
            $offer['calculated_price']      = $computed['final_price'];
            $offer['is_published_to_sales'] = array_key_exists('is_published_to_sales', $offer)
                ? (bool) $offer['is_published_to_sales']
                : true;

            return $offer;
        }, $offers));
    }

    /**
     * Fetches lookup sets of unpublished/inactive OfferTemplates and BulkOffers plus the global
     * Sales Portal `show_special_offers` flag in 2 lightweight queries (zero N+1).
     *
     * @return array{
     *   show_special_offers: bool,
     *   template_ids: array<int, int>,
     *   template_slugs: array<int, string>,
     *   bulk_ids: array<int, int>,
     *   bulk_slugs: array<int, string>
     * }
     */
    public static function unpublishedOfferLookup(): array
    {
        $portalSettings = SystemSetting::getSalesPortalSettings();
        $showSpecialOffers = self::toStrictBoolean($portalSettings['show_special_offers'] ?? true, true);

        $hiddenTemplates = OfferTemplate::query()
            ->where(function (Builder $q): void {
                $q->where('is_published_to_sales', false)
                    ->orWhere('is_active', false);
            })
            ->get(['id', 'slug']);

        $hiddenBulkOffers = BulkOffer::query()
            ->where(function (Builder $q): void {
                $q->where('is_published_to_sales', false)
                    ->orWhere('is_active', false);
            })
            ->get(['id', 'offer_id']);

        return [
            'show_special_offers' => $showSpecialOffers,
            'template_ids'        => $hiddenTemplates->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'template_slugs'      => $hiddenTemplates->pluck('slug')
                ->filter()
                ->map(fn ($s): string => mb_strtolower(trim((string) $s)))
                ->filter(fn (string $s): bool => $s !== '')
                ->values()
                ->all(),
            'bulk_ids'            => $hiddenBulkOffers->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'bulk_slugs'          => $hiddenBulkOffers->pluck('offer_id')
                ->filter()
                ->map(fn ($s): string => mb_strtolower(trim((string) $s)))
                ->filter(fn (string $s): bool => $s !== '')
                ->values()
                ->all(),
        ];
    }

    /**
     * Parses boolean-like values strictly so string `"false"` / `"0"` never evaluate as true.
     */
    private static function toStrictBoolean(mixed $value, bool $default = true): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed ?? $default;
    }

    /**
     * Returns only offers that are BOTH active AND published to the Sales Portal
     * (respecting global `show_special_offers`, per-offer drafts, unpublished/inactive OfferTemplates,
     * and unpublished/inactive BulkOffers).
     *
     * @param  array{
     *   show_special_offers?: bool,
     *   template_ids?: array<int, int>,
     *   template_slugs?: array<int, string>,
     *   bulk_ids?: array<int, int>,
     *   bulk_slugs?: array<int, string>
     * }|null  $unpublishedLookup
     * @return array<int, array<string, mixed>>
     */
    public function salesVisibleOffers(?array $unpublishedLookup = null): array
    {
        $rawOffers = is_array($this->offers) ? $this->offers : [];
        if (empty($rawOffers)) {
            return [];
        }

        $lookup = $unpublishedLookup ?? self::unpublishedOfferLookup();
        if (array_key_exists('show_special_offers', $lookup) && ! self::toStrictBoolean($lookup['show_special_offers'], true)) {
            return [];
        }

        $hiddenTemplateIds = $lookup['template_ids'] ?? [];
        $hiddenTemplateSlugs = $lookup['template_slugs'] ?? [];
        $hiddenBulkIds = $lookup['bulk_ids'] ?? [];
        $hiddenBulkSlugs = $lookup['bulk_slugs'] ?? [];

        $visible = [];

        foreach ($rawOffers as $index => $offer) {
            if (! is_array($offer)) {
                continue;
            }

            $isActive = array_key_exists('is_active', $offer)
                ? self::toStrictBoolean($offer['is_active'], false)
                : true;
            if (! $isActive) {
                continue;
            }

            $isPublished = array_key_exists('is_published_to_sales', $offer)
                ? self::toStrictBoolean($offer['is_published_to_sales'], false)
                : true;
            if (! $isPublished) {
                continue;
            }

            if (filled($offer['offer_template_id'] ?? null) && in_array((int) $offer['offer_template_id'], $hiddenTemplateIds, true)) {
                continue;
            }

            if (filled($offer['bulk_offer_id'] ?? null) && in_array((int) $offer['bulk_offer_id'], $hiddenBulkIds, true)) {
                continue;
            }

            $offerSlug = mb_strtolower(trim((string) ($offer['id'] ?? '')));
            if ($offerSlug !== '') {
                if (in_array($offerSlug, $hiddenTemplateSlugs, true) || in_array($offerSlug, $hiddenBulkSlugs, true)) {
                    continue;
                }
            } else {
                $offer['id'] = 'offer_' . $index;
            }

            $visible[] = $offer;
        }

        return $visible;
    }

    /**
     * Whether this entry has at least one active, published Sales-visible offer.
     * Uses a precomputed attribute when batch-set by controllers/Livewire, or computes on demand.
     */
    public function getHasSalesOffersAttribute(): bool
    {
        if (array_key_exists('has_sales_offers', $this->attributes)) {
            return (bool) $this->attributes['has_sales_offers'];
        }

        return count($this->salesVisibleOffers()) > 0;
    }

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /**
     * The car this price entry belongs to.
     */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'model_sales_code', 'model_sales_code');
    }

    /**
     * The brand this price entry belongs to (denormalized for scoping performance).
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * The user who last updated this price entry.
     */
    public function lastUpdater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_updated_by');
    }

    /**
     * Compare this PriceEntry with a Car model and return an array of normalized mismatches.
     * Prevents false positives from type casting, trailing spaces, or minor decimal differences.
     */
    public function getConflictsWithCar($car): array
    {
        if (!$car) return [];
        
        $columnMap = [
            'official_price'   => 'official_price',
            'model_name'       => 'model_name',
            'model_sales_code' => 'model_sales_code',
            'year'             => 'year',
            'brand_id'         => 'brand_id',
            'crm_hold_status'  => 'hold_status',
        ];
        
        $ignored = $this->ignored_crm_updates ?? [];
        $mismatches = [];

        foreach ($columnMap as $crmField => $priceField) {
            $carVal = $car->$crmField;
            $entryVal = $this->$priceField;
            $ignoredVal = $ignored[$priceField] ?? null;

            // 1. Normalize Prices (Float comparison)
            if ($priceField === 'official_price') {
                $carVal = round((float)($carVal ?: 0), 2);
                $entryVal = round((float)($entryVal ?: 0), 2);
                if ($ignoredVal !== null) {
                    $ignoredVal = round((float)($ignoredVal ?: 0), 2);
                }
            } 
            // 2. Normalize Strings (Trim, Lowercase)
            elseif (in_array($priceField, ['model_name', 'model_sales_code', 'hold_status'])) {
                $carVal = trim(strtolower((string)$carVal));
                $entryVal = trim(strtolower((string)$entryVal));
                if ($ignoredVal !== null) {
                    $ignoredVal = trim(strtolower((string)$ignoredVal));
                }
            }
            // 3. Normalize Integers/Relations
            else {
                $carVal = (int)($carVal ?: 0);
                $entryVal = (int)($entryVal ?: 0);
                if ($ignoredVal !== null) {
                    $ignoredVal = (int)($ignoredVal ?: 0);
                }
            }

            // If they don't match, and the car's current value isn't explicitly ignored
            if ($carVal !== $entryVal && $ignoredVal !== $carVal) {
                $mismatches[$priceField] = [
                    'car_value' => $carVal,
                    'entry_value' => $entryVal,
                    'original_car_value' => $car->$crmField,
                    'original_entry_value' => $this->$priceField,
                ];
            }
        }
        
        return $mismatches;
    }

    /**
     * Whether this PriceEntry currently has any unresolved CRM conflicts with its linked Car.
     */
    public function getHasConflictAttribute(): bool
    {
        return count($this->getConflictsWithCar($this->car)) > 0;
    }

    /**
     * Human-readable summary of fields conflicting with the linked Car.
     */
    public function getConflictSummaryAttribute(): string
    {
        $conflicts = $this->getConflictsWithCar($this->car);
        if (empty($conflicts)) {
            return '';
        }

        return collect(array_keys($conflicts))
            ->map(fn (string $field): string => ucwords(str_replace('_', ' ', $field)))
            ->implode(', ');
    }

    /**
     * Resolves the Sales Portal detail URL cleanly whether a linked Car exists or not.
     */
    public function getSalesPortalUrlAttribute(): string
    {
        if ($this->car) {
            return route('sales.price', $this->car);
        }

        return route('sales.price-entry', $this);
    }

    /**
     * Returns an array of public URLs for all gallery images.
     */
    public function getGalleryUrlsAttribute(): array
    {
        if (empty($this->images) || !is_array($this->images)) {
            return [];
        }

        return array_values(array_map(function ($path) {
            return \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        }, $this->images));
    }
}
