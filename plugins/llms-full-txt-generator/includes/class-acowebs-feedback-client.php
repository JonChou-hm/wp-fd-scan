<?php
/**
 * Acowebs Feedback API client.
 *
 * Shared by every Acowebs plugin. Several plugins may ship this file, so the
 * class, constant and filter names must never change.
 *
 * @package Acowebs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'ACOWEBS_FEEDBACK_API' ) ) {
	// Never change this URL after release: installed versions keep posting to it.
	define( 'ACOWEBS_FEEDBACK_API', 'https://audience.acowebs.com' );
}

if ( ! class_exists( 'Acowebs_Feedback_Client' ) ) {

	/**
	 * Talks to the Acowebs Feedback API.
	 */
	class Acowebs_Feedback_Client {

		/**
		 * API base URL, without a trailing slash.
		 *
		 * @return string
		 */
		public function api_url() {
			return untrailingslashit( (string) apply_filters( 'acowebs_feedback_api_url', ACOWEBS_FEEDBACK_API ) );
		}

		/**
		 * Environment fields sent with every deactivation.
		 *
		 * @return array
		 */
		public function site_info() {
			return array(
				'site_url'      => home_url(),
				'site_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'wp_version'    => get_bloginfo( 'version' ),
				'wc_version'    => defined( 'WC_VERSION' ) ? WC_VERSION : null,
				'php_version'   => PHP_VERSION,
				'site_language' => get_locale(),
			);
		}

		/**
		 * Send deactivation feedback. Non-blocking; never throws or prints.
		 *
		 * @param array $args Plugin fields and the user's answers.
		 * @return bool Whether the request was dispatched.
		 */
		public function send_deactivation( array $args ) {
			try {
				$data = array_merge( $this->site_info(), $args );

				// Drop null and empty values, but keep booleans (consent: false must be sent).
				$data = array_filter(
					$data,
					static function ( $value ) {
						return null !== $value && '' !== $value && array() !== $value;
					}
				);

				wp_remote_post(
					$this->api_url() . '/v1/deactivation',
					array(
						'blocking' => false,
						'timeout'  => 5,
						'headers'  => array( 'Content-Type' => 'application/json' ),
						'body'     => wp_json_encode( $data ),
					)
				);

				return true;
			} catch ( \Throwable $e ) {
				return false;
			}
		}
	}
}
