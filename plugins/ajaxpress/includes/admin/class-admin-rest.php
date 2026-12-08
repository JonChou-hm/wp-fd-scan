<?php

/**
 * Admin REST API for AjaxPress.
 *
 * @package AjaxPress
 * @since 2.0.0
 */
// Namespace.
namespace AjaxPress\Admin;

// Exit if access directly.
defined('ABSPATH') || die('Uhu, we don\'t do this here');

if ( ! class_exists(__NAMESPACE__ . '\REST') ) {
	/**
	 * Admin REST API for AjaxPress.
	 */
	class REST extends \AjaxPress\Base {


		/**
		 * Actions
		 */
		public function actions() {
			add_action('rest_api_init', array( $this, 'register_rest_endpoints' ));
		}

		/**
		 * Register REST Endpoints.
		 *
		 * @return void
		 */
		public function register_rest_endpoints() {

			// Save settings.
			register_rest_route('ajaxpress', 'settings', array(
				'methods' => array( 'POST' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'callback' => array( $this, 'save_settings' ),
			));

			// Update license.
			register_rest_route('ajaxpress', 'license', array(
				'methods' => array( 'GET', 'POST' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'callback' => array( $this, 'update_license' ),
			));


			// Save diagnostic permission.
			register_rest_route('ajaxpress', 'diagnostic-permission', array(
				'methods' => array( 'POST' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'callback' => array( $this, 'save_diagnostic_permission' ),
			));

			// Tour state.
			register_rest_route('ajaxpress', 'tour', array(
				'methods' => array( 'GET', 'POST' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'callback' => array( $this, 'handle_tour_state' ),
			));
		}

		/**
		 * Permission callback.
		 *
		 * @return bool
		 */
		public function permission_callback() {
			return current_user_can( 'manage_options' );
		}

		/**
		 * Save settings.
		 *
		 * @param $request WP REST Request.
		 * @return \WP_REST_Response
		 */
		public function save_settings( $request ) {
			$requested_settings = $request->get_param('settings');

			$options = new \AjaxPress\Options();

			$options->update_settings($requested_settings);

			return rest_ensure_response(array(
				'success' => true,
				'message' => __('Settings updated.', 'ajaxpress'),
			));
		}

		/**
		 * Update license information.
		 *
		 * @param $request
		 * @return \WP_REST_Response
		 */
		public function update_license( $request ) {
			$license = self::sanitize_license( $request->get_param('license') );

			// Premium settings are intentionally left untouched on any license
			// change: enforcement is runtime-only via filter_premium_settings(),
			// so configuration survives license hiccups and re-activation.
			if ( empty( $license ) ) {
				delete_option( 'ajaxpress_license' );
			} else {
				update_option( 'ajaxpress_license', $license );
			}

			return rest_ensure_response([
				'success' => true,
				'message' => __( 'License updated.', 'ajaxpress' ),
			]);
		}

		/**
		 * Keep only the license fields the plugin uses, each cleaned.
		 *
		 * @param mixed $license License record sent by the settings app.
		 * @return array Empty when there is no usable key.
		 */
		public static function sanitize_license( $license ) {
			if ( ! is_array( $license ) || empty( $license['key'] ) || ! is_scalar( $license['key'] ) ) {
				return array();
			}

			$text   = array( 'key', 'plan_name', 'plan_type', 'expires_at', 'subscription_status', 'product_name' );
			$counts = array( 'activations', 'activation_limit', 'activations_remaining' );
			$clean  = array();

			foreach ( $text as $field ) {
				if ( isset( $license[ $field ] ) && is_scalar( $license[ $field ] ) ) {
					$clean[ $field ] = sanitize_text_field( (string) $license[ $field ] );
				}
			}
			foreach ( $counts as $field ) {
				if ( isset( $license[ $field ] ) && is_numeric( $license[ $field ] ) ) {
					$clean[ $field ] = absint( $license[ $field ] );
				}
			}
			$clean['status'] = isset( $license['status'] ) && is_scalar( $license['status'] ) ? sanitize_key( (string) $license['status'] ) : '';

			return $clean;
		}

		/**
		 * Save diagnostic permission.
		 *
		 * @param $request
		 * @return \WP_REST_Response
		 */
		public function save_diagnostic_permission( $request ) {

			$allowed = $request->get_param('allowed');
			$allowed = filter_var( $allowed, FILTER_VALIDATE_BOOLEAN );

			update_option( 'ajaxpress_diagnostic_permission', $allowed ? 'allowed' : 'denied', false );

			// The install is counted with the admin's consent, once per install.
			if ( $allowed && ! get_option( 'ajaxpress_install_reported' ) && function_exists( 'ajaxpress_packedge_event' ) ) {
				ajaxpress_packedge_event( 'product.installed' );
				update_option( 'ajaxpress_install_reported', 1, false );
			}

			return rest_ensure_response(array(
				'success' => true,
				'message' => __('Permission saved.', 'ajaxpress'),
			));
		}

		/**
		 * Handle tour state (GET/POST).
		 *
		 * @param $request
		 * @return \WP_REST_Response
		 */
		public function handle_tour_state( $request ) {
			$user_id = get_current_user_id();

			if ( $request->get_method() === 'GET' ) {
				$mode         = get_user_meta( $user_id, 'ajaxpress_tour_mode', true );
				$dismissed_at = get_user_meta( $user_id, 'ajaxpress_tour_dismissed_at', true );

				return rest_ensure_response(array(
					'success'      => true,
					'completed'    => (bool) get_user_meta( $user_id, 'ajaxpress_tour_completed', true ),
					'mode'         => $mode ? $mode : 'quick',
					'dismissed_at' => $dismissed_at ? $dismissed_at : null,
				));
			}

			// POST - update tour state
			if ( $request->has_param('completed') ) {
				update_user_meta( $user_id, 'ajaxpress_tour_completed', (bool) $request->get_param('completed') );
			}

			if ( $request->has_param('mode') ) {
				$mode = sanitize_text_field( $request->get_param('mode') );
				if ( in_array( $mode, array( 'quick', 'extended' ), true ) ) {
					update_user_meta( $user_id, 'ajaxpress_tour_mode', $mode );
				}
			}

			if ( $request->has_param('dismissed_at') ) {
				$dismissed_at = $request->get_param('dismissed_at');
				update_user_meta( $user_id, 'ajaxpress_tour_dismissed_at', $dismissed_at ? (int) $dismissed_at : null );
			}

			return rest_ensure_response(array(
				'success' => true,
				'message' => __('Tour state updated.', 'ajaxpress'),
			));
		}

	}

	// Let's start.
	REST::start();
}
