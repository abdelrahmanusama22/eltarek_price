<?php

namespace Tests\Unit;

use App\Services\CashbackCalculator;
use PHPUnit\Framework\TestCase;

class CashbackCalculatorTest extends TestCase
{
    public function test_case_a_standard_cashback_with_fees_and_loan(): void
    {
        $result = CashbackCalculator::calculateFromPercent(
            carPrice: 1_500_000,
            downPaymentPercent: 30,
            cashbackPercent: 10,
            adminFeePercent: 2,
            codeFees: 5_000,
            bankInterestPercent: 16,
            installmentMonths: 60,
        );

        $this->assertTrue($result['has_result']);
        $this->assertSame(450_000, $result['base_down_payment_value']);
        $this->assertSame(30.0, $result['base_down_payment_percent']);
        $this->assertSame(1_050_000, $result['base_remaining']);
        $this->assertSame(21_000, $result['admin_fee_amount']);
        $this->assertSame(26_000, $result['total_fees']);
        // Admin Fees (21,000) + Code Fees (5,000) added to Down Payment (450,000 + 26,000 = 476,000)
        $this->assertSame(476_000, $result['down_payment_value']);
        $this->assertSame(31.73, $result['down_payment_percent']);
        $this->assertSame(1_024_000, $result['net_after_fees']);      // Label13
        // Raw cashback = 92,160 -> floored down to nearest 100 = 92,100
        $this->assertSame(92_100, $result['cashback_value']);         // TextBox5
        // Finance = net_after_fees (1,024,000) - cashback (92,100) = 931,900
        $this->assertSame(931_900, $result['finance_amount']);        // TextBox6
        // Invoice = total down payment (476,000) + finance (931,900) = 1,407,900 (= car_price - cashback)
        $this->assertSame(1_407_900, $result['invoice_price']);       // TextBox7
        $this->assertSame(745_520, $result['total_interest']);
        $this->assertSame(27_957, $result['monthly_installment']);    // TextBox10
    }

    public function test_case_b_cashback_without_fees(): void
    {
        $result = CashbackCalculator::calculateFromPercent(
            carPrice: 1_000_000,
            downPaymentPercent: 20,
            cashbackPercent: 5,
            adminFeePercent: 0,
            codeFees: 0,
            bankInterestPercent: 14.5,
            installmentMonths: 36,
        );

        $this->assertSame(200_000, $result['down_payment_value']);
        $this->assertSame(800_000, $result['net_after_fees']);        // Label13
        $this->assertSame(38_000, $result['cashback_value']);         // TextBox5
        $this->assertSame(762_000, $result['finance_amount']);        // TextBox6
        $this->assertSame(962_000, $result['invoice_price']);         // TextBox7
        $this->assertSame(30_374, $result['monthly_installment']);    // TextBox10
    }

    public function test_case_c_zero_cashback_branch_deducts_fees_from_finance(): void
    {
        $result = CashbackCalculator::calculateFromPercent(
            carPrice: 1_500_000,
            downPaymentPercent: 30,
            cashbackPercent: 0,
            adminFeePercent: 2,
            codeFees: 5_000,
            bankInterestPercent: 16,
            installmentMonths: 60,
        );

        $this->assertSame(450_000, $result['base_down_payment_value']);
        $this->assertSame(476_000, $result['down_payment_value']);    // 450,000 + 26,000 fees
        $this->assertSame(1_024_000, $result['net_after_fees']);      // Label13
        $this->assertSame(0, $result['cashback_value']);              // TextBox5
        $this->assertSame(1_024_000, $result['finance_amount']);      // TextBox6
        $this->assertSame(1_500_000, $result['invoice_price']);       // Total DP (476k) + Finance (1,024k) = Car Price
        $this->assertSame(819_200, $result['total_interest']);
        $this->assertSame(30_720, $result['monthly_installment']);    // TextBox10
    }

    public function test_zero_percent_bank_interest_calculates_equal_installments(): void
    {
        $result = CashbackCalculator::calculateFromPercent(
            carPrice: 1_000_000,
            downPaymentPercent: 25,
            cashbackPercent: 0,
            adminFeePercent: 0,
            codeFees: 0,
            bankInterestPercent: 0.0,
            installmentMonths: 24,
        );

        $this->assertSame(750_000, $result['finance_amount']);
        $this->assertSame(0, $result['total_interest']);
        $this->assertSame(31_250, $result['monthly_installment']);
    }

