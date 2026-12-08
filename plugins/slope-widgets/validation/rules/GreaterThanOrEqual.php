<?php
declare(strict_types=1);

namespace SlopeWidgets\Validation\Rules;

class GreaterThanOrEqual implements ValidationRule
{
    /** @var int $baseValue */
    private $baseValue;

    public function __construct(int $baseValue)
    {
        $this->baseValue = $baseValue;
    }

    public function validate($value): bool
    {
        if (!is_numeric($value)) {
            return false;
        }

        return $value >= $this->baseValue;
    }
}
