<?php

namespace App\Services;

use App\Models\QuotationFamily;
use Illuminate\Support\Facades\DB;

final class QuotationNumberingService
{
    /** Must be called inside the transaction that creates the family. */
    public function nextBaseNumber(): string
    {
        $today = now();
        $startYear = $today->month >= 4 ? $today->year : $today->year - 1;
        $financialYear = substr((string) $startYear, -2).'-'.substr((string) ($startYear + 1), -2);
        $seriesKey = 'QT-'.$financialYear;

        DB::table('quotation_sequences')->insertOrIgnore([
            'series_key' => $seriesKey,
            'next_value' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = DB::table('quotation_sequences')->where('series_key', $seriesKey)->lockForUpdate()->first();
        if ($sequence === null) {
            throw new \RuntimeException('Quotation number series could not be locked.');
        }

        $number = (int) $sequence->next_value;
        DB::table('quotation_sequences')->where('id', $sequence->id)->update(['next_value' => $number + 1, 'updated_at' => now()]);

        return sprintf('QT-%s-%03d', $financialYear, $number);
    }

    public function display(QuotationFamily $family, int $revision): string
    {
        return $family->quotation_number.'-R'.$revision;
    }
}
