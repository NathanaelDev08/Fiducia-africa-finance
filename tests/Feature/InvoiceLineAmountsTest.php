<?php

namespace Tests\Feature;

use App\Support\InvoiceLineAmounts;
use Tests\TestCase;

class InvoiceLineAmountsTest extends TestCase
{
    public function test_xof_rounds_each_line_to_whole_fcfa_before_calculating_tax(): void
    {
        $amounts = InvoiceLineAmounts::calculate(1, 0.60, 0, 'XOF');

        $this->assertSame([
            'total_ht' => 1.0,
            'total_tax' => 0.0,
            'total_ttc' => 1.0,
        ], $amounts);
    }

    public function test_other_currencies_keep_two_decimal_places(): void
    {
        $amounts = InvoiceLineAmounts::calculate(3, 3.33, 18, 'USD');

        $this->assertSame([
            'total_ht' => 9.99,
            'total_tax' => 1.80,
            'total_ttc' => 11.79,
        ], $amounts);
    }
}
