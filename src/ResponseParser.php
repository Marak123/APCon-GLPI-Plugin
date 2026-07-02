<?php

namespace GlpiPlugin\Apcon;

/**
 * ResponseParser - turns an API response body into a navigable PHP array,
 * whether it is JSON or XML. XML is converted to the same array shape JSON
 * produces, so the existing dot/bracket path syntax (Warranty.0.End) works for
 * both. Format can be forced (json|xml) or auto-detected from Content-Type/body.
 */
class ResponseParser
{
    /** @return array|null parsed structure, or null if it could not be parsed. */
    public static function parse(string $body, string $format = 'auto', string $contentType = ''): ?array
    {
        $body = trim($body);
        if ($body === '') {
            return null;
        }
        $fmt = strtolower($format ?: 'auto');
        if ($fmt === 'auto') {
            $fmt = self::detect($body, $contentType);
        }

        if ($fmt === 'xml') {
            return self::xmlToArray($body) ?? self::jsonToArray($body);
        }
        // json (default), with XML as a fallback if JSON fails
        return self::jsonToArray($body) ?? self::xmlToArray($body);
    }

    /** Decide json vs xml from Content-Type, falling back to the first byte. */
    public static function detect(string $body, string $contentType = ''): string
    {
        $ct = strtolower($contentType);
        if (strpos($ct, 'xml') !== false) {
            return 'xml';
        }
        if (strpos($ct, 'json') !== false) {
            return 'json';
        }
        $first = $body[0] ?? '';
        if ($first === '<') {
            return 'xml';
        }
        return 'json';
    }

    private static function jsonToArray(string $body): ?array
    {
        $j = json_decode($body, true);
        return is_array($j) ? $j : null;
    }

    /**
     * Convert XML to an array. Attributes land under "@attributes", repeated
     * elements become numerically-indexed arrays. External entities are never
     * loaded (no DTD, LIBXML_NONET) to avoid XXE.
     */
    private static function xmlToArray(string $body): ?array
    {
        $prev = libxml_use_internal_errors(true);
        $sx   = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if ($sx === false) {
            return null;
        }
        $arr = json_decode(json_encode($sx), true);
        return is_array($arr) ? $arr : null;
    }
}
