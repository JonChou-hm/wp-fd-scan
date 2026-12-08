<?php
/**
 * Lesuto Chameleon Commerce — Uninstall
 *
 * Fired when the plugin is deleted (not deactivated) from WordPress.
 * Cleans up every plugin option, transient, and scheduled event so a
 * fresh install starts with no leftover state.
 *
 * Note: We deliberately do NOT delete synced blog posts or attachments —
 * those are user content that the merchant may want to keep.
 *
 * @package Lesuto_Chameleon_Commerce
 */

// Abort if not called by WordPress uninstall process.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// ── Delete every lcc_* option recorded by the plugin ──
// Static known options first (kept explicit for documentation purposes).
$lesuto_known_options = [
    'lesuto_site_key',
    'lesuto_api_url',
    'lesuto_sdk_url',
    'lesuto_hub_url',
    'lesuto_ios_url',
    'lesuto_android_url',
    'lesuto_emit_organization_json_ld',
    'lesuto_cache_ttl',
    'lesuto_products_per_page',
    'lesuto_enable_store_chrome',
    'lesuto_show_header_search',
    'lesuto_show_nav_login',
    'lesuto_show_nav_cart',
    'lesuto_show_footer_newsletter',
    'lesuto_show_hub_app_cta',
    'lesuto_show_footer_strip',
    'lesuto_show_shopping_assistant',
    'lesuto_module_max_width',
    'lesuto_module_side_padding',
    'lesuto_show_hub_promo',
    'lesuto_show_powered_by_pill',
    'lesuto_show_cookie_banner',
    'lesuto_optin_migrated',
    'lesuto_blog_sync_enabled',
    'lesuto_channel_token',
    'lesuto_deployment_name',
    'lesuto_layout_template',
    'lesuto_seo_config',
    'lesuto_theme',
    'lesuto_module_config',
    'lesuto_enabled_modules',
    'lesuto_page_rules',
    'lesuto_module_theme_overrides',
    'lesuto_sdk_update_mode',
    'lesuto_pinned_sdk_version',
    'lesuto_feature_flags',
    'lesuto_min_sdk_version',
    'lesuto_module_defaults',
    'lesuto_domain_verified',
    'lesuto_webhook_id',
    'lesuto_webhook_secret',
    'lesuto_currency',
    'lesuto_page_collections',
    'lesuto_lcc_keys_migrated',
    'lesuto_lcc_keys_deleted',
    'lesuto_created_page_ids',
    'lesuto_rewrite_version',
    'lesuto_page_cache_version',
    'lesuto_footer_blurb',
    'lesuto_footer_brand',
    'lesuto_default_country',
    'lesuto_type_nav_parents',
    'lesuto_collection_facet_ids',
    'lesuto_product_page_path',
    'lesuto_search_page_path',
    'lesuto_collection_page_path',
    'lesuto_product_base',
    'lesuto_collection_base',
    'lesuto_brand_base',
    'lesuto_product_routes_enabled',
    'lesuto_collection_routes_enabled',
    'lesuto_brand_routes_enabled',
    'lesuto_routes_migrated',
    'lesuto_routes_auto_disabled',
    'lesuto_shortcode_prefix_migrated',
    'lesuto_store_knowledge',
    'lesuto_rss_rewrite_prefixed',
    'lesuto_enable_rss',
    'lesuto_collection_hero_variant',
    'lesuto_collection_hero_height',
    'lesuto_collection_hero_overlay',
    'lesuto_collection_hero_cta_text',
    'lesuto_collection_hero_cta_url',
    'lesuto_sitemap_hidden_collections',
];

foreach ( $lesuto_known_options as $lesuto_option_name ) {
    delete_option( $lesuto_option_name );
}

// ── Delete dynamically-named options ──
// Per-country channel tokens (lcc_channel_token_{country}) and any other
// lcc_* options we may have added programmatically. We use a LIKE sweep
// so future option keys that follow the lcc_ prefix are picked up too.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like( 'lcc_channel_token_' ) . '%'
    )
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- leftover per-country tokens
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like( 'lesuto_channel_token_' ) . '%'
    )
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like( 'lcc_' ) . '%'
    )
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s",
        $wpdb->esc_like( 'lesuto_' ) . '%',
        $wpdb->esc_like( '_transient' ) . '%',
        $wpdb->esc_like( '_site_transient' ) . '%'
    )
);

// ── Delete every transient (live + timeout sentinel) ──
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_lesuto_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_lesuto_' ) . '%'
    )
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_lcc_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_lcc_' ) . '%'
    )
);

// Site transients (multisite) — same shape but in sitemeta on networks.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_site_transient_lesuto_' ) . '%',
        $wpdb->esc_like( '_site_transient_timeout_lesuto_' ) . '%'
    )
);

// ── Clear scheduled cron events ──
wp_clear_scheduled_hook( 'lesuto_cache_cleanup' );
wp_clear_scheduled_hook( 'lcc_cache_cleanup' );
wp_clear_scheduled_hook( 'lesuto_sync_catalog_nav' );
wp_clear_scheduled_hook( 'lcc_sync_catalog_nav' );

// ── Drop user meta written by the auth helper ──
// (Currently none — auth uses cookies only — but reserved for future use.)
