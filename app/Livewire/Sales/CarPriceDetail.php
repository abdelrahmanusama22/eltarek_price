<?php

namespace App\Livewire\Sales;

use App\Models\Car;
use App\Models\PriceEntry;
use App\Models\SalesUser;
use App\Models\VehicleReservation;
use App\Services\VehicleReservationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

class CarPriceDetail extends Component
{
    use WithFileUploads;

    public const MODE_HOLD = 'hold';
    public const MODE_DIRECT_BOOKING = 'direct_booking';

    public ?int $carId = null;

    public ?int $priceEntryId = null;

    // Color Hold / Direct Booking Modal State
    public bool $showHoldModal = false;

    public string $modalMode = self::MODE_HOLD;

    public ?string $selectedColorKey = null;

    public string $paymentType = VehicleReservation::PAYMENT_CASH;

    public ?string $selectedOfferId = null;

    public string $holdNotes = '';

    /** @var mixed */
    public $bookingFormFile = null;

    public ?string $holdSuccessMessage = null;

    public ?int $lastReservationId = null;

    public function mount(?int $car = null, ?int $priceEntry = null): void
    {
        if ($priceEntry !== null) {
            $this->priceEntryId = $priceEntry;
            return;
        }

        if ($car !== null) {
            if (Car::whereKey($car)->exists()) {
                $this->carId = $car;
            } elseif (PriceEntry::whereKey($car)->exists()) {
                $this->priceEntryId = $car;
            } else {
                abort(404);
            }
        }
    }

    public function openHoldModal(string $colorKey): void
    {
        $this->openReservationModal($colorKey, self::MODE_HOLD);
    }

    public function openDirectBookingModal(string $colorKey): void
    {
        $this->openReservationModal($colorKey, self::MODE_DIRECT_BOOKING);
    }

    private function openReservationModal(string $colorKey, string $mode): void
    {
        $this->resetErrorBag();
        $this->holdSuccessMessage = null;

        $entry = $this->resolveCurrentPriceEntry();
        if (! $entry || (string) $entry->hold_status !== 'NO') {
            $this->addError('holdModal', __('sales.reservations.errors.vehicle_not_available'));
            return;
        }

        $service = app(VehicleReservationService::class);
        $colors = $service->normalizedColorsForEntry($entry);
        $matched = collect($colors)->firstWhere('color_key', $colorKey);

        if (! $matched || (int) ($matched['stock_count'] ?? 0) <= 0) {
            $this->addError('holdModal', __('sales.reservations.errors.out_of_stock'));
            return;
        }

        $this->modalMode = $mode;
        $this->selectedColorKey = $colorKey;
        $this->paymentType = VehicleReservation::PAYMENT_CASH;
        $this->selectedOfferId = null;
        $this->holdNotes = '';
        $this->bookingFormFile = null;
        $this->showHoldModal = true;
    }

    public function closeHoldModal(): void
    {
        $this->showHoldModal = false;
        $this->modalMode = self::MODE_HOLD;
        $this->selectedColorKey = null;
        $this->paymentType = VehicleReservation::PAYMENT_CASH;
        $this->selectedOfferId = null;
        $this->holdNotes = '';
        $this->bookingFormFile = null;
        $this->resetErrorBag();
    }

    public function updatedPaymentType(string $value): void
    {
        if ($value === VehicleReservation::PAYMENT_CASH) {
            $this->selectedOfferId = null;
        }
        $this->resetErrorBag('selectedOfferId');
    }

    /**
     * Dynamically binds Echo private-channel listeners for live stock updates when broadcasting is enabled.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $broadcaster = (string) config('broadcasting.default', 'null');
        if (in_array($broadcaster, ['', 'null', 'log'], true)) {
            return [];
        }

        $entryId = $this->priceEntryId ?? $this->resolveCurrentPriceEntry()?->id;
        if (! $entryId) {
            return [];
        }

        return [
            "echo-private:sales.price-entry.{$entryId},.reservation.created"        => 'refreshLiveStock',
            "echo-private:sales.price-entry.{$entryId},.reservation.status-changed" => 'refreshLiveStock',
        ];
    }

    public function refreshLiveStock(): void
    {
        // Livewire re-render fetches fresh PriceEntry stock counts; paused while modal is open.
    }

    public function submitHold(VehicleReservationService $service): void
    {
        if ($this->modalMode === self::MODE_DIRECT_BOOKING) {
            $this->submitDirectBooking($service);
            return;
        }

        /** @var SalesUser|null $salesUser */
        $salesUser = Auth::guard('sales')->user();
        abort_unless($salesUser !== null && $salesUser->is_approved, 403);

