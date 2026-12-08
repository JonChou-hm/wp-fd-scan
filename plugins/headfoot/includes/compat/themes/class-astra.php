<?php
/**
 * Astra integration.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Compat\Themes;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the header and footer of the Astra theme.
 */
class Astra extends Known_Theme {

	/**
	 * Returns the header hook.
	 *
	 * @return string
	 */
	protected function header_hook() {
		return 'astra_header';
	}

	/**
	 * Returns the footer hook.
	 *
	 * @return string
	 */
	protected function footer_hook() {
		return 'astra_footer';
	}

	/**
	 * Returns the hook after the theme header.
	 *
	 * @return string
	 */
	protected function after_header_hook() {
		return 'astra_header_after';
	}

	/**
	 * Returns the hook before the theme footer.
	 *
	 * @return string
	 */
	protected function before_footer_hook() {
		return 'astra_footer_before';
	}

	/**
	 * Removes the classic header markup and the header builder markup.
	 *
	 * @return void
	 */
	public function remove_theme_header() {
		remove_action( 'astra_header', 'astra_header_markup' );

		if ( class_exists( 'Astra_Builder_Helper' ) && ! empty( \Astra_Builder_Helper::$is_header_footer_builder_active ) && class_exists( 'Astra_Builder_Header' ) ) {
			remove_action( 'astra_header', [ \Astra_Builder_Header::get_instance(), 'prepare_header_builder_markup' ] );
		}
	}

	/**
	 * Removes the classic footer markup and the footer builder markup.
	 *
	 * @return void
	 */
	public function remove_theme_footer() {
		remove_action( 'astra_footer', 'astra_footer_markup' );

		if ( class_exists( 'Astra_Builder_Helper' ) && ! empty( \Astra_Builder_Helper::$is_header_footer_builder_active ) && class_exists( 'Astra_Builder_Footer' ) ) {
			remove_action( 'astra_footer', [ \Astra_Builder_Footer::get_instance(), 'footer_markup' ] );
		}
	}
}