    public function test_blank_optional_inputs_omit_monthly_installment(): void
    {
        $result = CashbackCalculator::calculate(
            carPrice: 1_200_000,
            downPaymentValue: 300_000,
            cashbackPercent: 8,
            adminFeePercent: 0,
            codeFees: 0,
            bankInterestPercent: null,
            installmentMonths: null,
        );

        $this->assertTrue($result['has_result']);
        $this->assertSame(25.0, $result['down_payment_percent']);
        $this->assertSame(900_000, $result['net_after_fees']);
        // 900,000 * 0.08 * (1 - 0.08) = 66,240 -> floored to nearest 100 = 66,200
        $this->assertSame(66_200, $result['cashback_value']);
        $this->assertSame(833_800, $result['finance_amount']);
        $this->assertSame(1_133_800, $result['invoice_price']);
        $this->assertNull($result['total_interest']);
        $this->assertNull($result['monthly_installment']);
    }

    public function test_zero_or_negative_car_price_returns_empty_result(): void
    {
        $zero = CashbackCalculator::calculate(carPrice: 0);
        $negative = CashbackCalculator::calculate(carPrice: -100_000);

        $this->assertFalse($zero['has_result']);
        $this->assertSame(0, $zero['cashback_value']);
        $this->assertNull($zero['monthly_installment']);

        $this->assertFalse($negative['has_result']);
    }

    public function test_bankers_rounding_and_intermediate_label13_rounding(): void
    {
        // Verify Banker's rounding (half-to-even)
        $this->assertSame(2, CashbackCalculator::vbaRound(2.5));
        $this->assertSame(4, CashbackCalculator::vbaRound(3.5));

        // Intermediate rounding test:
        // Base remaining = 100,001, Admin fee = 0.5% -> 500.005 -> I23 = 99,500.995 -> H23 = 99,501
        // Let's also test an exact .5 on I23:
        // Base remaining = 100,000, Admin fee = 0%, Code fees = 0.5 -> I23 = 99,999.5 -> H23 = 100,000 (even!)
        $evenHalf = CashbackCalculator::calculate(
            carPrice: 100_000,
            downPaymentValue: 0,
            cashbackPercent: 10,
            adminFeePercent: 0,
            codeFees: 0.5,
        );
        $this->assertSame(100_000, $evenHalf['net_after_fees']);
        // Cashback = 100,000 * 0.10 * 0.90 = 9,000 (uses rounded H23 = 100,000, not 99,999.5)
        $this->assertSame(9_000, $evenHalf['cashback_value']);

        // Base remaining = 100,001, Code fees = 0.5 -> I23 = 100,000.5 -> H23 = 100,000 (even!)
        $oddDownToEven = CashbackCalculator::calculate(
            carPrice: 100_001,
            downPaymentValue: 0,
            cashbackPercent: 10,
            adminFeePercent: 0,
            codeFees: 0.5,
        );
        $this->assertSame(100_000, $oddDownToEven['net_after_fees']);
        $this->assertSame(9_000, $oddDownToEven['cashback_value']);
    }

