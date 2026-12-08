<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) { exit; }

final class Signup_Field_Values
{
    public static function typed(array $field, mixed $value): ?array
    {
        $type = $field['fieldType'];
        if ($type === 'BOOLEAN') return ['kind' => 'BOOLEAN', 'booleanValue' => $value !== null && $value !== '' && $value !== []];
        if ($value === null || $value === '' || $value === []) return null;
        if ($type === 'MULTI_CHOICE' || $type === 'SINGLE_CHOICE') {
            $values = is_array($value) ? $value : [$value];
            $ids = [];
            foreach ($values as $label) {
                $options = array_values(array_filter($field['options'], static fn (array $option): bool => $option['active'] && $option['label'] === $label));
                if (count($options) !== 1) throw new \UnexpectedValueException('Unmapped signup option.');
                $ids[] = $options[0]['id'];
            }
            if ($type === 'SINGLE_CHOICE' && count($ids) !== 1) throw new \UnexpectedValueException('Ambiguous signup option.');
            return $type === 'MULTI_CHOICE' ? ['kind' => 'MULTI_OPTION', 'optionIds' => $ids] : ['kind' => 'SINGLE_OPTION', 'optionId' => $ids[0]];
        }
        if (! is_string($value)) throw new \UnexpectedValueException('Invalid signup field.');
        return match ($type) {
            'TEXT', 'LONG_TEXT' => ['kind' => 'TEXT', 'text' => $value],
            'EMAIL' => ['kind' => 'EMAIL', 'text' => $value],
            'NUMBER' => ['kind' => 'NUMBER', 'number' => Subscriber_Field_Numbers::decimal_text($value)],
            'DATE' => ['kind' => 'DATE', 'date' => $value],
            default => throw new \UnexpectedValueException('Unsupported signup field.'),
        };
    }
}
