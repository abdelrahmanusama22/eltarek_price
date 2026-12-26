<?php

namespace Tests\Feature;

use App\Filament\Resources\BulkOfferResource\Pages\ListBulkOffers;
use App\Filament\Resources\OfferTemplates\Pages\ListOfferTemplates;
use App\Livewire\Sales\CarPriceDetail;
use App\Livewire\Sales\OffersBrowser;
use App\Livewire\Sales\QuickFilter;
use App\Models\Brand;
use App\Models\BulkOffer;
use App\Models\OfferTemplate;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use App\Models\VehicleReservation;
use App\Services\BulkOfferManager;
use App\Services\VehicleReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OfferSalesPublicationTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;
    private SalesUser $salesRep;
    private User $superAdmin;
    private PriceEntry $entry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->brand = Brand::create(['name' => 'MG']);

        $this->salesRep = SalesUser::create([
            'name'     => 'Sales Rep',
            'username' => 'rep_pub',
            'email'    => 'rep.pub@sales.test',
            'password' => Hash::make('Password123'),
        ]);
        $this->salesRep->forceFill(['is_approved' => true])->save();

        $superRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $this->superAdmin = User::factory()->create();
        $this->superAdmin->forceFill(['all_brands' => true])->save();
        $this->superAdmin->assignRole($superRole);

        $this->entry = PriceEntry::create([
            'brand_id'         => $this->brand->id,
            'model_name'       => 'MG 5 Luxury',
            'model_sales_code' => 'MG5-PUB-2027',
            'year'             => 2027,
            'official_price'   => 1000000,
            'execution_price'  => 1050000,
            'hold_status'      => 'NO',
            'available_colors' => [
                [
                    'color_name'       => 'Pearl White',
                    'color_code'       => '#F8FAFC',
                    'interior_color'   => 'Black',
                    'roof_color'       => null,
                    'additional_price' => 0,
                    'stock_count'      => 3,
                    'notes'            => null,
                ],
            ],
            'offers'           => [],
        ]);
    }

    public function test_unpublishing_offer_template_hides_it_from_all_sales_surfaces_while_keeping_admin_attachment_and_historical_snapshots(): void
    {
        $template = OfferTemplate::create([
            'name'                  => 'Zero Admin Bank Promo',
            'slug'                  => 'zero-admin-bank-promo',
            'offer_type'            => 'fixed',
            'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
            'value'                 => -20000,
            'is_active'             => true,
            'is_published_to_sales' => true,
        ]);

        $this->assertNotNull($template->published_at);

        $this->entry->offers = [
            [
                'id'                    => $template->slug,
                'offer_template_id'     => $template->id,
                'title'                 => $template->name,
                'offer_type'            => 'fixed',
                'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
                'value'                 => -20000,
                'is_active'             => true,
                'is_published_to_sales' => true,
            ],
        ];
        $this->entry->save();

        // 1. While live: visible on /sales/offers, /sales/price-entry/{id}, and selectable for Installment Hold
        $this->actingAs($this->salesRep, 'sales');

        Livewire::test(OffersBrowser::class)
            ->assertSee('Zero Admin Bank Promo');

        $colorKey = VehicleReservation::buildColorKey($this->entry->available_colors[0]);
        $reservation = app(VehicleReservationService::class)->createHold(
            $this->salesRep,
            $this->entry->id,
            $colorKey,
            VehicleReservation::PAYMENT_INSTALLMENT,
            $template->slug,
        );
        $this->assertSame('Zero Admin Bank Promo', $reservation->selected_offer_title);
        $this->assertSame(1030000.00, (float) $reservation->offer_price_snapshot);
        $this->assertSame(1030000.00, (float) $reservation->final_price_snapshot);

        // 2. Unpublish template via Filament table quick action -> becomes Draft / Hidden from Sales
        $this->actingAs($this->superAdmin, 'web');
        Livewire::test(ListOfferTemplates::class)
            ->callTableAction('toggle_sales_visibility', $template)
            ->assertSee('Draft / Hidden from Sales');

        $template->refresh();
        $this->assertFalse($template->is_published_to_sales);
        $this->assertNull($template->published_at);

        // Offer remains attached on PriceEntry in Admin for staging/editing
        $this->entry->refresh();
        $this->assertCount(1, $this->entry->offers);
        $this->assertSame('Zero Admin Bank Promo', $this->entry->offers[0]['title']);

        // 3. Strictly excluded from ALL Sales Portal views & reservation dropdowns
        $this->actingAs($this->salesRep, 'sales');

        Livewire::test(OffersBrowser::class)
            ->assertDontSee('Zero Admin Bank Promo');

        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entry->id])
            ->assertDontSee('Zero Admin Bank Promo')
            ->call('openHoldModal', $colorKey)
            ->set('paymentType', VehicleReservation::PAYMENT_INSTALLMENT)
            ->assertDontSee('Zero Admin Bank Promo');

        Livewire::test(QuickFilter::class)
            ->set('selectedBrand', (string) $this->brand->id)
            ->set('selectedModelName', 'MG 5 Luxury')
            ->assertDontSee(__('sales.models.special_offers_avail'));

        // Server-side hold submission with unpublished template offer is rejected
        try {
            app(VehicleReservationService::class)->createHold(
                $this->salesRep,
                $this->entry->id,
                $colorKey,
                VehicleReservation::PAYMENT_INSTALLMENT,
                $template->slug,
            );
            $this->fail('Unpublished offer template should not be selectable for new holds.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('selectedOfferId', $e->errors());
        }

        // 4. Historical reservation snapshots stay 100% untouched
        $reservation->refresh();
        $this->assertSame('Zero Admin Bank Promo', $reservation->selected_offer_title);
        $this->assertSame(1030000.00, (float) $reservation->offer_price_snapshot);
        $this->assertSame(1030000.00, (float) $reservation->final_price_snapshot);
    }

    public function test_bulk_offer_and_per_entry_draft_visibility_controls(): void
    {
        $bulkOffer = BulkOffer::create([
            'offer_id'              => 'ramadan-staged-promo',
            'title'                 => 'Ramadan Staged Promo',
            'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
            'offer_type'            => 'fixed',
            'value'                 => -15000,
            'scope'                 => 'all',
            'is_active'             => true,
            'is_published_to_sales' => false,
            'created_by'            => $this->superAdmin->id,
        ]);

        BulkOfferManager::apply($bulkOffer);

        // Attached to car in Admin (`vehicles_count = 1`), yet hidden from Sales Portal
        $this->entry->refresh();
        $this->assertCount(1, $this->entry->offers);
        $this->assertFalse($this->entry->offers[0]['is_published_to_sales']);
        $this->assertSame(1, $bulkOffer->fresh()->vehicles_count);

        $this->actingAs($this->salesRep, 'sales');
        Livewire::test(OffersBrowser::class)
            ->assertDontSee('Ramadan Staged Promo');
        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entry->id])
            ->assertDontSee('Ramadan Staged Promo');

        // Publish BulkOffer via Filament table action -> immediately live on Sales Portal
        $this->actingAs($this->superAdmin, 'web');
        Livewire::test(ListBulkOffers::class)
            ->callTableAction('toggle_sales_visibility', $bulkOffer)
            ->assertSee('Live on Sales');

        $this->assertTrue($bulkOffer->fresh()->is_published_to_sales);
        $this->assertTrue($this->entry->fresh()->offers[0]['is_published_to_sales']);

        $this->actingAs($this->salesRep, 'sales');
        Livewire::test(OffersBrowser::class)
            ->assertSee('Ramadan Staged Promo');
        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entry->id])
            ->assertSee('Ramadan Staged Promo');

        // Add a second per-entry Draft offer alongside the Live offer -> only Live offer appears on Sales
        $this->actingAs($this->superAdmin, 'web');
        $offers = $this->entry->fresh()->offers;
        $offers[] = [
            'id'                    => 'internal-draft-only',
            'title'                 => 'Internal Draft Only',
            'offer_type'            => 'fixed',
            'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
            'value'                 => -50000,
            'is_active'             => true,
            'is_published_to_sales' => false,
        ];
        $this->entry->offers = $offers;
        $this->entry->save();

        $this->actingAs($this->salesRep, 'sales');

        Livewire::test(OffersBrowser::class)
            ->assertSee('Ramadan Staged Promo')
            ->assertDontSee('Internal Draft Only');

        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entry->id])
            ->assertSee('Ramadan Staged Promo')
            ->assertDontSee('Internal Draft Only');
    }

    public function test_model_sales_codes_page_badge_reflects_only_published_active_offers(): void
    {
        $url = route('sales.models', ['brand' => $this->brand->id, 'model_name' => 'MG 5 Luxury']);

        // 1. Live published offer -> badge is shown
        $bulkOffer = BulkOffer::create([
            'offer_id'              => 'Model-Badge-Promo',
            'title'                 => 'Model Badge Promo',
            'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
            'offer_type'            => 'fixed',
            'value'                 => -10000,
            'scope'                 => 'all',
            'is_active'             => true,
            'is_published_to_sales' => true,
            'created_by'            => $this->superAdmin->id,
        ]);
        BulkOfferManager::apply($bulkOffer);

        $this->actingAs($this->salesRep, 'sales')
            ->withSession(['sales_locale' => 'en'])
            ->get($url)
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private')
            ->assertSee(__('sales.models.special_offers_avail'));

        // 2. Unpublished (Draft) bulk offer -> badge disappears immediately while offer stays attached in Admin
        $this->actingAs($this->superAdmin, 'web');
        $bulkOffer->is_published_to_sales = false;
        $bulkOffer->save();

        $this->assertCount(1, $this->entry->fresh()->offers);

        $this->actingAs($this->salesRep, 'sales')
            ->withSession(['sales_locale' => 'en'])
            ->get($url)
            ->assertOk()
            ->assertDontSee(__('sales.models.special_offers_avail'));

        // 3. Re-publish, then deactivate (`is_active = false`) -> badge disappears
        $this->actingAs($this->superAdmin, 'web');
        $bulkOffer->is_published_to_sales = true;
        $bulkOffer->save();
        $bulkOffer->is_active = false;
        $bulkOffer->save();

        $this->actingAs($this->salesRep, 'sales')
            ->withSession(['sales_locale' => 'en'])
            ->get($url)
            ->assertOk()
            ->assertDontSee(__('sales.models.special_offers_avail'));

        // 4. Re-activate, then test string `'false'` in JSON `is_published_to_sales` -> badge stays hidden
        $this->actingAs($this->superAdmin, 'web');
        $this->entry->updateQuietly([
            'offers' => [[
                'id'                    => 'string-false-draft',
                'title'                 => 'String False Draft',
                'offer_type'            => 'fixed',
                'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
                'value'                 => -5000,
                'is_active'             => true,
                'is_published_to_sales' => 'false',
            ]],
        ]);

        $this->actingAs($this->salesRep, 'sales')
            ->withSession(['sales_locale' => 'en'])
            ->get($url)
            ->assertOk()
            ->assertDontSee(__('sales.models.special_offers_avail'));

        // 5. Global Portal Setting `show_special_offers = false` hides badge even for a live offer
        $this->actingAs($this->superAdmin, 'web');
        $this->entry->updateQuietly([
            'offers' => [[
                'id'                    => 'live-standalone',
                'title'                 => 'Live Standalone Offer',
                'offer_type'            => 'fixed',
                'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
                'value'                 => -5000,
                'is_active'             => true,
                'is_published_to_sales' => true,
            ]],
        ]);

        \App\Models\SystemSetting::updateOrCreate(
            ['key' => 'sales_portal_settings'],
            ['payload' => array_merge(\App\Models\SystemSetting::getSalesPortalSettings(), ['show_special_offers' => false])]
        );
        \App\Models\SystemSetting::clearSalesPortalSettingsCache();

        $this->actingAs($this->salesRep, 'sales')
            ->withSession(['sales_locale' => 'en'])
            ->get($url)
            ->assertOk()
            ->assertDontSee(__('sales.models.special_offers_avail'));

        // Restore global setting & remove offers completely -> badge stays hidden
        \App\Models\SystemSetting::updateOrCreate(
            ['key' => 'sales_portal_settings'],
            ['payload' => array_merge(\App\Models\SystemSetting::getSalesPortalSettings(), ['show_special_offers' => true])]
        );
        \App\Models\SystemSetting::clearSalesPortalSettingsCache();

        $this->actingAs($this->superAdmin, 'web');
        $this->entry->updateQuietly(['offers' => []]);

        $this->actingAs($this->salesRep, 'sales')
            ->withSession(['sales_locale' => 'en'])
            ->get($url)
            ->assertOk()
            ->assertDontSee(__('sales.models.special_offers_avail'));
    }
}
