<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\DTO;

/** Strict, bounded field readers used to validate Nello Pay objects before use. */
final class Fields
{
    /**
     * A provider identifier (checkout ID, end-to-end ID, reference): printable, bounded, no markup.
     *
     * @param array<int|string, mixed> $data
     */
    public static function identifier(array $data, string $key, int $max = 64): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value) || '' === $value || strlen($value) > $max || 1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:\-]*$/', $value)) {
            return '';
        }
        return $value;
    }

    /**
     * An upper-case enumeration value such as PAYMENT_COMPLETED or INSUFFICIENT_FUNDS.
     *
     * @param array<int|string, mixed> $data
     */
    public static function code(array $data, string $key, int $max = 40): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value) || '' === $value || strlen($value) > $max || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $value)) {
            return '';
        }
        return strtoupper($value);
    }

    /**
     * A provider timestamp kept as text (for display and auditing only), or '' when it is not one.
     *
     * @param array<int|string, mixed> $data
     */
    public static function timestamp(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value) || strlen($value) > 40 || 1 !== preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}[T ][0-9:.]+(?:Z|[+-][0-9]{2}:?[0-9]{2})?$/', $value)) {
            return '';
        }
        return false === strtotime($value) ? '' : $value;
    }

    /**
     * @param array<int|string, mixed> $data
     * @return array<int|string, mixed>
     */
    public static function object(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        return is_array($value) ? $value : array();
    }
}
