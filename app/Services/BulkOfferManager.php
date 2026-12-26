<?php

namespace App\Services;

use App\Models\BulkOffer;
use App\Models\PriceEntry;
use App\Models\User;
use Illuminate\Support\Collection;

class BulkOfferManager
{
    /**
     * Tracks BulkOffer IDs already reverted in the current request so explicit
     * Filament actions calling revert() before delete() do not scan twice.
     *
     * @var array<int, true>
     */
    private static array $revertedInRequest = [];

    /**
     * Determines whether a single offer item inside PriceEntry::$offers belongs
     * to the given BulkOffer without falsely matching unrelated/manual offers.
     *
     * @param  array<string, mixed>  $offer
     */
    public static function offerMatchesBulkOffer(array $offer, BulkOffer $bulkOffer): bool
    {
        // 1. Primary exact match via tracked bulk_offer_id
        if (array_key_exists('bulk_offer_id', $offer) && $offer['bulk_offer_id'] !== null && $offer['bulk_offer_id'] !== '') {
            return (int) $offer['bulk_offer_id'] === (int) $bulkOffer->id;
        }

        // 2. Legacy fallback for offers applied before bulk_offer_id existed:
        //    match strictly by exact offer slug (`id === $bulkOffer->offer_id`)
        if (
            filled($bulkOffer->offer_id)
            && isset($offer['id'])
            && (string) $offer['id'] === (string) $bulkOffer->offer_id
        ) {
            return true;
        }

        return false;
    }

    /**
     * Builds the standardized offer item payload stamped with bulk-offer origin metadata.
     *
     * @return array<string, mixed>
     */
    public static function buildOfferPayload(BulkOffer $bulkOffer): array
    {
        $offerType = in_array($bulkOffer->offer_type, ['amount', 'fixed'], true) ? 'fixed' : 'percentage';

        return [
            'id'                    => $bulkOffer->offer_id,
            'bulk_offer_id'         => $bulkOffer->id,
            'source'                => 'bulk_offer',
            'title'                 => $bulkOffer->title,
            'offer_type'            => $offerType,
            'value'                 => (float) $bulkOffer->value,
            'price_basis'           => PriceEntry::normalizeOfferPriceBasis($bulkOffer->price_basis),
            'is_active'             => (bool) $bulkOffer->is_active,
            'is_published_to_sales' => $bulkOffer->is_published_to_sales === null ? true : (bool) $bulkOffer->is_published_to_sales,
            'note'                  => $bulkOffer->note,
        ];
    }

    /**
     * Finds every PriceEntry in the database currently carrying this BulkOffer.
     * Scans non-empty `offers` reliably across both MySQL and SQLite (unaffected by
     * JSON Unicode escaping or title edits).
     *
     * @return Collection<int, PriceEntry>
     */
    public static function findBoundEntries(BulkOffer $bulkOffer): Collection
    {
        $matched = collect();

        PriceEntry::query()
            ->whereNotNull('offers')
            ->where('offers', '!=', '[]')
            ->chunkById(200, function (Collection $entries) use ($bulkOffer, &$matched): void {
                foreach ($entries as $entry) {
                    $offers = is_array($entry->offers) ? $entry->offers : [];
                    foreach ($offers as $offer) {
                        if (is_array($offer) && static::offerMatchesBulkOffer($offer, $bulkOffer)) {
                            $matched->push($entry);
                            break;
                        }
                    }
                }
            });

        return $matched;
    }

    /**
     * Applies a BulkOffer to all vehicles matched by its target scope and exclusion rules.
     */
    public static function apply(BulkOffer $bulkOffer): int
    {
        set_time_limit(0);

        $offerPayload = static::buildOfferPayload($bulkOffer);
        $entries = $bulkOffer->getTargetQuery()->get();
        $count = 0;

        foreach ($entries as $entry) {
            $offers = is_array($entry->offers) ? $entry->offers : [];
            $found = false;

            foreach ($offers as &$existingOffer) {
                if (is_array($existingOffer) && static::offerMatchesBulkOffer($existingOffer, $bulkOffer)) {
                    $existingOffer = $offerPayload;
                    $found = true;
                    break;
                }
            }
            unset($existingOffer);

            if (! $found) {
                $offers[] = $offerPayload;
            }

            static::persistEntryOffers($entry, $offers);
            $count++;
        }

        $bulkOffer->updateQuietly(['vehicles_count' => $count]);

        return $count;
    }

