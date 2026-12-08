<?php
/**
 * GeneratePress integration.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Compat\Themes;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the header and footer of the GeneratePress theme.
 */
class GeneratePress extends Known_Theme {

	/**
	 * Returns the header hook.
	 *
	 * @return string
	 */
	protected function header_hook() {
		return 'generate_header';
	}

	/**
	 * Returns the footer hook.
	 *
	 * @return string
	 */
	protected function footer_hook() {
		return 'generate_footer';
	}

	/**
	 * Returns the hook after the theme header.
	 *
	 * @return string
	 */
	protected function after_header_hook() {
		return 'generate_after_header';
	}

	/**
	 * Returns the hook before the theme footer.
	 *
	 * @return string
	 */
	protected function before_footer_hook() {
		return 'generate_before_footer';
	}

	/**
	 * Removes the theme header.
	 *
	 * @return void
	 */
	public function remove_theme_header() {
		remove_action( 'generate_header', 'generate_construct_header' );
	}

	/**
	 * Removes the theme footer and the footer widgets.
	 *
	 * @return void
	 */
	public function remove_theme_footer() {
		remove_action( 'generate_footer', 'generate_construct_footer_widgets', 5 );
		remove_action( 'generate_footer', 'generate_construct_footer' );
	}
}
