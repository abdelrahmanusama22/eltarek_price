<?php

namespace App\Observers;

use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Notifications\VehiclePriceUpdatedNotification;
use App\Policies\PriceEntryPolicy;
use App\Services\VehicleReservationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class PriceEntryObserver
{
    /**
     * Pre-save snapshots keyed by spl_object_id($priceEntry) so `saved()` can
     * compare exact before/after numeric prices, offers, and hold_status.
     *
     * @var array<int, array<string, mixed>>
     */
    private static array $preSaveSnapshots = [];
    /**
     * Block creation attempts by offers-only users at the model layer.
     */
    public function creating(PriceEntry $priceEntry): void
    {
        if (auth()->check() && PriceEntryPolicy::isOffersOnlyUser(auth()->user())) {
            throw new AuthorizationException('صلاحية دورك تسمح بتعديل العروض الديناميكية فقط ولا تسمح بإضافة سجل سعر جديد.');
        }
    }

    /**
     * Block deletion attempts by offers-only users at the model layer.
     */
    public function deleting(PriceEntry $priceEntry): void
    {
        if (auth()->check() && PriceEntryPolicy::isOffersOnlyUser(auth()->user())) {
            throw new AuthorizationException('صلاحية دورك تسمح بتعديل العروض الديناميكية فقط ولا تسمح بحذف سجلات الأسعار.');
        }
    }

    /**
     * Handle the PriceEntry "saving" event.
     *
     * This is the core Pricing Engine for the system (PRD Section 3.1).
     * It fires on BOTH create AND update, covering manual web inputs AND
     * bulk Excel imports — guaranteeing zero code duplication.
     *
     * The 5% & 3M Protection Waterfall Allocation Rule:
     * ─────────────────────────────────────────────────
     *  Max Allowed Selling Price = official_price × 1.05
     *
     *  IF execution_price <= Max Allowed Selling Price:
     *      max_selling_price    = execution_price
     *      protection_3m_price  = 0
     *
     *  ELSE IF execution_price > Max Allowed Selling Price:
     *      max_selling_price    = Max Allowed Selling Price
     *      protection_3m_price  = execution_price - Max Allowed Selling Price
     */
    public function saving(PriceEntry $priceEntry): void
    {
        // Snapshot pre-save values before Eloquent syncs originals on commit
        if ($priceEntry->exists) {
            self::$preSaveSnapshots[spl_object_id($priceEntry)] = [
                'official_price'    => $priceEntry->getOriginal('official_price'),
                'execution_price'   => $priceEntry->getOriginal('execution_price'),
                'max_selling_price' => $priceEntry->getOriginal('max_selling_price'),
                'offers'            => $this->decodeOriginalOffers($priceEntry->getOriginal('offers')),
                'available_colors'  => $this->decodeOriginalOffers($priceEntry->getOriginal('available_colors')),
                'hold_status'       => $priceEntry->getOriginal('hold_status'),
            ];
        }

        // Server-side tamper protection: if the authenticated user only has offers-only
        // permission, strictly revert every non-offer attribute so only `offers` can change.
        if ($priceEntry->exists && auth()->check() && PriceEntryPolicy::isOffersOnlyUser(auth()->user())) {
            foreach (array_keys($priceEntry->getDirty()) as $attribute) {
                if (! in_array($attribute, ['offers', 'last_updated_by', 'updated_at'], true)) {
                    $priceEntry->setAttribute($attribute, $priceEntry->getOriginal($attribute));
                }
            }

            if (is_array($priceEntry->offers) && count($priceEntry->offers) > 0) {
                $priceEntry->offers = $priceEntry->normalizeOffersPayload($priceEntry->offers);
            }

            return;
        }

        // Auto-convert any gallery images to compressed WebP format
        if ($priceEntry->isDirty('images') && is_array($priceEntry->images)) {
            $priceEntry->images = \App\Services\ImageWebpConverter::convertMultiple($priceEntry->images);
        }

        // Skip automatic price-split calculation if Manual Override is enabled for this vehicle
        if (! $priceEntry->is_manual_override) {
            $officialPrice   = (float) $priceEntry->official_price;
            $executionPrice  = (float) $priceEntry->execution_price;
            $strategy        = $priceEntry->pricing_strategy ?? 'standard';

            $maxAllowedSellingPrice = ($strategy === 'all_3m')
                ? min($executionPrice, $officialPrice)
                : ($officialPrice * 1.05);

            if ($executionPrice <= $maxAllowedSellingPrice) {
                $priceEntry->max_selling_price   = $executionPrice;
                $priceEntry->protection_3m_price = 0.00;
            } else {
                $priceEntry->max_selling_price   = $maxAllowedSellingPrice;
                $priceEntry->protection_3m_price = max(0.00, $executionPrice - $maxAllowedSellingPrice);
            }
        }

        // Keep offers' `price_basis` and server-computed `calculated_price` always in sync
        if (is_array($priceEntry->offers) && count($priceEntry->offers) > 0) {
            $priceEntry->offers = $priceEntry->normalizeOffersPayload($priceEntry->offers);
        }
    }

    /**
     * Handle the PriceEntry "saved" event.
     * Fires immediately after creation or update to notify backend_eltarek
     * and dispatch Web Push notifications to subscribed Sales Portal users.
     */
    public function saved(PriceEntry $priceEntry): void
    {
        $objectId = spl_object_id($priceEntry);
        $before = self::$preSaveSnapshots[$objectId] ?? null;
        unset(self::$preSaveSnapshots[$objectId]);

        \App\Jobs\NotifyCatalogUpdateJob::dispatchSync([
            'crm_id' => $priceEntry->crm_id,
            'sales_code' => $priceEntry->model_sales_code,
            'price' => $priceEntry->max_selling_price,
            'source' => 'price_entry_updated',
        ]);

        $this->dispatchSalesWebPushIfMeaningful($priceEntry, $before);

        if ($before !== null) {
            try {
                app(VehicleReservationService::class)->noteManualStockEdit(
                    entry: $priceEntry,
                    oldColors: is_array($before['available_colors'] ?? null) ? $before['available_colors'] : [],
                    newColors: is_array($priceEntry->available_colors) ? $priceEntry->available_colors : [],
                    actor: auth()->user(),
                );
            } catch (\Throwable $e) {
                Log::warning('Failed to note manual stock edit on active vehicle reservations.', [
                    'price_entry_id' => $priceEntry->id,
                    'error'          => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Detect meaningful price / dynamic-offer / availability changes and dispatch
     * a queued WebPush notification to subscribed, approved SalesUser accounts.
     *
     * @param  array<string, mixed>|null  $before
     */
    private function dispatchSalesWebPushIfMeaningful(PriceEntry $priceEntry, ?array $before): void
    {
        try {
            $changeTypes = [];
            $bodyParts = [];

            $visibleStatuses = ['NO', 'Wishing List'];
            $currentHold = (string) ($priceEntry->hold_status ?? 'NO');
            $isCurrentlyVisible = in_array($currentHold, $visibleStatuses, true);

            if ($before === null) {
                if (! $isCurrentlyVisible) {
                    return;
                }

                $changeTypes[] = 'created';

                if ($currentHold === 'Wishing List') {
                    $bodyParts[] = 'الحالة: قائمة الانتظار (Wishing List)';
                } else {
                    if ((float) $priceEntry->execution_price > 0) {
                        $bodyParts[] = 'السعر التنفيذي: ' . number_format((float) $priceEntry->execution_price, 0) . ' ج.م';
                    } elseif ((float) $priceEntry->official_price > 0) {
                        $bodyParts[] = 'السعر الرسمي: ' . number_format((float) $priceEntry->official_price, 0) . ' ج.م';
                    }
                }

                $activeOffersCount = $this->countActiveOffers($priceEntry->offers);
                if ($activeOffersCount > 0) {
                    $bodyParts[] = "عروض مفعّلة: {$activeOffersCount}";
                }
            } else {
                $previousHold = (string) ($before['hold_status'] ?? 'NO');
                $wasVisible = in_array($previousHold, $visibleStatuses, true);

                // Ignore edits to hidden drafts that remain hidden
                if (! $wasVisible && ! $isCurrentlyVisible) {
                    return;
                }

                $oldOfficial  = (float) ($before['official_price'] ?? 0);
                $newOfficial  = (float) ($priceEntry->official_price ?? 0);
                $oldExecution = (float) ($before['execution_price'] ?? 0);
                $newExecution = (float) ($priceEntry->execution_price ?? 0);
                $oldMax       = (float) ($before['max_selling_price'] ?? 0);
                $newMax       = (float) ($priceEntry->max_selling_price ?? 0);

                $officialChanged  = abs($oldOfficial - $newOfficial) >= 0.01;
                $executionChanged = abs($oldExecution - $newExecution) >= 0.01;
                $maxChanged       = abs($oldMax - $newMax) >= 0.01;

                if ($officialChanged || $executionChanged || $maxChanged) {
                    $changeTypes[] = 'price';

                    if ($executionChanged) {
                        $bodyParts[] = 'السعر التنفيذي: ' . number_format($newExecution, 0) . ' ج.م';
                    }
                    if ($officialChanged) {
                        $bodyParts[] = 'السعر الرسمي: ' . number_format($newOfficial, 0) . ' ج.م';
                    }
                    if (! $executionChanged && ! $officialChanged && $maxChanged) {
                        $bodyParts[] = 'سعر البيع (5%): ' . number_format($newMax, 0) . ' ج.م';
                    }
                }

                $oldOffers = is_array($before['offers'] ?? null) ? $before['offers'] : [];
                $newOffers = is_array($priceEntry->offers) ? $priceEntry->offers : [];

                if ($this->offersFingerprint($oldOffers) !== $this->offersFingerprint($newOffers)) {
                    $changeTypes[] = 'offers';

                    $oldActiveCount = $this->countActiveOffers($oldOffers);
                    $newActiveCount = $this->countActiveOffers($newOffers);

                    if ($newActiveCount > $oldActiveCount) {
                        $bodyParts[] = "تمت إضافة/تفعيل عرض (العروض المفعّلة: {$newActiveCount})";
                    } elseif ($newActiveCount === 0 && $oldActiveCount > 0) {
                        $bodyParts[] = 'تم إيقاف العروض على السيارة';
                    } else {
                        $bodyParts[] = "تم تحديث العروض الديناميكية (المفعّلة: {$newActiveCount})";
                    }
                }

                if (strcasecmp(trim($previousHold), trim($currentHold)) !== 0) {
                    $changeTypes[] = 'hold_status';
                    $bodyParts[] = 'الحالة: ' . match ($currentHold) {
                        'NO'           => 'متاحة للبيع',
                        'Wishing List' => 'قائمة الانتظار (Wishing List)',
                        'YES'          => 'موقوفة مؤقتاً (Hold)',
                        'STOP'         => 'إيقاف البيع (STOP)',
                        default        => $currentHold,
                    };
                }
            }

            if (empty($changeTypes)) {
                return;
            }

            // Debounce identical rapid bursts for the same vehicle
            $fingerprint = sha1(json_encode([
                'id'     => $priceEntry->id,
                'types'  => $changeTypes,
                'parts'  => $bodyParts,
            ]));
            $debounceKey = "webpush:price_entry:{$priceEntry->id}:{$fingerprint}";
            if (! Cache::add($debounceKey, true, now()->addSeconds(15))) {
                return;
            }

            // Query approved SalesUsers who have at least one active push subscription
            $recipients = SalesUser::query()
                ->where('is_approved', true)
                ->whereHas('pushSubscriptions')
                ->get();

            if ($recipients->isEmpty()) {
                return;
            }

            $notification = VehiclePriceUpdatedNotification::forPriceEntry($priceEntry, $changeTypes, $bodyParts);
            Notification::send($recipients, $notification);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch Sales Web Push notification for PriceEntry #' . $priceEntry->id, [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function decodeOriginalOffers(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * @param  array<int, mixed>|null  $offers
     */
    private function countActiveOffers(?array $offers): int
    {
        if (! is_array($offers)) {
            return 0;
        }

        return count(array_filter($offers, static function ($offer): bool {
            if (! is_array($offer)) {
                return false;
            }
            $isActive = isset($offer['is_active']) ? (bool) $offer['is_active'] : true;
            $isPublished = array_key_exists('is_published_to_sales', $offer) ? (bool) $offer['is_published_to_sales'] : true;

            return $isActive && $isPublished;
        }));
    }

    /**
     * Canonical fingerprint of Sales-published offers so semantic changes to live offers
     * trigger notifications while staging Draft/unpublished offers does not alert Sales Reps.
     *
     * @param  array<int, mixed>  $offers
     */
    private function offersFingerprint(array $offers): string
    {
        $normalized = [];
        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }
            $isPublished = array_key_exists('is_published_to_sales', $offer) ? (bool) $offer['is_published_to_sales'] : true;
            if (! $isPublished) {
                continue;
            }
            $normalized[] = [
                'id'          => (string) ($offer['id'] ?? ''),
                'title'       => (string) ($offer['title'] ?? ''),
                'price_basis' => PriceEntry::normalizeOfferPriceBasis($offer['price_basis'] ?? $offer['base_price_type'] ?? null),
                'offer_type'  => (string) ($offer['offer_type'] ?? 'fixed'),
                'value'       => round((float) ($offer['value'] ?? 0), 4),
                'is_active'   => isset($offer['is_active']) ? (bool) $offer['is_active'] : true,
                'note'        => trim((string) ($offer['note'] ?? '')),
            ];
        }

        return sha1(json_encode($normalized));
    }

    /**
     * Handle the PriceEntry "deleted" event.
     */
    public function deleted(PriceEntry $priceEntry): void
    {
        \App\Jobs\NotifyCatalogUpdateJob::dispatchSync([
            'crm_id' => $priceEntry->crm_id,
            'sales_code' => $priceEntry->model_sales_code,
            'source' => 'price_entry_deleted',
        ]);
    }
}
