<?php
/**
 * Acowebs feedback client: deactivation feedback helper.
 *
 * Shared by every Acowebs plugin (Free and PRO). The class is wrapped in a `class_exists()` guard,
 * so loading it from several plugins at once never causes a fatal error. The first copy loaded wins,
 * so do NOT rename the class, the constant or the filter, and keep the public methods backward
 * compatible. Call the methods through an instance (`( new Acowebs_Feedback_Client() )->...`) so
 * the call works with every shipped copy of this class.
 *
 * REQUIREMENTS: WordPress 5.0+, PHP 7.1+.
 *
 * @package Acowebs_Feedback
 */

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName, Generic.Files.OneObjectStructurePerFile

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Do not load directly.
}

/*
 * The public API base URL (no trailing slash). IMPORTANT: this URL must never change after plugins
 * ship, because old plugin versions keep posting to it.
 * Sites can override it with the `acowebs_feedback_api_url` filter.
 */
if ( ! defined( 'ACOWEBS_FEEDBACK_API' ) ) {
	define( 'ACOWEBS_FEEDBACK_API', 'https://audience.acowebs.com' );
}

if ( ! class_exists( 'Acowebs_Feedback_Client' ) ) {

	/**
	 * Sends deactivation feedback to the Acowebs feedback API.
	 */
	class Acowebs_Feedback_Client {

		/**
		 * Version of this helper. Bump when you change it.
		 */
		const VERSION = '1.0.0';

		/**
		 * The API base URL, passed through the `acowebs_feedback_api_url` filter.
		 *
		 * @return string URL without a trailing slash.
		 */
		public static function api_url() {
			/**
			 * Filters the Acowebs feedback API base URL.
			 *
			 * @param string $url Base URL, no trailing slash.
			 */
			$url = apply_filters( 'acowebs_feedback_api_url', ACOWEBS_FEEDBACK_API );

			return untrailingslashit( (string) $url );
		}

		/**
		 * Information about this site, sent with every deactivation.
		 *
		 * @return array
		 */
		public static function site_info(): array {
			return array(
				'site_url'      => home_url(),
				'site_name'     => get_bloginfo( 'name' ),
				'wp_version'    => get_bloginfo( 'version' ),
				'wc_version'    => defined( 'WC_VERSION' ) ? WC_VERSION : null,
				'php_version'   => PHP_VERSION,
				'site_language' => get_locale(),
			);
		}

		/**
		 * Sends deactivation feedback. Non-blocking, never throws.
		 *
		 * @param array $args {
		 *     Feedback details. They are merged over site_info(), so any site_info() key can be overridden.
		 *
		 *     @type string $plugin         Canonical plugin name. Free and PRO must send the same value.
		 *     @type string $edition        'free' or 'pro'.
		 *     @type string $plugin_version Plugin version.
		 *     @type string $plugin_slug    Plugin slug.
		 *     @type string $reason         Short reason text (the option the user picked).
		 *     @type string $reason_details Free-text details.
		 *     @type string $name           Name the user typed (optional, may be empty).
		 *     @type string $email          Email the user typed (optional, may be empty).
		 *     @type bool   $consent        True only if the user ticked "Acowebs may contact me".
		 * }
		 * @return void
		 */
		public static function send_deactivation( array $args ): void {
			try {
				$args = wp_parse_args(
					$args,
					array(
						'plugin'         => '',
						'edition'        => 'free',
						'plugin_version' => '',
						'plugin_slug'    => '',
						'reason'         => '',
						'reason_details' => '',
						'name'           => '',
						'email'          => '',
						'consent'        => false,
					)
				);

				$payload = array_merge( self::site_info(), $args );

				// Required by the API. Skip silently rather than send a record that would be rejected.
				if ( '' === trim( (string) $payload['plugin'] ) || '' === trim( (string) $payload['site_url'] ) ) {
					return;
				}

				$payload['edition'] = strtolower( trim( (string) $payload['edition'] ) );
				$payload['consent'] = (bool) $payload['consent'];

				// The API rejects null for text fields (for example wc_version without WooCommerce). Leave them out.
				$payload = array_filter(
					$payload,
					static function ( $value ) {
						return null !== $value;
					}
				);

				wp_remote_post(
					self::api_url() . '/v1/deactivation',
					array(
						'method'      => 'POST',
						'timeout'     => 5,
						'blocking'    => false, // Fire and forget: never wait for the API.
						'redirection' => 0,
						'headers'     => array(
							'Content-Type' => 'application/json',
						),
						'body'        => wp_json_encode( $payload ),
					)
				);
			} catch ( \Throwable $e ) {
				// Feedback must never break deactivation. Ignore everything.
				return;
			}
		}
	}
}
