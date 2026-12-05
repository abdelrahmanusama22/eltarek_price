<?php

namespace Tests\Feature;

use App\Filament\Imports\PriceEntryImporter;
use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Services\CrmPriceSyncService;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrmPriceSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_sync_persists_full_crm_record_when_cars_table_is_empty(): void
    {
        $this->assertSame(0, Car::count());
        $this->assertSame(0, Brand::count());

        $result = CrmPriceSyncService::syncRow([
            'crm_id'           => 'CRM-1001',
            'brand'            => 'Volkswagen',
            'model_name'       => 'Tiguan',
            'model_sales_code' => 'VW-TIGUAN-2026',
            'year'             => 2026,
            'official_price'   => 2_000_000,
            'execution_price'  => 2_200_000,
            'hold_status'      => 'NO',
        ]);

        $this->assertSame('created', $result['status']);
        $this->assertNotNull($result['entry']);
        $this->assertTrue($result['car_linked']);

        $entry = $result['entry']->fresh();
        $this->assertSame('CRM-1001', $entry->crm_id);
        $this->assertSame('VW-TIGUAN-2026', $entry->model_sales_code);
        $this->assertSame('Tiguan', $entry->model_name);
        $this->assertEquals(2_000_000.00, (float) $entry->official_price);
        $this->assertEquals(2_200_000.00, (float) $entry->execution_price);
        // 5% ceiling = 2,100,000; 3M = 100,000
        $this->assertEquals(2_100_000.00, (float) $entry->max_selling_price);
        $this->assertEquals(100_000.00, (float) $entry->protection_3m_price);

        $this->assertSame(1, Brand::where('name', 'Volkswagen')->count());
        $this->assertSame(1, Car::where('crm_id', 'CRM-1001')->count());
        $this->assertSame(Car::where('crm_id', 'CRM-1001')->value('id'), $entry->car_id);
    }

    public function test_sync_persists_minimal_crm_id_only_record_when_cars_table_is_empty(): void
    {
        $this->assertSame(0, Car::count());

        // Minimal CRM payload without model_sales_code or model_name
        $created = CrmPriceSyncService::syncRow([
            'crm_id'          => 'CRM-ONLY-99',
            'official_price'  => 1_500_000,
            'execution_price' => 1_550_000,
        ]);

        $this->assertSame('created', $created['status']);
        $this->assertFalse($created['car_linked']);
        $this->assertNull($created['entry']->car_id);
        $this->assertSame('CRM-ONLY-99', $created['entry']->crm_id);
        $this->assertSame(0, Car::count());
        $this->assertSame(1, PriceEntry::count());

        // Re-syncing the same CRM ID updates the existing row in-place without duplicates
        $updated = CrmPriceSyncService::syncRow([
            'crm_id'          => 'CRM-ONLY-99',
            'official_price'  => 1_600_000,
            'execution_price' => 1_650_000,
        ]);

        $this->assertSame('updated', $updated['status']);
        $this->assertSame($created['entry']->id, $updated['entry']->id);
        $this->assertSame(1, PriceEntry::count());
        $this->assertEquals(1_600_000.00, (float) $updated['entry']->fresh()->official_price);
    }

    public function test_sync_succeeds_after_car_record_is_hard_deleted(): void
    {
        $first = CrmPriceSyncService::syncRow([
            'crm_id'           => 'CRM-DEL-55',
            'brand'            => 'Audi',
            'model_name'       => 'A5',
            'model_sales_code' => 'AUDI-A5-2025',
            'year'             => 2025,
            'official_price'   => 2_500_000,
            'execution_price'  => 2_600_000,
        ]);

        $entryId = $first['entry']->id;

        // Hard-delete all cars (simulating cleared/deleted cars table)
        Car::query()->delete();
        $this->assertSame(0, Car::count());
        $this->assertNull(PriceEntry::find($entryId)->car_id);

        // Sync updated CRM pricing by crm_id while cars is empty
        $resynced = CrmPriceSyncService::syncRow([
            'crm_id'          => 'CRM-DEL-55',
            'official_price'  => 2_700_000,
            'execution_price' => 2_850_000,
        ]);

        $this->assertSame('updated', $resynced['status']);
        $this->assertSame($entryId, $resynced['entry']->id);
        $this->assertSame(1, PriceEntry::count());

        $fresh = PriceEntry::find($entryId);
        $this->assertEquals(2_700_000.00, (float) $fresh->official_price);
        $this->assertEquals(2_850_000.00, (float) $fresh->execution_price);
        $this->assertSame('CRM-DEL-55', $fresh->crm_id);
        // Car was safely recreated and re-linked from preserved entry identity
        $this->assertNotNull($fresh->car_id);
        $this->assertSame(1, Car::where('crm_id', 'CRM-DEL-55')->count());
    }

    public function test_price_entry_importer_resolves_by_crm_id_when_cars_is_empty(): void
    {
        $this->assertSame(0, Car::count());

        $brand = Brand::create(['name' => 'BMW']);
        $existing = PriceEntry::create([
            'crm_id'           => 'CRM-IMP-77',
            'brand_id'         => $brand->id,
            'model_name'       => '320i',
            'model_sales_code' => 'BMW-320I-2026',
            'year'             => 2026,
            'official_price'   => 3_000_000,
            'execution_price'  => 3_100_000,
            'hold_status'      => 'NO',
        ]);

        // Importer with ONLY crm_id (no model_sales_code, empty cars table)
        $import = new Import();
        $importer = new PriceEntryImporter($import, ['crm_id' => 'crm_id'], []);

        $ref = new \ReflectionProperty($importer, 'data');
        $ref->setValue($importer, ['crm_id' => 'CRM-IMP-77', 'model_sales_code' => null]);

        $resolved = $importer->resolveRecord();
        $this->assertNotNull($resolved);
        $this->assertTrue($resolved->exists);
        $this->assertSame($existing->id, $resolved->id);

        // New CRM ID with empty cars table resolves a new PriceEntry instance cleanly
        $ref->setValue($importer, ['crm_id' => 'CRM-IMP-NEW', 'model_sales_code' => null]);
        $resolvedNew = $importer->resolveRecord();
        $this->assertNotNull($resolvedNew);
        $this->assertFalse($resolvedNew->exists);
        $this->assertSame('CRM-IMP-NEW', $resolvedNew->crm_id);
    }

    public function test_sync_batch_reports_counts_and_catalog_export_includes_carless_entries(): void
    {
        $batch = CrmPriceSyncService::syncBatch([
            [
                'crm_id'          => 'CRM-B-1',
                'brand'           => 'Chery',
                'model_name'      => 'Tiggo 7',
                'official_price'  => 900_000,
                'execution_price' => 920_000,
            ],
            [
                'crm_id'          => 'CRM-B-1', // updates the first row
                'official_price'  => 910_000,
                'execution_price' => 930_000,
            ],
            [
                // Missing both crm_id and model_sales_code -> skipped cleanly
                'official_price' => 500_000,
            ],
        ], autoCreateCar: false);

        $this->assertSame(1, $batch['created']);
        $this->assertSame(1, $batch['updated']);
        $this->assertSame(1, $batch['skipped']);
        $this->assertCount(1, $batch['errors']);
        $this->assertStringContainsString('جديد: 1', $batch['summary']);
        $this->assertStringContainsString('محدّث: 1', $batch['summary']);
        $this->assertSame(0, Car::count());

        // Catalog export API still returns the car-less PriceEntry cleanly when authenticated
        config(['services.catalog_export.token' => 'test-catalog-sync-secret']);
        $response = $this->withToken('test-catalog-sync-secret')->getJson('/api/export-catalog');
        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.0.brand_name', 'Chery');
        $response->assertJsonPath('data.0.trims.0.crm_id', 'CRM-B-1');
        $response->assertJsonPath('data.0.trims.0.price_egp', 910000);
    }
}
