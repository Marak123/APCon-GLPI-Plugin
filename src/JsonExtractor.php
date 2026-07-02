<?php

namespace GlpiPlugin\Apcon;

/**
 * JsonExtractor - pull a value out of a decoded JSON structure by a path like
 * "Warranty.0.End" or "Warranty[0].End" or "data.items.0.name".
 */
class JsonExtractor
{
    /** @return string|null scalar value at $path, or null if missing. */
    public static function get($data, string $path): ?string
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        // normalise bracket notation to dots: a[0].b -> a.0.b
        $path = str_replace([']', '['], ['', '.'], $path);
        $segments = array_values(array_filter(explode('.', $path), static fn($s) => $s !== ''));

        $cur = $data;
        foreach ($segments as $seg) {
            if (is_array($cur) && array_key_exists($seg, $cur)) {
                $cur = $cur[$seg];
            } else {
                return null;
            }
        }
        if (is_array($cur)) {
            // a scalar was expected; join simple lists, else JSON-encode
            $scalars = array_filter($cur, 'is_scalar');
            return count($scalars) === count($cur) ? implode(', ', $cur) : json_encode($cur, JSON_UNESCAPED_UNICODE);
        }
        if (is_bool($cur)) {
            return $cur ? '1' : '0';
        }
        return $cur === null ? null : (string)$cur;
    }
}
