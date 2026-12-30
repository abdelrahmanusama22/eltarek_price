<?php

namespace Tests\Feature;

use App\Filament\Resources\PriceEntryResource;
use App\Filament\Resources\PriceEntryResource\Pages\ListPriceEntries;
use App\Models\Brand;
use App\Models\OfferTemplate;
use App\Models\PriceEntry;
use App\Models\User;
use App\Services\PriceEntryOfferColumnsService;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PriceEntryOfferColumnsTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $brandManagerAudi;
    private User $readOnlyManager;
    private Brand $audi;
    private Brand $bmw;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        PriceEntryOfferColumnsService::clearMemoizedCache();

        $guard = config('auth.defaults.guard', 'web');
        $superRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);
        $bmRole = Role::firstOrCreate(['name' => 'Brand Manager', 'guard_name' => $guard]);
        $viewerRole = Role::firstOrCreate(['name' => 'Price Viewer', 'guard_name' => $guard]);

        foreach (['ViewAny:PriceEntry', 'View:PriceEntry', 'Update:PriceEntry'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => $guard]);
        }

        $bmRole->syncPermissions(['ViewAny:PriceEntry', 'View:PriceEntry', 'Update:PriceEntry']);
        $viewerRole->syncPermissions(['ViewAny:PriceEntry', 'View:PriceEntry']);

        $this->audi = Brand::create(['name' => 'Audi']);
        $this->bmw = Brand::create(['name' => 'BMW']);

        $this->superAdmin = User::factory()->create(['username' => 'offer_col_super']);
        $this->superAdmin->forceFill(['all_brands' => true])->save();
        $this->superAdmin->assignRole($superRole);

        $this->brandManagerAudi = User::factory()->create(['username' => 'offer_col_bm_audi']);
        $this->brandManagerAudi->forceFill(['all_brands' => false])->save();
        $this->brandManagerAudi->assignRole($bmRole);
        $this->brandManagerAudi->brands()->sync([$this->audi->id]);

        $this->readOnlyManager = User::factory()->create(['username' => 'offer_col_viewer']);
        $this->readOnlyManager->forceFill(['all_brands' => false])->save();
        $this->readOnlyManager->assignRole($viewerRole);
        $this->readOnlyManager->brands()->sync([$this->audi->id]);
    }

    public function test_cashback_percentage_and_zero_interest_columns_render_accurately_and_zero_interest_is_read_only(): void
    {
        $cashbackTemplate = OfferTemplate::create([
            'name'                  => 'عرض 7 % كاش باك',
            'slug'                  => 'aard-7-kash-bak',
            'offer_type'            => 'percentage',
            'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
            'value'                 => 7,
            'is_active'             => true,
            'is_published_to_sales' => true,
        ]);

        // Entry 1: Percentage cashback (3.2%) + Active Zero Interest offer
        $entryBoth = PriceEntry::create([
            'brand_id'         => $this->audi->id,
            'model_name'       => 'A5',
            'model_sales_code' => 'AUDI-A5-OFFERS-2026',
            'year'             => 2026,
            'official_price'   => 2_000_000,
            'execution_price'  => 2_100_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'                    => $cashbackTemplate->slug,
                    'offer_template_id'     => $cashbackTemplate->id,
                    'title'                 => 'كاش باك 3.2%',
                    'offer_type'            => 'percentage',
                    'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
                    'value'                 => 3.2,
                    'is_active'             => true,
                    'is_published_to_sales' => true,
                ],
                [
                    'id'                    => 'zero-interest-12m',
                    'title'                 => 'بدون فوائد 12 شهر',
                    'offer_type'            => 'percentage',
                    'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
                    'value'                 => 0,
                    'is_active'             => true,
                    'is_published_to_sales' => true,
                ],
            ],
        ]);

        // Entry 2: Fixed-amount cashback ONLY (NOT percentage) -> Cashback (%) column must show "—", Zero Interest shows "—"
        $entryFixedOnly = PriceEntry::create([
            'brand_id'         => $this->audi->id,
            'model_name'       => 'A3',
            'model_sales_code' => 'AUDI-A3-FIXED-2026',
            'year'             => 2026,
            'official_price'   => 1_500_000,
            'execution_price'  => 1_550_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'                    => 'fixed-cashback',
                    'title'                 => 'Cashback 25,000 EGP',
                    'offer_type'            => 'fixed',
                    'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
                    'value'                 => -25_000,
                    'is_active'             => true,
                    'is_published_to_sales' => true,
                ],
            ],
        ]);

        $this->actingAs($this->superAdmin);

        $component = Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$entryBoth, $entryFixedOnly])
            ->assertSee('3.2%')
            ->assertDontSee('0%')
            ->assertTableColumnStateSet('zero_interest_offer', '0', record: $entryBoth)
            ->assertTableColumnStateSet('zero_interest_offer', '—', record: $entryFixedOnly)
            ->assertTableColumnStateSet('cashback_percent', '3.2%', record: $entryBoth)
            ->assertTableColumnStateSet('cashback_percent', '—', record: $entryFixedOnly)
            ->assertSee('data-excel-filter-trigger="cashback_percent"', false)
            ->assertSee('data-excel-filter-trigger="has_zero_interest"', false);

        // Verify Zero Interest column is strictly a non-editable TextColumn (never TextInputColumn/SelectColumn/ToggleColumn)
        $zeroInterestCol = $component->instance()->getTable()->getColumn('zero_interest_offer');
        $this->assertInstanceOf(TextColumn::class, $zeroInterestCol);

        // Verify Cashback column renders "—" for fixed-only offers
        $this->assertSame('3.2%', PriceEntryOfferColumnsService::resolveCashbackOffer($entryBoth)['formatted'] ?? null);
        $this->assertNull(PriceEntryOfferColumnsService::resolveCashbackOffer($entryFixedOnly));
        $this->assertNotNull(PriceEntryOfferColumnsService::resolveZeroInterestOffer($entryBoth));
        $this->assertNull(PriceEntryOfferColumnsService::resolveZeroInterestOffer($entryFixedOnly));

        // Lazy Excel column filters work cleanly on both columns
        $component
            ->call('applyColumnFilter', 'cashback_percent', ['values' => ['3.2']])
            ->assertCanSeeTableRecords([$entryBoth])
            ->assertCanNotSeeTableRecords([$entryFixedOnly])
            ->call('clearColumnFilter', 'cashback_percent')
            ->call('applyColumnFilter', 'has_zero_interest', ['value' => true])
            ->assertCanSeeTableRecords([$entryBoth])
            ->assertCanNotSeeTableRecords([$entryFixedOnly]);
    }

    public function test_cashback_percentage_update_validates_respects_visibility_logs_audit_and_enforces_scoping(): void
    {
        $audiEntry = PriceEntry::create([
            'brand_id'         => $this->audi->id,
            'model_name'       => 'Q5',
            'model_sales_code' => 'AUDI-Q5-CB-2026',
            'year'             => 2026,
            'official_price'   => 3_000_000,
            'execution_price'  => 3_100_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'                    => 'zero-interest',
                    'title'                 => 'Zero Interest 12M',
                    'offer_type'            => 'percentage',
                    'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
                    'value'                 => 0,
                    'is_active'             => true,
                    'is_published_to_sales' => true,
                ],
            ],
        ]);

        $audiStopEntry = PriceEntry::create([
            'brand_id'         => $this->audi->id,
            'model_name'       => 'R8',
            'model_sales_code' => 'AUDI-R8-STOP-CB',
            'year'             => 2026,
            'official_price'   => 9_000_000,
            'execution_price'  => 9_500_000,
            'hold_status'      => 'STOP',
            'offers'           => [],
        ]);

        $bmwEntry = PriceEntry::create([
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-CB-2026',
            'year'             => 2026,
            'official_price'   => 4_500_000,
            'execution_price'  => 4_600_000,
            'hold_status'      => 'NO',
            'offers'           => [],
        ]);

        // 1. Authorized Brand Manager updates Audi entry with decimal 5.25% as Draft (`is_published_to_sales = false`)
        $updated = PriceEntryOfferColumnsService::updateCashbackPercentage(
            entry: $audiEntry,
            actor: $this->brandManagerAudi,
            percent: 5.25,
            isActive: true,
            isPublishedToSales: false,
        );

        $resolved = PriceEntryOfferColumnsService::resolveCashbackOffer($updated);
        $this->assertNotNull($resolved);
        $this->assertSame(5.25, $resolved['percent']);
        $this->assertSame('5.25%', $resolved['formatted']);
        $this->assertFalse($resolved['is_published']);

        // Unrelated Zero Interest offer remained untouched, and Draft cashback is hidden from Sales Portal
        $this->assertNotNull(PriceEntryOfferColumnsService::resolveZeroInterestOffer($updated));
        $salesVisibleIds = array_column($updated->salesVisibleOffers(), 'id');
        $this->assertContains('zero-interest', $salesVisibleIds);
        $this->assertNotContains('cashback', $salesVisibleIds);

        // Audit log entry recorded
        $this->assertTrue(
            Activity::where('log_name', 'enterprise_audit')
                ->where('subject_id', $audiEntry->id)
                ->where('event', 'cashback_percentage_updated')
                ->exists()
        );

        // 2. Out-of-range percentage (> 100 or < 0) rejected by validation
        foreach ([-1.0, 105.5] as $badPercent) {
            try {
                PriceEntryOfferColumnsService::updateCashbackPercentage($updated, $this->brandManagerAudi, $badPercent);
                $this->fail("Percentage {$badPercent} should fail validation.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('cashback_percent', $e->errors());
            }
        }

        // 3. Clearing cashback (`null`) deactivates cashback cleanly while keeping Zero Interest intact
        $cleared = PriceEntryOfferColumnsService::updateCashbackPercentage($updated, $this->brandManagerAudi, null);
        $this->assertNull(PriceEntryOfferColumnsService::resolveCashbackOffer($cleared));
        $this->assertNotNull(PriceEntryOfferColumnsService::resolveZeroInterestOffer($cleared));

        // 4. Scoping & permission enforcement:
        //    - Out-of-brand BMW entry denied for Audi Brand Manager
        //    - STOP Audi entry denied for non-super-admin Brand Manager
        //    - View-only user denied on Audi entry
        foreach ([
            [$bmwEntry, $this->brandManagerAudi],
            [$audiStopEntry, $this->brandManagerAudi],
            [$audiEntry, $this->readOnlyManager],
        ] as [$target, $actor]) {
            try {
                PriceEntryOfferColumnsService::updateCashbackPercentage($target, $actor, 4.0);
                $this->fail('Unauthorized user should receive AuthorizationException.');
            } catch (AuthorizationException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_new_offer_columns_keep_livewire_snapshot_lightweight_during_column_toggle(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            PriceEntry::create([
                'crm_id'           => "CRM-CB-{$i}",
                'brand_id'         => $this->audi->id,
                'model_name'       => "Audi M{$i}",
                'model_sales_code' => "AUDI-M{$i}-2026",
                'year'             => 2026,
                'official_price'   => 1_500_000 + ($i * 5000),
                'execution_price'  => 1_550_000 + ($i * 5000),
                'hold_status'      => 'NO',
                'offers'           => [
                    [
                        'id'                    => "cb-{$i}",
                        'title'                 => "Cashback {$i}%",
                        'offer_type'            => 'percentage',
                        'price_basis'           => PriceEntry::OFFER_BASIS_EXECUTION,
                        'value'                 => round(($i % 10) + 0.5, 2),
                        'is_active'             => true,
                        'is_published_to_sales' => true,
                    ],
                ],
            ]);
        }

        $this->actingAs($this->superAdmin);

        $component = Livewire::test(ListPriceEntries::class)->assertOk();

        // Snapshot stays well under 100 KB (no eager option lists in column labels)
        $snapshotBytes = strlen(json_encode($component->snapshot));
        $this->assertLessThan(100 * 1024, $snapshotBytes);

        // Toggle both new columns via Columns Manager with zero PayloadTooLargeException
        $columns = $component->get('tableColumns');
        foreach ($columns as &$col) {
            if (in_array($col['name'] ?? null, ['cashback_percent', 'zero_interest_offer'], true)) {
                $col['isToggled'] = false;
            }
        }
        unset($col);

        $component
            ->call('applyTableColumnManager', $columns)
            ->assertOk()
            ->assertHasNoErrors();

        // Lazy-loading cashback filter options works on demand
        $cbOptions = $component->call('loadExcelFilterOptions', 'cashback_percent')->effects['returns'][0] ?? [];
        $this->assertNotEmpty($cbOptions);
    }
}
