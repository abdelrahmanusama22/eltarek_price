<?php

namespace App\Filament\Concerns;

use Filament\Forms\Components\Select;
use Filament\Tables\Filters\SelectFilter;

trait InteractsWithExcelColumnFilters
{
    /**
     * Lazily fetches distinct dropdown options for an Excel column header filter on demand,
     * keeping large option lists completely out of `$tableColumns` Livewire snapshots and initial HTML.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function loadExcelFilterOptions(string $filterName): array
    {
        $filter = $this->getTable()->getFilter($filterName);
        if (! $filter instanceof SelectFilter) {
            return [];
        }

        $rawOptions = [];

        if ($filter->hasRelationship()) {
            $formField = $filter->getFormField();
            if ($formField instanceof Select) {
                $rawOptions = $formField->getOptions();
            }
        } else {
            $rawOptions = $filter->getOptions();
        }

        $items = [];
        foreach ($rawOptions as $val => $label) {
            if (is_array($label)) {
                foreach ($label as $subVal => $subLabel) {
                    $items[] = [
                        'value' => (string) $subVal,
                        'label' => (string) $subLabel,
                    ];
                }
            } else {
                $items[] = [
                    'value' => (string) $val,
                    'label' => (string) $label,
                ];
            }
        }

        return $items;
    }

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