    /**
     * Updates only the Sales Portal publication flag (`is_published_to_sales`) on every
     * bound PriceEntry while keeping the offer attached and editable in Admin.
     */
    public static function syncSalesPublication(BulkOffer $bulkOffer): int
    {
        set_time_limit(0);

        $isPublished = (bool) $bulkOffer->is_published_to_sales;
        $affectedEntries = static::findBoundEntries($bulkOffer);
        $updatedCount = 0;

        foreach ($affectedEntries as $entry) {
            $offers = is_array($entry->offers) ? $entry->offers : [];
            $changed = false;

            foreach ($offers as &$offer) {
                if (is_array($offer) && static::offerMatchesBulkOffer($offer, $bulkOffer)) {
                    $offer['is_published_to_sales'] = $isPublished;
                    $offer['bulk_offer_id']         = $bulkOffer->id;
                    $offer['source']                = 'bulk_offer';
                    $changed = true;
                }
            }
            unset($offer);

            if ($changed) {
                static::persistEntryOffers($entry, $offers);
                $updatedCount++;
            }
        }

        $bulkOffer->updateQuietly(['vehicles_count' => $affectedEntries->count()]);

        return $updatedCount;
    }

    /**
     * Deactivates this BulkOffer (`is_active = false`) on every affected PriceEntry
     * while preserving all unrelated/manual offers untouched.
     */
    public static function deactivate(BulkOffer $bulkOffer): int
    {
        set_time_limit(0);

        $affectedEntries = static::findBoundEntries($bulkOffer);
        $updatedCount = 0;

        foreach ($affectedEntries as $entry) {
            $offers = is_array($entry->offers) ? $entry->offers : [];
            $changed = false;

            foreach ($offers as &$offer) {
                if (is_array($offer) && static::offerMatchesBulkOffer($offer, $bulkOffer)) {
                    $offer['is_active']     = false;
                    $offer['bulk_offer_id'] = $bulkOffer->id;
                    $offer['source']        = 'bulk_offer';
                    $changed = true;
                }
            }
            unset($offer);

            if ($changed) {
                static::persistEntryOffers($entry, $offers);
                $updatedCount++;
            }
        }

        $bulkOffer->updateQuietly(['vehicles_count' => $affectedEntries->count()]);

        return $updatedCount;
    }

    /**
     * Safely reverts and strips a BulkOffer from every PriceEntry carrying it,
     * leaving all unrelated/manual offers untouched.
     */
    public static function revert(BulkOffer $bulkOffer): int
    {
        set_time_limit(0);

        $boundEntries = static::findBoundEntries($bulkOffer);
        $count = 0;

        foreach ($boundEntries as $entry) {
            $offers = is_array($entry->offers) ? $entry->offers : [];
            $initialCount = count($offers);

            $filteredOffers = array_values(array_filter(
                $offers,
                static fn ($offer): bool => ! (is_array($offer) && static::offerMatchesBulkOffer($offer, $bulkOffer))
            ));

            if (count($filteredOffers) < $initialCount) {
                static::persistEntryOffers($entry, $filteredOffers);
                $count++;
            }
        }

        if ($bulkOffer->exists) {
            $bulkOffer->updateQuietly(['vehicles_count' => 0]);
        }

        if ($bulkOffer->id !== null) {
            self::$revertedInRequest[(int) $bulkOffer->id] = true;
        }

        return $count;
    }

    /**
     * Checks & consumes the per-request revert guard (used by BulkOfferObserver::deleting).
     */
    public static function consumeRevertedGuard(BulkOffer $bulkOffer): bool
    {
        $id = $bulkOffer->id !== null ? (int) $bulkOffer->id : null;
        if ($id !== null && isset(self::$revertedInRequest[$id])) {
            unset(self::$revertedInRequest[$id]);
            return true;
        }

        return false;
    }

