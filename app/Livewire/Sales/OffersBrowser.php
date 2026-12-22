<?php

namespace App\Livewire\Sales;

use App\Models\PriceEntry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use Livewire\Component;

class OffersBrowser extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'type', except: '')]
    public string $selectedType = '';

    #[Url(as: 'brand', except: '')]
    public string $selectedBrand = '';

    public function selectType(string $type): void
    {
        $this->selectedType = $this->selectedType === $type ? '' : $type;
    }

    public function selectBrand(string $brandId): void
    {
        $this->selectedBrand = $this->selectedBrand === $brandId ? '' : $brandId;
    }

    public function clearSearch(): void
    {
        $this->search = '';
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->selectedType = '';
        $this->selectedBrand = '';
    }

    /**
     * Highlights matched search tokens inside plain text safely (XSS-proof: escapes HTML first).
     */
    public function highlight(string $text): HtmlString
    {
        $escaped = e($text);
        $rawTokens = $this->rawSearchTokens();

        if ($escaped === '' || empty($rawTokens)) {
            return new HtmlString($escaped);
        }

        // Build a regex covering exact raw tokens plus Arabic Alef/Teh-Marbuta/Alef-Maksura variants
        $patterns = [];
        foreach ($rawTokens as $token) {
            if (mb_strlen($token) < 2 && ! ctype_digit($token)) {
                continue;
            }
            $patterns[] = $this->buildHighlightPattern($token);
        }

        if (empty($patterns)) {
            return new HtmlString($escaped);
        }

        $regex = '/(' . implode('|', $patterns) . ')/iu';
        $highlighted = preg_replace(
            $regex,
            '<mark class="bg-amber-200/80 text-gray-900 rounded px-0.5 font-semibold">$1</mark>',
            $escaped,
        );

        return new HtmlString($highlighted ?? $escaped);
    }

    public function render(): View
    {
        $allOfferCards = $this->loadScopedActiveOfferCards();
        $totalCount = $allOfferCards->count();

        // Build dynamic quick-filter pills (Cashback / Installments + raw Fixed / Percentage)
        $typePills = collect();

        $cashbackCount = $allOfferCards->filter(fn (array $c): bool => in_array('cashback', $c['categories'], true))->count();
        if ($cashbackCount > 0) {
            $typePills->push([
                'key'   => 'cashback',
                'label' => __('sales.offers.type_cashback'),
                'count' => $cashbackCount,
            ]);
        }

        $installmentsCount = $allOfferCards->filter(fn (array $c): bool => in_array('installments', $c['categories'], true))->count();
        if ($installmentsCount > 0) {
            $typePills->push([
                'key'   => 'installments',
                'label' => __('sales.offers.type_installments'),
                'count' => $installmentsCount,
            ]);
        }

        foreach (['fixed', 'percentage'] as $rawType) {
            $count = $allOfferCards->where('offer_type', $rawType)->count();
            if ($count > 0) {
                $typePills->push([
                    'key'   => $rawType,
                    'label' => $this->offerTypeLabel($rawType),
                    'count' => $count,
                ]);
            }
        }

        $availableTypes = $typePills->values();

        $availableBrands = $allOfferCards
            ->filter(fn (array $card): bool => $card['brand_id'] !== null)
            ->groupBy('brand_id')
            ->map(fn (Collection $group): array => [
                'id'    => (string) $group->first()['brand_id'],
                'name'  => $group->first()['brand_name'],
                'count' => $group->count(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $tokens = $this->normalizedSearchTokens();

        $filteredCards = $allOfferCards->filter(function (array $card) use ($tokens): bool {
            if ($this->selectedType !== '') {
                $matchesType = $card['offer_type'] === $this->selectedType
                    || in_array($this->selectedType, $card['categories'], true);

                if (! $matchesType) {
                    return false;
                }
            }

            if ($this->selectedBrand !== '' && (string) ($card['brand_id'] ?? '') !== $this->selectedBrand) {
                return false;
            }

            if (! empty($tokens)) {
                foreach ($tokens as $token) {
                    if (! str_contains($card['haystack'], $token)) {
                        return false;
                    }
                }
            }

            return true;
        })->values();

        $hasActiveFilters = trim($this->search) !== ''
            || $this->selectedType !== ''
            || $this->selectedBrand !== '';

        return view('livewire.sales.offers-browser', [
            'offers'           => $filteredCards,
            'totalCount'       => $totalCount,
            'shownCount'       => $filteredCards->count(),
            'availableTypes'   => $availableTypes,
            'availableBrands'  => $availableBrands,
            'hasActiveFilters' => $hasActiveFilters,
        ]);
    }

    /**
     * Fetches all active offers strictly within visible hold statuses & authorized brand scope
     * in ONE eager-loaded query (zero N+1, never leaking Wishing List prices).
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function loadScopedActiveOfferCards(): Collection
    {
        $query = PriceEntry::query()
            ->whereNotNull('offers')
            ->where('offers', '!=', '[]')
            ->whereIn('hold_status', ['NO', 'Wishing List'])
            ->with(['car', 'brand'])
            ->orderByDesc('updated_at');

        $scopedBrandIds = $this->resolveAuthorizedBrandIds();
        if ($scopedBrandIds !== null) {
            if (empty($scopedBrandIds)) {
                return collect();
            }
            $query->whereIn('brand_id', $scopedBrandIds);
        }

        $entries = $query->get();
        $cards = collect();

        foreach ($entries as $entry) {
            $rawOffers = is_array($entry->offers) ? $entry->offers : [];
            $activeOffers = array_values(array_filter(
                $rawOffers,
                static fn ($offer): bool => is_array($offer) && ! empty($offer['is_active']),
            ));

            if (empty($activeOffers)) {
                continue;
            }

            $isWishingList = $entry->hold_status === 'Wishing List';
            $brandId = $entry->brand_id !== null ? (int) $entry->brand_id : null;
            $brandName = $entry->brand?->name ?? __('sales.offers.unknown_brand');
            $brandLogoUrl = $entry->brand?->logo ? Storage::url($entry->brand->logo) : null;
            $modelName = trim((string) ($entry->model_name ?? $entry->car?->model_name ?? ''));
            $salesCode = trim((string) ($entry->model_sales_code ?? $entry->car?->model_sales_code ?? $entry->crm_id ?? 'N/A'));
            $year = $entry->year ? (string) $entry->year : '';

            $colors = collect(is_array($entry->available_colors) ? $entry->available_colors : [])
                ->filter(fn ($c): bool => is_array($c))
                ->map(fn (array $c): array => [
                    'name' => trim((string) ($c['color_name'] ?? '')),
                    'code' => trim((string) ($c['color_code'] ?? '#ccc')),
                ])
                ->values()
                ->all();

            $colorSearchText = implode(' ', array_filter(array_column($colors, 'name')));

            foreach ($activeOffers as $idx => $offer) {
                $offerType = strtolower(trim((string) ($offer['offer_type'] ?? 'fixed')));
                if (! in_array($offerType, ['fixed', 'percentage'], true)) {
                    $offerType = 'fixed';
                }

                $offerBasis = PriceEntry::normalizeOfferPriceBasis($offer['price_basis'] ?? $offer['base_price_type'] ?? null);
                $offerBasisLabel = $this->offerBasisLabel($offerBasis);
                $offerTitle = trim((string) ($offer['title'] ?? '')) ?: __('sales.offers.default_title');
                $offerNote = trim((string) ($offer['note'] ?? ''));
                $offerSlug = trim((string) ($offer['id'] ?? ''));

                // Never compute/expose pricing figures for Wishing List entries
                $basePrice = $isWishingList ? null : $entry->resolveOfferBasePrice($offer);
                $finalPrice = $isWishingList ? null : $entry->calculateOfferPrice($offer);
                $rawValue = (float) ($offer['value'] ?? 0);

                // Format concise delta badge (e.g. "-30,000 EGP" or "+9%")
                $deltaLabel = null;
                if (! $isWishingList && abs($rawValue) >= 0.01) {
                    $sign = $rawValue > 0 ? '+' : '−';
                    $absVal = abs($rawValue);
                    $deltaLabel = $offerType === 'percentage'
                        ? $sign . rtrim(rtrim(number_format($absVal, 2, '.', ''), '0'), '.') . '%'
                        : $sign . number_format($absVal, 0) . ' ' . __('sales.currency');
                }

                // Semantic offer category tags for quick pills
                $normalizedMeta = $this->normalizeText($offerTitle . ' ' . $offerSlug . ' ' . $offerNote);
                $categories = [];
                if (
                    str_contains($normalizedMeta, 'cashback')
                    || str_contains($normalizedMeta, 'كاش باك')
                    || str_contains($normalizedMeta, 'كاشباك')
                ) {
                    $categories[] = 'cashback';
                }
                if (
                    $offerType === 'percentage'
                    || str_contains($normalizedMeta, 'installment')
                    || str_contains($normalizedMeta, 'bank')
                    || str_contains($normalizedMeta, 'تقسيط')
                    || str_contains($normalizedMeta, 'بنك')
                    || str_contains($normalizedMeta, 'تسهيلات')
                ) {
                    $categories[] = 'installments';
                }

                // Build clean customer-ready copyable quote (omitting numeric prices for Wishing List)
                $quoteLines = [
                    trim($brandName . ($modelName !== '' ? ' ' . $modelName : '') . ($year !== '' ? ' ' . $year : '')),
                    $salesCode,
                    $offerTitle . ' (' . $offerBasisLabel . ')',
                ];
                if ($isWishingList) {
                    $quoteLines[] = __('sales.models.wishing_list');
                } else {
                    $quoteLines[] = number_format((float) $finalPrice, 0) . ' ' . __('sales.currency');
                }
                if ($offerNote !== '') {
                    $quoteLines[] = $offerNote;
                }
                $quoteText = implode("\n", array_filter($quoteLines));

                // Bilingual semantic keywords so users can search in either English or Arabic
                $typeKeywords = $offerType === 'percentage'
                    ? 'percentage percent % نسبة مئوية خصم تقسيط'
                    : 'fixed amount egp مبلغ ثابت خصم كاش باك cashback';

                $basisKeywords = match ($offerBasis) {
                    PriceEntry::OFFER_BASIS_OFFICIAL => 'official price السعر الرسمي رسمي',
                    'max_selling_price'              => 'retail 5% max selling price سعر التجزئة سعر ال 5',
                    default                          => 'execution price total retail السعر التنفيذي تنفيذي',
                };

                $statusKeywords = $isWishingList ? 'wishing list قائمة الانتظار' : 'available متاح';

                $rawHaystack = implode(' ', array_filter([
                    $offerTitle,
                    $offerSlug,
                    $offerNote,
                    $brandName,
                    $modelName,
                    $salesCode,
                    $year,
                    $colorSearchText,
                    $typeKeywords,
                    $basisKeywords,
                    $statusKeywords,
                ]));

                $cards->push([
                    'key'              => $entry->id . '_' . $idx . '_' . $offerSlug,
                    'entry_id'         => $entry->id,
                    'brand_id'         => $brandId,
                    'brand_name'       => $brandName,
                    'brand_logo_url'   => $brandLogoUrl,
                    'brand_initial'    => mb_strtoupper(mb_substr($brandName, 0, 1, 'UTF-8'), 'UTF-8'),
                    'model_name'       => $modelName,
                    'sales_code'       => $salesCode,
                    'year'             => $year,
                    'offer_title'      => $offerTitle,
                    'offer_note'       => $offerNote,
                    'offer_type'       => $offerType,
                    'offer_type_label' => $this->offerTypeLabel($offerType),
                    'categories'       => $categories,
                    'offer_basis'      => $offerBasis,
                    'offer_basis_label'=> $offerBasisLabel,
                    'is_wishing_list'  => $isWishingList,
                    'base_price'       => $basePrice,
                    'final_price'      => $finalPrice,
                    'delta_label'      => $deltaLabel,
                    'is_discount'      => $rawValue < 0,
                    'quote_text'       => $quoteText,
                    'has_conflict'     => $entry->has_conflict,
                    'conflict_summary' => $entry->has_conflict ? $entry->conflict_summary : '',
                    'colors'           => $colors,
                    'detail_url'       => $entry->sales_portal_url,
                    'haystack'         => $this->normalizeText($rawHaystack),
                ]);
            }
        }

        return $cards;
    }

    /**
     * Resolves optional brand scoping if the authenticated sales/portal user has brand restrictions.
     *
     * @return array<int, int>|null  Null means all visible brands are permitted.
     */
    protected function resolveAuthorizedBrandIds(): ?array
    {
        $user = Auth::guard('sales')->user() ?? Auth::user();
        if (! $user) {
            return [];
        }

        if (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess()) {
            return null;
        }

        if (method_exists($user, 'accessibleBrandIds')) {
            return array_values(array_unique(array_map('intval', $user->accessibleBrandIds())));
        }

        return null;
    }

    protected function offerTypeLabel(string $type): string
    {
        return $type === 'percentage'
            ? __('sales.offers.type_percentage')
            : __('sales.offers.type_fixed');
    }

    protected function offerBasisLabel(string $basis): string
    {
        return match ($basis) {
            PriceEntry::OFFER_BASIS_OFFICIAL => __('sales.offers.basis_official'),
            'max_selling_price'              => __('sales.offers.basis_max_selling'),
            default                          => __('sales.offers.basis_execution'),
        };
    }

    /**
     * @return array<int, string>
     */
    protected function rawSearchTokens(): array
    {
        $trimmed = trim($this->search);
        if ($trimmed === '') {
            return [];
        }

        $parts = preg_split('/[\s,،]+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($parts)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('trim', $parts),
            static fn (string $t): bool => $t !== '',
        )));
    }

    /**
     * @return array<int, string>
     */
    protected function normalizedSearchTokens(): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn (string $t): string => $this->normalizeText($t), $this->rawSearchTokens()),
            static fn (string $t): bool => $t !== '',
        )));
    }

    /**
     * Normalizes Arabic & English text for forgiving tokenized search:
     * - Lowercases Latin letters
     * - Converts Arabic-Indic / Persian numerals to ASCII 0-9
     * - Normalizes Alef variants (أ/إ/آ -> ا), Teh Marbuta (ة -> ه), Alef Maksura (ى -> ي)
     * - Strips Arabic diacritics (tashkeel) and tatweel
     */
    protected function normalizeText(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');

        // Convert Arabic-Indic & Persian digits to ASCII
        $text = strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        // Strip Arabic diacritics & tatweel
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text) ?? $text;

        // Normalize common Arabic orthographic variants
        $text = strtr($text, [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ة' => 'ه',
            'ى' => 'ي',
        ]);

        return trim($text);
    }

    /**
     * Builds a safe regex pattern for highlighting a token (supporting Arabic Alef/Teh/Yeh normalization).
     */
    protected function buildHighlightPattern(string $token): string
    {
        $chars = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($chars)) {
            return preg_quote($token, '/');
        }

        $out = '';
        foreach ($chars as $ch) {
            $out .= match ($ch) {
                'ا', 'أ', 'إ', 'آ' => '[اأإآ]',
                'ه', 'ة'           => '[هة]',
                'ي', 'ى'           => '[يى]',
                default            => preg_quote($ch, '/'),
            };
        }

        return $out;
    }
}
