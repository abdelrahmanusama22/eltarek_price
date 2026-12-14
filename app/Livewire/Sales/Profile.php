<?php

namespace App\Livewire\Sales;

use App\Models\Branch;
use App\Models\SalesUser;
use App\Services\SalesProfileUpdateRecorder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

class Profile extends Component
{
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

    #[Layout('layouts.sales')]
    public function render()
    {
        /** @var SalesUser $salesUser */
        $salesUser = Auth::guard('sales')->user()->loadMissing('branch');

        return view('livewire.sales.profile', [
            'salesUser' => $salesUser,
            'branches'  => Branch::orderBy('name')->get(),
        ]);
    }
}
