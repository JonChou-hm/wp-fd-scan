<?php
/**
 * The plan UPGeoSEO reports for the site, and what it includes.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * The plan comes only from the backend (GET /v1/sites/{id}): the plugin shows it and never enforces it. Plans are
 * free, pro and agency; the legacy "paid" counts as pro, and anything unknown as free. Payment happens on
 * app.upgeoseo.com: the plugin only opens the upgrade URL the backend reports, and only when it is https on that host.
 */
final class Plans {

	const FREE   = 'free';
	const PRO    = 'pro';
	const AGENCY = 'agency';

	/**
	 * The only host an upgrade URL may point to.
	 */
	const UPGRADE_HOST = 'app.upgeoseo.com';

	/**
	 * The notes the backend may attach to a plan.
	 */
	const NOTES = array( 'agency_full', 'payment_past_due' );

	/**
	 * The limits kept from plan_limits, with their kind: int, string or list.
	 */
	const LIMITS = array(
		'initial_pass'                 => 'string',
		'inspections_per_day'          => 'int',
		'check_now_per_day'            => 'int',
		'visibility'                   => 'string',
		'visibility_prompts'           => 'int',
		'visibility_engines'           => 'list',
		'visibility_snapshots_per_30d' => 'int',
		'competitors'                  => 'int',
		'alerts'                       => 'list',
	);

	/**
	 * A plan value as the plugin uses it.
	 *
	 * @param mixed $plan Plan from the backend.
	 */
	public static function normalize( $plan ): string {
		$plan = is_string( $plan ) ? sanitize_key( $plan ) : '';
		if ( 'paid' === $plan ) {
			return self::PRO;
		}
		return in_array( $plan, array( self::PRO, self::AGENCY ), true ) ? $plan : self::FREE;
	}

	/**
	 * The plan's name for people.
	 *
	 * @param string $plan Normalized plan.
	 */
	public static function label( string $plan ): string {
		$labels = array(
			self::FREE   => __( 'Free', 'upgeoseo' ),
			self::PRO    => __( 'Pro', 'upgeoseo' ),
			self::AGENCY => __( 'Agency', 'upgeoseo' ),
		);
		return $labels[ self::normalize( $plan ) ];
	}

	/**
	 * Whether a URL may be opened as the upgrade page: https on app.upgeoseo.com.
	 *
	 * @param mixed $url URL.
	 */
	public static function is_upgrade_url( $url ): bool {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		return is_array( $parts )
			&& 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) )
			&& self::UPGRADE_HOST === strtolower( (string) ( $parts['host'] ?? '' ) )
			&& ! isset( $parts['user'], $parts['pass'] )
			&& ! isset( $parts['port'] );
	}

	/**
	 * The plan fields kept from GET /v1/sites/{id}: plan, limits, notes, the upgrade URL and the visibility dates.
	 * Fields the backend does not report yet stay out, so screens can hide what is not available.
	 *
	 * @param array<string, mixed> $body Response body.
	 * @return array<string, mixed>
	 */
	public static function from_site( array $body ): array {
		$out = array( 'plan' => self::normalize( $body['plan'] ?? '' ) );
		if ( isset( $body['plan_limits'] ) && is_array( $body['plan_limits'] ) ) {
			$out['plan_limits'] = self::limits( $body['plan_limits'] );
		}
		if ( isset( $body['plan_notes'] ) && is_array( $body['plan_notes'] ) ) {
			$out['plan_notes'] = array_values( array_intersect( self::NOTES, $body['plan_notes'] ) );
		}
		if ( array_key_exists( 'upgrade_url', $body ) ) {
			$out['upgrade_url'] = self::is_upgrade_url( $body['upgrade_url'] ) ? esc_url_raw( (string) $body['upgrade_url'] ) : '';
		}
		if ( isset( $body['visibility'] ) && is_array( $body['visibility'] ) ) {
			$visibility = array();
			foreach ( array( 'latest_run_id', 'next_snapshot_at', 'next_run_at' ) as $key ) {
				$value              = $body['visibility'][ $key ] ?? '';
				$visibility[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : '';
			}
			$out['visibility'] = $visibility;
		}
		return $out;
	}

	/**
	 * The known limits, typed.
	 *
	 * @param array<string, mixed> $limits plan_limits.
	 * @return array<string, mixed>
	 */
	private static function limits( array $limits ): array {
		$out = array();
		foreach ( self::LIMITS as $key => $kind ) {
			if ( ! array_key_exists( $key, $limits ) ) {
				continue;
			}
			$value = $limits[ $key ];
			if ( 'int' === $kind && is_numeric( $value ) ) {
				$out[ $key ] = max( 0, (int) $value );
			} elseif ( 'string' === $kind && is_string( $value ) ) {
				$out[ $key ] = sanitize_key( $value );
			} elseif ( 'list' === $kind && is_array( $value ) ) {
				$out[ $key ] = array_values( array_filter( array_map( 'sanitize_key', array_filter( $value, 'is_string' ) ) ) );
			}
		}
		return $out;
	}
}
