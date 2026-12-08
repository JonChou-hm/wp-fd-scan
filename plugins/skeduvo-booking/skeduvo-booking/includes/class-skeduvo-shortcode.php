<?php
/**
 * [skeduvo_booking] shortcode.
 *
 * Prints a mount point and enqueues the loader script served by the Skeduvo
 * API. The loader turns the script URL into the iframe endpoint and forwards
 * every parameter it receives, so all options are passed as query arguments
 * (camelCase HTML attributes such as data-hideHeader are lowercased by the
 * browser and would not be readable through dataset).
 *
 * @package Skeduvo_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Skeduvo_Shortcode
 */
class Skeduvo_Shortcode {

	/**
	 * Singleton instance.
	 *
	 * @var Skeduvo_Shortcode|null
	 */
	private static $instance = null;

	/**
	 * Extra attributes per script handle, applied by the script_loader_tag filter.
	 *
	 * @var array
	 */
	private $tag_attributes = array();

	/**
	 * Get the singleton.
	 *
	 * @return Skeduvo_Shortcode
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_shortcode( 'skeduvo_booking', array( $this, 'render' ) );
		add_filter( 'script_loader_tag', array( $this, 'add_attributes' ), 10, 2 );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'slug'        => '',
				'theme'       => '',
				'color'       => '',
				'lang'        => '',
				'service'     => '',
				'hide_header' => '',
				'utm_source'  => '',
				'width'       => '',
				'height'      => '',
			),
			$atts,
			'skeduvo_booking'
		);

		$slug = $this->resolve_slug( $atts['slug'] );
		if ( '' === $slug ) {
			return '<!-- skeduvo: no workspace slug configured, set one on the Skeduvo settings screen -->';
		}

		$query = $this->build_query( $atts );
		$src   = $this->api_base() . '/api/embed/' . rawurlencode( $slug ) . '/embed.js';
		if ( ! empty( $query ) ) {
			$src = add_query_arg( $query, $src );
		}

		$mount_id = 'skeduvo-embed-' . $slug;
		$handle   = 'skeduvo-embed-' . $slug;

		if ( ! wp_script_is( $handle, 'enqueued' ) && ! wp_script_is( $handle, 'registered' ) ) {
			$attributes = array( 'data-target' => '#' . $mount_id );

			$height = $this->dimension( $atts['height'], '640' );
			if ( '' !== $height ) {
				$attributes['data-height'] = $height;
			}

			$width = $this->dimension( $atts['width'], '' );
			if ( '' !== $width ) {
				$attributes['data-width'] = $width;
			}

			$this->tag_attributes[ $handle ] = $attributes;

			wp_enqueue_script(
				$handle,
				$src,
				array(),
				SKEDUVO_BOOKING_VERSION,
				true
			);
		}

		return '<div id="' . esc_attr( $mount_id ) . '" class="skeduvo-booking"></div>';
	}

	/**
	 * Append data-* attributes to the loader script tag.
	 *
	 * @param string $tag    Script tag markup.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function add_attributes( $tag, $handle ) {
		if ( ! isset( $this->tag_attributes[ $handle ] ) ) {
			return $tag;
		}

		$extra = '';
		foreach ( $this->tag_attributes[ $handle ] as $name => $value ) {
			$extra .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}

		return str_replace( ' src=', $extra . ' src=', $tag );
	}

	/**
	 * Build the validated query arguments understood by the loader.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return array
	 */
	private function build_query( $atts ) {
		$query = array();

		$theme = strtolower( trim( (string) $atts['theme'] ) );
		if ( in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ) {
			$query['theme'] = $theme;
		}

		$color = trim( (string) $atts['color'] );
		if ( preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $color ) ) {
			$query['color'] = $color;
		}

		$lang = trim( (string) $atts['lang'] );
		if ( preg_match( '/^[a-zA-Z]{2}(?:-[a-zA-Z]{2,4})?$/', $lang ) ) {
			$query['lang'] = $lang;
		}

		$service = trim( (string) $atts['service'] );
		if ( preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $service ) ) {
			$query['service'] = $service;
		}

		$hide = strtolower( trim( (string) $atts['hide_header'] ) );
		if ( in_array( $hide, array( '1', 'true', 'yes', 'on' ), true ) ) {
			$query['hideHeader'] = 'true';
		}

		$utm = preg_replace( '/[^A-Za-z0-9_.-]/', '', (string) $atts['utm_source'] );
		if ( is_string( $utm ) && '' !== $utm ) {
			$query['utm_source'] = substr( $utm, 0, 64 );
		}

		return $query;
	}

	/**
	 * Resolve the workspace slug: shortcode attribute first, settings second.
	 *
	 * @param string $value Attribute value.
	 * @return string
	 */
	private function resolve_slug( $value ) {
		$slug = sanitize_title( (string) $value );
		if ( '' !== $slug ) {
			return $slug;
		}

		$settings = get_option( SKEDUVO_BOOKING_OPTION, array() );
		if ( is_array( $settings ) && ! empty( $settings['slug'] ) ) {
			return sanitize_title( $settings['slug'] );
		}

		return '';
	}

	/**
	 * API root without a trailing slash.
	 *
	 * @return string
	 */
	private function api_base() {
		$settings = get_option( SKEDUVO_BOOKING_OPTION, array() );
		$base     = is_array( $settings ) && ! empty( $settings['api_base'] )
			? $settings['api_base']
			: 'https://app.skeduvo.com';

		return untrailingslashit( $base );
	}

	/**
	 * Validate a width/height value. The loader accepts "NN%" or 120-6000 px.
	 *
	 * @param string $value    Raw attribute.
	 * @param string $fallback Value used when the input is empty or invalid.
	 * @return string
	 */
	private function dimension( $value, $fallback ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return $fallback;
		}

		if ( preg_match( '/^\d{1,3}%$/', $value ) ) {
			$percent = (int) rtrim( $value, '%' );
			return ( $percent > 0 && $percent <= 100 ) ? $percent . '%' : $fallback;
		}

		if ( preg_match( '/^\d{3,4}$/', $value ) ) {
			$pixels = (int) $value;
			return ( $pixels >= 120 && $pixels <= 6000 ) ? (string) $pixels : $fallback;
		}

		return $fallback;
	}
}
