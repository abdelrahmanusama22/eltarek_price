<?php

namespace App\Filament\Concerns;

trait InteractsWithExcelColumnFilters
{
    /**
     * Applies state from an Excel-style column header filter directly into Filament's
     * native `$tableFilters` array so indicators, pagination, tabs, and exports stay in sync.
     *
     * @param  array<string, mixed>  $state
     */
    public function applyColumnFilter(string $filterName, array $state): void
    {
        if (! $this->getTable()->getFilter($filterName)) {
            return;
        }

        $normalized = [];

        if (array_key_exists('values', $state)) {
            $normalized['values'] = array_values(array_filter(
                array_map(static fn ($v): string => trim((string) $v), (array) $state['values']),
                static fn (string $v): bool => $v !== '',
            ));
        }

        if (array_key_exists('value', $state)) {
            $val = $state['value'];
            if (is_bool($val)) {
                $normalized['value'] = $val;
            } elseif ($val === null || trim((string) $val) === '') {
                $normalized['value'] = null;
            } else {
                $normalized['value'] = trim((string) $val);
            }
        }

        if (array_key_exists('min', $state) || array_key_exists('max', $state)) {
            $min = $state['min'] ?? null;
            $max = $state['max'] ?? null;
            $normalized['min'] = (filled($min) && is_numeric($min)) ? (string) $min : null;
            $normalized['max'] = (filled($max) && is_numeric($max)) ? (string) $max : null;
        }

        $this->tableFilters ??= [];
        $this->tableFilters[$filterName] = $normalized;

        $this->updatedTableFilters();
    }

    /**
     * Clears a single Excel-style column header filter via Filament's native filter removal.
     */
    public function clearColumnFilter(string $filterName): void
    {
        if (! $this->getTable()->getFilter($filterName)) {
            return;
        }

        $this->removeTableFilter($filterName);
    }
}
