<?php
/**
 * Daily image data provider.
 *
 * @package ODOI_Daily_Image_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Daily image data class.
 */
class ODOI_Daily_Image_Data {
	/**
	 * Settings option key.
	 *
	 * @var string
	 */
	const SETTINGS_OPTION = 'odoi_settings';

	/**
	 * Cache buster option key.
	 *
	 * @var string
	 */
	const CACHE_BUSTER_OPTION = 'odoi_cache_buster';

	/**
	 * Get plugin settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_settings() {
		$defaults = array(
			'font_size'       => 18,
			'text_color'      => '#222222',
			'background_color'=> '#ffffff',
			'random_mode'     => 0,
			'random_fallback' => 0,
		);

		$settings = get_option( self::SETTINGS_OPTION, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, $defaults );
	}

	/**
	 * Get output style values.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_style_settings() {
		$settings = self::get_settings();

		return array(
			'font_size'        => absint( $settings['font_size'] ),
			'text_color'       => sanitize_hex_color( $settings['text_color'] ) ?: '#222222',
			'background_color' => sanitize_hex_color( $settings['background_color'] ) ?: '#ffffff',
		);
	}

	/**
	 * Increment cache buster.
	 *
	 * @return void
	 */
	public static function bump_cache_buster() {
		$current = (int) get_option( self::CACHE_BUSTER_OPTION, 1 );
		update_option( self::CACHE_BUSTER_OPTION, $current + 1, false );
	}

	/**
	 * Get image data for rendering.
	 *
	 * @param int $forced_post_id Optional forced post ID.
	 * @return array<string,mixed>
	 */
	public static function get_image_data( $forced_post_id = 0 ) {
		$forced_post_id = absint( $forced_post_id );

		if ( $forced_post_id > 0 ) {
			return self::build_data_from_post( $forced_post_id );
		}

		$settings     = self::get_settings();
		$today        = current_time( 'Y-m-d' );
		$cache_buster = (int) get_option( self::CACHE_BUSTER_OPTION, 1 );
		$cache_key    = 'odoi_daily_image_' . md5( $today . '|' . $cache_buster . '|' . (int) $settings['random_mode'] . '|' . (int) $settings['random_fallback'] );
		$cached       = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$post_id = 0;

		if ( ! empty( $settings['random_mode'] ) ) {
			$post_id = self::get_random_post_id();
		} else {
			$post_id = self::get_latest_post_id_until( $today );

			if ( ! $post_id && ! empty( $settings['random_fallback'] ) ) {
				$post_id = self::get_random_post_id();
			}
		}

		$data = self::build_data_from_post( $post_id );

		set_transient( $cache_key, $data, MINUTE_IN_SECONDS * 15 );

		return $data;
	}

	/**
	 * Get latest post by date <= today.
	 *
	 * @param string $today Date string.
	 * @return int
	 */
	private static function get_latest_post_id_until( $today ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'odoi_daily_image',
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'orderby'                => 'meta_value',
				'order'                  => 'DESC',
				'meta_key'               => 'odoi_image_date',
				'meta_type'              => 'DATE',
				'meta_query'             => array(
					array(
						'key'     => 'odoi_image_date',
						'value'   => $today,
						'compare' => '<=',
						'type'    => 'DATE',
					),
				),
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $query->posts ) ) {
			return 0;
		}

		return (int) $query->posts[0];
	}

	/**
	 * Get random post ID.
	 *
	 * @return int
	 */
	private static function get_random_post_id() {
		$query = new WP_Query(
			array(
				'post_type'              => 'odoi_daily_image',
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'orderby'                => 'rand',
				'meta_query'             => array(
					array(
						'key'     => 'odoi_image_id',
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $query->posts ) ) {
			return 0;
		}

		return (int) $query->posts[0];
	}

	/**
	 * Build payload from post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>
	 */
	private static function build_data_from_post( $post_id ) {
		$post_id = absint( $post_id );

		if ( ! $post_id ) {
			return self::empty_data();
		}

		$image_id = absint( get_post_meta( $post_id, 'odoi_image_id', true ) );
		$image    = wp_get_attachment_image_src( $image_id, 'large' );

		if ( empty( $image[0] ) ) {
			return self::empty_data();
		}

		return array(
			'post_id'      => $post_id,
			'image_id'     => $image_id,
			'image_url'    => esc_url_raw( $image[0] ),
			'image_alt'    => sanitize_text_field( get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ),
			'date'         => sanitize_text_field( get_post_meta( $post_id, 'odoi_image_date', true ) ),
			'title'        => sanitize_text_field( get_post_meta( $post_id, 'odoi_image_title', true ) ),
			'description'  => wp_kses_post( get_post_meta( $post_id, 'odoi_image_description', true ) ),
			'has_content'  => true,
		);
	}

	/**
	 * Empty payload.
	 *
	 * @return array<string,mixed>
	 */
	private static function empty_data() {
		return array(
			'post_id'      => 0,
			'image_id'     => 0,
			'image_url'    => '',
			'image_alt'    => '',
			'date'         => '',
			'title'        => '',
			'description'  => '',
			'has_content'  => false,
		);
	}
}
