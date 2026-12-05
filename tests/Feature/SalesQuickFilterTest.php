<?php

namespace Tests\Feature;

use App\Livewire\Sales\QuickFilter;
use App\Models\Brand;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SalesQuickFilterTest extends TestCase
{
    use RefreshDatabase;

    protected SalesUser $salesUser;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->salesUser = SalesUser::forceCreate([
            'name'        => 'Filter Sales Rep',
            'email'       => 'filter-rep@eltarek.test',
            'username'    => 'filter_rep',
            'password'    => 'password123',
            'is_approved' => true,
        ]);
    }

    public function test_selecting_brand_displays_allowed_models_inline_and_clicking_model_shows_pricing(): void
    {
        $audi = Brand::create(['name' => 'Audi']);
        $bmw  = Brand::create(['name' => 'BMW']);

        $audiA5 = PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-A5-1',
            'brand_id'         => $audi->id,
            'model_name'       => 'A5',
            'model_sales_code' => 'AUDI-A5-SPORT',
            'year'             => 2026,
            'official_price'   => 2_400_000,
            'execution_price'  => 2_500_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'          => 'cash_deal',
                    'title'       => 'Cash Discount',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -50_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        // Wishing List model: visible as card, but MUST NOT leak execution price
        PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-Q8-WISH',
            'brand_id'         => $audi->id,
            'model_name'       => 'Q8',
            'model_sales_code' => 'AUDI-Q8-WISH',
            'year'             => 2026,
            'official_price'   => 6_111_111,
            'execution_price'  => 6_222_222,
            'hold_status'      => 'Wishing List',
        ]);

        // Hidden YES and STOP models under Audi: MUST NOT appear on the page
        PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-HIDDEN-YES',
            'brand_id'         => $audi->id,
            'model_name'       => 'HiddenRS',
            'model_sales_code' => 'AUDI-RS-YES',
            'year'             => 2026,
            'official_price'   => 8_000_000,
            'execution_price'  => 8_100_000,
            'hold_status'      => 'YES',
        ]);

        PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-STOP',
            'brand_id'         => $audi->id,
            'model_name'       => 'StoppedTT',
            'model_sales_code' => 'AUDI-TT-STOP',
            'year'             => 2026,
            'official_price'   => 7_000_000,
            'execution_price'  => 7_100_000,
            'hold_status'      => 'STOP',
        ]);

        // Model belonging to another brand: MUST NOT appear when Audi is selected
        PriceEntry::create([
            'crm_id'           => 'CRM-BMW-X5',
            'brand_id'         => $bmw->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-2026',
            'year'             => 2026,
            'official_price'   => 4_500_000,
            'execution_price'  => 4_600_000,
            'hold_status'      => 'NO',
        ]);

        $this->actingAs($this->salesUser, 'sales');

        $component = Livewire::test(QuickFilter::class)
            ->assertOk()
            // 1. Selecting Audi immediately displays Audi's visible models directly on the page
            ->set('selectedBrand', $audi->id)
            ->assertSee('Audi Models')
            ->assertSee('2 Models')
            ->assertSee('A5')
            ->assertSee('2,500,000 EGP')
            ->assertSee('Offers')
            ->assertSee('Q8')
            ->assertSee('Wishing List')
            ->assertDontSee('6,222,222')
            ->assertDontSee('HiddenRS')
            ->assertDontSee('StoppedTT')
            ->assertDontSee('BMW-X5-2026')
            ->assertDontSee('Select a model to see available inventory.')
            // 2. Clicking a model card selects it and displays its sales code & pricing
            ->call('selectModel', 'A5')
            ->assertSet('selectedModelName', 'A5')
            ->assertSee('AUDI-A5-SPORT')
            ->assertSee('2,500,000.00')
            ->assertSee('All Audi Models')
            ->assertSee($audiA5->sales_portal_url, false)
            // 3. Clearing the model returns to Audi's inline models grid
            ->call('clearModel')
            ->assertSet('selectedBrand', $audi->id)
            ->assertSet('selectedModelName', null)
            ->assertSee('Audi Models')
            ->assertSee('Q8')
            // 4. Clearing all filters returns to the brands overview
            ->call('clearFilters')
            ->assertSet('selectedBrand', null)
            ->assertSet('selectedModelName', null)
            ->assertSee('BMW')
            ->assertSee('View Models');

        $this->assertNotNull($component);
    }

    public function test_selecting_brand_without_visible_models_shows_empty_state(): void
    {
        $emptyBrand = Brand::create(['name' => 'MG']);

        $this->actingAs($this->salesUser, 'sales');

        Livewire::test(QuickFilter::class)
            ->set('selectedBrand', $emptyBrand->id)
            ->assertOk()
            ->assertSee('MG Models')
            ->assertSee('No Models Available')
            ->assertSee('All Brands');
    }
}
