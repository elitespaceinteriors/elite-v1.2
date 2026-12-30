<?php

namespace App\Services;

use App\Models\RaBill;
use App\Models\RaBillNumberSequence;

final class RaBillNumberingService
{
    /**
     * Reserve a unique, per-financial-year RA document number (provisional format RA-<FY>-NNNN).
     * Must be called inside a surrounding transaction so the sequence row lock holds.
     *
     * @return array{ra_number: string, normalized_ra_number: string, financial_year: string}
     */
    public function allocate(): array
    {
        $today = now();
        $startYear = $today->month >= 4 ? $today->year : $today->year - 1;
        $financialYear = substr((string) $startYear, -2).'-'.substr((string) ($startYear + 1), -2);

        $sequence = RaBillNumberSequence::query()->where('financial_year', $financialYear)->lockForUpdate()->first();
        if ($sequence === null) {
            $sequence = RaBillNumberSequence::query()->create(['financial_year' => $financialYear, 'next_value' => 1]);
        }

        $numberValue = (int) $sequence->next_value;
        do {
            $number = sprintf('RA-%s-%04d', $financialYear, $numberValue);
            $numberValue++;
        } while (RaBill::query()->where('normalized_ra_number', $this->normalize($number))->exists());

        $sequence->next_value = $numberValue;
        $sequence->save();

        return [
            'ra_number' => $number,
            'normalized_ra_number' => $this->normalize($number),
            'financial_year' => $financialYear,
        ];
    }

    public function normalize(string $number): string
    {
        return mb_strtoupper(trim($number));
    }
}
