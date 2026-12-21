<?php

namespace App\Exports;

use App\Models\Brand;
use App\Support\SpreadsheetSanitizer;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PriceEntryBackupExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    /**
     * @var Collection<int, array<string, mixed>>
     */
    protected Collection $rows;

    /**
     * @var array<int, string>
     */
    protected array $brandNames = [];

    /**
     * @param  array<int, array<string, mixed>>  $snapshotRows
     */
    public function __construct(array $snapshotRows, bool $includeStop = true)
    {
        $filtered = collect($snapshotRows)
            ->filter(fn ($row): bool => is_array($row))
            ->when(! $includeStop, fn (Collection $c): Collection => $c->filter(
                fn (array $row): bool => (($row['hold_status'] ?? 'NO') !== 'STOP')
            ))
            ->values();

        $this->rows = $filtered;

        $brandIds = $filtered
            ->pluck('brand_id')
            ->filter(fn ($id): bool => filled($id))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (! empty($brandIds)) {
            $this->brandNames = Brand::query()
                ->whereIn('id', $brandIds)
                ->pluck('name', 'id')
                ->all();
        }
    }

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'ID',
            'CRM ID',
            'Brand',
            'Model Name',
            'Sales Code',
            'Year',
            'Official Price (EGP)',
            'Execution Price (EGP)',
            'Pricing Strategy',
            'Retail Price "5%" (EGP)',
            '3M Protection (EGP)',
            'Manual Override',
            'Hold Status',
            'Dynamic Offers',
            'Available Colors',
            'Warranty',
            'Additional Info',
            'Updated At',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, mixed>
     */
    public function map($row): array
    {
        $brandId = isset($row['brand_id']) ? (int) $row['brand_id'] : 0;

        return SpreadsheetSanitizer::sanitizeRow([
            $row['id'] ?? null,
            $row['crm_id'] ?? '',
            $this->brandNames[$brandId] ?? ($brandId > 0 ? '#' . $brandId : ''),
            $row['model_name'] ?? '',
            $row['model_sales_code'] ?? '',
            $row['year'] ?? '',
            isset($row['official_price']) ? (float) $row['official_price'] : 0.0,
            isset($row['execution_price']) ? (float) $row['execution_price'] : 0.0,
            $row['pricing_strategy'] ?? 'standard',
            isset($row['max_selling_price']) ? (float) $row['max_selling_price'] : 0.0,
            isset($row['protection_3m_price']) ? (float) $row['protection_3m_price'] : 0.0,
            ! empty($row['is_manual_override']) ? 'Yes' : 'No',
            $row['hold_status'] ?? 'NO',
            $this->serializeOffers($row['offers'] ?? null),
            $this->serializeColors($row['available_colors'] ?? null),
            $row['warranty_info'] ?? '',
            $row['additional_info'] ?? '',
            $row['updated_at'] ?? '',
        ]);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }

    protected function serializeOffers(mixed $offers): string
    {
        if (! is_array($offers) || empty($offers)) {
            return '';
        }

        $parts = [];
        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }
            $title = trim((string) ($offer['title'] ?? $offer['id'] ?? 'Offer'));
            $status = ($offer['is_active'] ?? true) ? 'Active' : 'Inactive';
            $type = (string) ($offer['offer_type'] ?? 'fixed');
            $val = $offer['value'] ?? 0;
            $valText = $type === 'percentage' ? "{$val}%" : number_format((float) $val, 2) . ' EGP';
            $parts[] = "{$title} [{$status}: {$valText}]";
        }

        return implode(' | ', $parts);
    }

    protected function serializeColors(mixed $colors): string
    {
        if (! is_array($colors) || empty($colors)) {
            return '';
        }

        $parts = [];
        foreach ($colors as $color) {
            if (! is_array($color)) {
                continue;
            }
            $name = trim((string) ($color['color_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $details = [];
            if (! empty($color['interior_color'])) {
                $details[] = 'Interior: ' . trim((string) $color['interior_color']);
            }
            if (isset($color['stock_count']) && $color['stock_count'] !== '' && $color['stock_count'] !== null) {
                $details[] = 'Stock: ' . trim((string) $color['stock_count']);
            }
            if (! empty($color['additional_price'])) {
                $details[] = 'Adj: ' . trim((string) $color['additional_price']);
            }

            $parts[] = empty($details) ? $name : $name . ' (' . implode(', ', $details) . ')';
        }

        return implode(' | ', $parts);
    }
}
