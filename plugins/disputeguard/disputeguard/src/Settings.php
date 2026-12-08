<?php
/**
 * Option storage: credentials, data-collection toggles and cached source info.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Typed access to the plugin's options.
 */
class Settings {

	const OPTION_TOKEN          = 'disputeguard_api_token';
	const OPTION_SIGNING_SECRET = 'disputeguard_signing_secret';
	const OPTION_SOURCE         = 'disputeguard_source';
	const OPTION_SETTINGS       = 'disputeguard_settings';
	const OPTION_CONNECTED_AT   = 'disputeguard_connected_at';
	const OPTION_DB_VERSION     = 'disputeguard_version';
	const OPTION_CONSENT        = 'disputeguard_consent';

	const TOGGLE_DEVICE_DATA    = 'collect_device_data';
	const TOGGLE_LOGIN_TRACKING = 'track_logins';
	const TOGGLE_ORDER_NOTES    = 'include_order_notes';
	const TOGGLE_REFUND_POLICY  = 'include_refund_policy';

	/**
	 * Every option name the plugin owns (used by uninstall and disconnect).
	 *
	 * @return string[]
	 */
	public static function all_option_names(): array {
		return array(
			self::OPTION_TOKEN,
			self::OPTION_SIGNING_SECRET,
			self::OPTION_SOURCE,
			self::OPTION_SETTINGS,
			self::OPTION_CONNECTED_AT,
			self::OPTION_DB_VERSION,
			self::OPTION_CONSENT,
			Logger::OPTION,
			Sync\Backfill::OPTION,
			Support\InstallSource::OPTION,
		);
	}

	/**
	 * Default toggle values.
	 *
	 * @return array<string, bool>
	 */
	public static function defaults(): array {
		return array(
			self::TOGGLE_DEVICE_DATA    => true,
			self::TOGGLE_LOGIN_TRACKING => true,
			self::TOGGLE_ORDER_NOTES    => true,
			self::TOGGLE_REFUND_POLICY  => true,
		);
	}

	/**
	 * All toggles, merged with defaults.
	 *
	 * @return array<string, bool>
	 */
	public function toggles(): array {
		$stored = get_option( self::OPTION_SETTINGS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$merged = array();

		foreach ( self::defaults() as $key => $default ) {
			$merged[ $key ] = array_key_exists( $key, $stored ) ? (bool) $stored[ $key ] : $default;
		}

		return $merged;
	}

	/**
	 * Whether a toggle is enabled.
	 *
	 * @param string $key Toggle key.
	 */
	public function enabled( string $key ): bool {
		$toggles = $this->toggles();
		$value   = isset( $toggles[ $key ] ) ? $toggles[ $key ] : false;

		/**
		 * Filters a DisputeGuard data-collection toggle.
		 *
		 * @param bool   $value Whether enabled.
		 * @param string $key   Toggle key.
		 */
		return (bool) apply_filters( 'disputeguard_setting_enabled', $value, $key );
	}

	/**
	 * Persist toggles (unknown keys are dropped).
	 *
	 * @param array<string, mixed> $values Raw values.
	 */
	public function save_toggles( array $values ): void {
		$clean = array();
		foreach ( array_keys( self::defaults() ) as $key ) {
			$clean[ $key ] = ! empty( $values[ $key ] );
		}
		update_option( self::OPTION_SETTINGS, $clean );
	}

	/**
	 * Source token.
	 */
	public function token(): string {
		return (string) get_option( self::OPTION_TOKEN, '' );
	}

	/**
	 * Signing secret used to verify runtime callbacks.
	 */
	public function signing_secret(): string {
		return (string) get_option( self::OPTION_SIGNING_SECRET, '' );
	}

	/**
	 * Whether the store has credentials.
	 */
	public function is_connected(): bool {
		return '' !== $this->token();
	}

	/**
	 * Store credentials. Secrets are never autoloaded.
	 *
	 * @param string $token          Source token (dg_live_… / dg_test_…).
	 * @param string $signing_secret Signing secret (whsec_…).
	 */
	public function save_credentials( string $token, string $signing_secret ): void {
		self::update_private_option( self::OPTION_TOKEN, $token );
		self::update_private_option( self::OPTION_SIGNING_SECRET, $signing_secret );
		self::update_private_option( self::OPTION_CONNECTED_AT, gmdate( 'c' ) );
	}

	/**
	 * Remove credentials and cached source data.
	 */
	public function clear_credentials(): void {
		delete_option( self::OPTION_TOKEN );
		delete_option( self::OPTION_SIGNING_SECRET );
		delete_option( self::OPTION_SOURCE );
		delete_option( self::OPTION_CONNECTED_AT );
		delete_transient( 'disputeguard_source_status' );
	}

	/**
	 * Cached source object from the last successful GET/PATCH /source.
	 *
	 * @return array<string, mixed>
	 */
	public function source(): array {
		$source = get_option( self::OPTION_SOURCE, array() );
		return is_array( $source ) ? $source : array();
	}

	/**
	 * Cache the source object.
	 *
	 * @param array<string, mixed> $source Source object.
	 */
	public function save_source( array $source ): void {
		self::update_private_option( self::OPTION_SOURCE, $source );
	}

	/**
	 * Record that a store manager agreed to send store data to DisputeGuard (who and when).
	 *
	 * @param int $user_id User who agreed.
	 */
	public function record_consent( int $user_id ): void {
		self::update_private_option(
			self::OPTION_CONSENT,
			array(
				'user_id' => $user_id,
				'at'      => gmdate( 'c' ),
				'version' => Config::version(),
			)
		);
	}

	/**
	 * The last recorded consent, or an empty array.
	 *
	 * @return array{user_id?: int, at?: string, version?: string}
	 */
	public function consent(): array {
		$consent = get_option( self::OPTION_CONSENT, array() );
		return is_array( $consent ) ? $consent : array();
	}

	/**
	 * When the store was connected (ISO-8601) or empty.
	 */
	public function connected_at(): string {
		return (string) get_option( self::OPTION_CONNECTED_AT, '' );
	}

	/**
	 * Update (or create) an option that must not be autoloaded.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 */
	public static function update_private_option( string $name, $value ): void {
		if ( false === get_option( $name, false ) ) {
			add_option( $name, $value, '', false );
			return;
		}
		update_option( $name, $value, false );
	}

	/**
	 * Mask a secret for display, e.g. "dg_live_…9f3a".
	 *
	 * @param string $secret Secret.
	 */
	public static function mask( string $secret ): string {
		if ( '' === $secret ) {
			return '';
		}
		$prefix = '';
		if ( preg_match( '/^([a-z]+_(?:live_|test_)?)/', $secret, $m ) ) {
			$prefix = $m[1];
		}
		return $prefix . '…' . substr( $secret, -4 );
	}
}
