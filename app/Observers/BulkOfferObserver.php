<?php

namespace App\Observers;

use App\Models\BulkOffer;
use App\Services\BulkOfferManager;

class BulkOfferObserver
{
    /**
     * Attributes on BulkOffer whose changes affect PriceEntry::$offers.
     *
     * @var array<int, string>
     */
    private const SYNC_ATTRIBUTES = [
        'offer_id',
        'title',
        'price_basis',
        'offer_type',
        'value',
        'scope',
        'brands',
        'models',
        'exclude_brands',
        'exclude_models',
        'note',
        'is_active',
        'is_published_to_sales',
    ];

    /**
     * Synchronize affected PriceEntry records whenever a BulkOffer is updated
     * (including toggling `is_active` off/on from Filament table, edit modal, or Eloquent).
     */
    public function updated(BulkOffer $bulkOffer): void
    {
        $changedKeys = array_keys($bulkOffer->getChanges());
        $relevantChanges = array_values(array_intersect($changedKeys, self::SYNC_ATTRIBUTES));

        if (empty($relevantChanges)) {
            return;
        }

        // Fast path: only `is_published_to_sales` was toggled -> keep offers attached in Admin & update visibility
        if ($relevantChanges === ['is_published_to_sales']) {
            BulkOfferManager::syncSalesPublication($bulkOffer);
            return;
        }

        // Fast path: only `is_active` was switched OFF -> deactivate across all affected cars
        if ($relevantChanges === ['is_active'] && ! $bulkOffer->is_active) {
            BulkOfferManager::deactivate($bulkOffer);
            return;
        }

        // Full sync handles activation, deactivation + edits, and scope/exclusion changes
        BulkOfferManager::sync($bulkOffer);
    }

    /**
     * Automatically strip this BulkOffer from all affected PriceEntry records
     * before deletion (covers table delete, bulk delete, and direct Eloquent delete).
     */
    public function deleting(BulkOffer $bulkOffer): void
    {
        if (BulkOfferManager::consumeRevertedGuard($bulkOffer)) {
            return;
        }

        BulkOfferManager::revert($bulkOffer);
    }
}
