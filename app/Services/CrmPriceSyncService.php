<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Car-independent CRM Pricing Sync & Resolution Service.
 *
 * Guarantees that incoming CRM pricing records (matched by `crm_id` and/or `model_sales_code`)
 * are reliably persisted into `price_entries` even when the `cars` table is empty or matching
 * `Car` rows have been deleted.
 */
class CrmPriceSyncService
{
    public const VALID_HOLD_STATUSES = ['NO', 'YES', 'Wishing List', 'STOP'];

    /**
     * Normalize raw CRM ID values (treats blank or placeholder "new" as null).
     */
    public static function normalizeCrmId(mixed $raw): ?string
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '' || strtolower($trimmed) === 'new') {
            return null;
        }

        return $trimmed;
    }

    /**
     * Normalize raw model_sales_code values.
     */
    public static function normalizeSalesCode(mixed $raw): ?string
    {
        $trimmed = trim((string) ($raw ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Find an existing Car by `crm_id` first, then `model_sales_code` (non-blocking).
     */
    public static function findExistingCar(?string $crmId, ?string $salesCode): ?Car
    {
        if ($crmId !== null) {
            $byCrm = Car::where('crm_id', $crmId)->first();
            if ($byCrm) {
                return $byCrm;
            }
        }

        if ($salesCode !== null) {
            return Car::where('model_sales_code', $salesCode)->first();
        }

        return null;
    }

    /**
     * Find an existing PriceEntry by `crm_id` first, then `model_sales_code`.
     * Works reliably even when `cars` is empty or `car_id` is null.
     */
    public static function findExistingPriceEntry(?string $crmId, ?string $salesCode): ?PriceEntry
    {
        if ($crmId !== null) {
            $byCrm = PriceEntry::where('crm_id', $crmId)->first();
            if ($byCrm) {
                return $byCrm;
            }
        }

        if ($salesCode !== null) {
            return PriceEntry::where('model_sales_code', $salesCode)->first();
        }

        return null;
    }

    /**
     * Resolve or safely create a Brand ID so `price_entries.brand_id` FK never fails.
     */
    public static function resolveBrandId(
        ?int $explicitBrandId = null,
        ?string $brandName = null,
        ?Car $car = null,
        ?PriceEntry $existingEntry = null,
        ?User $actor = null,
    ): int {
        if ($explicitBrandId && Brand::whereKey($explicitBrandId)->exists()) {
            return $explicitBrandId;
        }

        $cleanName = trim((string) ($brandName ?? ''));
        if ($cleanName !== '') {
            $existingBrand = Brand::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($cleanName)])->first();
            if ($existingBrand) {
                return $existingBrand->id;
            }

            return Brand::firstOrCreate(['name' => $cleanName])->id;
        }

        if ($car && $car->brand_id && Brand::whereKey($car->brand_id)->exists()) {
            return (int) $car->brand_id;
        }

        if ($existingEntry && $existingEntry->brand_id && Brand::whereKey($existingEntry->brand_id)->exists()) {
            return (int) $existingEntry->brand_id;
        }

        $actorBrandId = $actor?->brands()->value('brands.id');
        if ($actorBrandId) {
            return (int) $actorBrandId;
        }

        $firstBrandId = Brand::query()->value('id');
        if ($firstBrandId) {
            return (int) $firstBrandId;
        }

        return Brand::firstOrCreate(['name' => 'Unassigned'])->id;
    }

    /**
     * Safely resolve or create a `Car` row when identity fields are available, without EVER
     * throwing a unique/NOT NULL exception that would block saving the `PriceEntry`.
     *
     * Returns null if required `cars` identity fields (`model_sales_code`, `model_name`, `brand_id`)
     * are not available — `price_entries.car_id` is nullable and persists cleanly without a `Car`.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function resolveOrCreateCarSafely(array $attributes): ?Car
    {
        $crmId     = self::normalizeCrmId($attributes['crm_id'] ?? null);
        $salesCode = self::normalizeSalesCode($attributes['model_sales_code'] ?? null);
        $modelName = trim((string) ($attributes['model_name'] ?? ''));
        $brandId   = isset($attributes['brand_id']) ? (int) $attributes['brand_id'] : null;

        // 1. Reuse existing Car if found by crm_id or model_sales_code
        $existingCar = self::findExistingCar($crmId, $salesCode);
        if ($existingCar) {
            // Backfill missing crm_id onto existing Car only if it won't violate unique constraint
            if ($crmId !== null && empty($existingCar->crm_id) && ! Car::where('crm_id', $crmId)->exists()) {
                try {
                    $existingCar->updateQuietly(['crm_id' => $crmId]);
                } catch (QueryException $e) {
                    Log::warning('Skipped crm_id backfill on existing Car due to constraint', [
                        'car_id' => $existingCar->id,
                        'crm_id' => $crmId,
                        'error'  => $e->getMessage(),
                    ]);
                }
            }

            return $existingCar;
        }

        // 2. If `cars` doesn't have a match, create one ONLY when we have valid identity fields
        if ($salesCode === null || $modelName === '' || ! $brandId) {
            return null;
        }

        $year = isset($attributes['year']) && is_numeric($attributes['year']) && (int) $attributes['year'] >= 1900
            ? (int) $attributes['year']
            : (int) now()->year;

        $holdStatus = in_array($attributes['hold_status'] ?? 'NO', self::VALID_HOLD_STATUSES, true)
            ? $attributes['hold_status']
            : 'NO';

        try {
            return Car::create([
                'crm_id'           => $crmId,
                'brand_id'         => $brandId,
                'model_name'       => $modelName,
                'model_sales_code' => $salesCode,
                'year'             => $year,
                'official_price'   => (float) ($attributes['official_price'] ?? 0),
                'execution_price'  => (float) ($attributes['execution_price'] ?? 0),
                'crm_hold_status'  => $holdStatus,
            ]);
        } catch (QueryException $e) {
            // Race condition or unique constraint fallback — re-fetch without blocking PriceEntry persistence
            Log::warning('Could not auto-create Car during CRM sync; keeping PriceEntry independent', [
                'crm_id'           => $crmId,
                'model_sales_code' => $salesCode,
                'error'            => $e->getMessage(),
            ]);

            return self::findExistingCar($crmId, $salesCode);
        }
    }

    /**
     * Sync/upsert a single incoming CRM payload into `price_entries` (and safely link/create `Car` if possible).
     * Never fails or drops the record just because `cars` is empty or the `Car` row was deleted.
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: 'created'|'updated'|'skipped', entry: ?PriceEntry, car_linked: bool, error: ?string}
     */
    public static function syncRow(array $payload, ?User $actor = null, bool $autoCreateCar = true): array
    {
        $crmId     = self::normalizeCrmId($payload['crm_id'] ?? null);
        $salesCode = self::normalizeSalesCode($payload['model_sales_code'] ?? null);

        if ($crmId === null && $salesCode === null) {
            return [
                'status'     => 'skipped',
                'entry'      => null,
                'car_linked' => false,
                'error'      => 'Either CRM ID or Model Sales Code is required.',
            ];
        }

        $existingEntry = self::findExistingPriceEntry($crmId, $salesCode);
        $existingCar   = self::findExistingCar($crmId, $salesCode);

        $brandId = self::resolveBrandId(
            explicitBrandId: isset($payload['brand_id']) && is_numeric($payload['brand_id']) ? (int) $payload['brand_id'] : null,
            brandName: $payload['brand_name'] ?? $payload['brand'] ?? null,
            car: $existingCar,
            existingEntry: $existingEntry,
            actor: $actor,
        );

        // Enforce Brand Manager multi-tenancy if an actor is provided
        if ($actor && method_exists($actor, 'isBrandManager') && $actor->isBrandManager() && ! (method_exists($actor, 'hasAllBrandsAccess') && $actor->hasAllBrandsAccess())) {
            $authorizedBrandIds = $actor->brands()->pluck('brands.id');
            if (! $authorizedBrandIds->contains($brandId)) {
                return [
                    'status'     => 'skipped',
                    'entry'      => null,
                    'car_linked' => false,
                    'error'      => "Unauthorized: Record [{$crmId} / {$salesCode}] belongs to a brand you are not authorized to manage.",
                ];
            }
        }

        $isNew = $existingEntry === null;
        $entry = $existingEntry ?? new PriceEntry();

        // Populate identity fields (preserving existing values when incoming payload omits them)
        if ($crmId !== null) {
            $entry->crm_id = $crmId;
        }
        if ($salesCode !== null) {
            $entry->model_sales_code = $salesCode;
        } elseif (empty($entry->model_sales_code) && $existingCar?->model_sales_code) {
            $entry->model_sales_code = $existingCar->model_sales_code;
        }

        $entry->brand_id = $brandId;

        if (array_key_exists('model_name', $payload) && filled($payload['model_name'])) {
            $entry->model_name = trim((string) $payload['model_name']);
        } elseif (empty($entry->model_name) && $existingCar?->model_name) {
            $entry->model_name = $existingCar->model_name;
        }

        if (array_key_exists('year', $payload) && is_numeric($payload['year'])) {
            $entry->year = (int) $payload['year'];
        } elseif (empty($entry->year) && $existingCar?->year) {
            $entry->year = (int) $existingCar->year;
        }

        // Pricing & status fields
        if (array_key_exists('official_price', $payload) && $payload['official_price'] !== null && $payload['official_price'] !== '') {
            $entry->official_price = (float) NumericValueNormalizer::normalize($payload['official_price']);
        } elseif ($isNew) {
            $entry->official_price = 0.00;
        }

        if (array_key_exists('execution_price', $payload) && $payload['execution_price'] !== null && $payload['execution_price'] !== '') {
            $entry->execution_price = (float) NumericValueNormalizer::normalize($payload['execution_price']);
        } elseif ($isNew) {
            $entry->execution_price = (float) ($entry->official_price ?? 0.00);
        }

        if (array_key_exists('hold_status', $payload) || array_key_exists('crm_hold_status', $payload)) {
            $rawHold = trim((string) ($payload['hold_status'] ?? $payload['crm_hold_status'] ?? ''));
            if (in_array($rawHold, self::VALID_HOLD_STATUSES, true)) {
                $entry->hold_status = $rawHold;
            }
        } elseif ($isNew && empty($entry->hold_status)) {
            $entry->hold_status = 'NO';
        }

        if (array_key_exists('is_manual_override', $payload)) {
            $entry->is_manual_override = (bool) $payload['is_manual_override'];
        }
        if (array_key_exists('max_selling_price', $payload) && $payload['max_selling_price'] !== null && $payload['max_selling_price'] !== '') {
            $entry->max_selling_price = (float) NumericValueNormalizer::normalize($payload['max_selling_price']);
        }
        if (array_key_exists('protection_3m_price', $payload) && $payload['protection_3m_price'] !== null && $payload['protection_3m_price'] !== '') {
            $entry->protection_3m_price = (float) NumericValueNormalizer::normalize($payload['protection_3m_price']);
        }
        if (array_key_exists('additional_info', $payload)) {
            $entry->additional_info = $payload['additional_info'];
        }
        if (array_key_exists('available_colors', $payload) && is_array($payload['available_colors'])) {
            $entry->available_colors = $payload['available_colors'];
        }

        // Safely resolve or create linked Car (never blocks PriceEntry save if Car is missing/deleted)
        $linkedCar = $existingCar;
        if (! $linkedCar && $autoCreateCar) {
            $linkedCar = self::resolveOrCreateCarSafely([
                'crm_id'           => $entry->crm_id,
                'brand_id'         => $entry->brand_id,
                'model_name'       => $entry->model_name,
                'model_sales_code' => $entry->model_sales_code,
                'year'             => $entry->year,
                'official_price'   => $entry->official_price,
                'execution_price'  => $entry->execution_price,
                'hold_status'      => $entry->hold_status,
            ]);
        }

        $entry->car_id = $linkedCar?->id;

        if ($actor) {
            $entry->last_updated_by = $actor->id;
        }

        $entry->save();

        return [
            'status'     => $isNew ? 'created' : 'updated',
            'entry'      => $entry,
            'car_linked' => $linkedCar !== null,
            'error'      => null,
        ];
    }

    /**
     * Batch-sync an array of incoming CRM records and return clear summary metrics.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{created: int, updated: int, skipped: int, cars_linked: int, errors: array<int, string>, summary: string}
     */
    public static function syncBatch(array $rows, ?User $actor = null, bool $autoCreateCar = true): array
    {
        $created    = 0;
        $updated    = 0;
        $skipped    = 0;
        $carsLinked = 0;
        $errors     = [];

        foreach ($rows as $index => $row) {
            $res = self::syncRow($row, $actor, $autoCreateCar);

            if ($res['status'] === 'created') {
                $created++;
            } elseif ($res['status'] === 'updated') {
                $updated++;
            } else {
                $skipped++;
                if ($res['error']) {
                    $errors[] = 'Row ' . ($index + 1) . ': ' . $res['error'];
                }
            }

            if ($res['car_linked']) {
                $carsLinked++;
            }
        }

        $totalSynced = $created + $updated;
        $summary = "تمت مزامنة {$totalSynced} سجل بنجاح (جديد: {$created}، محدّث: {$updated}"
            . ($skipped > 0 ? "، متخطّى: {$skipped}" : '')
            . ').';

        return [
            'created'     => $created,
            'updated'     => $updated,
            'skipped'     => $skipped,
            'cars_linked' => $carsLinked,
            'errors'      => $errors,
            'summary'     => $summary,
        ];
    }
}
