<?php

namespace B2BKit\Frontend;

/**
 * Handles all frontend shortcodes and React app injection.
 */
class Shortcodes {

	/**
	 * Initialize shortcode hooks.
	 */
	public function init() {
		add_shortcode( 'b2bkit_dashboard', array( $this, 'render_dashboard' ) );
		add_shortcode( 'b2bkit_quick_order', array( $this, 'render_quick_order' ) );
		add_shortcode( 'b2bkit_bulkorder', array( $this, 'render_quick_order' ) );
		add_shortcode( 'b2bking_bulkorder', array( $this, 'render_quick_order' ) ); // B2BKing compatibility alias
		add_shortcode( 'b2bkit_login', array( $this, 'render_login' ) );
		add_shortcode( 'b2bkit_registration', array( $this, 'render_registration' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
	}

	/**
	 * Enqueue React frontend application if a B2BKit shortcode is present.
	 */
	public function enqueue_frontend_scripts() {
		global $post;

		if ( ! is_a( $post, 'WP_Post' ) ) {
			return;
		}

		if ( has_shortcode( $post->post_content, 'b2bkit_dashboard' ) ||
		     has_shortcode( $post->post_content, 'b2bkit_quick_order' ) ||
		     has_shortcode( $post->post_content, 'b2bkit_bulkorder' ) ||
		     has_shortcode( $post->post_content, 'b2bking_bulkorder' ) ||
		     has_shortcode( $post->post_content, 'b2bkit_login' ) ||
		     has_shortcode( $post->post_content, 'b2bkit_registration' ) ) {

			wp_enqueue_script(
				'b2bkit-frontend-react',
				B2BKIT_PLUGIN_URL . 'assets/frontend.js',
				array( 'wp-element' ),
				B2BKIT_VERSION,
				true
			);

			wp_localize_script( 'b2bkit-frontend-react', 'b2bKitFrontendData', array(
				'apiUrl' => esc_url_raw( rest_url( 'b2bkit/v1/' ) ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'siteUrl' => esc_url( site_url() ),
			) );
		}
	}

	/**
	 * Output the React mount point for the Dashboard.
	 */
	public function render_dashboard( $atts ) {
		return '<div id="b2bkit-frontend-root" data-portal="dashboard"></div>';
	}

	/**
	 * Output the React mount point for Quick Order.
	 */
	public function render_quick_order( $atts ) {
		return '<div id="b2bkit-frontend-root" data-portal="quick-order"></div>';
	}

	/**
	 * Output the React mount point for Login.
	 */
	public function render_login( $atts ) {
		return '<div id="b2bkit-frontend-root" data-portal="login"></div>';
	}

	/**
	 * Output the React mount point for Registration.
	 */
	public function render_registration( $atts ) {
		return '<div id="b2bkit-frontend-root" data-portal="registration"></div>';
	}
}