        $entry = $this->resolveCurrentPriceEntry();
        if (! $entry) {
            abort(404);
        }

        $this->validate(
            [
                'selectedColorKey' => ['required', 'string'],
                'paymentType'      => ['required', Rule::in([VehicleReservation::PAYMENT_CASH, VehicleReservation::PAYMENT_INSTALLMENT])],
                'selectedOfferId'  => [
                    Rule::requiredIf(fn (): bool => $this->paymentType === VehicleReservation::PAYMENT_INSTALLMENT),
                    'nullable',
                    'string',
                    'max:191',
                ],
                'holdNotes'        => ['nullable', 'string', 'max:1000'],
            ],
            [
                'paymentType.required'     => __('sales.reservations.errors.invalid_payment_type'),
                'paymentType.in'           => __('sales.reservations.errors.invalid_payment_type'),
                'selectedOfferId.required' => __('sales.reservations.errors.offer_required'),
                'holdNotes.max'            => __('sales.reservations.errors.notes_max'),
            ]
        );

        $reservation = $service->createHold(
            salesRep: $salesUser,
            priceEntryId: $entry->id,
            colorKey: (string) $this->selectedColorKey,
            paymentType: $this->paymentType,
            selectedOfferId: filled($this->selectedOfferId) ? $this->selectedOfferId : null,
            notes: $this->holdNotes,
        );

        $this->lastReservationId = $reservation->id;
        $this->holdSuccessMessage = __('sales.reservations.hold_created_banner', [
            'id'    => $reservation->id,
            'color' => $reservation->color_name,
            'price' => number_format((float) $reservation->final_price_snapshot, 2),
        ]);

