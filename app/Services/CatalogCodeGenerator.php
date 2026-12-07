<?php

namespace App\Services;

use App\Models\MboqCategory;
use App\Models\MboqItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

final class CatalogCodeGenerator
{
    private const NUMERIC_SEQUENCE_END = 999;
    private const LETTER_NUMBER_SEQUENCE_SIZE = 26 * 99;
    private const DOUBLE_LETTER_DIGIT_SEQUENCE_SIZE = 26 * 26 * 9;
    private const TRIPLE_LETTER_SEQUENCE_SIZE = 26 * 26 * 26;
    private const MAX_ITEM_CODE_SEQUENCE = self::NUMERIC_SEQUENCE_END
        + self::LETTER_NUMBER_SEQUENCE_SIZE
        + self::DOUBLE_LETTER_DIGIT_SEQUENCE_SIZE
        + self::TRIPLE_LETTER_SEQUENCE_SIZE;

    public function categoryCode(string $name): string
    {
        $ascii = Str::ascii(trim($name));
        $words = preg_split('/[^A-Za-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) === 1) return mb_strtoupper(mb_substr($words[0], 0, 3));
        if ($words === []) return 'CAT';

        return mb_strtoupper(mb_substr(implode('', array_map(static fn (string $word): string => mb_substr($word, 0, 1), $words)), 0, 3));
    }

    public function itemPrefix(?MboqCategory $category): string
    {
        if (! $category) return 'UNC';

        $storedCode = mb_strtoupper(trim((string) $category->code));
        if (preg_match('/^[A-Z]{2,3}$/', $storedCode)) return $storedCode;

        return $this->categoryCode($category->name);
    }

    public function nextItemCode(?int $categoryId): string
    {
        $category = $categoryId ? MboqCategory::query()->findOrFail($categoryId) : null;
        $prefix = $this->itemPrefix($category);

        DB::table('mboq_item_code_sequences')->insertOrIgnore(['prefix' => $prefix, 'next_number' => 1]);
        $sequence = DB::table('mboq_item_code_sequences')->where('prefix', $prefix)->lockForUpdate()->first();
        $number = max(1, (int) ($sequence->next_number ?? 1));

        while (($suffix = $this->itemCodeSuffix($number)) !== null) {
            $candidate = $prefix.'-'.$suffix;
            if (! MboqItem::query()->where('item_code', $candidate)->exists()) break;
            $number++;
        }

        if ($suffix === null) {
            throw ValidationException::withMessages(['category_id' => "The {$prefix} item-code sequence is exhausted after {$prefix}-ZZZ. Create another category to continue."]);
        }

        DB::table('mboq_item_code_sequences')->where('prefix', $prefix)->update(['next_number' => $number + 1]);

        return $prefix.'-'.$suffix;
    }

    /** A display-only preview. The sequence is reserved only by nextItemCode(). */
    public function previewItemCode(?int $categoryId): string
    {
        $category = $categoryId ? MboqCategory::query()->find($categoryId) : null;
        $prefix = $this->itemPrefix($category);
        $number = (int) (DB::table('mboq_item_code_sequences')->where('prefix', $prefix)->value('next_number') ?? 1);

        while (($suffix = $this->itemCodeSuffix($number)) !== null) {
            $candidate = $prefix.'-'.$suffix;
            if (! MboqItem::query()->where('item_code', $candidate)->exists()) return $candidate;
            $number++;
        }

        return $prefix.'-ZZZ';
    }

    private function itemCodeSuffix(int $sequence): ?string
    {
        if ($sequence < 1 || $sequence > self::MAX_ITEM_CODE_SEQUENCE) return null;
        if ($sequence <= self::NUMERIC_SEQUENCE_END) {
            return str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
        }

        $sequence -= self::NUMERIC_SEQUENCE_END + 1;
        if ($sequence < self::LETTER_NUMBER_SEQUENCE_SIZE) {
            $letter = chr(65 + intdiv($sequence, 99));
            $number = ($sequence % 99) + 1;

            return $letter.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
        }

        $sequence -= self::LETTER_NUMBER_SEQUENCE_SIZE;
        if ($sequence < self::DOUBLE_LETTER_DIGIT_SEQUENCE_SIZE) {
            $letters = $this->lettersForIndex(intdiv($sequence, 9), 2);
            $digit = ($sequence % 9) + 1;

            return $letters.$digit;
        }

        $sequence -= self::DOUBLE_LETTER_DIGIT_SEQUENCE_SIZE;

        return $sequence < self::TRIPLE_LETTER_SEQUENCE_SIZE
            ? $this->lettersForIndex($sequence, 3)
            : null;
    }

    private function lettersForIndex(int $index, int $length): string
    {
        $letters = '';

        for ($position = $length - 1; $position >= 0; $position--) {
            $placeValue = 26 ** $position;
            $letterIndex = intdiv($index, $placeValue);
            $letters .= chr(65 + $letterIndex);
            $index %= $placeValue;
        }

        return $letters;
    }
}
