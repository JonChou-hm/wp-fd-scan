<?php

namespace SrwVendor\Forms\Sanitizer;

use SrwVendor\Forms\Sanitizer;
class NoSanitize implements Sanitizer
{
    public function sanitize($value)
    {
        return $value;
    }
}
