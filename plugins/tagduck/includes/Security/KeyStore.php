<?php
/**
 * Persistence of the (encrypted) TagDuck API key.
 *
 * @package TagDuck
 */

namespace TagDuck\Security;

use TagDuck\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the `tagduck_api_key` option. The decrypted key only ever
 * lives in PHP memory; it is never rendered or sent to the browser.
 */
class KeyStore {

	public const STATUS_NONE       = 'none';
	public const STATUS_OK         = 'ok';
	public const STATUS_UNREADABLE = 'unreadable';

	private const KEY_PATTERN = '/^td_live_[A-Za-z0-9]{20,100}$/';

	/**
	 * Vault used for encryption.
	 *
	 * @var KeyVault
	 */
	private KeyVault $vault;

	/**
	 * Per-request cache of the decrypted key (null = not loaded yet).
	 *
	 * @var string|false|null
	 */
	private $cached = null;

	/**
	 * Constructor.
	 *
	 * @param KeyVault|null $vault Optional vault (tests).
	 */
	public function __construct( ?KeyVault $vault = null ) {
		$this->vault = $vault ?? new KeyVault();
	}

	/**
	 * Whether a string looks like a TagDuck live key.
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	public static function is_valid_format( string $key ): bool {
		return 1 === preg_match( self::KEY_PATTERN, $key );
	}

	/**
	 * Validates, encrypts and stores a key. Invalid format => nothing stored.
	 *
	 * @param string $key Plain API key.
	 * @return bool True when stored.
	 */
	public function save( string $key ): bool {
		if ( ! self::is_valid_format( $key ) ) {
			return false;
		}
		// Third argument false => autoload = no.
		update_option( Options::API_KEY, $this->vault->encrypt( $key ), false );
		$this->cached = $key;

		return true;
	}

	/**
	 * Removes the stored key.
	 *
	 * @return void
	 */
	public function delete(): void {
		delete_option( Options::API_KEY );
		$this->cached = false;
	}

	/**
	 * Decrypted key, or null when disconnected / unreadable.
	 *
	 * @return string|null
	 */
	public function get(): ?string {
		if ( null === $this->cached ) {
			$stored       = get_option( Options::API_KEY, '' );
			$this->cached = false;
			if ( is_string( $stored ) && '' !== $stored ) {
				$plain = $this->vault->decrypt( $stored );
				if ( null !== $plain && self::is_valid_format( $plain ) ) {
					$this->cached = $plain;
				}
			}
		}

		return false === $this->cached ? null : $this->cached;
	}

	/**
	 * Connection state of the stored key.
	 *
	 * @return string One of the STATUS_* constants.
	 */
	public function status(): string {
		if ( null !== $this->get() ) {
			return self::STATUS_OK;
		}
		$stored = get_option( Options::API_KEY, '' );

		return ( is_string( $stored ) && '' !== $stored ) ? self::STATUS_UNREADABLE : self::STATUS_NONE;
	}

	/**
	 * Masked representation for display: td_live_••••a1b2.
	 *
	 * @return string Empty string when there is no readable key.
	 */
	public function masked(): string {
		$key = $this->get();
		if ( null === $key ) {
			return '';
		}

		return 'td_live_••••' . substr( $key, -4 );
	}
}
