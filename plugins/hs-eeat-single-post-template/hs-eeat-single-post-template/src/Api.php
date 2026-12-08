<?php
/**
 * Shared helpers used by every part of the plugin.
 *
 * Other classes extend Api, so inside them you can write self::get_setting( 'key' ).
 * Templates and block render files can call Api::render_template() directly.
 *
 * @package HelloSatya\EEATPostTemplate
 */

namespace HelloSatya\EEATPostTemplate;

defined( 'ABSPATH' ) || exit;

/**
 * Common base class.
 */
class Api {

	/**
	 * Name of the one option that stores every setting (an array).
	 */
	const OPTION = 'eeat_pt_settings';

	/**
	 * Folder inside a theme where templates can be overridden.
	 */
	const THEME_TEMPLATE_DIR = 'hs-eeat-single-post-template';

	/*
	 * ------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------
	 */

	/**
	 * All settings: the saved values on top of the defaults from Admin\Settings::fields().
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( Admin\Settings::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key      Field key from Admin\Settings::fields().
	 * @param mixed  $fallback Returned when the key is unknown.
	 * @return mixed
	 */
	public static function get_setting( $key, $fallback = null ) {
		$settings = self::get_settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * HTML the plugin may print: post content tags plus what blocks and
	 * templates need (data-* and ARIA attributes, hidden, tabindex, style,
	 * search inputs, responsive images).
	 *
	 * Escape late with it: echo wp_kses( $html, self::allowed_html() );
	 * Add tags or attributes with the 'eeat_pt_allowed_html' filter.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );

		$allowed['input'] = array(
			'type'         => true,
			'name'         => true,
			'value'        => true,
			'placeholder'  => true,
			'checked'      => true,
			'disabled'     => true,
			'readonly'     => true,
			'required'     => true,
			'autocomplete' => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
		);
		$allowed['img']   = array_merge(
			isset( $allowed['img'] ) ? $allowed['img'] : array(),
			array(
				'srcset'        => true,
				'sizes'         => true,
				'decoding'      => true,
				'fetchpriority' => true,
				'loading'       => true,
			)
		);

		// Inline SVG icons (social and share icons).
		$allowed['svg']    = array(
			'xmlns'       => true,
			'viewbox'     => true,
			'width'       => true,
			'height'      => true,
			'fill'        => true,
			'version'     => true,
			'focusable'   => true,
			'aria-hidden' => true,
		);
		$allowed['path']   = array(
			'd'         => true,
			'fill'      => true,
			'fill-rule' => true,
			'clip-rule' => true,
		);
		$allowed['g']      = array( 'fill' => true );
		$allowed['circle'] = array(
			'cx'   => true,
			'cy'   => true,
			'r'    => true,
			'fill' => true,
		);
		$allowed['button'] = array_merge(
			isset( $allowed['button'] ) ? $allowed['button'] : array(),
			array(
				'type'  => true,
				'title' => true,
			)
		);

		$common = array(
			'id'               => true,
			'class'            => true,
			'style'            => true,
			'hidden'           => true,
			'tabindex'         => true,
			'role'             => true,
			'data-*'           => true,
			'aria-controls'    => true,
			'aria-current'     => true,
			'aria-describedby' => true,
			'aria-expanded'    => true,
			'aria-hidden'      => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-live'        => true,
			'aria-pressed'     => true,
		);
		foreach ( $allowed as $tag => $attributes ) {
			$allowed[ $tag ] = array_merge( is_array( $attributes ) ? $attributes : array(), $common );
		}

		/**
		 * Filters the HTML tags and attributes the plugin's output may contain.
		 *
		 * @param array<string, array<string, bool>> $allowed Tag => attributes, as for wp_kses().
		 */
		return (array) apply_filters( 'eeat_pt_allowed_html', $allowed );
	}

	/*
	 * ------------------------------------------------------------------
	 * Templates
	 * ------------------------------------------------------------------
	 */

	/**
	 * Full path of a template. A theme can override any file in templates/ by
	 * copying it to <theme>/hs-eeat-single-post-template/<same name>.
	 *
	 * @param string $name Template file, e.g. 'items-list.php'.
	 * @return string Empty if not found.
	 */
	public static function locate_template( $name ) {
		$name  = ltrim( $name, '/' );
		$theme = locate_template( self::THEME_TEMPLATE_DIR . '/' . $name );
		$file  = $theme ? $theme : EEAT_PT_DIR_PATH . 'templates/' . $name;

		/**
		 * Filters the template file used by the plugin.
		 *
		 * @param string $file Full path.
		 * @param string $name Requested template name.
		 */
		$file = apply_filters( 'eeat_pt_template', $file, $name );

		return is_readable( $file ) ? $file : '';
	}

	/**
	 * Render a template and return its HTML. The template reads its values from
	 * $args, e.g. $args['query'] (no extract(), which reviewers flag).
	 *
	 * @param string               $name Template file, e.g. 'items-list.php'.
	 * @param array<string, mixed> $args Variables for the template.
	 * @return string
	 */
	public static function render_template( $name, array $args = array() ) {
		$file = self::locate_template( $name );
		if ( '' === $file ) {
			return '';
		}

		ob_start();
		( static function ( $eeat_pt_file, $args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The included template reads $args.
			include $eeat_pt_file;
		} )( $file, $args );
		return (string) ob_get_clean();
	}

	/*
	 * ------------------------------------------------------------------
	 * Assets
	 * ------------------------------------------------------------------
	 */

	/**
	 * URL of a file in the plugin, e.g. self::asset_url( 'assets/css/frontend.css' ).
	 *
	 * @param string $path Path relative to the plugin folder.
	 * @return string
	 */
	public static function asset_url( $path ) {
		return EEAT_PT_DIR_URL . ltrim( $path, '/' );
	}

	/**
	 * Version string for cache busting: the file's modification time while
	 * WP_DEBUG is on (so edits show up at once), otherwise the plugin version.
	 *
	 * @param string $path Path relative to the plugin folder.
	 * @return string
	 */
	public static function asset_version( $path ) {
		$file = EEAT_PT_DIR_PATH . ltrim( $path, '/' );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && is_readable( $file ) ) {
			return (string) filemtime( $file );
		}
		return EEAT_PT_VERSION;
	}
}
