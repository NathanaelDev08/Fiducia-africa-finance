<?php

namespace Tests\Feature;

use App\Modules\Tax\Services\TaxRegimeService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaxRegimeRulesTest extends TestCase
{
    #[DataProvider('turnoverRegimeCases')]
    public function test_it_suggests_the_workbook_regime_at_turnover_boundaries(float $turnover, string $expected): void
    {
        $suggestion = app(TaxRegimeService::class)->suggestRegime($turnover);

        $this->assertSame($expected, $suggestion['code']);
        $this->assertTrue($suggestion['provisional']);
    }

    public static function turnoverRegimeCases(): array
    {
        return [
            'TCE upper bound' => [5_000_000, 'tce'],
            'TEE lower bound' => [5_000_001, 'tee'],
            'TEE upper bound' => [50_000_000, 'tee'],
            'RME lower bound' => [50_000_001, 'micro_entreprise'],
            'RME upper bound' => [200_000_000, 'micro_entreprise'],
            'RSI lower bound' => [200_000_001, 'reel_simplifie'],
            'RSI upper bound' => [500_000_000, 'reel_simplifie'],
            'RNI lower bound' => [500_000_001, 'reel_normal'],
        ];
    }

    public function test_it_simulates_provisional_tee_and_real_regime_tax(): void
    {
        $service = app(TaxRegimeService::class);

        $tee = $service->simulate([
            'regime' => 'tee',
            'turnover' => 10_000_000,
            'activity' => 'commerce',
            'has_cga' => true,
        ]);
        $rsi = $service->simulate([
            'regime' => 'reel_simplifie',
            'turnover' => 100_000_000,
            'taxable_profit' => 1_000_000,
            'activity' => 'services',
            'has_cga' => false,
        ]);

        $this->assertSame(2.0, $tee['rate_percent']);
        $this->assertSame(200_000.0, $tee['estimated_tax']);
        $this->assertSame(3_000_000.0, $rsi['estimated_tax']);
        $this->assertSame(500_000.0, $rsi['components']['imf_calculated']);
        $this->assertSame(3_000_000.0, $rsi['components']['imf_minimum']);
        $this->assertTrue($rsi['provisional']);
    }

    public function test_it_returns_no_profit_based_tax_until_taxable_profit_is_provided(): void
    {
        $estimate = app(TaxRegimeService::class)->simulate([
            'regime' => 'reel_normal',
            'turnover' => 600_000_000,
            'activity' => 'telecommunications_tic',
        ]);

        $this->assertNull($estimate['estimated_tax']);
        $this->assertTrue($estimate['profit_required']);
        $this->assertSame(30.0, $estimate['rate_percent']);
        $this->assertSame(3_000_000.0, $estimate['components']['imf_due']);
    }

    public function test_it_uses_the_workbook_turnover_rates_for_tce_and_microenterprise(): void
    {
        $service = app(TaxRegimeService::class);
        $tce = $service->simulate([
            'regime' => 'tce',
            'turnover' => 4_000_000,
            'activity' => 'other',
        ]);
        $microWithCga = $service->simulate([
            'regime' => 'micro_entreprise',
            'turnover' => 100_000_000,
            'has_cga' => true,
        ]);

        $this->assertSame(2.5, $tce['rate_percent']);
        $this->assertSame(100_000.0, $tce['estimated_tax']);
        $this->assertSame(4.0, $microWithCga['rate_percent']);
        $this->assertSame(4_000_000.0, $microWithCga['estimated_tax']);
    }
}
