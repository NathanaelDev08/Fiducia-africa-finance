<?php

namespace App\Support;

final class InvoiceLineAmounts
{
    /**
     * @return array{total_ht: float, total_tax: float, total_ttc: float}
     */
    public static function calculate(float $quantity, float $unitPrice, float $taxRate, string $currency): array
    {
        $precision = strtoupper($currency) === 'XOF' ? 0 : 2;
        $totalHt = round($quantity * $unitPrice, $precision, PHP_ROUND_HALF_UP);
        $totalTax = round($totalHt * $taxRate / 100, $precision, PHP_ROUND_HALF_UP);
        $totalTtc = round($totalHt + $totalTax, $precision, PHP_ROUND_HALF_UP);

        return [
            'total_ht' => $totalHt,
            'total_tax' => $totalTax,
            'total_ttc' => $totalTtc,
        ];
    }
}
