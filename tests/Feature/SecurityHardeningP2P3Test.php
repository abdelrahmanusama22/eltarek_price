<?php

namespace Tests\Feature;

use App\Exports\CarExcelExport;
use App\Exports\DynamicPriceListExport;
use App\Exports\GlobalPriceHistoryExport;
use App\Exports\PriceEntriesExport;
use App\Exports\PriceHistoryExport;
use App\Jobs\NotifyCatalogUpdateJob;
use App\Livewire\Sales\QuickFilter;
use App\Models\Brand;
use App\Models\Car;
use App\Models\OfferTemplate;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use App\Support\SpreadsheetSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityHardeningP2P3Test extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $guard = config('auth.defaults.guard', 'web');
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);
        $this->superAdmin = User::factory()->create(['username' => 'p2p3_super_admin']);
        $this->superAdmin->assignRole($superAdminRole);
    }

    public function test_p2_quick_filter_safely_serializes_crafted_brand_and_model_names(): void
    {
        $craftedBrand = "O'Brien \"Audi\" </script><img src=x onerror=alert(1)>";
        $craftedModel = "Model' + alert(1) + \"<b>X</b>\"";

        $brand = Brand::create(['name' => $craftedBrand]);

        PriceEntry::create([
            'crm_id'           => 'CRM-XSS-1',
            'brand_id'         => $brand->id,
            'model_name'       => $craftedModel,
            'model_sales_code' => 'XSS-CODE-1',
            'year'             => 2026,
            'official_price'   => 1_500_000,
            'execution_price'  => 1_600_000,
            'hold_status'      => 'NO',
        ]);

        $salesUser = SalesUser::forceCreate([
            'name'        => 'Quick Filter Rep',
            'email'       => 'qf-sec@eltarek.test',
            'username'    => 'qf_sec',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->actingAs($salesUser, 'sales');

        $html = Livewire::test(QuickFilter::class)
            ->set('selectedBrand', $brand->id)
            ->assertOk()
            ->html();

        // Must never contain raw HTML/attribute breakout tags or unescaped JS breakout
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
        $this->assertStringNotContainsString('</script>', $html);
        $this->assertStringNotContainsString("name: 'O\\'Brien", $html);
        $this->assertStringContainsString('JSON.parse(', $html);
    }

    public function test_p2_spreadsheet_exports_neutralize_formula_and_csv_injection(): void
    {
        // 1. Unit checks on SpreadsheetSanitizer
        $this->assertSame("'=SUM(A1:A10)", SpreadsheetSanitizer::sanitizeCell('=SUM(A1:A10)'));
        $this->assertSame("'+cmd|' /C calc'!A0", SpreadsheetSanitizer::sanitizeCell("+cmd|' /C calc'!A0"));
        $this->assertSame("'-2+3+cmd|' /C calc'!A0", SpreadsheetSanitizer::sanitizeCell("-2+3+cmd|' /C calc'!A0"));
        $this->assertSame("'@SUM(1+1)", SpreadsheetSanitizer::sanitizeCell('@SUM(1+1)'));
        $this->assertSame("'\t=1+1", SpreadsheetSanitizer::sanitizeCell("\t=1+1"));
        $this->assertSame("'\r=1+1", SpreadsheetSanitizer::sanitizeCell("\r=1+1"));
        $this->assertSame("'  =HYPERLINK(\"http://evil.test\")", SpreadsheetSanitizer::sanitizeCell('  =HYPERLINK("http://evil.test")'));

        // Legitimate numeric and standard strings remain untouched
        $this->assertSame(2_000_000, SpreadsheetSanitizer::sanitizeCell(2_000_000));
        $this->assertSame(1250.5, SpreadsheetSanitizer::sanitizeCell(1250.5));
        $this->assertSame('2100000.00', SpreadsheetSanitizer::sanitizeCell('2100000.00'));
        $this->assertSame('Audi A5', SpreadsheetSanitizer::sanitizeCell('Audi A5'));
        $this->assertNull(SpreadsheetSanitizer::sanitizeCell(null));

        // 2. Integration across all 5 Excel Export classes
        $evilBrand = Brand::create(['name' => '=HYPERLINK("https://evil.test")']);
        $evilCauser = User::factory()->create([
            'name'     => '+CMD|calc',
            'username' => 'evil_causer',
        ]);

        $car = Car::create([
            'crm_id'           => '=CRM1',
            'brand_id'         => $evilBrand->id,
            'model_name'       => '@IMPORTXML("http://evil.test","/")',
            'model_sales_code' => '-1+1',
            'category'         => "\t=1+1",
            'year'             => 2026,
            'official_price'   => 2_000_000,
            'crm_hold_status'  => 'NO',
        ]);

        $entry = PriceEntry::create([
            'crm_id'           => '=CRM1',
            'car_id'           => $car->id,
            'brand_id'         => $evilBrand->id,
            'model_name'       => '@MODEL',
            'model_sales_code' => '-CODE',
            'year'             => 2026,
            'official_price'   => 2_000_000,
            'execution_price'  => 2_100_000,
            'hold_status'      => 'NO',
            'offers'           => [
                [
                    'id'          => 'evil_offer',
                    'title'       => '=SUM(1,2)',
                    'offer_type'  => 'fixed',
                    'price_basis' => 'execution',
                    'value'       => -10_000,
                    'is_active'   => true,
                ],
            ],
            'available_colors' => [
                ['color_name' => '=COLOR'],
            ],
        ]);
        $entry->load(['brand', 'car']);
        $car->load('brand');

        $this->actingAs($this->superAdmin);

        // DynamicPriceListExport headings & rows
        $dynExport = new DynamicPriceListExport();
        $dynHeadings = $dynExport->headings()[1];
        $this->assertContains("'=SUM(1,2)", $dynHeadings);
        $dynRow = $dynExport->map($entry);
        $this->assertSame("'=HYPERLINK(\"https://evil.test\")", $dynRow[0]);
        $this->assertSame("'@MODEL", $dynRow[1]);
        $this->assertSame("'-CODE", $dynRow[2]);

        // PriceEntriesExport
        $peExport = new PriceEntriesExport();
        $peRow = $peExport->map($entry);
        $this->assertSame("'=CRM1", $peRow[1]);
        $this->assertSame("'=HYPERLINK(\"https://evil.test\")", $peRow[2]);
        $this->assertSame("'@MODEL", $peRow[3]);
        $this->assertSame("'-CODE", $peRow[4]);
        $this->assertSame("'=COLOR", $peRow[10]);

        // CarExcelExport
        $carExport = new CarExcelExport();
        $carRow = $carExport->map($car);
        $this->assertSame("'=HYPERLINK(\"https://evil.test\")", $carRow[2]);
        $this->assertSame("'@IMPORTXML(\"http://evil.test\",\"/\")", $carRow[3]);
        $this->assertSame("'-1+1", $carRow[4]);
        $this->assertSame("'\t=1+1", $carRow[5]);

        // PriceHistoryExport & GlobalPriceHistoryExport
        $activity = new Activity();
        $activity->log_name = 'price_entry';
        $activity->description = 'updated';
        $activity->event = 'updated';
        $activity->subject_type = $entry->getMorphClass();
        $activity->subject_id = $entry->id;
        $activity->causer_type = $evilCauser->getMorphClass();
        $activity->causer_id = $evilCauser->id;
        $activity->attribute_changes = [
            'old'        => ['execution_price' => 2_000_000],
            'attributes' => ['execution_price' => 2_100_000],
        ];
        $activity->save();

        $historyExport = new PriceHistoryExport(Activity::query()->whereKey($activity->id));
        $historyRows = $historyExport->collection();
        $this->assertCount(1, $historyRows);
        $this->assertSame("'+CMD|calc", $historyRows->first()[2]);

        $globalExport = new GlobalPriceHistoryExport(now()->toDateString(), now()->toDateString());
        $activity->load(['causer', 'subject.brand']);
        $globalRow = $globalExport->map($activity);
        $this->assertSame("'+CMD|calc", $globalRow[2]);
        $this->assertSame("'=HYPERLINK(\"https://evil.test\")", $globalRow[4]);
        $this->assertSame("'@MODEL", $globalRow[5]);
        $this->assertSame("'-CODE", $globalRow[6]);
    }

    public function test_p2_models_protect_sensitive_attributes_from_mass_assignment(): void
    {
        // 1. OfferTemplate uses an explicit $fillable allowlist (not $guarded = [])
        $templateModel = new OfferTemplate();
        $this->assertNotEmpty($templateModel->getFillable());
        $this->assertSame(
            ['name', 'slug', 'offer_type', 'price_basis', 'value', 'is_active', 'is_published_to_sales', 'published_at'],
            $templateModel->getFillable(),
        );

        $template = OfferTemplate::create([
            'id'          => 99999,
            'name'        => 'Cash Discount',
            'slug'        => 'cash-discount-sec',
            'offer_type'  => 'fixed',
            'price_basis' => 'execution',
            'value'       => '-5000',
            'is_active'   => true,
        ]);
        $this->assertNotSame(99999, $template->id);

        // 2. User blocks mass-assignment of `role` and `all_brands`
        $user = User::create([
            'name'       => 'Mass Assign Test',
            'email'      => 'mass-user@eltarek.test',
            'username'   => 'mass_user',
            'password'   => 'password123',
            'role'       => 'super_admin',
            'all_brands' => true,
        ]);
        $user->refresh();
        $this->assertFalse((bool) $user->all_brands);
        $this->assertNotSame('super_admin', $user->role);

        // 3. SalesUser blocks mass-assignment of `is_approved`
        $salesUser = SalesUser::create([
            'name'        => 'Self Approve Attempt',
            'email'       => 'self-approve@eltarek.test',
            'username'    => 'self_approve',
            'password'    => 'password123',
            'is_approved' => true,
        ]);
        $salesUser->refresh();
        $this->assertFalse((bool) $salesUser->is_approved);
    }

    public function test_p2_sales_portal_layouts_use_local_assets_instead_of_tailwind_cdn(): void
    {
        $salesUser = SalesUser::forceCreate([
            'name'        => 'Asset Check Rep',
            'email'       => 'assets@eltarek.test',
            'username'    => 'assets_rep',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->get(route('sales.login'))
            ->assertOk()
            ->assertDontSee('cdn.tailwindcss.com', false);

        $this->get(route('sales.register'))
            ->assertOk()
            ->assertDontSee('cdn.tailwindcss.com', false);

        $this->actingAs($salesUser, 'sales')
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertDontSee('cdn.tailwindcss.com', false);
    }

    public function test_p3_outbound_catalog_webhook_reads_config_and_signs_hmac_header(): void
    {
        // 1. Empty webhook URL skips cleanly without dispatching HTTP calls
        config([
            'services.catalog_webhook.url'    => null,
            'services.catalog_webhook.secret' => 'whsec_test_123',
        ]);

        (new NotifyCatalogUpdateJob(['event' => 'noop']))->handle();
        Http::assertNothingSent();

        // 2. Configured URL & secret sends exact JSON body signed with X-Webhook-Signature
        $webhookUrl = 'https://crm.eltarek.example/api/webhook/trigger-catalog-sync';
        $webhookSecret = 'whsec_prod_secret_987654321';

        config([
            'services.catalog_webhook.url'    => $webhookUrl,
            'services.catalog_webhook.secret' => $webhookSecret,
        ]);

        (new NotifyCatalogUpdateJob(['event' => 'price_updated', 'entry_id' => 42]))->handle();

        Http::assertSent(function (HttpClientRequest $request) use ($webhookUrl, $webhookSecret): bool {
            $expectedSignature = NotifyCatalogUpdateJob::signPayload($request->body(), $webhookSecret);

            return $request->url() === $webhookUrl
                && $request->method() === 'POST'
                && $request->hasHeader('X-Webhook-Timestamp')
                && $request->header('X-Webhook-Signature')[0] === $expectedSignature
                && $request['event'] === 'price_updated'
                && $request['entry_id'] === 42;
        });
    }

    public function test_p3_security_headers_hsts_over_https_and_per_ip_login_throttle(): void
    {
        // 1. Plain HTTP response carries baseline security headers without HSTS
        $httpResponse = $this->get(route('sales.login'));
        $httpResponse
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()')
            ->assertHeaderMissing('Strict-Transport-Security');

        // 2. HTTPS request behind a trusted reverse proxy sets HSTS
        config(['trustedproxy.proxies' => '*']);

        $httpsResponse = $this->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get(route('sales.login'));
        $httpsResponse
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        // 3. Per-IP failed-attempt login limiter blocks credential spraying across distinct emails
        $ipKey = 'sales-login-ip|127.0.0.1';
        RateLimiter::clear($ipKey);
        for ($i = 0; $i < 20; $i++) {
            RateLimiter::hit($ipKey, 60);
        }

        $this->post(route('sales.login.post'), [
            'email'    => 'brand-new-target@eltarek.test',
            'password' => 'wrong-pass',
        ])->assertSessionHasErrors('email');

        RateLimiter::clear($ipKey);
    }

    public function test_sales_portal_routes_render_without_500_when_vite_manifest_is_missing(): void
    {
        Brand::create(['name' => 'Audi']);

        $salesUser = SalesUser::forceCreate([
            'name'        => 'Production Rep',
            'email'       => 'prod-rep@eltarek.test',
            'username'    => 'prod_rep',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $manifestPath = public_path('build/manifest.json');
        $backupPath = public_path('build/manifest.json.bak_test');
        $movedManifest = false;

        try {
            if (file_exists($manifestPath)) {
                rename($manifestPath, $backupPath);
                $movedManifest = true;
            }

            // 1. Guest GET /sales cleanly redirects to /sales/login without 500
            $this->get('/sales')->assertRedirect(route('sales.login'));

            // 2. Login & Register pages render 200 using tracked local fallback CSS (no CDN, no 500)
            $this->get(route('sales.login'))
                ->assertOk()
                ->assertSee('css/sales-portal.css', false)
                ->assertDontSee('cdn.tailwindcss.com', false);

            $this->get(route('sales.register'))
                ->assertOk()
                ->assertSee('css/sales-portal.css', false)
                ->assertDontSee('cdn.tailwindcss.com', false);

            // 3. Authenticated GET /sales (including remember-me login) renders 200 without 500
            $this->post(route('sales.login.post'), [
                'email'    => 'prod-rep@eltarek.test',
                'password' => 'password123',
                'remember' => 'on',
            ])->assertRedirect(route('sales.dashboard'));

            $this->get('/sales')
                ->assertOk()
                ->assertSee('Assigned Brands')
                ->assertSee('css/sales-portal.css', false)
                ->assertDontSee('cdn.tailwindcss.com', false);

            // 4. Friendly error view also renders cleanly without crashing on missing Vite manifest
            $friendlyHtml = view('errors.friendly', [
                'status' => 403,
                'title'  => 'غير مصرّح',
                'body'   => 'لا تملك الصلاحية.',
                'level'  => 'danger',
            ])->render();

            $this->assertStringContainsString('css/sales-portal.css', $friendlyHtml);
            $this->assertStringNotContainsString('cdn.tailwindcss.com', $friendlyHtml);
        } finally {
            if ($movedManifest && file_exists($backupPath)) {
                rename($backupPath, $manifestPath);
            }
        }
    }
}
