<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Keeps typed NUMBER fields and segment comparisons exact across PHP and browser JSON parsing.
 * WordPress uses decimal strings; the Maildroppa API uses JSON number tokens.
 */
final class Subscriber_Field_Numbers
{
    private const JSON_NUMBER = '-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?';

    // Consume other JSON strings whole so embedded text cannot be mistaken for a field value.
    private const JSON_STRING = '"(?:[^"\\\\]++|\\\\.)*+"';

    public static function decimal_text($value): string
    {
        if (! is_string($value) || preg_match('~^' . self::JSON_NUMBER . '$~D', $value) !== 1) {
            throw new \UnexpectedValueException('Subscriber number field value must be an exact decimal string.');
        }
        return $value;
    }

    public static function from_api_json(string $json, bool $segmentExpression = false): string
    {
        if ($segmentExpression) {
            // Segment operands and purchase amounts are decimals; counts and dates keep their API types.
            $pattern = '~("(?:number|amount)"\s*:\s*)(' . self::JSON_NUMBER . ')|' . self::JSON_STRING . '~s';
            $result = preg_replace_callback($pattern, static function (array $match): string {
                return isset($match[1]) ? $match[1] . '"' . $match[2] . '"' : $match[0];
            }, $json);
            if ($result === null) {
                throw new \RuntimeException('Segment decimal values could not be read.');
            }
            return $result;
        }
        $number = '(' . self::JSON_NUMBER . ')';
        $pattern = '~\{\s*"kind"\s*:\s*"NUMBER"\s*,\s*"number"\s*:\s*' . $number . '\s*\}'
            . '|\{\s*"number"\s*:\s*' . $number . '\s*,\s*"kind"\s*:\s*"NUMBER"\s*\}'
            . '|' . self::JSON_STRING . '~s';
        $result = preg_replace_callback($pattern, static function (array $match): string {
            if (! isset($match[1])) {
                return $match[0];
            }
            $numberText = $match[1] !== '' ? $match[1] : $match[2];
            return '{"kind":"NUMBER","number":"' . $numberText . '"}';
        }, $json);
        if ($result === null) {
            throw new \RuntimeException('Subscriber number field values could not be read.');
        }
        return $result;
    }

    /** @param array<string,mixed> $payload */
    public static function to_api_json(array $payload, bool $segmentExpression = false): string
    {
        $json = wp_json_encode($payload);
        if (! is_string($json)) {
            throw new \RuntimeException('Subscriber field values could not be encoded.');
        }
        if ($segmentExpression) {
            $pattern = '~("(?:number|amount)":)(' . self::JSON_STRING . ')|' . self::JSON_STRING . '~s';
            $result = preg_replace_callback($pattern, static function (array $match): string {
                return isset($match[1])
                    ? $match[1] . self::decimal_text(json_decode($match[2], true, 512, JSON_THROW_ON_ERROR))
                    : $match[0];
            }, $json);
            if ($result === null) {
                throw new \RuntimeException('Segment decimal values could not be encoded.');
            }
            return $result;
        }
        $pattern = '~\{"kind":"NUMBER","number":(' . self::JSON_STRING . ')\}'
            . '|\{"number":(' . self::JSON_STRING . '),"kind":"NUMBER"\}'
            . '|' . self::JSON_STRING . '~s';
        $result = preg_replace_callback($pattern, static function (array $match): string {
            if (! isset($match[1])) {
                return $match[0];
            }
            $encodedNumber = $match[1] !== '' ? $match[1] : $match[2];
            $numberText = self::decimal_text(json_decode($encodedNumber, true, 512, JSON_THROW_ON_ERROR));
            return '{"kind":"NUMBER","number":' . $numberText . '}';
        }, $json);
        if ($result === null) {
            throw new \RuntimeException('Subscriber number field values could not be encoded.');
        }
        return $result;
    }
}
