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
            ->heading(__('admin.widgets.sales_profile_heading'))
            ->description(__('admin.widgets.sales_profile_desc'))
            ->query(
                Activity::query()
                    ->where('log_name', SalesProfileUpdateRecorder::LOG_NAME)
                    ->latest()
            )
            ->columns([
                Tables\Columns\TextColumn::make('sales_user_display')
                    ->label(__('admin.widgets.sales_rep'))
                    ->weight('bold')
                    ->getStateUsing(fn (Activity $record): string => (string) ($record->properties['sales_user_name'] ?? $record->subject?->name ?? __('admin.widgets.sales_rep_fallback')))
                    ->description(fn (Activity $record): ?string => $record->properties['sales_user_email'] ?? $record->subject?->email),

                Tables\Columns\TextColumn::make('changes_summary')
                    ->label(__('admin.widgets.changed_fields'))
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
                    ->label(__('admin.widgets.updated_at'))
                    ->since()
                    ->tooltip(fn (Activity $record): string => $record->created_at?->format('Y-m-d H:i:s') ?? '')
                    ->sortable(),
            ])
            ->actions([
                Action::make('open_sales_user')
                    ->label(__('admin.widgets.open_account'))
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
            ->emptyStateHeading(__('admin.widgets.empty_heading'))
            ->emptyStateDescription(__('admin.widgets.empty_desc'))
            ->defaultPaginationPageOption(5)
            ->paginated([5, 10, 25]);
    }
}
