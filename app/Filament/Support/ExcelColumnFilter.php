<?php

namespace App\Filament\Support;

use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class ExcelColumnFilter
{
    /**
     * Renders an Excel-style interactive column header filter trigger + teleported popover
     * bound directly to Filament's native `$tableFilters` state.
     *
     * @param  array<string, mixed>  $config
     */
    public static function label(string $title, string $filterName, string $type, array $config = []): HtmlString
    {
        return new HtmlString(
            view('filament.tables.excel-column-filter-header', [
                'title'      => $title,
                'filterName' => $filterName,
                'type'       => $type,
                'config'     => $config,
            ])->render()
        );
    }

    /**
     * Shorthand for a searchable multi-select Excel column header filter.
     * Options are fetched lazily via `loadExcelFilterOptions()` when the header popover opens,
     * keeping `$tableColumns` Livewire snapshots lightweight.
     *
     * @param  array<int|string, string>  $options  Deprecated eager options (retained for call-site compatibility, not embedded in snapshot).
     */
    public static function multiSelectLabel(string $title, string $filterName, array $options = [], bool $wide = false): HtmlString
    {
        return static::label($title, $filterName, 'multi-select', [
            'wide' => $wide,
        ]);
    }

    /**
     * Shorthand for a searchable ternary (All / True / False) Excel column header filter.
     */
    public static function ternaryLabel(
        string $title,
        string $filterName,
        ?string $trueLabel = null,
        ?string $falseLabel = null,
        ?string $placeholder = null,
    ): HtmlString {
        return static::label($title, $filterName, 'ternary', [
            'placeholder' => $placeholder ?? __('admin.excel_filter.all_entries'),
            'trueLabel'   => $trueLabel ?? __('admin.excel_filter.yes'),
            'falseLabel'  => $falseLabel ?? __('admin.excel_filter.no'),
        ]);
    }

    /**
     * Fetches scoped distinct non-empty values for a column in a single query (zero N+1).
     *
     * @return array<string, string>
     */
    public static function distinctColumnOptions(Builder $scopedQuery, string $column, ?callable $labelFormatter = null): array
    {
        $rawValues = (clone $scopedQuery)
            ->reorder()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();

        $options = [];
        foreach ($rawValues as $raw) {
            $value = trim((string) $raw);
            if ($value === '') {
                continue;
            }
            $options[$value] = $labelFormatter ? (string) $labelFormatter($value) : $value;
        }

        return $options;
    }

    /**
     * Fetches scoped distinct formatted numeric/money values for a column in a single query.
     *
     * @return array<string, string>
     */
    public static function distinctMoneyOptions(Builder $scopedQuery, string $column, string $currency = 'EGP'): array
    {
        $rawValues = (clone $scopedQuery)
            ->reorder()
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();

        $options = [];
        foreach ($rawValues as $value) {
            if (! is_numeric($value)) {
                continue;
            }
            $numeric = round((float) $value, 2);
            $key = number_format($numeric, 2, '.', '');
            $options[$key] = number_format($numeric, 2) . ' ' . $currency;
        }

        return $options;
    }

    /**
     * Fetches scoped distinct related model options referenced by a foreign key on `$scopedQuery`
     * using two lightweight indexed queries (no N+1, strictly scoped to visible records).
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $relatedModel
     * @return array<int|string, string>
     */
    public static function distinctRelationOptions(
        Builder $scopedQuery,
        string $foreignKey,
        string $relatedModel,
        string $labelColumn = 'name',
        string $keyColumn = 'id',
    ): array {
        $ids = (clone $scopedQuery)
            ->reorder()
            ->whereNotNull($foreignKey)
            ->distinct()
            ->pluck($foreignKey)
            ->filter(static fn ($id): bool => filled($id))
            ->values()
            ->all();

        if (empty($ids)) {
            return [];
        }

        return $relatedModel::query()
            ->whereIn($keyColumn, $ids)
            ->orderBy($labelColumn)
            ->pluck($labelColumn, $keyColumn)
            ->all();
    }

    /**
     * Builds a standardized searchable multi-select Filament SelectFilter using safe parameterized `whereIn`.
     */
    public static function selectFilter(
        string $name,
        string $label,
        string $column,
        callable $optionsResolver,
        ?string $placeholder = null,
    ): SelectFilter {
        return SelectFilter::make($name)
            ->label($label)
            ->multiple()
            ->searchable()
            ->placeholder($placeholder ?? __('admin.excel_filter.all_entries'))
            ->options($optionsResolver)
            ->query(function (Builder $query, array $data) use ($column): Builder {
                $values = array_values(array_filter(
                    array_map(static fn ($v): string => trim((string) $v), (array) ($data['values'] ?? [])),
                    static fn (string $v): bool => $v !== '',
                ));

                return empty($values) ? $query : $query->whereIn($column, $values);
            });
    }

    /**
     * Builds a standardized searchable multi-select Filament SelectFilter for numeric/money columns.
     */
    public static function moneySelectFilter(
        string $name,
        string $label,
        string $column,
        callable $optionsResolver,
        ?string $placeholder = null,
    ): SelectFilter {
        return SelectFilter::make($name)
            ->label($label)
            ->multiple()
            ->searchable()
            ->placeholder($placeholder ?? __('admin.excel_filter.all_entries'))
            ->options($optionsResolver)
            ->query(function (Builder $query, array $data) use ($column): Builder {
                $values = array_values(array_map(
                    static fn ($v): float => round((float) $v, 2),
                    array_filter((array) ($data['values'] ?? []), static fn ($v): bool => filled($v) && is_numeric($v)),
                ));

                return empty($values) ? $query : $query->whereIn($column, $values);
            });
    }
}
