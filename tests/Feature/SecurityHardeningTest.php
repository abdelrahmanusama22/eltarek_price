<?php

namespace Tests\Feature;

use App\Filament\Resources\BulkOfferResource\Pages\ListBulkOffers;
use App\Filament\Resources\CarResource\Pages\ListCars;
use App\Filament\Resources\SalesResource\Pages\ListSales;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Http\Controllers\Sales\PushSubscriptionController;
use App\Livewire\PriceHistoryTable;
use App\Models\Brand;
use App\Models\BulkOffer;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use App\Policies\PriceEntryPolicy;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected Role $superAdminRole;

    protected User $superAdmin;

    protected Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $guard = config('auth.defaults.guard', 'web');
        $this->superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);

        foreach ([
            'ViewAny:User', 'View:User', 'Create:User', 'Update:User',
            'ViewAny:BulkOffer', 'View:BulkOffer', 'Update:BulkOffer', 'Delete:BulkOffer', 'DeleteAny:BulkOffer',
            'ViewAny:SalesUser', 'View:SalesUser', 'Update:SalesUser',
            'ViewAny:Car', 'View:Car', 'Create:Car', 'Update:Car',
            'ViewAny:PriceEntry', 'View:PriceEntry', 'Update:PriceEntry',
            PriceEntryPolicy::PERMISSION_UPDATE_DYNAMIC_OFFERS,
            PriceEntryPolicy::PERMISSION_RESOLVE_CONFLICT,
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => $guard]);
        }

        $this->superAdmin = User::factory()->create(['username' => 'sec_super_admin']);
        $this->superAdmin->assignRole($this->superAdminRole);

        $this->brand = Brand::create(['name' => 'Audi']);
    }

    protected function tearDown(): void
    {
        PushSubscriptionController::$dnsResolver = null;
        parent::tearDown();
    }

    public function test_p0_export_catalog_api_requires_auth_and_excludes_stop_records(): void
    {
        config(['services.catalog_export.token' => 'secret-sync-token-123']);

        PriceEntry::create([
            'crm_id'           => 'CRM-PUB-1',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'A5',
            'model_sales_code' => 'AUDI-A5-PUB',
            'year'             => 2026,
            'official_price'   => 2_000_000,
            'execution_price'  => 2_100_000,
            'hold_status'      => 'NO',
        ]);

        PriceEntry::create([
            'crm_id'           => 'CRM-STOP-SECRET',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'RS6',
            'model_sales_code' => 'AUDI-RS6-STOP',
            'year'             => 2026,
            'official_price'   => 9_000_000,
            'execution_price'  => 9_500_000,
            'hold_status'      => 'STOP',
        ]);

        // 1. Unauthenticated -> 401
        $this->getJson('/api/export-catalog')->assertUnauthorized();

        // 2. Wrong bearer token -> 401
        $this->withToken('wrong-token')->getJson('/api/export-catalog')->assertUnauthorized();

        // 3. Authenticated Sanctum user without ViewAny:PriceEntry -> 403
        $unprivileged = User::factory()->create(['username' => 'no_export_perm']);
        Sanctum::actingAs($unprivileged);
        $this->getJson('/api/export-catalog')->assertForbidden();

        // 4. Valid shared bearer token -> 200 and excludes STOP record
        $this->app['auth']->forgetGuards();
        $res = $this->withToken('secret-sync-token-123')->getJson('/api/export-catalog');
        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertSee('AUDI-A5-PUB')
            ->assertDontSee('AUDI-RS6-STOP');

        // 5. Authenticated Sanctum super_admin -> 200
        Sanctum::actingAs($this->superAdmin);
        $this->getJson('/api/export-catalog')->assertOk()->assertSee('AUDI-A5-PUB');
    }

    public function test_p0_can_access_panel_blocks_sales_and_unprivileged_users(): void
    {
        $panel = Filament::getPanel('admin');

        // Legacy `role = 'sales'` user with NO Spatie roles/permissions is blocked
        $salesRoleUser = User::factory()->create(['role' => 'sales', 'username' => 'sales_col_user'])->fresh();
        $this->assertFalse($salesRoleUser->canAccessPanel($panel));

        // User with Spatie `sales` role is blocked
        $spatieSalesRole = Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']);
        $spatieSalesUser = User::factory()->create(['username' => 'spatie_sales_user']);
        $spatieSalesUser->assignRole($spatieSalesRole);
        $this->assertFalse($spatieSalesUser->fresh()->canAccessPanel($panel));

        // Roleless user (even with DB default role='sales') is blocked
        $rolelessUser = User::factory()->create(['username' => 'roleless_user'])->fresh();
        $this->assertFalse($rolelessUser->canAccessPanel($panel));

        // Super admin loaded fresh from DB (where legacy `users.role` defaults to 'sales') IS allowed
        $freshSuperAdmin = $this->superAdmin->fresh();
        $this->assertSame('sales', $freshSuperAdmin->role);
        $this->assertTrue($freshSuperAdmin->canAccessPanel($panel));

        // Brand Manager loaded fresh from DB (where legacy `users.role` defaults to 'sales') IS allowed
        $staffRole = Role::firstOrCreate(['name' => 'Brand Manager', 'guard_name' => 'web']);
        $staffUser = User::factory()->create(['username' => 'bm_user']);
        $staffUser->assignRole($staffRole);
        $this->assertTrue($staffUser->fresh()->canAccessPanel($panel));

        // End-to-end Filament Login works for super_admin with DB default role='sales'
        $loginAdmin = User::factory()->create([
            'email'    => 'admin-login@admin.com',
            'username' => 'admin_login_test',
            'password' => 'SecretPass123!',
        ]);
        $loginAdmin->assignRole($this->superAdminRole);

        Livewire::test(\Filament\Auth\Pages\Login::class)
            ->fillForm([
                'email'    => 'admin-login@admin.com',
                'password' => 'SecretPass123!',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect(Filament::getUrl());

        $this->assertAuthenticatedAs($loginAdmin);
    }

    public function test_p0_non_super_admin_cannot_escalate_to_super_admin_or_enable_all_brands(): void
    {
        $hrRole = Role::firstOrCreate(['name' => 'user_admin', 'guard_name' => 'web']);
        $hrRole->givePermissionTo(['ViewAny:User', 'View:User', 'Update:User']);

        $hrAdmin = User::factory()->create(['username' => 'hr_admin']);
        $hrAdmin->assignRole($hrRole);

        $targetRole = Role::firstOrCreate(['name' => 'Brand Manager', 'guard_name' => 'web']);
        $targetUser = User::factory()->create(['username' => 'regular_target', 'all_brands' => false]);
        $targetUser->assignRole($targetRole);

        $this->actingAs($hrAdmin);

        // 1. Non-super_admin cannot open EditUser for a super_admin (403)
        Livewire::test(EditUser::class, ['record' => $this->superAdmin->getKey()])
            ->assertForbidden();

        // 2. Non-super_admin sees all_brands disabled and tampered all_brands=true is discarded
        Livewire::test(EditUser::class, ['record' => $targetUser->getKey()])
            ->assertOk()
            ->assertFormFieldIsDisabled('all_brands')
            ->set('data.all_brands', true)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($targetUser->fresh()->all_brands);

        // 3. Attempting to inject super_admin role ID in Livewire payload is blocked server-side (abort 403 caught into friendly notification)
        Livewire::test(EditUser::class, ['record' => $targetUser->getKey()])
            ->set('data.roles', [$this->superAdminRole->id])
            ->call('save')
            ->assertNotified();

        $this->assertFalse($targetUser->fresh()->hasRole('super_admin'));
    }

    public function test_p1_custom_filament_actions_and_inline_columns_enforce_server_side_permissions(): void
    {
        // View-only user across BulkOffer, SalesUser, and Car
        $viewerRole = Role::firstOrCreate(['name' => 'readonly_auditor', 'guard_name' => 'web']);
        $viewerRole->givePermissionTo(['ViewAny:BulkOffer', 'ViewAny:SalesUser', 'ViewAny:Car']);

        $viewer = User::factory()->create(['username' => 'readonly_viewer', 'all_brands' => true]);
        $viewer->assignRole($viewerRole);

        $bulkOffer = BulkOffer::create([
            'offer_id'    => 'sec_bulk_1',
            'title'       => 'Security Test Offer',
            'price_basis' => 'execution_price',
            'offer_type'  => 'fixed',
            'value'       => -10_000,
            'scope'       => 'all',
            'is_active'   => true,
            'created_by'  => $this->superAdmin->id,
        ]);

        $pendingSales = SalesUser::forceCreate([
            'name'        => 'Pending Rep',
            'email'       => 'pending-sec@eltarek.test',
            'username'    => 'pending_sec',
            'password'    => 'password123',
            'is_approved' => false,
        ]);

        $car = Car::create([
            'crm_id'           => 'CRM-CAR-SEC-1',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'A4',
            'model_sales_code' => 'AUDI-A4-SEC',
            'year'             => 2026,
            'official_price'   => 1_800_000,
            'crm_hold_status'  => 'NO',
        ]);

        $this->actingAs($viewer);

        // 1. BulkOffer custom actions hidden for view-only user
        Livewire::test(ListBulkOffers::class)
            ->assertOk()
            ->assertTableActionHidden('resync', $bulkOffer)
            ->assertTableActionHidden('revert_and_delete', $bulkOffer)
            ->assertTableBulkActionHidden('revert_selected');

        // 2. SalesUser approve action hidden for view-only user
        Livewire::test(ListSales::class)
            ->assertOk()
            ->assertTableActionHidden('approve', $pendingSales);

        $this->assertFalse($pendingSales->fresh()->is_approved);

        // 3. Car table header ImportAction hidden for view-only user
        Livewire::test(ListCars::class)
            ->assertOk()
            ->assertTableActionHidden('import');

        // 4. PriceEntryPolicy::canResolveConflict matches Shield PascalCase permission
        $resolverRole = Role::firstOrCreate(['name' => 'conflict_resolver', 'guard_name' => 'web']);
        $resolverRole->givePermissionTo(['Update:PriceEntry', PriceEntryPolicy::PERMISSION_RESOLVE_CONFLICT]);
        $resolver = User::factory()->create(['username' => 'conflict_user']);
        $resolver->assignRole($resolverRole);

        $this->assertTrue(PriceEntryPolicy::canResolveConflict($resolver));
        $this->assertTrue(PriceEntryPolicy::canResolveConflict($this->superAdmin));
        $this->assertFalse(PriceEntryPolicy::canResolveConflict($viewer));
    }

    public function test_p1_sales_portal_blocks_hidden_entries_and_never_leaks_wishing_list_prices(): void
    {
        $salesUser = SalesUser::forceCreate([
            'name'        => 'Sales Rep',
            'email'       => 'sales-sec@eltarek.test',
            'username'    => 'sales_sec',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $hiddenEntry = PriceEntry::create([
            'crm_id'           => 'CRM-HIDDEN-YES',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'Q8',
            'model_sales_code' => 'AUDI-Q8-HIDDEN',
            'year'             => 2026,
            'official_price'   => 5_555_555,
            'execution_price'  => 5_666_666,
            'hold_status'      => 'YES',
        ]);

        $stoppedEntry = PriceEntry::create([
            'crm_id'           => 'CRM-STOPPED-1',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'Q7',
            'model_sales_code' => 'AUDI-Q7-STOP',
            'year'             => 2026,
            'official_price'   => 4_444_444,
            'execution_price'  => 4_555_555,
            'hold_status'      => 'STOP',
        ]);

        $wishingEntry = PriceEntry::create([
            'crm_id'           => 'CRM-WISHING-1',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'e-tron',
            'model_sales_code' => 'AUDI-ETRON-WISH',
            'year'             => 2026,
            'official_price'   => 6_777_777,
            'execution_price'  => 6_888_888,
            'hold_status'      => 'Wishing List',
        ]);

        $availableEntry = PriceEntry::create([
            'crm_id'           => 'CRM-AVAIL-1',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'A3',
            'model_sales_code' => 'AUDI-A3-AVAIL',
            'year'             => 2026,
            'official_price'   => 1_900_000,
            'execution_price'  => 1_950_000,
            'hold_status'      => 'NO',
        ]);

        // 1. CarPriceDetail returns 404 for YES and STOP entries
        $this->actingAs($salesUser, 'sales')
            ->get(route('sales.price-entry', $hiddenEntry))
            ->assertNotFound();

        $this->actingAs($salesUser, 'sales')
            ->get(route('sales.price-entry', $stoppedEntry))
            ->assertNotFound();

        // Wishing List remains viewable on detail page with price masked ("Wishing List")
        $this->actingAs($salesUser, 'sales')
            ->get(route('sales.price-entry', $wishingEntry))
            ->assertOk()
            ->assertSee('Wishing List')
            ->assertDontSee('6,888,888');

        // 2. CashbackCalculatorPage never leaks Wishing List, YES, or STOP prices in JS or ?price_entry=
        $this->actingAs($salesUser, 'sales')
            ->get(route('sales.cashback-calculator', ['price_entry' => $wishingEntry->id]))
            ->assertOk()
            ->assertSee('AUDI-A3-AVAIL')
            ->assertDontSee('AUDI-ETRON-WISH')
            ->assertDontSee('6888888')
            ->assertDontSee('6777777')
            ->assertDontSee('5666666')
            ->assertDontSee('4555555');
    }

    public function test_p1_push_subscription_endpoint_blocks_ssrf_and_non_https_urls(): void
    {
        $salesUser = SalesUser::forceCreate([
            'name'        => 'Push Sales',
            'email'       => 'push-ssrf@eltarek.test',
            'username'    => 'push_ssrf',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        PushSubscriptionController::$dnsResolver = static function (string $host): array {
            return match ($host) {
                'fcm.googleapis.com'    => ['142.250.190.10'],
                'rebind.evil.test'      => ['127.0.0.1'],
                'internal.corp.test'    => ['10.0.0.5'],
                'metadata.cloud.test'   => ['169.254.169.254'],
                default                 => [],
            };
        };

        $badEndpoints = [
            'http://fcm.googleapis.com/fcm/send/insecure',
            'https://127.0.0.1/admin',
            'https://169.254.169.254/latest/meta-data/',
            'https://192.168.1.50/secret',
            'https://localhost/sales',
            'https://fcm.googleapis.com:8000/fcm/send/port',
            'https://user:pass@fcm.googleapis.com/fcm/send/creds',
            'https://rebind.evil.test/push',
            'https://internal.corp.test/push',
            'https://metadata.cloud.test/push',
        ];

        foreach ($badEndpoints as $badEndpoint) {
            $this->actingAs($salesUser, 'sales')
                ->postJson(route('sales.push-subscriptions.store'), [
                    'endpoint' => $badEndpoint,
                    'keys'     => [
                        'p256dh' => 'BExampleKey1234567890',
                        'auth'   => 'ExampleAuth1234',
                    ],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('endpoint');
        }

        // Valid HTTPS endpoint resolving to public IP succeeds
        $this->actingAs($salesUser, 'sales')
            ->postJson(route('sales.push-subscriptions.store'), [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/valid-public-token',
                'keys'     => [
                    'p256dh' => 'BExampleKey1234567890',
                    'auth'   => 'ExampleAuth1234',
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_p1_price_history_table_enforces_permission_and_locks_record_id(): void
    {
        $entry = PriceEntry::create([
            'crm_id'           => 'CRM-HIST-1',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'A6',
            'model_sales_code' => 'AUDI-A6-HIST',
            'year'             => 2026,
            'official_price'   => 3_000_000,
            'execution_price'  => 3_100_000,
            'hold_status'      => 'NO',
        ]);

        // 1. Unprivileged user without ViewAny:PriceEntry / View:PriceEntry gets 403
        $unprivileged = User::factory()->create(['username' => 'no_hist_perm', 'all_brands' => true]);
        $this->actingAs($unprivileged);

        Livewire::test(PriceHistoryTable::class, ['recordId' => $entry->id])
            ->assertForbidden();

        // 2. Authorized super_admin can mount, and tampering with locked recordId throws CannotUpdateLockedPropertyException
        $this->actingAs($this->superAdmin);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(PriceHistoryTable::class, ['recordId' => $entry->id])
            ->assertOk()
            ->set('recordId', 999999);
    }
}
