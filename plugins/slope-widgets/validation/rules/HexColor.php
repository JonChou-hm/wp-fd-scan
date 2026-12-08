<?php
declare(strict_types=1);

namespace SlopeWidgets\Validation\Rules;

class HexColor implements ValidationRule
{
    public function validate($value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        // Check if the string is a valid hex color code
        return preg_match( '|^#([A-Fa-f0-9]{3}){1,2}$|', $value) === 1;
    }
}
