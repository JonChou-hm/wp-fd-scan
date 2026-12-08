<?php
/**
 * Public functions.
 *
 * @package HeadFoot
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'headfoot_get_template_id' ) ) {
	/**
	 * Returns the ID of the template that shows on the current request, or 0.
	 *
	 * @param string $type header, below_header, above_footer, or footer.
	 * @return int
	 */
	function headfoot_get_template_id( $type ) {
		return HeadFoot\Resolver::get_template_id( $type );
	}
}

if ( ! function_exists( 'headfoot_header_enabled' ) ) {
	/**
	 * Tells whether a header template matches the current request.
	 *
	 * @return bool
	 */
	function headfoot_header_enabled() {
		return (bool) HeadFoot\Resolver::get_template_id( 'header' );
	}
}

if ( ! function_exists( 'headfoot_footer_enabled' ) ) {
	/**
	 * Tells whether a footer template matches the current request.
	 *
	 * @return bool
	 */
	function headfoot_footer_enabled() {
		return (bool) HeadFoot\Resolver::get_template_id( 'footer' );
	}
}

if ( ! function_exists( 'headfoot_below_header_enabled' ) ) {
	/**
	 * Tells whether a below header template matches the current request.
	 *
	 * @return bool
	 */
	function headfoot_below_header_enabled() {
		return (bool) HeadFoot\Resolver::get_template_id( 'below_header' );
	}
}

if ( ! function_exists( 'headfoot_above_footer_enabled' ) ) {
	/**
	 * Tells whether an above footer template matches the current request.
	 *
	 * @return bool
	 */
	function headfoot_above_footer_enabled() {
		return (bool) HeadFoot\Resolver::get_template_id( 'above_footer' );
	}
}

if ( ! function_exists( 'headfoot_render_header' ) ) {
	/**
	 * Prints the header and the below header section.
	 *
	 * @return void
	 */
	function headfoot_render_header() {
		HeadFoot\Renderer::render_area( 'header' );
	}
}

if ( ! function_exists( 'headfoot_render_footer' ) ) {
	/**
	 * Prints the above footer section and the footer.
	 *
	 * @return void
	 */
	function headfoot_render_footer() {
		HeadFoot\Renderer::render_area( 'footer' );
	}
}

if ( ! function_exists( 'headfoot_render_below_header' ) ) {
	/**
	 * Prints the below header section, once per request.
	 *
	 * @return void
	 */
	function headfoot_render_below_header() {
		HeadFoot\Renderer::render( 'below_header' );
	}
}

if ( ! function_exists( 'headfoot_render_above_footer' ) ) {
	/**
	 * Prints the above footer section, once per request.
	 *
	 * @return void
	 */
	function headfoot_render_above_footer() {
		HeadFoot\Renderer::render( 'above_footer' );
	}
}

if ( ! function_exists( 'headfoot_get_header_html' ) ) {
	/**
	 * Returns the markup of the header and the below header section.
	 *
	 * @return string
	 */
	function headfoot_get_header_html() {
		return HeadFoot\Renderer::get_area_html( 'header' );
	}
}

if ( ! function_exists( 'headfoot_get_footer_html' ) ) {
	/**
	 * Returns the markup of the above footer section and the footer.
	 *
	 * @return string
	 */
	function headfoot_get_footer_html() {
		return HeadFoot\Renderer::get_area_html( 'footer' );
	}
}

if ( ! function_exists( 'headfoot_get_below_header_html' ) ) {
	/**
	 * Returns the markup of the below header section.
	 *
	 * @return string
	 */
	function headfoot_get_below_header_html() {
		return HeadFoot\Renderer::get_html( 'below_header' );
	}
}

if ( ! function_exists( 'headfoot_get_above_footer_html' ) ) {
	/**
	 * Returns the markup of the above footer section.
	 *
	 * @return string
	 */
	function headfoot_get_above_footer_html() {
		return HeadFoot\Renderer::get_html( 'above_footer' );
	}
}

if ( ! function_exists( 'headfoot_get_template_html' ) ) {
	/**
	 * Returns the Elementor content of any template.
	 *
	 * @param int $id Template ID.
	 * @return string
	 */
	function headfoot_get_template_html( $id ) {
		return HeadFoot\Renderer::get_content( $id );
	}
}
