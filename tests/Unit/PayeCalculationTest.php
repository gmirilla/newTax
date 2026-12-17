<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;

use App\Services\PayeService;
use PHPUnit\Framework\TestCase;

class PayeCalculationTest extends TestCase
{
    private PayeService $payeService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->payeService = new PayeService();
    }

    #[Test]
    public function zero_income_produces_zero_paye(): void
    {
        $tax = $this->payeService->computeProgressiveTax(0);
        $this->assertEquals(0, $tax);
    }

    #[Test]
    public function negative_income_produces_zero_paye(): void
    {
        $tax = $this->payeService->computeProgressiveTax(-1000);
        $this->assertEquals(0, $tax);
    }

    #[Test]
    public function first_800k_is_tax_free(): void
    {
        $this->assertEquals(0, $this->payeService->computeProgressiveTax(300_000));
        $this->assertEquals(0, $this->payeService->computeProgressiveTax(800_000));
    }

    #[Test]
    public function income_spanning_two_bands_computed_correctly(): void
    {
        // ₦1,000,000:
        // First ₦800,000 @ 0%  = ₦0
        // Next  ₦200,000 @ 15% = ₦30,000
        $tax = $this->payeService->computeProgressiveTax(1_000_000);
        $this->assertEquals(30_000, $tax);
    }

    #[Test]
    public function consolidated_relief_no_longer_applies(): void
    {
        // The Consolidated Relief Allowance is gone under the 2026 rules.
        $this->assertEquals(0, $this->payeService->computeConsolidatedRelief(5_000_000));
        $this->assertEquals(0, $this->payeService->computeConsolidatedRelief(30_000_000));
    }

    #[Test]
    public function pension_rate_constants_are_correct(): void
    {
        $this->assertEquals(8,  PayeService::PENSION_EMPLOYEE_RATE);
        $this->assertEquals(10, PayeService::PENSION_EMPLOYER_RATE);
    }

    #[Test]
    public function nhf_rate_is_2_5_percent(): void
    {
        $this->assertEquals(2.5, PayeService::NHF_RATE);
    }

    #[Test]
    public function mid_income_reaches_the_18_percent_band(): void
    {
        // ₦5,000,000 annual taxable income:
        // First  ₦800,000   @ 0%  = 0
        // Next ₦2,200,000   @ 15% = 330,000
        // Next ₦2,000,000   @ 18% = 360,000
        // Total = 690,000
        $this->assertEquals(690_000, $this->payeService->computeProgressiveTax(5_000_000));
    }

    #[Test]
    public function income_above_50m_reaches_the_25_percent_band(): void
    {
        // ₦60,000,000: 0 + 330,000 (2.2M@15%) + 1,620,000 (9M@18%) + 2,730,000 (13M@21%)
        //            + 5,750,000 (25M@23%) + 2,500,000 (10M@25%) = 12,930,000
        $this->assertEquals(12_930_000, $this->payeService->computeProgressiveTax(60_000_000));
    }
}
