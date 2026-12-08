<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Support;

/**
 * JSON without binary floating point.
 *
 * Nello Pay sends and expects amounts as JSON numbers (20.5, 1234567.89). PHP would decode
 * such a number into a float and encode a float with the engine's serialize_precision, so the
 * digits on the wire could differ from the digits of the order. This class keeps every number
 * as its exact decimal text: decode() returns numbers as strings, encode() writes a validated
 * decimal string as a bare JSON number.
 */
final class ExactJson
{
    private const NUMBER = '/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?$/';
    private const DECIMAL = '/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/';

    /**
     * Decodes JSON with every number returned as its literal text. Returns null for invalid JSON
     * (JSON null decodes to null as well: callers require an array).
     */
    public static function decode(string $json): mixed
    {
        $quoted = self::quote_numbers($json);
        if (null === $quoted) {
            return null;
        }
        return json_decode($quoted, true, 64);
    }

    /**
     * Encodes $data; every value wrapped with number() becomes a bare JSON number with exactly
     * the given digits.
     *
     * @param array<string, mixed> $data
     * @throws \InvalidArgumentException When a number is not a plain decimal or the data cannot be encoded.
     */
    public static function encode(array $data): string
    {
        $marker = 'bmnp-number-' . bin2hex(random_bytes(8)) . ':';
        $numbers = array();
        $prepared = self::mark_numbers($data, $marker, $numbers);
        $json = json_encode($prepared, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (false === $json) {
            throw new \InvalidArgumentException('The data cannot be encoded as JSON.');
        }
        foreach ($numbers as $token => $decimal) {
            $json = str_replace('"' . $token . '"', $decimal, $json);
        }
        return $json;
    }

    /**
     * Marks a decimal string for encode().
     *
     * @return array{__bmnp_number: string}
     */
    public static function number(string $decimal): array
    {
        if (1 !== preg_match(self::DECIMAL, $decimal)) {
            throw new \InvalidArgumentException('Not a plain decimal number.');
        }
        return array('__bmnp_number' => $decimal);
    }

    /**
     * @param array<int|string, mixed> $data
     * @param array<string, string>    $numbers
     * @return array<int|string, mixed>
     */
    private static function mark_numbers(array $data, string $marker, array &$numbers): array
    {
        $result = array();
        foreach ($data as $key => $value) {
            if (is_array($value) && array('__bmnp_number') === array_keys($value) && is_string($value['__bmnp_number'])) {
                $token = $marker . count($numbers);
                $numbers[$token] = $value['__bmnp_number'];
                $result[$key] = $token;
                continue;
            }
            $result[$key] = is_array($value) ? self::mark_numbers($value, $marker, $numbers) : $value;
        }
        return $result;
    }

    /** Wraps every number token outside strings in quotes; null when a token is not a JSON number. */
    private static function quote_numbers(string $json): ?string
    {
        $out = '';
        $length = strlen($json);
        $in_string = false;
        for ($i = 0; $i < $length; ++$i) {
            $char = $json[$i];
            if ($in_string) {
                $out .= $char;
                if ('\\' === $char && $i + 1 < $length) {
                    $out .= $json[++$i];
                } elseif ('"' === $char) {
                    $in_string = false;
                }
                continue;
            }
            if ('"' === $char) {
                $in_string = true;
                $out .= $char;
                continue;
            }
            if ('-' === $char || ($char >= '0' && $char <= '9')) {
                $start = $i;
                while ($i < $length && false !== strpos('+-0123456789.eE', $json[$i])) {
                    ++$i;
                }
                $token = substr($json, $start, $i - $start);
                if (1 !== preg_match(self::NUMBER, $token)) {
                    return null;
                }
                $out .= '"' . $token . '"';
                --$i;
                continue;
            }
            $out .= $char;
        }
        return $in_string ? null : $out;
    }
}
