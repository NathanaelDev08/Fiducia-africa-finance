<?php

namespace App\Modules\Tax\Services;

use InvalidArgumentException;

class TaxRegimeService
{
    public function catalog(): array
    {
        return array_map(
            fn (array $regime): array => $regime + [
                'provisional' => (bool) config('ivorian_tax.provisional', true),
                'source' => config('ivorian_tax.source'),
            ],
            array_values(config('ivorian_tax.regimes', []))
        );
    }

    public function suggestRegime(?float $turnover): ?array
    {
        if ($turnover === null || $turnover < 0) {
            return null;
        }

        foreach ($this->catalog() as $regime) {
            if (
                $turnover > $regime['min_turnover_exclusive']
                && ($regime['max_turnover_inclusive'] === null || $turnover <= $regime['max_turnover_inclusive'])
            ) {
                return $regime;
            }
        }

        return null;
    }

    public function simulate(array $input): array
    {
        $regime = config('ivorian_tax.regimes.' . ($input['regime'] ?? ''));
        if (! is_array($regime)) {
            throw new InvalidArgumentException('Régime fiscal inconnu.');
        }

        $turnover = max(0, (float) ($input['turnover'] ?? 0));
        $activity = $input['activity'] ?? 'other';
        $hasCga = (bool) ($input['has_cga'] ?? false);
        $components = [];
        $rate = null;
        $tax = null;
        $profit = isset($input['taxable_profit']) ? max(0, (float) $input['taxable_profit']) : null;

        if (isset($regime['turnover_rates'])) {
            $rate = (float) ($regime['turnover_rates'][$activity] ?? $regime['turnover_rates']['other']);
            if ($hasCga && isset($regime['cga_multiplier'])) {
                $rate *= (float) $regime['cga_multiplier'];
            }
            $tax = round($turnover * $rate / 100, 2);
            $components['turnover_tax'] = $tax;
        } elseif (isset($regime['turnover_rate_percent'])) {
            $rate = $hasCga ? (float) $regime['cga_rate_percent'] : (float) $regime['turnover_rate_percent'];
            $tax = round($turnover * $rate / 100, 2);
            $components['turnover_tax'] = $tax;
        } else {
            $profitRate = $activity === 'telecommunications_tic'
                ? (float) ($regime['telecom_profit_rate_percent'] ?? $regime['profit_rate_percent'])
                : (float) $regime['profit_rate_percent'];
            $imfCalculated = round($turnover * (float) $regime['imf_rate_percent'] / 100, 2);
            $imfMinimum = (float) $regime['imf_minimum'];
            $components = [
                'profit_rate_percent' => $profitRate,
                'imf_rate_percent' => (float) $regime['imf_rate_percent'],
                'imf_calculated' => $imfCalculated,
                'imf_minimum' => $imfMinimum,
                'imf_due' => max($imfCalculated, $imfMinimum),
                'taxable_profit' => $profit,
                'profit_tax' => $profit === null ? null : round($profit * $profitRate / 100, 2),
            ];
            $rate = $profitRate;
            $tax = $profit === null ? null : max($components['profit_tax'], $components['imf_due']);
        }

        return [
            'regime' => $regime['code'],
            'rate_percent' => $rate,
            'estimated_tax' => $tax,
            'components' => $components,
            'vat_applicable' => (bool) ($regime['vat_applicable'] ?? false),
            'vat_rate_percent' => (float) config('ivorian_tax.vat.standard_rate_percent', 18),
            'vat_threshold_ttc' => (float) config('ivorian_tax.vat.threshold_ttc', 200_000_000),
            'provisional' => true,
            'source' => config('ivorian_tax.source'),
            'notice' => config('ivorian_tax.notice'),
            'profit_required' => ! isset($regime['turnover_rates']) && ! isset($regime['turnover_rate_percent']) && $profit === null,
        ];
    }

    public function obligations(string $regimeCode): array
    {
        $regime = config('ivorian_tax.regimes.' . $regimeCode);
        if (! is_array($regime)) {
            return [];
        }

        $obligations = array_map(
            fn (array $obligation): array => $obligation + [
                'regime' => $regimeCode,
                'provisional' => true,
                'source' => config('ivorian_tax.source'),
            ],
            $regime['obligations'] ?? []
        );

        foreach (config('ivorian_tax.conflicts', []) as $conflict) {
            $obligations[] = $conflict + [
                'regime' => $regimeCode,
                'provisional' => true,
                'source' => config('ivorian_tax.source'),
            ];
        }

        return $obligations;
    }
}
