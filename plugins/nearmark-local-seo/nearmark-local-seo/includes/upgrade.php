<?php
/**
 * Bring settings over from Findable Local SEO, this plugin's earlier name.
 * The old data is copied, never deleted, so switching back is always possible.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', 'nearmark_maybe_import_findable' );

/**
 * Run the one-time import in the admin if it hasn't run yet.
 */
function nearmark_maybe_import_findable() {
	if ( ! get_option( 'nearmark_findable_checked' ) && current_user_can( 'manage_options' ) ) {
		nearmark_import_findable();
	}
}

/**
 * Copy Findable Local SEO settings and page fields (once).
 */
function nearmark_import_findable() {
	if ( get_option( 'nearmark_findable_checked' ) ) {
		return;
	}
	update_option( 'nearmark_findable_checked', 1, false );

	$old = get_option( 'fls_options' );
	if ( ! is_array( $old ) || ! $old ) {
		return;
	}
	$now = get_option( 'nearmark_options', array() );
	if ( ! is_array( $now ) ) {
		$now = array();
	}
	// Same keys in both plugins. Settings already set in Nearmark win. Values are
	// cleaned again whenever they are saved; text fields are cleaned here.
	$copy = array();
	foreach ( $old as $k => $v ) {
		if ( ! is_string( $k ) || is_array( $v ) || is_object( $v ) ) {
			continue;
		}
		$copy[ sanitize_key( $k ) ] = sanitize_textarea_field( (string) $v );
	}
	update_option( 'nearmark_options', array_merge( $copy, $now ) );
	nearmark_flush();

	global $wpdb;
	foreach ( array( 'title', 'desc', 'image', 'noindex', 'decorative' ) as $k ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time copy of post meta.
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				SELECT o.post_id, %s, o.meta_value FROM {$wpdb->postmeta} o
				WHERE o.meta_key = %s AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} n WHERE n.post_id = o.post_id AND n.meta_key = %s
				)",
				'_nearmark_' . $k,
				'_fls_' . $k,
				'_nearmark_' . $k
			)
		);
	}
	if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( 'post_meta' );
	} else {
		wp_cache_flush();
	}

	// Pages may still use [findable_faq] etc.; keep those working.
	update_option( 'nearmark_legacy_shortcodes', 1, true );
}
