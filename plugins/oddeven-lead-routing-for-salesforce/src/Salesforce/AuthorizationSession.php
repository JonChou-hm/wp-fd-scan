<?php
/**
 * Short-lived state for an in-flight authorization code exchange.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Contracts\EncryptionInterface;
use OddevenLeadRouting\Support\Result;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the proof key for one authorization round trip, and destroys it afterwards.
 *
 * The security property of the proof key extension is that the verifier never leaves
 * this server until the token exchange. Everything here exists to keep that true:
 *
 * - The verifier is generated locally from `random_bytes()`. It is never fetched, and
 *   there is no such thing as a remote generator we would accept one from.
 * - Only the challenge -- a SHA-256 hash of the verifier -- is sent to Salesforce, and
 *   only S256 is ever offered. The `plain` method sends the verifier itself, which is
 *   the thing this is meant to prevent.
 * - The record lives in a transient with a ten minute expiry, encrypted, under a
 *   random key. It is deleted the first time it is read, so a replay finds nothing.
 * - The key that locates it travels in an HttpOnly cookie, never in the URL and never
 *   in the `state` parameter. A key in the URL is a key in the referrer header, the
 *   browser history and the access log.
 *
 * Nothing here is written to a table. The `no-persisted-verifier` posture rule
 * enforces that mechanically.
 */
final class AuthorizationSession {

	/**
	 * Name of the cookie carrying the transient key.
	 */
	public const COOKIE = 'lbsf_oauth_key';

	/**
	 * How long an unfinished authorization may sit before it expires, in seconds.
	 *
	 * Ten minutes is long enough to log in and approve, and short enough that an
	 * abandoned attempt is not still usable when somebody walks back to the desk.
	 */
	public const TTL = 600;

	/**
	 * Transient key prefix.
	 */
	private const PREFIX = 'lbsf_oauth_';

	/**
	 * Encryption service.
	 *
	 * @var EncryptionInterface
	 */
	private $encryption;

	/**
	 * Constructor.
	 *
	 * @param EncryptionInterface $encryption Encryption service.
	 */
	public function __construct( EncryptionInterface $encryption ) {
		$this->encryption = $encryption;
	}

	/**
	 * Begin an authorization round trip.
	 *
	 * @param int    $connection_id Connection the flow was started for.
	 * @param string $redirect_uri  Callback the authorization server will return to.
	 * @return Result Success value is an array with `key`, `challenge` and `state`.
	 */
	public function start( int $connection_id, string $redirect_uri ): Result {
		if ( ! $this->encryption->is_available() ) {
			return Result::fail(
				'encryption_unavailable',
				__( 'Oddeven Lead Routing cannot start a Salesforce login because it cannot encrypt the short-lived login secret.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		try {
			$verifier = self::base64url( random_bytes( 32 ) );
			$issued   = self::base64url( random_bytes( 32 ) );
			$key      = bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $e ) {
			return Result::fail(
				'random_unavailable',
				__( 'Oddeven Lead Routing could not generate a secure random value for the Salesforce login.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$record = array(
			'verifier'      => $verifier,
			'state'         => $issued,
			'connection_id' => $connection_id,
			'redirect_uri'  => $redirect_uri,
			'created_at'    => gmdate( 'Y-m-d H:i:s' ),
		);

		try {
			$sealed = $this->encryption->encrypt( (string) wp_json_encode( $record ) );
		} catch ( Throwable $e ) {
			return Result::fail(
				'encrypt_failed',
				__( 'Oddeven Lead Routing could not secure the short-lived Salesforce login secret.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		set_transient( self::PREFIX . $key, $sealed, self::TTL );

		return Result::ok(
			array(
				'key'       => $key,
				'state'     => $issued,
				'challenge' => self::base64url( hash( 'sha256', $verifier, true ) ),
			)
		);
	}

	/**
	 * Read an authorization record and destroy it in the same breath.
	 *
	 * Single use is not a nicety. A record that survives being read is a verifier that
	 * can be presented twice, which is the replay this design exists to stop -- so the
	 * delete happens before the record is even decrypted, and before any caller has a
	 * chance to fail in a way that skips it.
	 *
	 * @param string $key Transient key from the cookie.
	 * @return Result Success value is the decoded record.
	 */
	public function consume( string $key ): Result {
		if ( ! self::is_well_formed( $key ) ) {
			return Result::fail(
				'session_missing',
				__( 'This Salesforce login could not be matched to a request from this browser.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$sealed = get_transient( self::PREFIX . $key );

		$this->forget( $key );

		if ( ! is_string( $sealed ) || '' === $sealed ) {
			return Result::fail(
				'session_missing',
				__( 'This Salesforce login has expired or has already been used. Start it again.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		try {
			$json = $this->encryption->decrypt( $sealed );
		} catch ( Throwable $e ) {
			return Result::fail(
				'decrypt_failed',
				__( 'Oddeven Lead Routing could not read the short-lived Salesforce login secret.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$record = json_decode( $json, true );

		if ( ! is_array( $record ) || ! isset( $record['verifier'], $record['state'] ) ) {
			return Result::fail(
				'session_malformed',
				__( 'The stored Salesforce login details could not be understood.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		return Result::ok( $record );
	}

	/**
	 * Delete a record without reading it.
	 *
	 * @param string $key Transient key.
	 * @return void
	 */
	public function forget( string $key ): void {
		if ( self::is_well_formed( $key ) ) {
			delete_transient( self::PREFIX . $key );
		}
	}

	/**
	 * Whether a key is shaped like one we issued.
	 *
	 * Checked before it reaches the transient API so a hostile cookie cannot probe
	 * option names of its own choosing.
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	private static function is_well_formed( string $key ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}$/', $key );
	}

	/**
	 * Base64url encoding, per RFC 7636.
	 *
	 * @param string $raw Raw bytes.
	 * @return string
	 */
	private static function base64url( string $raw ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636 defines the verifier and challenge as base64url text. This is an encoding the protocol mandates, not obfuscation.
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}
}
