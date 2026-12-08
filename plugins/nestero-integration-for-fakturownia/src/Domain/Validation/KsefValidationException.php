<?php

/**
 * Local KSeF invoice validation error.
 *
 * @package Nestero\Fakturownia\Domain\Validation
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Domain\Validation;

use Exception;

/**
 * Thrown when invoice payload fails local KSeF validation.
 *
 * These errors are not retryable because API will reject them with 422.
 */
final class KsefValidationException extends Exception
{
}
