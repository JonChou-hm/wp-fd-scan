<?php
/**
 * Rank Forge — uninstall cleanup.
 *
 * Fired when the user clicks "Delete" on the Plugins screen, NOT on
 * deactivation. When the operator asked for it we drop the two
 * Rank-Forge–owned tables, every option we registered, every transient we
 * cached, and every postmeta key we stored on user content.
 *
 * The content (analyses, redirects, titles and descriptions, every setting)
 * goes ONLY by the "Delete Rank Forge data on uninstall" checkbox on the
 * Settings screen, stored as 'rankforge_delete_data_on_uninstall' and off by
 * default (decision Q125, 2026-10-26: the rule Guard, Flow, Velocity and Draft
 * Forge follow). Until then deleting the plugin wiped everything unless the
 * owner had set 'rankforge_keep_data_on_uninstall' by hand, which nothing in
 * the interface mentioned.
 *
 * Whatever the checkbox says, the credentials go (Google tokens and client
 * secret, the licence record, the credits connection), the managed robots.txt
 * is taken back, the plugin's cron events are cleared, and the suite's shared
 * state is settled by the
 * last-Forge-product rule. The old 'rankforge_keep_data_on_uninstall' = 1 is
 * still honoured, now as a veto: it keeps the content even when the box was
 * ticked.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}



// Who else is on the site — decided once, for the whole network

// The plugin files are the network's, the options and tables are each site's. Whether another Forge
// product is left is asked once, from the line-up at the moment of deletion
// (Forge_Suite_Registry::neighbour_on_site); everything below that touches a site's database then
// runs on every site of the network (Forge_Queue::for_each_site; a single call on a site without a
// network). Plugin classes are not loaded while this file runs, so the registry and the queue class
// are loaded from this plugin's own folder unless a sibling already did. No registry, an older copy
// without the method (a sibling loaded it, so a neighbour is still here), no plugin API, a registry
// that names nobody else: the answer is not false, and the suite's state stays, the harmless answer.
if (!class_exists('Forge_Suite_Registry') && is_readable(__DIR__ . '/includes/class-forge-suite-registry.php')) {
    require_once __DIR__ . '/includes/class-forge-suite-registry.php';
}
if (!class_exists('Forge_Queue') && is_readable(__DIR__ . '/includes/class-forge-queue.php')) {
    require_once __DIR__ . '/includes/class-forge-queue.php';
}
$rankforge_alone = method_exists('Forge_Suite_Registry', 'neighbour_on_site')
    && false === Forge_Suite_Registry::neighbour_on_site('rankforge');

$rankforge_uninstall_site = function () use ($rankforge_alone) {

// 0. Credentials — deleted unconditionally, before the delete-data opt-in.
// The default (keep) exists to preserve the operator's SEO work (analyses,
// redirects, post meta) across a reinstall. Secrets are not work: the
// Google OAuth tokens and the licence record are useless to a reinstall,
// which re-authorises and re-connects, and dangerous to leave sitting in
// wp_options for whoever next reads a database dump.

$rankforge_credential_options = [
    'rankforge_gsc_access_token',
    'rankforge_gsc_refresh_token',
    'rankforge_gsc_token_expires',
    'rankforge_gsc_client_id',
    'rankforge_gsc_client_secret',
    'rankforge_license_data',
    // The connection of this site to the owner's Avakode account (credits token, encrypted).
    // Present only in the Avakode build; delete_option on a missing option is a no-op. No call
    // to the API is made here: the owner can remove the site in their Avakode account.
    'rankforge_credits_connection',
];

foreach ( $rankforge_credential_options as $rankforge_credential ) {
    delete_option( $rankforge_credential );
    delete_site_option( $rankforge_credential ); // multisite safety
}

// ...and the one-time note the AI credits card keeps after a connect or a disconnect: a transient per
// user, <option>_result_<user id>, two wp_options rows each. The general
// transient sweep below runs only when the data is to be deleted, so these go here, by whole prefix.
global $wpdb;
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one prepared DELETE of this plugin's own transients by whole-word prefix through esc_like
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        '_transient_' . $wpdb->esc_like( 'rankforge_credits_connection_result_' ) . '%',
        '_transient_timeout_' . $wpdb->esc_like( 'rankforge_credits_connection_result_' ) . '%'
    )
);

// The rows of the AI retry layer (Forge_AI_Retry, prefix 'rfa': one per unit of AI work, the locks, the kept values, its
// sweep mark) and what the layer before the loader kept in transients: technical state of this plugin's requests, not the
// owner's content, so they go with or without the delete-data box (Q125 is about content). Prefix 'rfa' is Rank's alone.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one prepared DELETE of this plugin's own rows by whole-word prefix through esc_like
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_forge_ai_retry_rfa_' ) . '%',
        '_transient_' . $wpdb->esc_like( 'forge_ai_retry_rfa_' ) . '%',
        '_transient_timeout_' . $wpdb->esc_like( 'forge_ai_retry_rfa_' ) . '%'
    )
);
// Beside them, on the posts: which AI fixes were saved within the day (RANKFORGE_Rest_Api::FIX_DONE_META), so a repeat of a
// fix whose answer was lost is not charged again. The same kind of state, so it goes the same way.
delete_metadata( 'post', 0, '_rankforge_ai_fix_done', '', true );
// And the AI answers kept for a repeat (RANKFORGE_Rest_Api::ANSWER_KEPT_PREFIX, transients of a day), so a request whose
// answer the browser lost is given that answer again instead of being charged again: the same kind of state, the same way.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one prepared DELETE of this plugin's own transients by whole-word prefix through esc_like
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        '_transient_' . $wpdb->esc_like( 'rankforge_ai_answer_' ) . '%',
        '_transient_timeout_' . $wpdb->esc_like( 'rankforge_ai_answer_' ) . '%'
    )
);

// The physical robots.txt this plugin wrote names its sitemap, which goes with the plugin. Deactivation takes it away
// already; this is for the plugin that is deleted while still active (WP-CLI) and for a file that could not be removed then.
// Only a file that is ours and still what we wrote (see remove_unchanged_managed_files): the server's file and an edited
// one stay. Above the delete-data gate (the file is no content of the owner's) and before the options go: the check reads them.
if ( ! class_exists( 'RANKFORGE_Robots_Txt', false ) && is_readable( __DIR__ . '/includes/class-robots-txt.php' ) ) {
    require_once __DIR__ . '/includes/class-robots-txt.php';
}
if ( class_exists( 'RANKFORGE_Robots_Txt', false ) ) {
    // Looking at a file must never stop the clean-up of the data below (a host that forbids it, a folder that is not there).
    try {
        RANKFORGE_Robots_Txt::instance()->remove_unchanged_managed_files();
    } catch ( \Throwable $rankforge_robots_error ) {
        unset( $rankforge_robots_error );
    }
}


// Shared site state — the Pro stamp always, the rest only when this was the last Forge product

// 'forge_license_last_pro_at' (the Pro-confirmation stamp every Forge plugin reads and re-sets) goes
// every time: a neighbour that still holds a licence re-sets it on its next check, and one that
// does not must not inherit up to a day of grace from this one. Everything else the suite keeps on
// the site (the account binding, the Connect errors, the statistics options, the queue table and
// its events, the credits and updater caches) belongs to the whole suite and goes only with the last
// Forge product; while one is left, this product takes just its own entry in the Connect error
// list. The exact list, and the rule, are Forge_Queue::settle_site_on_uninstall's. Above the
// delete-data gate: that preference is about this product's content, not the suite's state. A
// sibling's older copy of the class has no such method: then only the stamp goes, and the queue is
// left to its own helper, as before.
if (method_exists('Forge_Queue', 'settle_site_on_uninstall')) {
    Forge_Queue::settle_site_on_uninstall('rankforge', $rankforge_alone);
} else {
    delete_option('forge_license_last_pro_at');
    if (method_exists('Forge_Queue', 'uninstall_shared_queue')) {
        Forge_Queue::uninstall_shared_queue('rankforge');
    }
}


// Scheduled cron jobs — always (belt-and-suspenders). The deactivation hook
// already clears these, but uninstall can fire on a still-active plugin via
// WP-CLI, so re-clear here. An event of a plugin that is gone has no callback
// to run and is not the operator's content, so the delete-data box has no say.

wp_clear_scheduled_hook( 'rankforge_daily_gsc_sync' );
wp_clear_scheduled_hook( 'rankforge_cron_scan_links' );
// 'forge_telemetry_flush' (scheduled by Forge_Telemetry, which ships in this
// package) is settled with the rest of the suite's shared state, just above:
// it goes only when Rank Forge was the last Forge product.

// Opt-IN (Q125) — read directly to avoid bootstrapping helper classes. Everything from here on is the
// operator's content, and it goes only when they ticked "Delete Rank Forge data on uninstall" on the
// Settings screen. A stored 0, an empty string or no row at all keeps the data.
if ( ! get_option( 'rankforge_delete_data_on_uninstall' ) ) {
    return;
}

// The keep flag that predates the checkbox stays as a veto: whoever wrote it down meant it.
$rankforge_keep = (int) get_option( 'rankforge_keep_data_on_uninstall', 0 );
if ( $rankforge_keep === 1 ) {
    return;
}

global $wpdb;


// 1. Tables — only the two we actually create. (Forge_Queue is shared with
// the rest of the Forge Suite, so we leave its table alone.)

$rankforge_tables = [
    $wpdb->prefix . 'rankforge_analysis',
    $wpdb->prefix . 'rankforge_redirects',
];

foreach ( $rankforge_tables as $rankforge_table ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time uninstall cleanup
    $wpdb->query( "DROP TABLE IF EXISTS `{$rankforge_table}`" );
}


// 2. Options — explicit list of every key we ever set. Any key we miss
// here will linger as orphaned wp_options rows after uninstall.

$rankforge_options = [
    // Settings + state
    'rankforge_settings',
    'rankforge_default_og_image',
    'rankforge_brand_name',
    'rankforge_product_schema',
    'rankforge_title_separator',
    'rankforge_title_templates',
    'rankforge_tax_templates',
    'rankforge_local_seo',
    'rankforge_sitemap_settings',
    'rankforge_robots_txt',
    'rankforge_archive_robots',
    'rankforge_posttype_robots',
    'rankforge_noindex_paginated',
    'rankforge_breadcrumbs',
    'rankforge_auto_links_enabled',
    'rankforge_auto_links_max',
    'rankforge_suppress_competitors',
    'rankforge_ab_advanced_acknowledged',
    'rankforge_site_audit_result',

    // Lifecycle / install metadata
    'rankforge_rename_migrated',        // flag of the rename migration (RANKFORGE_Rename_Migration::DONE_OPTION)
    'rankforge_rename_meta_repaired',   // flag of the one-time repair of duplicated _rankforge_* meta
    'rankforge_keep_data_on_uninstall', // a stored 0 is still a row (a 1 never gets here: it ends the clean-up above)
    'rankforge_delete_data_on_uninstall', // the opt-in itself: only a ticked box gets here, and uninstall means uninstall
    'rankforge_installed_at',
    'rankforge_previous_version',
    'rankforge_db_version',
    'rankforge_analysis_table_ver',
    'rankforge_redirects_table_ver',

    // Broken-links scanner state
    'rankforge_broken_links_batch_done',
    'rankforge_broken_links_batch_total',
    'rankforge_broken_links_last_scan',
    'rankforge_broken_links_scanning',
    'rankforge_broken_links_total_checked',
    'rankforge_broken_links_scope',     // what the screen says about the scan (posts done, links asked for)
    'rankforge_broken_links_seen',      // the addresses a running scan has already asked for

    // GSC integration tokens + cached metrics
    'rankforge_gsc_access_token',
    'rankforge_gsc_refresh_token',
    'rankforge_gsc_token_expires',
    'rankforge_gsc_property',
    'rankforge_gsc_client_id',
    'rankforge_gsc_client_secret',
    'rankforge_gsc_last_sync',
    'rankforge_gsc_decay_cache',
    'rankforge_gsc_rankings_cache',
    'rankforge_gsc_sync_state',
    'rankforge_gsc_data_property',
    'rankforge_gsc_connected',
    'rankforge_ga4_connected',
    'rankforge_gsc_email',
    'rankforge_ga4_property_id',        // the Google Analytics property the owner chose (Pro: RANKFORGE_Analytics::OPT_PROPERTY)
    'rankforge_ga4_property_label',     // its name, as shown on the Analytics screen (OPT_PROPERTY_LABEL)

    // License (the plugin's own copy of the licence row)
    'rankforge_license_data',
];

foreach ( $rankforge_options as $rankforge_option ) {
    delete_option( $rankforge_option );
    delete_site_option( $rankforge_option ); // multisite safety
}


// 3. Transients — name-prefix sweep is the only safe option here because
// several keys are dynamic ('rankforge_optimize_<hash>',
// 'rankforge_sitemap_<hash>', '_transient_rankforge_404_rl_<ip>'). We
// delete by prefix instead of enumerating known names.

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time uninstall cleanup
$wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '\\_transient\\_rankforge\\_%'
        OR option_name LIKE '\\_transient\\_timeout\\_rankforge\\_%'"
);
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time uninstall cleanup
$wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '\\_site\\_transient\\_rankforge\\_%'
        OR option_name LIKE '\\_site\\_transient\\_timeout\\_rankforge\\_%'"
);


// 4. Postmeta — every key we wrote to user content. delete_post_meta_by_key
// uses an indexed query, so this is fast even on large sites.

$rankforge_postmeta_keys = [
    // Analyzer + meta overrides
    '_rankforge_analysis',
    '_rankforge_focus_keyword',
    '_rankforge_meta_title',
    '_rankforge_meta_description',
    '_rankforge_canonical_url',
    '_rankforge_noindex',
    '_rankforge_nofollow',

    // Schema overrides
    '_rankforge_manual_schema',
    '_rankforge_ai_schema',
    '_rankforge_schema_type',
    '_rankforge_mpn',

    // Social (OG / Twitter) per-post overrides
    '_rankforge_og_title',
    '_rankforge_og_description',
    '_rankforge_og_image',
    '_rankforge_og_image_id',
    '_rankforge_twitter_title',
    '_rankforge_twitter_description',

    // Robots.txt per-post override
    '_rankforge_robots_txt',

    // A/B testing meta
    '_rankforge_ab_enabled',
    '_rankforge_ab_title_b',
    '_rankforge_ab_desc_b',
    '_rankforge_ab_current',
    '_rankforge_ab_start',
    '_rankforge_ab_served_a',
    '_rankforge_ab_served_b',
    '_rankforge_ab_end',
    '_rankforge_ab_gsc',
    '_rankforge_ab_acknowledge',

    // Brief / video SEO / events / recipes / reviews
    '_rankforge_brief_history',
    '_rankforge_video_url',
    '_rankforge_video_thumbnail',
    '_rankforge_video_duration',
    '_rankforge_video_description',
    '_rankforge_video_embed_url',
    '_rankforge_videos',
    '_rankforge_event_start',
    '_rankforge_event_end',
    '_rankforge_event_address',
    '_rankforge_event_location',
    '_rankforge_recipe_ingredients',
    '_rankforge_recipe_total_time',
    '_rankforge_recipe_yield',
    '_rankforge_review_item',
    '_rankforge_review_rating',

    // Indexing API submission history
    '_rankforge_indexing_history',
];

foreach ( $rankforge_postmeta_keys as $rankforge_key ) {
    delete_metadata( 'post', 0, $rankforge_key, '', true );
}


// 4b. Term meta — what the term screens of categories and tags store
// (RANKFORGE_Robots_Meta::save_term_fields).

$rankforge_termmeta_keys = [
    '_rankforge_noindex',
    '_rankforge_nofollow',
    '_rankforge_meta_title',
    '_rankforge_meta_description',
];

foreach ( $rankforge_termmeta_keys as $rankforge_key ) {
    delete_metadata( 'term', 0, $rankforge_key, '', true );
}

};

// Every site of the network (one call on a single site); a sibling's older Forge_Queue cannot walk
// the network, and then only the current site is settled, as before.
if (method_exists('Forge_Queue', 'for_each_site')) {
    Forge_Queue::for_each_site($rankforge_uninstall_site);
} else {
    $rankforge_uninstall_site(0);
}

// Network-wide, once: the updater's site transients, licence rows kept for the network and the
// suite's user meta (one table for all sites). Only the last Forge product removes them.
if (method_exists('Forge_Queue', 'settle_network_on_uninstall')) {
    Forge_Queue::settle_network_on_uninstall($rankforge_alone);
}
