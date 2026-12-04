<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class QuotationCalculationService
{
    /** @param list<array<string, mixed>> $lines
     *  @return array{lines: list<array<string, mixed>>, subtotal: string, tax_amount: string, grand_total: string}
     */
    public function calculate(array $lines, string|int $taxPercent): array
    {
        try {
            $tax = BigDecimal::of((string) $taxPercent);
            if ($tax->isLessThan('0') || $tax->isGreaterThan('100')) {
                throw ValidationException::withMessages(['tax_percent' => 'Tax percentage must be between 0 and 100.']);
            }

            $subtotal = BigDecimal::zero();
            foreach ($lines as $index => &$line) {
                $quantity = BigDecimal::of((string) ($line['quantity'] ?? '0'));
                $rate = BigDecimal::of((string) ($line['selling_rate'] ?? '0'));
                if ($quantity->isLessThanOrEqualTo('0') || $rate->isLessThan('0')) {
                    throw ValidationException::withMessages(["lines.$index" => 'Quantity must be positive and rate cannot be negative.']);
                }
                $amount = $quantity->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
                $line['quantity'] = $quantity->toScale(4, RoundingMode::Unnecessary)->__toString();
                $line['selling_rate'] = $rate->toScale(4, RoundingMode::Unnecessary)->__toString();
                $line['amount'] = $amount->__toString();
                $subtotal = $subtotal->plus($amount);
            }
            unset($line);

            $subtotal = $subtotal->toScale(2, RoundingMode::HalfUp);
            $taxAmount = $subtotal->multipliedBy($tax)->dividedBy('100', 2, RoundingMode::HalfUp);
            $grandTotal = $subtotal->plus($taxAmount)->toScale(2, RoundingMode::HalfUp);

            return [
                'lines' => array_values($lines),
                'subtotal' => $subtotal->__toString(),
                'tax_amount' => $taxAmount->__toString(),
                'grand_total' => $grandTotal->__toString(),
            ];
        } catch (\Brick\Math\Exception\MathException $exception) {
            throw ValidationException::withMessages(['calculation' => 'Enter valid decimal quantities, rates, and tax values.']);
        }
    }
}
