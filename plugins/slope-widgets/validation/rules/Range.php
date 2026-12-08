<?php
declare(strict_types=1);

namespace SlopeWidgets\Validation\Rules;

class Range implements ValidationRule
{
    /** @var int $min */
    private $min;

    /** @var int $max */
    private $max;

    public function __construct(int $min, int $max)
    {
        $this->min = $min;
        $this->max = $max;
    }

    public function validate($value): bool
    {
        if (!is_numeric($value)) {
            return false;
        }

        return $value >= $this->min && $value <= $this->max;
    }
}
