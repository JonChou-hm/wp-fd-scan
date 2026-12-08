<?php
/**
 * Bounded read-only Phase 2 collectors.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Collect minimum inventory without user identities, content or credentials.
 */
final class NWAB_Inventory {
	/**
	 * Read an integer parameter without coercing arrays or invalid strings.
	 *
	 * @param mixed $value Input value.
	 * @param int   $fallback Default value.
	 * @param int   $maximum Upper bound.
	 * @return int|false Valid integer or false.
	 */
	public static function number( $value, int $fallback, int $maximum ) {
		if ( null === $value ) {
			return $fallback;
		}
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return false;
		}
		if ( ! preg_match( '/^[1-9][0-9]{0,9}$/D', (string) $value ) || $value > $maximum ) {
			return false;
		}
		return (int) $value;
	}

	/**
	 * Bound and redact inventory text; omit emails as well as token/IP literals.
	 *
	 * @param mixed $value Scalar text.
	 * @return string Safe bounded text.
	 */
	private static function text( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = preg_replace( '/[^\s<>]+@[^\s<>]+/', '[redacted-email]', $value );
		return NWAB_Sanitizer::truncate( NWAB_Sanitizer::redact( $value ), 191 );
	}

	/**
	 * Collect installed ordinary plugins; omit author, URLs and descriptions.
	 *
	 * @param int $limit Maximum returned records.
	 * @return array Bounded list.
	 */
	public static function plugins( int $limit ): array {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();
		ksort( $plugins );
		$items = array();
		foreach ( array_slice( $plugins, 0, $limit, true ) as $file => $plugin ) {
			$items[] = array(
				'plugin'  => self::text( $file ),
				'name'    => self::text( $plugin['Name'] ?? '' ),
				'version' => self::text( $plugin['Version'] ?? '' ),
				'active'  => is_plugin_active( $file ),
			);
		}
		return array(
			'items'     => $items,
			'limit'     => $limit,
			'truncated' => count( $plugins ) > $limit,
		);
	}

	/**
	 * Return only the active theme, without author or filesystem paths.
	 *
	 * @return array Active theme metadata.
	 */
	public static function theme(): array {
		$theme = wp_get_theme();
		return array(
			'stylesheet' => self::text( $theme->get_stylesheet() ),
			'template'   => self::text( $theme->get_template() ),
			'name'       => self::text( $theme->get( 'Name' ) ),
			'version'    => self::text( $theme->get( 'Version' ) ),
		);
	}

	/**
	 * Read stored schedules without invoking scheduling or callbacks.
	 *
	 * @param int $limit Maximum returned events.
	 * @return array Bounded event list, never including arguments or event keys.
	 */
	public static function cron( int $limit ): array {
		$cron  = get_option( 'cron', array() );
		$items = array();
		foreach ( is_array( $cron ) ? $cron : array() as $timestamp => $hooks ) {
			if ( ! is_numeric( $timestamp ) || ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $events ) {
				if ( ! is_array( $events ) ) {
					continue;
				}
				foreach ( $events as $event ) {
					if ( ! is_array( $event ) ) {
						continue;
					}
					if ( count( $items ) === $limit ) {
						return array(
							'items'     => $items,
							'limit'     => $limit,
							'truncated' => true,
						);
					}
					$items[] = array(
						'hook'         => self::text( $hook ),
						'schedule'     => self::text( $event['schedule'] ?? '' ),
						'next_run_utc' => gmdate( 'Y-m-d\TH:i:s\Z', (int) $timestamp ),
					);
				}
			}
		}
		return array(
			'items'     => $items,
			'limit'     => $limit,
			'truncated' => false,
		);
	}

	/**
	 * Read a fixed allowlist with typed values; no arbitrary option lookup.
	 *
	 * @param string|null $key Optional single allowlisted key.
	 * @return array|WP_Error Allowed settings or fixed rejection.
	 */
	public static function options( ?string $key ) {
		$limits = array(
			'blog_public'    => 1,
			'start_of_week'  => 6,
			'posts_per_page' => 100,
		);
		if ( null !== $key && ! array_key_exists( $key, $limits ) ) {
			return self::invalid();
		}
		$values = array();
		foreach ( $limits as $name => $maximum ) {
			if ( null !== $key && $key !== $name ) {
				continue;
			}
			$value           = get_option( $name, null );
			$valid           = ( is_int( $value ) || is_string( $value ) ) && preg_match( '/^[0-9]{1,3}$/D', (string) $value ) && $value <= $maximum;
			$values[ $name ] = $valid ? (int) $value : null;
		}
		return array( 'values' => $values );
	}

	/**
	 * Use a public-content boundary independent of the logged-in WP user.
	 *
	 * @param WP_Post $post Candidate post.
	 * @return bool Public standard content only.
	 */
	private static function visible( WP_Post $post ): bool {
		return in_array( $post->post_type, array( 'post', 'page' ), true ) && 'publish' === $post->post_status && '' === $post->post_password && is_post_publicly_viewable( $post );
	}

	/**
	 * Return metadata only: no body, excerpt, author, GUID or URL.
	 *
	 * @param WP_Post $post Public post.
	 * @return array Minimal post record.
	 */
	private static function record( WP_Post $post ): array {
		return array(
			'id'           => (int) $post->ID,
			'type'         => $post->post_type,
			'title'        => self::text( $post->post_title ),
			'date_gmt'     => $post->post_date_gmt,
			'modified_gmt' => $post->post_modified_gmt,
		);
	}

	/**
	 * Paginate only public posts/pages, excluding protected rows in SQL.
	 *
	 * @param int $page Page number.
	 * @param int $limit Page size.
	 * @return array Bounded records; no private totals.
	 */
	public static function posts( int $page, int $limit ): array {
		$query = new WP_Query(
			array(
				'post_type'              => array( 'post', 'page' ),
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => $limit + 1,
				'offset'                 => ( $page - 1 ) * $limit,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( self::visible( $post ) ) {
				$items[] = self::record( $post );
			}
		}
		return array(
			'items'    => array_slice( $items, 0, $limit ),
			'page'     => $page,
			'per_page' => $limit,
			'has_more' => count( $items ) > $limit,
		);
	}

	/**
	 * Fetch one public record or its explicit, numeric-only meta allowlist.
	 *
	 * @param int         $id Post identifier.
	 * @param bool        $meta Whether to return safe meta instead.
	 * @param string|null $key Optional single meta key.
	 * @return array|WP_Error Public record or generic missing/invalid error.
	 */
	public static function post( int $id, bool $meta, ?string $key ) {
		if ( $meta && null !== $key && '_thumbnail_id' !== $key ) {
			return self::invalid();
		}
		$post = get_post( $id );
		if ( ! $post instanceof WP_Post || ! self::visible( $post ) ) {
			return new WP_Error( 'nwab_not_found', __( 'Record not found.', 'neutrope-agent-bridge' ), array( 'status' => 404 ) );
		}
		if ( ! $meta ) {
			return self::record( $post );
		}
		$value = get_post_meta( $id, '_thumbnail_id', true );
		$value = self::number( $value, 0, 2147483647 );
		return array(
			'id'     => $id,
			'values' => array( '_thumbnail_id' => false === $value ? null : $value ),
		);
	}

	/**
	 * Reject unsupported keys and malformed query values without echoing input.
	 *
	 * @return WP_Error Fixed safe input error.
	 */
	public static function invalid(): WP_Error {
		return new WP_Error( 'nwab_invalid_input', __( 'Invalid request parameters.', 'neutrope-agent-bridge' ), array( 'status' => 400 ) );
	}
}
