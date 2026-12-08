<?php
declare(strict_types=1);

namespace SlopeWidgets\Validation\Rules;

class Uuid implements ValidationRule
{
    public function validate($value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        // Check if the string is a valid UUID
        return preg_match('/(?i:[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12})/', $value) === 1;
    }
}
