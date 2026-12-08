<?php
/** Postal-code lookup failure with a stable public code. */

namespace CepCerto\Application\Sender;

use RuntimeException;

final class PostalCodeLookupException extends RuntimeException {
	/** @var string */
	private $error_code;

	public function __construct( $message, $error_code ) {
		parent::__construct( (string) $message );
		$this->error_code = (string) $error_code;
	}

	public function error_code() {
		return $this->error_code;
	}
}
