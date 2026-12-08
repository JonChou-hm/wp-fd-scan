<?php
/**
 * The site's connection to UPGeoSEO.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * One option, upgeoseo_connection, not autoloaded, holds the connection:
 * - the backend's site ID and the site token;
 * - the Search Console property and the plan;
 * - the home URL it was made for, when it was made, and its status.
 *
 * The token leaves this class only as the Authorization header that Api sends. Everything else reads public_view().
 * A connection made for another home URL is stale (a migration, or a staging copy of the database): the plugin then
 * calls nothing and never revokes it, so a staging clone cannot report its URLs, or disconnect, in the name of the
 * production site.
 */
final class Connection {

	/**
	 * Option name.
	 */
	const OPTION = 'upgeoseo_connection';

	/**
	 * Status of a working connection.
	 */
	const STATUS_OK = 'ok';

	/**
	 * Status after the backend refused the token (HTTP 401).
	 */
	const STATUS_UNAUTHORIZED = 'unauthorized';

	/**
	 * Status shown for a connection made for another home URL.
	 */
	const STATUS_STALE = 'stale';

	/**
	 * The stored connection, complete and typed, or null.
	 *
	 * @return array{site_id: string, token: string, property: string, plan: string, home_url: string, connected_at: int, status: string}|null
	 */
	public static function get(): ?array {
		$value = get_option( self::OPTION );
		if ( ! is_array( $value ) || empty( $value['site_id'] ) || empty( $value['token'] ) ) {
			return null;
		}
		return array(
			'site_id'      => (string) $value['site_id'],
			'token'        => (string) $value['token'],
			'property'     => isset( $value['property'] ) ? (string) $value['property'] : '',
			'plan'         => isset( $value['plan'] ) ? (string) $value['plan'] : '',
			'home_url'     => isset( $value['home_url'] ) ? (string) $value['home_url'] : '',
			'connected_at' => isset( $value['connected_at'] ) ? (int) $value['connected_at'] : 0,
			'status'       => isset( $value['status'] ) ? (string) $value['status'] : self::STATUS_OK,
		);
	}

	/**
	 * Stores a new connection for the current home URL. The option is not autoloaded: only cron jobs, REST calls and
	 * the plugin's own screens read it.
	 *
	 * @param string $site_id  The backend's site ID.
	 * @param string $token    The site token.
	 * @param string $property The Search Console property.
	 * @param string $plan     The plan the backend reports.
	 */
	public static function save( string $site_id, string $token, string $property, string $plan ): void {
		delete_option( self::OPTION );
		add_option(
			self::OPTION,
			array(
				'site_id'      => $site_id,
				'token'        => $token,
				'property'     => $property,
				'plan'         => $plan,
				'home_url'     => self::current_home(),
				'connected_at' => time(),
				'status'       => self::STATUS_OK,
			),
			'',
			false
		);
	}

	/**
	 * Marks the connection as refused by the backend. Nothing calls the API again until the site reconnects.
	 */
	public static function mark_unauthorized(): void {
		$value = get_option( self::OPTION );
		if ( is_array( $value ) ) {
			$value['status'] = self::STATUS_UNAUTHORIZED;
			update_option( self::OPTION, $value, false );
		}
	}

	/**
	 * Updates the plan the backend reports.
	 *
	 * @param string $plan Plan.
	 */
	public static function set_plan( string $plan ): void {
		$plan  = Plans::normalize( $plan );
		$value = get_option( self::OPTION );
		if ( is_array( $value ) && ( $value['plan'] ?? '' ) !== $plan ) {
			$value['plan'] = $plan;
			update_option( self::OPTION, $value, false );
		}
	}

	/**
	 * Forgets the connection.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Whether a connection is stored, whatever its status.
	 */
	public static function is_connected(): bool {
		return null !== self::get();
	}

	/**
	 * Whether the plugin may call the API: connected, not refused, and made for this home URL.
	 */
	public static function is_usable(): bool {
		$connection = self::get();
		return null !== $connection && self::STATUS_OK === $connection['status'] && ! self::is_stale( $connection );
	}

	/**
	 * Whether a connection was made for another home URL.
	 *
	 * @param array{home_url: string} $connection The connection.
	 */
	public static function is_stale( array $connection ): bool {
		return self::normalize( $connection['home_url'] ) !== self::normalize( self::current_home() );
	}

	/**
	 * The site's home URL, without a trailing slash.
	 */
	public static function current_home(): string {
		return untrailingslashit( home_url( '/' ) );
	}

	/**
	 * What screens, the REST API and WP-CLI may show: everything but the token.
	 *
	 * @return array<string, mixed>
	 */
	public static function public_view(): array {
		$connection = self::get();
		if ( null === $connection ) {
			return array( 'connected' => false );
		}
		return array(
			'connected'    => true,
			'site_id'      => $connection['site_id'],
			'property'     => $connection['property'],
			'plan'         => $connection['plan'],
			'home_url'     => $connection['home_url'],
			'connected_at' => $connection['connected_at'],
			'status'       => self::is_stale( $connection ) ? self::STATUS_STALE : $connection['status'],
		);
	}

	/**
	 * A URL compared without case and trailing slash.
	 *
	 * @param string $url URL.
	 */
	private static function normalize( string $url ): string {
		return strtolower( untrailingslashit( $url ) );
	}
}
