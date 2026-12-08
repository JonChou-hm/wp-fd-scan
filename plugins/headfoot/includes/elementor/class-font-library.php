<?php
/**
 * WordPress font library inside the Elementor font picker.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Elementor;

use HeadFoot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the font families of the WordPress font library in Elementor.
 *
 * WordPress 6.5 stores each family as a post of the type wp_font_family and
 * each weight or style as a child post of the type wp_font_face. The post
 * content holds JSON with the family name, the weight, the style, and the
 * file URLs. This class turns those posts into a font group for the
 * Elementor picker and prints the @font-face rules when a page uses a font.
 */
class Font_Library {

	const GROUP     = 'headfoot-wp-font-library';
	const TRANSIENT = 'headfoot_font_library';
	const HANDLE    = 'headfoot-font-library';

	/**
	 * Fonts that this request already printed.
	 *
	 * @var array
	 */
	private static $printed = [];

	/**
	 * Adds the hooks.
	 */
	public function __construct() {
		add_action( 'save_post_wp_font_family', [ __CLASS__, 'flush' ] );
		add_action( 'save_post_wp_font_face', [ __CLASS__, 'flush' ] );
		add_action( 'deleted_post', [ __CLASS__, 'flush_for_post' ], 10, 2 );
		add_action( 'trashed_post', [ __CLASS__, 'flush_for_post' ] );

		if ( ! self::is_enabled() ) {
			return;
		}

		add_filter( 'elementor/fonts/groups', [ $this, 'add_group' ] );
		add_filter( 'elementor/fonts/additional_fonts', [ $this, 'add_fonts' ] );
		add_action( 'elementor/fonts/print_font_links/' . self::GROUP, [ $this, 'print_font_face' ] );
		add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'enqueue_all_faces' ] );
		add_action( 'elementor/preview/enqueue_styles', [ $this, 'enqueue_all_faces' ] );
	}

	/**
	 * Tells whether the switch on the Settings tab is on and the font library exists.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return '1' === (string) Settings::get( 'font_library' ) && self::is_supported();
	}

	/**
	 * Tells whether this WordPress version has the font library.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return post_type_exists( 'wp_font_family' );
	}

	/**
	 * Clears the cached font list.
	 *
	 * @return void
	 */
	public static function flush() {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Clears the cache when a font post is trashed or deleted.
	 *
	 * @param int           $post_id Post ID.
	 * @param \WP_Post|null $post    Post object, when the hook passes one.
	 * @return void
	 */
	public static function flush_for_post( $post_id, $post = null ) {
		$type = $post instanceof \WP_Post ? $post->post_type : get_post_type( $post_id );

		if ( in_array( $type, [ 'wp_font_family', 'wp_font_face' ], true ) ) {
			self::flush();
		}
	}

	/**
	 * Returns the font families of the library.
	 *
	 * @param bool $use_cache Whether to read the transient.
	 * @return array name => [ 'name' => string, 'faces' => [ [ 'weight', 'style', 'display', 'src' => [ urls ] ] ] ]
	 */
	public static function get_families( $use_cache = true ) {
		if ( ! self::is_supported() ) {
			return [];
		}

		if ( $use_cache ) {
			$cached = get_transient( self::TRANSIENT );

			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$families = [];
		$posts    = get_posts(
			[
				'post_type'        => 'wp_font_family',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'lang'             => '',
			]
		);

		foreach ( $posts as $post ) {
			$data = json_decode( $post->post_content, true );
			$data = is_array( $data ) ? $data : [];
			$name = self::clean_name( isset( $data['name'] ) ? $data['name'] : $post->post_title );

			if ( '' === $name && isset( $data['fontFamily'] ) ) {
				$name = self::first_family( $data['fontFamily'] );
			}

			if ( '' === $name ) {
				continue;
			}

			$faces = self::get_faces( $post->ID );

			if ( empty( $faces ) ) {
				continue;
			}

			$families[ $name ] = [
				'name'  => $name,
				'faces' => $faces,
			];
		}

		set_transient( self::TRANSIENT, $families, 12 * HOUR_IN_SECONDS );

		return $families;
	}

	/**
	 * Reads the font faces of one family.
	 *
	 * @param int $family_id Family post ID.
	 * @return array
	 */
	private static function get_faces( $family_id ) {
		$faces = [];
		$posts = get_posts(
			[
				'post_type'        => 'wp_font_face',
				'post_parent'      => $family_id,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'lang'             => '',
			]
		);

		foreach ( $posts as $post ) {
			$data = json_decode( $post->post_content, true );

			if ( ! is_array( $data ) || empty( $data['src'] ) ) {
				continue;
			}

			$src = [];

			foreach ( (array) $data['src'] as $url ) {
				if ( is_string( $url ) && '' !== $url ) {
					$src[] = esc_url_raw( $url );
				}
			}

			$src = array_filter( $src );

			if ( empty( $src ) ) {
				continue;
			}

			$faces[] = [
				'weight'  => self::clean_weight( isset( $data['fontWeight'] ) ? $data['fontWeight'] : '400' ),
				'style'   => self::clean_style( isset( $data['fontStyle'] ) ? $data['fontStyle'] : 'normal' ),
				'display' => self::clean_display( isset( $data['fontDisplay'] ) ? $data['fontDisplay'] : 'swap' ),
				'src'     => array_values( $src ),
			];
		}

		return $faces;
	}

	/**
	 * Adds the group to the font picker.
	 *
	 * @param array $groups Font groups.
	 * @return array
	 */
	public function add_group( $groups ) {
		$groups[ self::GROUP ] = esc_html__( 'WordPress Font Library', 'headfoot' );

		return $groups;
	}

	/**
	 * Adds the families to the font picker.
	 *
	 * @param array $fonts Font name => group.
	 * @return array
	 */
	public function add_fonts( $fonts ) {
		foreach ( array_keys( self::get_families() ) as $name ) {
			$fonts[ $name ] = self::GROUP;
		}

		return $fonts;
	}

	/**
	 * Enqueues the @font-face rules of one font when a page uses it.
	 *
	 * Elementor fires the hook in wp_head before WordPress prints the styles,
	 * and again in wp_footer before WordPress prints the late styles. Each font
	 * has its own handle, so a font that a footer template adds still prints.
	 *
	 * @param string $font Font name.
	 * @return void
	 */
	public function print_font_face( $font ) {
		if ( isset( self::$printed[ $font ] ) ) {
			return;
		}

		self::$printed[ $font ] = true;
		$css                    = self::get_css( $font );

		if ( '' === $css ) {
			return;
		}

		$handle = 'headfoot-font-' . sanitize_title( $font );

		wp_register_style( $handle, false, [], HEADFOOT_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $css );
	}

	/**
	 * Loads every @font-face rule in the editor and in the preview, so the panel renders the fonts.
	 *
	 * @return void
	 */
	public function enqueue_all_faces() {
		$css = self::get_css();

		if ( '' === $css ) {
			return;
		}

		wp_register_style( self::HANDLE, false, [], HEADFOOT_VERSION );
		wp_enqueue_style( self::HANDLE );
		wp_add_inline_style( self::HANDLE, $css );
	}

	/**
	 * Builds the @font-face rules for one family or for all families.
	 *
	 * Every part of the output is cleaned before it goes into the CSS.
	 *
	 * @param string|null $family Family name, or null for all.
	 * @return string
	 */
	public static function get_css( $family = null ) {
		$families = self::get_families();

		if ( null !== $family ) {
			$families = isset( $families[ $family ] ) ? [ $families[ $family ] ] : [];
		}

		$css = '';

		foreach ( $families as $item ) {
			$name = self::clean_name( $item['name'] );

			foreach ( $item['faces'] as $face ) {
				$sources = [];

				foreach ( $face['src'] as $url ) {
					$url = esc_url( $url );

					if ( '' === $url ) {
						continue;
					}

					$format    = self::get_format( $url );
					$sources[] = 'url("' . $url . '")' . ( $format ? ' format("' . $format . '")' : '' );
				}

				if ( empty( $sources ) ) {
					continue;
				}

				$css .= '@font-face{font-family:"' . $name . '";'
					. 'font-style:' . self::clean_style( $face['style'] ) . ';'
					. 'font-weight:' . self::clean_weight( $face['weight'] ) . ';'
					. 'font-display:' . self::clean_display( $face['display'] ) . ';'
					. 'src:' . implode( ',', $sources ) . ';}' . "\n";
			}
		}

		return $css;
	}

	/**
	 * Returns the CSS format keyword for a font file URL.
	 *
	 * @param string $url File URL.
	 * @return string
	 */
	private static function get_format( $url ) {
		$path      = (string) wp_parse_url( $url, PHP_URL_PATH );
		$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

		$formats = [
			'woff2' => 'woff2',
			'woff'  => 'woff',
			'ttf'   => 'truetype',
			'otf'   => 'opentype',
			'eot'   => 'embedded-opentype',
			'svg'   => 'svg',
		];

		return isset( $formats[ $extension ] ) ? $formats[ $extension ] : '';
	}

	/**
	 * Removes every character from a family name that could break out of the CSS string.
	 *
	 * @param mixed $name Raw name.
	 * @return string
	 */
	public static function clean_name( $name ) {
		if ( ! is_string( $name ) ) {
			return '';
		}

		$name = wp_strip_all_tags( $name );
		$name = preg_replace( '/["\'\\\;{}()<>\/]/', '', $name );

		return trim( preg_replace( '/\s+/', ' ', (string) $name ) );
	}

	/**
	 * Returns the first family of a CSS font-family list.
	 *
	 * @param mixed $value CSS font-family value.
	 * @return string
	 */
	private static function first_family( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$parts = explode( ',', $value );

		return self::clean_name( $parts[0] );
	}

	/**
	 * Keeps only valid font-weight values.
	 *
	 * @param mixed $weight Raw weight.
	 * @return string
	 */
	private static function clean_weight( $weight ) {
		$weight = is_scalar( $weight ) ? trim( (string) $weight ) : '';

		if ( preg_match( '/^[1-9]00( [1-9]00)?$/', $weight ) || in_array( $weight, [ 'normal', 'bold' ], true ) ) {
			return $weight;
		}

		return '400';
	}

	/**
	 * Keeps only valid font-style values.
	 *
	 * @param mixed $style Raw style.
	 * @return string
	 */
	private static function clean_style( $style ) {
		$style = is_string( $style ) ? trim( $style ) : '';

		if ( in_array( $style, [ 'normal', 'italic', 'oblique' ], true ) || preg_match( '/^oblique -?[0-9]{1,3}deg$/', $style ) ) {
			return $style;
		}

		return 'normal';
	}

	/**
	 * Keeps only valid font-display values.
	 *
	 * @param mixed $display Raw display value.
	 * @return string
	 */
	private static function clean_display( $display ) {
		$display = is_string( $display ) ? trim( $display ) : '';

		return in_array( $display, [ 'auto', 'block', 'swap', 'fallback', 'optional' ], true ) ? $display : 'swap';
	}
}
