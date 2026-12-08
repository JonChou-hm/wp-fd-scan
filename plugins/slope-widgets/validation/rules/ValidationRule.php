<?php
declare(strict_types=1);

namespace SlopeWidgets\Validation\Rules;

interface ValidationRule
{
    /**
     * @param mixed $value
     */
    public function validate($value): bool;
}
