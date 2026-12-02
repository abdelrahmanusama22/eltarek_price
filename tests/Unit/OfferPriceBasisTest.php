<?php

namespace Tests\Unit;

use App\Models\PriceEntry;
use Tests\TestCase;

class OfferPriceBasisTest extends TestCase
{
    private function makeEntry(): PriceEntry
    {
        $entry = new PriceEntry();
        $entry->official_price      = 1_000_000.00;
        $entry->execution_price     = 1_200_000.00;
        $entry->max_selling_price   = 1_050_000.00;
        $entry->protection_3m_price = 150_000.00;

        return $entry;
    }

    public function test_official_price_basis_percentage_and_fixed(): void
    {
        $entry = $this->makeEntry();

        // Percentage on Official Price: 1,000,000 + 10% = 1,100,000
        $pctOffer = [
            'title'       => '10% Official Offer',
            'price_basis' => 'official',
            'offer_type'  => 'percentage',
            'value'       => 10,
            'is_active'   => true,
        ];
        $this->assertSame(1_000_000.0, $entry->resolveOfferBasePrice($pctOffer));
        $this->assertSame(1_100_000.0, $entry->calculateOfferPrice($pctOffer));

        // Fixed discount on Official Price using alias 'official_price': 1,000,000 - 25,000 = 975,000
        $fixedOffer = [
            'title'       => 'Official Cash Discount',
            'price_basis' => 'official_price',
            'offer_type'  => 'fixed',
            'value'       => -25_000,
            'is_active'   => true,
        ];
        $this->assertSame(1_000_000.0, $entry->resolveOfferBasePrice($fixedOffer));
        $this->assertSame(975_000.0, $entry->calculateOfferPrice($fixedOffer));
    }

    public function test_execution_price_basis_and_legacy_default_backward_compatibility(): void
    {
        $entry = $this->makeEntry();

        // Explicit 'execution' basis: 1,200,000 + 5% = 1,260,000
        $execOffer = [
            'title'       => '5% Execution Offer',
            'price_basis' => 'execution',
            'offer_type'  => 'percentage',
            'value'       => 5,
            'is_active'   => true,
        ];
        $this->assertSame(1_200_000.0, $entry->resolveOfferBasePrice($execOffer));
        $this->assertSame(1_260_000.0, $entry->calculateOfferPrice($execOffer));

        // Legacy offer with NO price_basis defaults cleanly to 'execution'
        $legacyOffer = [
            'title'      => 'Legacy Offer',
            'offer_type' => 'fixed',
            'value'      => 15_000,
            'is_active'  => true,
        ];
        $this->assertSame(PriceEntry::OFFER_BASIS_EXECUTION, PriceEntry::normalizeOfferPriceBasis(null));
        $this->assertSame(1_200_000.0, $entry->resolveOfferBasePrice($legacyOffer));
        $this->assertSame(1_215_000.0, $entry->calculateOfferPrice($legacyOffer));
    }

    public function test_max_selling_price_bulk_offer_basis_still_works(): void
    {
        $entry = $this->makeEntry();

        $bulkOffer = [
            'title'       => '5% Ceiling Bulk Offer',
            'price_basis' => 'max_selling_price',
            'offer_type'  => 'percentage',
            'value'       => 10,
            'is_active'   => true,
        ];

        // 1,050,000 + 10% = 1,155,000
        $this->assertSame(1_050_000.0, $entry->resolveOfferBasePrice($bulkOffer));
        $this->assertSame(1_155_000.0, $entry->calculateOfferPrice($bulkOffer));
    }

    public function test_normalize_offers_payload_populates_price_basis_and_calculated_price(): void
    {
        $entry = $this->makeEntry();

        $normalized = $entry->normalizeOffersPayload([
            [
                'id'          => 'official_promo',
                'title'       => 'Official Promo',
                'price_basis' => 'official',
                'offer_type'  => 'percentage',
                'value'       => 8,
                'is_active'   => true,
            ],
            [
                'id'         => 'legacy_promo',
                'title'      => 'Legacy Promo',
                'offer_type' => 'fixed',
                'value'      => 10_000,
                'is_active'  => true,
            ],
        ]);

        $this->assertSame('official', $normalized[0]['price_basis']);
        $this->assertSame(1_080_000.0, $normalized[0]['calculated_price']);

        $this->assertSame('execution', $normalized[1]['price_basis']);
        $this->assertSame(1_210_000.0, $normalized[1]['calculated_price']);
    }

    public function test_short_and_full_labels_are_clear(): void
    {
        $this->assertStringContainsString('السعر الرسمي', PriceEntry::offerPriceBasisLabel('official'));
        $this->assertStringContainsString('السعر التنفيذي', PriceEntry::offerPriceBasisLabel('execution'));
        $this->assertSame('على السعر الرسمي', PriceEntry::offerPriceBasisShortLabel('official'));
        $this->assertSame('على السعر التنفيذي', PriceEntry::offerPriceBasisShortLabel('execution'));
        $this->assertSame('على السعر التنفيذي', PriceEntry::offerPriceBasisShortLabel(null));
    }
}
