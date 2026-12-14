<?php

namespace Tests\Feature;

use App\Http\Controllers\Sales\PushSubscriptionController;
use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Notifications\VehiclePriceUpdatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

class SalesWebPushNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected SalesUser $subscribedRep;

    protected SalesUser $unsubscribedRep;

    protected SalesUser $unapprovedRep;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        PushSubscriptionController::$dnsResolver = static fn (string $host): array => ['142.250.190.10'];

        $this->subscribedRep = SalesUser::forceCreate([
            'name'        => 'Ahmed Sales',
            'email'       => 'ahmed@eltarek.test',
            'username'    => 'ahmed_sales',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->unsubscribedRep = SalesUser::forceCreate([
            'name'        => 'Mona Sales',
            'email'       => 'mona@eltarek.test',
            'username'    => 'mona_sales',
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->unapprovedRep = SalesUser::forceCreate([
            'name'        => 'Pending Sales',
            'email'       => 'pending@eltarek.test',
            'username'    => 'pending_sales',
            'password'    => 'password123',
            'is_approved' => false,
        ]);
    }

    protected function tearDown(): void
    {
        PushSubscriptionController::$dnsResolver = null;
        parent::tearDown();
    }

    public function test_authenticated_sales_user_can_store_update_and_delete_push_subscription(): void
    {
        $endpoint = 'https://fcm.googleapis.com/fcm/send/example-endpoint-token-123';

        // Guest cannot subscribe (redirected to sales login by auth:sales guard)
        $this->postJson(route('sales.push-subscriptions.store'), [
            'endpoint' => $endpoint,
            'keys'     => [
                'p256dh' => 'BExampleP256dhPublicKeyString1234567890',
                'auth'   => 'ExampleAuthSecret1234',
            ],
        ])->assertRedirect(route('sales.login'));

        // Authenticated SalesUser subscribes
        $this->actingAs($this->subscribedRep, 'sales')
            ->postJson(route('sales.push-subscriptions.store'), [
                'endpoint'        => $endpoint,
                'contentEncoding' => 'aes128gcm',
                'keys'            => [
                    'p256dh' => 'BExampleP256dhPublicKeyString1234567890',
                    'auth'   => 'ExampleAuthSecret1234',
                ],
            ])
            ->assertOk()
            ->assertJson([
                'success'    => true,
                'subscribed' => true,
            ]);

        $this->assertSame(1, $this->subscribedRep->pushSubscriptions()->count());
        $sub = $this->subscribedRep->pushSubscriptions()->first();
        $this->assertSame($endpoint, $sub->endpoint);
        $encoding = $sub->content_encoding instanceof \BackedEnum ? $sub->content_encoding->value : $sub->content_encoding;
        $this->assertSame('aes128gcm', $encoding);

        // Re-subscribing same endpoint updates in-place (no duplicate rows)
        $this->actingAs($this->subscribedRep, 'sales')
            ->postJson(route('sales.push-subscriptions.store'), [
                'endpoint'        => $endpoint,
                'contentEncoding' => 'aesgcm',
                'keys'            => [
                    'p256dh' => 'BUpdatedP256dhKey99999999999999999999',
                    'auth'   => 'UpdatedAuth9999',
                ],
            ])
            ->assertOk();

        $this->assertSame(1, $this->subscribedRep->pushSubscriptions()->count());
        $this->assertSame('BUpdatedP256dhKey99999999999999999999', $this->subscribedRep->pushSubscriptions()->first()->public_key);

        // Delete subscription
        $this->actingAs($this->subscribedRep, 'sales')
            ->deleteJson(route('sales.push-subscriptions.destroy'), [
                'endpoint' => $endpoint,
            ])
            ->assertOk()
            ->assertJson([
                'success'    => true,
                'subscribed' => false,
            ]);

        $this->assertSame(0, $this->subscribedRep->pushSubscriptions()->count());
    }

    public function test_price_offer_and_hold_changes_dispatch_arabic_webpush_with_direct_vehicle_url(): void
    {
        Notification::fake();

        // Give subscribedRep and unapprovedRep push subscriptions
        $this->subscribedRep->updatePushSubscription(
            'https://fcm.googleapis.com/fcm/send/rep-approved-1',
            'BApprovedKey1234567890',
            'ApprovedAuth1234',
            'aes128gcm'
        );
        $this->unapprovedRep->updatePushSubscription(
            'https://fcm.googleapis.com/fcm/send/rep-unapproved-1',
            'BUnapprovedKey1234567890',
            'UnapprovedAuth1234',
            'aes128gcm'
        );

        $brand = Brand::create(['name' => 'MG']);
        $car = Car::create([
            'crm_id'           => 'CRM-MG-5-2027',
            'brand_id'         => $brand->id,
            'model_name'       => '5 Luxury',
            'model_sales_code' => 'MG 5 Luxury 2027',
            'year'             => 2027,
            'official_price'   => 950_000,
            'crm_hold_status'  => 'NO',
        ]);

        // 1. Newly published visible entry dispatches notification ONLY to approved + subscribed rep
        $entry = PriceEntry::create([
            'car_id'           => $car->id,
            'crm_id'           => 'CRM-MG-5-2027',
            'brand_id'         => $brand->id,
            'model_name'       => '5 Luxury',
            'model_sales_code' => 'MG 5 Luxury 2027',
            'year'             => 2027,
            'official_price'   => 950_000,
            'execution_price'  => 980_000,
            'hold_status'      => 'NO',
            'offers'           => [],
        ]);

        Notification::assertSentTo(
            $this->subscribedRep,
            VehiclePriceUpdatedNotification::class,
            function (VehiclePriceUpdatedNotification $notification, array $channels) use ($car, $entry): bool {
                $payload = $notification->toWebPush($this->subscribedRep, $notification)->toArray();

                return in_array(WebPushChannel::class, $channels, true)
                    && str_contains($notification->title, 'سيارة جديدة')
                    && str_contains($notification->title, 'MG 5 Luxury 2027')
                    && $payload['tag'] === 'vehicle-price-' . $entry->id
                    && ($payload['data']['url'] ?? null) === route('sales.price', $car);
            }
        );
        Notification::assertNotSentTo($this->unsubscribedRep, VehiclePriceUpdatedNotification::class);
        Notification::assertNotSentTo($this->unapprovedRep, VehiclePriceUpdatedNotification::class);

        // 2. Price update dispatches notification with Arabic price summary
        Notification::fake();
        $entry->update([
            'execution_price' => 1_020_000,
        ]);

        Notification::assertSentTo(
            $this->subscribedRep,
            VehiclePriceUpdatedNotification::class,
            function (VehiclePriceUpdatedNotification $notification) use ($car): bool {
                return str_contains($notification->title, 'تحديث سعر')
                    && str_contains($notification->body, '1,020,000')
                    && $notification->url === route('sales.price', $car);
            }
        );

        // 3. Dynamic Offers update dispatches offer notification
        Notification::fake();
        $entry->update([
            'offers' => [
                [
                    'id'          => 'cash_offer',
                    'title'       => 'Cash Offer',
                    'price_basis' => PriceEntry::OFFER_BASIS_OFFICIAL,
                    'offer_type'  => 'fixed',
                    'value'       => -20_000,
                    'is_active'   => true,
                ],
            ],
        ]);

        Notification::assertSentTo(
            $this->subscribedRep,
            VehiclePriceUpdatedNotification::class,
            fn (VehiclePriceUpdatedNotification $n): bool => str_contains($n->title, 'تحديث عروض')
                && str_contains($n->body, 'عرض')
        );

        // 4. Hold status update dispatches availability notification
        Notification::fake();
        $entry->update([
            'hold_status' => 'Wishing List',
        ]);

        Notification::assertSentTo(
            $this->subscribedRep,
            VehiclePriceUpdatedNotification::class,
            fn (VehiclePriceUpdatedNotification $n): bool => str_contains($n->title, 'تحديث التوفر')
                && str_contains($n->body, 'Wishing List')
        );

        // 5. No-op save & unrelated notes edit do NOT spam notifications
        Notification::fake();
        $entry->update([
            'additional_info' => 'Internal note update only',
        ]);
        $entry->save();

        Notification::assertNothingSent();

        // 6. Creating a hidden STOP entry does NOT notify sales reps
        Notification::fake();
        PriceEntry::create([
            'car_id'           => null,
            'crm_id'           => 'CRM-HIDDEN-STOP',
            'brand_id'         => $brand->id,
            'model_name'       => 'ZS',
            'model_sales_code' => 'MG ZS STOP',
            'year'             => 2027,
            'official_price'   => 900_000,
            'execution_price'  => 900_000,
            'hold_status'      => 'STOP',
        ]);

        Notification::assertNothingSent();
    }

    public function test_sales_portal_layout_exposes_pwa_manifest_and_push_toggle(): void
    {
        $this->actingAs($this->subscribedRep, 'sales')
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertSee('manifest.webmanifest')
            ->assertSee('js/sales-push.js')
            ->assertSee(__('sales.push.label_idle'))
            ->assertSee('data-push-trigger', false);
    }
}
