<?php

namespace Tests\Feature;

use App\Filament\Resources\PriceEntryResource;
use App\Filament\Resources\PriceEntryResource\Pages\ListPriceEntries;
use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PriceEntryColumnFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected Brand $audi;

    protected Brand $bmw;

    protected Brand $mg;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $guard = config('auth.defaults.guard', 'web');
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);

        foreach (['ViewAny:PriceEntry', 'View:PriceEntry', 'Update:PriceEntry'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => $guard]);
        }

        $this->superAdmin = User::factory()->create(['username' => 'pe_filter_super']);
        $this->superAdmin->assignRole($superAdminRole);

        $this->audi = Brand::create(['name' => 'Audi']);
        $this->bmw  = Brand::create(['name' => 'BMW']);
        $this->mg   = Brand::create(['name' => 'MG']);
    }

    public function test_excel_style_searchable_dropdown_filters_work_across_all_columns(): void
    {
        // 1. Conflicted Audi A5 (car official_price differs from PriceEntry official_price)
        $audiCar = Car::create([
            'crm_id'           => 'CRM-AUDI-100',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'A5',
            'model_sales_code' => 'AUDI-A5-SPORT-2026',
            'year'             => 2026,
            'official_price'   => 2_100_000,
            'crm_hold_status'  => 'NO',
        ]);

        $audiEntry = PriceEntry::create([
            'car_id'           => $audiCar->id,
            'crm_id'           => 'CRM-AUDI-100',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'A5',
            'model_sales_code' => 'AUDI-A5-SPORT-2026',
            'year'             => 2026,
            'official_price'   => 2_000_000, // Mismatch vs Car 2,100,000 -> Conflict!
            'execution_price'  => 2_200_000, // max_selling_price auto-computed = 2,100,000.00
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'          => 'cash_offer',
                    'title'       => 'Cash Offer',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -25_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        // 2. Synced BMW X5 (no conflict, Wishing List, fallback car CRM ID, no offers)
        $bmwCar = Car::create([
            'crm_id'           => 'CRM-BMW-200',
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-LUX-2026',
            'year'             => 2026,
            'official_price'   => 4_500_000,
            'crm_hold_status'  => 'Wishing List',
        ]);

        $bmwEntry = PriceEntry::create([
            'car_id'           => $bmwCar->id,
            'crm_id'           => null, // Falls back to Car's CRM-BMW-200
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-LUX-2026',
            'year'             => 2026,
            'official_price'   => 4_500_000,
            'execution_price'  => 4_700_000, // max_selling_price = 4,700,000.00
            'hold_status'      => 'Wishing List',
            'offers'           => [],
        ]);

        // 3. Standalone MG 5 (no Car, STOP status, lower price)
        $mgEntry = PriceEntry::create([
            'crm_id'           => 'CRM-MG-300',
            'brand_id'         => $this->mg->id,
            'model_name'       => 'MG 5',
            'model_sales_code' => 'MG-5-COMFORT-2026',
            'year'             => 2026,
            'official_price'   => 950_000,
            'execution_price'  => 1_000_000, // max_selling_price = 997,500.00
            'hold_status'      => 'STOP',
            'offers'           => null,
        ]);

        $this->actingAs($this->superAdmin);

        // Verify distinct dropdown options are formatted cleanly and include car CRM fallback
        $crmOptions = PriceEntryResource::getCrmIdFilterOptions();
        $this->assertArrayHasKey('CRM-AUDI-100', $crmOptions);
        $this->assertArrayHasKey('CRM-BMW-200', $crmOptions);
        $this->assertArrayHasKey('CRM-MG-300', $crmOptions);

        $officialPriceOptions = PriceEntryResource::getPriceFilterOptions('official_price');
        $this->assertSame('2,000,000.00 EGP', $officialPriceOptions['2000000.00'] ?? null);
        $this->assertSame('4,500,000.00 EGP', $officialPriceOptions['4500000.00'] ?? null);

        $maxPriceOptions = PriceEntryResource::getPriceFilterOptions('max_selling_price');
        $this->assertSame('2,100,000.00 EGP', $maxPriceOptions['2100000.00'] ?? null);

        // Brand multi-select dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$audiEntry, $bmwEntry, $mgEntry])
            ->filterTable('brand', [$this->audi->id, $this->mg->id])
            ->assertCanSeeTableRecords([$audiEntry, $mgEntry])
            ->assertCanNotSeeTableRecords([$bmwEntry]);

        // Model multi-select dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->filterTable('model_name', ['X5'])
            ->assertCanSeeTableRecords([$bmwEntry])
            ->assertCanNotSeeTableRecords([$audiEntry, $mgEntry]);

        // Sales Code multi-select dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->filterTable('model_sales_code', ['AUDI-A5-SPORT-2026', 'MG-5-COMFORT-2026'])
            ->assertCanSeeTableRecords([$audiEntry, $mgEntry])
            ->assertCanNotSeeTableRecords([$bmwEntry]);

        // CRM ID multi-select dropdown filter (includes fallback cars.crm_id)
        Livewire::test(ListPriceEntries::class)
            ->filterTable('crm_id', ['CRM-BMW-200'])
            ->assertCanSeeTableRecords([$bmwEntry])
            ->assertCanNotSeeTableRecords([$audiEntry, $mgEntry]);

        // Hold multi-select dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->filterTable('hold_status', ['Wishing List', 'STOP'])
            ->assertCanSeeTableRecords([$bmwEntry, $mgEntry])
            ->assertCanNotSeeTableRecords([$audiEntry]);

        // Conflict searchable dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->filterTable('conflict', true)
            ->assertCanSeeTableRecords([$audiEntry])
            ->assertCanNotSeeTableRecords([$bmwEntry, $mgEntry])
            ->filterTable('conflict', false)
            ->assertCanSeeTableRecords([$bmwEntry, $mgEntry])
            ->assertCanNotSeeTableRecords([$audiEntry]);

        // Official Price searchable dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->filterTable('official_price', ['2000000.00'])
            ->assertCanSeeTableRecords([$audiEntry])
            ->assertCanNotSeeTableRecords([$bmwEntry, $mgEntry]);

        // Total Retail Price (execution_price) searchable dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->filterTable('execution_price', ['4700000.00', '1000000.00'])
            ->assertCanSeeTableRecords([$bmwEntry, $mgEntry])
            ->assertCanNotSeeTableRecords([$audiEntry]);

        // Retail Price "5%" (max_selling_price) searchable dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->filterTable('max_selling_price', ['2100000.00'])
            ->assertCanSeeTableRecords([$audiEntry])
            ->assertCanNotSeeTableRecords([$bmwEntry, $mgEntry]);

        // Has Offers searchable dropdown filter
        Livewire::test(ListPriceEntries::class)
            ->filterTable('has_offers', true)
            ->assertCanSeeTableRecords([$audiEntry])
            ->assertCanNotSeeTableRecords([$bmwEntry, $mgEntry])
            ->filterTable('has_offers', false)
            ->assertCanSeeTableRecords([$bmwEntry, $mgEntry])
            ->assertCanNotSeeTableRecords([$audiEntry]);

        // Header-attached Excel UI assertions:
        // - Separate top Filters panel is NOT rendered
        // - All column headers use searchable dropdown triggers (no plain text/range inputs)
        // - Livewire `applyColumnFilter` / `clearColumnFilter` work cleanly with sorting
        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertDontSee('fi-ta-filters-above-content-ctn', false)
            ->assertDontSee('data-excel-filter-mode="text"', false)
            ->assertDontSee('data-excel-filter-mode="range"', false)
            ->assertSee('data-excel-filter-trigger="conflict"', false)
            ->assertSee('data-excel-filter-trigger="crm_id"', false)
            ->assertSee('data-excel-filter-trigger="model_name"', false)
            ->assertSee('data-excel-filter-trigger="model_sales_code"', false)
            ->assertSee('data-excel-filter-trigger="brand"', false)
            ->assertSee('data-excel-filter-trigger="official_price"', false)
            ->assertSee('data-excel-filter-trigger="execution_price"', false)
            ->assertSee('data-excel-filter-trigger="max_selling_price"', false)
            ->assertSee('data-excel-filter-trigger="hold_status"', false)
            ->call('applyColumnFilter', 'nonexistent_filter', ['values' => ['hack']])
            ->assertCanSeeTableRecords([$audiEntry, $bmwEntry, $mgEntry])
            ->call('applyColumnFilter', 'model_sales_code', ['values' => ['AUDI-A5-SPORT-2026']])
            ->assertCanSeeTableRecords([$audiEntry])
            ->assertCanNotSeeTableRecords([$bmwEntry, $mgEntry])
            ->call('clearColumnFilter', 'model_sales_code')
            ->assertCanSeeTableRecords([$audiEntry, $bmwEntry, $mgEntry])
            ->call('applyColumnFilter', 'official_price', ['values' => ['4500000.00']])
            ->assertCanSeeTableRecords([$bmwEntry])
            ->assertCanNotSeeTableRecords([$audiEntry, $mgEntry])
            ->call('clearColumnFilter', 'official_price')
            ->sortTable('official_price', 'desc')
            ->assertCanSeeTableRecords([$bmwEntry, $audiEntry, $mgEntry], inOrder: true);
    }

    public function test_column_dropdown_options_and_filters_respect_brand_scoping_and_hide_stop_entries(): void
    {
        $bmRole = Role::firstOrCreate(['name' => 'Brand Manager', 'guard_name' => 'web']);
        $bmRole->givePermissionTo(['ViewAny:PriceEntry', 'View:PriceEntry']);

        $brandManager = User::factory()->create(['username' => 'bm_filter_scoped']);
        $brandManager->assignRole($bmRole);
        $brandManager->brands()->attach($this->audi->id);

        $audiVisible = PriceEntry::create([
            'crm_id'           => 'CRM-BM-AUDI-1',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'A3',
            'model_sales_code' => 'AUDI-A3-OK',
            'year'             => 2026,
            'official_price'   => 1_900_000,
            'execution_price'  => 1_950_000,
            'hold_status'      => 'NO',
        ]);

        $audiStopped = PriceEntry::create([
            'crm_id'           => 'CRM-BM-AUDI-STOP',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'R8',
            'model_sales_code' => 'AUDI-R8-STOP',
            'year'             => 2026,
            'official_price'   => 9_000_000,
            'execution_price'  => 9_200_000,
            'hold_status'      => 'STOP',
        ]);

        $bmwOtherBrand = PriceEntry::create([
            'crm_id'           => 'CRM-BM-BMW-1',
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X3',
            'model_sales_code' => 'BMW-X3-OTHER',
            'year'             => 2026,
            'official_price'   => 3_500_000,
            'execution_price'  => 3_600_000,
            'hold_status'      => 'NO',
        ]);

        $this->actingAs($brandManager);

        // Dropdown options themselves must NEVER leak unassigned brands or STOP entries
        $this->assertSame([$this->audi->id => 'Audi'], PriceEntryResource::getBrandFilterOptions());
        $this->assertSame(['A3' => 'A3'], PriceEntryResource::getModelFilterOptions());
        $this->assertSame(['AUDI-A3-OK' => 'AUDI-A3-OK'], PriceEntryResource::getSalesCodeFilterOptions());
        $this->assertSame(['CRM-BM-AUDI-1' => 'CRM-BM-AUDI-1'], PriceEntryResource::getCrmIdFilterOptions());
        $this->assertArrayHasKey('1900000.00', PriceEntryResource::getPriceFilterOptions('official_price'));
        $this->assertArrayNotHasKey('9000000.00', PriceEntryResource::getPriceFilterOptions('official_price'));
        $this->assertArrayNotHasKey('3500000.00', PriceEntryResource::getPriceFilterOptions('official_price'));
        $this->assertArrayNotHasKey('STOP', PriceEntryResource::getHoldStatusFilterOptions());

        // Attempting to filter by BMW brand, STOP hold_status, or hidden sales code yields 0 unauthorized rows
        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$audiVisible])
            ->assertCanNotSeeTableRecords([$audiStopped, $bmwOtherBrand])
            ->filterTable('brand', [$this->bmw->id])
            ->assertCanNotSeeTableRecords([$audiVisible, $audiStopped, $bmwOtherBrand])
            ->resetTableFilters()
            ->filterTable('model_sales_code', ['AUDI-R8-STOP', 'BMW-X3-OTHER'])
            ->assertCanNotSeeTableRecords([$audiVisible, $audiStopped, $bmwOtherBrand])
            ->resetTableFilters()
            ->filterTable('hold_status', ['STOP'])
            ->assertCanNotSeeTableRecords([$audiVisible, $audiStopped, $bmwOtherBrand]);

        // On-demand `loadExcelFilterOptions()` strictly obeys brand scoping & hides STOP entries
        $salesCodeItems = Livewire::test(ListPriceEntries::class)
            ->call('loadExcelFilterOptions', 'model_sales_code')
            ->effects['returns'][0] ?? [];
        $salesCodeValues = array_column($salesCodeItems, 'value');
        $this->assertContains('AUDI-A3-OK', $salesCodeValues);
        $this->assertNotContains('AUDI-R8-STOP', $salesCodeValues);
        $this->assertNotContains('BMW-X3-OTHER', $salesCodeValues);
    }

    public function test_toggling_columns_keeps_livewire_snapshot_lightweight_without_payload_too_large(): void
    {
        // Seed 80 distinct entries to verify snapshot size stays O(1) and does NOT grow with catalog size
        for ($i = 1; $i <= 80; $i++) {
            PriceEntry::create([
                'crm_id'           => "CRM-BULK-{$i}",
                'brand_id'         => $this->audi->id,
                'model_name'       => "Model {$i}",
                'model_sales_code' => "AUDI-CODE-{$i}-RETAIL-2026",
                'year'             => 2026,
                'official_price'   => 1_000_000 + ($i * 10_000),
                'execution_price'  => 1_050_000 + ($i * 10_000),
                'hold_status'      => 'NO',
            ]);
        }

        $this->actingAs($this->superAdmin);

        $component = Livewire::test(ListPriceEntries::class)->assertOk();

        // Snapshot must remain well below 100 KB even with 80 distinct options per column
        $snapshotBytes = strlen(json_encode($component->snapshot));
        $this->assertLessThan(100 * 1024, $snapshotBytes, "Expected lightweight snapshot < 100KB, got {$snapshotBytes} bytes.");

        // Lazy-loading options via Livewire returns all 80 distinct sales codes on demand
        $loadedOptions = $component->call('loadExcelFilterOptions', 'model_sales_code')->effects['returns'][0] ?? [];
        $this->assertCount(80, $loadedOptions);

        // Simulate clicking "Apply columns" in Filament's Columns Manager (toggle columns on/off)
        $columns = $component->get('tableColumns');
        $this->assertIsArray($columns);
        foreach ($columns as &$col) {
            if (($col['name'] ?? null) === 'protection_3m_price') {
                $col['isToggled'] = true;
            }
            if (($col['name'] ?? null) === 'updated_at') {
                $col['isToggled'] = true;
            }
            if (($col['name'] ?? null) === 'official_price') {
                $col['isToggled'] = false;
            }
        }
        unset($col);

        $component
            ->call('applyTableColumnManager', $columns)
            ->assertOk()
            ->assertHasNoErrors();

        $afterSnapshotBytes = strlen(json_encode($component->snapshot));
        $this->assertLessThan(100 * 1024, $afterSnapshotBytes);
    }
}
