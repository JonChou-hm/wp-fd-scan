<?php

namespace SrwVendor\Forms\Sanitizer;

use SrwVendor\Forms\Sanitizer;
class EmailSanitizer implements Sanitizer
{
    public function sanitize($value): string
    {
        return sanitize_email($value);
    }
}
