<?php

namespace App\Support;

class Identifier
{
    public static function format(string $prefix, int $number): string
    {
        return strtoupper($prefix).'-'.$number;
    }

    /**
     * @return array{prefix: string, number: int, identifier: string}|null
     */
    public static function parse(string $value): ?array
    {
        if (! preg_match('/^([A-Za-z][A-Za-z0-9]{1,11})-(\d+)$/', trim($value), $matches)) {
            return null;
        }

        $prefix = strtoupper($matches[1]);
        $number = (int) $matches[2];

        return [
            'prefix' => $prefix,
            'number' => $number,
            'identifier' => $prefix.'-'.$number,
        ];
    }

    public static function prefixFromName(string $name): string
    {
        $stripped = trim((string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $name));
        $words = preg_split('/\s+/', $stripped, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) >= 2) {
            $letters = '';
            foreach ($words as $word) {
                $letters .= mb_substr($word, 0, 1);
            }
            $prefix = strtoupper(substr($letters, 0, 6));
        } else {
            $prefix = strtoupper(substr(preg_replace('/\s+/', '', $stripped) ?? '', 0, 4));
        }

        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?? '';

        return strlen($prefix) >= 2 ? $prefix : 'PRJ';
    }
}
