<?php
/**
 * Elementor Canvas support.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the header and footer on pages that use the Elementor Canvas page template.
 *
 * The Canvas template prints no theme header and no theme footer. On a
 * Canvas page the resolver only accepts templates whose meta key
 * _headfoot_show_on_canvas is 1, so the plugin functions work as usual here.
 */
class Canvas {

	/**
	 * Adds the hooks.
	 */
	public function __construct() {
		add_action( 'elementor/page_templates/canvas/before_content', 'headfoot_render_header' );
		add_action( 'elementor/page_templates/canvas/after_content', 'headfoot_render_footer' );
	}

	/**
	 * Tells whether the current request renders with the Elementor Canvas page template.
	 *
	 * Mirrors the lookup of the Elementor page templates module: the page
	 * template meta of the document first, then the default page template of
	 * the active kit for documents built with Elementor. The lookup reads meta
	 * only. It must not build Elementor documents, because the Kit document
	 * fires actions that themes answer by asking the resolver again.
	 *
	 * @return bool
	 */
	public static function is_canvas_request() {
		if ( ! is_singular() || ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}

		$post_id  = get_queried_object_id();
		$template = (string) get_post_meta( $post_id, '_wp_page_template', true );

		if ( 'elementor_canvas' === $template ) {
			return true;
		}

		if ( '' !== $template && 'default' !== $template ) {
			return false;
		}

		if ( 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return false;
		}

		$kit_id = (int) get_option( 'elementor_active_kit' );

		if ( ! $kit_id ) {
			return false;
		}

		$kit_settings = get_post_meta( $kit_id, '_elementor_page_settings', true );

		return is_array( $kit_settings )
			&& isset( $kit_settings['default_page_template'] )
			&& 'elementor_canvas' === $kit_settings['default_page_template'];
	}
}
