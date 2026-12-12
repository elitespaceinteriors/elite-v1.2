<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Support\Collection;
use JsonSerializable;
use Stringable;
use Traversable;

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

        if ($value instanceof JsonSerializable) {
            return self::clean($value->jsonSerialize());
        }

        if ($value instanceof Jsonable) {
            $json = $value->toJson(JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            $decoded = json_decode($json, true);

            return json_last_error() === JSON_ERROR_NONE ? self::clean($decoded) : null;
        }

        if ($value instanceof Htmlable) {
            return mb_scrub($value->toHtml(), 'UTF-8');
        }

        if ($value instanceof Stringable) {
            return mb_scrub((string) $value, 'UTF-8');
        }

        if ($value instanceof Arrayable) {
            return self::clean($value->toArray());
        }

        if ($value instanceof Traversable) {
            return self::clean(iterator_to_array($value));
        }

        if (is_object($value)) {
            $cleaned = new \stdClass();
            $properties = get_object_vars($value);
            foreach ($properties as $key => $property) {
                $cleanKey = is_string($key) ? mb_scrub($key, 'UTF-8') : $key;
                $cleaned->{$cleanKey} = self::clean($property);
            }

            return $cleaned;
        }

        return $value;
    }
}
