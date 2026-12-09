<?php

namespace App\Support;

use Illuminate\Http\Request;

final class TablePagination
{
    /** @var list<int> */
    public const PAGE_SIZES = [10, 25, 50, 100];

    public static function normalize(mixed $value): int
    {
        $size = filter_var($value, FILTER_VALIDATE_INT);

        return in_array($size, self::PAGE_SIZES, true) ? $size : 10;
    }

    public static function fromRequest(?Request $request = null): int
    {
        return self::normalize(($request ?? request())->query('per_page', 10));
    }
}
