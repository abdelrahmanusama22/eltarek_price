<?php

namespace Tests\Feature;

use App\Http\Middleware\SetSalesLocale;
use App\Livewire\Sales\Profile;
use App\Livewire\Sales\QuickFilter;
use App\Models\Brand;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SalesBilingualLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected SalesUser $salesUser;

    protected Brand $brand;

    protected PriceEntry $entry;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->salesUser = SalesUser::forceCreate([
            'name'        => 'Omar Adel',
            'email'       => 'omar@eltarek.test',
            'username'    => 'omar_a',
            'phone'       => '01012345678',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->brand = Brand::create([
            'name' => 'Audi',
        ]);

        $this->entry = PriceEntry::create([
            'crm_id'           => 'CRM-Q3-01',
            'brand_id'         => $this->brand->id,
            'model_name'       => 'Q3',
            'model_sales_code' => 'AUDI-Q3-26',
            'year'             => 2026,
            'official_price'   => 2_500_000,
            'execution_price'  => 2_450_000,
            'hold_status'      => 'NO',
        ]);
    }

    public function test_translation_files_have_identical_keys_in_english_and_arabic(): void
    {
        $en = Arr::dot(require lang_path('en/sales.php'));
        $ar = Arr::dot(require lang_path('ar/sales.php'));

        $missingInAr = array_diff_key($en, $ar);
        $missingInEn = array_diff_key($ar, $en);

        $this->assertSame([], array_keys($missingInAr), 'Missing Arabic translation keys.');
        $this->assertSame([], array_keys($missingInEn), 'Missing English translation keys.');
    }

    public function test_sales_portal_defaults_to_english_ltr_and_switches_to_arabic_rtl_persisting_across_pages(): void
    {
        // 1. Default English (LTR)
        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr"', false)
            ->assertSee('Assigned Brands')
            ->assertSee('Cashback Calculator')
            ->assertSee('Hot Deals')
            ->assertSee('العربية');

        // 2. Switch to Arabic (RTL)
        $this->actingAs($this->salesUser, 'sales')
            ->from(route('sales.dashboard'))
            ->post(route('sales.locale.switch'), ['locale' => 'ar'])
            ->assertRedirect(route('sales.dashboard'))
            ->assertSessionHas(SetSalesLocale::SESSION_KEY, 'ar');

        // 3. Verify persistence across Sales Portal pages
        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('الماركات المتاحة')
            ->assertSee('حاسبة الكاش باك')
            ->assertSee('العروض')
            ->assertSee('EN');

        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->get(route('sales.offers'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('العروض الخاصة');

        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->get(route('sales.cashback-calculator'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('حاسبة الكاش باك والأقساط');

        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->get(route('sales.price-entry', $this->entry->id))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('السعر الرسمي')
            ->assertSee('AUDI-Q3-26');

        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->get(route('sales.profile'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('الملف الشخصي')
            ->assertSee('تغيير كلمة المرور');

        // 4. Switch back to English (LTR)
        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->from(route('sales.profile'))
            ->post(route('sales.locale.switch'), ['locale' => 'en'])
            ->assertRedirect(route('sales.profile'))
            ->assertSessionHas(SetSalesLocale::SESSION_KEY, 'en');

        $this->actingAs($this->salesUser, 'sales')
            ->withSession([SetSalesLocale::SESSION_KEY => 'en'])
            ->get(route('sales.profile'))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr"', false)
            ->assertSee('My Profile')
            ->assertSee('Change Password');
    }

    public function test_guest_auth_pages_and_livewire_components_respect_selected_locale(): void
    {
        // Guest login & register in Arabic
        $this->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->get(route('sales.login'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('بوابة المبيعات')
            ->assertSee('تسجيل الدخول');

        $this->withSession([SetSalesLocale::SESSION_KEY => 'ar'])
            ->get(route('sales.register'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertSee('تسجيل مندوب مبيعات جديد');

        // Livewire QuickFilter in Arabic
        $this->actingAs($this->salesUser, 'sales');
        app()->setLocale('ar');

        Livewire::test(QuickFilter::class)
            ->assertOk()
            ->assertSee('تصفية حسب الماركة')
            ->set('selectedBrand', $this->brand->id)
            ->assertSee('Q3')
            ->assertSee('موديلات Audi')
            ->assertSee('عرض أكواد البيع');

        // Livewire Profile in Arabic
        Livewire::test(Profile::class)
            ->assertOk()
            ->assertSee('الملف الشخصي')
            ->assertSee('حفظ التعديلات');

        // Reset to English and verify Livewire QuickFilter
        app()->setLocale('en');
        Livewire::test(QuickFilter::class)
            ->assertOk()
            ->assertSee('Filter by Brand')
            ->set('selectedBrand', $this->brand->id)
            ->assertSee('Audi Models')
            ->assertSee('View Sales Codes');
    }

    public function test_locale_switcher_validates_locale_and_blocks_external_open_redirect(): void
    {
        // Reject unsupported locale
        $this->actingAs($this->salesUser, 'sales')
            ->post(route('sales.locale.switch'), ['locale' => 'fr'])
            ->assertSessionHasErrors('locale');

        // Spoofed external Referer must fall back safely to Sales Portal dashboard
        $this->actingAs($this->salesUser, 'sales')
            ->withHeader('Referer', 'https://evil.example/phishing')
            ->post(route('sales.locale.switch'), ['locale' => 'ar'])
            ->assertRedirect(route('sales.dashboard'));

        // Spoofed /admin Referer must fall back safely to Sales Portal dashboard
        $this->actingAs($this->salesUser, 'sales')
            ->withHeader('Referer', url('/admin/users'))
            ->post(route('sales.locale.switch'), ['locale' => 'ar'])
            ->assertRedirect(route('sales.dashboard'));
    }
}
