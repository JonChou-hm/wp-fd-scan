<?php
/**
 * Base class for the known theme integrations.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Compat\Themes;

defined( 'ABSPATH' ) || exit;

/**
 * Removes the theme header or footer callback and adds the plugin function on the same hook.
 *
 * The removal happens only when a template exists for the request, so the
 * theme header stays on requests where no template matches.
 */
abstract class Known_Theme {

	/**
	 * Adds the hooks after the main query, because the rules need conditional tags.
	 */
	public function __construct() {
		add_action( 'wp', [ $this, 'setup' ] );
	}

	/**
	 * Returns the action hook that prints the theme header.
	 *
	 * @return string
	 */
	abstract protected function header_hook();

	/**
	 * Returns the action hook that prints the theme footer.
	 *
	 * @return string
	 */
	abstract protected function footer_hook();

	/**
	 * Returns the action hook that fires right after the theme header.
	 *
	 * @return string
	 */
	abstract protected function after_header_hook();

	/**
	 * Returns the action hook that fires right before the theme footer.
	 *
	 * @return string
	 */
	abstract protected function before_footer_hook();

	/**
	 * Removes the theme header callbacks.
	 *
	 * @return void
	 */
	abstract public function remove_theme_header();

	/**
	 * Removes the theme footer callbacks.
	 *
	 * @return void
	 */
	abstract public function remove_theme_footer();

	/**
	 * Swaps the theme parts for the plugin templates that match the request.
	 *
	 * The removal runs on template_redirect, after the theme registered its
	 * own callbacks. The sections print on the theme hooks next to the theme
	 * header and footer. When the plugin header or footer replaces the theme
	 * part, that area prints the section itself and the section hook prints
	 * nothing more.
	 *
	 * @return void
	 */
	public function setup() {
		if ( headfoot_header_enabled() ) {
			add_action( 'template_redirect', [ $this, 'remove_theme_header' ] );
			add_action( $this->header_hook(), 'headfoot_render_header' );
		}

		if ( headfoot_below_header_enabled() ) {
			add_action( $this->after_header_hook(), 'headfoot_render_below_header' );
		}

		if ( headfoot_above_footer_enabled() ) {
			add_action( $this->before_footer_hook(), 'headfoot_render_above_footer' );
		}

		if ( headfoot_footer_enabled() ) {
			add_action( 'template_redirect', [ $this, 'remove_theme_footer' ] );
			add_action( $this->footer_hook(), 'headfoot_render_footer' );
		}
	}
}
