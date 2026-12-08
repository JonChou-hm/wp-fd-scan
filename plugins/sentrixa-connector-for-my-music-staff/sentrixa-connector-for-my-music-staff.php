<?php
/**
 * Plugin Name: Sentrixa Connector for My Music Staff
 * Plugin URI: https://sentrixa.co.uk/wordpress-plugins/
 * Description: Shows the Student Portal / Login widget from your My Music Staff account anywhere on your site with a shortcode. Independent plugin, not affiliated with or endorsed by My Music Staff.
 * Version: 1.3.0
 * Requires at least: 5.6
 * Requires PHP: 7.4
 * Author: Sentrixa
 * Author URI: https://sentrixa.co.uk
 * License: GPL v2 or later
 * Text Domain: sentrixa-connector-for-my-music-staff
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMMSC_VERSION', '1.3.0' );
define( 'SMMSC_FILE', __FILE__ );
define( 'SMMSC_DIR', plugin_dir_path( __FILE__ ) );

require SMMSC_DIR . 'includes/sentrixa-profile.php'; // Shared Sentrixa site profile (the same file ships in every Sentrixa plugin).
require SMMSC_DIR . 'includes/settings-page.php';

/** Existing contact email, for the shared profile import (never overwrites). */
function sentrixa_mms_profile_import() {
	return array( 'booking_email' => get_option( 'sentrixa_mms_contact_email', '' ) );
}
sentrixa_profile_register( 'sentrixa-connector-for-my-music-staff', SMMSC_VERSION, array(
	'fields' => array(
		'booking_email' => array(
			'group' => 'contact',
			'type'  => 'email',
			'label' => 'Booking enquiries email',
			'help'  => 'Where booking and enquiry forms are sent. Falls back to the public email.',
		),
	),
	'import' => 'sentrixa_mms_profile_import',
	'uses'   => array( 'booking_email', 'email' ),
) );

/**
 * The contact-form recipient email address configured in Settings, or an
 * empty string if none is set (callers should fall back to the site admin
 * email in that case).
 */
function sentrixa_mms_contact_email() {
	$email = get_option( 'sentrixa_mms_contact_email', '' );
	if ( ! $email && function_exists( 'sentrixa_profile_get' ) ) {
		$email = sentrixa_profile_get( 'booking_email', sentrixa_profile_get( 'email' ) ); // Fall back to the shared Sentrixa site profile.
	}
	return $email && is_email( $email ) ? $email : '';
}

/**
 * Whether a URL is an https My Music Staff address (mymusicstaff.com or a subdomain).
 */
function sentrixa_mms_is_trusted_url( $url ) {
	$parts = wp_parse_url( $url );
	if ( empty( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return false;
	}
	if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) {
		return false;
	}
	return (bool) preg_match( '/(^|\.)mymusicstaff\.com$/i', $parts['host'] );
}

/**
 * Pull the trusted widget script URLs out of pasted embed code. Anything that
 * is not an external <script src="https://...mymusicstaff.com/..."> tag
 * (inline scripts, other hosts, any other markup) is ignored.
 *
 * @return string[] Raw (unescaped) URLs.
 */
function sentrixa_mms_extract_widget_urls( $code ) {
	$urls = array();
	if ( ! is_string( $code ) || ! preg_match_all( '#<script\b([^>]*)>(.*?)</script\s*>#is', $code, $tags, PREG_SET_ORDER ) ) {
		return $urls;
	}
	foreach ( $tags as $tag ) {
		if ( '' !== trim( $tag[2] ) ) {
			continue;
		}
		if ( ! preg_match( '#\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $tag[1], $src ) ) {
			continue;
		}
		$url = esc_url_raw( html_entity_decode( '' !== $src[1] ? $src[1] : $src[2], ENT_QUOTES ), array( 'https' ) );
		if ( $url && sentrixa_mms_is_trusted_url( $url ) ) {
			$urls[] = $url;
		}
	}
	return $urls;
}

/**
 * The saved widget code, as validated script tags (one per line).
 */
function sentrixa_mms_widget_code() {
	$tags = array();
	foreach ( sentrixa_mms_extract_widget_urls( get_option( 'sentrixa_mms_widget_code', '' ) ) as $url ) {
		$tags[] = '<script src="' . esc_url( $url ) . '"></script>';
	}
	return implode( "\n", $tags );
}

/**
 * [sentrixa_mms_widget] - output the My Music Staff Student Portal / Login
 * widget wherever it is placed. Falls back to a friendly notice if no code
 * has been added yet.
 */
function sentrixa_mms_widget_shortcode( $atts ) {
	$code = sentrixa_mms_widget_code();

	if ( ! $code ) {
		return '<p class="sentrixa-mms-notice">' . esc_html__(
			'The My Music Staff portal will appear here once its widget code has been added under Settings → My Music Staff.',
			'sentrixa-connector-for-my-music-staff'
		) . '</p>';
	}

	return $code; // Rebuilt above from validated My Music Staff URLs only, each passed through esc_url().
}
add_shortcode( 'sentrixa_mms_widget', 'sentrixa_mms_widget_shortcode' );

if ( is_readable( SMMSC_DIR . 'pro/legacy.php' ) ) {
	require_once SMMSC_DIR . 'pro/legacy.php';
}

/**
 * "Settings" link on the Plugins list row.
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'sentrixa_mms_action_links' );
function sentrixa_mms_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=sentrixa-mms' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'sentrixa-connector-for-my-music-staff' ) . '</a>' );
	return $links;
}
