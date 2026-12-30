<?php

namespace App\Services;

use App\Models\BulkOffer;
use App\Models\OfferTemplate;
use App\Models\PriceEntry;
use App\Models\User;
use App\Policies\PriceEntryPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PriceEntryOfferColumnsService
{
    public const FILTER_NO_CASHBACK = '__none__';

    /**
     * Per-request memoized OfferTemplate + BulkOffer catalog maps (zero per-row N+1 queries).
     *
     * @var array<string, mixed>|null
     */
    private static ?array $catalogCache = null;

    /**
     * Keywords identifying a Cashback offer (Arabic normalized + English).
     *
     * @var array<int, string>
     */
    private const CASHBACK_KEYWORDS = [
        'cashback',
        'cash back',
        'cash-back',
        'cash_back',
        'kash-bak',
        'kashbak',
        'كاش باك',
        'كاشباك',
        'كاش-باك',
        'كاش_باك',
        'استرداد نقدي',
    ];

    /**
     * Keywords identifying a Zero Interest offer (Arabic normalized + English).
     *
     * @var array<int, string>
     */
    private const ZERO_INTEREST_KEYWORDS = [
        'zero interest',
        'zero-interest',
        'zero_interest',
        '0% interest',
        'no interest',
        'interest free',
        'interest-free',
        'zero-fawayed',
        'bdon-foayd',
        'بدون فوائد',
        'بدون فائده',
        'زيرو فوائد',
        'زيرو فائده',
        'صفر فوائد',
        'صفر فائده',
        'فوائد 0',
        'فائده 0',
        '0% فوائد',
        '0% فائده',
    ];

    public static function clearMemoizedCache(): void
    {
        self::$catalogCache = null;
    }

    /**
     * Loads OfferTemplate and BulkOffer metadata once per request (2 tiny queries total).
     *
     * @return array{
     *   templates_by_id: array<int, OfferTemplate>,
     *   templates_by_slug: array<string, OfferTemplate>,
     *   bulks_by_id: array<int, BulkOffer>,
     *   bulks_by_slug: array<string, BulkOffer>
     * }
     */
    public static function catalogMetadata(): array
    {
        if (self::$catalogCache !== null) {
            return self::$catalogCache;
        }

        $templatesById = [];
        $templatesBySlug = [];
        foreach (OfferTemplate::query()->get(['id', 'name', 'slug', 'offer_type', 'price_basis', 'value', 'is_active', 'is_published_to_sales']) as $tpl) {
            $templatesById[(int) $tpl->id] = $tpl;
            $slug = mb_strtolower(trim((string) $tpl->slug));
            if ($slug !== '') {
                $templatesBySlug[$slug] = $tpl;
            }
        }

        $bulksById = [];
        $bulksBySlug = [];
        foreach (BulkOffer::query()->get(['id', 'offer_id', 'title', 'offer_type', 'price_basis', 'value', 'is_active', 'is_published_to_sales']) as $bulk) {
            $bulksById[(int) $bulk->id] = $bulk;
            $slug = mb_strtolower(trim((string) $bulk->offer_id));
            if ($slug !== '') {
                $bulksBySlug[$slug] = $bulk;
            }
        }

        return self::$catalogCache = [
            'templates_by_id'   => $templatesById,
            'templates_by_slug' => $templatesBySlug,
            'bulks_by_id'       => $bulksById,
            'bulks_by_slug'     => $bulksBySlug,
        ];
    }

    /**
     * Formats a percentage value cleanly (e.g. 5.00 -> "5%", 3.20 -> "3.2%", 7.25 -> "7.25%").
     */
    public static function formatPercent(float $value): string
    {
        $clean = rtrim(rtrim(number_format(round(abs($value), 2), 2, '.', ''), '0'), '.');

        return ($clean === '' ? '0' : $clean) . '%';
    }

    /**
     * Normalizes canonical numeric string key for filter matching (e.g. 5.00 -> "5", 3.20 -> "3.2").
     */
    public static function canonicalPercentKey(float $value): string
    {
        $clean = rtrim(rtrim(number_format(round(abs($value), 2), 2, '.', ''), '0'), '.');

        return $clean === '' ? '0' : $clean;
    }

    /**
     * Resolves the primary Cashback (%) offer on a PriceEntry (strictly `offer_type === 'percentage'`).
     * Prefers active & Sales-published cashback offers, then active draft cashback offers.
     *
     * @return array{
     *   index: int,
     *   percent: float,
     *   key: string,
     *   formatted: string,
     *   is_active: bool,
     *   is_published: bool,
     *   title: string,
     *   offer: array<string, mixed>
     * }|null
     */
    public static function resolveCashbackOffer(PriceEntry $entry, bool $includeInactive = false): ?array
    {
        $offers = is_array($entry->offers) ? $entry->offers : [];
        if (empty($offers)) {
            return null;
        }

        $catalog = self::catalogMetadata();
        $activePublished = null;
        $activeDraft = null;
        $inactiveFallback = null;

        foreach ($offers as $index => $offer) {
            if (! is_array($offer) || ! self::isCashbackPercentageOffer($offer, $catalog)) {
                continue;
            }

            $isActive = self::isOfferEffectivelyActive($offer, $catalog);
            $isPublished = self::isOfferEffectivelyPublished($offer, $catalog);
            $percent = round(abs((float) ($offer['value'] ?? 0)), 2);

            $resolved = [
                'index'        => (int) $index,
                'percent'      => $percent,
                'key'          => self::canonicalPercentKey($percent),
                'formatted'    => self::formatPercent($percent),
                'is_active'    => $isActive,
                'is_published' => $isPublished,
                'title'        => trim((string) ($offer['title'] ?? 'Cashback')),
                'offer'        => $offer,
            ];

            if ($isActive && $isPublished && $activePublished === null) {
                $activePublished = $resolved;
                break;
            }

            if ($isActive && ! $isPublished && $activeDraft === null) {
                $activeDraft = $resolved;
            } elseif (! $isActive && $inactiveFallback === null) {
                $inactiveFallback = $resolved;
            }
        }

        if ($activePublished !== null) {
            return $activePublished;
        }

        if ($activeDraft !== null) {
            return $activeDraft;
        }

        return $includeInactive ? $inactiveFallback : null;
    }

    /**
     * Resolves whether a PriceEntry has an active Zero Interest offer (read-only display).
     *
     * @return array{
     *   index: int,
     *   is_active: bool,
     *   is_published: bool,
     *   title: string,
     *   offer: array<string, mixed>
     * }|null
     */
    public static function resolveZeroInterestOffer(PriceEntry $entry): ?array
    {
        $offers = is_array($entry->offers) ? $entry->offers : [];
        if (empty($offers)) {
            return null;
        }

        $catalog = self::catalogMetadata();
        $activeDraft = null;

        foreach ($offers as $index => $offer) {
            if (! is_array($offer) || ! self::isZeroInterestOffer($offer, $catalog)) {
                continue;
            }

            if (! self::isOfferEffectivelyActive($offer, $catalog)) {
                continue;
            }

            $isPublished = self::isOfferEffectivelyPublished($offer, $catalog);
            $resolved = [
                'index'        => (int) $index,
                'is_active'    => true,
                'is_published' => $isPublished,
                'formatted'    => '0',
                'title'        => trim((string) ($offer['title'] ?? '0')),
                'offer'        => $offer,
            ];

            if ($isPublished) {
                return $resolved;
            }

            if ($activeDraft === null) {
                $activeDraft = $resolved;
            }
        }

        return $activeDraft;
    }

    /**
     * Atomically updates (or deactivates) a PriceEntry's Cashback percentage offer inside a DB transaction,
     * strictly enforcing role permissions, brand/STOP scoping, `0..100` percentage validation,
     * `is_active` & `is_published_to_sales` rules, and writing an `enterprise_audit` entry.
     */
    public static function updateCashbackPercentage(
        PriceEntry $entry,
        User $actor,
        ?float $percent,
        bool $isActive = true,
        ?bool $isPublishedToSales = null,
    ): PriceEntry {
        if (! PriceEntryPolicy::canUpdateDynamicOffers($actor) || ! $actor->canAccessPriceEntry($entry)) {
            throw new AuthorizationException(__('admin.price_entry.cashback_unauthorized'));
        }

        if ($percent !== null && ($percent < 0 || $percent > 100)) {
            throw ValidationException::withMessages([
                'cashback_percent' => __('admin.price_entry.cashback_range_error'),
            ]);
        }

        $roundedPercent = $percent !== null ? round($percent, 2) : null;

        return DB::transaction(function () use ($entry, $actor, $roundedPercent, $isActive, $isPublishedToSales): PriceEntry {
            /** @var PriceEntry $locked */
            $locked = PriceEntry::query()
                ->whereKey($entry->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $actor->canAccessPriceEntry($locked)) {
                throw new AuthorizationException(__('admin.price_entry.cashback_unauthorized'));
            }

            self::clearMemoizedCache();
            $catalog = self::catalogMetadata();
            $offers = is_array($locked->offers) ? array_values($locked->offers) : [];

            $existing = self::resolveCashbackOffer($locked, includeInactive: true);
            $oldPercent = $existing && $existing['is_active'] ? $existing['percent'] : null;
            $oldActive = $existing ? $existing['is_active'] : false;
            $oldPublished = $existing ? $existing['is_published'] : false;

            if ($roundedPercent === null) {
                // Clear / deactivate existing cashback percentage offer while preserving all other offers
                if ($existing !== null) {
                    $idx = $existing['index'];
                    $offers[$idx]['is_active'] = false;
                    if ($isPublishedToSales !== null) {
                        $offers[$idx]['is_published_to_sales'] = $isPublishedToSales;
                    }
                }
            } elseif ($existing !== null) {
                $idx = $existing['index'];
                $targetPublished = $isPublishedToSales !== null
                    ? $isPublishedToSales
                    : self::toStrictBoolean($offers[$idx]['is_published_to_sales'] ?? true, true);

                $offers[$idx]['offer_type']            = 'percentage';
                $offers[$idx]['value']                 = $roundedPercent;
                $offers[$idx]['is_active']             = $isActive;
                $offers[$idx]['is_published_to_sales'] = $targetPublished;

                // Keep auto-formatted percentage label in sync if title ends with an explicit `%` number
                $existingTitle = trim((string) ($offers[$idx]['title'] ?? ''));
                if ($existingTitle !== '' && preg_match('/\b\d+(?:\.\d+)?\s*%/', $existingTitle)) {
                    $offers[$idx]['title'] = preg_replace(
                        '/\b\d+(?:\.\d+)?\s*%/',
                        self::formatPercent($roundedPercent),
                        $existingTitle,
                        1
                    ) ?? $existingTitle;
                }
            } else {
                // Create a new Cashback (%) offer, inheriting defaults from an active Cashback OfferTemplate if available
                $defaultTemplate = self::findDefaultCashbackTemplate($catalog);
                $targetPublished = $isPublishedToSales !== null
                    ? $isPublishedToSales
                    : ($defaultTemplate ? (bool) $defaultTemplate->is_published_to_sales : true);

                $newOffer = [
                    'id'                    => $defaultTemplate ? (string) $defaultTemplate->slug : 'cashback',
                    'title'                 => __('admin.price_entry.cashback_default_title', ['percent' => self::formatPercent($roundedPercent)]),
                    'offer_type'            => 'percentage',
                    'price_basis'           => $defaultTemplate
                        ? PriceEntry::normalizeOfferPriceBasis($defaultTemplate->price_basis)
                        : PriceEntry::OFFER_BASIS_EXECUTION,
                    'value'                 => $roundedPercent,
                    'is_active'             => $isActive,
                    'is_published_to_sales' => $targetPublished,
                    'note'                  => null,
                ];

                if ($defaultTemplate) {
                    $newOffer['offer_template_id'] = $defaultTemplate->id;
                }

                $offers[] = $newOffer;
            }

            $normalizedOffers = count($offers) > 0
                ? $locked->normalizeOffersPayload($offers)
                : [];

            $locked->offers = $normalizedOffers;
            $locked->last_updated_by = $actor->id;
            $locked->save();

            self::clearMemoizedCache();

            $after = self::resolveCashbackOffer($locked, includeInactive: true);
            $newPercent = ($after && $after['is_active']) ? $after['percent'] : null;

            activity('enterprise_audit')
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('cashback_percentage_updated')
                ->withProperties([
                    'model_sales_code'       => $locked->model_sales_code,
                    'crm_id'                 => $locked->crm_id,
                    'old_cashback_percent'   => $oldPercent,
                    'new_cashback_percent'   => $newPercent,
                    'old_is_active'          => $oldActive,
                    'new_is_active'          => $isActive && $roundedPercent !== null,
                    'old_is_published_sales' => $oldPublished,
                    'new_is_published_sales' => $after ? $after['is_published'] : false,
                ])
                ->log('cashback_percentage_updated');

            return $locked->fresh();
        });
    }

    /**
     * Lazily computes scoped distinct Cashback % filter options (called only when the column filter opens).
     *
     * @return array<string, string>
     */
    public static function getCashbackFilterOptions(Builder $scopedQuery): array
    {
        self::clearMemoizedCache();
        $entries = (clone $scopedQuery)
            ->reorder()
            ->select(['price_entries.id', 'price_entries.offers'])
            ->get();

        $percents = [];
        $hasNone = false;

        foreach ($entries as $entry) {
            $cashback = self::resolveCashbackOffer($entry);
            if ($cashback === null) {
                $hasNone = true;
                continue;
            }
            $percents[$cashback['key']] = $cashback['percent'];
        }

        asort($percents, SORT_NUMERIC);

        $options = [];
        foreach ($percents as $key => $val) {
            $options[(string) $key] = self::formatPercent((float) $val);
        }

        if ($hasNone) {
            $options[self::FILTER_NO_CASHBACK] = __('admin.price_entry.cashback_none_option');
        }

        return $options;
    }

    /**
     * Filters a scoped PriceEntry query by selected Cashback % canonical keys (or `__none__`).
     *
     * @param  array<int, string>  $selectedKeys
     */
    public static function applyCashbackFilter(Builder $query, array $selectedKeys): Builder
    {
        $selectedKeys = array_values(array_filter(
            array_map(static fn ($v): string => trim((string) $v), $selectedKeys),
            static fn (string $v): bool => $v !== '',
        ));

        if (empty($selectedKeys)) {
            return $query;
        }

        self::clearMemoizedCache();
        $entries = (clone $query)
            ->reorder()
            ->select(['price_entries.id', 'price_entries.offers'])
            ->get();

        $matchingIds = [];
        foreach ($entries as $entry) {
            $cashback = self::resolveCashbackOffer($entry);
            $key = $cashback ? $cashback['key'] : self::FILTER_NO_CASHBACK;
            if (in_array($key, $selectedKeys, true)) {
                $matchingIds[] = $entry->id;
            }
        }

        return empty($matchingIds)
            ? $query->whereRaw('0 = 1')
            : $query->whereIn('price_entries.id', $matchingIds);
    }

    /**
     * Filters a scoped PriceEntry query by whether an active Zero Interest offer exists.
     */
    public static function applyZeroInterestFilter(Builder $query, bool $hasZeroInterest): Builder
    {
        self::clearMemoizedCache();
        $entries = (clone $query)
            ->reorder()
            ->select(['price_entries.id', 'price_entries.offers'])
            ->get();

        $matchingIds = [];
        foreach ($entries as $entry) {
            $exists = self::resolveZeroInterestOffer($entry) !== null;
            if ($exists === $hasZeroInterest) {
                $matchingIds[] = $entry->id;
            }
        }

        return empty($matchingIds)
            ? $query->whereRaw('0 = 1')
            : $query->whereIn('price_entries.id', $matchingIds);
    }

    /**
     * @param  array<string, mixed>  $offer
     * @param  array<string, mixed>  $catalog
     */
    public static function isCashbackPercentageOffer(array $offer, array $catalog): bool
    {
        $offerType = strtolower(trim((string) ($offer['offer_type'] ?? '')));
        if ($offerType !== 'percentage') {
            return false;
        }

        $haystack = self::buildOfferHaystack($offer, $catalog);

        foreach (self::CASHBACK_KEYWORDS as $keyword) {
            if (str_contains($haystack, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @param  array<string, mixed>  $catalog
     */
    public static function isZeroInterestOffer(array $offer, array $catalog): bool
    {
        $haystack = self::buildOfferHaystack($offer, $catalog);

        foreach (self::ZERO_INTEREST_KEYWORDS as $keyword) {
            if (str_contains($haystack, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @param  array<string, mixed>  $catalog
     */
    private static function isOfferEffectivelyActive(array $offer, array $catalog): bool
    {
        if (array_key_exists('is_active', $offer) && ! self::toStrictBoolean($offer['is_active'], false)) {
            return false;
        }

        [$template, $bulk] = self::resolveLinkedSources($offer, $catalog);

        if ($template !== null && ! $template->is_active) {
            return false;
        }

        if ($bulk !== null && ! $bulk->is_active) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @param  array<string, mixed>  $catalog
     */
    private static function isOfferEffectivelyPublished(array $offer, array $catalog): bool
    {
        if (array_key_exists('is_published_to_sales', $offer) && ! self::toStrictBoolean($offer['is_published_to_sales'], false)) {
            return false;
        }

        [$template, $bulk] = self::resolveLinkedSources($offer, $catalog);

        if ($template !== null && ! $template->is_published_to_sales) {
            return false;
        }

        if ($bulk !== null && ! $bulk->is_published_to_sales) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @param  array<string, mixed>  $catalog
     * @return array{0: ?OfferTemplate, 1: ?BulkOffer}
     */
    private static function resolveLinkedSources(array $offer, array $catalog): array
    {
        $slug = mb_strtolower(trim((string) ($offer['id'] ?? '')));

        $template = null;
        if (filled($offer['offer_template_id'] ?? null)) {
            $template = $catalog['templates_by_id'][(int) $offer['offer_template_id']] ?? null;
        }
        if ($template === null && $slug !== '') {
            $template = $catalog['templates_by_slug'][$slug] ?? null;
        }

        $bulk = null;
        if (filled($offer['bulk_offer_id'] ?? null)) {
            $bulk = $catalog['bulks_by_id'][(int) $offer['bulk_offer_id']] ?? null;
        }
        if ($bulk === null && $slug !== '') {
            $bulk = $catalog['bulks_by_slug'][$slug] ?? null;
        }

        return [$template, $bulk];
    }

    /**
     * @param  array<string, mixed>  $offer
     * @param  array<string, mixed>  $catalog
     */
    private static function buildOfferHaystack(array $offer, array $catalog): string
    {
        [$template, $bulk] = self::resolveLinkedSources($offer, $catalog);

        $parts = [
            (string) ($offer['id'] ?? ''),
            (string) ($offer['title'] ?? ''),
            (string) ($offer['note'] ?? ''),
            $template ? ($template->name . ' ' . $template->slug) : '',
            $bulk ? ($bulk->title . ' ' . $bulk->offer_id) : '',
        ];

        return self::normalizeKeywordText(implode(' ', $parts));
    }

    /**
     * @param  array<string, mixed>  $catalog
     */
    private static function findDefaultCashbackTemplate(array $catalog): ?OfferTemplate
    {
        foreach ($catalog['templates_by_id'] as $template) {
            if (! $template->is_active || strtolower((string) $template->offer_type) !== 'percentage') {
                continue;
            }

            $text = self::normalizeKeywordText($template->name . ' ' . $template->slug);
            foreach (self::CASHBACK_KEYWORDS as $kw) {
                if (str_contains($text, $kw)) {
                    return $template;
                }
            }
        }

        return null;
    }

    private static function normalizeKeywordText(string $text): string
    {
        $normalized = mb_strtolower(trim($text));
        $normalized = str_replace(['أ', 'إ', 'آ'], 'ا', $normalized);
        $normalized = str_replace('ة', 'ه', $normalized);
        $normalized = str_replace('ى', 'ي', $normalized);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        return $normalized;
    }

    private static function toStrictBoolean(mixed $value, bool $default = true): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed ?? $default;
    }
}
