<?php

/**
 * Authentication/authorization error from Fakturownia API.
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

use Exception;

/**
 * Thrown when API responds with 401 or 403.
 *
 * Signals a non-retryable auth problem (invalid token, expired session,
 * insufficient permissions). Action Scheduler should not keep retrying.
 */
final class AuthException extends Exception
{
}
