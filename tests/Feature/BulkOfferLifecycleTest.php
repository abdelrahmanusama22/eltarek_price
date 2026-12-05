<?php

namespace Tests\Feature;

use App\Filament\Resources\BulkOfferResource\Pages\ListBulkOffers;
use App\Models\Brand;
use App\Models\BulkOffer;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use App\Services\BulkOfferManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BulkOfferLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected Brand $audi;

    protected Brand $bmw;

    protected PriceEntry $audiEntry;

    protected PriceEntry $bmwEntry;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $guard = config('auth.defaults.guard', 'web');
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);
        foreach ([
            'ViewAny:BulkOffer',
            'View:BulkOffer',
            'Create:BulkOffer',
            'Update:BulkOffer',
            'Delete:BulkOffer',
            'DeleteAny:BulkOffer',
        ] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => $guard]);
            $superAdminRole->givePermissionTo($perm);
        }

        $this->superAdmin = User::factory()->create();
        $this->superAdmin->assignRole($superAdminRole);

        $this->audi = Brand::create(['name' => 'Audi']);
        $this->bmw  = Brand::create(['name' => 'BMW']);

        // Audi already has an unrelated manual offer that MUST survive bulk deactivation & deletion
        $this->audiEntry = PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-BULK-1',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'A5',
            'model_sales_code' => 'AUDI-A5-2026',
            'year'             => 2026,
            'official_price'   => 2_000_000,
            'execution_price'  => 2_200_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'          => 'manual_vip_deal',
                    'title'       => 'Manual VIP Discount',
                    'price_basis' => PriceEntry::OFFER_BASIS_OFFICIAL,
                    'offer_type'  => 'fixed',
                    'value'       => -50_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        $this->bmwEntry = PriceEntry::create([
            'crm_id'           => 'CRM-BMW-BULK-1',
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-2026',
            'year'             => 2026,
            'official_price'   => 4_000_000,
            'execution_price'  => 4_300_000,
            'hold_status'      => 'NO',
            'offers'           => [],
        ]);
    }

    public function test_deactivating_bulk_offer_disables_it_on_all_affected_cars_while_preserving_other_offers(): void
    {
        $bulkOffer = BulkOffer::create([
            'offer_id'    => 'ramadan_arabic_offer',
            'title'       => 'عرض رمضان الخاص',
            'price_basis' => 'official_price',
            'offer_type'  => 'fixed',
            'value'       => -100_000,
            'scope'       => 'all',
            'is_active'   => true,
            'created_by'  => $this->superAdmin->id,
        ]);

        $appliedCount = BulkOfferManager::apply($bulkOffer);
        $this->assertSame(2, $appliedCount);

        // Verify origin tracking (`bulk_offer_id` & `source`) and server-calculated price
        $audiOffers = collect($this->audiEntry->fresh()->offers);
        $this->assertCount(2, $audiOffers);
        $audiBulk = $audiOffers->firstWhere('id', 'ramadan_arabic_offer');
        $this->assertNotNull($audiBulk);
        $this->assertSame($bulkOffer->id, $audiBulk['bulk_offer_id']);
        $this->assertSame('bulk_offer', $audiBulk['source']);
        $this->assertTrue($audiBulk['is_active']);
        $this->assertEquals(1_900_000.00, (float) $audiBulk['calculated_price']);

        // Deactivate the BulkOffer (`is_active` -> false) — Observer triggers deactivation across all affected cars
        $bulkOffer->update(['is_active' => false]);

        $audiAfter = collect($this->audiEntry->fresh()->offers);
        $bmwAfter  = collect($this->bmwEntry->fresh()->offers);

        // Bulk offer is disabled (`is_active = false`) on BOTH Audi and BMW
        $this->assertFalse((bool) $audiAfter->firstWhere('id', 'ramadan_arabic_offer')['is_active']);
        $this->assertFalse((bool) $bmwAfter->firstWhere('id', 'ramadan_arabic_offer')['is_active']);

        // Unrelated manual offer on Audi remains active and untouched
        $manualAfter = $audiAfter->firstWhere('id', 'manual_vip_deal');
        $this->assertNotNull($manualAfter);
        $this->assertTrue((bool) $manualAfter['is_active']);
        $this->assertEquals(1_950_000.00, (float) $manualAfter['calculated_price']);

        // Sales Portal Offers page hides the deactivated bulk offer while keeping the active manual offer
        $salesUser = SalesUser::forceCreate([
            'name'        => 'Sales Rep',
            'email'       => 'sales-bulk@eltarek.test',
            'username'    => 'sales_bulk',
            'password'    => 'password123',
            'is_approved' => true,
        ]);
        $this->actingAs($salesUser, 'sales')
            ->get(route('sales.offers'))
            ->assertOk()
            ->assertSee('Manual VIP Discount')
            ->assertDontSee('عرض رمضان الخاص');

        // Re-activating re-enables the offer on both cars
        $bulkOffer->update(['is_active' => true]);
        $this->assertTrue((bool) collect($this->audiEntry->fresh()->offers)->firstWhere('id', 'ramadan_arabic_offer')['is_active']);
        $this->assertTrue((bool) collect($this->bmwEntry->fresh()->offers)->firstWhere('id', 'ramadan_arabic_offer')['is_active']);
    }

    public function test_deleting_bulk_offer_via_model_or_filament_actions_removes_it_from_all_affected_cars(): void
    {
        $offerA = BulkOffer::create([
            'offer_id'    => 'summer_promo_a',
            'title'       => 'عرض الصيف أ',
            'price_basis' => 'execution_price',
            'offer_type'  => 'percentage',
            'value'       => -5,
            'scope'       => 'all',
            'is_active'   => true,
            'created_by'  => $this->superAdmin->id,
        ]);

        $offerB = BulkOffer::create([
            'offer_id'    => 'winter_promo_b',
            'title'       => 'عرض الشتاء ب',
            'price_basis' => 'official_price',
            'offer_type'  => 'fixed',
            'value'       => -40_000,
            'scope'       => 'brands',
            'brands'      => [$this->audi->id],
            'is_active'   => true,
            'created_by'  => $this->superAdmin->id,
        ]);

        BulkOfferManager::apply($offerA);
        BulkOfferManager::apply($offerB);

        // Audi has: manual_vip_deal + summer_promo_a + winter_promo_b (3 offers)
        // BMW has: summer_promo_a (1 offer)
        $this->assertCount(3, $this->audiEntry->fresh()->offers);
        $this->assertCount(1, $this->bmwEntry->fresh()->offers);

        // 1. Direct Eloquent delete on $offerA -> BulkOfferObserver::deleting strips it from BOTH Audi and BMW
        $offerA->delete();

        $audiAfterA = collect($this->audiEntry->fresh()->offers);
        $bmwAfterA  = collect($this->bmwEntry->fresh()->offers);

        $this->assertNull($audiAfterA->firstWhere('id', 'summer_promo_a'));
        $this->assertNotNull($audiAfterA->firstWhere('id', 'manual_vip_deal'));
        $this->assertNotNull($audiAfterA->firstWhere('id', 'winter_promo_b'));
        $this->assertCount(2, $audiAfterA);
        $this->assertCount(0, $bmwAfterA);

        // 2. Filament table `revert_and_delete` action on $offerB removes it cleanly from Audi
        $this->actingAs($this->superAdmin);
        Livewire::test(ListBulkOffers::class)
            ->assertOk()
            ->callTableAction('revert_and_delete', $offerB);

        $this->assertNull(BulkOffer::find($offerB->id));

        $audiAfterB = collect($this->audiEntry->fresh()->offers);
        $this->assertCount(1, $audiAfterB);
        $this->assertSame('manual_vip_deal', $audiAfterB->first()['id']);
    }

    public function test_filament_bulk_delete_and_legacy_offers_without_bulk_offer_id_are_cleaned_up(): void
    {
        // Simulate a legacy offer already stored on BMW BEFORE `bulk_offer_id` existed
        $legacyBulk = BulkOffer::create([
            'offer_id'    => 'legacy_slug_99',
            'title'       => 'Legacy Promo Renamed',
            'price_basis' => 'execution_price',
            'offer_type'  => 'fixed',
            'value'       => -25_000,
            'scope'       => 'brands',
            'brands'      => [$this->bmw->id],
            'is_active'   => true,
            'created_by'  => $this->superAdmin->id,
        ]);

        $this->bmwEntry->updateQuietly([
            'offers' => [
                [
                    'id'          => 'legacy_slug_99',
                    'title'       => 'Old Legacy Title',
                    'offer_type'  => 'fixed',
                    'value'       => -25_000,
                    'price_basis' => 'execution',
                    'is_active'   => true,
                ],
                [
                    'id'          => 'keep_manual_bmw',
                    'title'       => 'BMW Manual Offer',
                    'offer_type'  => 'fixed',
                    'value'       => -10_000,
                    'price_basis' => 'execution',
                    'is_active'   => true,
                ],
            ],
        ]);

        // Deactivating via Filament ToggleColumn disables the legacy offer cleanly
        $this->actingAs($this->superAdmin);
        Livewire::test(ListBulkOffers::class)
            ->call('updateTableColumnState', 'is_active', (string) $legacyBulk->getKey(), false);

        $bmwAfterToggle = collect($this->bmwEntry->fresh()->offers);
        $this->assertFalse((bool) $bmwAfterToggle->firstWhere('id', 'legacy_slug_99')['is_active']);
        $this->assertTrue((bool) $bmwAfterToggle->firstWhere('id', 'keep_manual_bmw')['is_active']);

        // Bulk deleting via Filament `revert_selected` removes the legacy offer and keeps the manual offer
        Livewire::test(ListBulkOffers::class)
            ->callTableBulkAction('revert_selected', [$legacyBulk]);

        $this->assertNull(BulkOffer::find($legacyBulk->id));
        $bmwAfterDelete = collect($this->bmwEntry->fresh()->offers);
        $this->assertCount(1, $bmwAfterDelete);
        $this->assertSame('keep_manual_bmw', $bmwAfterDelete->first()['id']);
    }
}
