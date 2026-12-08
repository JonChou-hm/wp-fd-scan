<?php
/**
 * Raised when document figures cannot be produced correctly. Callers must
 * surface the message to the merchant; it is never a silent no-op.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

class CalculationException extends \RuntimeException {}
