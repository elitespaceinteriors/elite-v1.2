<?php

namespace App\Services;

use App\Models\MboqCategory;
use App\Models\MboqItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

final class CatalogCodeGenerator
{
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

        while ($number <= 999) {
            $candidate = $prefix.'-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            if (! MboqItem::query()->where('item_code', $candidate)->exists()) break;
            $number++;
        }

        if ($number > 999) {
            throw ValidationException::withMessages(['category_id' => "The {$prefix} item-code sequence has reached 999. Create another category to continue."]);
        }

        DB::table('mboq_item_code_sequences')->where('prefix', $prefix)->update(['next_number' => $number + 1]);

        return $prefix.'-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }

    /** A display-only preview. The sequence is reserved only by nextItemCode(). */
    public function previewItemCode(?int $categoryId): string
    {
        $category = $categoryId ? MboqCategory::query()->find($categoryId) : null;
        $prefix = $this->itemPrefix($category);
        $number = (int) (DB::table('mboq_item_code_sequences')->where('prefix', $prefix)->value('next_number') ?? 1);

        while ($number <= 999) {
            $candidate = $prefix.'-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            if (! MboqItem::query()->where('item_code', $candidate)->exists()) return $candidate;
            $number++;
        }

        return $prefix.'-999';
    }
}
