<?php
/**
 * OceanWP integration.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Compat\Themes;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the header and footer of the OceanWP theme.
 */
class OceanWP extends Known_Theme {

	/**
	 * Returns the header hook.
	 *
	 * @return string
	 */
	protected function header_hook() {
		return 'ocean_header';
	}

	/**
	 * Returns the footer hook.
	 *
	 * @return string
	 */
	protected function footer_hook() {
		return 'ocean_footer';
	}

	/**
	 * Returns the hook after the theme header.
	 *
	 * @return string
	 */
	protected function after_header_hook() {
		return 'ocean_after_header';
	}

	/**
	 * Returns the hook before the theme footer.
	 *
	 * @return string
	 */
	protected function before_footer_hook() {
		return 'ocean_before_footer';
	}

	/**
	 * Removes the theme header and its top bar.
	 *
	 * @return void
	 */
	public function remove_theme_header() {
		remove_action( 'ocean_top_bar', 'oceanwp_top_bar_template' );
		remove_action( 'ocean_header', 'oceanwp_header_template' );
	}

	/**
	 * Removes the theme footer.
	 *
	 * @return void
	 */
	public function remove_theme_footer() {
		remove_action( 'ocean_footer', 'oceanwp_footer_template' );
	}
}