    public function test_cashback_always_floors_down_to_nearest_100_and_propagates_to_dependent_totals(): void
    {
        // Direct floor-to-100 cases (including user examples & edge cases)
        $this->assertSame(33_200, CashbackCalculator::floorCashback(33_202));
        $this->assertSame(33_300, CashbackCalculator::floorCashback(33_399));
        $this->assertSame(33_300, CashbackCalculator::floorCashback(33_399.99));
        $this->assertSame(33_300, CashbackCalculator::floorCashback(33_300));
        $this->assertSame(38_000, CashbackCalculator::floorCashback(37_999.99999999999));
        $this->assertSame(0, CashbackCalculator::floorCashback(99.99));
        $this->assertSame(0, CashbackCalculator::floorCashback(0));
        $this->assertSame(0, CashbackCalculator::floorCashback(-250));

        // End-to-end calculation yielding raw cashback = 33,202.08 -> floored to 33,200
        // 368,912 * 0.10 * 0.90 = 33,202.08
        $case33202 = CashbackCalculator::calculate(
            carPrice: 500_000,
            downPaymentValue: 131_088, // base remaining = 368,912
            cashbackPercent: 10,
            adminFeePercent: 0,
            codeFees: 0,
        );
        $this->assertSame(33_200, $case33202['cashback_value']);
        $this->assertSame(368_912 - 33_200, $case33202['finance_amount']);
        $this->assertSame(500_000 - 33_200, $case33202['invoice_price']);

        // End-to-end calculation yielding raw cashback = 33,399.00 -> floored to 33,300
        // 371,100 * 0.10 * 0.90 = 33,399.00
        $case33399 = CashbackCalculator::calculate(
            carPrice: 500_000,
            downPaymentValue: 128_900, // base remaining = 371,100
            cashbackPercent: 10,
            adminFeePercent: 0,
            codeFees: 0,
        );
        $this->assertSame(33_300, $case33399['cashback_value']);
        $this->assertSame(371_100 - 33_300, $case33399['finance_amount']);
        $this->assertSame(500_000 - 33_300, $case33399['invoice_price']);
    }

    public function test_admin_fees_and_code_fees_increase_down_payment_and_keep_accounting_balanced(): void
    {
        // Car = 1,000,000, Base DP = 200,000 (20%) -> Base Remaining = 800,000
        // Admin Fees = 2.5% of 800,000 = 20,000; Code Fees = 4,000 -> Total Fees = 24,000
        // Effective Down Payment = 200,000 + 24,000 = 224,000 (22.4%)
        // Net After Fees = 800,000 - 24,000 = 776,000
        // Cashback (5%) = floor_100(776,000 * 0.05 * 0.95) = floor_100(36,860) = 36,800
        // Finance = 776,000 - 36,800 = 739,200
        // Invoice = 224,000 + 739,200 = 963,200 === 1,000,000 - 36,800
        $result = CashbackCalculator::calculateFromPercent(
            carPrice: 1_000_000,
            downPaymentPercent: 20,
            cashbackPercent: 5,
            adminFeePercent: 2.5,
            codeFees: 4_000,
            bankInterestPercent: 15,
            installmentMonths: 48,
        );

        $this->assertSame(200_000, $result['base_down_payment_value']);
        $this->assertSame(20.0, $result['base_down_payment_percent']);
        $this->assertSame(20_000, $result['admin_fee_amount']);
        $this->assertSame(4_000, $result['code_fees']);
        $this->assertSame(24_000, $result['total_fees']);
        $this->assertSame(224_000, $result['down_payment_value']);
        $this->assertSame(22.4, $result['down_payment_percent']);
        $this->assertSame(776_000, $result['net_after_fees']);
        $this->assertSame(36_800, $result['cashback_value']);
        $this->assertSame(739_200, $result['finance_amount']);
        $this->assertSame(963_200, $result['invoice_price']);
        // Accounting identity: total down payment + finance === car price - cashback
        $this->assertSame(
            $result['car_price'] - $result['cashback_value'],
            $result['down_payment_value'] + $result['finance_amount']
        );
        // Interest: 739,200 * 0.15 * (48 / 12) = 443,520 -> Total = 1,182,720 -> Monthly = 24,640
        $this->assertSame(443_520, $result['total_interest']);
        $this->assertSame(1_182_720, $result['total_with_interest']);
        $this->assertSame(24_640, $result['monthly_installment']);

        // Code-fees-only case (no admin %)
        $codeOnly = CashbackCalculator::calculate(
            carPrice: 1_000_000,
            downPaymentValue: 250_000,
            cashbackPercent: 0,
            adminFeePercent: 0,
            codeFees: 7_500,
            bankInterestPercent: 12,
            installmentMonths: 36,
        );
        $this->assertSame(257_500, $codeOnly['down_payment_value']);
        $this->assertSame(742_500, $codeOnly['finance_amount']);
        $this->assertSame(1_000_000, $codeOnly['invoice_price']);
    }
}