        $this->closeHoldModal();
    }

    public function submitDirectBooking(VehicleReservationService $service): void
    {
        /** @var SalesUser|null $salesUser */
        $salesUser = Auth::guard('sales')->user();
        abort_unless($salesUser !== null && $salesUser->is_approved, 403);

        $entry = $this->resolveCurrentPriceEntry();
        if (! $entry) {
            abort(404);
        }

        $this->validate(
            [
                'selectedColorKey' => ['required', 'string'],
                'paymentType'      => ['required', Rule::in([VehicleReservation::PAYMENT_CASH, VehicleReservation::PAYMENT_INSTALLMENT])],
                'selectedOfferId'  => ['nullable', 'string', 'max:191'],
                'bookingFormFile'  => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
                'holdNotes'        => ['nullable', 'string', 'max:1000'],
            ],
            [
                'paymentType.required'     => __('sales.reservations.errors.invalid_payment_type'),
                'paymentType.in'           => __('sales.reservations.errors.invalid_payment_type'),
                'bookingFormFile.required' => __('sales.reservations.errors.booking_form_required'),
                'bookingFormFile.mimes'    => __('sales.reservations.errors.booking_form_mimes'),
                'bookingFormFile.max'      => __('sales.reservations.errors.booking_form_max'),
                'holdNotes.max'            => __('sales.reservations.errors.notes_max'),
            ]
        );

        $storedPath = $this->bookingFormFile->store(
            'reservation-booking-forms/' . $salesUser->id,
            'local'
        );

        $reservation = $service->createDirectBooking(
            salesRep: $salesUser,
            priceEntryId: $entry->id,
            colorKey: (string) $this->selectedColorKey,
            paymentType: $this->paymentType,
            bookingFormPath: $storedPath,
            bookingFormOriginalName: $this->bookingFormFile->getClientOriginalName(),
            selectedOfferId: filled($this->selectedOfferId) ? $this->selectedOfferId : null,
            notes: $this->holdNotes,
        );

        $this->lastReservationId = $reservation->id;
        $this->holdSuccessMessage = __('sales.reservations.direct_booking_created_banner', [
            'id'    => $reservation->id,
            'color' => $reservation->color_name,
            'price' => number_format((float) $reservation->final_price_snapshot, 2),
        ]);

        $this->closeHoldModal();
    }

    private function resolveCarAndEntry(): ?Car
    {
        $car = null;

        if ($this->carId !== null) {
            $car = Car::with(['brand', 'priceEntry.lastUpdater.roles'])->find($this->carId);

            if ($car) {
                $resolvedEntry = $car->resolvePriceEntry();
                if ($resolvedEntry) {
                    $resolvedEntry->loadMissing(['lastUpdater.roles', 'brand']);
                    $car->setRelation('priceEntry', $resolvedEntry);
                    if (! $car->brand && $resolvedEntry->brand) {
                        $car->setRelation('brand', $resolvedEntry->brand);
                    }
                }
            }
        }

        if (! $car && $this->priceEntryId !== null) {
            $entry = PriceEntry::with(['brand', 'car', 'lastUpdater.roles'])->findOrFail($this->priceEntryId);

            if ($entry->car) {
                $car = $entry->car;
                $car->setRelation('brand', $entry->brand ?? $car->brand);
                $car->setRelation('priceEntry', $entry);
            } else {
                // Synthesize a lightweight in-memory Car view-model so car-less PriceEntries render identically
                $car = new Car([
                    'brand_id'         => $entry->brand_id,
                    'model_name'       => $entry->model_name ?? '',
                    'model_sales_code' => $entry->model_sales_code ?? $entry->crm_id ?? '',
                    'year'             => $entry->year,
                    'official_price'   => $entry->official_price,
                    'execution_price'  => $entry->execution_price,
                    'crm_id'           => $entry->crm_id,
                ]);
                $car->setRelation('brand', $entry->brand);
                $car->setRelation('priceEntry', $entry);
            }
        }

        return $car;
    }

    private function resolveCurrentPriceEntry(): ?PriceEntry
    {
        return $this->resolveCarAndEntry()?->priceEntry;
    }

    public function render()
    {
        $car = $this->resolveCarAndEntry();

        if (! $car) {
            abort(404);
        }

        // Enforce Sales Portal visibility rules: never expose hidden (YES) or stopped (STOP) vehicles
        $visibleStatuses = ['NO', 'Wishing List'];
        if ($car->priceEntry) {
            $status = (string) ($car->priceEntry->hold_status ?? 'NO');
            if (! in_array($status, $visibleStatuses, true)) {
                abort(404);
            }
        } elseif (filled($car->crm_hold_status)) {
            $crmStatus = (string) $car->crm_hold_status;
            if (! in_array($crmStatus, $visibleStatuses, true)) {
                abort(404);
            }
        }

        $portalSettings = \App\Models\SystemSetting::getSalesPortalSettings();
        $service = app(VehicleReservationService::class);

        $normalizedColors = $car->priceEntry ? $service->normalizedColorsForEntry($car->priceEntry) : [];
        $activeOffers = $car->priceEntry ? $service->activeOffersForEntry($car->priceEntry) : [];
        $cashEligibleOffers = array_values(array_filter(
            $activeOffers,
            static fn (array $offer): bool => (bool) ($offer['allow_cash'] ?? false)
        ));
        $visibleModalOffers = $this->paymentType === VehicleReservation::PAYMENT_INSTALLMENT
            ? $activeOffers
            : $cashEligibleOffers;

        $canInitiateHold = $car->priceEntry !== null && (string) ($car->priceEntry->hold_status ?? 'NO') === 'NO';

        $selectedColor = $this->selectedColorKey !== null
            ? collect($normalizedColors)->firstWhere('color_key', $this->selectedColorKey)
            : null;

        $selectedOffer = filled($this->selectedOfferId)
            ? collect($visibleModalOffers)->firstWhere('id', $this->selectedOfferId)
            : null;

        $previewOfferPrice = ($car->priceEntry && is_array($selectedOffer))
            ? $service->calculateOfferPriceSnapshot($car->priceEntry, $selectedOffer)
            : null;

        $previewFinalPrice = ($car->priceEntry && is_array($selectedColor))
            ? $service->calculateFinalPriceSnapshot($car->priceEntry, $selectedColor, $this->paymentType, $selectedOffer)
            : null;

        return view('livewire.sales.car-price-detail', [
            'car'                => $car,
            'portalSettings'     => $portalSettings,
            'normalizedColors'   => $normalizedColors,
            'activeOffers'       => $activeOffers,
            'visibleModalOffers' => $visibleModalOffers,
            'canInitiateHold'    => $canInitiateHold,
            'selectedColor'      => $selectedColor,
            'selectedOffer'      => $selectedOffer,
            'previewOfferPrice'  => $previewOfferPrice,
            'previewFinalPrice'  => $previewFinalPrice,
        ])->layout('layouts.sales');
    }
}
