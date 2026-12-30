<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Indian digit grouping (12,34,567.89) and rupee amounts in words, without float rounding. */
final class IndianNumber
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
        'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function format(string|int|float|null $value, int $maxDecimals = 2, int $minDecimals = 0): string
    {
        $number = BigDecimal::of((string) ($value ?? 0))->toScale($maxDecimals, RoundingMode::HalfUp);
        [$whole, $fraction] = array_pad(explode('.', (string) $number->abs()), 2, '');
        $fraction = str_pad(rtrim($fraction, '0'), $minDecimals, '0');
        $head = substr($whole, 0, -3);
        $grouped = ($head === '' ? '' : preg_replace('/\B(?=(\d{2})+$)/', ',', $head).',').substr($whole, -3);

        return ($number->isNegative() ? '-' : '').$grouped.($fraction === '' ? '' : '.'.$fraction);
    }

    public static function money(string|int|float|null $value): string
    {
        return '₹'.self::format($value, 2, 2);
    }

    public static function words(string $amount): string
    {
        $number = BigDecimal::of($amount)->toScale(2, RoundingMode::HalfUp);
        [$whole, $paise] = array_map('intval', explode('.', (string) $number->abs()));

        return ($number->isNegative() ? 'Minus ' : '').($whole === 0 ? 'Zero' : self::spell($whole)).' Rupees'
            .($paise > 0 ? ' and '.self::spell($paise).' Paise' : '').' Only';
    }

    private static function spell(int $value): string
    {
        if ($value < 20) return self::ONES[$value];
        if ($value < 100) return trim(self::TENS[intdiv($value, 10)].' '.self::ONES[$value % 10]);
        foreach ([10000000 => 'Crore', 100000 => 'Lakh', 1000 => 'Thousand', 100 => 'Hundred'] as $size => $name) {
            if ($value >= $size) return trim(self::spell(intdiv($value, $size)).' '.$name.' '.self::spell($value % $size));
        }

        return '';
    }
}
