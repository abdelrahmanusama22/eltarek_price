<?php

namespace Tests\Feature;

use App\Events\OverdueHoldNotified;
use App\Events\ReservationCreated;
use App\Events\ReservationStatusChanged;
use App\Filament\Resources\VehicleReservationResource\Pages\ListVehicleReservations;
use App\Livewire\Sales\CarPriceDetail;
use App\Livewire\Sales\Profile;
use App\Models\Brand;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use App\Models\VehicleReservation;
use App\Services\VehicleReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VehicleReservationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brandA;
    private Brand $brandB;
    private SalesUser $salesRepA;
    private SalesUser $salesRepB;
    private User $superAdmin;
    private User $managerBrandA;
    private User $managerBrandB;
    private PriceEntry $entryA;
    private PriceEntry $entryB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->brandA = Brand::create(['name' => 'MG']);
        $this->brandB = Brand::create(['name' => 'Chery']);

        $this->salesRepA = SalesUser::create([
            'name'     => 'Ahmed Rep',
            'username' => 'ahmed_rep',
            'email'    => 'ahmed@sales.test',
            'password' => Hash::make('Password123'),
        ]);
        $this->salesRepA->forceFill(['is_approved' => true])->save();

        $this->salesRepB = SalesUser::create([
            'name'     => 'Omar Rep',
            'username' => 'omar_rep',
            'email'    => 'omar@sales.test',
            'password' => Hash::make('Password123'),
        ]);
        $this->salesRepB->forceFill(['is_approved' => true])->save();

        $superRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $managerRole = Role::firstOrCreate(['name' => 'Brand Manager', 'guard_name' => 'web']);
        $viewPerm = Permission::firstOrCreate(['name' => 'ViewAny:PriceEntry', 'guard_name' => 'web']);
        $updatePerm = Permission::firstOrCreate(['name' => 'Update:PriceEntry', 'guard_name' => 'web']);
        $managerRole->syncPermissions([$viewPerm, $updatePerm]);

        $this->superAdmin = User::factory()->create();
        $this->superAdmin->forceFill(['all_brands' => true])->save();
        $this->superAdmin->assignRole($superRole);

        $this->managerBrandA = User::factory()->create();
        $this->managerBrandA->forceFill(['all_brands' => false])->save();
        $this->managerBrandA->assignRole($managerRole);
        $this->managerBrandA->brands()->sync([$this->brandA->id]);

        $this->managerBrandB = User::factory()->create();
        $this->managerBrandB->forceFill(['all_brands' => false])->save();
        $this->managerBrandB->assignRole($managerRole);
        $this->managerBrandB->brands()->sync([$this->brandB->id]);

        $this->entryA = PriceEntry::create([
            'brand_id'         => $this->brandA->id,
            'model_name'       => 'MG 5 Luxury',
            'model_sales_code' => 'MG5-LUX-2027',
            'year'             => 2027,
            'official_price'   => 1000000,
            'execution_price'  => 1050000,
            'hold_status'      => 'NO',
            'available_colors' => [
                [
                    'color_name'       => 'Pearl White',
                    'color_code'       => '#F8FAFC',
                    'interior_color'   => 'Black',
                    'roof_color'       => null,
                    'additional_price' => 10000,
                    'stock_count'      => 2,
                    'notes'            => null,
                ],
                [
                    'color_name'       => 'Phantom Black',
                    'color_code'       => '#111827',
                    'interior_color'   => 'Red',
                    'roof_color'       => null,
                    'additional_price' => 0,
                    'stock_count'      => 0,
                    'notes'            => null,
                ],
            ],
            'offers'           => [
                [
                    'id'          => 'bank_zero_admin',
                    'title'       => 'Bank Zero Admin 25K Off',
                    'price_basis' => PriceEntry::OFFER_BASIS_EXECUTION,
                    'offer_type'  => 'fixed',
                    'value'       => 25000,
                    'is_active'   => true,
                ],
                [
                    'id'          => 'expired_offer',
                    'title'       => 'Expired Offer',
                    'price_basis' => PriceEntry::OFFER_BASIS_EXECUTION,
                    'offer_type'  => 'fixed',
                    'value'       => 50000,
                    'is_active'   => false,
                ],
            ],
        ]);

        $this->entryB = PriceEntry::create([
            'brand_id'         => $this->brandB->id,
            'model_name'       => 'Tiggo 7 Pro',
            'model_sales_code' => 'T7P-2027',
            'year'             => 2027,
            'official_price'   => 1200000,
            'execution_price'  => 1220000,
            'hold_status'      => 'NO',
            'available_colors' => [
                [
                    'color_name'       => 'Silver',
                    'color_code'       => '#CBD5E1',
                    'interior_color'   => 'Black',
                    'roof_color'       => null,
                    'additional_price' => 0,
                    'stock_count'      => 3,
                    'notes'            => null,
                ],
            ],
            'offers'           => [],
        ]);
    }

    public function test_cash_hold_decrements_stock_captures_immutable_snapshot_and_logs_audit(): void
    {
        $colorKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);

        $this->actingAs($this->salesRepA, 'sales');

        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entryA->id])
            ->call('openHoldModal', $colorKey)
            ->assertSet('showHoldModal', true)
            ->set('paymentType', VehicleReservation::PAYMENT_CASH)
            ->set('holdNotes', 'Customer visiting tomorrow')
            ->call('submitHold')
            ->assertHasNoErrors()
            ->assertSet('showHoldModal', false);

        $reservation = VehicleReservation::firstOrFail();
        $this->assertSame(VehicleReservation::STATUS_ON_HOLD, $reservation->status);
        $this->assertSame(VehicleReservation::PAYMENT_CASH, $reservation->payment_type);
        $this->assertNull($reservation->selected_offer_id);
        $this->assertSame(1000000.00, (float) $reservation->official_price_snapshot);
        $this->assertSame(1050000.00, (float) $reservation->execution_price_snapshot);
        $this->assertSame(1060000.00, (float) $reservation->final_price_snapshot); // 1,050,000 + 10,000 color
        $this->assertSame('Customer visiting tomorrow', $reservation->notes);
        $this->assertEqualsWithDelta(24, $reservation->hold_created_at->diffInHours($reservation->expires_at), 1);

        // Stock decremented directly from 2 -> 1
        $this->entryA->refresh();
        $this->assertSame(1, (int) $this->entryA->available_colors[0]['stock_count']);

        // Audit entry logged
        $this->assertTrue(
            Activity::where('log_name', VehicleReservation::AUDIT_LOG_NAME)
                ->where('subject_id', $reservation->id)
                ->where('event', VehicleReservation::ACTION_HOLD_CREATED)
                ->exists()
        );

        // Price snapshot immutability when Admin updates PriceEntry later
        $this->actingAs($this->superAdmin, 'web');
        $this->entryA->official_price = 1300000;
        $this->entryA->execution_price = 1350000;
        $this->entryA->save();

        $reservation->refresh();
        $this->assertSame(1000000.00, (float) $reservation->official_price_snapshot);
        $this->assertSame(1050000.00, (float) $reservation->execution_price_snapshot);
        $this->assertSame(1060000.00, (float) $reservation->final_price_snapshot);

        // Model guard rejects mutating snapshot columns directly
        $this->expectException(LogicException::class);
        $reservation->final_price_snapshot = 999999;
        $reservation->save();
    }

    public function test_installment_hold_requires_active_offer_and_rejects_out_of_stock(): void
    {
        $inStockKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);
        $outOfStockKey = VehicleReservation::buildColorKey($this->entryA->available_colors[1]);

        $this->actingAs($this->salesRepA, 'sales');

        // 1. Installment without offer fails validation
        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entryA->id])
            ->call('openHoldModal', $inStockKey)
            ->set('paymentType', VehicleReservation::PAYMENT_INSTALLMENT)
            ->set('selectedOfferId', null)
            ->call('submitHold')
            ->assertHasErrors(['selectedOfferId']);

        $this->assertSame(0, VehicleReservation::count());

        // 2. Installment with inactive offer is rejected by service
        $service = app(VehicleReservationService::class);
        try {
            $service->createHold($this->salesRepA, $this->entryA->id, $inStockKey, VehicleReservation::PAYMENT_INSTALLMENT, 'expired_offer');
            $this->fail('Inactive offer should be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('selectedOfferId', $e->errors());
        }

        // 3. Out-of-stock color (qty = 0) is rejected
        try {
            $service->createHold($this->salesRepA, $this->entryA->id, $outOfStockKey, VehicleReservation::PAYMENT_CASH);
            $this->fail('Out-of-stock color should be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('colorKey', $e->errors());
        }

        // 4. Valid installment hold with active offer locks exact offer price with zero drift
        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entryA->id])
            ->call('openHoldModal', $inStockKey)
            ->set('paymentType', VehicleReservation::PAYMENT_INSTALLMENT)
            ->set('selectedOfferId', 'bank_zero_admin')
            ->assertSee('1,075,000.00')
            ->call('submitHold')
            ->assertHasNoErrors();

        $reservation = VehicleReservation::firstOrFail();
        $this->assertSame(VehicleReservation::PAYMENT_INSTALLMENT, $reservation->payment_type);
        $this->assertSame('bank_zero_admin', $reservation->selected_offer_id);
        $this->assertSame('Bank Zero Admin 25K Off', $reservation->selected_offer_title);
        // Exact selected offer price locked in BOTH offer_price_snapshot & final_price_snapshot (zero drift)
        $this->assertSame(1075000.00, (float) $reservation->offer_price_snapshot);
        $this->assertSame(1075000.00, (float) $reservation->final_price_snapshot);
    }

    public function test_cash_hides_offers_selector_and_installment_offer_price_stays_immutable(): void
    {
        $inStockKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);

        $this->actingAs($this->salesRepA, 'sales');

        // Cash hides special offers dropdown; switching to Installment reveals it; switching back to Cash hides & clears it
        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entryA->id])
            ->call('openHoldModal', $inStockKey)
            ->assertSet('paymentType', VehicleReservation::PAYMENT_CASH)
            ->assertDontSeeHtml('id="hold-offer-select"')
            ->set('paymentType', VehicleReservation::PAYMENT_INSTALLMENT)
            ->assertSeeHtml('id="hold-offer-select"')
            ->set('selectedOfferId', 'bank_zero_admin')
            ->set('paymentType', VehicleReservation::PAYMENT_CASH)
            ->assertSet('selectedOfferId', null)
            ->assertDontSeeHtml('id="hold-offer-select"')
            ->call('submitHold')
            ->assertHasNoErrors();

        $cashReservation = VehicleReservation::firstOrFail();
        $this->assertSame(VehicleReservation::PAYMENT_CASH, $cashReservation->payment_type);
        $this->assertNull($cashReservation->selected_offer_id);
        $this->assertNull($cashReservation->offer_price_snapshot);
        $this->assertSame(1060000.00, (float) $cashReservation->final_price_snapshot);

        // Installment hold locks exact offer price and stays immutable after Admin catalog price changes
        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entryA->id])
            ->call('openHoldModal', $inStockKey)
            ->set('paymentType', VehicleReservation::PAYMENT_INSTALLMENT)
            ->set('selectedOfferId', 'bank_zero_admin')
            ->call('submitHold')
            ->assertHasNoErrors();

        $reservation = VehicleReservation::latest('id')->firstOrFail();
        $this->assertSame(1075000.00, (float) $reservation->offer_price_snapshot);
        $this->assertSame(1075000.00, (float) $reservation->final_price_snapshot);

        // Admin later changes catalog prices and offer value -> snapshots never change
        $this->actingAs($this->superAdmin, 'web');
        $this->entryA->official_price = 1500000;
        $this->entryA->execution_price = 1550000;
        $offers = $this->entryA->offers;
        $offers[0]['value'] = 90000;
        $this->entryA->offers = $offers;
        $this->entryA->save();

        $reservation->refresh();
        $this->assertSame(1000000.00, (float) $reservation->official_price_snapshot);
        $this->assertSame(1050000.00, (float) $reservation->execution_price_snapshot);
        $this->assertSame(1075000.00, (float) $reservation->offer_price_snapshot);
        $this->assertSame(1075000.00, (float) $reservation->final_price_snapshot);

        // Model guard rejects direct mutation of offer_price_snapshot
        $this->expectException(LogicException::class);
        $reservation->offer_price_snapshot = 500000;
        $reservation->save();
    }

    public function test_direct_booking_flow_locks_offer_price_decrements_stock_and_enters_pending_approval(): void
    {
        $inStockKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);

        $this->actingAs($this->salesRepA, 'sales');

        // 1. Direct booking without booking form file fails validation (and Cash hides offers dropdown)
        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entryA->id])
            ->call('openDirectBookingModal', $inStockKey)
            ->assertSet('showHoldModal', true)
            ->assertSet('modalMode', CarPriceDetail::MODE_DIRECT_BOOKING)
            ->assertDontSeeHtml('id="hold-offer-select"')
            ->set('paymentType', VehicleReservation::PAYMENT_CASH)
            ->call('submitDirectBooking')
            ->assertHasErrors(['bookingFormFile']);

        $this->assertSame(0, VehicleReservation::count());
        $this->assertSame(2, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        // 2. Direct booking with valid booking form PDF + Installment selected offer locks exact offer price
        $bookingPdf = UploadedFile::fake()->create('direct-booking-form.pdf', 150, 'application/pdf');

        Livewire::test(CarPriceDetail::class, ['priceEntry' => $this->entryA->id])
            ->call('openDirectBookingModal', $inStockKey)
            ->set('paymentType', VehicleReservation::PAYMENT_INSTALLMENT)
            ->assertSeeHtml('id="hold-offer-select"')
            ->set('selectedOfferId', 'bank_zero_admin')
            ->set('bookingFormFile', $bookingPdf)
            ->set('holdNotes', 'Direct installment customer ready')
            ->call('submitDirectBooking')
            ->assertHasNoErrors()
            ->assertSet('showHoldModal', false);

        $reservation = VehicleReservation::firstOrFail();
        $this->assertSame(VehicleReservation::STATUS_PENDING_APPROVAL, $reservation->status);
        $this->assertSame(VehicleReservation::PAYMENT_INSTALLMENT, $reservation->payment_type);
        $this->assertSame('bank_zero_admin', $reservation->selected_offer_id);
        $this->assertSame('Bank Zero Admin 25K Off', $reservation->selected_offer_title);
        $this->assertSame(1075000.00, (float) $reservation->offer_price_snapshot);
        $this->assertSame(1075000.00, (float) $reservation->final_price_snapshot);
        $this->assertNull($reservation->expires_at);
        $this->assertNotNull($reservation->submitted_for_approval_at);
        $this->assertNotNull($reservation->booking_form_path);
        Storage::disk('local')->assertExists($reservation->booking_form_path);

        // Stock decremented atomically 2 -> 1
        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        // Audit entry `direct_booking_submitted` logged
        $this->assertTrue(
            Activity::where('log_name', VehicleReservation::AUDIT_LOG_NAME)
                ->where('subject_id', $reservation->id)
                ->where('event', VehicleReservation::ACTION_DIRECT_BOOKING_SUBMITTED)
                ->exists()
        );

        // Brand A manager & super_admin notified; Brand B manager NOT notified
        $this->assertSame(1, $this->managerBrandA->notifications()->count());
        $this->assertSame(1, $this->superAdmin->notifications()->count());
        $this->assertSame(0, $this->managerBrandB->notifications()->count());

        // Appears immediately in Pending Approval tab for Brand A manager in Filament Admin
        $this->actingAs($this->managerBrandA, 'web');
        Livewire::test(ListVehicleReservations::class)
            ->set('activeTab', 'pending_approval')
            ->assertCanSeeTableRecords([$reservation])
            ->assertSee('Bank Zero Admin 25K Off')
            ->assertSee('1,075,000.00 EGP');

        // Brand Manager rejects direct booking -> restores stock 1 -> 2
        app(VehicleReservationService::class)->rejectBooking($reservation, $this->managerBrandA, 'Missing signature');
        $this->assertSame(VehicleReservation::STATUS_REJECTED, $reservation->fresh()->status);
        $this->assertSame(2, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);
    }

    public function test_admin_details_modal_renders_cleanly_in_arabic_rtl_and_realtime_events_fire(): void
    {
        Event::fake([
            ReservationCreated::class,
            ReservationStatusChanged::class,
            OverdueHoldNotified::class,
        ]);

        $service = app(VehicleReservationService::class);
        $colorKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);

        $reservation = $service->createHold(
            $this->salesRepA,
            $this->entryA->id,
            $colorKey,
            VehicleReservation::PAYMENT_INSTALLMENT,
            'bank_zero_admin',
            'RTL inspection test'
        );

        Event::assertDispatched(ReservationCreated::class, fn (ReservationCreated $e): bool => $e->reservationId === $reservation->id);

        // Force overdue and notify -> fires OverdueHoldNotified
        $reservation->forceFill([
            'hold_created_at' => now()->subHours(25),
            'expires_at'      => now()->subHour(),
        ])->save();
        Artisan::call('reservations:notify-overdue-holds');
        Event::assertDispatched(OverdueHoldNotified::class, fn (OverdueHoldNotified $e): bool => $e->reservationId === $reservation->id);

        // Release -> fires ReservationStatusChanged
        $service->releaseHold($reservation, $this->managerBrandA, 'Pulled back');
        Event::assertDispatched(
            ReservationStatusChanged::class,
            fn (ReservationStatusChanged $e): bool => $e->reservationId === $reservation->id
                && $e->statusTo === VehicleReservation::STATUS_RELEASED
        );

        // Render redesigned Admin details modal in Arabic RTL
        app()->setLocale('ar');
        $html = view('filament.resources.vehicle-reservations.details-modal', [
            'reservation' => $reservation->fresh(['brand', 'priceEntry', 'salesRep', 'approver', 'releaser']),
            'auditLogs'   => $reservation->auditLogs()->with('causer')->get(),
        ])->render();

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('vr-modal-grid', $html);
        $this->assertStringContainsString('vr-card-pricing', $html);
        $this->assertStringContainsString('vr-timeline', $html);
        $this->assertStringContainsString('1,075,000.00', $html);
        $this->assertStringContainsString('تفاصيل السيارة والبيانات التجارية', $html);

        // Real-time refresh method on Admin ListVehicleReservations updates tab badges & dispatches refresh-notifications
        app()->setLocale('en');
        $this->actingAs($this->managerBrandA, 'web');
        Livewire::test(ListVehicleReservations::class)
            ->call('refreshLiveReservations')
            ->assertDispatched('refresh-notifications')
            ->assertCanSeeTableRecords([$reservation]);
    }

    public function test_booking_form_upload_protected_download_and_approval_keep_stock_deducted(): void
    {
        $service = app(VehicleReservationService::class);
        $colorKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);
        $reservation = $service->createHold($this->salesRepA, $this->entryA->id, $colorKey, VehicleReservation::PAYMENT_CASH);

        // Stock is now 1
        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        $this->actingAs($this->salesRepA, 'sales');
        $pdfFile = UploadedFile::fake()->create('signed-booking.pdf', 120, 'application/pdf');

        Livewire::test(Profile::class)
            ->call('openUploadBookingForm', $reservation->id)
            ->set('bookingFormFile', $pdfFile)
            ->call('submitBookingForm')
            ->assertHasNoErrors();

        $reservation->refresh();
        $this->assertSame(VehicleReservation::STATUS_PENDING_APPROVAL, $reservation->status);
        $this->assertNotNull($reservation->booking_form_path);
        $this->assertNotNull($reservation->submitted_for_approval_at);
        Storage::disk('local')->assertExists($reservation->booking_form_path);

        // Protected download access checks:
        // Owner Sales Rep -> 200
        $this->actingAs($this->salesRepA, 'sales')
            ->get(route('sales.reservations.booking-form', $reservation))
            ->assertOk();

        // Other Sales Rep -> 403
        $this->actingAs($this->salesRepB, 'sales')
            ->get(route('sales.reservations.booking-form', $reservation))
            ->assertForbidden();

        // Brand A Manager -> 200
        $this->actingAs($this->managerBrandA, 'web')
            ->get(route('admin.reservations.booking-form', $reservation))
            ->assertOk();

        // Brand B Manager (out of scope) -> 403
        $this->actingAs($this->managerBrandB, 'web')
            ->get(route('admin.reservations.booking-form', $reservation))
            ->assertForbidden();

        // Approve Booking -> status = booked, stock stays deducted (still 1)
        $service->approveBooking($reservation, $this->managerBrandA);
        $reservation->refresh();
        $this->assertSame(VehicleReservation::STATUS_BOOKED, $reservation->status);
        $this->assertSame($this->managerBrandA->id, $reservation->approved_by);
        $this->assertNotNull($reservation->approved_at);
        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        $this->assertTrue(
            Activity::where('subject_id', $reservation->id)
                ->where('event', VehicleReservation::ACTION_BOOKING_APPROVED)
                ->exists()
        );
    }

    public function test_overdue_24h_command_notifies_brand_managers_without_auto_releasing_stock(): void
    {
        $service = app(VehicleReservationService::class);
        $colorKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);
        $reservation = $service->createHold($this->salesRepA, $this->entryA->id, $colorKey, VehicleReservation::PAYMENT_CASH);

        // Force expires_at into the past (>24h ago)
        $reservation->forceFill([
            'hold_created_at' => now()->subHours(26),
            'expires_at'      => now()->subHours(2),
        ])->save();

        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        Artisan::call('reservations:notify-overdue-holds');

        $reservation->refresh();
        // NEVER auto-released or stock incremented!
        $this->assertSame(VehicleReservation::STATUS_ON_HOLD, $reservation->status);
        $this->assertNotNull($reservation->overdue_notified_at);
        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        // Scoped Brand A manager & super_admin receive DB notifications; Brand B manager does NOT
        $this->assertSame(1, $this->managerBrandA->notifications()->count());
        $this->assertSame(1, $this->superAdmin->notifications()->count());
        $this->assertSame(0, $this->managerBrandB->notifications()->count());

        $this->assertTrue(
            Activity::where('subject_id', $reservation->id)
                ->where('event', VehicleReservation::ACTION_OVERDUE_24H_NOTIFIED)
                ->exists()
        );

        // Running command a second time does NOT duplicate notifications
        Artisan::call('reservations:notify-overdue-holds');
        $this->assertSame(1, $this->managerBrandA->notifications()->count());
    }

    public function test_manager_release_reject_and_cancel_restore_stock_by_one(): void
    {
        $service = app(VehicleReservationService::class);
        $colorKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);

        // Start stock = 2
        $r1 = $service->createHold($this->salesRepA, $this->entryA->id, $colorKey, VehicleReservation::PAYMENT_CASH);
        $r2 = $service->createHold($this->salesRepB, $this->entryA->id, $colorKey, VehicleReservation::PAYMENT_CASH);
        $this->assertSame(0, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        // 1. Release r1 (on_hold -> released): stock 0 -> 1
        $service->releaseHold($r1, $this->managerBrandA, 'Customer changed mind');
        $this->assertSame(VehicleReservation::STATUS_RELEASED, $r1->fresh()->status);
        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        // 2. Submit & Reject r2 (pending_approval -> rejected): stock 1 -> 2
        $service->submitBookingForm($r2, $this->salesRepB, 'reservation-booking-forms/test.pdf', 'test.pdf');
        $service->rejectBooking($r2, $this->managerBrandA, 'Blurry booking form');
        $this->assertSame(VehicleReservation::STATUS_REJECTED, $r2->fresh()->status);
        $this->assertSame(2, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        // 3. Create r3, submit, approve, then cancel (booked -> cancelled): stock 2 -> 1 -> 1 -> 2
        $r3 = $service->createHold($this->salesRepA, $this->entryA->id, $colorKey, VehicleReservation::PAYMENT_CASH);
        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);
        $service->submitBookingForm($r3, $this->salesRepA, 'reservation-booking-forms/test3.pdf', 'test3.pdf');
        $service->approveBooking($r3, $this->managerBrandA);
        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        $service->cancelBooking($r3, $this->managerBrandA, 'Bank declined loan');
        $this->assertSame(VehicleReservation::STATUS_CANCELLED, $r3->fresh()->status);
        $this->assertSame(2, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);
    }

    public function test_manual_stock_edit_is_preserved_noted_and_subsequent_release_increments_from_new_qty(): void
    {
        $service = app(VehicleReservationService::class);
        $colorKey = VehicleReservation::buildColorKey($this->entryA->available_colors[0]);

        // Hold 1 unit: stock 2 -> 1
        $reservation = $service->createHold($this->salesRepA, $this->entryA->id, $colorKey, VehicleReservation::PAYMENT_CASH);
        $this->assertSame(1, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);

        // Brand Manager manually edits stock from 1 -> 7
        $this->actingAs($this->managerBrandA, 'web');
        $entry = $this->entryA->fresh();
        $colors = $entry->available_colors;
        $colors[0]['stock_count'] = 7;
        $entry->available_colors = $colors;
        $entry->save();

        // Active hold stays untouched, manual qty stays 7, and `stock_manual_edit_noted` is audited
        $this->assertSame(VehicleReservation::STATUS_ON_HOLD, $reservation->fresh()->status);
        $this->assertSame(7, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);
        $this->assertTrue(
            Activity::where('subject_id', $reservation->id)
                ->where('event', VehicleReservation::ACTION_STOCK_MANUAL_EDIT_NOTED)
                ->exists()
        );

        // Later releasing the hold increments from current manual value: 7 -> 8
        $service->releaseHold($reservation, $this->managerBrandA, 'Pulled back after restock');
        $this->assertSame(8, (int) $this->entryA->fresh()->available_colors[0]['stock_count']);
    }

    public function test_admin_resource_brand_scoping_and_bilingual_rendering(): void
    {
        $service = app(VehicleReservationService::class);
        $rA = $service->createHold($this->salesRepA, $this->entryA->id, VehicleReservation::buildColorKey($this->entryA->available_colors[0]), VehicleReservation::PAYMENT_CASH);
        $rB = $service->createHold($this->salesRepB, $this->entryB->id, VehicleReservation::buildColorKey($this->entryB->available_colors[0]), VehicleReservation::PAYMENT_CASH);

        // Brand A manager only sees Brand A reservations in Filament table
        $this->actingAs($this->managerBrandA, 'web');
        Livewire::test(ListVehicleReservations::class)
            ->assertCanSeeTableRecords([$rA])
            ->assertCanNotSeeTableRecords([$rB]);

        // Out-of-scope manager cannot manage Brand B reservation
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $service->releaseHold($rB, $this->managerBrandA);
    }

    public function test_bilingual_sales_and_admin_reservation_views_render_cleanly(): void
    {
        $service = app(VehicleReservationService::class);
        $service->createHold($this->salesRepA, $this->entryA->id, VehicleReservation::buildColorKey($this->entryA->available_colors[0]), VehicleReservation::PAYMENT_CASH);

        // Sales Portal EN & AR
        $this->actingAs($this->salesRepA, 'sales')
            ->withSession(['sales_locale' => 'en'])
            ->get(route('sales.profile'))
            ->assertOk()
            ->assertSee('My Vehicle Holds & Bookings')
            ->assertSee('Submit Booking Form');

        $this->actingAs($this->salesRepA, 'sales')
            ->withSession(['sales_locale' => 'ar'])
            ->get(route('sales.profile'))
            ->assertOk()
            ->assertSee('حجوزات السيارات الخاصة بي')
            ->assertSee('رفع استمارة الحجز');

        // Admin Panel EN & AR
        $this->actingAs($this->superAdmin, 'web')
            ->withSession(['admin_locale' => 'en'])
            ->get('/admin/vehicle-reservations')
            ->assertOk()
            ->assertSee('Vehicle Reservations');

        $this->actingAs($this->superAdmin, 'web')
            ->withSession(['admin_locale' => 'ar'])
            ->get('/admin/vehicle-reservations')
            ->assertOk()
            ->assertSee('حجوزات السيارات');
    }

    public function test_existing_brand_and_stop_scoping_enforced_across_tabs_filters_actions_downloads_notifications_and_channels(): void
    {
        $service = app(VehicleReservationService::class);

        $rA = $service->createHold(
            $this->salesRepA,
            $this->entryA->id,
            VehicleReservation::buildColorKey($this->entryA->available_colors[0]),
            VehicleReservation::PAYMENT_CASH,
        );
        $rB = $service->createHold(
            $this->salesRepB,
            $this->entryB->id,
            VehicleReservation::buildColorKey($this->entryB->available_colors[0]),
            VehicleReservation::PAYMENT_CASH,
        );

        // Attach a booking form to Brand B's reservation so we can test cross-brand download + approve/reject/cancel
        Storage::disk('local')->put('reservation-booking-forms/b.pdf', '%PDF-1.4 test');
        $service->submitBookingForm($rB, $this->salesRepB, 'reservation-booking-forms/b.pdf', 'b.pdf');

        // 1. Brand A manager sees only Brand A in table, tab counts, and ExcelColumnFilter options
        $this->actingAs($this->managerBrandA, 'web');

        $scopedQuery = \App\Filament\Resources\VehicleReservationResource::getEloquentQuery();
        $brandOptions = \App\Filament\Support\ExcelColumnFilter::distinctRelationOptions(
            $scopedQuery,
            'vehicle_reservations.brand_id',
            Brand::class,
        );
        $modelOptions = \App\Filament\Support\ExcelColumnFilter::distinctColumnOptions(
            $scopedQuery,
            'vehicle_reservations.model_name_snapshot',
        );

        $this->assertArrayHasKey($this->brandA->id, $brandOptions);
        $this->assertArrayNotHasKey($this->brandB->id, $brandOptions);
        $this->assertArrayHasKey('MG 5 Luxury', $modelOptions);
        $this->assertArrayNotHasKey('Tiggo 7 Pro', $modelOptions);

        $component = Livewire::test(ListVehicleReservations::class)
            ->assertCanSeeTableRecords([$rA])
            ->assertCanNotSeeTableRecords([$rB]);

        $tabs = $component->instance()->getTabs();
        $this->assertSame(1, (int) $tabs['all']->getBadge());
        $this->assertSame(1, (int) $tabs['on_hold']->getBadge());
        $this->assertSame(0, (int) $tabs['pending_approval']->getBadge());

        // 2. Cross-brand booking form download returns 403
        $this->actingAs($this->managerBrandA, 'web')
            ->get(route('admin.reservations.booking-form', $rB))
            ->assertForbidden();

        // 3. Cross-brand approve & reject throw AuthorizationException
        foreach (['approveBooking', 'rejectBooking'] as $method) {
            try {
                $service->{$method}($rB->fresh(), $this->managerBrandA);
                $this->fail("Brand A manager should be denied {$method} on Brand B reservation.");
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                $this->assertTrue(true);
            }
        }

        // Approve Brand B as Brand B manager, then verify Brand A manager is denied cancelBooking
        $service->approveBooking($rB->fresh(), $this->managerBrandB);
        try {
            $service->cancelBooking($rB->fresh(), $this->managerBrandA);
            $this->fail('Brand A manager should be denied cancelBooking on Brand B reservation.');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // 4. STOP entry exclusion matches PriceEntryResource: non-super-admins cannot see/manage/receive overdue alerts for STOP cars
        $this->actingAs($this->superAdmin, 'web');
        $this->entryA->hold_status = 'STOP';
        $this->entryA->save();

        // Brand A manager can no longer see rA, while super_admin still sees both rA and rB
        $this->actingAs($this->managerBrandA, 'web');
        Livewire::test(ListVehicleReservations::class)
            ->assertCanNotSeeTableRecords([$rA, $rB]);

        $this->actingAs($this->superAdmin, 'web');
        Livewire::test(ListVehicleReservations::class)
            ->assertCanSeeTableRecords([$rA, $rB]);

        // Overdue notification for STOP entry goes ONLY to super_admin (not Brand A manager)
        $rA->forceFill([
            'hold_created_at' => now()->subHours(26),
            'expires_at'      => now()->subHours(2),
        ])->save();

        $this->managerBrandA->notifications()->delete();
        $this->superAdmin->notifications()->delete();

        Artisan::call('reservations:notify-overdue-holds');

        $this->assertSame(0, $this->managerBrandA->notifications()->count());
        $this->assertSame(1, $this->superAdmin->notifications()->count());

        // STOP overdue broadcast event only targets admin.super.reservations (never brand channel)
        $eventChannels = array_map(
            static fn ($channel): string => $channel->name,
            (new OverdueHoldNotified($rA->fresh('priceEntry')))->broadcastOn(),
        );
        $this->assertContains('private-admin.super.reservations', $eventChannels);
        $this->assertNotContains("private-admin.brand.{$this->brandA->id}.reservations", $eventChannels);
        $this->assertNotContains('private-admin.reservations', $eventChannels);

        // 5. Private channel authorization rules via routes/channels.php match User brand assignment
        $this->assertTrue($this->managerBrandA->canAccessBrandId($this->brandA->id));
        $this->assertFalse($this->managerBrandA->canAccessBrandId($this->brandB->id));
        $this->assertTrue($this->superAdmin->isSuperAdmin());
    }
}
