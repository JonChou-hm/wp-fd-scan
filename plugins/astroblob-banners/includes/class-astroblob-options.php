<?php
/**
 * Option names, allowlists and accessors shared by the whole plugin.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Central place for stored settings and the values they may take.
 */
final class Astroblob_Options {

	/**
	 * Main settings option (array).
	 */
	const OPTION = 'astroblob_settings';

	/**
	 * Last successful API response (array, never expires).
	 */
	const LAST_GOOD_OPTION = 'astroblob_clubs_last_good';

	/**
	 * Cached API response (transient, 12 hours).
	 */
	const CACHE_TRANSIENT = 'astroblob_clubs_cache';

	/**
	 * Last API error message (transient).
	 */
	const ERROR_TRANSIENT = 'astroblob_api_error';

	/**
	 * Value used for "No association (AstroBlob)".
	 */
	const DEFAULT_CLUB = 'default';

	/**
	 * Link used when nothing has been configured yet.
	 */
	const FALLBACK_GO_URL = 'https://www.club.astroblob.com/go';

	/**
	 * Gallery lists, last good copy per (club, sort, period, limit) (array, never expires).
	 */
	const GALLERY_LISTS_OPTION = 'astroblob_gallery_lists';

	/**
	 * Prefix of the gallery list transients (fresh copy, 1 hour).
	 */
	const GALLERY_TRANSIENT_PREFIX = 'astroblob_gallery_';

	/**
	 * Folder inside wp-content/uploads that holds the local gallery images.
	 */
	const GALLERY_DIR = 'astroblob-gallery';

	/**
	 * Allowed banner formats.
	 *
	 * @return string[]
	 */
	public static function formats() {
		return array( 'horizontal', 'square', 'vertical', 'button', 'card' );
	}

	/**
	 * Allowed themes.
	 *
	 * @return string[]
	 */
	public static function themes() {
		return array( 'dark', 'light', 'auto' );
	}

	/**
	 * Allowed alignments.
	 *
	 * @return string[]
	 */
	public static function alignments() {
		return array( 'left', 'center', 'right' );
	}

	/**
	 * Human readable labels for fonts.
	 *
	 * @return array<string,string>
	 */
	public static function font_labels() {
		return array(
			'site'   => __( 'Website font', 'astroblob-banners' ),
			'system' => __( 'System font (AstroBlob style)', 'astroblob-banners' ),
		);
	}

	/**
	 * Allowed fonts.
	 *
	 * @return string[]
	 */
	public static function fonts() {
		return array_keys( self::font_labels() );
	}

	/**
	 * Human readable labels for text sizes.
	 *
	 * @return array<string,string>
	 */
	public static function text_size_labels() {
		return array(
			'normal' => __( 'Normal', 'astroblob-banners' ),
			'small'  => __( 'Small', 'astroblob-banners' ),
		);
	}

	/**
	 * Allowed text sizes.
	 *
	 * @return string[]
	 */
	public static function text_sizes() {
		return array_keys( self::text_size_labels() );
	}

	/**
	 * Human readable labels for formats.
	 *
	 * @return array<string,string>
	 */
	public static function format_labels() {
		return array(
			'horizontal' => __( 'Horizontal (leaderboard)', 'astroblob-banners' ),
			'square'     => __( 'Square', 'astroblob-banners' ),
			'vertical'   => __( 'Vertical (skyscraper)', 'astroblob-banners' ),
			'button'     => __( 'Button', 'astroblob-banners' ),
			'card'       => __( 'Card', 'astroblob-banners' ),
		);
	}

	/**
	 * Human readable labels for themes.
	 *
	 * @return array<string,string>
	 */
	public static function theme_labels() {
		return array(
			'dark'  => __( 'Dark', 'astroblob-banners' ),
			'light' => __( 'Light', 'astroblob-banners' ),
			'auto'  => __( 'Auto (follows the visitor\'s system preference)', 'astroblob-banners' ),
		);
	}

	/**
	 * Human readable labels for gallery formats.
	 *
	 * @return array<string,string>
	 */
	public static function gallery_format_labels() {
		return array(
			'grid'      => __( 'Grid', 'astroblob-banners' ),
			'mosaic'    => __( 'Mosaic', 'astroblob-banners' ),
			'carousel'  => __( 'Carousel', 'astroblob-banners' ),
			'strip'     => __( 'Strip', 'astroblob-banners' ),
			'spotlight' => __( 'Spotlight (one featured image)', 'astroblob-banners' ),
		);
	}

	/**
	 * Allowed gallery formats.
	 *
	 * @return string[]
	 */
	public static function gallery_formats() {
		return array_keys( self::gallery_format_labels() );
	}

	/**
	 * Default number of images per gallery format.
	 *
	 * @return array<string,int>
	 */
	public static function gallery_default_counts() {
		return array(
			'grid'      => 9,
			'mosaic'    => 12,
			'carousel'  => 10,
			'strip'     => 8,
			'spotlight' => 1,
		);
	}

	/**
	 * Human readable labels for gallery sort orders.
	 *
	 * @return array<string,string>
	 */
	public static function gallery_sort_labels() {
		return array(
			'latest'  => __( 'Latest', 'astroblob-banners' ),
			'popular' => __( 'Most popular', 'astroblob-banners' ),
		);
	}

	/**
	 * Allowed gallery sort orders.
	 *
	 * @return string[]
	 */
	public static function gallery_sorts() {
		return array_keys( self::gallery_sort_labels() );
	}

	/**
	 * Human readable labels for gallery periods.
	 *
	 * @return array<string,string>
	 */
	public static function gallery_period_labels() {
		return array(
			'30'  => __( 'Last 30 days', 'astroblob-banners' ),
			'90'  => __( 'Last 90 days', 'astroblob-banners' ),
			'365' => __( 'Last year', 'astroblob-banners' ),
			'all' => __( 'All time', 'astroblob-banners' ),
		);
	}

	/**
	 * Allowed gallery periods.
	 *
	 * @return string[]
	 */
	public static function gallery_periods() {
		return array( '30', '90', '365', 'all' );
	}

	/**
	 * Default values of the settings option.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'club'              => self::DEFAULT_CLUB,
			'club_name'         => '',
			'links'             => array(
				'go'       => self::FALLBACK_GO_URL,
				'register' => '',
				'login'    => '',
			),
			'format'            => 'horizontal',
			'theme'             => 'dark',
			'campaign'          => 'banner',
			'font'              => 'system',
			'text_size'         => 'normal',
			'gallery_font'      => 'site',
			'gallery_text_size' => 'normal',
		);
	}

	/**
	 * Stored settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$settings = wp_parse_args( $stored, self::defaults() );
		if ( ! is_array( $settings['links'] ) ) {
			$settings['links'] = array();
		}
		$settings['links'] = wp_parse_args( $settings['links'], self::defaults()['links'] );

		return $settings;
	}

	/**
	 * Normalise a campaign string: lowercase letters, digits, "-" and "_", max 50 chars.
	 *
	 * @param mixed $value Raw value.
	 * @return string Sanitized campaign, possibly empty.
	 */
	public static function sanitize_campaign( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = strtolower( sanitize_text_field( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9_-]+/', '-', $value );
		$value = trim( (string) $value, '-' );

		return substr( $value, 0, 50 );
	}

	/**
	 * Return $value if it is in $allowed, otherwise $fallback.
	 *
	 * @param mixed    $value    Raw value.
	 * @param string[] $allowed  Allowlist.
	 * @param string   $fallback Fallback value.
	 * @return string
	 */
	public static function pick( $value, array $allowed, $fallback ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';

		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}
}
