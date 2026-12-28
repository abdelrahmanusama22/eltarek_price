<?php

namespace Tests\Feature;

use App\Filament\Resources\PriceEntryResource\Pages\ListPriceEntries;
use App\Http\Middleware\SetAdminLocale;
use App\Http\Middleware\SetSalesLocale;
use App\Models\Brand;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminBilingualLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected SalesUser $salesUser;

    protected Brand $audi;

    protected PriceEntry $entry;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $guard = config('auth.defaults.guard', 'web');
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);

        $this->superAdmin = User::factory()->create([
            'name'     => 'Panel Super Admin',
            'username' => 'bilingual_super_admin',
        ]);
        $this->superAdmin->assignRole($superAdminRole);

        $this->salesUser = SalesUser::forceCreate([
            'name'        => 'Sales Rep Isolation',
            'email'       => 'iso-rep@eltarek.test',
            'username'    => 'iso_rep',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->audi = Brand::create(['name' => 'Audi']);

        $this->entry = PriceEntry::create([
            'crm_id'           => 'CRM-AUDI-777',
            'brand_id'         => $this->audi->id,
            'model_name'       => 'Q5',
            'model_sales_code' => 'AUDI-Q5-2026',
            'year'             => 2026,
            'official_price'   => 3_100_000,
            'execution_price'  => 3_200_000,
            'hold_status'      => 'NO',
        ]);
    }

    public function test_admin_translation_files_have_identical_keys_in_english_and_arabic(): void
    {
        $en = Arr::dot(require lang_path('en/admin.php'));
        $ar = Arr::dot(require lang_path('ar/admin.php'));

        $missingInAr = array_diff_key($en, $ar);
        $missingInEn = array_diff_key($ar, $en);

        $this->assertSame([], array_keys($missingInAr), 'Missing Arabic admin translation keys.');
        $this->assertSame([], array_keys($missingInEn), 'Missing English admin translation keys.');
    }

    public function test_admin_panel_defaults_to_english_ltr_and_switches_to_arabic_rtl_persisting_across_pages(): void
    {
        // 1. Default English (LTR) on /admin/price-entries
        $this->actingAs($this->superAdmin, 'web')
            ->get('/admin/price-entries')
            ->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('dir="ltr"', false)
            ->assertSee('data-admin-locale-switcher', false)
            ->assertSee('Price Entries')
            ->assertSee('Requires Review')
            ->assertSee('العربية');

        // 2. Switch Admin locale to Arabic (RTL)
        $this->actingAs($this->superAdmin, 'web')
            ->from('/admin/price-entries')
            ->post(route('admin.locale.switch'), ['locale' => 'ar'])
            ->assertRedirect('/admin/price-entries')
            ->assertSessionHas(SetAdminLocale::SESSION_KEY, 'ar');

        // 3. Verify persistence & Arabic RTL rendering on /admin/price-entries and /admin/bulk-offers
        $this->actingAs($this->superAdmin, 'web')
            ->withSession([SetAdminLocale::SESSION_KEY => 'ar'])
            ->get('/admin/price-entries')
            ->assertOk()
            ->assertSee('lang="ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('قائمة الأسعار')
            ->assertSee('يتطلب مراجعة')
            ->assertSee('كود البيع')
            ->assertSee('الماركة')
            ->assertSee('EN');

        $this->actingAs($this->superAdmin, 'web')
            ->withSession([SetAdminLocale::SESSION_KEY => 'ar'])
            ->get('/admin/bulk-offers')
            ->assertOk()
            ->assertSee('lang="ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('إدارة العروض الجماعية');

        // 4. Guest /admin/login respects admin_locale=ar and exposes switcher
        auth('web')->logout();
        $this->withSession([SetAdminLocale::SESSION_KEY => 'ar'])
            ->get('/admin/login')
            ->assertOk()
            ->assertSee('lang="ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('data-admin-locale-switcher', false);

        // 5. Switch Admin back to English (LTR)
        $this->actingAs($this->superAdmin, 'web')
            ->withSession([SetAdminLocale::SESSION_KEY => 'ar'])
            ->from('/admin/price-entries')
            ->post(route('admin.locale.switch'), ['locale' => 'en'])
            ->assertRedirect('/admin/price-entries')
            ->assertSessionHas(SetAdminLocale::SESSION_KEY, 'en');

        $this->actingAs($this->superAdmin, 'web')
            ->withSession([SetAdminLocale::SESSION_KEY => 'en'])
            ->get('/admin/price-entries')
            ->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('dir="ltr"', false)
            ->assertSee('Price Entries');
    }

    public function test_price_entries_excel_column_filters_work_and_translate_in_arabic_livewire(): void
    {
        $this->actingAs($this->superAdmin, 'web');
        app()->setLocale('ar');

        Livewire::test(ListPriceEntries::class)
            ->assertOk()
            ->assertSee('كود البيع')
            ->assertSee('تصفية: كود البيع')
            ->call('applyColumnFilter', 'model_sales_code', ['values' => ['AUDI-Q5-2026']])
            ->assertCanSeeTableRecords([$this->entry])
            ->call('applyColumnFilter', 'model_sales_code', ['values' => ['NON-EXISTENT-CODE']])
            ->assertCanNotSeeTableRecords([$this->entry])
            ->call('clearColumnFilter', 'model_sales_code')
            ->assertCanSeeTableRecords([$this->entry]);

        // Shared Excel filter popover rendered once on the Admin layout translates cleanly in Arabic
        $this->actingAs($this->superAdmin, 'web')
            ->withSession([SetAdminLocale::SESSION_KEY => 'ar'])
            ->get('/admin/price-entries')
            ->assertOk()
            ->assertSee('تحديد الكل');
    }

    public function test_admin_and_sales_locales_remain_strictly_isolated_in_same_session(): void
    {
        // Admin set to Arabic, Sales explicitly English (or unset) -> each keeps its own locale
        $session = [
            SetAdminLocale::SESSION_KEY => 'ar',
            SetSalesLocale::SESSION_KEY => 'en',
        ];

        $this->actingAs($this->superAdmin, 'web')
            ->withSession($session)
            ->get('/admin/price-entries')
            ->assertOk()
            ->assertSee('lang="ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('قائمة الأسعار');

        $this->actingAs($this->salesUser, 'sales')
            ->withSession($session)
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr"', false)
            ->assertSee('Assigned Brands');

        // Reversed: Admin English, Sales Arabic
        $reversedSession = [
            SetAdminLocale::SESSION_KEY => 'en',
            SetSalesLocale::SESSION_KEY => 'ar',
        ];

        $this->actingAs($this->superAdmin, 'web')
            ->withSession($reversedSession)
            ->get('/admin/price-entries')
            ->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('dir="ltr"', false)
            ->assertSee('Price Entries');

        $this->actingAs($this->salesUser, 'sales')
            ->withSession($reversedSession)
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('الماركات المتاحة');
    }

    public function test_admin_locale_switcher_validates_locale_and_blocks_external_or_sales_redirects(): void
    {
        // Invalid locale fails validation
        $this->actingAs($this->superAdmin, 'web')
            ->post(route('admin.locale.switch'), ['locale' => 'de'])
            ->assertSessionHasErrors('locale');

        // Spoofed external host must fall back safely to /admin
        $this->actingAs($this->superAdmin, 'web')
            ->withHeader('Referer', 'https://evil.example/phish')
            ->post(route('admin.locale.switch'), ['locale' => 'ar'])
            ->assertRedirect(url('/admin'));

        // Cross-portal /sales referer must NOT redirect to /sales; falls back safely to /admin
        $this->actingAs($this->superAdmin, 'web')
            ->withHeader('Referer', url('/sales/offers'))
            ->post(route('admin.locale.switch'), ['locale' => 'ar'])
            ->assertRedirect(url('/admin'));

        // Guest with invalid referer falls back to /admin/login
        auth('web')->logout();
        $this->withHeader('Referer', 'https://evil.example/login')
            ->post(route('admin.locale.switch'), ['locale' => 'ar'])
            ->assertRedirect(route('filament.admin.auth.login'));
    }
}
