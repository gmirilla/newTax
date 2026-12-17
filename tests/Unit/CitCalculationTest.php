<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;

use App\Services\CitService;
use PHPUnit\Framework\TestCase;

class CitCalculationTest extends TestCase
{
    private CitService $citService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->citService = new CitService();
    }

    #[Test]
    public function small_company_with_turnover_below_50m_is_0_percent(): void
    {
        $size = $this->citService->determineCompanySize(49_999_999);
        $this->assertEquals('small', $size);
        $this->assertEquals(0, CitService::CIT_RATES['small']);
    }

    #[Test]
    public function company_at_50m_exactly_is_small(): void
    {
        $size = $this->citService->determineCompanySize(50_000_000);
        $this->assertEquals('small', $size);
    }

    #[Test]
    public function company_just_above_50m_is_large(): void
    {
        $size = $this->citService->determineCompanySize(50_000_001);
        $this->assertEquals('large', $size);
        $this->assertEquals(30, CitService::CIT_RATES['large']);
    }

    #[Test]
    public function professional_firms_are_large_whatever_their_turnover(): void
    {
        $this->assertEquals('large', $this->citService->determineCompanySize(1_000_000, true));
    }

    #[Test]
    public function company_with_turnover_above_100m_is_large(): void
    {
        $size = $this->citService->determineCompanySize(100_000_001);
        $this->assertEquals('large', $size);
        $this->assertEquals(30, CitService::CIT_RATES['large']);
    }

    #[Test]
    public function development_levy_rate_is_4_percent(): void
    {
        $this->assertEquals(4.0, CitService::DEVELOPMENT_LEVY_RATE);
    }

    #[Test]
    public function minimum_tax_rate_is_0_5_percent(): void
    {
        $this->assertEquals(0.5, CitService::MINIMUM_TAX_RATE);
    }

    #[Test]
    public function minimum_tax_floor_is_200000_naira(): void
    {
        $this->assertEquals(200_000, CitService::MINIMUM_TAX_FLOOR);
    }

    #[Test]
    public function cit_filing_due_date_is_june_30_of_following_year(): void
    {
        // December year-end for 2024: due June 30, 2025
        $dueDate = $this->citService->getFilingDueDate(2024);
        $this->assertEquals('2025-06-30', $dueDate);
    }

    #[Test]
    public function it_computes_development_levy_for_profitable_company(): void
    {
        // Assessable profit ₦10,000,000 × 4% = ₦400,000
        $levy = round(10_000_000 * CitService::DEVELOPMENT_LEVY_RATE / 100, 2);
        $this->assertEquals(400_000.00, $levy);
    }

    #[Test]
    public function large_company_cit_is_30_percent_of_taxable_profit(): void
    {
        $taxableProfit = 150_000_000;
        $rate          = CitService::CIT_RATES['large'];
        $citAmount     = $taxableProfit * $rate / 100;
        $this->assertEquals(45_000_000, $citAmount);
    }
}
