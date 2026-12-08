<?php

/**
 * Configuration/mapping error preventing payload creation.
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

use Exception;

/**
 * Thrown when order data cannot be mapped to a document due to plugin
 * configuration (e.g. an unmapped VAT rate). Permanent until the merchant
 * fixes settings — never retried automatically.
 */
final class MappingException extends Exception
{
}
