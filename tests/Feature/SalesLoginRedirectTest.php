<?php

namespace Tests\Feature;

use App\Models\SalesUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesLoginRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected SalesUser $approvedRep;

    protected SalesUser $pendingRep;

    protected function setUp(): void
    {
        parent::setUp();

        $this->approvedRep = SalesUser::forceCreate([
            'name'        => 'Approved Rep',
            'email'       => 'rep@eltarek.test',
            'username'    => 'approved_rep',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->pendingRep = SalesUser::forceCreate([
            'name'        => 'Pending Rep',
            'email'       => 'pending@eltarek.test',
            'username'    => 'pending_rep',
            'password'    => 'password123',
            'is_approved' => false,
        ]);
    }

    public function test_login_page_sets_no_store_headers_to_prevent_stale_csrf_tokens(): void
    {
        $response = $this->get(route('sales.login'));

        $response->assertOk();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeIntendedUrlsProvider(): array
    {
        return [
            'admin dashboard'        => ['/admin'],
            'admin resource'         => ['/admin/price-entries'],
            'push subscription POST' => ['/sales/push-subscriptions'],
            'sales logout POST'      => ['/sales/logout'],
            'sales login loop'       => ['/sales/login'],
            'sales register'         => ['/sales/register'],
            'livewire endpoint'      => ['/livewire/update'],
            'external domain'        => ['https://evil.example.com/sales/offers'],
            'javascript scheme'      => ['javascript:alert(1)'],
            'nonexistent 404 route'  => ['/sales/this-page-does-not-exist'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unsafeIntendedUrlsProvider')]
    public function test_sales_login_falls_back_to_dashboard_when_intended_url_is_unsafe_or_invalid(string $unsafeIntended): void
    {
        $response = $this->withSession(['url.intended' => $unsafeIntended])
            ->post(route('sales.login.post'), [
                'email'    => 'rep@eltarek.test',
                'password' => 'password123',
            ]);

        $response->assertRedirect(route('sales.dashboard'));
        $this->assertAuthenticatedAs($this->approvedRep, 'sales');
    }

    public function test_sales_login_preserves_valid_sales_portal_get_intended_url(): void
    {
        $validTarget = route('sales.offers');

        $response = $this->withSession(['url.intended' => $validTarget])
            ->post(route('sales.login.post'), [
                'email'    => 'rep@eltarek.test',
                'password' => 'password123',
            ]);

        $response->assertRedirect($validTarget);
        $this->assertAuthenticatedAs($this->approvedRep, 'sales');
    }

    public function test_unapproved_sales_user_is_blocked_at_login_and_revoked_mid_session_cleanly(): void
    {
        // 1. Unapproved login attempt redirects cleanly back to login with error
        $this->post(route('sales.login.post'), [
            'email'    => 'pending@eltarek.test',
            'password' => 'password123',
        ])
            ->assertRedirect(route('sales.login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest('sales');

        // 2. Revoking approval mid-session cleanly logs out and redirects to login
        $this->actingAs($this->approvedRep, 'sales');
        $this->approvedRep->forceFill(['is_approved' => false])->save();

        $this->get(route('sales.dashboard'))
            ->assertRedirect(route('sales.login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest('sales');
    }
}
