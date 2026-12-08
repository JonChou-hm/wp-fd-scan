<?php
/**
 * "Test connection": `GET /me` and its presentation payload.
 *
 * @package TagDuck
 */

namespace TagDuck\Connection;

use TagDuck\Api\ApiError;
use TagDuck\Api\Client;
use TagDuck\Api\ErrorPolicy;
use TagDuck\Languages;
use TagDuck\Links;
use TagDuck\Limits;
use TagDuck\Options;
use TagDuck\Queue\Manager;
use TagDuck\Security\KeyStore;
use TagDuck\Site;

defined( 'ABSPATH' ) || exit;

/**
 * Calls `/me`, caches the display payload (never the key) and applies the
 * side effects of spec §6 through ErrorPolicy (rejected-key flag, blocked flag),
 * and refreshes the stored output-language list.
 */
class ConnectionTester {

	/** Error codes whose message says to contact TagDuck support (the payload then carries the contact page). */
	private const SUPPORT_CODES = array( 'site_header_required', 'account_disabled', ApiError::UNEXPECTED_REDIRECT, ApiError::INVALID_RESPONSE );

	private const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/** Seconds a failed `/me` answer is reused by fresh() and capabilities readers (the API is not asked again meanwhile). */
	private const FAIL_TTL = 20;

	/**
	 * Constructor.
	 *
	 * @param KeyStore|null $keys   Key store.
	 * @param Client|null   $client Client (tests); default is built from the stored key.
	 * @param Manager|null  $queue  Queue manager, woken when this test clears a rejected-key state.
	 */
	public function __construct(
		private ?KeyStore $keys = null,
		private ?Client $client = null,
		private ?Manager $queue = null
	) {
		$this->keys = $keys ?? new KeyStore();
	}

	/**
	 * Last successful result, if still cached.
	 *
	 * @return array<string,mixed>|null
	 */
	public function cached(): ?array {
		$cached = get_transient( Options::CONNECTION_CACHE );

		return is_array( $cached ) ? $cached : null;
	}

	/**
	 * The failed `/me` answer of the last few seconds, if any (`{ ok: false, error }`).
	 *
	 * @return array<string,mixed>|null
	 */
	public function recent_failure(): ?array {
		$failed = get_transient( Options::CONNECTION_FAIL );

		return ( is_array( $failed ) && isset( $failed['ok'] ) && false === $failed['ok'] ) ? $failed : null;
	}

	/**
	 * The last result when it is younger than `$max_age` seconds, else a new `/me` call. A failure of the last
	 * few seconds is returned as it was instead of asking a failing API again (Start dialog, import summary,
	 * background runs and Settings would otherwise each repeat the call). test() always makes a real request.
	 * Used by the background dispatcher so it does not call `/me` on every run.
	 *
	 * @param int $max_age Maximum age of a reusable result in seconds.
	 * @return array<string,mixed> Same shape as test().
	 */
	public function fresh( int $max_age = 60 ): array {
		$cached = $this->cached();
		if ( null !== $cached && ! empty( $cached['ok'] ) && ( time() - (int) ( $cached['checkedAt'] ?? 0 ) ) < $max_age ) {
			return $cached;
		}

		return $this->recent_failure() ?? $this->test();
	}

	/**
	 * Drops the cached result and the remembered failure (a new key, Resume or a plan change start from scratch).
	 *
	 * @return void
	 */
	public function clear_cache(): void {
		delete_transient( Options::CONNECTION_CACHE );
		delete_transient( Options::CONNECTION_FAIL );
	}

	/**
	 * Runs the test: always a real request (the "Test connection" button relies on it). The outcome refreshes
	 * the success cache or, for a failure, the short failure memory read by fresh().
	 *
	 * @return array<string,mixed> `{ ok: true, checkedAt, data }` or `{ ok: false, error }`.
	 */
	public function test(): array {
		$key = $this->keys->get();
		if ( null === $key ) {
			$this->clear_cache();
			$unreadable = KeyStore::STATUS_UNREADABLE === $this->keys->status();

			return $this->error_payload(
				$unreadable ? 'key_unreadable' : 'not_connected',
				0,
				$unreadable
					? __( 'The saved key can no longer be read (the site security keys changed). Please enter your API key again.', 'tagduck' )
					: __( 'No API key saved yet. Paste your TagDuck API key above and save it first.', 'tagduck' )
			);
		}

		$client = $this->client ?? new Client( $key );
		$result = $client->get( '/me' );

		if ( $result instanceof ApiError ) {
			return $this->handle_error( $result );
		}

		$data    = $result->data;
		$quota   = isset( $data['quota'] ) && is_array( $data['quota'] ) ? $data['quota'] : array();
		$api_key = isset( $data['apiKey'] ) && is_array( $data['apiKey'] ) ? $data['apiKey'] : array();

		$payload = array(
			'ok'        => true,
			'checkedAt' => time(),
			'data'      => array(
				'keyName'               => $this->text( $api_key['name'] ?? null ),
				'boundSite'             => $this->text( $api_key['siteUrl'] ?? null ),
				'last4'                 => $this->text( $api_key['last4'] ?? null ),
				'plan'                  => $this->text( $data['plan'] ?? null ),
				'used'                  => $this->int( $quota['used'] ?? null ),
				'monthlyQuotaRemaining' => $this->int( $quota['monthlyQuotaRemaining'] ?? null ),
				'creditBalance'         => $this->int( $quota['creditBalance'] ?? null ),
				'totalRemaining'        => $this->int( $quota['totalRemaining'] ?? null ),
				'available'             => $this->int( $quota['available'] ?? null ),
				'inFlight'              => $this->int( $quota['inFlight'] ?? null ),
				'planBatchLimit'        => $this->int( $quota['planBatchLimit'] ?? null ),
				'features'              => array(
					'perImageContext' => isset( $data['features'] ) && is_array( $data['features'] ) && ! empty( $data['features']['perImageContext'] ),
				),
				'limits'                => Limits::normalize( $data['limits'] ?? null ),
			),
		);

		Languages::store( $data['languages'] ?? null );
		delete_transient( Options::CONNECTION_FAIL );
		set_transient( Options::CONNECTION_CACHE, $payload, self::CACHE_TTL );
		$was_rejected = '' !== (string) get_option( Options::KEY_REJECTED, '' );
		delete_option( Options::KEY_REJECTED );
		if ( $was_rejected ) {
			// Background work stopped at the closed gate: start it again now that the key works.
			( $this->queue ?? new Manager() )->kick_all();
		}

		return $payload;
	}

