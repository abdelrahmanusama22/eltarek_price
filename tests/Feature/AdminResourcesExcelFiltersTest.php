<?php

namespace Tests\Feature;

use App\Filament\Resources\ActivityLogResource\Pages\ListActivityLogs;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\BrandResource\Pages\ListBrands;
use App\Filament\Resources\BulkOfferResource\Pages\ListBulkOffers;
use App\Filament\Resources\CarResource;
use App\Filament\Resources\CarResource\Pages\ListCars;
use App\Filament\Resources\OfferTemplates\Pages\ListOfferTemplates;
use App\Filament\Resources\SalesResource\Pages\ListSales;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\BulkOffer;
use App\Models\Car;
use App\Models\OfferTemplate;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminResourcesExcelFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected Role $superAdminRole;

    protected Role $brandManagerRole;

    protected Brand $audi;

    protected Brand $bmw;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $guard = config('auth.defaults.guard', 'web');
        $this->superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);
        $this->brandManagerRole = Role::firstOrCreate(['name' => 'Brand Manager', 'guard_name' => $guard]);

        foreach ([
            'ViewAny:Brand',
            'ViewAny:Car',
            'ViewAny:BulkOffer',
            'ViewAny:User',
            'ViewAny:SalesUser',
            'ViewAny:Branch',
            'ViewAny:OfferTemplate',
            'ViewAny:Activity',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => $guard]);
        }

        $this->superAdmin = User::factory()->create([
            'name'     => 'Super Admin',
            'email'    => 'super@eltarek.test',
            'username' => 'excel_super',
        ]);
        $this->superAdmin->assignRole($this->superAdminRole);

        $this->audi = Brand::create(['name' => 'Audi']);
        $this->bmw  = Brand::create(['name' => 'BMW']);
    }

    public function test_brand_and_car_resources_support_excel_column_header_filters_and_brand_scoping(): void
    {
        $audiCar = Car::create([
            'crm_id'           => 'CRM-CAR-AUDI-1',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'Q7',
            'model_sales_code' => 'AUDI-Q7-2026',
            'year'             => 2026,
            'category'         => 'SUV',
            'official_price'   => 3_500_000,
            'crm_hold_status'  => 'NO',
        ]);

        $bmwCar = Car::create([
            'crm_id'           => 'CRM-CAR-BMW-2',
            'brand_id'         => $this->bmw->id,
            'model_name'       => 'X3',
            'model_sales_code' => 'BMW-X3-2025',
            'year'             => 2025,
            'category'         => 'Crossover',
            'official_price'   => 2_900_000,
            'crm_hold_status'  => 'Wishing List',
        ]);

        PriceEntry::create([
            'car_id'           => $audiCar->id,
            'crm_id'           => $audiCar->crm_id,
            'brand_id'         => $this->audi->id,
            'model_name'       => 'Q7',
            'model_sales_code' => 'AUDI-Q7-2026',
            'year'             => 2026,
            'official_price'   => 3_500_000,
            'execution_price'  => 3_600_000,
            'hold_status'      => 'NO',
        ]);

        // 1. Super Admin on BrandResource
        $this->actingAs($this->superAdmin, 'web');

        Livewire::test(ListBrands::class)
            ->assertOk()
            ->assertSee('data-excel-filter-trigger="name"', false)
            ->call('applyColumnFilter', 'name', ['values' => ['Audi']])
            ->assertCanSeeTableRecords([$this->audi])
            ->assertCanNotSeeTableRecords([$this->bmw])
            ->call('clearColumnFilter', 'name')
            ->assertCanSeeTableRecords([$this->audi, $this->bmw]);

        // 2. Super Admin on CarResource (multi-select + money + ternary)
        Livewire::test(ListCars::class)
            ->assertOk()
            ->assertSee('data-excel-filter-trigger="crm_id"', false)
            ->assertSee('data-excel-filter-trigger="brand"', false)
            ->assertSee('data-excel-filter-trigger="model_sales_code"', false)
            ->assertSee('data-excel-filter-trigger="official_price"', false)
            ->assertSee('data-excel-filter-trigger="has_price_entry"', false)
            ->call('applyColumnFilter', 'brand', ['values' => [(string) $this->audi->id]])
            ->assertCanSeeTableRecords([$audiCar])
            ->assertCanNotSeeTableRecords([$bmwCar])
            ->call('clearColumnFilter', 'brand')
            ->call('applyColumnFilter', 'official_price', ['values' => ['2900000.00']])
            ->assertCanSeeTableRecords([$bmwCar])
            ->assertCanNotSeeTableRecords([$audiCar])
            ->call('clearColumnFilter', 'official_price')
            ->call('applyColumnFilter', 'has_price_entry', ['value' => true])
            ->assertCanSeeTableRecords([$audiCar])
            ->assertCanNotSeeTableRecords([$bmwCar])
            ->call('applyColumnFilter', 'has_price_entry', ['value' => false])
            ->assertCanSeeTableRecords([$bmwCar])
            ->assertCanNotSeeTableRecords([$audiCar]);

        // 3. Brand Manager assigned only to Audi must NOT see BMW in CarResource brand filter options
        $manager = User::factory()->create(['username' => 'audi_mgr']);
        $manager->assignRole($this->brandManagerRole);
        $manager->givePermissionTo(['ViewAny:Brand', 'ViewAny:Car']);
        $manager->brands()->sync([$this->audi->id]);

        $this->actingAs($manager, 'web');
        $scopedBrandOptions = CarResource::getBrandFilterOptions();
        $this->assertArrayHasKey($this->audi->id, $scopedBrandOptions);
        $this->assertArrayNotHasKey($this->bmw->id, $scopedBrandOptions);
    }

    public function test_bulk_offer_and_offer_template_resources_support_excel_column_filters(): void
    {
        $this->actingAs($this->superAdmin, 'web');

        $fixedOffer = BulkOffer::create([
            'offer_id'    => 'cash_discount_20k',
            'title'       => 'Cash Discount 20K',
            'offer_type'  => 'fixed',
            'price_basis' => 'execution_price',
            'value'       => 20000,
            'scope'       => 'all',
            'is_active'   => true,
        ]);

        $pctOffer = BulkOffer::create([
            'offer_id'    => 'ramadan_5_pct',
            'title'       => 'Ramadan 5%',
            'offer_type'  => 'percentage',
            'price_basis' => 'official_price',
            'value'       => 5,
            'scope'       => 'brands',
            'brands'      => [$this->audi->id],
            'is_active'   => false,
        ]);

        Livewire::test(ListBulkOffers::class)
            ->assertOk()
            ->assertSee('data-excel-filter-trigger="title"', false)
            ->assertSee('data-excel-filter-trigger="offer_type"', false)
            ->assertSee('data-excel-filter-trigger="price_basis"', false)
            ->assertSee('data-excel-filter-trigger="scope"', false)
            ->assertSee('data-excel-filter-trigger="is_active"', false)
            ->call('applyColumnFilter', 'offer_type', ['values' => ['percentage']])
            ->assertCanSeeTableRecords([$pctOffer])
            ->assertCanNotSeeTableRecords([$fixedOffer])
            ->call('clearColumnFilter', 'offer_type')
            ->call('applyColumnFilter', 'is_active', ['value' => true])
            ->assertCanSeeTableRecords([$fixedOffer])
            ->assertCanNotSeeTableRecords([$pctOffer]);

        $tplActive = OfferTemplate::create([
            'name'        => 'Zero Down Payment',
            'slug'        => 'zero-dp',
            'offer_type'  => 'percentage',
            'price_basis' => 'execution',
            'value'       => 3,
            'is_active'   => true,
        ]);

        $tplInactive = OfferTemplate::create([
            'name'        => 'Flat 15K Off',
            'slug'        => 'flat-15k',
            'offer_type'  => 'fixed',
            'price_basis' => 'official',
            'value'       => 15000,
            'is_active'   => false,
        ]);

        Livewire::test(ListOfferTemplates::class)
            ->assertOk()
            ->assertSee('data-excel-filter-trigger="name"', false)
            ->assertSee('data-excel-filter-trigger="offer_type"', false)
            ->assertSee('data-excel-filter-trigger="is_active"', false)
            ->call('applyColumnFilter', 'offer_type', ['values' => ['fixed']])
            ->assertCanSeeTableRecords([$tplInactive])
            ->assertCanNotSeeTableRecords([$tplActive])
            ->call('clearColumnFilter', 'offer_type')
            ->call('applyColumnFilter', 'is_active', ['value' => true])
            ->assertCanSeeTableRecords([$tplActive])
            ->assertCanNotSeeTableRecords([$tplInactive]);
    }

    public function test_user_sales_branch_and_activity_log_resources_support_excel_column_filters(): void
    {
        $this->actingAs($this->superAdmin, 'web');

        $audiMgr = User::factory()->create([
            'name'     => 'Karim Audi',
            'email'    => 'karim@eltarek.test',
            'username' => 'karim_audi',
        ]);
        $audiMgr->assignRole($this->brandManagerRole);
        $audiMgr->brands()->sync([$this->audi->id]);

        Livewire::test(ListUsers::class)
            ->assertOk()
            ->assertSee('data-excel-filter-trigger="name"', false)
            ->assertSee('data-excel-filter-trigger="roles"', false)
            ->assertSee('data-excel-filter-trigger="authorized_brands"', false)
            ->call('applyColumnFilter', 'roles', ['values' => [(string) $this->brandManagerRole->id]])
            ->assertCanSeeTableRecords([$audiMgr])
            ->assertCanNotSeeTableRecords([$this->superAdmin])
            ->call('clearColumnFilter', 'roles')
            ->call('applyColumnFilter', 'authorized_brands', ['values' => ['__all__']])
            ->assertCanSeeTableRecords([$this->superAdmin])
            ->assertCanNotSeeTableRecords([$audiMgr]);

        $nasrCity = Branch::create(['name' => 'Nasr City']);
        $maadi    = Branch::create(['name' => 'Maadi']);

        Livewire::test(ListBranches::class)
            ->assertOk()
            ->assertSee('data-excel-filter-trigger="name"', false)
            ->call('applyColumnFilter', 'name', ['values' => ['Maadi']])
            ->assertCanSeeTableRecords([$maadi])
            ->assertCanNotSeeTableRecords([$nasrCity]);

        $repApproved = SalesUser::forceCreate([
            'name'        => 'Mona Approved',
            'email'       => 'mona@eltarek.test',
            'username'    => 'mona_a',
            'phone'       => '01011110000',
            'branch_id'   => $nasrCity->id,
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $repPending = SalesUser::forceCreate([
            'name'        => 'Tarek Pending',
            'email'       => 'tarek@eltarek.test',
            'username'    => 'tarek_p',
            'phone'       => '01022220000',
            'branch_id'   => $maadi->id,
            'password'    => 'password123',
            'is_approved' => false,
        ]);

        Livewire::test(ListSales::class)
            ->assertOk()
            ->assertSee('data-excel-filter-trigger="branch"', false)
            ->assertSee('data-excel-filter-trigger="is_approved"', false)
            ->call('applyColumnFilter', 'branch', ['values' => [(string) $maadi->id]])
            ->assertCanSeeTableRecords([$repPending])
            ->assertCanNotSeeTableRecords([$repApproved])
            ->call('clearColumnFilter', 'branch')
            ->call('applyColumnFilter', 'is_approved', ['value' => true])
            ->assertCanSeeTableRecords([$repApproved])
            ->assertCanNotSeeTableRecords([$repPending]);

        // ActivityLogResource (filter by causer, subject_type, event in Arabic too)
        $activityByAdmin = Activity::create([
            'log_name'     => 'default',
            'description'  => 'updated',
            'subject_type' => Brand::class,
            'subject_id'   => $this->audi->id,
            'causer_type'  => User::class,
            'causer_id'    => $this->superAdmin->id,
            'event'        => 'updated',
        ]);

        $activityBySystem = Activity::create([
            'log_name'     => 'default',
            'description'  => 'created',
            'subject_type' => Car::class,
            'subject_id'   => 999,
            'causer_type'  => null,
            'causer_id'    => null,
            'event'        => 'created',
        ]);

        app()->setLocale('ar');

        Livewire::test(ListActivityLogs::class)
            ->assertOk()
            ->assertSee('data-excel-filter-trigger="causer"', false)
            ->assertSee('data-excel-filter-trigger="subject_type"', false)
            ->assertSee('data-excel-filter-trigger="event"', false)
            ->assertSee('تصفية: الحدث')
            ->call('applyColumnFilter', 'causer', ['values' => ['__system__']])
            ->assertCanSeeTableRecords([$activityBySystem])
            ->assertCanNotSeeTableRecords([$activityByAdmin])
            ->call('clearColumnFilter', 'causer')
            ->call('applyColumnFilter', 'event', ['values' => ['updated']])
            ->assertCanSeeTableRecords([$activityByAdmin])
            ->assertCanNotSeeTableRecords([$activityBySystem]);
    }
}
