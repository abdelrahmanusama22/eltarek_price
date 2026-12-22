<?php

namespace Tests\Feature;

use App\Http\Middleware\SetSalesLocale;
use App\Livewire\Sales\OffersBrowser;
use App\Models\Brand;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalesOffersSearchTest extends TestCase
{
    use RefreshDatabase;

    protected SalesUser $salesUser;

    protected Brand $mg;

    protected Brand $audi;

    protected Brand $bmw;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->salesUser = SalesUser::forceCreate([
            'name'        => 'Nadia Sales',
            'email'       => 'nadia@eltarek.test',
            'username'    => 'nadia_s',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->mg   = Brand::create(['name' => 'MG']);
        $this->audi = Brand::create(['name' => 'Audi']);
        $this->bmw  = Brand::create(['name' => 'BMW']);

        // 1. Active MG fixed cashback offer (2026) + an inactive offer that MUST NEVER show
        PriceEntry::create([
            'crm_id'           => 'CRM-MG-5-26',
            'brand_id'         => $this->mg->id,
            'model_name'       => 'MG 5',
            'model_sales_code' => 'MG-5-LUX-2026',
            'year'             => 2026,
            'official_price'   => 950_000,
            'execution_price'  => 980_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'          => 'mg_cashback_promo',
                    'title'       => 'Ramadan Cashback Bonus',
                    'note'        => 'عرض رمضان كاش باك فوري',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -30_000,
                    'is_active'   => true,
                ],
                [
                    'id'          => 'mg_inactive_secret',
                    'title'       => 'INACTIVE_HIDDEN_OFFER',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -99_000,
                    'is_active'   => false,
                ],
            ],
        ]);

        // 2. Active Audi percentage offer on Official Price (2025)
        PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-Q3-25',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'Q3',
            'model_sales_code' => 'AUDI-Q3-SPORT-2025',
            'year'             => 2025,
            'official_price'   => 2_400_000,
            'execution_price'  => 2_500_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'          => 'audi_installment_9',
                    'title'       => '9% Bank Installment',
                    'note'        => 'تسهيلات بنكية خاصة بدون مصاريف',
                    'offer_type'  => 'percentage',
                    'price_basis' => 'official',
                    'value'       => 9,
                    'is_active'   => true,
                ],
            ],
        ]);

        // 3. Wishing List BMW offer: visible card, MUST NOT leak numeric price
        PriceEntry::create([
            'crm_id'           => 'CRM-BMW-X7-WISH',
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X7',
            'model_sales_code' => 'BMW-X7-WISH-2026',
            'year'             => 2026,
            'official_price'   => 7_777_777,
            'execution_price'  => 7_888_888,
            'hold_status'      => 'Wishing List',
            'offers'           => [
                [
                    'id'          => 'bmw_vip_reserve',
                    'title'       => 'VIP Priority Reservation',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -50_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        // 4. Hidden YES and STOP entries with active offers: MUST NEVER appear
        PriceEntry::create([
            'crm_id'           => 'CRM-HIDDEN-YES',
            'brand_id'         => $this->mg->id,
            'model_name'       => 'MG ZS',
            'model_sales_code' => 'MG-ZS-HIDDEN-YES',
            'year'             => 2026,
            'official_price'   => 1_100_000,
            'execution_price'  => 1_100_000,
            'hold_status'      => 'YES',
            'offers'           => [
                [
                    'id'          => 'hidden_yes_offer',
                    'title'       => 'SECRET_YES_OFFER',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -10_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        PriceEntry::create([
            'crm_id'           => 'CRM-HIDDEN-STOP',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'R8',
            'model_sales_code' => 'AUDI-R8-STOP',
            'year'             => 2026,
            'official_price'   => 9_000_000,
            'execution_price'  => 9_000_000,
            'hold_status'      => 'STOP',
            'offers'           => [
                [
                    'id'          => 'hidden_stop_offer',
                    'title'       => 'SECRET_STOP_OFFER',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -10_000,
                    'is_active'   => true,
                ],
            ],
        ]);
    }

    public function test_tokenized_search_quick_chips_highlighting_and_empty_reset_work_cleanly(): void
    {
        $this->actingAs($this->salesUser, 'sales');

        // 1. Initial load shows 3 active visible offers, never leaks inactive/YES/STOP or Wishing List prices
        Livewire::test(OffersBrowser::class)
            ->assertOk()
            ->assertSee('Showing 3 of 3 offers')
            ->assertSee('Ramadan Cashback Bonus')
            ->assertSee('9% Bank Installment')
            ->assertSee('VIP Priority Reservation')
            ->assertDontSee('INACTIVE_HIDDEN_OFFER')
            ->assertDontSee('SECRET_YES_OFFER')
            ->assertDontSee('SECRET_STOP_OFFER')
            ->assertDontSee('7,777,777')
            ->assertDontSee('7,888,888')

            // 2. Multi-word out-of-order tokenized search across brand + title + year (matches & highlights!)
            ->set('search', 'mg cashback 2026')
            ->assertSee('Showing 1 of 3 offers')
            ->assertSeeHtml('<mark class="bg-amber-200/80 text-gray-900 rounded px-0.5 font-semibold">MG</mark>-5-LUX-<mark class="bg-amber-200/80 text-gray-900 rounded px-0.5 font-semibold">2026</mark>')
            ->assertSeeHtml('<mark class="bg-amber-200/80 text-gray-900 rounded px-0.5 font-semibold">Cashback</mark>')
            ->assertDontSee('9% Bank Installment')
            ->assertDontSee('VIP Priority Reservation')

            // 3. Arabic tokenized search across note + price basis keyword (normalized Alef/Teh)
            ->set('search', 'تسهيلات رسمي')
            ->assertSee('Showing 1 of 3 offers')
            ->assertSee('AUDI-Q3-SPORT-2025')
            ->assertDontSee('MG-5-LUX-2026')

            // 4. Clear search & filter by Offer Type / Semantic quick pills (cashback, installments, percentage)
            ->call('clearSearch')
            ->assertSee('Showing 3 of 3 offers')
            ->assertSee('data-offers-brand-strip', false)
            ->assertSee('data-offers-brand-picker-trigger', false)
            ->call('selectType', 'cashback')
            ->assertSee('Showing 1 of 3 offers')
            ->assertSee('Ramadan Cashback Bonus')
            ->assertDontSee('9% Bank Installment')
            ->call('selectType', 'percentage')
            ->assertSee('Showing 1 of 3 offers')
            ->assertSee('9% Bank Installment')
            ->assertDontSee('Ramadan Cashback Bonus')

            // 5. Switch to Brand chip (BMW) combined with mismatched type -> zero matches + clearFilters reset
            ->call('selectBrand', (string) $this->bmw->id)
            ->assertSee('Showing 0 of 3 offers')
            ->assertSee('No matching offers found')
            ->assertSee('data-offers-no-matches', false)
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSet('selectedType', '')
            ->assertSet('selectedBrand', '')
            ->assertSee('Showing 3 of 3 offers')

            // 6. Brand chip alone (MG) shows only MG offers
            ->call('selectBrand', (string) $this->mg->id)
            ->assertSee('Showing 1 of 3 offers')
            ->assertSee('MG-5-LUX-2026')
            ->assertDontSee('AUDI-Q3-SPORT-2025');
    }

    public function test_offers_page_renders_bilingually_and_safely_escapes_xss_queries(): void
    {
        // English LTR
        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'en'])
            ->get(route('sales.offers'))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr"', false)
            ->assertSee('Special Offers')
            ->assertSee('Showing 3 of 3 offers')
            ->assertSee('data-offers-search-input', false);

        // Arabic RTL
        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->get(route('sales.offers'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('العروض الخاصة')
            ->assertSee('عرض 3 من أصل 3 عرض')
            ->assertSee('كاش باك')
            ->assertSee('الماركات');

        // XSS payload inside search input never injects raw HTML tags
        app()->setLocale('en');
        $this->actingAs($this->salesUser, 'sales');
        Livewire::test(OffersBrowser::class)
            ->set('search', '<script>alert(1)</script>')
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertSee('No matching offers found');
    }

    public function test_brand_scoped_user_only_sees_offers_for_authorized_brands(): void
    {
        $brandManagerRole = Role::firstOrCreate(['name' => 'Brand Manager', 'guard_name' => config('auth.defaults.guard', 'web')]);

        $scopedUser = User::factory()->create(['username' => 'scoped_offers_user']);
        $scopedUser->assignRole($brandManagerRole);
        $scopedUser->brands()->sync([$this->audi->id]);

        $this->actingAs($scopedUser, 'web');

        Livewire::test(OffersBrowser::class)
            ->assertOk()
            ->assertSee('Showing 1 of 1 offers')
            ->assertSee('9% Bank Installment')
            ->assertDontSee('Ramadan Cashback Bonus')
            ->assertDontSee('VIP Priority Reservation');
    }
}
