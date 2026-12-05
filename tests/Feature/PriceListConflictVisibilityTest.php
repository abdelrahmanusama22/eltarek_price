<?php

namespace Tests\Feature;

use App\Exports\DynamicPriceListExport;
use App\Exports\PriceEntriesExport;
use App\Filament\Resources\PriceEntryResource;
use App\Livewire\Sales\QuickFilter;
use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PriceListConflictVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected SalesUser $salesUser;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->salesUser = SalesUser::forceCreate([
            'name'        => 'Sales Rep',
            'email'       => 'sales@eltarek.test',
            'username'    => 'salesrep',
            'password'    => 'password123',
            'is_approved' => true,
        ]);
    }

    public function test_conflicted_price_entry_remains_visible_across_sales_portal_and_preserves_conflict_badge(): void
    {
        $brand = Brand::create(['name' => 'Audi']);

        $car = Car::create([
            'crm_id'           => 'CRM-AUDI-1',
            'brand_id'         => $brand->id,
            'model_name'       => 'A5 Old CRM Name',
            'model_sales_code' => 'AUDI-A5-ADV-2025',
            'year'             => 2025,
            'official_price'   => 2_400_000,
            'crm_hold_status'  => 'NO',
        ]);

        // PriceEntry intentionally conflicts with Car on official_price and model_name
        $entry = PriceEntry::create([
            'car_id'           => $car->id,
            'crm_id'           => 'CRM-AUDI-1',
            'brand_id'         => $brand->id,
            'model_name'       => 'A5',
            'model_sales_code' => 'AUDI-A5-ADV-2025',
            'year'             => 2025,
            'official_price'   => 2_500_000,
            'execution_price'  => 2_700_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'          => 'cash_discount',
                    'title'       => 'Cash Discount',
                    'price_basis' => PriceEntry::OFFER_BASIS_OFFICIAL,
                    'offer_type'  => 'fixed',
                    'value'       => 50_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        $entry->load('car');
        $this->assertTrue($entry->has_conflict);
        $this->assertStringContainsString('Official Price', $entry->conflict_summary);
        $this->assertStringContainsString('Model Name', $entry->conflict_summary);

        // 1. Brand models listing shows the PriceEntry's model
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.brand', $brand))
            ->assertOk()
            ->assertSee('A5');

        // 2. Model sales codes page includes the conflicted row with pricing, offer indicator, and conflict badge
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.models', ['brand' => $brand->id, 'model_name' => 'A5']))
            ->assertOk()
            ->assertSee('AUDI-A5-ADV-2025')
            ->assertSee('CRM Sync Review')
            ->assertSee('2,700,000')
            ->assertSee('Special Offers Available');

        // 3. Offers page includes the conflicted row with conflict badge
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.offers'))
            ->assertOk()
            ->assertSee('AUDI-A5-ADV-2025')
            ->assertSee('Cash Discount')
            ->assertSee('CRM Sync Review');

        // 4. Car Price Detail page renders conflicted row with conflict badge and pricing intact
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.price', $car))
            ->assertOk()
            ->assertSee('AUDI-A5-ADV-2025')
            ->assertSee('CRM Sync Review')
            ->assertSee('2,500,000');

        // 5. QuickFilter Livewire component lists the model and returns the conflicted entry
        $this->actingAs($this->salesUser, 'sales');
        Livewire::test(QuickFilter::class, ['brands' => Brand::all()])
            ->set('selectedBrand', (string) $brand->id)
            ->assertSee('A5')
            ->set('selectedModelName', 'A5')
            ->assertSee('AUDI-A5-ADV-2025')
            ->assertSee('CRM Sync Review');
    }

    public function test_carless_price_entry_remains_visible_across_sales_portal_and_detail_routes(): void
    {
        $brand = Brand::create(['name' => 'Volkswagen']);

        // Simulate cars table being empty / Car deleted
        $this->assertSame(0, Car::count());

        $entry = PriceEntry::create([
            'car_id'           => null,
            'crm_id'           => 'CRM-VW-777',
            'brand_id'         => $brand->id,
            'model_name'       => 'Tiguan',
            'model_sales_code' => 'VW-TIGUAN-RLINE-2026',
            'year'             => 2026,
            'official_price'   => 2_000_000,
            'execution_price'  => 2_150_000,
            'hold_status'      => 'NO',
        ]);

        $this->assertFalse($entry->has_conflict);
        $this->assertSame(route('sales.price-entry', $entry), $entry->sales_portal_url);

        // Brand -> Models -> Sales Codes
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.brand', $brand))
            ->assertOk()
            ->assertSee('Tiguan');

        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.models', ['brand' => $brand->id, 'model_name' => 'Tiguan']))
            ->assertOk()
            ->assertSee('VW-TIGUAN-RLINE-2026')
            ->assertSee(route('sales.price-entry', $entry));

        // Direct fallback price detail page renders without a Car row
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.price-entry', $entry))
            ->assertOk()
            ->assertSee('VW-TIGUAN-RLINE-2026')
            ->assertSee('Volkswagen')
            ->assertSee('2,000,000');

        // Cashback calculator accepts ?price_entry= fallback cleanly
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.cashback-calculator', ['price_entry' => $entry->id]))
            ->assertOk()
            ->assertSee('VW-TIGUAN-RLINE-2026');

        // QuickFilter finds car-less entry
        $this->actingAs($this->salesUser, 'sales');
        Livewire::test(QuickFilter::class, ['brands' => Brand::all()])
            ->set('selectedBrand', (string) $brand->id)
            ->set('selectedModelName', 'Tiguan')
            ->assertSee('VW-TIGUAN-RLINE-2026');
    }

    public function test_dynamic_and_standard_price_list_exports_include_conflicted_synced_and_carless_rows(): void
    {
        $brand = Brand::create(['name' => 'BMW']);

        // 1. Conflicted entry
        $conflictedCar = Car::create([
            'crm_id'           => 'CRM-BMW-1',
            'brand_id'         => $brand->id,
            'model_name'       => 'X3',
            'model_sales_code' => 'BMW-X3-2026',
            'year'             => 2026,
            'official_price'   => 3_000_000,
            'crm_hold_status'  => 'NO',
        ]);
        $conflictedEntry = PriceEntry::create([
            'car_id'           => $conflictedCar->id,
            'crm_id'           => 'CRM-BMW-1',
            'brand_id'         => $brand->id,
            'model_name'       => 'X3',
            'model_sales_code' => 'BMW-X3-2026',
            'year'             => 2026,
            'official_price'   => 3_200_000, // conflicts with Car's 3,000,000
            'execution_price'  => 3_400_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'          => 'promo_1',
                    'title'       => 'Summer Promo',
                    'price_basis' => PriceEntry::OFFER_BASIS_OFFICIAL,
                    'offer_type'  => 'fixed',
                    'value'       => -100_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        // 2. Synced (non-conflicted) entry
        $syncedCar = Car::create([
            'crm_id'           => 'CRM-BMW-2',
            'brand_id'         => $brand->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-2026',
            'year'             => 2026,
            'official_price'   => 4_500_000,
            'crm_hold_status'  => 'NO',
        ]);
        $syncedEntry = PriceEntry::create([
            'car_id'           => $syncedCar->id,
            'crm_id'           => 'CRM-BMW-2',
            'brand_id'         => $brand->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-2026',
            'year'             => 2026,
            'official_price'   => 4_500_000,
            'execution_price'  => 4_700_000,
            'hold_status'      => 'NO',
        ]);

        // 3. Car-less entry
        $carlessEntry = PriceEntry::create([
            'car_id'           => null,
            'crm_id'           => 'CRM-BMW-3',
            'brand_id'         => $brand->id,
            'model_name'       => '320i',
            'model_sales_code' => 'BMW-320I-2026',
            'year'             => 2026,
            'official_price'   => 2_100_000,
            'execution_price'  => 2_200_000,
            'hold_status'      => 'NO',
        ]);

        // DynamicPriceListExport includes ALL 3 rows and flags conflict status without hiding rows
        $dynamicExport = new DynamicPriceListExport();
        $rows = $dynamicExport->query()->get();

        $this->assertCount(3, $rows);
        $this->assertEqualsCanonicalizing(
            [$conflictedEntry->id, $syncedEntry->id, $carlessEntry->id],
            $rows->pluck('id')->all()
        );

        $mappedByCode = [];
        foreach ($rows as $row) {
            $mapped = $dynamicExport->map($row);
            $mappedByCode[$mapped[2]] = $mapped;
        }

        // Column index 6 = Conflict Status, index 7 = Summer Promo offer price
        $this->assertStringStartsWith('Conflict:', $mappedByCode['BMW-X3-2026'][6]);
        $this->assertStringContainsString('Official Price', $mappedByCode['BMW-X3-2026'][6]);
        $this->assertSame('3100000.00', $mappedByCode['BMW-X3-2026'][7]);

        $this->assertSame('OK', $mappedByCode['BMW-X5-2026'][6]);
        $this->assertSame('OK', $mappedByCode['BMW-320I-2026'][6]);

        // Standard PriceEntriesExport also includes all 3 rows
        $standardExport = new PriceEntriesExport();
        $this->assertCount(3, $standardExport->query()->get());
    }

    public function test_filament_price_entry_resource_query_includes_conflicted_records_with_role_scoping(): void
    {
        $superAdminRole = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
        $brandManagerRole = Role::create(['name' => 'brand_manager', 'guard_name' => 'web']);

        $brand = Brand::create(['name' => 'Mercedes']);

        $car = Car::create([
            'crm_id'           => 'CRM-MB-1',
            'brand_id'         => $brand->id,
            'model_name'       => 'C200',
            'model_sales_code' => 'MB-C200-2026',
            'year'             => 2026,
            'official_price'   => 3_500_000,
            'crm_hold_status'  => 'NO',
        ]);

        $conflictedActive = PriceEntry::create([
            'car_id'           => $car->id,
            'crm_id'           => 'CRM-MB-1',
            'brand_id'         => $brand->id,
            'model_name'       => 'C200',
            'model_sales_code' => 'MB-C200-2026',
            'year'             => 2026,
            'official_price'   => 3_750_000, // conflict
            'execution_price'  => 3_900_000,
            'hold_status'      => 'NO',
        ]);

        $stoppedEntry = PriceEntry::create([
            'car_id'           => null,
            'crm_id'           => 'CRM-MB-STOP',
            'brand_id'         => $brand->id,
            'model_name'       => 'E200',
            'model_sales_code' => 'MB-E200-STOP',
            'year'             => 2026,
            'official_price'   => 4_500_000,
            'execution_price'  => 4_700_000,
            'hold_status'      => 'STOP',
        ]);

        // Super admin sees both conflicted and STOP rows
        $admin = User::factory()->create();
        $admin->assignRole($superAdminRole);
        $this->actingAs($admin);

        $adminIds = PriceEntryResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($conflictedActive->id, $adminIds);
        $this->assertContains($stoppedEntry->id, $adminIds);

        // Brand manager sees conflicted active row for assigned brand, while STOP stays hidden
        $manager = User::factory()->create();
        $manager->assignRole($brandManagerRole);
        $manager->brands()->attach($brand->id);
        $this->actingAs($manager);

        $managerIds = PriceEntryResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($conflictedActive->id, $managerIds);
        $this->assertNotContains($stoppedEntry->id, $managerIds);
    }

    public function test_sales_price_detail_renders_pricing_when_car_id_is_null_or_stale_and_shows_empty_only_when_unpriced(): void
    {
        $brand = Brand::create(['name' => 'MG']);

        // 1. Car exists, and PriceEntry matches by model_sales_code with car_id = NULL
        //    (common after cars table is cleared & re-synced from CRM)
        $car = Car::create([
            'crm_id'           => 'CRM-MG-NULL-CARID',
            'brand_id'         => $brand->id,
            'model_name'       => 'MG 5',
            'model_sales_code' => 'MG-5-LUX-2026',
            'year'             => 2026,
            'official_price'   => 950_000,
            'crm_hold_status'  => 'NO',
        ]);

        $entry = PriceEntry::create([
            'car_id'           => null,
            'crm_id'           => 'CRM-MG-NULL-CARID',
            'brand_id'         => $brand->id,
            'model_name'       => 'MG 5',
            'model_sales_code' => 'MG-5-LUX-2026',
            'year'             => 2026,
            'official_price'   => 950_000,
            'execution_price'  => 995_000,
            'hold_status'      => 'NO',
            'available_colors' => [
                ['color_name' => 'ابيض', 'color_code' => '#FFFFFF', 'stock_count' => 3],
            ],
        ]);

        // Model card page renders execution price, color, and links to /sales/price/{car->id}
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.models', ['brand' => $brand->id, 'model_name' => 'MG 5']))
            ->assertOk()
            ->assertSee('MG-5-LUX-2026')
            ->assertSee('995,000')
            ->assertSee('ابيض')
            ->assertSee(route('sales.price', $car));

        // Clicking into /sales/price/{car->id} MUST render full pricing data (NOT "No Pricing Data")
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.price', $car))
            ->assertOk()
            ->assertDontSee('No Pricing Data')
            ->assertSee('MG-5-LUX-2026')
            ->assertSee('950,000')
            ->assertSee('ابيض');

        // Cashback calculator shortcut ?car={id} also resolves the PriceEntry cleanly
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.cashback-calculator', ['car' => $car->id]))
            ->assertOk()
            ->assertSee('995000');

        // 2. Fallback by crm_id when car_id is null AND model_sales_code differs
        $crmConflictCar = Car::create([
            'crm_id'           => 'CRM-MG-CODE-DRIFT',
            'brand_id'         => $brand->id,
            'model_name'       => 'ZS',
            'model_sales_code' => 'MG-ZS-CRM-CODE',
            'year'             => 2026,
            'official_price'   => 1_100_000,
            'crm_hold_status'  => 'NO',
        ]);

        PriceEntry::create([
            'car_id'           => null,
            'crm_id'           => 'CRM-MG-CODE-DRIFT',
            'brand_id'         => $brand->id,
            'model_name'       => 'ZS',
            'model_sales_code' => 'MG-ZS-LOCAL-CODE',
            'year'             => 2026,
            'official_price'   => 1_120_000,
            'execution_price'  => 1_180_000,
            'hold_status'      => 'NO',
        ]);

        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.price', $crmConflictCar))
            ->assertOk()
            ->assertDontSee('No Pricing Data')
            ->assertSee('1,120,000');

        // 3. Genuinely unpriced Car (no PriceEntry anywhere) STILL shows "No Pricing Data"
        $unpricedCar = Car::create([
            'crm_id'           => 'CRM-UNPRICED-99',
            'brand_id'         => $brand->id,
            'model_name'       => 'RX5',
            'model_sales_code' => 'MG-RX5-UNPRICED',
            'year'             => 2026,
            'official_price'   => 0,
            'crm_hold_status'  => 'NO',
        ]);

        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.price', $unpricedCar))
            ->assertOk()
            ->assertSee('No Pricing Data');
    }
}
