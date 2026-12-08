<?php
/**
 * Utility functions available to all plugin classes.
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hash an IP address using HMAC-SHA256 with the site-specific AUTH_SALT.
 *
 * Returns a 64-character lowercase hex string suitable for storage in a
 * char(64) column. This is GDPR pseudonymisation per Art. 4(5):
 * the hash is non-reversible and site-specific (AUTH_SALT prevents
 * cross-site rainbow table attacks).
 *
 * DO NOT use wp_hash() here — it uses MD5 internally and returns a
 * 32-character string, which does not fit the char(64) column.
 *
 * @param  string $ip  Raw IP address (typically from $_SERVER['REMOTE_ADDR']).
 * @return string      64-character lowercase hex string.
 */
function li_cf7_hash_ip( $ip ) {
	$salt = ( defined( 'AUTH_SALT' ) && '' !== AUTH_SALT ) ? AUTH_SALT : wp_salt( 'auth' );
	return hash_hmac( 'sha256', $ip, $salt );
}

/**
 * Returns true if a Pro license is active.
 *
 * Defaults to false. The Pro add-on (MVP 2) overrides via:
 *   add_filter( 'li_cf7_is_pro', '__return_true' );
 *
 * NEVER hardcode true or false at feature boundaries — always call this
 * function. The filter-based gate is the only WP-native pattern that Pro
 * add-ons can override without modifying core plugin files.
 *
 * @return bool False on free install; true when Pro filter is applied.
 */
function li_cf7_is_pro() {
	return (bool) apply_filters( 'li_cf7_is_pro', false );
}

/**
 * Resolve the client IP address.
 *
 * Uses REMOTE_ADDR only — no X-Forwarded-For to prevent header spoofing.
 * Raw IP is NEVER stored; always pass through li_cf7_hash_ip() before DB write.
 *
 * @return string Raw IP address, empty string if unavailable.
 */
function li_cf7_get_client_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
		: '';
}

/**
 * Derive a deterministic, non-obvious honeypot field name for a given form.
 *
 * The name is site-specific (AUTH_SALT keyed) and form-specific (form_id).
 * It never contains 'honeypot', 'trap', 'bot', 'hidden', or 'fake'.
 * Output is identical on inject (wpcf7_form_elements) and check (wpcf7_spam) —
 * no DB or transient read required at either call site.
 *
 * Example output: li_3f9a1c204e7b
 *
 * @param  int $form_id CF7 form post ID.
 * @return string       Field name safe for use as HTML input name attribute.
 */
function li_cf7_honeypot_field_name( $form_id ) {
	$salt = ( defined( 'AUTH_SALT' ) && '' !== AUTH_SALT ) ? AUTH_SALT : wp_salt( 'auth' );
	return 'li_' . substr( hash_hmac( 'sha256', 'hp_' . (int) $form_id, $salt ), 0, 12 );
}
