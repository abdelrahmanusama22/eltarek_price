<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages;
use App\Filament\Support\ExcelColumnFilter;
use App\Models\SalesUser;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Filament\Actions;
use Filament\Schemas\Schema;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;

class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-clipboard-document-list';
    protected static ?string $slug = 'activity-logs';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.nav_groups.system_management');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.activity_logs');
    }

    public static function getModelLabel(): string
    {
        return __('admin.nav.activity_log');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.nav.activity_logs');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()->can('ViewAny:Activity');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getCauserFilterOptions(): array
    {
        $options = [];
        $hasSystem = (clone static::getEloquentQuery())->reorder()->whereNull('causer_id')->exists();
        if ($hasSystem) {
            $options['__system__'] = __('admin.common.system');
        }

        $userIds = (clone static::getEloquentQuery())
            ->reorder()
            ->where('causer_type', User::class)
            ->whereNotNull('causer_id')
            ->distinct()
            ->pluck('causer_id')
            ->all();

        if (! empty($userIds)) {
            foreach (User::query()->whereIn('id', $userIds)->orderBy('name')->pluck('name', 'id') as $id => $name) {
                $options[User::class . ':' . $id] = (string) $name;
            }
        }

        $salesIds = (clone static::getEloquentQuery())
            ->reorder()
            ->where('causer_type', SalesUser::class)
            ->whereNotNull('causer_id')
            ->distinct()
            ->pluck('causer_id')
            ->all();

        if (! empty($salesIds)) {
            foreach (SalesUser::query()->whereIn('id', $salesIds)->orderBy('name')->pluck('name', 'id') as $id => $name) {
                $options[SalesUser::class . ':' . $id] = (string) $name;
            }
        }

        return $options;
    }

    public static function getSubjectTypeFilterOptions(): array
    {
        return ExcelColumnFilter::distinctColumnOptions(
            static::getEloquentQuery(),
            'subject_type',
            static fn (string $class): string => match ($class) {
                Brand::class      => __('admin.nav.brand'),
                Car::class        => __('admin.nav.car'),
                PriceEntry::class => __('admin.nav.price_entry'),
                SalesUser::class  => __('admin.nav.sales_rep'),
                default           => class_basename($class),
            },
        );
    }

    public static function getEventFilterOptions(): array
    {
        return ExcelColumnFilter::distinctColumnOptions(
            static::getEloquentQuery(),
            'event',
            static fn (string $event): string => match ($event) {
                'created' => __('admin.activity_log.event_created'),
                'updated' => __('admin.activity_log.event_updated'),
                'deleted' => __('admin.activity_log.event_deleted'),
                default   => (string) str($event)->replace('_', ' ')->title(),
            },
        );
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('causer.name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.activity_log.changed_by'),
                        'causer',
                        static::getCauserFilterOptions(),
                    ))
                    ->default(__('admin.common.system'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('subject_type')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.activity_log.model'),
                        'subject_type',
                        static::getSubjectTypeFilterOptions(),
                    ))
                    ->formatStateUsing(fn ($state) => class_basename($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('subject_id')
                    ->label(__('admin.activity_log.record_id'))
                    ->sortable(),

                Tables\Columns\TextColumn::make('event')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.activity_log.event'),
                        'event',
                        static::getEventFilterOptions(),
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

                Tables\Columns\TextColumn::make('description')
                    ->label(__('admin.activity_log.description'))
                    ->searchable()
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),

                // Inline diff summary — shows changed fields without requiring a View click.
                Tables\Columns\TextColumn::make('id')
                    ->label(__('admin.activity_log.changes_summary'))
                    ->wrap()
                    ->html()
                    ->formatStateUsing(function ($record) {
                        $event = $record->event;

                        // Normalize attribute_changes — Spatie casts it as Collection
                        $raw = $record->attribute_changes;
                        if ($raw instanceof \Illuminate\Support\Collection) {
                            $changes = $raw->toArray();
                        } elseif (is_array($raw)) {
                            $changes = $raw;
                        } elseif (is_string($raw)) {
                            $changes = json_decode($raw, true) ?? [];
                        } else {
                            $changes = [];
                        }

                        $old   = $changes['old']        ?? [];
                        $attrs = $changes['attributes'] ?? [];

                        $renderVal = function ($v): string {
                            if (is_null($v))   return '<em class="text-gray-400">null</em>';
                            if (is_bool($v))   return $v ? 'true' : 'false';
                            if (is_array($v))  return json_encode($v);
                            $s = (string) $v;
                            return strlen($s) > 40 ? substr($s, 0, 40) . '…' : $s;
                        };

                        if ($event === 'created') {
                            $count = count($attrs);
                            if ($count === 0) return '<span class="text-gray-400 text-xs italic">' . e(__('admin.activity_log.new_record_no_attrs')) . '</span>';
                            $preview = collect($attrs)->take(3)->map(fn ($v, $k) => '<span class="font-mono text-xs text-blue-600">' . e($k) . '</span> = ' . e($renderVal($v)))->implode(', ');
                            $more = $count > 3 ? ' <span class="text-gray-400 text-xs">' . e(__('admin.activity_log.more_count', ['count' => $count - 3])) . '</span>' : '';
                            return '<span class="text-green-700 font-semibold text-xs mr-1">✦ ' . e(__('admin.activity_log.event_created')) . ':</span>' . $preview . $more;
                        }

                        if ($event === 'deleted') {
                            $count = count($old);
                            if ($count === 0) return '<span class="text-red-600 font-semibold text-xs">✦ ' . e(__('admin.activity_log.event_deleted')) . '</span>';
                            return '<span class="text-red-600 font-semibold text-xs">✦ ' . e(__('admin.activity_log.event_deleted')) . '</span> <span class="text-gray-400 text-xs">' . e(__('admin.activity_log.attrs_removed', ['count' => $count])) . '</span>';
                        }

                        if ($event === 'updated') {
                            // Only show keys that actually changed
                            $diffs = collect(array_keys(array_merge($old, $attrs)))
                                ->unique()
                                ->filter(fn ($k) => array_key_exists($k, $old) && array_key_exists($k, $attrs) && $old[$k] !== $attrs[$k])
                                ->values();

                            if ($diffs->isEmpty()) {
                                // Fallback: show all keys if nothing detected as different
                                $diffs = collect(array_keys(array_merge($old, $attrs)))->unique()->values();
                            }

                            if ($diffs->isEmpty()) {
                                return '<span class="text-gray-400 text-xs italic">' . e(__('admin.activity_log.updated_no_changes')) . '</span>';
                            }

                            $total   = $diffs->count();
                            $preview = $diffs->take(2)->map(function ($k) use ($old, $attrs, $renderVal) {
                                $o = array_key_exists($k, $old)   ? e($renderVal($old[$k]))   : '<em class="text-gray-400">—</em>';
                                $n = array_key_exists($k, $attrs) ? e($renderVal($attrs[$k])) : '<em class="text-gray-400">—</em>';
                                return '<span class="font-mono text-xs text-blue-600">' . e($k) . '</span>: '
                                     . '<span class="text-red-500 line-through">' . $o . '</span> → '
                                     . '<span class="text-green-700 font-semibold">' . $n . '</span>';
                            })->implode('<span class="text-gray-300 mx-1">|</span>');

                            $more = $total > 2 ? ' <span class="text-gray-400 text-xs">' . e(__('admin.activity_log.more_count', ['count' => $total - 2])) . '</span>' : '';

                            return $preview . $more;
                        }

                        return '<span class="text-gray-400 text-xs italic">—</span>';
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('admin.activity_log.date'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('causer')
                    ->label(__('admin.activity_log.changed_by'))
                    ->multiple()
                    ->options(fn (): array => static::getCauserFilterOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $values = array_values(array_filter(
                            array_map(static fn ($v): string => trim((string) $v), (array) ($data['values'] ?? [])),
                            static fn (string $v): bool => $v !== '',
                        ));

                        if (empty($values)) {
                            return $query;
                        }

                        return $query->where(function (Builder $sub) use ($values): void {
                            foreach ($values as $value) {
                                if ($value === '__system__') {
                                    $sub->orWhereNull('causer_id');
                                } elseif (str_contains($value, ':')) {
                                    [$type, $id] = explode(':', $value, 2);
                                    $sub->orWhere(function (Builder $pair) use ($type, $id): void {
                                        $pair->where('causer_type', $type)->where('causer_id', $id);
                                    });
                                }
                            }
                        });
                    }),

                ExcelColumnFilter::selectFilter(
                    'event',
                    __('admin.activity_log.event'),
                    'event',
                    fn (): array => static::getEventFilterOptions(),
                ),

                ExcelColumnFilter::selectFilter(
                    'subject_type',
                    __('admin.activity_log.model_type'),
                    'subject_type',
                    fn (): array => static::getSubjectTypeFilterOptions(),
                ),
            ], layout: FiltersLayout::Hidden)
            ->actions([
                Actions\ViewAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make(__('admin.activity_log.sec_details'))
                    ->schema([
                        TextEntry::make('causer.name')->label(__('admin.activity_log.changed_by'))->default(__('admin.common.system')),
                        TextEntry::make('subject_type')->label(__('admin.activity_log.model'))->formatStateUsing(fn ($state) => class_basename($state ?? '')),
                        TextEntry::make('subject_id')->label(__('admin.activity_log.record_id')),
                        TextEntry::make('event')->label(__('admin.activity_log.event'))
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
                        TextEntry::make('created_at')->dateTime()->label(__('admin.activity_log.timestamp')),
                    ])->columns(2),

                Section::make(__('admin.activity_log.sec_changes'))
                    ->schema([
                        TextEntry::make('attribute_changes')
                            ->label('')
                            ->html()
                            ->columnSpanFull()
                            ->formatStateUsing(function ($record) {
                                $event = $record->event;

                                // attribute_changes is cast as Collection by Spatie — is_array() always returns false.
                                // Normalize to a plain PHP array regardless of what type arrives.
                                $raw = $record->attribute_changes;
                                if ($raw instanceof \Illuminate\Support\Collection) {
                                    $changes = $raw->toArray();
                                } elseif (is_array($raw)) {
                                    $changes = $raw;
                                } elseif (is_string($raw)) {
                                    $changes = json_decode($raw, true) ?? [];
                                } else {
                                    $changes = [];
                                }

                                $old   = $changes['old']        ?? [];
                                $attrs = $changes['attributes'] ?? [];

                                // Union of all keys across both sets
                                $keys = collect(array_keys($old + $attrs))->unique()->sort()->values();

                                if ($keys->isEmpty()) {
                                    return '<p class="text-gray-400 italic text-sm py-2">' . e(__('admin.activity_log.no_changes_recorded')) . '</p>';
                                }

                                $formatValue = function ($v): string {
                                    if (is_null($v))   return '<span class="text-gray-400 italic">null</span>';
                                    if ($v === true)   return '<span class="text-green-600 font-semibold">true</span>';
                                    if ($v === false)  return '<span class="text-red-600 font-semibold">false</span>';
                                    if (is_array($v))  return '<code class="text-xs bg-gray-100 dark:bg-gray-800 px-1 py-0.5 rounded break-all">' . e(json_encode($v, JSON_UNESCAPED_UNICODE)) . '</code>';
                                    return '<span class="break-words">' . e((string) $v) . '</span>';
                                };

                                $showOld = in_array($event, ['updated', 'deleted']);
                                $showNew = in_array($event, ['updated', 'created']);

                                $headerCols  = '<th class="text-start py-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-800 w-1/4">' . e(__('admin.activity_log.attribute')) . '</th>';
                                if ($showOld) $headerCols .= '<th class="text-start py-2 px-3 text-xs font-semibold uppercase tracking-wider text-red-500 bg-gray-50 dark:bg-gray-800">' . e(__('admin.activity_log.old_value')) . '</th>';
                                if ($showNew) $headerCols .= '<th class="text-start py-2 px-3 text-xs font-semibold uppercase tracking-wider text-green-600 bg-gray-50 dark:bg-gray-800">' . e(__('admin.activity_log.new_value')) . '</th>';

                                $rows = $keys->map(function ($key) use ($old, $attrs, $showOld, $showNew, $formatValue, $event) {
                                    $oldVal   = array_key_exists($key, $old)   ? $old[$key]   : null;
                                    $newVal   = array_key_exists($key, $attrs) ? $attrs[$key] : null;
                                    $changed  = $event === 'updated' && $oldVal !== $newVal;
                                    $rowBg    = $changed ? 'bg-amber-50 dark:bg-amber-900/10' : 'bg-white dark:bg-gray-900';

                                    $cells  = '<td class="py-2 px-3 font-mono text-xs font-semibold text-blue-700 dark:text-blue-400 border-r border-gray-100 dark:border-gray-700 align-top">' . e($key) . '</td>';
                                    if ($showOld) $cells .= '<td class="py-2 px-3 text-sm align-top">' . $formatValue($oldVal) . '</td>';
                                    if ($showNew) $cells .= '<td class="py-2 px-3 text-sm align-top">' . $formatValue($newVal) . '</td>';

                                    return "<tr class=\"border-b border-gray-100 dark:border-gray-700 {$rowBg}\">{$cells}</tr>";
                                })->implode('');

                                return <<<HTML
                                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 shadow-sm mt-1">
                                    <table class="w-full text-sm border-collapse">
                                        <thead><tr>{$headerCols}</tr></thead>
                                        <tbody>{$rows}</tbody>
                                    </table>
                                </div>
                                HTML;
                            }),
                    ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (!$user) {
            return $query->whereNull('id');
        }

        // Super Admins and All-Brands users see everything
        if ($user->isSuperAdmin() || (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())) {
            return $query;
        }

        // Brand Managers see logs for their assigned brands
        if ($user->isBrandManager()) {
            $brandIds = $user->brands->pluck('id')->toArray();

            if (empty($brandIds)) {
                // No brands assigned — show only their own actions
                return $query->where('causer_id', $user->id)
                             ->where('causer_type', \App\Models\User::class);
            }

            return $query->where(function (Builder $q) use ($brandIds) {
                // 1. Logs where the subject IS a Brand they manage
                $q->orWhere(function ($sub) use ($brandIds) {
                    $sub->where('subject_type', Brand::class)
                        ->whereIn('subject_id', $brandIds);
                });

                // 2. Logs where the subject is a Car belonging to their brands
                //    Data lives in attribute_changes column (not properties)
                $q->orWhere(function ($sub) use ($brandIds) {
                    $sub->where('subject_type', Car::class)
                        ->where(function ($inner) use ($brandIds) {
                            foreach ($brandIds as $id) {
                                $inner->orWhereJsonContains('attribute_changes->attributes->brand_id', (int) $id)
                                      ->orWhereJsonContains('attribute_changes->old->brand_id', (int) $id);
                            }
                        });
                });

                // 3. Logs where the subject is a PriceEntry belonging to their brands
                $q->orWhere(function ($sub) use ($brandIds) {
                    $sub->where('subject_type', PriceEntry::class)
                        ->where(function ($inner) use ($brandIds) {
                            foreach ($brandIds as $id) {
                                $inner->orWhereJsonContains('attribute_changes->attributes->brand_id', (int) $id)
                                      ->orWhereJsonContains('attribute_changes->old->brand_id', (int) $id);
                            }
                        });
                });
            });
        }

        // Failsafe: unrecognized role sees nothing
        return $query->whereNull('id');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivityLogs::route('/'),
            'view'  => Pages\ViewActivityLog::route('/{record}'),
        ];
    }
}
