<?php
declare(strict_types=1);

namespace SlopeWidgets\Validation;

/**
 * Handles sanitization and normalization of input data, particularly for HTML form inputs.
 *
 * This class provides utilities to handle special cases like checkboxes, which are not
 * submitted when unchecked, and text inputs that may need trimming or other sanitization.
 */
class InputSanitizer
{
    /**
     * WordPress checkboxes are only present in $_POST when checked. This method converts the presence/absence and value
     * into a proper boolean.
     *
     * @param mixed[] $input
     */
    public static function normalizeCheckbox(array $input, string $fieldName): bool
    {
        if (!isset($input[$fieldName])) {
            return false;
        }

        $value = $input[$fieldName];

        // Handle various truthy values
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            // Check for common truthy string values
            return $trimmed !== '' && $trimmed !== '0' && strtolower($trimmed) !== 'false';
        }

        if (is_numeric($value)) {
            return $value != 0;
        }

        return (bool) $value;
    }

    /**
     * Sanitizes a text input by trimming whitespace.
     *
     * @param mixed[] $input
     */
    public static function sanitizeText(array $input, string $fieldName): string
    {
        if (!isset($input[$fieldName])) {
            return '';
        }

        $value = $input[$fieldName];

        if (!is_string($value)) {
            return '';
        }
        return sanitize_text_field(trim($value));
    }
}

