<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;


class Car extends Model
{
    use LogsActivity;

    public $incrementing = true;

    protected $fillable = [
        'crm_id',
        'brand_id',
        'model_name',
        'category',
        'year',
        'model_sales_code',
        'official_price',
        'execution_price',
        'crm_hold_status',
        'sync_status',
    ];

    protected function casts(): array
    {
        return [
            'official_price' => 'decimal:2',
            'execution_price' => 'decimal:2',
            'year'           => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function ($car) {
            if ($car->isDirty('crm_id') && !empty($car->crm_id)) {
                $salesCode = $car->model_sales_code ?? clone $car->sales_code ?? null;
                
                if ($salesCode) {
                    \App\Models\PriceEntry::where('model_sales_code', $salesCode)
                        ->update(['crm_id' => $car->crm_id]);
                }
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('enterprise_audit');
    }

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /**
     * The brand this car belongs to.
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * The single price entry record for this car (Single Source of Truth).
     * Symmetric with PriceEntry::car() which joins on `model_sales_code`, so
     * re-synced or car_id-null PriceEntries remain linked to their Car.
     */
    public function priceEntry(): HasOne
    {
        return $this->hasOne(PriceEntry::class, 'model_sales_code', 'model_sales_code');
    }

    /**
     * Resolves the authoritative PriceEntry for this Car even if `car_id` is null/stale
     * or if `model_sales_code` has a casing/whitespace/CRM-conflict discrepancy.
     */
    public function resolvePriceEntry(): ?PriceEntry
    {
        $entry = $this->relationLoaded('priceEntry')
            ? $this->getRelation('priceEntry')
            : $this->priceEntry()->first();

        if ($entry) {
            return $entry;
        }

        if ($this->exists && $this->id !== null) {
            $byCarId = PriceEntry::where('car_id', $this->id)->first();
            if ($byCarId) {
                return $byCarId;
            }
        }

        if (filled($this->crm_id)) {
            $byCrmId = PriceEntry::where('crm_id', trim((string) $this->crm_id))->first();
            if ($byCrmId) {
                return $byCrmId;
            }
        }

        if (filled($this->model_sales_code)) {
            $normalizedCode = mb_strtolower(trim((string) $this->model_sales_code));
            $byNormalizedCode = PriceEntry::whereRaw('LOWER(TRIM(model_sales_code)) = ?', [$normalizedCode])->first();
            if ($byNormalizedCode) {
                return $byNormalizedCode;
            }
        }

        return null;
    }
}
