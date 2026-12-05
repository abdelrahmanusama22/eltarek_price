<?php

namespace App\Exports;

use App\Models\PriceEntry;
use App\Support\SpreadsheetSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class DynamicPriceListExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithEvents
{
    protected ?Builder $baseQuery;
    protected array $uniqueOffers;
    protected int $currentRow = 3; // Data starts at row 3 (after 2 heading rows)
    protected array $cellsToHighlight = [];

    protected function buildBaseQuery(): Builder
    {
        if ($this->baseQuery !== null) {
            return (clone $this->baseQuery)->with(['brand', 'car']);
        }

        $query = PriceEntry::query()->with(['brand', 'car']);

        $user = auth()->user();
        if ($user && ! $user->hasRole('super_admin')) {
            if (! (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())) {
                $assignedBrandIds = $user->brands->pluck('id')->all();
                if (! empty($assignedBrandIds)) {
                    $query->whereIn('brand_id', $assignedBrandIds);
                } else {
                    $query->whereRaw('0 = 1');
                }
            }

            $query->where('hold_status', '!=', 'STOP');
        }

        return $query
            ->orderBy('brand_id')
            ->orderBy('model_name')
            ->orderBy('model_sales_code');
    }

    public function __construct(?Builder $query = null)
    {
        $this->baseQuery = $query;

        // Extract all unique active offer titles across all exported price entries
        // (including conflicted and car-less rows).
        $this->uniqueOffers = $this->buildBaseQuery()
            ->whereNotNull('offers')
            ->get()
            ->flatMap(function ($entry) {
                return collect($entry->offers)
                    ->filter(fn ($offer): bool => is_array($offer) && (isset($offer['is_active']) ? (bool) $offer['is_active'] : true))
                    ->pluck('title');
            })
            ->filter()
            ->unique()
            ->values()
            ->toArray();
    }

    public function query()
    {
        // Includes all Price List rows (conflicted, synced, and car-less)
        return $this->buildBaseQuery();
    }

    public function headings(): array
    {
        $mainHeaders = array_merge([
            'Brand Name',
            'Model',
            'Sales Code',
            'السعر الرسمي',
            'السعر + 5%',
            '3M',
            'Conflict Status',
        ], SpreadsheetSanitizer::sanitizeRow($this->uniqueOffers));

        return [
            ['Export Date: ' . now()->format('d-m-Y') . ' (All Price List Records — Conflicts Highlighted)'],
            $mainHeaders
        ];
    }

    public function map($row): array
    {
        $conflicts = $row->getConflictsWithCar($row->car);

        // Track cells to highlight based on conflicts without excluding the row
        if (isset($conflicts['brand_id'])) {
            $this->cellsToHighlight[] = 'A' . $this->currentRow;
        }
        if (isset($conflicts['model_name'])) {
            $this->cellsToHighlight[] = 'B' . $this->currentRow;
        }
        if (isset($conflicts['model_sales_code'])) {
            $this->cellsToHighlight[] = 'C' . $this->currentRow;
        }
        if (isset($conflicts['official_price'])) {
            $this->cellsToHighlight[] = 'D' . $this->currentRow;
        }
        if (! empty($conflicts)) {
            $this->cellsToHighlight[] = 'G' . $this->currentRow;
        }

        $conflictStatus = ! empty($conflicts)
            ? 'Conflict: ' . $row->conflict_summary
            : 'OK';

        $mapped = [
            $row->brand?->name ?? 'N/A',
            $row->model_name ?? $row->car?->model_name ?? 'N/A',
            $row->model_sales_code ?? $row->car?->model_sales_code ?? 'N/A',
            $row->official_price,
            $row->max_selling_price,
            $row->protection_3m_price,
            $conflictStatus,
        ];

        $rowOffers = collect($row->offers ?? []);

        foreach ($this->uniqueOffers as $offerTitle) {
            // Find the offer with matching title and check if active
            $offer = $rowOffers->first(function ($o) use ($offerTitle) {
                return isset($o['title']) && $o['title'] === $offerTitle && (isset($o['is_active']) ? $o['is_active'] : true);
            });

            if ($offer) {
                $final = $row->calculateOfferPrice($offer);
                $mapped[] = number_format($final, 2, '.', '');
            } else {
                $mapped[] = 'غير متاح';
            }
        }

        $this->currentRow++;

        return SpreadsheetSanitizer::sanitizeRow($mapped);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                
                // Style headings
                $sheet->getStyle('A2:' . $sheet->getHighestColumn() . '2')->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'E2EFDA']
                    ]
                ]);

                // Highlight conflicting cells
                foreach ($this->cellsToHighlight as $cell) {
                    $sheet->getStyle($cell)->applyFromArray([
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'FFFF00'] // Warning Yellow
                        ]
                    ]);
                }
            },
        ];
    }
}
