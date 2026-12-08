<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/entity-storage.php';
require_once __DIR__ . '/schema-generator.php';
require_once __DIR__ . '/geo-audit.php';
require_once __DIR__ . '/llm-payload.php';
require_once __DIR__ . '/rest.php';

register_activation_hook(FAJAEDEAI_GEO_PATH . 'fajaedeai-geo.php', ['FajaedeAI_Geo_Entity_Storage', 'maybe_install']);
add_action('admin_init', ['FajaedeAI_Geo_Entity_Storage', 'maybe_install']);   // also after an update from 0.1.0

/**
 * Editor sidebar. The script is plain, readable JavaScript (no build step), so the source is the file itself.
 */
add_action('enqueue_block_editor_assets', function () {
    $handle = 'fajaedeai-geo-editor';
    wp_enqueue_script(
        $handle,
        FAJAEDEAI_GEO_URL . 'assets/js/editor.js',
        ['wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch'],
        // Version + file time: a reinstalled build is always loaded fresh, never the browser's cached copy.
        FAJAEDEAI_GEO_VERSION . '.' . (int) filemtime(FAJAEDEAI_GEO_PATH . 'assets/js/editor.js'),
        true
    );
    wp_add_inline_script($handle, 'window.fajaedeGeoData = ' . wp_json_encode([
        'restPath' => '/fajaedeai-geo/v1',
        'canManageSiteEntities' => current_user_can('manage_options'),
        'activeSeoPlugins' => array_keys(array_filter(fajaedeai_geo_active_seo_plugins())),
    ]) . ';', 'before');
    wp_set_script_translations($handle, 'fajaedeai-geo', FAJAEDEAI_GEO_PATH . 'languages');
});

/**
 * Schema on the front end. No other SEO plugin: the full graph. Another SEO plugin prints the page schema:
 * only the business block, so the local details are always there and nothing appears twice.
 */
add_action('wp_head', function () {
    if (!is_singular() || apply_filters('fajaedeai_geo_disable_schema', false)) {
        return;
    }
    $post_id = (int) get_queried_object_id();
    $schema = fajaedeai_geo_can_output_schema()
        ? FajaedeAI_Geo_Schema_Generator::generate_for_post($post_id)
        : FajaedeAI_Geo_Schema_Generator::generate_business_only($post_id);
    if ($schema) {
        wp_print_inline_script_tag(FajaedeAI_Geo_Schema_Generator::to_json($schema), ['type' => 'application/ld+json']);
    }
});
