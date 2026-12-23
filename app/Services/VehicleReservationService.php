<?php

namespace App\Services;

use App\Events\OverdueHoldNotified;
use App\Events\ReservationCreated;
use App\Events\ReservationStatusChanged;
use App\Filament\Resources\VehicleReservationResource;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\User;
use App\Models\VehicleReservation;
use App\Policies\VehicleReservationPolicy;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class VehicleReservationService
{
    public const HOLD_DURATION_HOURS = 24;

    /**
     * Returns normalized available color rows for a PriceEntry, each augmented with `color_key`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function normalizedColorsForEntry(PriceEntry $entry): array
    {
        $rawColors = is_array($entry->available_colors) ? $entry->available_colors : [];
        $normalized = [];

        foreach ($rawColors as $color) {
            if (! is_array($color)) {
                continue;
            }

            $color['color_key'] = VehicleReservation::buildColorKey($color);
            $color['stock_count'] = max(0, (int) ($color['stock_count'] ?? 0));
            $color['additional_price'] = round((float) ($color['additional_price'] ?? 0), 2);
            $normalized[] = $color;
        }

        return $normalized;
    }

    /**
     * Returns active offers configured on a PriceEntry with stable `id` identifiers.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeOffersForEntry(PriceEntry $entry): array
    {
        $offers = [];
        $rawOffers = is_array($entry->offers) ? $entry->offers : [];

        foreach ($rawOffers as $index => $offer) {
            if (! is_array($offer)) {
                continue;
            }

            $isActive = array_key_exists('is_active', $offer) ? (bool) $offer['is_active'] : true;
            if (! $isActive) {
                continue;
            }

            $offerId = trim((string) ($offer['id'] ?? ''));
            if ($offerId === '') {
                $offerId = 'offer_' . $index;
            }

            $offer['id'] = $offerId;
            $offer['calculated_price'] = $entry->calculateOfferPrice($offer);
            $offers[] = $offer;
        }

        return $offers;
    }

    /**
     * Finds the array index inside `$colors` matching a reservation's color key (or fallback name/code).
     *
     * @param  array<int, array<string, mixed>>  $colors
     */
    public function findMatchingColorIndex(
        array $colors,
        string $colorKey,
        ?string $fallbackName = null,
        ?string $fallbackCode = null,
    ): ?int {
        foreach ($colors as $index => $color) {
            if (! is_array($color)) {
                continue;
            }

            if (VehicleReservation::buildColorKey($color) === $colorKey) {
                return (int) $index;
            }
        }

        if ($fallbackName !== null) {
            $normName = mb_strtolower(trim($fallbackName));
            $normCode = mb_strtolower(trim((string) $fallbackCode));

            foreach ($colors as $index => $color) {
                if (! is_array($color)) {
                    continue;
                }

                $cName = mb_strtolower(trim((string) ($color['color_name'] ?? '')));
                $cCode = mb_strtolower(trim((string) ($color['color_code'] ?? '')));

                if ($cName === $normName && ($normCode === '' || $cCode === $normCode)) {
                    return (int) $index;
                }
            }
        }

        return null;
    }

    /**
     * Calculates the immutable computed offer price snapshot when an offer is selected.
     *
     * @param  array<string, mixed>|null  $selectedOffer
     */
    public function calculateOfferPriceSnapshot(PriceEntry $entry, ?array $selectedOffer = null): ?float
    {
        if ($selectedOffer === null) {
            return null;
        }

        return round((float) $entry->calculateOfferPrice($selectedOffer), 2);
    }

    /**
     * Calculates the immutable final price snapshot for a hold or direct booking.
     * When a specific offer is selected, its exact computed offer price is locked as
     * `final_price_snapshot` (zero drift between modal preview, offer price, and stored DB record).
     * When no offer is selected (Cash default), execution price + color adjustment is locked.
     *
     * @param  array<string, mixed>  $color
     * @param  array<string, mixed>|null  $selectedOffer
     */
    public function calculateFinalPriceSnapshot(
        PriceEntry $entry,
        array $color,
        string $paymentType,
        ?array $selectedOffer = null,
    ): float {
        $offerPrice = $this->calculateOfferPriceSnapshot($entry, $selectedOffer);
        if ($offerPrice !== null) {
            return round(max(0, $offerPrice), 2);
        }

        $colorAdditional = (float) ($color['additional_price'] ?? 0);
        $basePrice = (float) $entry->execution_price;

        return round(max(0, $basePrice + $colorAdditional), 2);
    }

    /**
     * Initiates a 24-hour color Hold for a Sales Rep, atomically decrementing available stock by 1.
     */
    public function createHold(
        SalesUser $salesRep,
        int $priceEntryId,
        string $colorKey,
        string $paymentType,
        ?string $selectedOfferId = null,
        ?string $notes = null,
    ): VehicleReservation {
        return $this->createReservationInternal(
            salesRep: $salesRep,
            priceEntryId: $priceEntryId,
            colorKey: $colorKey,
            paymentType: $paymentType,
            selectedOfferId: $selectedOfferId,
            notes: $notes,
            isDirectBooking: false,
            bookingFormPath: null,
            bookingFormOriginalName: null,
        );
    }

    /**
     * Creates a Direct Booking in `pending_approval` with an uploaded booking form,
     * atomically locking the selected offer/price snapshot and decrementing available stock by 1.
     */
    public function createDirectBooking(
        SalesUser $salesRep,
        int $priceEntryId,
        string $colorKey,
        string $paymentType,
        string $bookingFormPath,
        ?string $bookingFormOriginalName = null,
        ?string $selectedOfferId = null,
        ?string $notes = null,
    ): VehicleReservation {
        if (trim($bookingFormPath) === '') {
            throw ValidationException::withMessages([
                'bookingFormFile' => __('sales.reservations.errors.booking_form_required'),
            ]);
        }

        $reservation = $this->createReservationInternal(
            salesRep: $salesRep,
            priceEntryId: $priceEntryId,
            colorKey: $colorKey,
            paymentType: $paymentType,
            selectedOfferId: $selectedOfferId,
            notes: $notes,
            isDirectBooking: true,
            bookingFormPath: $bookingFormPath,
            bookingFormOriginalName: $bookingFormOriginalName,
        );

        $this->notifyBrandManagersBookingSubmitted($reservation);

        return $reservation;
    }

    /**
     * Shared atomic reservation creation for both 24h Holds (`on_hold`) and Direct Bookings (`pending_approval`).
     */
    private function createReservationInternal(
        SalesUser $salesRep,
        int $priceEntryId,
        string $colorKey,
        string $paymentType,
        ?string $selectedOfferId,
        ?string $notes,
        bool $isDirectBooking,
        ?string $bookingFormPath,
        ?string $bookingFormOriginalName,
    ): VehicleReservation {
        if (! $salesRep->is_approved) {
            throw new AuthorizationException(__('sales.reservations.errors.unapproved'));
        }

        $paymentType = trim($paymentType);
        if (! in_array($paymentType, [VehicleReservation::PAYMENT_CASH, VehicleReservation::PAYMENT_INSTALLMENT], true)) {
            throw ValidationException::withMessages([
                'paymentType' => __('sales.reservations.errors.invalid_payment_type'),
            ]);
        }

        $selectedOfferId = filled($selectedOfferId) ? trim((string) $selectedOfferId) : null;
        if (! $isDirectBooking && $paymentType === VehicleReservation::PAYMENT_INSTALLMENT && $selectedOfferId === null) {
            throw ValidationException::withMessages([
                'selectedOfferId' => __('sales.reservations.errors.offer_required'),
            ]);
        }

        $cleanNotes = filled($notes) ? trim((string) $notes) : null;

        return DB::transaction(function () use (
            $salesRep,
            $priceEntryId,
            $colorKey,
            $paymentType,
            $selectedOfferId,
            $cleanNotes,
            $isDirectBooking,
            $bookingFormPath,
            $bookingFormOriginalName
        ): VehicleReservation {
            /** @var PriceEntry $entry */
            $entry = PriceEntry::query()
                ->with('brand')
                ->whereKey($priceEntryId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((string) $entry->hold_status !== 'NO') {
                throw ValidationException::withMessages([
                    'colorKey' => __('sales.reservations.errors.vehicle_not_available'),
                ]);
            }

            $colors = is_array($entry->available_colors) ? array_values($entry->available_colors) : [];
            $colorIndex = $this->findMatchingColorIndex($colors, $colorKey);

            if ($colorIndex === null) {
                throw ValidationException::withMessages([
                    'colorKey' => __('sales.reservations.errors.color_not_found'),
                ]);
            }

            $color = $colors[$colorIndex];
            $stockBefore = (int) ($color['stock_count'] ?? 0);

            if ($stockBefore <= 0) {
                throw ValidationException::withMessages([
                    'colorKey' => __('sales.reservations.errors.out_of_stock'),
                ]);
            }

            $selectedOffer = null;
            if ($selectedOfferId !== null) {
                $candidateOffer = $this->resolveActiveOffer($entry, $selectedOfferId);

                if ($paymentType === VehicleReservation::PAYMENT_CASH) {
                    // Cash reservations default to cash execution pricing unless an offer explicitly opts into cash
                    if ($candidateOffer !== null && (bool) ($candidateOffer['allow_cash'] ?? false)) {
                        $selectedOffer = $candidateOffer;
                    }
                } else {
                    if ($candidateOffer === null) {
                        throw ValidationException::withMessages([
                            'selectedOfferId' => __('sales.reservations.errors.invalid_offer'),
                        ]);
                    }
                    $selectedOffer = $candidateOffer;
                }
            }

            // Decrement directly available free stock by 1 inside the row lock
            $stockAfter = $stockBefore - 1;
            $colors[$colorIndex]['stock_count'] = $stockAfter;
            $this->persistColorsWithoutObserverNoise($entry, $colors);

            $now = now();
            $officialSnapshot = round((float) $entry->official_price, 2);
            $executionSnapshot = round((float) $entry->execution_price, 2);
            $offerSnapshot = $this->calculateOfferPriceSnapshot($entry, $selectedOffer);
            $colorAdditional = round((float) ($color['additional_price'] ?? 0), 2);
            $finalSnapshot = $this->calculateFinalPriceSnapshot($entry, $color, $paymentType, $selectedOffer);

            $offerTemplateId = null;
            if ($selectedOffer && filled($selectedOffer['offer_template_id'] ?? null)) {
                $candidateTemplateId = (int) $selectedOffer['offer_template_id'];
                if (DB::table('offer_templates')->where('id', $candidateTemplateId)->exists()) {
                    $offerTemplateId = $candidateTemplateId;
                }
            }

            $bulkOfferId = null;
            if ($selectedOffer && filled($selectedOffer['bulk_offer_id'] ?? null)) {
                $candidateBulkId = (int) $selectedOffer['bulk_offer_id'];
                if (DB::table('bulk_offers')->where('id', $candidateBulkId)->exists()) {
                    $bulkOfferId = $candidateBulkId;
                }
            }

            $initialStatus = $isDirectBooking
                ? VehicleReservation::STATUS_PENDING_APPROVAL
                : VehicleReservation::STATUS_ON_HOLD;

            $reservation = VehicleReservation::create([
                'price_entry_id'             => $entry->id,
                'brand_id'                   => $entry->brand_id,
                'sales_rep_id'               => $salesRep->id,
                'color_key'                  => VehicleReservation::buildColorKey($color),
                'color_name'                 => trim((string) ($color['color_name'] ?? 'Unknown')),
                'color_code'                 => filled($color['color_code'] ?? null) ? trim((string) $color['color_code']) : null,
                'interior_color'             => filled($color['interior_color'] ?? null) ? trim((string) $color['interior_color']) : null,
                'roof_color'                 => filled($color['roof_color'] ?? null) ? trim((string) $color['roof_color']) : null,
                'color_additional_price'     => $colorAdditional,
                'model_name_snapshot'        => $entry->model_name,
                'model_sales_code_snapshot'  => $entry->model_sales_code,
                'year_snapshot'              => $entry->year,
                'status'                     => $initialStatus,
                'payment_type'               => $paymentType,
                'selected_offer_id'          => $selectedOffer ? (string) $selectedOffer['id'] : null,
                'offer_template_id'          => $offerTemplateId,
                'bulk_offer_id'              => $bulkOfferId,
                'selected_offer_title'       => $selectedOffer ? trim((string) ($selectedOffer['title'] ?? '')) : null,
                'official_price_snapshot'    => $officialSnapshot,
                'execution_price_snapshot'   => $executionSnapshot,
                'offer_price_snapshot'       => $offerSnapshot,
                'final_price_snapshot'       => $finalSnapshot,
                'notes'                      => $cleanNotes,
                'booking_form_path'          => $isDirectBooking ? $bookingFormPath : null,
                'booking_form_original_name' => $isDirectBooking ? $bookingFormOriginalName : null,
                'hold_created_at'            => $now,
                'expires_at'                 => $isDirectBooking ? null : $now->copy()->addHours(self::HOLD_DURATION_HOURS),
                'submitted_for_approval_at'  => $isDirectBooking ? $now : null,
            ]);

            $auditAction = $isDirectBooking
                ? VehicleReservation::ACTION_DIRECT_BOOKING_SUBMITTED
                : VehicleReservation::ACTION_HOLD_CREATED;

            $this->logAudit($reservation, $auditAction, $salesRep, [
                'status_from'                => null,
                'status_to'                  => $initialStatus,
                'is_direct_booking'          => $isDirectBooking,
                'stock_before'               => $stockBefore,
                'stock_after'                => $stockAfter,
                'color_name'                 => $reservation->color_name,
                'payment_type'               => $reservation->payment_type,
                'selected_offer_id'          => $reservation->selected_offer_id,
                'selected_offer_title'       => $reservation->selected_offer_title,
                'official_price_snapshot'    => (float) $reservation->official_price_snapshot,
                'execution_price_snapshot'   => (float) $reservation->execution_price_snapshot,
                'offer_price_snapshot'       => $reservation->offer_price_snapshot !== null ? (float) $reservation->offer_price_snapshot : null,
                'final_price_snapshot'       => (float) $reservation->final_price_snapshot,
                'expires_at'                 => $reservation->expires_at?->toIso8601String(),
                'booking_form_path'          => $reservation->booking_form_path,
                'booking_form_original_name' => $reservation->booking_form_original_name,
            ]);

            $loaded = $reservation->load(['brand', 'priceEntry', 'salesRep']);

            DB::afterCommit(function () use ($loaded, $isDirectBooking): void {
                $this->safeBroadcast(new ReservationCreated($loaded, $isDirectBooking));
            });

            return $loaded;
        });
    }

    /**
     * Moves a hold from `on_hold` to `pending_approval` once the Sales Rep uploads a booking form.
     */
    public function submitBookingForm(
        VehicleReservation $reservation,
        SalesUser $salesRep,
        string $storedPath,
        ?string $originalName = null,
    ): VehicleReservation {
        $updated = DB::transaction(function () use ($reservation, $salesRep, $storedPath, $originalName): VehicleReservation {
            /** @var VehicleReservation $locked */
            $locked = VehicleReservation::query()
                ->with(['brand', 'priceEntry', 'salesRep'])
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->sales_rep_id !== (int) $salesRep->id) {
                throw new AuthorizationException(__('sales.reservations.errors.forbidden'));
            }

            if ($locked->status !== VehicleReservation::STATUS_ON_HOLD) {
                throw ValidationException::withMessages([
                    'bookingForm' => __('sales.reservations.errors.cannot_submit_form'),
                ]);
            }

            $locked->status = VehicleReservation::STATUS_PENDING_APPROVAL;
            $locked->booking_form_path = $storedPath;
            $locked->booking_form_original_name = $originalName;
            $locked->submitted_for_approval_at = now();
            $locked->save();

            $this->logAudit($locked, VehicleReservation::ACTION_BOOKING_FORM_SUBMITTED, $salesRep, [
                'status_from'                => VehicleReservation::STATUS_ON_HOLD,
                'status_to'                  => VehicleReservation::STATUS_PENDING_APPROVAL,
                'booking_form_path'          => $storedPath,
                'booking_form_original_name' => $originalName,
            ]);

            DB::afterCommit(function () use ($locked): void {
                $this->safeBroadcast(new ReservationStatusChanged(
                    $locked,
                    VehicleReservation::STATUS_ON_HOLD,
                    VehicleReservation::STATUS_PENDING_APPROVAL,
                    VehicleReservation::ACTION_BOOKING_FORM_SUBMITTED,
                ));
            });

            return $locked;
        });

        $this->notifyBrandManagersBookingSubmitted($updated);

        return $updated;
    }

    /**
     * Approves a pending booking (`pending_approval` -> `booked`). Stock stays deducted.
     */
    public function approveBooking(VehicleReservation $reservation, User $actor): VehicleReservation
    {
        if (! VehicleReservationPolicy::canManageReservation($actor, $reservation)) {
            throw new AuthorizationException(__('admin.reservations.errors.unauthorized'));
        }

        return DB::transaction(function () use ($reservation, $actor): VehicleReservation {
            /** @var VehicleReservation $locked */
            $locked = VehicleReservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== VehicleReservation::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'status' => __('admin.reservations.errors.invalid_transition'),
                ]);
            }

            $locked->status = VehicleReservation::STATUS_BOOKED;
            $locked->approved_by = $actor->id;
            $locked->approved_at = now();
            $locked->save();

            $this->logAudit($locked, VehicleReservation::ACTION_BOOKING_APPROVED, $actor, [
                'status_from' => VehicleReservation::STATUS_PENDING_APPROVAL,
                'status_to'   => VehicleReservation::STATUS_BOOKED,
            ]);

            DB::afterCommit(function () use ($locked): void {
                $this->safeBroadcast(new ReservationStatusChanged(
                    $locked,
                    VehicleReservation::STATUS_PENDING_APPROVAL,
                    VehicleReservation::STATUS_BOOKED,
                    VehicleReservation::ACTION_BOOKING_APPROVED,
                ));
            });

            return $locked;
        });
    }

    /**
     * Rejects a pending booking (`pending_approval` -> `rejected`) and restores 1 unit to current color stock.
     */
    public function rejectBooking(VehicleReservation $reservation, User $actor, ?string $reason = null): VehicleReservation
    {
        if (! VehicleReservationPolicy::canManageReservation($actor, $reservation)) {
            throw new AuthorizationException(__('admin.reservations.errors.unauthorized'));
        }

        return $this->transitionAndRestoreStock(
            reservation: $reservation,
            actor: $actor,
            allowedFromStatuses: [VehicleReservation::STATUS_PENDING_APPROVAL],
            targetStatus: VehicleReservation::STATUS_REJECTED,
            auditAction: VehicleReservation::ACTION_BOOKING_REJECTED,
            reason: $reason,
        );
    }

    /**
     * Releases / pulls back a vehicle (`on_hold` or `pending_approval` -> `released`) and restores 1 unit to current color stock.
     */
    public function releaseHold(VehicleReservation $reservation, User $actor, ?string $reason = null): VehicleReservation
    {
        if (! VehicleReservationPolicy::canManageReservation($actor, $reservation)) {
            throw new AuthorizationException(__('admin.reservations.errors.unauthorized'));
        }

        return $this->transitionAndRestoreStock(
            reservation: $reservation,
            actor: $actor,
            allowedFromStatuses: [
                VehicleReservation::STATUS_ON_HOLD,
                VehicleReservation::STATUS_PENDING_APPROVAL,
            ],
            targetStatus: VehicleReservation::STATUS_RELEASED,
            auditAction: VehicleReservation::ACTION_RELEASED_BY_MANAGER,
            reason: $reason,
        );
    }

    /**
     * Cancels a confirmed booking (`booked` -> `cancelled`) and restores 1 unit to current color stock.
     */
    public function cancelBooking(VehicleReservation $reservation, User $actor, ?string $reason = null): VehicleReservation
    {
        if (! VehicleReservationPolicy::canManageReservation($actor, $reservation)) {
            throw new AuthorizationException(__('admin.reservations.errors.unauthorized'));
        }

        return $this->transitionAndRestoreStock(
            reservation: $reservation,
            actor: $actor,
            allowedFromStatuses: [VehicleReservation::STATUS_BOOKED],
            targetStatus: VehicleReservation::STATUS_CANCELLED,
            auditAction: VehicleReservation::ACTION_BOOKING_CANCELLED,
            reason: $reason,
        );
    }

    /**
     * Finds overdue 24h holds (`on_hold`, `expires_at <= now()`, `overdue_notified_at IS NULL`),
     * notifies brand-scoped managers (plus super admins), sets `overdue_notified_at`, and logs
     * `overdue_24h_notified`. NEVER auto-releases or modifies stock.
     */
    public function notifyOverdueHolds(): int
    {
        $overdueIds = VehicleReservation::query()
            ->where('status', VehicleReservation::STATUS_ON_HOLD)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->whereNull('overdue_notified_at')
            ->orderBy('id')
            ->pluck('id');

        $notifiedCount = 0;

        foreach ($overdueIds as $reservationId) {
            $processed = DB::transaction(function () use ($reservationId): ?VehicleReservation {
                /** @var VehicleReservation|null $locked */
                $locked = VehicleReservation::query()
                    ->with(['brand', 'priceEntry', 'salesRep'])
                    ->whereKey($reservationId)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $locked
                    || $locked->status !== VehicleReservation::STATUS_ON_HOLD
                    || $locked->overdue_notified_at !== null
                    || $locked->expires_at === null
                    || ! $locked->expires_at->isPast()
                ) {
                    return null;
                }

                $locked->overdue_notified_at = now();
                $locked->save();

                $this->logAudit($locked, VehicleReservation::ACTION_OVERDUE_24H_NOTIFIED, null, [
                    'status'              => $locked->status,
                    'expires_at'          => $locked->expires_at?->toIso8601String(),
                    'overdue_notified_at' => $locked->overdue_notified_at?->toIso8601String(),
                ]);

                return $locked;
            });

            if (! $processed) {
                continue;
            }

            $this->dispatchOverdueNotification($processed);
            $this->safeBroadcast(new OverdueHoldNotified($processed));
            $notifiedCount++;
        }

        return $notifiedCount;
    }

    /**
     * Records a `stock_manual_edit_noted` audit entry on active reservations when a Brand Manager
     * manually edits `available_colors` stock for that vehicle/color.
     *
     * @param  array<int, array<string, mixed>>  $oldColors
     * @param  array<int, array<string, mixed>>  $newColors
     */
    public function noteManualStockEdit(PriceEntry $entry, array $oldColors, array $newColors, ?Model $actor = null): int
    {
        $activeReservations = VehicleReservation::query()
            ->where('price_entry_id', $entry->id)
            ->whereIn('status', VehicleReservation::ACTIVE_STATUSES)
            ->get();

        if ($activeReservations->isEmpty()) {
            return 0;
        }

        $oldByKey = [];
        foreach ($oldColors as $color) {
            if (is_array($color)) {
                $oldByKey[VehicleReservation::buildColorKey($color)] = (int) ($color['stock_count'] ?? 0);
            }
        }

        $newByKey = [];
        foreach ($newColors as $color) {
            if (is_array($color)) {
                $newByKey[VehicleReservation::buildColorKey($color)] = (int) ($color['stock_count'] ?? 0);
            }
        }

        $logged = 0;

        foreach ($activeReservations as $reservation) {
            $oldIndex = $this->findMatchingColorIndex($oldColors, $reservation->color_key, $reservation->color_name, $reservation->color_code);
            $newIndex = $this->findMatchingColorIndex($newColors, $reservation->color_key, $reservation->color_name, $reservation->color_code);

            $oldStock = $oldIndex !== null
                ? (int) ($oldColors[$oldIndex]['stock_count'] ?? 0)
                : ($oldByKey[$reservation->color_key] ?? null);
            $newStock = $newIndex !== null
                ? (int) ($newColors[$newIndex]['stock_count'] ?? 0)
                : ($newByKey[$reservation->color_key] ?? null);

            if ($oldStock === $newStock) {
                continue;
            }

            $this->logAudit($reservation, VehicleReservation::ACTION_STOCK_MANUAL_EDIT_NOTED, $actor, [
                'color_name' => $reservation->color_name,
                'stock_from' => $oldStock,
                'stock_to'   => $newStock,
                'status'     => $reservation->status,
            ]);
            $logged++;
        }

        return $logged;
    }

    /**
     * Resolves admin recipients authorized to manage a specific reservation,
     * reusing the exact existing User / PriceEntry scoping (`brand_user`, `all_brands`,
     * `super_admin`, and non-super-admin `STOP` exclusion).
     *
     * @return Collection<int, User>
     */
    public function reservationNotificationRecipients(VehicleReservation $reservation): Collection
    {
        $reservation->loadMissing('priceEntry');
        $brandId = (int) $reservation->brand_id;

        return User::query()
            ->with(['roles', 'permissions', 'brands'])
            ->where(function ($query) use ($brandId): void {
                $query->whereHas('roles', fn ($r) => $r->where('name', 'super_admin'))
                    ->orWhere('all_brands', true)
                    ->orWhereHas('brands', fn ($b) => $b->whereKey($brandId));
            })
            ->get()
            ->filter(fn (User $user): bool => VehicleReservationPolicy::canManageReservation($user, $reservation))
            ->values();
    }

    /**
     * Resolves the brand-scoped admin recipients (Brand Managers for `$brandId` + `all_brands` managers + `super_admin`s).
     *
     * @return Collection<int, User>
     */
    public function brandNotificationRecipients(int $brandId): Collection
    {
        return User::query()
            ->with(['roles', 'permissions', 'brands'])
            ->where(function ($query) use ($brandId): void {
                $query->whereHas('roles', fn ($r) => $r->where('name', 'super_admin'))
                    ->orWhere('all_brands', true)
                    ->orWhereHas('brands', fn ($b) => $b->whereKey($brandId));
            })
            ->get()
            ->filter(fn (User $user): bool => $user->isSuperAdmin()
                || (VehicleReservationPolicy::canManageAny($user) && $user->canAccessBrandId($brandId)))
            ->values();
    }

    /**
     * Shared atomic transition + +1 stock restoration for reject / release / cancel.
     *
     * @param  array<int, string>  $allowedFromStatuses
     */
    private function transitionAndRestoreStock(
        VehicleReservation $reservation,
        User $actor,
        array $allowedFromStatuses,
        string $targetStatus,
        string $auditAction,
        ?string $reason = null,
    ): VehicleReservation {
        $cleanReason = filled($reason) ? trim((string) $reason) : null;

        return DB::transaction(function () use (
            $reservation,
            $actor,
            $allowedFromStatuses,
            $targetStatus,
            $auditAction,
            $cleanReason
        ): VehicleReservation {
            /** @var VehicleReservation $locked */
            $locked = VehicleReservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, $allowedFromStatuses, true)) {
                throw ValidationException::withMessages([
                    'status' => __('admin.reservations.errors.invalid_transition'),
                ]);
            }

            $statusFrom = $locked->status;

            /** @var PriceEntry|null $entry */
            $entry = PriceEntry::query()
                ->whereKey($locked->price_entry_id)
                ->lockForUpdate()
                ->first();

            $stockBefore = null;
            $stockAfter = null;

            if ($entry) {
                $colors = is_array($entry->available_colors) ? array_values($entry->available_colors) : [];
                $colorIndex = $this->findMatchingColorIndex(
                    $colors,
                    $locked->color_key,
                    $locked->color_name,
                    $locked->color_code,
                );

                if ($colorIndex !== null) {
                    $stockBefore = max(0, (int) ($colors[$colorIndex]['stock_count'] ?? 0));
                    $stockAfter = $stockBefore + 1;
                    $colors[$colorIndex]['stock_count'] = $stockAfter;
                } else {
                    // Color entry was removed after hold; restore cleanly with 1 unit
                    $stockBefore = 0;
                    $stockAfter = 1;
                    $colors[] = [
                        'color_name'       => $locked->color_name,
                        'color_code'       => $locked->color_code,
                        'interior_color'   => $locked->interior_color,
                        'roof_color'       => $locked->roof_color,
                        'additional_price' => (float) $locked->color_additional_price,
                        'stock_count'      => 1,
                        'notes'            => null,
                    ];
                }

                $this->persistColorsWithoutObserverNoise($entry, $colors);
            }

            $locked->status = $targetStatus;
            $locked->released_by = $actor->id;
            $locked->released_at = now();
            $locked->release_reason = $cleanReason;
            $locked->save();

            $this->logAudit($locked, $auditAction, $actor, [
                'status_from'    => $statusFrom,
                'status_to'      => $targetStatus,
                'stock_before'   => $stockBefore,
                'stock_after'    => $stockAfter,
                'release_reason' => $cleanReason,
            ]);

            DB::afterCommit(function () use ($locked, $statusFrom, $targetStatus, $auditAction): void {
                $this->safeBroadcast(new ReservationStatusChanged(
                    $locked,
                    $statusFrom,
                    $targetStatus,
                    $auditAction,
                ));
            });

            return $locked;
        });
    }

    /**
     * Resolves an active offer on a PriceEntry by offer `id` (or matching template/bulk ID fallback).
     *
     * @return array<string, mixed>|null
     */
    private function resolveActiveOffer(PriceEntry $entry, string $selectedOfferId): ?array
    {
        foreach ($this->activeOffersForEntry($entry) as $offer) {
            if ((string) $offer['id'] === $selectedOfferId) {
                return $offer;
            }
        }

        return null;
    }

    /**
     * Persists updated `available_colors` without firing `PriceEntryObserver`
     * (so reservation stock decrements/increments never trigger catalog webhooks or WebPush spam).
     *
     * @param  array<int, array<string, mixed>>  $colors
     */
    private function persistColorsWithoutObserverNoise(PriceEntry $entry, array $colors): void
    {
        PriceEntry::withoutEvents(function () use ($entry, $colors): void {
            $entry->available_colors = array_values($colors);
            $entry->save();
        });
    }

    /**
     * Writes an audit entry to Spatie Activitylog under `vehicle_reservations`.
     *
     * @param  array<string, mixed>  $properties
     */
    private function logAudit(
        VehicleReservation $reservation,
        string $action,
        ?Model $causer,
        array $properties = [],
    ): void {
        $logger = activity(VehicleReservation::AUDIT_LOG_NAME)
            ->performedOn($reservation)
            ->event($action)
            ->withProperties(array_merge([
                'action'         => $action,
                'reservation_id' => $reservation->id,
                'price_entry_id' => $reservation->price_entry_id,
                'brand_id'       => $reservation->brand_id,
                'sales_rep_id'   => $reservation->sales_rep_id,
                'color_name'     => $reservation->color_name,
            ], $properties));

        if ($causer) {
            $logger->causedBy($causer);
        }

        $logger->log($action);
    }

    private function safeBroadcast(object $event): void
    {
        try {
            event($event);
        } catch (\Throwable $e) {
            Log::warning('Failed to broadcast vehicle reservation domain event.', [
                'event' => get_class($event),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function dispatchOverdueNotification(VehicleReservation $reservation): void
    {
        try {
            $recipients = $this->reservationNotificationRecipients($reservation);
            if ($recipients->isEmpty()) {
                return;
            }

            $url = VehicleReservationResource::getUrl('index', [
                'reservation' => $reservation->id,
            ]);

            $title = __('admin.reservations.notifications.overdue_title', [
                'id'      => $reservation->id,
                'vehicle' => $reservation->vehicleLabel(),
            ]);

            $body = __('admin.reservations.notifications.overdue_body', [
                'rep'   => $reservation->salesRep?->name ?? '—',
                'color' => $reservation->color_name,
                'hours' => self::HOLD_DURATION_HOURS,
            ]);

            Notification::make()
                ->title($title)
                ->body($body)
                ->icon('heroicon-o-clock')
                ->warning()
                ->actions([
                    NotificationAction::make('view')
                        ->label(__('admin.reservations.notifications.view_action'))
                        ->url($url)
                        ->markAsRead(),
                ])
                ->sendToDatabase($recipients);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch overdue vehicle reservation notification.', [
                'reservation_id' => $reservation->id,
                'error'          => $e->getMessage(),
            ]);
        }
    }

    private function notifyBrandManagersBookingSubmitted(VehicleReservation $reservation): void
    {
        try {
            $recipients = $this->reservationNotificationRecipients($reservation);
            if ($recipients->isEmpty()) {
                return;
            }

            $url = VehicleReservationResource::getUrl('index', [
                'reservation' => $reservation->id,
            ]);

            $title = __('admin.reservations.notifications.submitted_title', [
                'id'      => $reservation->id,
                'vehicle' => $reservation->vehicleLabel(),
            ]);

            $body = __('admin.reservations.notifications.submitted_body', [
                'rep'   => $reservation->salesRep?->name ?? '—',
                'color' => $reservation->color_name,
            ]);

            Notification::make()
                ->title($title)
                ->body($body)
                ->icon('heroicon-o-document-check')
                ->info()
                ->actions([
                    NotificationAction::make('view')
                        ->label(__('admin.reservations.notifications.view_action'))
                        ->url($url)
                        ->markAsRead(),
                ])
                ->sendToDatabase($recipients);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch booking form submitted notification.', [
                'reservation_id' => $reservation->id,
                'error'          => $e->getMessage(),
            ]);
        }
    }
}
