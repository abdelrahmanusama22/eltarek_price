<?php

namespace App\Livewire\Sales;

use App\Models\Branch;
use App\Models\SalesUser;
use App\Models\VehicleReservation;
use App\Services\SalesProfileUpdateRecorder;
use App\Services\VehicleReservationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Spatie\Activitylog\Models\Activity;

class Profile extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $email = '';

    public string $username = '';

    public ?string $phone = null;

    public string|int|null $branch_id = null;

    public string $current_password = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public ?string $statusMessage = null;

    public string $statusType = 'success';

    public ?string $passwordStatusMessage = null;

    /**
     * @var array<int, string>
     */
    public array $lastUpdatedSummary = [];

    // Reservations UI & Booking Form Upload State
    public string $reservationStatusFilter = 'all';

    public ?int $uploadingReservationId = null;

    /** @var mixed */
    public $bookingFormFile = null;

    public ?string $reservationStatusMessage = null;

    public string $reservationStatusType = 'success';

    public function mount(): void
    {
        /** @var SalesUser $salesUser */
        $salesUser = Auth::guard('sales')->user();

        $this->name      = (string) ($salesUser->name ?? '');
        $this->email     = (string) ($salesUser->email ?? '');
        $this->username  = (string) ($salesUser->username ?? '');
        $this->phone     = $salesUser->phone !== null ? (string) $salesUser->phone : null;
        $this->branch_id = $salesUser->branch_id;
    }

    public function save(): void
    {
        /** @var SalesUser $salesUser */
        $salesUser = Auth::guard('sales')->user();

        // Normalize inputs before validation (trim + lowercase email)
        $this->name      = trim($this->name);
        $this->email     = mb_strtolower(trim($this->email));
        $this->username  = trim($this->username);
        $this->phone     = $this->phone !== null && trim($this->phone) !== '' ? trim($this->phone) : null;
        $this->branch_id = ($this->branch_id === '' || $this->branch_id === null) ? null : (int) $this->branch_id;

        $validated = $this->validate(
            [
                'name'      => ['required', 'string', 'max:255'],
                'email'     => ['required', 'string', 'email', 'max:255', Rule::unique('sales_users', 'email')->ignore($salesUser->id)],
                'username'  => ['required', 'string', 'max:255', Rule::unique('sales_users', 'username')->ignore($salesUser->id)],
                'phone'     => ['nullable', 'string', 'max:20'],
                'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            ],
            [
                'name.required'     => __('sales.profile.val_name_required'),
                'email.required'    => __('sales.profile.val_email_required'),
                'email.email'       => __('sales.profile.val_email_invalid'),
                'email.unique'      => __('sales.profile.val_email_unique'),
                'username.required' => __('sales.profile.val_username_required'),
                'username.unique'   => __('sales.profile.val_username_unique'),
                'phone.max'         => __('sales.profile.val_phone_max'),
                'branch_id.exists'  => __('sales.profile.val_branch_exists'),
            ]
        );

        // Capture strictly whitelisted pre-save values
        $before = [
            'name'      => $salesUser->name,
            'email'     => $salesUser->email,
            'username'  => $salesUser->username,
            'phone'     => $salesUser->phone,
            'branch_id' => $salesUser->branch_id,
        ];

        $after = [
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'username'  => $validated['username'],
            'phone'     => $validated['phone'],
            'branch_id' => $validated['branch_id'],
        ];

        $changes = SalesProfileUpdateRecorder::computeChanges($before, $after);

        if (empty($changes)) {
            $this->statusType = 'info';
            $this->statusMessage = __('sales.profile.msg_no_changes');
            $this->lastUpdatedSummary = [];
            return;
        }

        // Explicitly assign ONLY whitelisted profile attributes (never touches is_approved/password/etc.)
        $salesUser->name      = $after['name'];
        $salesUser->email     = $after['email'];
        $salesUser->username  = $after['username'];
        $salesUser->phone     = $after['phone'];
        $salesUser->branch_id = $after['branch_id'];
        $salesUser->save();

        $recorded = SalesProfileUpdateRecorder::recordAndNotify($salesUser->fresh(['branch']), $before, $after);

        $this->lastUpdatedSummary = array_values(array_map(
            static fn (array $change): string => "{$change['label']}: {$change['old_display']} ← {$change['new_display']}",
            $recorded
        ));

        $this->statusType = 'success';
        $this->statusMessage = __('sales.profile.msg_saved');
    }

    public function updatePassword(): void
    {
        /** @var SalesUser $salesUser */
        $salesUser = Auth::guard('sales')->user();

        $this->passwordStatusMessage = null;

        $this->validate(
            [
                'current_password' => ['required', 'string'],
                'new_password'     => [
                    'required',
                    'string',
                    'confirmed',
                    Password::min(8)->letters()->numbers(),
                ],
            ],
            [
                'current_password.required' => __('sales.profile.val_cur_pw_required'),
                'new_password.required'     => __('sales.profile.val_new_pw_required'),
                'new_password.confirmed'    => __('sales.profile.val_new_pw_confirmed'),
                'new_password.min'          => __('sales.profile.val_new_pw_min'),
            ]
        );

        if (! Hash::check($this->current_password, (string) $salesUser->password)) {
            $this->addError('current_password', __('sales.profile.val_cur_pw_incorrect'));
            return;
        }

        if (Hash::check($this->new_password, (string) $salesUser->password)) {
            $this->addError('new_password', __('sales.profile.val_new_pw_same'));
            return;
        }

        $salesUser->password = Hash::make($this->new_password);
        $salesUser->save();

        // Clear password fields immediately from component state
        $this->reset(['current_password', 'new_password', 'new_password_confirmation']);

        SalesProfileUpdateRecorder::recordPasswordChanged($salesUser->fresh());

        $this->passwordStatusMessage = __('sales.profile.msg_password_updated');
    }

    public function openUploadBookingForm(int $reservationId): void
    {
        /** @var SalesUser $salesUser */
        $salesUser = Auth::guard('sales')->user();

        $reservation = VehicleReservation::query()
            ->whereKey($reservationId)
            ->where('sales_rep_id', $salesUser->id)
            ->first();

        if (! $reservation || $reservation->status !== VehicleReservation::STATUS_ON_HOLD) {
            $this->reservationStatusType = 'error';
            $this->reservationStatusMessage = __('sales.reservations.errors.cannot_submit_form');
            return;
        }

        $this->resetErrorBag('bookingFormFile');
        $this->bookingFormFile = null;
        $this->uploadingReservationId = $reservation->id;
    }

    public function closeUploadBookingForm(): void
    {
        $this->uploadingReservationId = null;
        $this->bookingFormFile = null;
        $this->resetErrorBag('bookingFormFile');
    }

    /**
     * Dynamically binds Echo private-channel listeners for the authenticated Sales Rep when broadcasting is enabled.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $broadcaster = (string) config('broadcasting.default', 'null');
        if (in_array($broadcaster, ['', 'null', 'log'], true)) {
            return [];
        }

        $salesUserId = Auth::guard('sales')->id();
        if (! $salesUserId) {
            return [];
        }

        return [
            "echo-private:sales.user.{$salesUserId},.reservation.created"          => 'refreshLiveReservations',
            "echo-private:sales.user.{$salesUserId},.reservation.status-changed"   => 'refreshLiveReservations',
            "echo-private:sales.user.{$salesUserId},.reservation.overdue-notified" => 'refreshLiveReservations',
        ];
    }

    public function refreshLiveReservations(): void
    {
        // Triggers fresh KPI, reservation status, and personal audit timeline queries without touching profile form inputs.
    }

    public function submitBookingForm(VehicleReservationService $service): void
    {
        /** @var SalesUser $salesUser */
        $salesUser = Auth::guard('sales')->user();
        abort_unless($salesUser !== null && $salesUser->is_approved, 403);

        $this->validate(
            [
                'uploadingReservationId' => ['required', 'integer'],
                'bookingFormFile'        => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            ],
            [
                'bookingFormFile.required' => __('sales.reservations.errors.booking_form_required'),
                'bookingFormFile.mimes'    => __('sales.reservations.errors.booking_form_mimes'),
                'bookingFormFile.max'      => __('sales.reservations.errors.booking_form_max'),
            ]
        );

        $reservation = VehicleReservation::query()
            ->whereKey($this->uploadingReservationId)
            ->where('sales_rep_id', $salesUser->id)
            ->firstOrFail();

        $storedPath = $this->bookingFormFile->store(
            'reservation-booking-forms/' . $salesUser->id,
            'local'
        );

        $service->submitBookingForm(
            reservation: $reservation,
            salesRep: $salesUser,
            storedPath: $storedPath,
            originalName: $this->bookingFormFile->getClientOriginalName(),
        );

        $this->reservationStatusType = 'success';
        $this->reservationStatusMessage = __('sales.reservations.form_submitted_banner', [
            'id' => $reservation->id,
        ]);

        $this->closeUploadBookingForm();
    }

    #[Layout('layouts.sales')]
    public function render()
    {
        /** @var SalesUser $salesUser */
        $salesUser = Auth::guard('sales')->user()->loadMissing('branch');

        $allCounts = VehicleReservation::query()
            ->where('sales_rep_id', $salesUser->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $reservationKpis = [
            'on_hold'          => (int) ($allCounts[VehicleReservation::STATUS_ON_HOLD] ?? 0),
            'pending_approval' => (int) ($allCounts[VehicleReservation::STATUS_PENDING_APPROVAL] ?? 0),
            'booked'           => (int) ($allCounts[VehicleReservation::STATUS_BOOKED] ?? 0),
            'closed'           => (int) ($allCounts[VehicleReservation::STATUS_RELEASED] ?? 0)
                + (int) ($allCounts[VehicleReservation::STATUS_REJECTED] ?? 0)
                + (int) ($allCounts[VehicleReservation::STATUS_CANCELLED] ?? 0),
        ];

        $reservationsQuery = VehicleReservation::query()
            ->with(['brand', 'priceEntry', 'approver', 'releaser'])
            ->where('sales_rep_id', $salesUser->id)
            ->latest('created_at')
            ->latest('id');

        if ($this->reservationStatusFilter === 'closed') {
            $reservationsQuery->whereIn('status', VehicleReservation::CLOSED_STATUSES);
        } elseif (in_array($this->reservationStatusFilter, [
            VehicleReservation::STATUS_ON_HOLD,
            VehicleReservation::STATUS_PENDING_APPROVAL,
            VehicleReservation::STATUS_BOOKED,
        ], true)) {
            $reservationsQuery->where('status', $this->reservationStatusFilter);
        }

        $reservations = $reservationsQuery->get();

        $allRepReservationIds = VehicleReservation::query()
            ->where('sales_rep_id', $salesUser->id)
            ->pluck('id');

        $reservationActivities = $allRepReservationIds->isNotEmpty()
            ? Activity::query()
                ->with('causer')
                ->where('log_name', VehicleReservation::AUDIT_LOG_NAME)
                ->where('subject_type', VehicleReservation::class)
                ->whereIn('subject_id', $allRepReservationIds)
                ->latest('created_at')
                ->latest('id')
                ->limit(20)
                ->get()
            : collect();

        $uploadingReservation = $this->uploadingReservationId !== null
            ? $reservations->firstWhere('id', $this->uploadingReservationId)
                ?? VehicleReservation::with('brand')->where('sales_rep_id', $salesUser->id)->find($this->uploadingReservationId)
            : null;

        return view('livewire.sales.profile', [
            'salesUser'             => $salesUser,
            'branches'              => Branch::orderBy('name')->get(),
            'reservationKpis'       => $reservationKpis,
            'reservations'          => $reservations,
            'reservationActivities' => $reservationActivities,
            'uploadingReservation'  => $uploadingReservation,
        ]);
    }
}
