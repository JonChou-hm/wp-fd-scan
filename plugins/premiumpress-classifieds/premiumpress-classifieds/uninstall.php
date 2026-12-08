<?php
/**
 * Uninstall: remove the plugin's own options only.
 *
 * Listings, terms, reviews and favourites are deliberately kept — they are the
 * site owner's content, and a PremiumPress theme reads the same data.
 *
 * @package PremiumPress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ppclassifieds_settings' );
delete_option( 'ppclassifieds_rewrite_version' );
delete_option( 'ppclassifieds_pages' );
delete_option( 'ppclassifieds_setup_done' );
delete_option( 'ppclassifieds_switch_failed' );
delete_option( 'ppclassifieds_import_failed_photos' );
delete_option( 'ppclassifieds_design' );
delete_option( 'ppclassifieds_brand' );
delete_option( 'ppclassifieds_niche' );
delete_option( 'ppclassifieds_niche_terms' );
delete_option( 'ppclassifieds_home_place' );
delete_option( 'ppclassifieds_home_answered' );
delete_option( 'ppclassifieds_fields_handed' );
delete_metadata( 'user', 0, 'ppclassifieds_setup_box_closed', '', true );
// Custom field definitions (ppclassifieds_fields) are kept: they describe the owner's listing details.
wp_clear_scheduled_hook( 'ppclassifieds_daily' );
