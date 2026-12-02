<?php

namespace App\Observers;

use App\Models\PriceEntry;
use App\Policies\PriceEntryPolicy;
use Illuminate\Auth\Access\AuthorizationException;

class PriceEntryObserver
{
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
     * Fires immediately after creation or update to notify backend_eltarek.
     */
    public function saved(PriceEntry $priceEntry): void
    {
        \App\Jobs\NotifyCatalogUpdateJob::dispatchSync([
            'crm_id' => $priceEntry->crm_id,
            'sales_code' => $priceEntry->model_sales_code,
            'price' => $priceEntry->max_selling_price,
            'source' => 'price_entry_updated',
        ]);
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
