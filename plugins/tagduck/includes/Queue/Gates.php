<?php
/**
 * Global hard gates: when closed, nothing may call the API.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Options;
use TagDuck\Security\KeyStore;
use TagDuck\Version\ClientStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Key connected and readable, client not blocked (426), no rejected-key
 * state (invalid / revoked / account disabled / site mismatch). A pause is
 * NOT a gate (see Pause).
 */
class Gates {

	public const NOT_CONNECTED  = 'not_connected';
	public const KEY_UNREADABLE = 'key_unreadable';
	public const BLOCKED        = 'blocked';
	public const KEY_REJECTED   = 'key_rejected';

	/**
	 * Key store.
	 *
	 * @var KeyStore
	 */
	private KeyStore $keys;

	/**
	 * Constructor.
	 *
	 * @param KeyStore|null $keys Key store.
	 */
	public function __construct( ?KeyStore $keys = null ) {
		$this->keys = $keys ?? new KeyStore();
	}

	/**
	 * Why the gates are closed ('' = open).
	 *
	 * @return string One of the class constants or ''.
	 */
	public function closed_reason(): string {
		if ( ClientStatus::is_blocked() ) {
			return self::BLOCKED;
		}
		$status = $this->keys->status();
		if ( KeyStore::STATUS_UNREADABLE === $status ) {
			return self::KEY_UNREADABLE;
		}
		if ( KeyStore::STATUS_OK !== $status ) {
			return self::NOT_CONNECTED;
		}
		if ( '' !== $this->rejected_code() ) {
			return self::KEY_REJECTED;
		}

		return '';
	}

	/**
	 * Whether API calls are allowed.
	 *
	 * @return bool
	 */
	public function is_open(): bool {
		return '' === $this->closed_reason();
	}

	/**
	 * Code of the rejection TagDuck reported ('' = none).
	 *
	 * @return string
	 */
	public function rejected_code(): string {
		$rejected = get_option( Options::KEY_REJECTED, '' );

		return is_string( $rejected ) ? $rejected : '';
	}
}
