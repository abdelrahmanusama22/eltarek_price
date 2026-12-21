<?php

namespace Tests\Feature;

use App\Exports\PriceEntryBackupExport;
use App\Filament\Resources\PriceEntryResource\Pages\ListPriceEntries;
use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Models\PriceEntryBackup;
use App\Models\User;
use App\Policies\PriceEntryPolicy;
use App\Services\PriceEntryBackupService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PriceEntryBackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected Role $superAdminRole;

    protected Role $brandManagerRole;

    protected Role $offersOnlyRole;

    protected Brand $audi;

    protected Brand $bmw;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $guard = config('auth.defaults.guard', 'web');
        $this->superAdminRole   = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);
        $this->brandManagerRole = Role::firstOrCreate(['name' => 'Brand Manager', 'guard_name' => $guard]);
        $this->offersOnlyRole   = Role::firstOrCreate(['name' => PriceEntryPolicy::ROLE_DYNAMIC_OFFERS_EDITOR, 'guard_name' => $guard]);

        foreach ([
            'ViewAny:PriceEntry',
            'View:PriceEntry',
            'Create:PriceEntry',
            'Update:PriceEntry',
            'Delete:PriceEntry',
            'Restore:PriceEntry',
            PriceEntryPolicy::PERMISSION_UPDATE_DYNAMIC_OFFERS,
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => $guard]);
        }

        $this->superAdmin = User::factory()->create([
            'name'     => 'Backup Super Admin',
            'username' => 'backup_super_admin',
        ]);
        $this->superAdmin->assignRole($this->superAdminRole);

        $this->audi = Brand::create(['name' => 'Audi']);
        $this->bmw  = Brand::create(['name' => 'BMW']);
    }

    public function test_super_admin_can_create_snapshot_and_restore_deleted_and_corrupted_entries_with_safety_backup(): void
    {
        $audiCar = Car::create([
            'crm_id'           => 'CRM-BK-AUDI-1',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'Q5',
            'model_sales_code' => 'AUDI-Q5-BK-2026',
            'year'             => 2026,
            'official_price'   => 3_000_000,
            'crm_hold_status'  => 'NO',
        ]);

        $audiEntry = PriceEntry::create([
            'car_id'             => $audiCar->id,
            'crm_id'             => 'CRM-BK-AUDI-1',
            'brand_id'           => $this->audi->id,
            'model_name'         => 'Q5',
            'model_sales_code'   => 'AUDI-Q5-BK-2026',
            'year'               => 2026,
            'official_price'     => 3_000_000,
            'execution_price'    => 3_250_000,
            'is_manual_override' => true,
            'max_selling_price'  => 3_120_000,
            'protection_3m_price'=> 130_000,
            'hold_status'        => 'NO',
            'offers'             => [
                [
                    'id'          => 'cash_50k',
                    'title'       => 'Cash 50K Off',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -50_000,
                    'is_active'   => true,
                ],
            ],
            'available_colors'   => [
                ['color_name' => 'ابيض', 'color_code' => '#FFFFFF', 'stock_count' => 3],
            ],
        ]);

        $bmwEntry = PriceEntry::create([
            'crm_id'           => 'CRM-BK-BMW-2',
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-BK-2026',
            'year'             => 2026,
            'official_price'   => 5_000_000,
            'execution_price'  => 5_100_000,
            'hold_status'      => 'STOP',
        ]);

        $existingActivityCount = Activity::count();

        // 1. Create snapshot via Filament header action on ListPriceEntries
        $this->actingAs($this->superAdmin, 'web');

        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertActionVisible('create_backup')
            ->assertActionVisible('restore_backup')
            ->callAction('create_backup', [
                'label' => 'Before Q4 Pricing Update',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $backup = PriceEntryBackup::latest('id')->first();
        $this->assertNotNull($backup);
        $this->assertSame('Before Q4 Pricing Update', $backup->label);
        $this->assertSame(PriceEntryBackup::REASON_MANUAL, $backup->reason);
        $this->assertNull($backup->scope_brand_ids);
        $this->assertSame(2, $backup->records_count);
        $this->assertSame($this->superAdmin->id, $backup->created_by);
        $this->assertSame(64, strlen($backup->checksum));
        // Payload is hidden from JSON/array serialization
        $this->assertArrayNotHasKey('payload', $backup->toArray());

        // 2. Corrupt Audi price, hard-delete BMW entry, and insert a bogus entry
        $audiEntry->update([
            'official_price'     => 1_111_111,
            'execution_price'    => 1_222_222,
            'is_manual_override' => false,
            'offers'             => [],
        ]);
        $bmwId = $bmwEntry->id;
        $bmwEntry->delete();

        $bogusEntry = PriceEntry::create([
            'crm_id'           => 'CRM-BOGUS-999',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'Accidental Import',
            'model_sales_code' => 'BOGUS-999',
            'year'             => 2026,
            'official_price'   => 999_999,
            'execution_price'  => 999_999,
            'hold_status'      => 'NO',
        ]);

        $this->assertDatabaseMissing('price_entries', ['id' => $bmwId]);
        $this->assertDatabaseHas('price_entries', ['id' => $bogusEntry->id]);

        // 3. Restore via Filament header action
        Livewire::test(ListPriceEntries::class)
            ->callAction('restore_backup', [
                'backup_id'       => $backup->id,
                'confirm_restore' => true,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        // 4. Verify automatic pre_restore safety backup was created BEFORE live state was overwritten
        $safetyBackup = PriceEntryBackup::where('reason', PriceEntryBackup::REASON_PRE_RESTORE)
            ->latest('id')
            ->first();
        $this->assertNotNull($safetyBackup);
        $this->assertSame(2, $safetyBackup->records_count); // corrupted Audi + bogus entry

        // 5. Verify exact data recovery
        $restoredAudi = PriceEntry::find($audiEntry->id);
        $this->assertNotNull($restoredAudi);
        $this->assertEquals(3_000_000.00, (float) $restoredAudi->official_price);
        $this->assertEquals(3_250_000.00, (float) $restoredAudi->execution_price);
        $this->assertEquals(3_120_000.00, (float) $restoredAudi->max_selling_price);
        $this->assertEquals(130_000.00, (float) $restoredAudi->protection_3m_price);
        $this->assertTrue($restoredAudi->is_manual_override);
        $this->assertCount(1, $restoredAudi->offers);
        $this->assertSame('cash_50k', $restoredAudi->offers[0]['id']);
        $this->assertCount(1, $restoredAudi->available_colors);

        $restoredBmw = PriceEntry::find($bmwId);
        $this->assertNotNull($restoredBmw);
        $this->assertSame('BMW-X5-BK-2026', $restoredBmw->model_sales_code);
        $this->assertSame('STOP', $restoredBmw->hold_status);
        $this->assertEquals(5_100_000.00, (float) $restoredBmw->execution_price);

        // Bogus entry was removed
        $this->assertDatabaseMissing('price_entries', ['model_sales_code' => 'BOGUS-999']);

        // Existing activity logs remain intact and audit events were recorded
        $this->assertGreaterThan($existingActivityCount, Activity::count());
        $this->assertTrue(Activity::where('event', 'backup_created')->exists());
        $this->assertTrue(Activity::where('event', 'backup_restored')->exists());
    }

    public function test_brand_manager_scoped_backup_and_restore_never_touches_other_brands_or_stop_rows(): void
    {
        $audiAvailable = PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-AVAIL',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'A4',
            'model_sales_code' => 'AUDI-A4-SCOPED',
            'year'             => 2026,
            'official_price'   => 2_100_000,
            'execution_price'  => 2_200_000,
            'hold_status'      => 'NO',
        ]);

        $audiStop = PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-STOP',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'R8',
            'model_sales_code' => 'AUDI-R8-STOP',
            'year'             => 2026,
            'official_price'   => 9_000_000,
            'execution_price'  => 9_000_000,
            'hold_status'      => 'STOP',
        ]);

        $bmwEntry = PriceEntry::create([
            'crm_id'           => 'CRM-BMW-OTHER',
            'brand_id'         => $this->bmw->id,
            'model_name'       => '320i',
            'model_sales_code' => 'BMW-320I-SCOPED',
            'year'             => 2026,
            'official_price'   => 2_500_000,
            'execution_price'  => 2_600_000,
            'hold_status'      => 'NO',
        ]);

        $manager = User::factory()->create(['username' => 'audi_backup_mgr']);
        $manager->assignRole($this->brandManagerRole);
        $manager->givePermissionTo(['ViewAny:PriceEntry', 'Update:PriceEntry', 'Restore:PriceEntry']);
        $manager->brands()->sync([$this->audi->id]);

        $service = app(PriceEntryBackupService::class);

        // Super admin creates a full-table backup
        $fullBackup = $service->createSnapshot($this->superAdmin, null, PriceEntryBackup::REASON_MANUAL, 'Full Admin Snapshot');

        // Brand manager creates a snapshot -> automatically scoped ONLY to Audi (and excludes STOP)
        $scopedBackup = $service->createSnapshot($manager, null, PriceEntryBackup::REASON_MANUAL, 'Audi Manager Snapshot');
        $this->assertSame([$this->audi->id], $scopedBackup->scope_brand_ids);
        $this->assertSame(1, $scopedBackup->records_count);

        // Brand manager is DENIED from restoring the super_admin full backup
        $this->assertFalse(PriceEntryPolicy::canRestoreBackup($manager, $fullBackup));
        $this->expectExceptionOnce(AuthorizationException::class, function () use ($service, $fullBackup, $manager): void {
            $service->restoreSnapshot($fullBackup, $manager);
        });

        // Mutate Audi entry & independently update BMW entry
        $audiAvailable->update(['execution_price' => 1_500_000]);
        $bmwEntry->update(['execution_price' => 2_950_000]);

        // Manager restores their Audi-scoped snapshot -> Audi recovers, BMW & STOP stay untouched!
        $service->restoreSnapshot($scopedBackup, $manager);

        $this->assertEquals(2_200_000.00, (float) $audiAvailable->fresh()->execution_price);
        $this->assertEquals(2_950_000.00, (float) $bmwEntry->fresh()->execution_price);
        $this->assertDatabaseHas('price_entries', ['id' => $audiStop->id, 'hold_status' => 'STOP']);
    }

    public function test_unauthorized_users_are_blocked_and_checksum_and_retention_are_enforced(): void
    {
        // 1. Offers-only user cannot create or restore backups (neither in UI nor via service)
        $offersUser = User::factory()->create(['username' => 'offers_no_backup']);
        $offersUser->assignRole($this->offersOnlyRole);
        $offersUser->givePermissionTo([PriceEntryPolicy::PERMISSION_UPDATE_DYNAMIC_OFFERS]);
        $offersUser->brands()->sync([$this->audi->id]);

        $this->actingAs($offersUser, 'web');

        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertActionHidden('create_backup')
            ->assertActionHidden('restore_backup');

        $service = app(PriceEntryBackupService::class);
        $this->expectExceptionOnce(AuthorizationException::class, function () use ($service, $offersUser): void {
            $service->createSnapshot($offersUser);
        });

        // 2. Brand Manager WITHOUT Restore:PriceEntry can create backup, cannot restore
        $updateOnlyMgr = User::factory()->create(['username' => 'update_only_mgr']);
        $updateOnlyMgr->assignRole($this->brandManagerRole);
        $updateOnlyMgr->givePermissionTo(['ViewAny:PriceEntry', 'Update:PriceEntry']);
        $updateOnlyMgr->brands()->sync([$this->audi->id]);

        $this->actingAs($updateOnlyMgr, 'web');
        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertActionVisible('create_backup')
            ->assertActionHidden('restore_backup');

        // 3. Tampered payload fails checksum check safely
        $validBackup = $service->createSnapshot($this->superAdmin, null, PriceEntryBackup::REASON_MANUAL, 'Integrity Test');
        $validBackup->update(['payload' => '{"tampered":true}']);

        $this->expectExceptionOnce(RuntimeException::class, function () use ($service, $validBackup): void {
            $service->restoreSnapshot($validBackup->fresh(), $this->superAdmin);
        });

        // 4. Retention cap prunes oldest snapshots beyond configured limit
        config()->set('pricing.backup_retention', 3);
        PriceEntryBackup::query()->delete();

        $createdIds = [];
        for ($i = 1; $i <= 5; $i++) {
            $createdIds[] = $service->createSnapshot($this->superAdmin, null, PriceEntryBackup::REASON_MANUAL, "Snap {$i}")->id;
        }

        $remainingIds = PriceEntryBackup::query()->orderBy('id')->pluck('id')->all();
        $this->assertSame(array_slice($createdIds, -3), $remainingIds);
    }

    public function test_authorized_users_can_export_snapshot_as_excel_with_historical_data_scoping_and_formula_escaping(): void
    {
        $audiEntry = PriceEntry::create([
            'crm_id'           => 'CRM-EXP-AUDI',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'Q8',
            'model_sales_code' => 'AUDI-Q8-EXP',
            'year'             => 2026,
            'official_price'   => 4_000_000,
            'execution_price'  => 4_200_000,
            'hold_status'      => 'NO',
            'additional_info'  => '=HYPERLINK("http://evil.test","click")',
        ]);

        $bmwEntry = PriceEntry::create([
            'crm_id'           => 'CRM-EXP-BMW',
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X6',
            'model_sales_code' => 'BMW-X6-EXP',
            'year'             => 2026,
            'official_price'   => 6_000_000,
            'execution_price'  => 6_200_000,
            'hold_status'      => 'STOP',
        ]);

        $service = app(PriceEntryBackupService::class);
        $fullBackup = $service->createSnapshot($this->superAdmin, null, PriceEntryBackup::REASON_MANUAL, 'Pre-Mutation Snapshot');

        $manager = User::factory()->create(['username' => 'audi_export_mgr']);
        $manager->assignRole($this->brandManagerRole);
        $manager->givePermissionTo(['ViewAny:PriceEntry', 'Update:PriceEntry', 'Restore:PriceEntry']);
        $manager->brands()->sync([$this->audi->id]);

        $audiBackup = $service->createSnapshot($manager, null, PriceEntryBackup::REASON_MANUAL, 'Audi Export Snapshot');

        // Mutate live Audi row and hard-delete live BMW row AFTER snapshots were taken
        $audiEntry->update([
            'official_price'  => 1_234_567,
            'execution_price' => 1_234_567,
            'model_name'      => 'MUTATED-LIVE-NAME',
        ]);
        $bmwEntry->delete();

        // 1. Guest is redirected to admin login
        $this->get(route('admin.price-entries.backups.export', $fullBackup))
            ->assertRedirect(route('filament.admin.auth.login'));

        // 2. Offers-only user is forbidden (403)
        $offersUser = User::factory()->create(['username' => 'offers_export_denied']);
        $offersUser->assignRole($this->offersOnlyRole);
        $offersUser->givePermissionTo([PriceEntryPolicy::PERMISSION_UPDATE_DYNAMIC_OFFERS]);
        $this->actingAs($offersUser, 'web')
            ->get(route('admin.price-entries.backups.export', $audiBackup))
            ->assertForbidden();

        // 3. Brand manager WITHOUT Restore:PriceEntry is forbidden (403)
        $updateOnlyMgr = User::factory()->create(['username' => 'upd_only_export_denied']);
        $updateOnlyMgr->assignRole($this->brandManagerRole);
        $updateOnlyMgr->givePermissionTo(['ViewAny:PriceEntry', 'Update:PriceEntry']);
        $updateOnlyMgr->brands()->sync([$this->audi->id]);
        $this->actingAs($updateOnlyMgr, 'web')
            ->get(route('admin.price-entries.backups.export', $audiBackup))
            ->assertForbidden();

        // 4. Audi brand manager with Restore:PriceEntry is forbidden from exporting full-catalog snapshot (403)
        $this->actingAs($manager, 'web')
            ->get(route('admin.price-entries.backups.export', $fullBackup))
            ->assertForbidden();

        // 5. Render modal partial and confirm per-row Excel export link is present
        $renderedModal = view('filament.resources.price-entries.backups-list', [
            'backups' => $service->listAccessibleBackups($this->superAdmin),
        ])->render();
        $this->assertStringContainsString(route('admin.price-entries.backups.export', $fullBackup), $renderedModal);
        $this->assertStringContainsString('data-backup-export="' . $fullBackup->id . '"', $renderedModal);

        // 6. Super admin download exports historical snapshot rows (NOT mutated live rows) & neutralizes formulas
        Excel::fake();

        $expectedFilename = 'price_entries_backup_' . $fullBackup->id . '_' . $fullBackup->created_at->format('Y-m-d_His') . '.xlsx';

        $this->actingAs($this->superAdmin, 'web')
            ->get(route('admin.price-entries.backups.export', $fullBackup))
            ->assertOk();

        Excel::assertDownloaded($expectedFilename, function (PriceEntryBackupExport $export): bool {
            $collection = $export->collection();
            if ($collection->count() !== 2) {
                return false;
            }

            $mapped = $collection->map(fn ($row) => $export->map($row))->values()->all();

            // First row = historical Audi Q8 (4,000,000 / 4,200,000, NOT mutated 1,234,567) with escaped formula
            $audiRow = $mapped[0];
            $bmwRow  = $mapped[1];

            return $audiRow[3] === 'Q8'
                && (float) $audiRow[6] === 4_000_000.0
                && (float) $audiRow[7] === 4_200_000.0
                && str_starts_with((string) $audiRow[16], "'=HYPERLINK")
                // Second row = deleted BMW X6 still preserved in snapshot
                && $bmwRow[3] === 'X6'
                && (float) $bmwRow[6] === 6_000_000.0
                && $bmwRow[12] === 'STOP';
        });

        // 7. Authorized Audi brand manager CAN export their own Audi-scoped snapshot (1 row, no BMW/STOP)
        $audiFilename = 'price_entries_backup_' . $audiBackup->id . '_' . $audiBackup->created_at->format('Y-m-d_His') . '.xlsx';

        $this->actingAs($manager, 'web')
            ->get(route('admin.price-entries.backups.export', $audiBackup))
            ->assertOk();

        Excel::assertDownloaded($audiFilename, function (PriceEntryBackupExport $export): bool {
            return $export->collection()->count() === 1
                && $export->map($export->collection()->first())[3] === 'Q8';
        });
    }

    /**
     * Helper to assert an exception inline without aborting the rest of a test method.
     */
    protected function expectExceptionOnce(string $exceptionClass, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected {$exceptionClass} to be thrown.");
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exceptionClass, $e);
        }
    }
}
