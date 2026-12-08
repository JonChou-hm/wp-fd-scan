<?php
/**
 * Fired during plugin activation.
 *
 * @package           TraceSignals
 * @subpackage        Includes
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 */
class Tracesig_Activator {

	/**
	 * Activation logic.
	 *
	 * Checks for dependencies and initializes default options.
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide.
	 */
	public static function tracesig_activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			$sites = get_sites( array( 'fields' => 'ids' ) );
			foreach ( $sites as $blog_id ) {
				switch_to_blog( $blog_id );
				self::tracesig_activate_for_site();
				restore_current_blog();
			}
		} else {
			self::tracesig_activate_for_site();
		}
	}

	/**
	 * Get the real domain, even in WP-CLI where home_url() might fail due to dynamic wp-config.php.
	 */
	private static function get_real_domain() {
		$domain = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( empty( $domain ) ) {
			global $wpdb;
			$home   = $wpdb->get_var( "SELECT option_value FROM $wpdb->options WHERE option_name = 'home'" );
			$domain = wp_parse_url( $home, PHP_URL_HOST );
		}
		if ( empty( $domain ) && isset( $_SERVER['HTTP_HOST'] ) ) {
			$domain = $_SERVER['HTTP_HOST'];
		}
		return preg_replace( '/^www\./', '', (string) $domain );
	}

	/**
	 * Run activation logic for a single site.
	 */
	private static function tracesig_activate_for_site() {
		// Initialize default settings (only if not exists).
		$existing = get_option( 'tracesig_pixel_data' );
		if ( false === $existing ) {
			$domain = self::get_real_domain();

			$defaults = array(
				'active_domain'      => $domain,
				'install_date'       => current_time( 'mysql' ),
				'version'            => TRACESIG_VERSION,
			);
			add_option( 'tracesig_pixel_data', $defaults );
		}

		// Flush rewrite rules.
		flush_rewrite_rules();

		// Register with Central API.
		$current_options = get_option( 'tracesig_pixel_data', array() );
		if ( empty( $current_options['subscription_id'] ) ) {
			$response = wp_remote_post( 'https://tracesignals-gate.vercel.app/api/register', array(
				'method'      => 'POST',
				'timeout'     => 15,
				'redirection' => 5,
				'httpversion' => '1.0',
				'blocking'    => true,
				'sslverify'   => false,
				'user-agent'  => 'TraceSignals/1.0 (' . self::get_real_domain() . ')',
				'headers'     => array( 
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json'
				),
				'body'        => wp_json_encode( array(
					'domain' => self::get_real_domain(),
					'email'  => get_option( 'admin_email' )
				) )
			) );

			if ( ! is_wp_error( $response ) ) {
				$body = json_decode( wp_remote_retrieve_body( $response ), true );

				if ( ! empty( $body['success'] ) && ! empty( $body['subscription_id'] ) ) {
					$current_options['subscription_id'] = sanitize_text_field( $body['subscription_id'] );
					
					// If the API returned existing plugin_data, restore it!
					if ( ! empty( $body['plugin_data'] ) && is_array( $body['plugin_data'] ) ) {
						$current_options = array_merge( $current_options, $body['plugin_data'] );
					}
					
					// Ensure domain is saved if missing
					if ( empty( $current_options['active_domain'] ) ) {
						$current_options['active_domain'] = self::get_real_domain();
					}
					
					update_option( 'tracesig_pixel_data', $current_options );
				}
			} else {
				// We intentionally swallow the error in production so the plugin still activates
			}
		}
	}
}
