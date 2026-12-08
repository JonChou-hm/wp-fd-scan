<?php
/**
 * Front-end floating widget class.
 *
 * Handles the display and functionality of the floating
 * WhatsApp chat widget on the front-end.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Includes
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end floating widget class.
 *
 * Manages front-end widget display and asset loading.
 *
 * @since 1.0.0
 */
class Magexchat_Front_Floating_Widget {

	/**
	 * Initialize the class and set up hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'magexchat_enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'magexchat_floating_widget_html' ) );
	}

	/**
	 * Enqueue front-end assets.
	 *
	 * Loads JavaScript and CSS files needed for the floating widget
	 * on the front-end.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_enqueue_assets() {
		// Only load if widget should be displayed.
		if ( ! self::magexchat_is_enable() ) {
			return;
		}
		wp_enqueue_script( 'magexchat-script', MAGEXCHAT_PLUGIN_URL . 'assets/js/front/magexchat-general.js', array( 'jquery' ), MAGEXCHAT_VERSION, true );
		wp_enqueue_style( 'magexchat-style', MAGEXCHAT_PLUGIN_URL . 'assets/css/front/magexchat-style.css', array(), MAGEXCHAT_VERSION );

		wp_localize_script(
			'magexchat-script',
			'magexchat_ajax',
			array(
				'strings' => array(
					'wa_number_missing' => esc_html__( 'WhatsApp phone number missing.', 'magexchat-multi-agent-chat' ),
					'tracking_error'    => esc_html__( 'Tracking error', 'magexchat-multi-agent-chat' ),
				),
			)
		);
	}

	/**
	 * Output the floating widget HTML.
	 *
	 * Includes the template file that renders the floating widget
	 * on the front-end.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_floating_widget_html() {

		$template_file = MAGEXCHAT_PLUGIN_DIR . 'views/template-floating-widget.php';
		if ( file_exists( $template_file ) ) {
			include $template_file;
		}
	}

	/**
	 * Check if floating widget should be enabled.
	 *
	 * Determines if the floating widget should be displayed based on
	 * device visibility, page/post visibility settings and current page context.
	 *
	 * @since 1.0.0
	 * @return bool True if widget should be displayed, false otherwise.
	 */
	public static function magexchat_is_enable() {

		$display = get_option( 'magexchat_floating_widget_display', array() );

		// Check device visibility first.
		$display_desktop = $display['magexchat_display_desktop'] ?? 'on';
		$display_mobile  = $display['magexchat_display_mobile'] ?? 'on';

		// Check if current device should see the widget.
		$is_mobile = wp_is_mobile();
		if ( $is_mobile && 'on' !== $display_mobile ) {
			return false;
		}
		if ( ! $is_mobile && 'on' !== $display_desktop ) {
			return false;
		}

		// Get visibility settings for all post types.
		$visibility_post_types = $display['magexchat_visibility'] ?? array();

		// Get allowed post types (same filter as in settings page).
		$magexchat_post_types = apply_filters(
			'magexchat_allowed_visibility_post_types',
			array( 'post', 'page', 'product' )
		);

		// Get current post type and ID.
		$current_post_type = get_post_type();
		$current_post_id   = get_the_ID();
		// If no post type or not in allowed types (e.g., archive pages, homepage, search, custom post types).
		if ( empty( $current_post_type ) || ! in_array( $current_post_type, $magexchat_post_types, true ) ) {
			// Enable widget for post types not in the allowed list (not controlled by visibility settings).
			return true;
		}

		// If we have a post type but no valid post ID, don't show.
		if ( empty( $current_post_id ) || 0 === $current_post_id ) {
			return false;
		}

		// Get visibility settings for current post type.
		$post_type_mode = isset( $visibility_post_types[ $current_post_type ]['mode'] ) && ! empty( $visibility_post_types[ $current_post_type ]['mode'] ) ? $visibility_post_types[ $current_post_type ]['mode'] : 'all';

		$post_type_ids = $visibility_post_types[ $current_post_type ]['post_ids'] ?? array();

		// Ensure post_ids is an array.
		if ( ! is_array( $post_type_ids ) ) {
			$post_type_ids = array();
		}

		// Sanitize post IDs.
		$post_type_ids = array_filter( array_map( 'absint', $post_type_ids ) );

		// Case 1: Show on all posts of this type.
		if ( 'all' === $post_type_mode ) {
			return true;
		}

		// Case 2: Include mode - only show on selected posts.
		if ( 'include' === $post_type_mode ) {
			if ( ! empty( $post_type_ids ) && in_array( $current_post_id, $post_type_ids, true ) ) {
				return true;
			}
			return false;
		}

		// Case 3: Exclude mode - hide on selected posts.
		if ( 'exclude' === $post_type_mode ) {
			if ( ! empty( $post_type_ids ) && in_array( $current_post_id, $post_type_ids, true ) ) {
				return false;
			}
			return true;
		}

		// Default fallback - don't show.
		return false;
	}
}
