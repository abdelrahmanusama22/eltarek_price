<?php

namespace App\Services;

use App\Filament\Resources\SalesResource;
use App\Models\Branch;
use App\Models\SalesUser;
use App\Models\User;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class SalesProfileUpdateRecorder
{
    public const LOG_NAME = 'sales_profile_updates';

    /**
     * Whitelisted editable profile fields and their Arabic labels.
     *
     * @var array<string, string>
     */
    public const FIELD_LABELS = [
        'name'      => 'الاسم',
        'email'     => 'البريد الإلكتروني',
        'username'  => 'اسم المستخدم',
        'phone'     => 'رقم الهاتف',
        'branch_id' => 'الفرع',
    ];

    /**
     * Computes structured before/after diffs between original and updated SalesUser values.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{label: string, old: mixed, new: mixed, old_display: string, new_display: string}>
     */
    public static function computeChanges(array $before, array $after): array
    {
        $branchIds = array_values(array_unique(array_filter([
            $before['branch_id'] ?? null,
            $after['branch_id'] ?? null,
        ])));

        $branchNames = ! empty($branchIds)
            ? Branch::whereIn('id', $branchIds)->pluck('name', 'id')->all()
            : [];

        $changes = [];

        foreach (self::FIELD_LABELS as $field => $label) {
            $oldRaw = $before[$field] ?? null;
            $newRaw = $after[$field] ?? null;

            $oldNorm = self::normalizeComparable($field, $oldRaw);
            $newNorm = self::normalizeComparable($field, $newRaw);

            if ($oldNorm === $newNorm) {
                continue;
            }

            if ($field === 'branch_id') {
                $oldDisplay = $oldNorm !== null ? ($branchNames[(int) $oldNorm] ?? ('فرع #' . $oldNorm)) : 'غير محدد';
                $newDisplay = $newNorm !== null ? ($branchNames[(int) $newNorm] ?? ('فرع #' . $newNorm)) : 'غير محدد';
            } else {
                $oldDisplay = filled($oldNorm) ? (string) $oldNorm : 'غير محدد';
                $newDisplay = filled($newNorm) ? (string) $newNorm : 'غير محدد';
            }

            $changes[$field] = [
                'label'       => $label,
                'old'         => $oldNorm,
                'new'         => $newNorm,
                'old_display' => $oldDisplay,
                'new_display' => $newDisplay,
            ];
        }

        return $changes;
    }

    /**
     * Records a SalesUser profile update to the Activity Log and dispatches
     * Filament Admin database notifications when at least one field actually changed.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{label: string, old: mixed, new: mixed, old_display: string, new_display: string}>
     */
    public static function recordAndNotify(SalesUser $salesUser, array $before, array $after): array
    {
        $changes = self::computeChanges($before, $after);

        if (empty($changes)) {
            return [];
        }

        $oldValues = [];
        $newValues = [];
        $summaryLines = [];

        foreach ($changes as $field => $change) {
            $oldValues[$field] = $change['old'];
            $newValues[$field] = $change['new'];
            $summaryLines[] = "{$change['label']}: {$change['old_display']} ← {$change['new_display']}";
        }

        $summaryText = implode(' | ', $summaryLines);
        $updatedAt = now()->format('Y-m-d H:i');

        // 1. Persist structured audit entry for Admin Dashboard widget & Activity Logs
        activity(self::LOG_NAME)
            ->performedOn($salesUser)
            ->causedBy($salesUser)
            ->event('profile_updated')
            ->withProperties([
                'old'              => $oldValues,
                'attributes'       => $newValues,
                'changes'          => $changes,
                'summary'          => $summaryText,
                'sales_user_id'    => $salesUser->id,
                'sales_user_name'  => $salesUser->name,
                'sales_user_email' => $salesUser->email,
                'updated_at'       => $updatedAt,
            ])
            ->log("قام مندوب المبيعات ({$salesUser->name}) بتحديث بيانات ملفه الشخصي");

        // 2. Dispatch Filament database notification to admin recipients
        self::dispatchAdminNotification(
            salesUser: $salesUser,
            title: "تحديث ملف مندوب المبيعات: {$salesUser->name}",
            body: $summaryText . " ({$updatedAt})",
            icon: 'heroicon-o-user-circle',
            isSecurityEvent: false,
        );

        return $changes;
    }

    /**
     * Records a SalesUser password change safely (NEVER storing plain-text or hashed
     * password values) and notifies admins on the Admin Dashboard.
     */
    public static function recordPasswordChanged(SalesUser $salesUser): void
    {
        $updatedAt = now()->format('Y-m-d H:i');
        $summaryText = 'تم تغيير كلمة المرور بواسطة مندوب المبيعات';

        activity(self::LOG_NAME)
            ->performedOn($salesUser)
            ->causedBy($salesUser)
            ->event('password_updated')
            ->withProperties([
                'changes' => [
                    'password' => [
                        'label'       => 'كلمة المرور',
                        'old_display' => '••••••••',
                        'new_display' => 'تم التغيير (مشفّرة)',
                    ],
                ],
                'summary'          => $summaryText,
                'sales_user_id'    => $salesUser->id,
                'sales_user_name'  => $salesUser->name,
                'sales_user_email' => $salesUser->email,
                'updated_at'       => $updatedAt,
            ])
            ->log("قام مندوب المبيعات ({$salesUser->name}) بتغيير كلمة مرور حسابه");

        self::dispatchAdminNotification(
            salesUser: $salesUser,
            title: "تغيير كلمة مرور مندوب المبيعات: {$salesUser->name}",
            body: "قام مندوب المبيعات ({$salesUser->name}) بتحديث كلمة مرور حسابه من بوابة المبيعات ({$updatedAt}).",
            icon: 'heroicon-o-key',
            isSecurityEvent: true,
        );
    }

    protected static function dispatchAdminNotification(
        SalesUser $salesUser,
        string $title,
        string $body,
        string $icon,
        bool $isSecurityEvent = false,
    ): void {
        try {
            $recipients = self::resolveAdminRecipients();

            if ($recipients->isEmpty()) {
                return;
            }

            $editUrl = null;
            try {
                $editUrl = SalesResource::getUrl('edit', ['record' => $salesUser]);
            } catch (\Throwable) {
                $editUrl = null;
            }

            $notification = Notification::make()
                ->title($title)
                ->body($body)
                ->icon($icon);

            if ($isSecurityEvent) {
                $notification->warning();
            } else {
                $notification->info();
            }

            if ($editUrl) {
                $notification->actions([
                    NotificationAction::make('view_sales_user')
                        ->label('عرض حساب المندوب')
                        ->url($editUrl),
                ]);
            }

            $notification->sendToDatabase($recipients);
        } catch (\Throwable $e) {
            Log::warning('Failed to send Filament admin notification for SalesUser #' . $salesUser->id, [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Resolve admin users who should receive SalesUser profile update notifications.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    protected static function resolveAdminRecipients(): \Illuminate\Database\Eloquent\Collection
    {
        $scopedAdmins = User::query()
            ->where(function ($query): void {
                $query->whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))
                    ->orWhereHas('roles.permissions', fn ($q) => $q->whereIn('name', ['ViewAny:SalesUser', 'Update:SalesUser']))
                    ->orWhereHas('permissions', fn ($q) => $q->whereIn('name', ['ViewAny:SalesUser', 'Update:SalesUser']));
            })
            ->get();

        if ($scopedAdmins->isNotEmpty()) {
            return $scopedAdmins;
        }

        return User::all();
    }

    protected static function normalizeComparable(string $field, mixed $value): int|string|null
    {
        if ($field === 'branch_id') {
            return ($value === null || $value === '') ? null : (int) $value;
        }

        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        if ($field === 'email') {
            return mb_strtolower($trimmed);
        }

        return $trimmed;
    }
}
