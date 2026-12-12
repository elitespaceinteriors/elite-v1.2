<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;

final class Utf8Sanitizer
{
    public static function clean(mixed $value): mixed
    {
        if (is_string($value)) {
            return mb_scrub($value, 'UTF-8');
        }

        if (is_array($value)) {
            $cleaned = [];
            foreach ($value as $key => $item) {
                $cleanKey = is_string($key) ? mb_scrub($key, 'UTF-8') : $key;
                $cleaned[$cleanKey] = self::clean($item);
            }

            return $cleaned;
        }

        if ($value instanceof Model) {
            foreach ($value->getAttributes() as $key => $attribute) {
                if (is_string($attribute) || is_array($attribute)) {
                    $value->setAttribute($key, self::clean($attribute));
                }
            }
            foreach ($value->getRelations() as $key => $relation) {
                $value->setRelation($key, self::clean($relation));
            }

            return $value;
        }

        if ($value instanceof AbstractPaginator) {
            $value->setCollection(self::clean($value->getCollection()));

            return $value;
        }

        if ($value instanceof Collection) {
            return $value->transform(fn (mixed $item): mixed => self::clean($item));
        }

        return $value;
    }
}
