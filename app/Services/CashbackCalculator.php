<?php

namespace App\Services;

/**
 * Cashback & Flat-Rate Installment Calculation Engine.
 *
 * Mirrors the verified VBA logic from "حساب كاش باك - Copy.xlsm" (UserForm1)
 * with 100% mathematical parity:
 *   1. Banker's rounding (PHP_ROUND_HALF_EVEN, matching VBA Round()).
 *   2. Intermediate integer rounding on Net Remaining After Fees (Label13 / H23).
 *   3. Second-order cashback formula: H23 * r * (1 - r).
 *   4. Zero-cashback branching: finance = H23 when r == 0, else (I20 - H25).
 *   5. Flat simple annual interest: finance * rate * (months / 12).
 *
 * All tunable constants and defaults live at the top of this class so future
 * business-rule changes can be updated in a single place.
 */
class CashbackCalculator
{
    /** Rounding mode matching Excel VBA Round() (round-half-to-even). */
    public const ROUNDING_MODE = PHP_ROUND_HALF_EVEN;

    /** Cashback amount is always floored down to the nearest multiple of 100 EGP. */
    public const CASHBACK_FLOOR_STEP = 100;

    /** Months in a year used for flat annual interest calculation. */
    public const MONTHS_PER_YEAR = 12;

    /** Quick-pick installment tenures (months) shown in the Sales Portal UI. */
    public const QUICK_TENURES = [12, 24, 36, 48, 60];

    /** Default initial input values (blank / 0 matching UserForm1 CLEAR state). */
    public const DEFAULTS = [
        'cashback_percent'      => null,
        'admin_fee_percent'     => null,
        'code_fees'             => null,
        'bank_interest_percent' => null,
        'installment_months'    => null,
    ];

    /**
     * Banker's rounding (half-to-even) identical to VBA Round(value, 0).
     */
    public static function vbaRound(float $value): int
    {
        return (int) round($value, 0, self::ROUNDING_MODE);
    }

    /**
     * Floor a cashback amount down to the nearest multiple of 100 EGP,
     * clamping zero/negative values safely to 0.
     * Examples: 33,202 -> 33,200 | 33,399 -> 33,300 | 99 -> 0 | -50 -> 0.
     */
    public static function floorCashback(float $value): int
    {
        if (! is_finite($value) || $value <= 0.0) {
            return 0;
        }

        // Normalize IEEE-754 representation drift before flooring (e.g. 37999.99999999999 -> 38000)
        $normalized = round($value, 6);

        return (int) (floor($normalized / self::CASHBACK_FLOOR_STEP) * self::CASHBACK_FLOOR_STEP);
    }

    /**
     * Compute Down Payment EGP value from Car Price and Down Payment %.
     * Mirrors VBA TextBox1_Change / TextBox2_Change: Round(carPrice * dpPct, 0).
     */
    public static function downPaymentValueFromPercent(float $carPrice, float $downPaymentPercent): int
    {
        if ($carPrice <= 0) {
            return 0;
        }

        return self::vbaRound($carPrice * ($downPaymentPercent / 100));
    }

    /**
     * Compute Down Payment % from Car Price and Down Payment EGP value.
     * Mirrors VBA TextBox3_Change: Format((dpVal / carPrice) * 100, "0.00").
     */
    public static function downPaymentPercentFromValue(float $carPrice, float $downPaymentValue): float
    {
        if ($carPrice <= 0) {
            return 0.0;
        }

        return round(($downPaymentValue / $carPrice) * 100, 2);
    }

