<?php

namespace App\Filament\Resources\PriceEntryResource\RelationManagers;

use App\Filament\Concerns\InteractsWithExcelColumnFilters;
use App\Filament\Support\ExcelColumnFilter;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class ActivityLogsRelationManager extends RelationManager
{
    use InteractsWithExcelColumnFilters;
    /**
     * Spatie Activitylog v4+ exposes activitiesAsSubject (MorphMany) on LogsActivity trait.
     */
    protected static string $relationship = 'activitiesAsSubject';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.price_entry.audit_log_title');
    }

    public static function getIcon(Model $ownerRecord, string $pageClass): string|\BackedEnum|null
    {
        return 'heroicon-o-document-magnifying-glass';
    }

    protected function getOwnerCauserOptions(): array
    {
        $baseQuery = $this->getOwnerRecord()->activitiesAsSubject()->getQuery();
        $options = [];

        if ((clone $baseQuery)->whereNull('causer_id')->exists()) {
            $options['__system__'] = __('admin.common.system');
        }

        $userIds = (clone $baseQuery)
            ->where('causer_type', User::class)
            ->whereNotNull('causer_id')
            ->distinct()
            ->pluck('causer_id')
            ->all();

        if (! empty($userIds)) {
            foreach (User::query()->whereIn('id', $userIds)->orderBy('name')->pluck('name', 'id') as $id => $name) {
                $options[(string) $id] = (string) $name;
            }
        }

        return $options;
    }

    protected function getOwnerEventOptions(): array
    {
        return ExcelColumnFilter::distinctColumnOptions(
            $this->getOwnerRecord()->activitiesAsSubject()->getQuery(),
            'event',
            static fn (string $event): string => match ($event) {
                'created' => __('admin.activity_log.event_created'),
                'updated' => __('admin.activity_log.event_updated'),
                'deleted' => __('admin.activity_log.event_deleted'),
                default   => (string) str($event)->replace('_', ' ')->title(),
            },
        );
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('description')
            ->columns([
                Tables\Columns\TextColumn::make('causer.name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.activity_log.changed_by'),
                        'causer',
                        $this->getOwnerCauserOptions(),
                    ))
                    ->default(__('admin.common.system'))
                    ->sortable(),

                Tables\Columns\TextColumn::make('event')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.activity_log.event'),
                        'event',
                        $this->getOwnerEventOptions(),
                    ))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'created' => __('admin.activity_log.event_created'),
                        'updated' => __('admin.activity_log.event_updated'),
                        'deleted' => __('admin.activity_log.event_deleted'),
                        default   => (string) $state,
                    })
                    ->color(fn ($state) => match($state) {
                        'created' => 'success',
                        'updated' => 'warning',
                        'deleted' => 'danger',
                        default   => 'gray',
                    }),

                // Single HTML column renders a compact old→new diff table.
                // Two separate columns with the same make() key caused both
                // to read from the same state value, producing empty dashes.
                Tables\Columns\TextColumn::make('id')
                    ->label(__('admin.activity_log.changes'))
                    ->html()
                    ->wrap()
                    ->formatStateUsing(function ($record) {
                        $event = $record->event;
                        $changes = is_array($record->attribute_changes)
                            ? $record->attribute_changes
                            : ($record->attribute_changes?->toArray() ?? []);

                        $old   = $changes['old']        ?? [];
                        $attrs = $changes['attributes'] ?? [];

                        $formatVal = function ($v): string {
                            if (is_null($v))   return '<em class="text-gray-400">null</em>';
                            if (is_bool($v))   return $v ? '<span class="text-green-600">true</span>' : '<span class="text-red-500">false</span>';
                            if (is_array($v))  return '<code class="text-xs">' . e(json_encode($v)) . '</code>';
                            $str = (string) $v;
                            return strlen($str) > 60 ? '<span title="' . e($str) . '">' . e(substr($str, 0, 60)) . '…</span>' : e($str);
                        };

                        if ($event === 'created') {
                            if (empty($attrs)) return '<span class="text-gray-400 text-xs italic">' . e(__('admin.activity_log.no_changes_captured')) . '</span>';
                            $rows = collect($attrs)
                                ->map(fn ($v, $k) => '<tr><td class="pr-2 font-mono text-xs text-blue-600 align-top whitespace-nowrap">' . e($k) . '</td><td class="text-xs text-green-700">' . $formatVal($v) . '</td></tr>')
                                ->implode('');
                            return '<table class="text-xs w-full">' . $rows . '</table>';
                        }

                        if ($event === 'updated') {
                            $keys = collect(array_keys(array_merge($old, $attrs)))->unique()->sort();
                            if ($keys->isEmpty()) return '<span class="text-gray-400 text-xs italic">' . e(__('admin.activity_log.no_changes_captured')) . '</span>';
                            $rows = $keys->map(function ($k) use ($old, $attrs, $formatVal) {
                                $o = array_key_exists($k, $old)   ? $formatVal($old[$k])   : '<em class="text-gray-400">—</em>';
                                $n = array_key_exists($k, $attrs) ? $formatVal($attrs[$k]) : '<em class="text-gray-400">—</em>';
                                return '<tr class="border-b border-gray-100"><td class="pr-2 font-mono text-xs text-blue-600 align-top whitespace-nowrap">' . e($k) . '</td><td class="text-xs text-red-500 pr-2 align-top">' . $o . '</td><td class="text-xs align-top">→</td><td class="text-xs text-green-700 pl-2 align-top">' . $n . '</td></tr>';
                            })->implode('');
                            return '<table class="text-xs w-full">' . $rows . '</table>';
                        }

                        if ($event === 'deleted') {
                            if (empty($old)) return '<span class="text-gray-400 text-xs italic">' . e(__('admin.activity_log.no_changes_captured')) . '</span>';
                            $rows = collect($old)
                                ->map(fn ($v, $k) => '<tr><td class="pr-2 font-mono text-xs text-blue-600 align-top whitespace-nowrap">' . e($k) . '</td><td class="text-xs text-red-500">' . $formatVal($v) . '</td></tr>')
                                ->implode('');
                            return '<table class="text-xs w-full">' . $rows . '</table>';
                        }

                        return '<span class="text-gray-400 text-xs italic">—</span>';
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('admin.activity_log.timestamp'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('causer')
                    ->label(__('admin.activity_log.changed_by'))
                    ->multiple()
                    ->options(fn (): array => $this->getOwnerCauserOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $values = array_values(array_filter(
                            array_map(static fn ($v): string => trim((string) $v), (array) ($data['values'] ?? [])),
                            static fn (string $v): bool => $v !== '',
                        ));

                        if (empty($values)) {
                            return $query;
                        }

                        return $query->where(function (Builder $sub) use ($values): void {
                            if (in_array('__system__', $values, true)) {
                                $sub->orWhereNull('causer_id');
                            }
                            $ids = array_values(array_filter($values, static fn (string $v): bool => $v !== '__system__'));
                            if (! empty($ids)) {
                                $sub->orWhere(function (Builder $u) use ($ids): void {
                                    $u->where('causer_type', User::class)->whereIn('causer_id', $ids);
                                });
                            }
                        });
                    }),

                ExcelColumnFilter::selectFilter(
                    'event',
                    __('admin.activity_log.event'),
                    'event',
                    fn (): array => $this->getOwnerEventOptions(),
                ),
            ], layout: FiltersLayout::Hidden)
            ->paginated([10, 25, 50])
            ->headerActions([])
            ->actions([])
            ->bulkActions([]);
    }
}
