<?php
/**
 * Creates and keeps the short link of each post.
 *
 * @package GuveShortLinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Short link lifecycle: create on publish, follow permalink changes, expose as shortlink.
 */
class GuveSL_Links {

	const META_URL         = '_guvesl_short_url';
	const META_LINK_ID     = '_guvesl_link_id';
	const META_DESTINATION = '_guvesl_destination';
	const META_ERROR       = '_guvesl_error';

	/**
	 * Hooks.
	 */
	public static function init() {
		/* After categories, tags and meta are saved, so the permalink is the final one. */
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_saved' ), 20, 4 );
		add_filter( 'pre_get_shortlink', array( __CLASS__, 'shortlink' ), 10, 4 );
	}

	/**
	 * Saved settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( 'guvesl_settings', array() );

		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'domain_id'   => 0,
				'domain_url'  => '',
				'alias'       => 'random',
				'post_types'  => array( 'post' ),
				'auto_create' => 1,
			)
		);
	}

	/**
	 * True when the site is connected and a domain is chosen.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		$settings = self::settings();
		return '' !== (string) get_option( 'guvesl_api_key', '' ) && '' !== (string) $settings['domain_url'];
	}

	/**
	 * Post types that get short links.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$settings = self::settings();
		return array_values( array_filter( (array) $settings['post_types'], 'post_type_exists' ) );
	}

	/**
	 * Short link of a post, or empty string.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function get( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_URL, true );
	}

	/**
	 * Post saved: create the short link on first publication, or point it to the new permalink.
	 *
	 * Runs on wp_after_insert_post, when categories are already set. On transition_post_status a post
	 * created through the REST API still has only the default category, and its permalink can change
	 * a moment later (for example /uncategorized/post/ becomes /news/post/).
	 *
	 * @param int          $post_id     Post id.
	 * @param WP_Post      $post        Post.
	 * @param bool         $update      Whether this is an update.
	 * @param WP_Post|null $post_before Post before the save, or null when new.
	 */
	public static function on_saved( $post_id, $post, $update, $post_before ) {
		unset( $update );

		if ( ! $post || 'publish' !== $post->post_status || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}

		if ( '' === self::get( $post_id ) ) {
			$settings       = self::settings();
			$just_published = ! $post_before || 'publish' !== $post_before->post_status;
			if ( ! empty( $settings['auto_create'] ) && $just_published ) {
				self::create( $post_id );
			}
			return;
		}

		self::sync_destination( $post_id );
	}

	/**
	 * Points the short link to the current permalink when it changed.
	 *
	 * @param int $post_id Post id.
	 */
	public static function sync_destination( $post_id ) {
		if ( ! self::is_ready() ) {
			return;
		}

		$link_id = (int) get_post_meta( $post_id, self::META_LINK_ID, true );
		if ( ! $link_id ) {
			return;
		}

		$destination = get_permalink( $post_id );
		if ( ! $destination || get_post_meta( $post_id, self::META_DESTINATION, true ) === $destination ) {
			return;
		}

		$result = ( new GuveSL_API() )->update_link_destination( $link_id, $destination );
		if ( ! is_wp_error( $result ) ) {
			update_post_meta( $post_id, self::META_DESTINATION, $destination );
		}
	}

	/**
	 * Creates the short link of a post if it does not have one.
	 *
	 * @param int $post_id Post id.
	 * @return string|WP_Error Short link.
	 */
	public static function create( $post_id ) {
		$existing = self::get( $post_id );
		if ( '' !== $existing ) {
			return $existing;
		}

		if ( ! self::is_ready() ) {
			return new WP_Error( 'guvesl_not_ready', __( 'Connect this site to Guve and choose a domain first.', 'guve-short-links' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error( 'guvesl_not_published', __( 'Only published content gets a short link.', 'guve-short-links' ) );
		}

		$settings    = self::settings();
		$destination = get_permalink( $post );
		$api         = new GuveSL_API();
		$alias       = '';

		if ( 'slug' === $settings['alias'] ) {
			$alias = substr( sanitize_title( $post->post_name ? $post->post_name : $post->post_title ), 0, 40 );
			$alias = trim( $alias, '-' );
		}

		$result = $api->create_link( $destination, (int) $settings['domain_id'], $alias );

		/* The alias may be taken or not allowed: fall back to a random one. */
		if ( is_wp_error( $result ) && '' !== $alias ) {
			$result = $api->create_link( $destination, (int) $settings['domain_id'] );
		}

		if ( is_wp_error( $result ) ) {
			update_post_meta( $post_id, self::META_ERROR, $result->get_error_message() );
			return $result;
		}

		if ( empty( $result['url'] ) || empty( $result['id'] ) ) {
			$error = new WP_Error( 'guvesl_bad_answer', __( 'Guve did not return the new link.', 'guve-short-links' ) );
			update_post_meta( $post_id, self::META_ERROR, $error->get_error_message() );
			return $error;
		}

		$short_url = trailingslashit( $settings['domain_url'] ) . $result['url'];

		update_post_meta( $post_id, self::META_URL, esc_url_raw( $short_url ) );
		update_post_meta( $post_id, self::META_LINK_ID, (int) $result['id'] );
		update_post_meta( $post_id, self::META_DESTINATION, $destination );
		delete_post_meta( $post_id, self::META_ERROR );

		return $short_url;
	}

	/**
	 * Uses the Guve link as the WordPress shortlink.
	 *
	 * @param false|string $return      Short-circuit value.
	 * @param int          $id          Post id or 0.
	 * @param string       $context     Context.
	 * @param bool         $allow_slugs Allow slugs.
	 * @return false|string
	 */
	public static function shortlink( $return, $id, $context, $allow_slugs ) {
		unset( $allow_slugs );

		if ( 'query' === $context && is_singular() ) {
			$id = get_queried_object_id();
		}

		if ( ! $id ) {
			return $return;
		}

		$short_url = self::get( $id );

		return '' !== $short_url ? $short_url : $return;
	}
}
