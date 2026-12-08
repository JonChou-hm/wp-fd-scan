<?php
/**
 * Read-only legacy installation detection.
 *
 * @package Logo_Rescue
 */

defined( 'ABSPATH' ) || exit;

class Logo_Rescue_Legacy_Detector {
	/** Known fragments used by historical free-plugin directory/file names. */
	const PLUGIN_FRAGMENTS = array( 'wp-logo-showcase-responsive-slider-slider', 'wp-logo-showcase-responsive-slider' );

	/** @var array<int,array<string,mixed>>|null */
	private $shortcode_locations;
	/**
	 * Request-level destination-meta detection result.
	 *
	 * @var bool|null
	 */
	private $has_destination_meta;

	/** @return bool */
	public function legacy_plugin_active() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		foreach ( $active as $plugin ) {
			foreach ( self::PLUGIN_FRAGMENTS as $fragment ) {
				if ( false !== strpos( (string) $plugin, $fragment ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Another shortcode owner is a conflict; Logo Rescue's exact callback is not. */
	public function has_shortcode_conflict() {
		if ( $this->legacy_plugin_active() ) {
			return true;
		}
		if ( ! shortcode_exists( 'logoshowcase' ) ) {
			return false;
		}

		global $shortcode_tags;
		$callback = isset( $shortcode_tags['logoshowcase'] ) ? $shortcode_tags['logoshowcase'] : null;
		return ! class_exists( 'Logo_Rescue_Shortcode' ) || ! Logo_Rescue_Shortcode::owns_callback( $callback );
	}

	/** @return int */
	public function logo_count() {
		$counts = wp_count_posts( Logo_Rescue_Legacy_Repository::POST_TYPE );
		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	/** @return int */
	public function category_count() {
		$count = wp_count_terms( array( 'taxonomy' => Logo_Rescue_Legacy_Repository::TAXONOMY, 'hide_empty' => false ) );
		return is_wp_error( $count ) ? 0 : (int) $count;
	}

	/** @return bool */
	public function has_destination_meta() {
		if ( null !== $this->has_destination_meta ) {
			return $this->has_destination_meta;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only, prepared existence check across all post statuses; result is memoized for this request.
		$value                      = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s LIMIT 1",
				Logo_Rescue_Legacy_Repository::LINK_META,
				Logo_Rescue_Legacy_Repository::POST_TYPE
			)
		);
		$this->has_destination_meta = null !== $value;
		return $this->has_destination_meta;
	}

	/** Count published content containing the shortcode, with a bounded scan. */
	public function shortcode_usage_count() {
		return count( $this->shortcode_locations() );
	}

	/**
	 * Return confidently detected, bounded shortcode locations.
	 *
	 * This intentionally covers conventional published post content only.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function shortcode_locations() {
		if ( null !== $this->shortcode_locations ) {
			return $this->shortcode_locations;
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'any',
				'post_status'            => 'publish',
				's'                      => '[logoshowcase',
				'posts_per_page'         => 500,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$this->shortcode_locations = array();
		foreach ( $query->posts as $post ) {
			if ( ! has_shortcode( $post->post_content, 'logoshowcase' ) ) {
				continue;
			}
			$this->shortcode_locations[] = array(
				'id'        => (int) $post->ID,
				'title'     => get_the_title( $post ),
				'post_type' => (string) $post->post_type,
				'status'    => (string) $post->post_status,
			);
		}

		return $this->shortcode_locations;
	}

	/** @return array<string,mixed> */
	public function report() {
		$conflict = $this->has_shortcode_conflict();
		$count    = $this->logo_count();
		return array(
			'legacy_plugin_active' => $this->legacy_plugin_active(),
			'logo_count'           => $count,
			'category_count'       => $this->category_count(),
			'has_destination_meta' => $this->has_destination_meta(),
			'shortcode_usages'     => $this->shortcode_usage_count(),
			'conflict'             => $conflict,
			'status'               => $conflict ? 'conflict' : ( $count > 0 ? 'available' : 'no-data' ),
			'confidence'           => $count > 0 ? 'high' : 'low',
		);
	}
}
