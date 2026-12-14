<?php

namespace Tests\Feature;

use App\Filament\Resources\PriceEntryResource;
use App\Filament\Resources\PriceEntryResource\Pages\EditPriceEntry;
use App\Filament\Resources\PriceEntryResource\Pages\ListPriceEntries;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Brand;
use App\Models\PriceEntry;
use App\Models\User;
use App\Policies\PriceEntryPolicy;
use Database\Seeders\DynamicOffersRoleSeeder;
use Filament\Actions\DeleteAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DynamicOffersOnlyRoleTest extends TestCase
{
    use RefreshDatabase;

    protected Brand $brand;

    protected PriceEntry $entry;

    protected User $offersEditor;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->seed(DynamicOffersRoleSeeder::class);

        $guard = config('auth.defaults.guard', 'web');
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);
        foreach ([
            'ViewAny:PriceEntry',
            'View:PriceEntry',
            'Create:PriceEntry',
            'Update:PriceEntry',
            'Delete:PriceEntry',
            'DeleteAny:PriceEntry',
            PriceEntryPolicy::PERMISSION_UPDATE_DYNAMIC_OFFERS,
            'ViewAny:User',
            'View:User',
            'Update:User',
        ] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => $guard]);
            $superAdminRole->givePermissionTo($perm);
        }

        $this->brand = Brand::create(['name' => 'Audi']);

        $this->entry = PriceEntry::create([
            'crm_id'             => 'CRM-OFFER-TEST-1',
            'brand_id'           => $this->brand->id,
            'model_name'         => 'A5',
            'model_sales_code'   => 'AUDI-A5-2026',
            'year'               => 2026,
            'official_price'     => 2_000_000,
            'execution_price'    => 2_200_000,
            'pricing_strategy'   => 'standard',
            'is_manual_override' => false,
            'hold_status'        => 'NO',
            'additional_info'    => 'Original admin note',
            'warranty_info'      => '5 Years',
            'offers'             => [],
        ]);

        $this->offersEditor = User::factory()->create();
        $this->offersEditor->assignRole(PriceEntryPolicy::ROLE_DYNAMIC_OFFERS_EDITOR);
        $this->offersEditor->brands()->attach($this->brand->id);

        $this->superAdmin = User::factory()->create();
        $this->superAdmin->assignRole($superAdminRole);
    }

    public function test_seeder_creates_offers_only_role_with_exact_permissions_and_policy_boundaries(): void
    {
        $role = Role::where('name', PriceEntryPolicy::ROLE_DYNAMIC_OFFERS_EDITOR)->first();
        $this->assertNotNull($role);

        $this->assertTrue($this->offersEditor->can('viewAny', PriceEntry::class));
        $this->assertTrue($this->offersEditor->can('view', $this->entry));
        $this->assertTrue($this->offersEditor->can('update', $this->entry));
        $this->assertTrue($this->offersEditor->can('updateDynamicOffers', $this->entry));

        $this->assertFalse($this->offersEditor->can('create', PriceEntry::class));
        $this->assertFalse($this->offersEditor->can('delete', $this->entry));
        $this->assertFalse($this->offersEditor->can('deleteAny', PriceEntry::class));
        $this->assertFalse($this->offersEditor->can('manageCrmId', $this->entry));

        $this->assertTrue(PriceEntryPolicy::isOffersOnlyUser($this->offersEditor));
        $this->assertFalse(PriceEntryPolicy::canFullyUpdate($this->offersEditor));
        $this->assertTrue(PriceEntryPolicy::canUpdateDynamicOffers($this->offersEditor));

        $this->assertFalse(PriceEntryPolicy::isOffersOnlyUser($this->superAdmin));
        $this->assertTrue(PriceEntryPolicy::canFullyUpdate($this->superAdmin));
    }

    public function test_offers_only_user_can_open_edit_page_and_update_offers_with_observer_calculation(): void
    {
        $this->actingAs($this->offersEditor);

        Livewire::test(EditPriceEntry::class, ['record' => $this->entry->getKey()])
            ->assertOk()
            ->assertSee(__('admin.price_entry.offers_only_title'))
            ->assertSee('Price Entry')
            ->assertSee('CRM ID')
            ->assertSee('Model Name')
            ->assertSee('Sales Code')
            ->assertSee('Audi')
            ->assertFormSet([
                'crm_id'           => 'CRM-OFFER-TEST-1',
                'brand_id'         => $this->brand->id,
                'model_name'       => 'A5',
                'model_sales_code' => 'AUDI-A5-2026',
                'year'             => 2026,
            ])
            ->assertFormFieldIsVisible('crm_id')
            ->assertFormFieldIsVisible('brand_id')
            ->assertFormFieldIsVisible('model_name')
            ->assertFormFieldIsVisible('model_sales_code')
            ->assertFormFieldIsVisible('year')
            ->assertFormFieldIsDisabled('crm_id')
            ->assertFormFieldIsDisabled('brand_id')
            ->assertFormFieldIsDisabled('model_name')
            ->assertFormFieldIsDisabled('model_sales_code')
            ->assertFormFieldIsDisabled('year')
            ->assertFormFieldIsDisabled('official_price')
            ->assertFormFieldIsDisabled('execution_price')
            ->assertFormFieldIsDisabled('pricing_strategy')
            ->assertFormFieldIsDisabled('is_manual_override')
            ->assertFormFieldIsDisabled('max_selling_price')
            ->assertFormFieldIsDisabled('protection_3m_price')
            ->assertFormFieldIsDisabled('hold_status')
            ->assertFormFieldIsDisabled('additional_info')
            ->assertFormFieldIsDisabled('warranty_info')
            ->assertFormFieldIsDisabled('available_colors')
            ->assertFormFieldIsEnabled('offers')
            ->assertActionHidden(DeleteAction::class)
            ->fillForm([
                'offers' => [
                    [
                        'id'          => 'official_promo',
                        'title'       => 'Official 10% Discount',
                        'price_basis' => PriceEntry::OFFER_BASIS_OFFICIAL,
                        'offer_type'  => 'percentage',
                        'value'       => -10,
                        'is_active'   => true,
                        'note'        => 'Cash buyers only',
                    ],
                    [
                        'id'          => 'execution_promo',
                        'title'       => 'Execution 50k Discount',
                        'price_basis' => PriceEntry::OFFER_BASIS_EXECUTION,
                        'offer_type'  => 'fixed',
                        'value'       => -50_000,
                        'is_active'   => true,
                        'note'        => '',
                    ],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $this->entry->fresh();
        $this->assertCount(2, $fresh->offers);

        // Official 2,000,000 * (1 - 10%) = 1,800,000
        $this->assertSame('official', $fresh->offers[0]['price_basis']);
        $this->assertEquals(1_800_000.00, (float) $fresh->offers[0]['calculated_price']);

        // Execution 2,200,000 - 50,000 = 2,150,000
        $this->assertSame('execution', $fresh->offers[1]['price_basis']);
        $this->assertEquals(2_150_000.00, (float) $fresh->offers[1]['calculated_price']);

        // Original non-offer fields untouched
        $this->assertEquals(2_000_000.00, (float) $fresh->official_price);
        $this->assertEquals(2_200_000.00, (float) $fresh->execution_price);
        $this->assertSame('NO', $fresh->hold_status);
        $this->assertSame('Original admin note', $fresh->additional_info);
    }

    public function test_offers_only_user_tamper_attempts_on_non_offer_fields_are_discarded_and_delete_blocked(): void
    {
        $this->actingAs($this->offersEditor);

        // 1. Tamper via Livewire EditPriceEntry data payload directly
        Livewire::test(EditPriceEntry::class, ['record' => $this->entry->getKey()])
            ->set('data.official_price', 500_000)
            ->set('data.execution_price', 550_000)
            ->set('data.is_manual_override', true)
            ->set('data.hold_status', 'STOP')
            ->set('data.additional_info', 'Hacked note')
            ->set('data.offers', [
                'item-1' => [
                    'id'          => 'safe_offer',
                    'title'       => 'Safe Offer',
                    'price_basis' => PriceEntry::OFFER_BASIS_OFFICIAL,
                    'offer_type'  => 'fixed',
                    'value'       => -25_000,
                    'is_active'   => true,
                    'note'        => 'Verified',
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $this->entry->fresh();
        $this->assertEquals(2_000_000.00, (float) $fresh->official_price);
        $this->assertEquals(2_200_000.00, (float) $fresh->execution_price);
        $this->assertFalse($fresh->is_manual_override);
        $this->assertSame('NO', $fresh->hold_status);
        $this->assertSame('Original admin note', $fresh->additional_info);
        $this->assertCount(1, $fresh->offers);
        $this->assertEquals(1_975_000.00, (float) $fresh->offers[0]['calculated_price']);

        // 2. Direct model update tamper attempt is reverted by PriceEntryObserver
        $fresh->update([
            'official_price'     => 100,
            'execution_price'    => 200,
            'is_manual_override' => true,
            'hold_status'        => 'YES',
            'additional_info'    => 'Tampered directly',
            'offers'             => [
                [
                    'id'          => 'direct_offer',
                    'title'       => 'Direct Offer',
                    'price_basis' => PriceEntry::OFFER_BASIS_EXECUTION,
                    'offer_type'  => 'fixed',
                    'value'       => -100_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        $afterDirect = $this->entry->fresh();
        $this->assertEquals(2_000_000.00, (float) $afterDirect->official_price);
        $this->assertEquals(2_200_000.00, (float) $afterDirect->execution_price);
        $this->assertFalse($afterDirect->is_manual_override);
        $this->assertSame('NO', $afterDirect->hold_status);
        $this->assertSame('Original admin note', $afterDirect->additional_info);
        $this->assertCount(1, $afterDirect->offers);
        $this->assertEquals(2_100_000.00, (float) $afterDirect->offers[0]['calculated_price']);

        // 3. Direct delete is blocked by observer with AuthorizationException
        $this->expectException(AuthorizationException::class);
        $afterDirect->delete();
    }

    public function test_offers_only_user_table_actions_only_allow_offers_management(): void
    {
        $this->actingAs($this->offersEditor);

        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$this->entry])
            ->assertTableActionVisible('manage_offers', $this->entry)
            ->assertTableActionHidden('manage_colors', $this->entry)
            ->assertTableActionHidden('delete', $this->entry)
            ->assertActionHidden('create')
            ->callTableAction('manage_offers', $this->entry, data: [
                'offers' => [
                    [
                        'id'          => 'modal_offer',
                        'title'       => 'Modal Offer',
                        'price_basis' => PriceEntry::OFFER_BASIS_OFFICIAL,
                        'offer_type'  => 'fixed',
                        'value'       => -30_000,
                        'is_active'   => true,
                        'note'        => 'From modal',
                    ],
                ],
            ])
            ->assertHasNoTableActionErrors();

        $fresh = $this->entry->fresh();
        $this->assertCount(1, $fresh->offers);
        $this->assertSame('Modal Offer', $fresh->offers[0]['title']);
        $this->assertEquals(1_970_000.00, (float) $fresh->offers[0]['calculated_price']);
    }

    public function test_super_admin_retains_full_unrestricted_edit_and_delete_access(): void
    {
        $this->actingAs($this->superAdmin);

        Livewire::test(EditPriceEntry::class, ['record' => $this->entry->getKey()])
            ->assertOk()
            ->assertFormFieldIsEnabled('official_price')
            ->assertFormFieldIsEnabled('execution_price')
            ->assertFormFieldIsEnabled('is_manual_override')
            ->assertFormFieldIsEnabled('hold_status')
            ->assertFormFieldIsEnabled('additional_info')
            ->assertFormFieldIsEnabled('offers')
            ->assertActionVisible(DeleteAction::class)
            ->fillForm([
                'official_price'     => 2_500_000,
                'execution_price'    => 2_700_000,
                'is_manual_override' => false,
                'hold_status'        => 'Wishing List',
                'additional_info'    => 'Updated by super admin',
                'offers'             => [
                    [
                        'id'          => 'admin_offer',
                        'title'       => 'Admin Offer',
                        'price_basis' => PriceEntry::OFFER_BASIS_OFFICIAL,
                        'offer_type'  => 'fixed',
                        'value'       => -100_000,
                        'is_active'   => true,
                    ],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $this->entry->fresh();
        $this->assertEquals(2_500_000.00, (float) $fresh->official_price);
        $this->assertEquals(2_700_000.00, (float) $fresh->execution_price);
        $this->assertEquals(2_625_000.00, (float) $fresh->max_selling_price);
        $this->assertEquals(75_000.00, (float) $fresh->protection_3m_price);
        $this->assertSame('Wishing List', $fresh->hold_status);
        $this->assertSame('Updated by super admin', $fresh->additional_info);
        $this->assertEquals(2_400_000.00, (float) $fresh->offers[0]['calculated_price']);

        // Super admin can delete
        $fresh->delete();
        $this->assertNull(PriceEntry::find($this->entry->id));
    }

    public function test_enabling_all_brands_allows_dynamic_offers_editor_to_see_all_non_stop_price_entries(): void
    {
        $bmw = Brand::create(['name' => 'BMW']);
        $bmwEntry = PriceEntry::create([
            'crm_id'           => 'CRM-BMW-ALL-1',
            'brand_id'         => $bmw->id,
            'model_name'       => 'X5',
            'model_sales_code' => 'BMW-X5-2026',
            'year'             => 2026,
            'official_price'   => 4_000_000,
            'execution_price'  => 4_200_000,
            'hold_status'      => 'NO',
        ]);

        $stoppedEntry = PriceEntry::create([
            'crm_id'           => 'CRM-BMW-STOP-1',
            'brand_id'         => $bmw->id,
            'model_name'       => 'X7',
            'model_sales_code' => 'BMW-X7-STOP',
            'year'             => 2026,
            'official_price'   => 6_000_000,
            'execution_price'  => 6_200_000,
            'hold_status'      => 'STOP',
        ]);

        // Create a Dynamic Offers Editor with NO individual brands attached
        $allBrandsEditor = User::factory()->create([
            'username'   => 'offers_all_brands',
            'all_brands' => false,
        ]);
        $allBrandsEditor->assignRole(PriceEntryPolicy::ROLE_DYNAMIC_OFFERS_EDITOR);

        // Before enabling all_brands: sees 0 entries (strict brand scoping)
        $this->actingAs($allBrandsEditor);
        $this->assertSame(0, PriceEntryResource::getEloquentQuery()->count());

        // Super admin enables `all_brands` via the Filament EditUser form
        $this->actingAs($this->superAdmin);
        Livewire::test(EditUser::class, ['record' => $allBrandsEditor->getKey()])
            ->assertOk()
            ->fillForm(['all_brands' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $allBrandsEditor->refresh();
        $this->assertTrue($allBrandsEditor->all_brands);
        $this->assertTrue($allBrandsEditor->hasAllBrandsAccess());

        // User table displays the All Brands badge cleanly
        Livewire::test(ListUsers::class)
            ->assertOk()
            ->assertSee(__('admin.user.all_brands_badge'));

        // Newly added brand later is ALSO automatically visible
        $mercedes = Brand::create(['name' => 'Mercedes']);
        $mercedesEntry = PriceEntry::create([
            'crm_id'           => 'CRM-MB-FUTURE-1',
            'brand_id'         => $mercedes->id,
            'model_name'       => 'C200',
            'model_sales_code' => 'MB-C200-2026',
            'year'             => 2026,
            'official_price'   => 3_500_000,
            'execution_price'  => 3_600_000,
            'hold_status'      => 'NO',
        ]);

        // Now the Dynamic Offers Editor sees ALL non-STOP entries across all brands (Audi, BMW, Mercedes)
        $this->actingAs($allBrandsEditor);
        $visibleIds = PriceEntryResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($this->entry->id, $visibleIds);
        $this->assertContains($bmwEntry->id, $visibleIds);
        $this->assertContains($mercedesEntry->id, $visibleIds);
        $this->assertNotContains($stoppedEntry->id, $visibleIds);

        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$this->entry, $bmwEntry, $mercedesEntry])
            ->assertCanNotSeeTableRecords([$stoppedEntry]);
    }

    public function test_select_all_brands_action_on_user_form_selects_and_saves_all_current_brands(): void
    {
        $bmw = Brand::create(['name' => 'BMW']);
        $bmwEntry = PriceEntry::create([
            'crm_id'           => 'CRM-BMW-SELALL-1',
            'brand_id'         => $bmw->id,
            'model_name'       => '320i',
            'model_sales_code' => 'BMW-320I-2026',
            'year'             => 2026,
            'official_price'   => 2_500_000,
            'execution_price'  => 2_600_000,
            'hold_status'      => 'NO',
        ]);

        $editor = User::factory()->create([
            'username'   => 'offers_select_all',
            'all_brands' => false,
        ]);
        $editor->assignRole(PriceEntryPolicy::ROLE_DYNAMIC_OFFERS_EDITOR);

        $this->actingAs($this->superAdmin);
        Livewire::test(EditUser::class, ['record' => $editor->getKey()])
            ->callFormComponentAction('brands', 'select_all_brands')
            ->call('save')
            ->assertHasNoFormErrors();

        $editor->refresh();
        $this->assertFalse($editor->all_brands);
        $this->assertEqualsCanonicalizing(
            [$this->brand->id, $bmw->id],
            $editor->brands()->pluck('brands.id')->all()
        );

        // Editor now sees entries for all selected brands
        $this->actingAs($editor);
        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$this->entry, $bmwEntry]);
    }
}
