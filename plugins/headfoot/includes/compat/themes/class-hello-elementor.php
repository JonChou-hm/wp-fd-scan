<?php
/**
 * Hello Elementor integration.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Compat\Themes;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the header and footer of the Hello Elementor theme.
 *
 * The theme asks the filter hello_elementor_header_footer before it prints its
 * own header and footer. The filter runs once in header.php and once in
 * footer.php, so the class answers per part.
 */
class Hello_Elementor {

	/**
	 * Adds the hooks.
	 */
	public function __construct() {
		add_filter( 'hello_elementor_header_footer', [ $this, 'hide_theme_part' ] );
		add_action( 'wp_body_open', [ $this, 'render_header' ] );
		add_action( 'wp_footer', [ $this, 'render_footer' ], 1 );
	}

	/**
	 * Hides the theme header or footer when a template exists for it.
	 *
	 * @param bool $show Whether the theme prints its header and footer.
	 * @return bool
	 */
	public function hide_theme_part( $show ) {
		if ( did_action( 'get_footer' ) ) {
			return headfoot_footer_enabled() ? false : $show;
		}

		return headfoot_header_enabled() ? false : $show;
	}

	/**
	 * Prints the header at the top of the body.
	 *
	 * Runs only inside the header.php of the theme. Elementor Canvas and other
	 * full page templates call wp_body_open() without get_header().
	 *
	 * @return void
	 */
	public function render_header() {
		if ( did_action( 'get_header' ) ) {
			headfoot_render_header();
		}
	}

	/**
	 * Prints the footer before the footer scripts.
	 *
	 * @return void
	 */
	public function render_footer() {
		if ( did_action( 'get_footer' ) ) {
			headfoot_render_footer();
		}
	}
}
