<?php

namespace Tests\Unit;

use App\Services\QuotationCalculationService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

class QuotationCalculationServiceTest extends TestCase
{
    public function test_it_rounds_each_line_then_adds_tax_to_subtotal(): void
    {
        $result = (new QuotationCalculationService())->calculate([
            ['quantity' => '1.0000', 'selling_rate' => '10.0050'],
            ['quantity' => '2.0000', 'selling_rate' => '1.5000'],
        ], '18.0000');

        self::assertSame('10.01', $result['lines'][0]['amount']);
        self::assertSame('3.00', $result['lines'][1]['amount']);
        self::assertSame('13.01', $result['subtotal']);
        self::assertSame('2.34', $result['tax_amount']);
        self::assertSame('15.35', $result['grand_total']);
    }

    public function test_it_rejects_zero_quantities_and_invalid_tax_rates(): void
    {
        $service = new QuotationCalculationService();

        try {
            $service->calculate([['quantity' => '0', 'selling_rate' => '10']], '0');
            self::fail('A zero quantity must be rejected.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        $this->expectException(ValidationException::class);
        $service->calculate([], '101');
    }
}
