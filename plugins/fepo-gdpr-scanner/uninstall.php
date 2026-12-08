<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Removes all fepo_gdpr_* options and Transients from the WordPress
 * database. No remote call is needed at this stage because the plugin
 * does not create a remote account (the scanner is local-only in Stufe A).
 *
 * If a remote account / stored scan history is introduced in a future
 * Bau-Stufe, add a remote deletion call here (Art. 17 DSGVO) before
 * the local option cleanup — mirror the pattern in wp-plugin/fepo/uninstall.php.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// ── Local option cleanup ─────────────────────────────────────────────────

$fepo_gdpr_options = array(
    // Reserved for Bau-Stufe 2+ (known-trackers cache, scan preferences).
    // Transients are cleaned up separately below.
);

foreach ( $fepo_gdpr_options as $fepo_gdpr_option ) {
    delete_option( $fepo_gdpr_option );
}

// ── Transient cleanup ─────────────────────────────────────────────────────
// Known-trackers list is cached as a Transient (added in Bau-Stufe 2).
delete_transient( 'fepo_gdpr_known_trackers' );