    /**
     * Synchronizes a modified BulkOffer:
     * - Removes it from vehicles no longer in target scope
     * - If active: applies/updates it across all target vehicles
     * - If inactive: deactivates it (`is_active = false`) and syncs metadata on all affected vehicles
     */
    public static function sync(BulkOffer $bulkOffer): int
    {
        set_time_limit(0);

        $targetIds = $bulkOffer->getTargetQuery()->pluck('price_entries.id')->all();
        $currentlyBound = static::findBoundEntries($bulkOffer);

        // 1. Remove from vehicles no longer in target scope
        foreach ($currentlyBound as $entry) {
            if (! in_array($entry->id, $targetIds, true)) {
                $offers = is_array($entry->offers) ? $entry->offers : [];
                $filtered = array_values(array_filter(
                    $offers,
                    static fn ($offer): bool => ! (is_array($offer) && static::offerMatchesBulkOffer($offer, $bulkOffer))
                ));

                if (count($filtered) < count($offers)) {
                    static::persistEntryOffers($entry, $filtered);
                }
            }
        }

        // 2. When inactive, update & disable on remaining bound vehicles without adding to new vehicles
        if (! $bulkOffer->is_active) {
            $offerPayload = static::buildOfferPayload($bulkOffer);
            $updatedCount = 0;

            foreach ($currentlyBound as $entry) {
                if (! in_array($entry->id, $targetIds, true)) {
                    continue;
                }

                $offers = is_array($entry->offers) ? $entry->offers : [];
                $changed = false;

                foreach ($offers as &$existingOffer) {
                    if (is_array($existingOffer) && static::offerMatchesBulkOffer($existingOffer, $bulkOffer)) {
                        $existingOffer = $offerPayload;
                        $changed = true;
                    }
                }
                unset($existingOffer);

                if ($changed) {
                    static::persistEntryOffers($entry, $offers);
                    $updatedCount++;
                }
            }

            $bulkOffer->updateQuietly(['vehicles_count' => $updatedCount]);

            return $updatedCount;
        }

        // 3. When active, apply/update across all eligible target vehicles
        return static::apply($bulkOffer);
    }

    /**
     * Creates or updates a BulkOffer record from modal array data and applies it to vehicles.
     */
    public static function applyFromData(array $data, ?User $user = null): BulkOffer
    {
        $offerType = ($data['offer_type'] ?? 'amount') === 'percentage' ? 'percentage' : 'fixed';

        $bulkOffer = BulkOffer::updateOrCreate(
            ['offer_id' => $data['offer_id']],
            [
                'title'          => $data['title'],
                'price_basis'    => $data['price_basis'] ?? 'max_selling_price',
                'offer_type'     => $offerType,
                'value'          => (float) ($data['price'] ?? $data['value'] ?? 0),
                'scope'          => $data['scope'] ?? 'all',
                'brands'         => $data['brands'] ?? null,
                'models'         => $data['models'] ?? null,
                'exclude_brands' => $data['exclude_brands'] ?? null,
                'exclude_models' => $data['exclude_models'] ?? null,
                'note'                  => $data['note'] ?? null,
                'is_active'             => $data['is_active'] ?? true,
                'is_published_to_sales' => $data['is_published_to_sales'] ?? true,
                'created_by'            => $user?->id ?? auth()->id(),
            ]
        );

        if ($bulkOffer->wasRecentlyCreated) {
            static::apply($bulkOffer);
        }

        return $bulkOffer;
    }

    /**
     * Normalizes offers (recomputing `price_basis` and `calculated_price`) and
     * persists them cleanly on the PriceEntry.
     *
     * @param  array<int, array<string, mixed>>  $offers
     */
    protected static function persistEntryOffers(PriceEntry $entry, array $offers): void
    {
        $normalized = count($offers) > 0
            ? $entry->normalizeOffersPayload(array_values($offers))
            : [];

        $entry->updateQuietly(['offers' => $normalized]);
    }
}
