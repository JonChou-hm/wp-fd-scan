<?php
/**
 * Persist per-post issue status (dismissed/resolved).
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Issue_Status {

	public const META_KEY = '_boorsuc_seo_issue_status';

	public const STATUS_OPEN     = 'open';
	public const STATUS_DISMISSED = 'dismissed';
	public const STATUS_RESOLVED = 'resolved';

	/**
	 * @param int $post_id
	 * @return array<string, string> Map: issue_code => status
	 */
	public static function get_map( int $post_id ): array {
		$raw = get_post_meta( $post_id, self::META_KEY, true );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$map = array();
		foreach ( $raw as $code => $status ) {
			$code   = sanitize_key( (string) $code );
			$status = self::normalize_status( (string) $status );
			if ( '' !== $code ) {
				$map[ $code ] = $status;
			}
		}

		return $map;
	}

	/**
	 * @param int    $post_id
	 * @param string $issue_code
	 * @param string $status
	 */
	public static function set( int $post_id, string $issue_code, string $status ): void {
		if ( $post_id <= 0 ) {
			return;
		}

		$issue_code = sanitize_key( $issue_code );
		if ( '' === $issue_code ) {
			return;
		}

		$map          = self::get_map( $post_id );
		$map[ $issue_code ] = self::normalize_status( $status );

		update_post_meta( $post_id, self::META_KEY, $map );
	}

	/**
	 * @param string $status
	 * @return string
	 */
	public static function normalize_status( string $status ): string {
		$status = strtolower( trim( $status ) );

		if ( in_array( $status, array( self::STATUS_DISMISSED, self::STATUS_RESOLVED ), true ) ) {
			return $status;
		}

		return self::STATUS_OPEN;
	}

	/**
	 * @param array<int, array<string, mixed>> $issues
	 * @param array<string, string>           $status_map
	 * @return array<int, array<string, mixed>>
	 */
	public static function with_status( array $issues, array $status_map ): array {
		$out = array();

		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}

			$code   = sanitize_key( (string) ( $issue['code'] ?? '' ) );
			$status = $status_map[ $code ] ?? self::STATUS_OPEN;

			$issue['status'] = $status;
			$out[]           = $issue;
		}

		return $out;
	}

	/**
	 * Issues that still reduce SEO Health (open and left unsolved; not marked resolved).
	 *
	 * @param array<int, array<string, mixed>> $issues
	 * @return array<int, array<string, mixed>>
	 */
	public static function affects_score( array $issues ): array {
		return array_values(
			array_filter(
				$issues,
				static function ( $issue ): bool {
					if ( ! is_array( $issue ) ) {
						return false;
					}

					$status = (string) ( $issue['status'] ?? self::STATUS_OPEN );

					return self::STATUS_RESOLVED !== $status;
				}
			)
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $issues
	 * @return array<int, array<string, mixed>>
	 */
	public static function open_only( array $issues ): array {
		return array_values(
			array_filter(
				$issues,
				static function ( $issue ): bool {
					return is_array( $issue ) && ( (string) ( $issue['status'] ?? self::STATUS_OPEN ) ) === self::STATUS_OPEN;
				}
			)
		);
	}
}

