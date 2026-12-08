<?php
declare(strict_types=1);

namespace SlopeWidgets\Validation\Rules;

class InArray implements ValidationRule
{
    /** @var mixed[] */
    private $allowedValues;

    public function __construct(array $values)
    {
        $this->allowedValues = $values;
    }

    public function validate($value): bool
    {
        return in_array($value, $this->allowedValues);
    }
}
