<?php

declare(strict_types=1);

namespace ScanAndPay\Exceptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown when WebhookVerifier rejects an inbound payload.
 */
class WebhookSignatureException extends ScanAndPayException
{
}
