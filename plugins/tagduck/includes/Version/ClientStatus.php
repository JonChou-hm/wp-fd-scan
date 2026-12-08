<?php
/**
 * Client version control (api-v1.md §4b).
 *
 * @package TagDuck
 */

namespace TagDuck\Version;

use TagDuck\Api\ApiError;
use TagDuck\Api\Client;
use TagDuck\Options;
use TagDuck\Queue\Manager;
use TagDuck\Security\KeyStore;

defined( 'ABSPATH' ) || exit;

/**
 * Daily `/client-status` check plus the "blocked" flag later features read
 * through ClientStatus::is_blocked().
 */
class ClientStatus {

	public const STATUS_OK          = 'ok';
	public const STATUS_RECOMMENDED = 'update_recommended';
	public const STATUS_REQUIRED    = 'update_required';

	private const TIMEOUT          = 3;
	private const NEGATIVE_CACHE_S = HOUR_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param KeyStore|null $keys   Key store (check runs only when a key is saved).
	 * @param Client|null   $client Unauthenticated client (tests).
	 * @param Manager|null  $queue  Queue manager, woken when the blocked flag is cleared.
	 */
	public function __construct(
		private ?KeyStore $keys = null,
		private ?Client $client = null,
		private ?Manager $queue = null
	) {
		$this->keys   = $keys ?? new KeyStore();
		$this->client = $client ?? new Client();
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_check' ) );
	}

	/**
	 * Whether the installed version is refused by TagDuck. Later features must
	 * refuse to run while this is true. The flag stores the plugin version it
	 * was set for, so it stops applying after any update (legacy values such as
	 * '1' never match a version and count as not blocked).
	 *
	 * @return bool
	 */
	public static function is_blocked(): bool {
		return TAGDUCK_VERSION === get_option( Options::CLIENT_BLOCKED, '' );
	}

	/**
	 * Records that this plugin version is refused (any 426, or `update_required`).
	 *
	 * @return void
	 */
	public static function mark_blocked(): void {
		update_option( Options::CLIENT_BLOCKED, TAGDUCK_VERSION, true );
	}

	/**
	 * Last stored check result for the running plugin version, if any.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function cached(): ?array {
		$stored = get_transient( Options::CLIENT_STATUS );
		if ( is_array( $stored ) && ( $stored['version'] ?? null ) === TAGDUCK_VERSION ) {
			return $stored;
		}

		return null;
	}

	/**
	 * Whether a failed check for the running plugin version is still cached.
	 *
	 * @return bool
	 */
	private static function failure_cached(): bool {
		return TAGDUCK_VERSION === get_transient( Options::CLIENT_STATUS_FAIL );
	}

	/**
	 * Remembers a failed check (for the running plugin version only).
	 *
	 * @return void
	 */
	private static function remember_failure(): void {
		set_transient( Options::CLIENT_STATUS_FAIL, TAGDUCK_VERSION, self::NEGATIVE_CACHE_S );
	}

	/**
	 * Admin-init entry point; cheap when cached.
	 *
	 * @return void
	 */
	public function maybe_check(): void {
		if ( wp_doing_ajax() || wp_doing_cron() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( null !== self::cached() || self::failure_cached() ) {
			return;
		}
		// wp.org rule: no external call before the user connected a key.
		if ( null === $this->keys->get() ) {
			return;
		}
		$this->check();
	}

	/**
	 * Calls `/client-status` and applies the result. Failures are silent.
	 *
	 * @return void
	 */
	public function check(): void {
		$result = $this->client->get(
			'/client-status',
			array(
				'client'  => 'wordpress',
				'version' => TAGDUCK_VERSION,
			),
			self::TIMEOUT
		);

		if ( $result instanceof ApiError ) {
			self::remember_failure();
			return;
		}

		$status = $result->data['status'] ?? null;
		if ( ! in_array( $status, array( self::STATUS_OK, self::STATUS_RECOMMENDED, self::STATUS_REQUIRED ), true ) ) {
			self::remember_failure();
			return;
		}

		set_transient(
			Options::CLIENT_STATUS,
			array(
				'version' => TAGDUCK_VERSION,
				'status'  => $status,
				'latest'  => isset( $result->data['latestVersion'] ) ? sanitize_text_field( (string) $result->data['latestVersion'] ) : '',
				'min'     => isset( $result->data['minSupportedVersion'] ) ? sanitize_text_field( (string) $result->data['minSupportedVersion'] ) : '',
				'message' => isset( $result->data['message'] ) ? sanitize_text_field( (string) $result->data['message'] ) : '',
				'checked' => time(),
			),
			DAY_IN_SECONDS
		);

		if ( self::STATUS_REQUIRED === $status ) {
			self::mark_blocked();
		} else {
			$was_blocked = self::is_blocked();
			delete_option( Options::CLIENT_BLOCKED );
			if ( $was_blocked ) {
				// Background work stopped at the closed gate: start it again.
				( $this->queue ?? new Manager() )->kick_all();
			}
		}
	}
}
