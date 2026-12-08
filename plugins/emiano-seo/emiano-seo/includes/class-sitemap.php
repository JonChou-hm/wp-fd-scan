<?php
/**
 * Extends WordPress core XML sitemaps.
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Core sitemap settings and filters. */
class EMIANO_SEO_Sitemap {
	/**
	 * Whether unfiltered choices are being collected.
	 *
	 * @var bool
	 */
	private static $listing = false;

	/** Register core sitemap filters. */
	public function __construct() {
		add_filter( 'wp_sitemaps_post_types', array( $this, 'post_types' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'taxonomies' ) );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'posts_query_args' ) );
		add_filter( 'wp_sitemaps_posts_entry', array( $this, 'post_entry' ), 10, 2 );
	}

	/** Return core choices before applying this plugin's selections.
	 * @param string $group Either post_types or taxonomies.
	 * @return array
	 */
	public static function choices( $group ) {
		$provider = 'post_types' === $group ? new WP_Sitemaps_Posts() : new WP_Sitemaps_Taxonomies();
		$previous = self::$listing;
		self::$listing = true;
		try {
			return $provider->get_object_subtypes();
		} finally {
			self::$listing = $previous;
		}
	}

	/** Filter selected post types.
	 * @param array $types Core post types.
	 * @return array
	 */
	public function post_types( $types ) {
		return $this->selected( $types, 'sitemap_post_types' );
	}

	/** Filter selected taxonomies.
	 * @param array $types Core taxonomies.
	 * @return array
	 */
	public function taxonomies( $types ) {
		return $this->selected( $types, 'sitemap_taxonomies' );
	}

	/** Apply saved selections, retaining all types when not saved.
	 * @param array  $types Core objects keyed by name.
	 * @param string $key Settings key.
	 * @return array
	 */
	private function selected( $types, $key ) {
		$settings = EMIANO_SEO_Settings::get();
		if ( self::$listing ) {
			return $types;
		}
		if ( isset( $settings[ $key ] ) ) {
			$types = array_intersect_key( $types, array_flip( $settings[ $key ] ) );
		}
		foreach ( $types as $name => $object ) {
			$type = 'sitemap_post_types' === $key ? ( in_array( $name, array( 'post', 'page' ), true ) ? $name : 'pt_' . $name ) : ( in_array( $name, array( 'category', 'post_tag' ), true ) ? $name : 'tax_' . $name );
			if ( in_array( (string) $type, array_map( 'strval', $settings['robots_noindex'] ), true ) ) {
				unset( $types[ $name ] );
			}
		}
		return $types;
	}

	/** Optionally disable the users provider.
	 * @param WP_Sitemaps_Provider|false $provider Core provider.
	 * @param string                     $name Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public function provider( $provider, $name ) {
		$settings = EMIANO_SEO_Settings::get();
		return 'users' === $name && ( ! $settings['sitemap_users'] || in_array( 'author', array_map( 'strval', $settings['robots_noindex'] ), true ) ) ? false : $provider;
	}

	/** Return the saved noindex post IDs.
	 * @return int[]
	 */
	public static function noindex_ids() {
		$ids = get_option( 'emiano_seo_noindex_ids', array() );
		return is_array( $ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ) : array();
	}

	/** Update an individual post's membership after saving its metadata.
	 * @param int  $post_id Post ID.
	 * @param bool $noindex Whether the post is hidden.
	 */
	public static function update_noindex_id( $post_id, $noindex ) {
		$ids = self::noindex_ids();
		$ids = array_values( array_diff( $ids, array( (int) $post_id ) ) );
		if ( $noindex ) {
			$ids[] = (int) $post_id;
		}
		update_option( 'emiano_seo_noindex_ids', $ids, false );
	}

	/** Verify only saved IDs when the Sitemap settings screen is displayed.
	 * @return int Number of removed IDs.
	 */
	public static function check_noindex_ids() {
		$ids = self::noindex_ids();
		if ( ! $ids ) {
			return 0;
		}
		update_meta_cache( 'post', $ids );
		$verified = array();
		foreach ( $ids as $post_id ) {
			if ( '1' === get_post_meta( $post_id, '_emiano_seo_noindex', true ) ) {
				$verified[] = $post_id;
			}
		}
		update_option( 'emiano_seo_noindex_ids', $verified, false );
		return count( $ids ) - count( $verified );
	}

	/** Exclude individually hidden posts from entries and page counts.
	 * @param array $args Core post query arguments.
	 * @return array
	 */
	public function posts_query_args( $args ) {
		$ids = self::noindex_ids();
		if ( $ids ) {
			$excluded = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			// Used only for sitemap queries to exclude the small number of individually noindexed posts.
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			$args['post__not_in'] = array_values( array_unique( array_merge( $excluded, $ids ) ) );
		}
		return $args;
	}

	/** Add lastmod to individual posts only.
	 * @param array   $entry Sitemap entry.
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	public function post_entry( $entry, $post ) {
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			return $entry;
		}
		$settings = EMIANO_SEO_Settings::get();
		if ( 'modified' === $settings['sitemap_lastmod'] ) {
			$lastmod = get_post_modified_time( 'c', false, $post );
			if ( $lastmod ) {
				$entry['lastmod'] = $lastmod;
			}
			return $entry;
		}
		unset( $entry['lastmod'] );
		if ( '' === $settings['sitemap_lastmod_field'] ) {
			return $entry;
		}
		$value = get_post_meta( $post->ID, $settings['sitemap_lastmod_field'], true );
		if ( ! is_string( $value ) || '' === $value ) {
			return $entry;
		}
		foreach ( array( 'Y-m-d', 'Y-m-d H:i:s', 'Ymd' ) as $format ) {
			$date = DateTimeImmutable::createFromFormat( '!' . $format, $value, wp_timezone() );
			$errors = DateTimeImmutable::getLastErrors();
			if ( $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( $format ) === $value ) {
				$entry['lastmod'] = $date->format( 'c' );
				break;
			}
		}
		return $entry;
	}
}
