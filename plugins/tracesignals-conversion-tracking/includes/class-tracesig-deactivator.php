<?php
/**
 * Fired during plugin deactivation.
 *
 * @package           TraceSignals
 * @subpackage        Includes
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 */
class Tracesig_Deactivator {

	/**
	 * Deactivation logic.
	 *
	 * Clean up temporary data.
	 *
	 * @param bool $network_wide Whether the plugin is being deactivated network-wide.
	 */
	public static function tracesig_deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			$sites = get_sites( array( 'fields' => 'ids' ) );
			foreach ( $sites as $blog_id ) {
				switch_to_blog( $blog_id );
				self::tracesig_deactivate_for_site();
				restore_current_blog();
			}
		} else {
			self::tracesig_deactivate_for_site();
		}
	}

	/**
	 * Get the real domain, even in WP-CLI where home_url() might fail.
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
	 * Run deactivation logic for a single site.
	 */
	private static function tracesig_deactivate_for_site() {
		// Fetch options BEFORE deleting them so we can notify the API
		$current_options = get_option( 'tracesig_pixel_data', array() );
		$domain = self::get_real_domain();

		// Notify Central API of deactivation using generic update endpoint.
		if ( ! empty( $current_options['subscription_id'] ) ) {
			wp_remote_post( 'https://tracesignals-gate.vercel.app/api/update', array(
				'method'      => 'POST',
				'timeout'     => 15,
				'redirection' => 5,
				'httpversion' => '1.0',
				'blocking'    => false, // Non-blocking so it doesn't slow down WP deactivation
				'sslverify'   => false,
				'user-agent'  => 'TraceSignals/1.0 (' . $domain . ')',
				'headers'     => array( 
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json'
				),
				'body'        => wp_json_encode( array(
					'domain'          => $domain,
					'subscription_id' => $current_options['subscription_id'],
					'updates'         => array(
						'status' => 'deactive'
					)
				) )
			) );
		}

		// Delete local settings to simulate full reset on deactivation
		delete_option( 'tracesig_pixel_data' );
		delete_transient( 'tracesig_cache' );

		// Flush rewrite rules.
		flush_rewrite_rules();
	}
}