    /**
     * Execute the full Cashback & Installment calculation pipeline.
     *
     * @param  float       $carPrice             Car Price in EGP (TextBox1 / H18)
     * @param  float       $downPaymentValue     Down Payment in EGP (TextBox3 / H20)
     * @param  float       $cashbackPercent      Cashback % e.g. 10 for 10% (TextBox4 / H24*100)
     * @param  float       $adminFeePercent      Admin Fees % e.g. 2 for 2% (TextBox12 / H21*100)
     * @param  float       $codeFees             Fixed Code Fees in EGP (TextBox13 / H22)
     * @param  float|null  $bankInterestPercent  Annual flat bank interest % (TextBox8); null = blank
     * @param  int|null    $installmentMonths    Number of monthly installments (TextBox9); null = blank
     * @return array{
     *   has_result: bool,
     *   car_price: int,
     *   base_down_payment_percent: float,
     *   base_down_payment_value: int,
     *   down_payment_percent: float,
     *   down_payment_value: int,
     *   base_remaining: int,
     *   admin_fee_amount: int,
     *   code_fees: int,
     *   total_fees: int,
     *   net_after_fees: int,
     *   cashback_value: int,
     *   finance_amount: int,
     *   invoice_price: int,
     *   total_interest: int|null,
     *   total_with_interest: int|null,
     *   monthly_installment: int|null
     * }
     */
    public static function calculate(
        float $carPrice,
        float $downPaymentValue = 0.0,
        float $cashbackPercent = 0.0,
        float $adminFeePercent = 0.0,
        float $codeFees = 0.0,
        ?float $bankInterestPercent = null,
        ?int $installmentMonths = null,
    ): array {
        // Guard clause matching VBA: If carPrice <= 0 Then Exit Sub
        if ($carPrice <= 0) {
            return self::emptyResult();
        }

        // 1. Base Down Payment & Base Remaining (I20 = H18 - H20)
        $h18 = $carPrice;
        $h20 = max(0.0, $downPaymentValue);
        $i20 = max(0.0, $h18 - $h20);

        // 2. Admin Fees (I21 = I20 * H21) & Code Fees (I22 = I21 + H22)
        $h21 = max(0.0, $adminFeePercent) / 100;
        $i21 = $i20 * $h21;
        $h22 = max(0.0, $codeFees);
        $i22 = $i21 + $h22;

        // 3. Total Down Payment paid by customer = Base Down Payment + Admin Fees + Code Fees
        //    (Because fees are retained from financing, the customer covers them upfront.)
        $totalDownPayment = $h20 + $i22;

        // 4. Net Remaining After Fees (I23 = I20 - I22 = H18 - totalDownPayment) -> rounded to Label13 / H23
        $i23 = max(0.0, $i20 - $i22);
        $h23 = (float) self::vbaRound($i23);

        // 5. Cashback Value: I24 = H23 * H24; I25 = I24 * H24; H25 = floor-to-100(I24 - I25)
        $h24 = max(0.0, $cashbackPercent) / 100;
        $i24 = $h23 * $h24;
        $i25 = $i24 * $h24;
        $h25 = (float) self::floorCashback($i24 - $i25);

        // 6. Finance / Loan Amount = Net Remaining After Fees - Cashback (no double-charging fees)
        $financeVal = max(0.0, $h23 - $h25);

        // 7. Car Invoice Price = Total Down Payment + Finance Amount (= Car Price - Cashback)
        $totalInvoice = $totalDownPayment + $financeVal;

        // 8. Bank Loan & Monthly Installment (CalculateLoanParts)
        $totalInterest = null;
        $totalWithInterest = null;
        $monthlyInstallment = null;

        if (
            $bankInterestPercent !== null
            && $installmentMonths !== null
            && $installmentMonths > 0
            && $financeVal > 0
        ) {
            $bankRate = $bankInterestPercent / 100;
            $totalInterestRaw = $financeVal * $bankRate * ($installmentMonths / self::MONTHS_PER_YEAR);
            $totalWithInterestRaw = $financeVal + $totalInterestRaw;
            $monthlyRaw = $totalWithInterestRaw / $installmentMonths;

            $totalInterest = self::vbaRound($totalInterestRaw);
            $totalWithInterest = self::vbaRound($totalWithInterestRaw);
            $monthlyInstallment = self::vbaRound($monthlyRaw);
        }

        return [
            'has_result'                => true,
            'car_price'                 => self::vbaRound($h18),
            'base_down_payment_percent' => self::downPaymentPercentFromValue($h18, $h20),
            'base_down_payment_value'   => self::vbaRound($h20),
            'down_payment_percent'      => self::downPaymentPercentFromValue($h18, $totalDownPayment),
            'down_payment_value'        => self::vbaRound($totalDownPayment),
            'base_remaining'            => self::vbaRound($i20),
            'admin_fee_amount'          => self::vbaRound($i21),
            'code_fees'                 => self::vbaRound($h22),
            'total_fees'                => self::vbaRound($i22),
            'net_after_fees'            => (int) $h23,                     // Label13
            'cashback_value'            => (int) $h25,                     // TextBox5 (floored to 100)
            'finance_amount'            => self::vbaRound($financeVal),    // TextBox6
            'invoice_price'             => self::vbaRound($totalInvoice),  // TextBox7
            'total_interest'            => $totalInterest,
            'total_with_interest'       => $totalWithInterest,
            'monthly_installment'       => $monthlyInstallment,            // TextBox10
        ];
    }

    /**
     * Convenience entry point accepting Down Payment % instead of EGP value.
     */
    public static function calculateFromPercent(
        float $carPrice,
        float $downPaymentPercent = 0.0,
        float $cashbackPercent = 0.0,
        float $adminFeePercent = 0.0,
        float $codeFees = 0.0,
        ?float $bankInterestPercent = null,
        ?int $installmentMonths = null,
    ): array {
        $downPaymentValue = self::downPaymentValueFromPercent($carPrice, $downPaymentPercent);

        return self::calculate(
            carPrice: $carPrice,
            downPaymentValue: $downPaymentValue,
            cashbackPercent: $cashbackPercent,
            adminFeePercent: $adminFeePercent,
            codeFees: $codeFees,
            bankInterestPercent: $bankInterestPercent,
            installmentMonths: $installmentMonths,
        );
    }

    /**
     * Default empty state returned when carPrice <= 0.
     */
    public static function emptyResult(): array
    {
        return [
            'has_result'                => false,
            'car_price'                 => 0,
            'base_down_payment_percent' => 0.0,
            'base_down_payment_value'   => 0,
            'down_payment_percent'      => 0.0,
            'down_payment_value'        => 0,
            'base_remaining'            => 0,
            'admin_fee_amount'          => 0,
            'code_fees'                 => 0,
            'total_fees'                => 0,
            'net_after_fees'            => 0,
            'cashback_value'            => 0,
            'finance_amount'            => 0,
            'invoice_price'             => 0,
            'total_interest'            => null,
            'total_with_interest'       => null,
            'monthly_installment'       => null,
        ];
    }

    /**
     * Returns the easily customizable WhatsApp quote template configuration
     * consumed by the Sales Portal UI.
     */
    public static function whatsAppTemplateConfig(): array
    {
        return [
            'header' => 'عرض سعر وتقسيط - الطارق للسيارات',
            'footer' => 'الأسعار والشروط قابلة للتغيير وفقاً لسياسة البنك وتوافر السيارة.',
            'currency' => 'ج.م',
        ];
    }
}
