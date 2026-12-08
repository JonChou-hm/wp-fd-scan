<?php
/**
 * Plugin Name:       Digitrix Labs Passkeys and Email Link Access
 * Plugin URI:        https://digitrixlabs.io/
 * Description:       Log in instantly using secure, time-limited login links sent to your email, or biometric passkeys (fingerprint/face ID) via FIDO2/WebAuthn. A professional-grade, secure, passwordless authentication plugin by Digitrix Labs.
 * Version:           1.0.4
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Digitrix Labs
 * Author URI:        https://github.com/anowarbhai
 * License:           GPL-2.0+
 * Text Domain:       digitrix-labs-passkeys-and-email-link-access
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define Plugin Constants
define( 'DIGITRIX_LABS_PE_ACCESS_VERSION', '1.0.4' );
define( 'DIGITRIX_LABS_PE_ACCESS_PATH', plugin_dir_path( __FILE__ ) );
define( 'DIGITRIX_LABS_PE_ACCESS_URL', plugin_dir_url( __FILE__ ) );
define( 'DIGITRIX_LABS_PE_ACCESS_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Autoloader for lbuchs\WebAuthn library.
 */
spl_autoload_register( function ( $class ) {
	$prefix = 'lbuchs\\WebAuthn\\';
	$base_dir = DIGITRIX_LABS_PE_ACCESS_PATH . 'includes/lib/WebAuthn/';

	$len = strlen( $prefix );
	if ( strncmp( $prefix, $class, $len ) !== 0 ) {
		return;
	}

	$relative_class = substr( $class, $len );
	$file = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

	if ( file_exists( $file ) ) {
		require_once $file;
	}
} );

/**
 * Autoloader for Digitrix Labs Passkeys and Email Link Access classes.
 */
spl_autoload_register( function ( $class ) {
	// Project-specific namespace prefix
	$prefix = 'DigitrixLabs\\PasskeysEmailLinkAccess\\';

	// Base directory for the namespace prefix
	$base_dir = DIGITRIX_LABS_PE_ACCESS_PATH . 'includes/';

	// Does the class use the namespace prefix?
	$len = strlen( $prefix );
	if ( strncmp( $prefix, $class, $len ) !== 0 ) {
		// No, move to the next registered autoloader
		return;
	}

	// Get the relative class name
	$relative_class = substr( $class, $len );

	// Replace namespace separators with directory separators, convert to lowercase
	// and construct the filename according to WP standards: class-magic-login-lowercase-name.php
	$parts = explode( '\\', $relative_class );
	$file_parts = array_map( function( $part ) {
		return strtolower( str_replace( '_', '-', $part ) );
	}, $parts );

	// Build path
	$filename = 'class-magic-login-' . implode( '-', $file_parts ) . '.php';
	$file = $base_dir . $filename;

	// If the file exists, require it
	if ( file_exists( $file ) ) {
		require_once $file;
	}
} );

/**
 * Activation logic.
 */
register_activation_hook( __FILE__, function() {
	// Set default settings
	if ( false === get_option( 'digitrix_labs_pe_access_settings' ) ) {
		$defaults = array(
			'enabled'            => '1',
			'integrate_wp_login' => '1',
			'expiration'         => '10', // 10 minutes
			'throttle'           => '60', // 60 seconds
			'redirect_url'       => admin_url(),
			'enable_honeypot'    => '1',
			'enable_passkeys'    => '0', // Disabled by default
			'hourly_limit'       => '5', // 5 requests per hour
			'block_duration'     => '24', // 24 hours lock
			'role_redirects'     => array(),
			'disable_passwords'  => array(),
			'email_subject'      => __( 'Your Secure Login Link for {site_name}', 'digitrix-labs-passkeys-and-email-link-access' ),
			'email_body'         => sprintf(
				"<div style=\"font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px; background-color: #ffffff;\">\n" .
				"  <h2 style=\"color: #1a202c; margin-top: 0;\">%s</h2>\n" .
				"  <p style=\"color: #4a5568; font-size: 16px; line-height: 1.5;\">%s</p>\n" .
				"  <div style=\"text-align: center; margin: 30px 0;\">\n" .
				"    <a href=\"{login_link}\" style=\"background-color: #4f46e5; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block; font-size: 16px;\">%s</a>\n" .
				"  </div>\n" .
				"  <p style=\"color: #718096; font-size: 14px; line-height: 1.5;\">%s {expiration_time} %s</p>\n" .
				"  <hr style=\"border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;\">\n" .
				"  <p style=\"color: #a0aec0; font-size: 12px; text-align: center;\">%s</p>\n" .
				"</div>",
				esc_html__( 'Hello!', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'You requested a passwordless login link to access your account. Click the button below to log in instantly. This link is valid for one use only.', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'Log In Instantly', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'Note: This link will expire in', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'minutes for security reasons. If you did not request this link, please ignore this email.', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'This is an automated security message. Please do not reply.', 'digitrix-labs-passkeys-and-email-link-access' )
			),
		);
		update_option( 'digitrix_labs_pe_access_settings', $defaults );
	}
} );

/**
 * Deactivation logic.
 */
register_deactivation_hook( __FILE__, function() {
	// Clean up transients on deactivation if needed (optional)
} );

// Initialize components
add_action( 'plugins_loaded', function() {
	// Initialize Settings Page (Admin)
	if ( is_admin() ) {
		\DigitrixLabs\PasskeysEmailLinkAccess\Settings::get_instance();
	}

	// Initialize Authentication and Token Checking Engine
	\DigitrixLabs\PasskeysEmailLinkAccess\Auth::get_instance();

	// Initialize Form and Shortcode handler
	\DigitrixLabs\PasskeysEmailLinkAccess\Form::get_instance();

	// Initialize Passkey (FIDO2 Biometric) Login Engine
	\DigitrixLabs\PasskeysEmailLinkAccess\Passkeys::get_instance();
} );