	/**
	 * Applies side effects for an API error and builds the UI payload.
	 *
	 * @param ApiError $error Error from the API.
	 * @return array<string,mixed>
	 */
	private function handle_error( ApiError $error ): array {
		$this->clear_cache();

		ErrorPolicy::apply_side_effects( $error );

		$payload = $this->error_payload( $error->code, $error->status, self::describe( $error ), $error->retry_after() );
		set_transient( Options::CONNECTION_FAIL, $payload, self::FAIL_TTL );

		return $payload;
	}

	/**
	 * Human-readable explanation of an API error (spec §6).
	 *
	 * @param ApiError $error Error.
	 * @return string
	 */
	public static function describe( ApiError $error ): string {
		$home = Site::url();

		if ( 426 === $error->status ) {
			return __( 'This version of the TagDuck plugin is no longer supported. Please update it on the Plugins screen.', 'tagduck' );
		}

		switch ( $error->code ) {
			case 'site_mismatch':
				return sprintf(
					/* translators: 1: message from TagDuck (names the site the key is bound to), 2: this site's address. */
					__( 'This API key belongs to a different site. TagDuck says: "%1$s" This site is %2$s. Create a TagDuck API key for exactly this address (TagDuck → Account → API keys) and replace the key here.', 'tagduck' ),
					sanitize_text_field( $error->message ),
					$home
				);
			case 'site_header_required':
				return __( 'TagDuck did not receive this site\'s address. Please update the plugin or contact TagDuck support.', 'tagduck' );
			case 'invalid_api_key':
				return __( 'TagDuck does not recognise this API key. Check it, or create a new key in TagDuck → Account → API keys.', 'tagduck' );
			case 'api_key_revoked':
				return __( 'This API key was revoked in TagDuck. Create a new key and replace it here.', 'tagduck' );
			case 'account_disabled':
				return __( 'Your TagDuck account is disabled. Please contact TagDuck support.', 'tagduck' );
			case 'client_version_unsupported':
				return __( 'This version of the TagDuck plugin is no longer supported. Please update it on the Plugins screen.', 'tagduck' );
			case ApiError::UNEXPECTED_REDIRECT:
			case ApiError::INVALID_RESPONSE:
				return __( 'TagDuck returned an unexpected response. Please try again later; if it keeps happening, contact TagDuck support.', 'tagduck' );
			case 'rate_limited':
				$wait = $error->retry_after();
				return null !== $wait
					/* translators: %d: seconds. */
					? sprintf( __( 'TagDuck is rate limiting requests. Try again in %d seconds.', 'tagduck' ), $wait )
					: __( 'TagDuck is rate limiting requests. Try again in a moment.', 'tagduck' );
			case 'client_header_required':
			case 'unknown_client':
				return __( 'TagDuck did not accept this plugin\'s identification. Please update or reinstall the plugin.', 'tagduck' );
			default:
				if ( $error->is_transient() ) {
					return __( 'Could not reach TagDuck right now. Please try again in a few minutes.', 'tagduck' );
				}
				return sprintf(
					/* translators: %s: error code. */
					__( 'TagDuck returned an unexpected error (%s).', 'tagduck' ),
					$error->code
				);
		}
	}

	/**
	 * Error payload for the browser.
	 *
	 * @param string   $code        Machine code.
	 * @param int      $status      HTTP status.
	 * @param string   $message     Message.
	 * @param int|null $retry_after Seconds.
	 * @return array<string,mixed>
	 */
	private function error_payload( string $code, int $status, string $message, ?int $retry_after = null ): array {
		return array(
			'ok'    => false,
			'error' => array(
				'code'       => $code,
				'status'     => $status,
				'message'    => $message,
				'retryAfter' => $retry_after,
				'homeUrl'    => Site::url(),
				// Messages that tell the user to contact support: the screens add a link to the contact page.
				'supportUrl' => in_array( $code, self::SUPPORT_CODES, true ) ? Links::contact() : '',
			),
		);
	}

	/**
	 * Tolerant integer read.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	private function int( $value ): ?int {
		return is_numeric( $value ) ? (int) $value : null;
	}

	/**
	 * Tolerant text read.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function text( $value ): string {
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}
}
