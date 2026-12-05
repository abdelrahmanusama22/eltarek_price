<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\SalesResource;
use App\Models\SalesUser;
use App\Services\SalesProfileUpdateRecorder;
use Filament\Actions\Action;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Spatie\Activitylog\Models\Activity;

class RecentSalesProfileUpdatesWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return (method_exists($user, 'hasRole') && $user->hasRole('super_admin'))
            || $user->can('ViewAny:SalesUser')
            || $user->can('Update:SalesUser');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('آخر تحديثات ملفات مندوبي المبيعات (Recent Sales Profile Updates)')
            ->description('سجل التعديلات التي أجراها مندوبو المبيعات على بيانات حساباتهم من بوابة المبيعات.')
            ->query(
                Activity::query()
                    ->where('log_name', SalesProfileUpdateRecorder::LOG_NAME)
                    ->latest()
            )
            ->columns([
                Tables\Columns\TextColumn::make('sales_user_display')
                    ->label('مندوب المبيعات')
                    ->weight('bold')
                    ->getStateUsing(fn (Activity $record): string => (string) ($record->properties['sales_user_name'] ?? $record->subject?->name ?? 'مندوب مبيعات'))
                    ->description(fn (Activity $record): ?string => $record->properties['sales_user_email'] ?? $record->subject?->email),

                Tables\Columns\TextColumn::make('changes_summary')
                    ->label('الحقول المعدّلة (قبل ← بعد)')
                    ->html()
                    ->wrap()
                    ->getStateUsing(function (Activity $record): string {
                        $changes = $record->properties['changes'] ?? [];
                        if (! is_array($changes) || empty($changes)) {
                            return e((string) ($record->properties['summary'] ?? $record->description));
                        }

                        $items = [];
                        foreach ($changes as $change) {
                            $label = e((string) ($change['label'] ?? ''));
                            $old   = e((string) ($change['old_display'] ?? '—'));
                            $new   = e((string) ($change['new_display'] ?? '—'));
                            $items[] = "<div class=\"text-xs leading-relaxed\"><span class=\"font-semibold\">{$label}:</span> <span class=\"text-red-600 line-through\">{$old}</span> &rarr; <span class=\"text-emerald-700 font-semibold\">{$new}</span></div>";
                        }

                        return implode('', $items);
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('وقت التحديث')
                    ->since()
                    ->tooltip(fn (Activity $record): string => $record->created_at?->format('Y-m-d H:i:s') ?? '')
                    ->sortable(),
            ])
            ->actions([
                Action::make('open_sales_user')
                    ->label('عرض الحساب')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->url(function (Activity $record): ?string {
                        $subjectId = $record->subject_id ?? ($record->properties['sales_user_id'] ?? null);
                        if (! $subjectId || ! SalesUser::whereKey($subjectId)->exists()) {
                            return null;
                        }

                        return SalesResource::getUrl('edit', ['record' => $subjectId]);
                    })
                    ->visible(function (Activity $record): bool {
                        $subjectId = $record->subject_id ?? ($record->properties['sales_user_id'] ?? null);
                        return (bool) ($subjectId && SalesUser::whereKey($subjectId)->exists());
                    }),
            ])
            ->emptyStateHeading('لا توجد تحديثات لملفات مندوبي المبيعات بعد')
            ->emptyStateDescription('عند قيام أي مندوب مبيعات بتحديث بيانات ملفه الشخصي ستظهر التغييرات هنا فوراً.')
            ->defaultPaginationPageOption(5)
            ->paginated([5, 10, 25]);
    }
}
