<?php

namespace App\Services;

use App\Models\RaBillingItem;
use App\Models\RaMeasurement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Measurement-to-claim rules (D-048). For every item and RA bill, in bill order:
 *   measured = all lines up to that bill; limit = PO quantity + amendments effective by that bill
 *   claim    = min(max(0, measured), limit) - quantity already claimed; anything above the limit stays pending.
 */
final class RaBillingCalculator
{
    /** Site measurements are metric; these convert to the PO unit. */
    private const FACTORS = ['SFT' => '10.76', 'RFT' => '3.28', 'CFT' => '35.31'];

    private const MODES = [
        'SQM' => 'area', 'SFT' => 'area', 'RMT' => 'length', 'RFT' => 'length', 'CUM' => 'volume', 'CFT' => 'volume',
    ];

    private const ALIASES = [
        'SQUAREMETRE' => 'SQM', 'SQUAREMETER' => 'SQM', 'SQMT' => 'SQM', 'SQMTR' => 'SQM', 'M2' => 'SQM',
        'SQUAREFOOT' => 'SFT', 'SQUAREFEET' => 'SFT', 'SQFT' => 'SFT',
        'RUNNINGMETRE' => 'RMT', 'RUNNINGMETER' => 'RMT', 'RM' => 'RMT', 'M' => 'RMT', 'MTR' => 'RMT',
        'RUNNINGFOOT' => 'RFT', 'RUNNINGFEET' => 'RFT',
        'CUBICMETRE' => 'CUM', 'CUBICMETER' => 'CUM', 'M3' => 'CUM', 'CUBICFOOT' => 'CFT', 'CUBICFEET' => 'CFT',
        'NUMBER' => 'NOS', 'NO' => 'NOS', 'NOS' => 'NOS', 'LUMPSUM' => 'LS', 'LUMSUM' => 'LS', '' => 'NOS',
    ];

    public static function unit(?string $label): string
    {
        $key = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $label));

        return self::ALIASES[$key] ?? mb_substr($key, 0, 40);
    }

    public static function mode(string $uom): string
    {
        return self::MODES[$uom] ?? 'count';
    }

    public static function factor(string $uom): string
    {
        return self::FACTORS[$uom] ?? '1';
    }

    /** Which dimension an area line uses: whichever one is filled, else the chosen basis, else height. */
    public function basis(RaMeasurement $line): string
    {
        $width = ! BigDecimal::of($line->width_mm)->isZero();
        $height = ! BigDecimal::of($line->height_mm)->isZero();
        if ($width !== $height) return $width ? 'width' : 'height';

        return $line->basis === 'width' ? 'width' : 'height';
    }

    public function metric(RaMeasurement $line, RaBillingItem $item): BigDecimal
    {
        $count = BigDecimal::of($line->count);

        return match ($item->mode) {
            'length' => $count->multipliedBy($line->length_mm)->multipliedBy('0.001'),
            'volume' => $count->multipliedBy($line->length_mm)->multipliedBy($line->width_mm)->multipliedBy($line->height_mm)->multipliedBy('0.000000001'),
            'area' => $count->multipliedBy($line->length_mm)->multipliedBy($this->basis($line) === 'width' ? $line->width_mm : $line->height_mm)->multipliedBy('0.000001'),
            default => $count,
        };
    }

    public function quantity(RaMeasurement $line, RaBillingItem $item): BigDecimal
    {
        return $this->metric($line, $item)->multipliedBy(self::factor($item->uom));
    }

    /**
     * @param Collection<int, RaBillingItem> $items
     * @param Collection<int, \App\Models\RaBill> $bills ordered by sequence
     * @param Collection<int, RaMeasurement> $measurements
     * @param Collection<int, \App\Models\RaBillingAmendment> $amendments
     * @return array<int, array<int, array<string, string>>> [item id][bill id] => figures
     */
    public function calculate(Collection $items, Collection $bills, Collection $measurements, Collection $amendments): array
    {
        $linesByItem = $measurements->groupBy('ra_billing_item_id');
        $amendmentsByItem = $amendments->groupBy('ra_billing_item_id');
        $zero = BigDecimal::zero()->toScale(2);
        $result = [];
        foreach ($items as $item) {
            $lines = ($linesByItem[$item->id] ?? collect())->groupBy('ra_bill_id');
            $extra = ($amendmentsByItem[$item->id] ?? collect())->groupBy('ra_bill_id');
            $rawMeasured = BigDecimal::zero();
            $rawLimit = BigDecimal::of($item->approved_quantity);
            $claimed = $zero;
            $claimedAmount = $zero;
            foreach ($bills as $bill) {
                $period = BigDecimal::zero();
                foreach ($lines[$bill->id] ?? [] as $line) $period = $period->plus($this->quantity($line, $item));
                foreach ($extra[$bill->id] ?? [] as $amendment) $rawLimit = $rawLimit->plus($amendment->quantity);
                $rawMeasured = $rawMeasured->plus($period);
                $measured = $this->round($rawMeasured);
                $limit = $this->round($rawLimit);
                $eligible = BigDecimal::min(BigDecimal::max($zero, $measured), BigDecimal::max($zero, $limit));
                $claim = $eligible->minus($claimed);
                $amount = $this->round($claim->multipliedBy($item->rate));
                $result[$item->id][$bill->id] = array_map('strval', [
                    'measured' => $measured, 'period' => $this->round($period), 'limit' => $limit,
                    'previous' => $claimed, 'previous_amount' => $claimedAmount,
                    'claim' => $claim, 'amount' => $amount,
                    'cumulative' => $eligible, 'cumulative_amount' => $claimedAmount->plus($amount),
                    'pending' => BigDecimal::max($zero, $measured->minus($limit)),
                ]);
                $claimed = $eligible;
                $claimedAmount = $claimedAmount->plus($amount);
            }
        }

        return $result;
    }

    /**
     * CGST and SGST are each rounded on half the percentage; IGST is rounded once on the full percentage.
     *
     * @return array{amount: string, half_rate: string, half: ?string, igst: ?string, tax: string, total: string}
     */
    public function tax(string $amount, string $percent, bool $igst = false): array
    {
        $base = $this->round(BigDecimal::of($amount));
        $halfRate = BigDecimal::of($percent)->dividedBy('2', 4, RoundingMode::HalfUp);
        $half = $this->round($base->multipliedBy($halfRate)->multipliedBy('0.01'));
        $tax = $igst ? $this->round($base->multipliedBy($percent)->multipliedBy('0.01')) : $half->multipliedBy('2');

        return [
            'amount' => (string) $base, 'half_rate' => \App\Support\IndianNumber::format((string) $halfRate, 4),
            'half' => $igst ? null : (string) $half, 'igst' => $igst ? (string) $tax : null,
            'tax' => (string) $tax, 'total' => (string) $base->plus($tax),
        ];
    }

    private function round(BigDecimal $value): BigDecimal
    {
        return $value->toScale(2, RoundingMode::HalfUp);
    }
}
