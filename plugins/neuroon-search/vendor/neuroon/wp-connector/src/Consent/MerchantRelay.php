<?php

namespace Neuroon\Connector\Consent;

use Neuroon\Connector\Connection\Credentials;
use Neuroon\Connector\Transport\Response;
use Neuroon\Connector\Transport\Routes;
use Neuroon\Connector\Transport\Sender;

defined( 'ABSPATH' ) || exit;

final class MerchantRelay {
	private const TIMEOUT = 8;

	private $sender;

	public function __construct( Sender $sender ) {
		$this->sender = $sender;
	}

	public function put( array $body ): Response {
		return $this->sender->send_raw( Routes::merchant_consent_put(), $body, '', 'merchant-consent:put', self::TIMEOUT );
	}

	public function delete( ?Credentials $credentials = null ): Response {
		return $this->sender->send_raw( Routes::merchant_consent_delete(), null, '', 'merchant-consent:delete', self::TIMEOUT, $credentials );
	}
}
