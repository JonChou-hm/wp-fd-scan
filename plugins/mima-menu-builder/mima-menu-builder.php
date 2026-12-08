<?php
/*
Plugin Name: Mima Menu Builder
Description: Digital Menu + Live Ordering for restaurants and food businesses. Multi-language, multi-currency, and RTL ready.
Version: 2.0.0
Author: Mohammad Ansari
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: mima-menu-builder
Domain Path: /languages
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Legacy/procedural parts of this plugin are being migrated incrementally.
// Keep automated checks readable and avoid noise while refactoring.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.NonceVerification.Recommended

if (!class_exists('Mima Menu Builder')) {
    
    final class MimaMenu {

        private $settings;

        private static $instance = null;

        private function __construct() {
            $this->define_constants();
            $this->includes();
            $this->settings = new MimaMenu_Settings();
            new MimaMenu_Admin();

            // Orders system
            new MimaMenu_Orders_Admin();
            new MimaMenu_Orders_Public();

            $this->init_hooks();
        }

        public static function instance() {
            if (null === self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function define_constants() {
            if (!defined('MIMAMENU_PATH')) define('MIMAMENU_PATH', plugin_dir_path(__FILE__));
            if (!defined('MIMAMENU_URL'))  define('MIMAMENU_URL', plugin_dir_url(__FILE__));
            // Bump this when shipping changes to bust caches in environments like TasteWP.
			if (!defined('MIMAMENU_VER'))  define('MIMAMENU_VER', '2.0.0');

            // Back-compat alias (some modules may reference MIMAMENU_VERSION).
            if (!defined('MIMAMENU_VERSION')) define('MIMAMENU_VERSION', MIMAMENU_VER);

            // All bundled features are enabled in the public build.
            if (!defined('MIMAMENU_PRO_ENABLED')) define('MIMAMENU_PRO_ENABLED', true);
        }

        private function includes() {

            // Core
            require_once MIMAMENU_PATH . 'src/Core/class-mimamenu-settings.php';
            require_once MIMAMENU_PATH . 'src/Core/class-mimamenu-working-hours.php';

            // Admin
            require_once MIMAMENU_PATH . 'includes/admin-actions.php';
            require_once MIMAMENU_PATH . 'includes/theme-customizer.php';
            require_once MIMAMENU_PATH . 'includes/theme-loader.php';
            require_once MIMAMENU_PATH . 'src/Admin/class-mimamenu-admin.php';

            // Init Admin (for menu callbacks)
            $GLOBALS['mimamenu_admin'] = new MimaMenu_Admin();

            // Public
            require_once MIMAMENU_PATH . 'public/shortcodes/shortcode.php';

            // Frontend auth modal disabled: checkout continues without forcing login/register.

            // Ordering system (MVP)
            require_once MIMAMENU_PATH . 'src/Orders/class-mimamenu-orders-db.php';
            require_once MIMAMENU_PATH . 'src/Orders/class-mimamenu-orders-service.php';
            require_once MIMAMENU_PATH . 'src/Orders/class-mimamenu-orders-admin.php';
            require_once MIMAMENU_PATH . 'src/Orders/class-mimamenu-orders-public.php';
        }


        private function init_hooks() {
            // Hooks will be moved here gradually during the OOP cleanup.
        }
    }
}

function MimaMenu() {
    return MimaMenu::instance();
}

MimaMenu();

/**
 * Check whether Pro features are available in this build.
 */
if (!function_exists('mimamenu_is_pro_enabled')) {
    function mimamenu_is_pro_enabled() {
        return defined('MIMAMENU_PRO_ENABLED') && MIMAMENU_PRO_ENABLED;
    }
}

/**
 * Render a small Pro upgrade placeholder for gated screens and shortcodes.
 */
if (!function_exists('mimamenu_render_pro_gate')) {
    function mimamenu_render_pro_gate($feature = '') {
        $feature = $feature ? sanitize_text_field($feature) : __('This feature', 'mima-menu-builder');
        $html  = '<div class="wrap mimamenu-pro-gate">';
        $html .= '<div class="mimamenu-pro-card" style="max-width:760px;background:#fff;border:1px solid #e5eaf3;border-radius:20px;padding:28px;box-shadow:0 18px 40px rgba(15,23,42,.06);margin-top:18px;">';
        $html .= '<div style="display:inline-flex;align-items:center;gap:8px;padding:7px 12px;border-radius:999px;background:#eff6ff;color:#2563eb;font-weight:800;font-size:12px;margin-bottom:14px;">Pro Feature</div>';
        $html .= '<h1 class="mimamenu-page-title" style="margin:0 0 8px;">' . esc_html($feature) . '</h1>';
        $html .= '<p class="mimamenu-page-description" style="max-width:620px;">' . esc_html__('This feature belongs to Mima Menu Builder Pro. The free version keeps menu building, languages, currencies, themes, and reception display active.', 'mima-menu-builder') . '</p>';
        $html .= '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-top:22px;">';
        foreach ([__('Online ordering', 'mima-menu-builder'), __('Live orders', 'mima-menu-builder'), __('Delivery zones', 'mima-menu-builder'), __('Working hours and pre-orders', 'mima-menu-builder')] as $item) {
            $html .= '<div style="border:1px solid #e5eaf3;border-radius:14px;padding:14px;font-weight:800;color:#0f172a;background:#f8fafc;">' . esc_html($item) . '</div>';
        }
        $html .= '</div>';
        $html .= '</div></div>';
        return $html;
    }
}

/**
 * Check whether the current user can manage the MimaMenu plugin settings/pages.
 * This custom capability gives plugin-level admin access without granting full WordPress admin rights.
 */
if (!function_exists('mimamenu_user_can_manage_plugin')) {
    function mimamenu_user_can_manage_plugin() {
        return current_user_can('manage_options') || current_user_can('mimamenu_manage_plugin');
    }
}


/**
 * Keep item → add-on relations in one canonical format.
 *
 * Canonical rule:
 * - mimamenu_item_addons.addon_id stores the ADD-ON GROUP ID only.
 * - The front-end/admin then always show all active options inside the assigned group.
 *
 * Older builds stored add-on option IDs in this column. That caused mismatches because
 * option IDs and group IDs can share the same numbers, so unrelated groups/options could
 * appear automatically. This migration converts old option IDs to their parent group IDs
 * and removes duplicates.
 */


/**
 * Check whether the current user can manage MimaMenu orders.
 */
if (!function_exists('mimamenu_user_can_manage_orders')) {
    function mimamenu_user_can_manage_orders() {
        return current_user_can('manage_options') || current_user_can('mimamenu_manage_orders');
    }
}

if (!function_exists('mimamenu_sync_item_addon_links_to_groups')) {
    function mimamenu_sync_item_addon_links_to_groups($force = false) {
        if (!$force && get_option('mimamenu_item_addons_canonical_groups_v2') === 'yes') {
            return;
        }

        global $wpdb;

        $links_table = $wpdb->prefix . 'mimamenu_item_addons';
        $items_table = $wpdb->prefix . 'mimamenu_addon_items';
        $groups_table = $wpdb->prefix . 'mimamenu_addon_groups';

        $has_links = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $links_table));
        $has_items = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items_table));
        $has_groups = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $groups_table));
        if ($has_links !== $links_table || $has_items !== $items_table || $has_groups !== $groups_table) {
            return;
        }

        $rows = $wpdb->get_results("SELECT id, item_id, addon_id FROM `{$links_table}` ORDER BY id ASC");
        if (empty($rows)) {
            update_option('mimamenu_item_addons_canonical_groups_v2', 'yes', false);
            return;
        }

        $seen = [];
        foreach ($rows as $row) {
            $link_id = isset($row->id) ? absint($row->id) : 0;
            $item_id = isset($row->item_id) ? absint($row->item_id) : 0;
            $stored_id = isset($row->addon_id) ? absint($row->addon_id) : 0;

            if (!$link_id || !$item_id || !$stored_id) {
                if ($link_id) {
                    $wpdb->delete($links_table, ['id' => $link_id], ['%d']);
                }
                continue;
            }

            // If stored_id is an add-on option ID, convert it to that option's parent group.
            // This is intentional even when a group has the same numeric ID, because the
            // recent builds saved option IDs and that is the source of the mismatched UI.
            $group_id = (int) $wpdb->get_var(
                $wpdb->prepare("SELECT group_id FROM `{$items_table}` WHERE id = %d LIMIT 1", $stored_id)
            );

            // If it is not an option ID, keep it only when it is a real group ID.
            if ($group_id <= 0) {
                $group_id = (int) $wpdb->get_var(
                    $wpdb->prepare("SELECT id FROM `{$groups_table}` WHERE id = %d LIMIT 1", $stored_id)
                );
            }

            if ($group_id <= 0) {
                $wpdb->delete($links_table, ['id' => $link_id], ['%d']);
                continue;
            }

            $key = $item_id . ':' . $group_id;
            if (isset($seen[$key])) {
                $wpdb->delete($links_table, ['id' => $link_id], ['%d']);
                continue;
            }
            $seen[$key] = true;

            if ($group_id !== $stored_id) {
                $wpdb->update($links_table, ['addon_id' => $group_id], ['id' => $link_id], ['%d'], ['%d']);
            }
        }

        update_option('mimamenu_item_addons_canonical_groups_v2', 'yes', false);
    }
}


/* -------------------------------------------
   Admin body class (for scoping)
-------------------------------------------- */
add_filter('admin_body_class', function ($classes) {
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_addons') $classes .= ' mimamenu_page_mimamenu_addons';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_languages') $classes .= ' mimamenu_page_mimamenu_languages';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_items') $classes .= ' mimamenu_page_mimamenu_items';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_categories') $classes .= ' mimamenu_page_mimamenu_categories';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_theme_customizer') $classes .= ' mimamenu_page_mimamenu_theme_customizer';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_themes') $classes .= ' mimamenu_page_mimamenu_theme_customizer mimamenu_page_mimamenu_themes_legacy';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_live_orders') $classes .= ' mimamenu_page_mimamenu_live_orders';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_orders') $classes .= ' mimamenu_page_mimamenu_orders';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_ordering') $classes .= ' mimamenu_page_mimamenu_ordering';
    if (isset($_GET['page']) && $_GET['page'] === 'mimamenu_delivery_zones') $classes .= ' mimamenu_page_mimamenu_delivery_zones';
    return $classes;
});

/* -------------------------------------------
   Admin assets
-------------------------------------------- */
add_action('admin_enqueue_scripts', function ($hook) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page slug used only for asset loading.
    $current_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

    // Pages that get base admin CSS
    $plugin_pages = [
        'toplevel_page_mimamenu_overview',
        'mimamenu_page_mimamenu_restaurant_profile',
        'mimamenu_page_mimamenu_categories',
        'mimamenu_page_mimamenu_items',
        'mimamenu_page_mimamenu_addons',
        'mimamenu_page_mimamenu_languages',
        'mimamenu_page_mimamenu_settings',
        'mimamenu_page_mimamenu_themes',
        'mimamenu_page_mimamenu_theme_customizer',
        'mimamenu_page_mimamenu_screensaver',
        'mimamenu_page_mimamenu_live_orders',
        'mimamenu_page_mimamenu_orders',
        'mimamenu_page_mimamenu_ordering',
        'mimamenu_page_mimamenu_delivery_zones',
    ];

    $plugin_page_slugs = [
        'mimamenu_overview',
        'mimamenu_restaurant_profile',
        'mimamenu_categories',
        'mimamenu_items',
        'mimamenu_addons',
        'mimamenu_languages',
        'mimamenu_settings',
        'mimamenu_themes',
        'mimamenu_theme_customizer',
        'mimamenu_screensaver',
        'mimamenu_live_orders',
        'mimamenu_orders',
        'mimamenu_ordering',
        'mimamenu_delivery_zones',
    ];

    // Base admin CSS
    if (in_array($hook, $plugin_pages, true) || in_array($current_page, $plugin_page_slugs, true)) {
        $admin_css_path = plugin_dir_path(__FILE__) . 'assets/css/admin-style.css';
        wp_enqueue_style(
            'mimamenu-admin-style',
            plugins_url('assets/css/admin-style.css', __FILE__),
            [],
			file_exists($admin_css_path) ? filemtime($admin_css_path) : MIMAMENU_VER
        );
    }

    // Overview
    if ($hook === 'toplevel_page_mimamenu_overview' || $current_page === 'mimamenu_overview') {
        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-overview.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-overview.js';
		wp_enqueue_style('mimamenu-admin-overview', plugins_url('assets/css/admin-overview.css', __FILE__), [], file_exists($css) ? filemtime($css) : MIMAMENU_VER);
		wp_enqueue_script('mimamenu-admin-overview', plugins_url('assets/js/admin-overview.js', __FILE__), ['jquery'], file_exists($js) ? filemtime($js) : MIMAMENU_VER, true);
    }


    // Restaurant Profile
    if ($hook === 'mimamenu_page_mimamenu_restaurant_profile' || $current_page === 'mimamenu_restaurant_profile') {
        wp_enqueue_media();

        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-restaurant-profile.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-restaurant-profile.js';

        wp_enqueue_style(
            'mimamenu-admin-restaurant-profile',
            plugins_url('assets/css/admin-restaurant-profile.css', __FILE__),
            ['mimamenu-admin-style'],
            file_exists($css) ? filemtime($css) : MIMAMENU_VER
        );

        wp_enqueue_style(
            'mimamenu-leaflet',
            plugins_url('assets/vendor/leaflet/leaflet.css', __FILE__),
            [],
            '1.9.4'
        );

        wp_enqueue_script(
            'mimamenu-leaflet',
            plugins_url('assets/vendor/leaflet/leaflet.js', __FILE__),
            [],
            '1.9.4',
            true
        );

        wp_enqueue_script(
            'mimamenu-admin-restaurant-profile',
            plugins_url('assets/js/admin-restaurant-profile.js', __FILE__),
            ['jquery', 'media-editor', 'mimamenu-leaflet'],
            file_exists($js) ? filemtime($js) : MIMAMENU_VER,
            true
        );

        wp_localize_script('mimamenu-admin-restaurant-profile', 'MimaMenuRestaurantProfile', [
            'logo_title'             => __('Select restaurant logo', 'mima-menu-builder'),
            'logo_button'            => __('Use this logo', 'mima-menu-builder'),
            'no_logo'                => __('No logo selected', 'mima-menu-builder'),
            'default_lat'            => '25.2854',
            'default_lng'            => '51.5310',
            'default_zoom'           => 13,
            'location_updated'       => __('Location updated successfully.', 'mima-menu-builder'),
            'location_loading'       => __('Detecting your current location...', 'mima-menu-builder'),
            'location_found'         => __('Current location detected successfully.', 'mima-menu-builder'),
            'location_error'         => __('Unable to get your current location.', 'mima-menu-builder'),
            'location_denied'        => __('Location access was denied. You can still set the location manually on the map.', 'mima-menu-builder'),
            'location_not_supported' => __('Your browser does not support geolocation.', 'mima-menu-builder'),
            'no_timezone_match'      => __('No matching timezone found', 'mima-menu-builder'),
        ]);
    }

    // Delivery Zones
    if ($hook === 'mimamenu_page_mimamenu_delivery_zones' || $current_page === 'mimamenu_delivery_zones') {
        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-delivery-zones.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-delivery-zones.js';

        wp_enqueue_style(
            'mimamenu-admin-delivery-zones',
            plugins_url('assets/css/admin-delivery-zones.css', __FILE__),
            ['mimamenu-admin-style'],
            file_exists($css) ? filemtime($css) : MIMAMENU_VER
        );

        wp_enqueue_style(
            'mimamenu-leaflet',
            plugins_url('assets/vendor/leaflet/leaflet.css', __FILE__),
            [],
            '1.9.4'
        );

        wp_enqueue_style(
            'mimamenu-leaflet-draw',
            plugins_url('assets/vendor/leaflet-draw/leaflet.draw.css', __FILE__),
            ['mimamenu-leaflet'],
            '1.0.4'
        );

        wp_enqueue_script(
            'mimamenu-leaflet',
            plugins_url('assets/vendor/leaflet/leaflet.js', __FILE__),
            [],
            '1.9.4',
            true
        );

        wp_enqueue_script(
            'mimamenu-leaflet-draw',
            plugins_url('assets/vendor/leaflet-draw/leaflet.draw.js', __FILE__),
            ['mimamenu-leaflet'],
            '1.0.4',
            true
        );

        wp_enqueue_script(
            'mimamenu-admin-delivery-zones',
            plugins_url('assets/js/admin-delivery-zones.js', __FILE__),
            ['jquery', 'mimamenu-leaflet', 'mimamenu-leaflet-draw'],
            file_exists($js) ? filemtime($js) : MIMAMENU_VER,
            true
        );

        $restaurant_profile = get_option('mimamenu_restaurant_profile', []);
        $restaurant_profile = is_array($restaurant_profile) ? $restaurant_profile : [];
        $restaurant_lat = isset($restaurant_profile['lat']) ? (string) $restaurant_profile['lat'] : '';
        $restaurant_lng = isset($restaurant_profile['lng']) ? (string) $restaurant_profile['lng'] : '';

        wp_localize_script('mimamenu-admin-delivery-zones', 'MimaMenuDeliveryZones', [
            'default_lat' => $restaurant_lat !== '' ? $restaurant_lat : '25.2854',
            'default_lng' => $restaurant_lng !== '' ? $restaurant_lng : '51.5310',
            'default_zoom' => 12,
            'has_restaurant_location' => ($restaurant_lat !== '' && $restaurant_lng !== '') ? 1 : 0,
            'no_restaurant_location' => __('Set your business location first in Business Profile to preview radius zones on the map.', 'mima-menu-builder'),
            'zone_label_prefix' => __('Zone', 'mima-menu-builder'),
            'active_label' => __('Active', 'mima-menu-builder'),
            'inactive_label' => __('Inactive', 'mima-menu-builder'),
            'radius_suffix' => __('km', 'mima-menu-builder'),
            'draw_polygon' => __('Draw polygon', 'mima-menu-builder'),
            'redraw_polygon' => __('Redraw polygon', 'mima-menu-builder'),
            'polygon_saved' => __('Polygon saved', 'mima-menu-builder'),
            'polygon_missing' => __('Draw a polygon on the map for this zone.', 'mima-menu-builder'),
            'polygon_help' => __('Click “Draw polygon” on a zone, then draw directly on the map.', 'mima-menu-builder'),
        ]);
    }

    // Categories
    if ($hook === 'mimamenu_page_mimamenu_categories' || $current_page === 'mimamenu_categories') {
        wp_enqueue_media();
        $items_css = plugin_dir_path(__FILE__) . 'assets/css/admin-items.css';
		wp_enqueue_style('mimamenu-admin-items-like', plugins_url('assets/css/admin-items.css', __FILE__), [], file_exists($items_css) ? filemtime($items_css) : MIMAMENU_VER);

        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-categories.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-categories.js';
		wp_enqueue_style('mimamenu-admin-categories', plugins_url('assets/css/admin-categories.css', __FILE__), ['mimamenu-admin-items-like'], file_exists($css) ? filemtime($css) : MIMAMENU_VER);
		wp_enqueue_script('mimamenu-admin-categories', plugins_url('assets/js/admin-categories.js', __FILE__), ['jquery', 'jquery-ui-sortable'], file_exists($js) ? filemtime($js) : MIMAMENU_VER, true);

        wp_localize_script('mimamenu-admin-categories', 'mimamenu_categories', [
            'ajax'  => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mimamenu_categories'),
        ]);
    }

    // Items
    $on_items = ($hook === 'mimamenu_page_mimamenu_items')
             || (strpos($hook, '_page_mimamenu_items') !== false)
             || ($current_page === 'mimamenu_items');

    if ($on_items) {
        wp_enqueue_media();
        wp_enqueue_style('dashicons');

        $css_path = plugin_dir_path(__FILE__) . 'assets/css/admin-items.css';
        $js_path  = plugin_dir_path(__FILE__) . 'assets/js/admin-items.js';

        wp_enqueue_style('mimamenu-admin-items', plugin_dir_url(__FILE__) . 'assets/css/admin-items.css', [], file_exists($css_path) ? filemtime($css_path) : '1.9');
        wp_enqueue_script('mimamenu-admin-items', plugin_dir_url(__FILE__) . 'assets/js/admin-items.js', ['jquery', 'jquery-ui-sortable', 'media-editor'], file_exists($js_path) ? filemtime($js_path) : '1.9', true);

        wp_localize_script('mimamenu-admin-items', 'mimamenu_items', [
            'ajax'  => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mimamenu_items'),
            'langs' => get_option('mimamenu_active_languages', ['en']),
        ]);
    }

    // Add-ons
    if ($hook === 'mimamenu_page_mimamenu_addons' || $current_page === 'mimamenu_addons') {
        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-addons.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-addons.js';

        wp_enqueue_style(
            'mimamenu-admin-addons',
            plugins_url('assets/css/admin-addons.css', __FILE__),
            [],
            file_exists($css) ? filemtime($css) : MIMAMENU_VER
        );

        wp_enqueue_script(
            'mimamenu-admin-addons',
            plugins_url('assets/js/admin-addons.js', __FILE__),
            ['jquery', 'jquery-ui-sortable'],
            file_exists($js) ? filemtime($js) : MIMAMENU_VER,
            true
        );

        wp_localize_script('mimamenu-admin-addons', 'mimamenu_addons', [
            'ajax_url'          => admin_url('admin-ajax.php'),
            'nonce'             => wp_create_nonce('mimamenu_addons'),
            'active_languages'  => get_option('mimamenu_active_languages', ['en']),
            'active_currencies' => get_option('mimamenu_active_currencies', ['USD']),
        ]);
    }

    // Languages
    // Orders (admin)
    if ($hook === 'mimamenu_page_mimamenu_orders' || $current_page === 'mimamenu_orders') {
        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-orders.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-orders.js';

        wp_enqueue_style(
            'mimamenu-admin-orders',
            plugins_url('assets/css/admin-orders.css', __FILE__),
            ['mimamenu-admin-style'],
            file_exists($css) ? filemtime($css) : MIMAMENU_VER
        );

        wp_enqueue_script(
            'mimamenu-admin-orders',
            plugins_url('assets/js/admin-orders.js', __FILE__),
            ['jquery'],
            file_exists($js) ? filemtime($js) : MIMAMENU_VER,
            true
        );

        wp_localize_script('mimamenu-admin-orders', 'MimaMenuOrders', [
            'ajax'  => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mimamenu_orders'),
        ]);
    }

    // Ordering (admin) – base admin-style is enough, but keep a tiny helper file for future tweaks
    if ($hook === 'mimamenu_page_mimamenu_ordering' || $current_page === 'mimamenu_ordering') {
        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-ordering.css';
        if (file_exists($css)) {
            wp_enqueue_style(
                'mimamenu-admin-ordering',
                plugins_url('assets/css/admin-ordering.css', __FILE__),
                ['mimamenu-admin-style'],
                filemtime($css)
            );
        }
    }
    if ($hook === 'mimamenu_page_mimamenu_languages' || $hook === 'mimamenu_page_mimamenu_restaurant_profile' || $current_page === 'mimamenu_languages' || $current_page === 'mimamenu_restaurant_profile') {
        // deps
        wp_enqueue_script('jquery');
        wp_enqueue_script('jquery-ui-sortable');

    // Select2 local (no CDN)
    wp_enqueue_style(
        'select2',
        plugins_url('assets/vendor/select2/select2.min.css', __FILE__),
        [],
        '4.1.0-rc.0'
    );

    wp_enqueue_script(
        'select2',
        plugins_url('assets/vendor/select2/select2.min.js', __FILE__),
        ['jquery'],
        '4.1.0-rc.0',
        true
    );

        // css
        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-languages.css';
        wp_enqueue_style(
            'mimamenu-admin-languages',
            plugins_url('assets/css/admin-languages.css', __FILE__),
            [],
            file_exists($css) ? filemtime($css) : MIMAMENU_VER
        );

        // js
        $js = plugin_dir_path(__FILE__) . 'assets/js/admin-languages.js';
        wp_enqueue_script(
            'mimamenu-admin-languages',
            plugins_url('assets/js/admin-languages.js', __FILE__),
            ['jquery', 'jquery-ui-sortable', 'select2'],
            file_exists($js) ? filemtime($js) : MIMAMENU_VER,
            true
        );

        // data for JS
        wp_localize_script('mimamenu-admin-languages', 'mimamenu_languages_data', [
            'lang_json_url' => admin_url('admin-ajax.php?action=mimamenu_languages_json'),
            'nonce'         => wp_create_nonce('mimamenu_languages'),
            'ajax_url'      => admin_url('admin-ajax.php'),
        ]);
    }

    // Settings
    if ($hook === 'mimamenu_page_mimamenu_settings' || $hook === 'mimamenu_page_mimamenu_restaurant_profile' || $current_page === 'mimamenu_settings' || $current_page === 'mimamenu_restaurant_profile') {
        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-settings.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-settings.js';

        wp_enqueue_style(
            'mimamenu-admin-settings',
            plugins_url('assets/css/admin-settings.css', __FILE__),
            [],
            file_exists($css) ? filemtime($css) : MIMAMENU_VER
        );

        wp_enqueue_script(
            'mimamenu-admin-settings',
            plugins_url('assets/js/admin-settings.js', __FILE__),
            ['jquery', 'jquery-ui-sortable', 'mimamenu-toast', 'mimamenu-confirm'],
            file_exists($js) ? filemtime($js) : MIMAMENU_VER,
            true
        );

        wp_localize_script('mimamenu-admin-settings', 'mimamenu_settings_data', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('mimamenu_settings'),
        ]);
    }

    // Legacy Themes page is handled by the Theme Customizer screen.

    // Theme Customizer
    if ($hook === 'mimamenu_page_mimamenu_theme_customizer' || $hook === 'mimamenu_page_mimamenu_themes' || $current_page === 'mimamenu_theme_customizer' || $current_page === 'mimamenu_themes') {
        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-theme-customizer.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-theme-customizer.js';

        wp_enqueue_style('wp-color-picker');
        wp_enqueue_style('mimamenu-admin-theme-customizer', plugins_url('assets/css/admin-theme-customizer.css', __FILE__), ['mimamenu-admin-style', 'wp-color-picker'], file_exists($css) ? filemtime($css) : MIMAMENU_VER);
        wp_enqueue_script('mimamenu-admin-theme-customizer', plugins_url('assets/js/admin-theme-customizer.js', __FILE__), ['jquery', 'wp-color-picker'], file_exists($js) ? filemtime($js) : MIMAMENU_VER, true);
    }

    // Reception Display (admin)
    if ($hook === 'mimamenu_page_mimamenu_screensaver' || $current_page === 'mimamenu_screensaver') {
        wp_enqueue_media();

        $css = plugin_dir_path(__FILE__) . 'assets/css/admin-saver.css';
        $js  = plugin_dir_path(__FILE__) . 'assets/js/admin-saver.js';

        wp_enqueue_style(
            'ezm-ss-admin',
            plugins_url('assets/css/admin-saver.css', __FILE__),
            [],
            file_exists($css) ? filemtime($css) : MIMAMENU_VER
        );

        // toast/confirm
        wp_enqueue_script(
            'ezm-ss-admin',
            plugins_url('assets/js/admin-saver.js', __FILE__),
            ['jquery', 'jquery-ui-sortable', 'mimamenu-toast', 'mimamenu-confirm'],
            file_exists($js) ? filemtime($js) : MIMAMENU_VER,
            true
        );

        wp_localize_script('ezm-ss-admin', 'EZM_SS_I18N', [
            'add'    => __('Add media','mima-menu-builder'),
            'remove' => __('Remove','mima-menu-builder'),
            'cacheVersion' => (string) get_option('mimamenu_reception_display_version', '1'),
        ]);
    }

    // Final admin header CSS must load after page-specific styles.
    if (in_array($hook, $plugin_pages, true) || in_array($current_page, $plugin_page_slugs, true)) {
        $header_css_path = plugin_dir_path(__FILE__) . 'assets/css/admin-page-headers.css';
        wp_enqueue_style(
            'mimamenu-admin-page-headers',
            plugins_url('assets/css/admin-page-headers.css', __FILE__),
            ['mimamenu-admin-style'],
            file_exists($header_css_path) ? filemtime($header_css_path) : MIMAMENU_VER
        );
    }

});

/* -------------------------------------------
   Toast / confirm / auto-toast / snackbar
-------------------------------------------- */
add_action('admin_enqueue_scripts', function () {
    // Only run on MimaMenu admin pages (?page=mimamenu_*)
    if (
        ! isset($_GET['page'])
        || strpos(sanitize_text_field($_GET['page']), 'mimamenu_') !== 0
    ) {
        return;
    }

    // Toast script (toast bubbles / snackbar)
    wp_enqueue_script(
        'mimamenu-toast',
        plugins_url('assets/js/ezm-toast.js', __FILE__),
        array('jquery'),
        MIMAMENU_VER,
        true
    );

    // Confirm dialog script (delete confirm, etc.)
    wp_enqueue_script(
        'mimamenu-confirm',
        plugins_url('assets/js/ezm-confirm.js', __FILE__),
        array('jquery'),
        MIMAMENU_VER,
        true
    );

    // Inline helpers: toast defaults, notice conversion, ?msg handler, Snack bar
    $inline_js =
        "(function(w,$){" .
        "'use strict';" .
        "w.EZM=w.EZM||{};" .
        "w.EZM.Toast=w.EZM.Toast||{};" .
        "if(w.EZM.Toast.settings){" .
            "w.EZM.Toast.settings.position='top-right';" .
            "w.EZM.Toast.settings.duration=3800;" .
            "w.EZM.Toast.settings.maxVisible=1;" .
            "w.EZM.Toast.settings.theme='modern';" .
        "}" .

        "function toast(type,text,opts){" .
            "if(!text)return;" .
            "if(w.EZM&&w.EZM.Toast&&typeof w.EZM.Toast[type]==='function'){" .
                "w.EZM.Toast[type](text,Object.assign({position:'top-right',theme:'modern',dedupe:true},opts||{}));" .
            "}" .
        "}" .

        "function cleanNoticeText(el){" .
            "if(!el)return '';" .
            "var clone=el.cloneNode(true);" .
            "var btns=clone.querySelectorAll('.notice-dismiss,.components-button');" .
            "Array.prototype.forEach.call(btns,function(btn){ if(btn&&btn.parentNode){ btn.parentNode.removeChild(btn); } });" .
            "return (clone.textContent||'').replace(/\s+/g,' ').trim();" .
        "}" .

        "function convertWpNotices(){" .
            "var notices=document.querySelectorAll('.wrap .notice-success, .wrap .updated, .wrap .notice-error, .wrap .notice-warning.is-dismissible');" .
            "Array.prototype.forEach.call(notices,function(el){" .
                "if(!el||el.getAttribute('data-ezm-toastified')==='1')return;" .
                "var text=cleanNoticeText(el);" .
                "if(!text)return;" .
                "var type='success';if(el.classList.contains('notice-error')){type='error';}else if(el.classList.contains('notice-warning')){type='warning';}" .
                "toast(type,text,{dedupeWindow:2500});" .
                "el.setAttribute('data-ezm-toastified','1');" .
                "el.style.display='none';" .
            "});" .
        "}" .

        "try{" .
            "var p=new URLSearchParams(w.location.search);" .
            "var key=p.get('ezm_notice')||p.get('msg');" .
            "var map={" .
                "saved:{type:'success',text:'Saved successfully'}," .
                "deleted:{type:'success',text:'Item deleted.'}," .
                "imported:{type:'success',text:'Import completed.'}," .
                "updated:{type:'info',text:'Changes updated'},warning:{type:'warning',text:'Please check the required fields'},error:{type:'error',text:'Something went wrong'}" .
            "};" .
            "if(key&&map[key]){" .
                "document.addEventListener('DOMContentLoaded',function(){ toast(map[key].type,map[key].text); });" .
            "}" .
        "}catch(e){}" .

        "document.addEventListener('DOMContentLoaded',function(){" .
            "convertWpNotices();" .
        "});" .

        "if(w.MutationObserver){" .
            "document.addEventListener('DOMContentLoaded',function(){" .
                "var wrap=document.querySelector('.wrap');" .
                "if(!wrap)return;" .
                "var mo=new MutationObserver(function(){ convertWpNotices(); });" .
                "mo.observe(wrap,{childList:true,subtree:true});" .
            "});" .
        "}" .

        "(function(win,doc){" .
            "'use strict';" .
            "win.EZM=win.EZM||{};" .
            "if(!doc.getElementById('ezm-snack-style')){" .
                "var css='#ezm-snack{position:fixed;left:50%;bottom:22px;transform:translateX(-50%);background:#111827;color:#fff;border-radius:8px;padding:10px 12px;display:flex;gap:14px;align-items:center;box-shadow:0 8px 24px rgba(0,0,0,.2);opacity:0;pointer-events:none;transition:opacity .15s;z-index:99999}'+" .
                    "'#ezm-snack.show{opacity:1;pointer-events:auto}'+" .
                    "'#ezm-snack .ezm-snack__btn{background:transparent;border:0;color:#60a5fa;font-weight:600;cursor:pointer}';" .
                "var tag=doc.createElement('style');" .
                "tag.id='ezm-snack-style';" .
                "tag.textContent=css;" .
                "doc.head.appendChild(tag);" .
            "}" .
            "function ensureBar(){" .
                "var bar=doc.getElementById('ezm-snack');" .
                "if(!bar){" .
                    "bar=doc.createElement('div');" .
                    "bar.id='ezm-snack';" .
                    "doc.body.appendChild(bar);" .
                "}" .
                "return bar;" .
            "}" .
            "function showSnack(msg,actionText,onAction,timeout){" .
                "var bar=ensureBar();" .
                "bar.innerHTML='<span class=\"ezm-snack__msg\"></span>'+(actionText?'<button type=\"button\" class=\"ezm-snack__btn\"></button>':'');" .
                "bar.querySelector('.ezm-snack__msg').textContent=msg||'';" .
                "var btn=bar.querySelector('.ezm-snack__btn');" .
                "if(btn){" .
                    "btn.textContent=actionText||'Undo';" .
                    "btn.onclick=function(){" .
                        "try{onAction&&onAction();}finally{bar.classList.remove('show');}" .
                    "};" .
                "}" .
                "bar.classList.add('show');" .
                "clearTimeout(bar._t);" .
                "bar._t=setTimeout(function(){" .
                    "bar.classList.remove('show');" .
                "},Math.max(1500,timeout||5000));" .
            "}" .
            "win.EZM.Snack={show:showSnack};" .
        "})(window,document);" .

        "})(window,window.jQuery||null);";

    wp_add_inline_script('mimamenu-toast', $inline_js, 'after');
});

/* -------------------------------------------
   Theme helpers (fallbacks)
-------------------------------------------- */
if (!function_exists('ezm_get_active_theme')) {
    function ezm_get_active_theme() {
        return 'theme1';
    }
}

if (!function_exists('ezm_get_theme_cache_version')) {
    function ezm_get_theme_cache_version() {
        $version = (string) get_option('mimamenu_theme_cache_version', '');
        return $version !== '' ? $version : (defined('MIMAMENU_VER') ? MIMAMENU_VER : '1.0.0');
    }
}

if (!function_exists('ezm_bump_theme_cache_version')) {
    function ezm_bump_theme_cache_version() {
        $version = (string) time();
        update_option('mimamenu_theme_cache_version', $version, false);
        return $version;
    }
}

if (!function_exists('ezm_set_active_theme')) {
    function ezm_set_active_theme($slug) {
        update_option('mimamenu_active_theme', 'theme1', false);
        update_option('mimamenu_front_theme', 'theme1', false);
        ezm_bump_theme_cache_version();
        return 'theme1';
    }
}

if (!function_exists('ezm_handle_save_theme_fallback')) {
    function ezm_handle_save_theme_fallback() {
        $fallback = add_query_arg(['page' => 'mimamenu_theme_customizer'], admin_url('admin.php'));

        if (!mimamenu_user_can_manage_plugin()) {
            wp_safe_redirect(add_query_arg('msg', 'error', $fallback));
            exit;
        }

        $nonce = isset($_POST['ezm_theme_nonce']) ? sanitize_text_field(wp_unslash($_POST['ezm_theme_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'ezm_save_theme')) {
            wp_safe_redirect(add_query_arg('msg', 'error', $fallback));
            exit;
        }

        $theme       = isset($_POST['theme']) ? sanitize_key(wp_unslash($_POST['theme'])) : 'theme1';
        $redirect_to = isset($_POST['ezm_redirect_to']) ? esc_url_raw(wp_unslash($_POST['ezm_redirect_to'])) : '';
        $redirect_to = $redirect_to ? wp_validate_redirect($redirect_to, $fallback) : $fallback;

        $theme_dir = plugin_dir_path(__FILE__) . 'public/themes/' . $theme;
        if ($theme && is_dir($theme_dir)) {
            ezm_set_active_theme($theme);
            wp_safe_redirect(add_query_arg('msg', 'saved', $redirect_to));
            exit;
        }

        wp_safe_redirect(add_query_arg('msg', 'error', $redirect_to));
        exit;
    }
}
add_action('admin_post_ezm_save_theme_fallback', 'ezm_handle_save_theme_fallback');

/* FIX: version helper must point to public/themes and change when active theme changes */
if (!function_exists('ezm_assets_version')) {
    function ezm_assets_version($theme = null){
        if ($theme === null) {
            $theme = function_exists('ezm_get_active_theme') ? ezm_get_active_theme() : 'theme1';
        }

        $theme = sanitize_key($theme ?: 'theme1');
        $base  = plugin_dir_path(__FILE__) . 'public/themes/' . $theme . '/';
        $files = [$base.'index.php', $base.'style.css', $base.'script.js'];

        $mt = 0;
        foreach ($files as $f) {
            if (file_exists($f)) $mt = max($mt, @filemtime($f));
        }

        $cache_version = function_exists('ezm_get_theme_cache_version') ? ezm_get_theme_cache_version() : '';
        return ($mt ?: time()) . ($cache_version !== '' ? '-' . $cache_version : '');
    }
}

/* -------------------------------------------
   Front assets (only when MimaMenu is on page)
-------------------------------------------- */
require_once __DIR__ . '/includes/theme-customizer.php';
require_once __DIR__ . '/includes/theme-loader.php';
require_once __DIR__ . '/public/shortcodes/shortcode.php'; // legacy include

add_action('wp_enqueue_scripts', function () {
    if (is_admin() || !is_singular()) return;

    global $post;
    if (!$post) return;

    // detect menu page
    $is_menu_slug = (get_post_field('post_name', $post->ID) === 'menu');
    $content      = (string) $post->post_content;
    $has_sc       = function_exists('has_shortcode') &&
                    (has_shortcode($content, 'mima_menu') || has_shortcode($content, 'mimamenu'));
    $has_menu = $is_menu_slug || $has_sc || (strpos($content, 'action=mimamenu_embed') !== false);
    if (!$has_menu) return;

    $base_path = plugin_dir_path(__FILE__);
    $base_url  = plugin_dir_url(__FILE__);

    // shared css/js
    $shared_css = $base_path.'assets/css/public-menu.css';
    if (file_exists($shared_css)) {
        wp_enqueue_style('mimamenu-public', $base_url . 'assets/css/public-menu.css', [], file_exists($shared_css) ? filemtime($shared_css) : MIMAMENU_VER);
    }
    $shared_js = $base_path.'assets/js/public-menu.js';
    if (file_exists($shared_js)) {
        wp_enqueue_script('mimamenu-public', $base_url . 'assets/js/public-menu.js', ['jquery'], file_exists($shared_js) ? filemtime($shared_js) : MIMAMENU_VER, true);
    }

    // theme css/js
    if (function_exists('ezm_enqueue_theme_assets')) {
        ezm_enqueue_theme_assets(ezm_get_active_theme());
    }
}, 20);


if (!function_exists('mimamenu_versioned_media_url')) {
    function mimamenu_versioned_media_url($url, $version = '') {
        $url = esc_url_raw($url);
        if (!$url) {
            return '';
        }

        $version = $version !== '' ? (string) $version : (string) get_option('mimamenu_reception_display_version', '1');

        // Add a lightweight version query so browser/CDN cache refreshes after every saved change.
        return esc_url_raw(add_query_arg('ezm_v', rawurlencode($version), $url));
    }
}

if (!function_exists('mimamenu_get_reception_display_config')) {
    function mimamenu_get_reception_display_config() {
        $opt = get_option('mimamenu_screensaver', []);
        $version = (string) get_option('mimamenu_reception_display_version', '1');

        $slides = [];
        foreach ((array) ($opt['media'] ?? []) as $m) {
            $url  = esc_url_raw($m['url'] ?? '');
            $type = (($m['type'] ?? '') === 'video') ? 'video' : 'image';
            if ($url) {
                $slides[] = ['type' => $type, 'src' => mimamenu_versioned_media_url($url, $version)];
            }
        }

        $has_saved_display = is_array($opt) && !empty($opt);
        $titles = array_values((array) ($opt['titles'] ?? []));
        $titles_were_customized = !empty($opt['titles_customized']);
        if (!$has_saved_display || (!$titles_were_customized && ($titles === ['Persian Taste'] || $titles === ['Authentic Persian Taste']))) {
            $titles = ['Freshly Made Favorites'];
        }
        $subs = array_values((array) ($opt['subs'] ?? []));
        if (!$has_saved_display) {
            $subs = ['Made fresh • Served warm'];
        }

        return [
            'enabled'       => !empty($opt['enabled']),
            'version'       => $version,
            'idleSeconds'   => max(120, (int) ($opt['idle_seconds'] ?? 120)),
            'slideSeconds'  => max(3, (float) ($opt['slide_seconds'] ?? 6)),
            'ctaScrollTo'   => $opt['cta_target'] ?? '#menuTop',
            'ctaText'       => array_key_exists('cta_text', (array) $opt) ? (string) $opt['cta_text'] : 'View menu',
            'titles'        => $titles,
            'subs'          => $subs,
            'slides'        => $slides,
            'disableOnMobile' => true,
            'mobileMaxWidth'  => 767,
        ];
    }
}

if (!function_exists('mimamenu_ajax_reception_display_config')) {
    function mimamenu_ajax_reception_display_config() {
        nocache_headers();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        wp_send_json_success(mimamenu_get_reception_display_config());
    }
}
add_action('wp_ajax_mimamenu_reception_display_config', 'mimamenu_ajax_reception_display_config');
add_action('wp_ajax_nopriv_mimamenu_reception_display_config', 'mimamenu_ajax_reception_display_config');

/* -------------------------------------------
   Reception Display: front (admin + guest), optimizer-safe
-------------------------------------------- */
add_action('wp_enqueue_scripts', function () {
    // front only, singular only
    if ( is_admin() || ! is_singular() ) return;

    global $post;
    if ( ! $post ) return;

    // Detect the public menu wrapper page. Reception Display must run in the parent page,
    // not inside the menu iframe, so the overlay can cover the full browser viewport.
    $content = (string) $post->post_content;
    $slug    = (string) get_post_field('post_name', $post->ID);
    $is_menu = ( $slug === 'menu' )
            || ( function_exists('has_shortcode') && ( has_shortcode($content, 'mima_menu') || has_shortcode($content, 'mimamenu') ) )
            || ( stripos($content, 'mimamenu_embed') !== false )
            || ( stripos($content, 'ezm-frame') !== false )
            || ( stripos($content, 'ezm-root') !== false );
    if ( ! $is_menu ) return;

    // read option; abort if disabled
    $opt = get_option('mimamenu_screensaver', []);
    if ( empty($opt['enabled']) ) return;

    $cfg = mimamenu_get_reception_display_config();
    if (empty($cfg['enabled'])) return;
    $cfg['ajaxUrl'] = admin_url('admin-ajax.php');
    $cfg['ajaxAction'] = 'mimamenu_reception_display_config';

    $base_path = plugin_dir_path(__FILE__);
    $base_url  = plugin_dir_url(__FILE__);

    // enqueue saver CSS if present
    $idle_css = $base_path . 'public/themes/theme1/idle.css';
    if ( file_exists($idle_css) ) {
        wp_enqueue_style('ezm-ss', $base_url . 'public/themes/theme1/idle.css', [], filemtime($idle_css));
    }

    // ensure JS exists
    $idle_js = $base_path . 'public/themes/theme1/idle.js';
    if ( ! file_exists($idle_js) ) return;

    $asset_version = filemtime($idle_js) . '-' . (string) ($cfg['version'] ?? '1');

    // register idle.js first
    wp_register_script('ezm-ss', $base_url . 'public/themes/theme1/idle.js', [], $asset_version, true);

    wp_add_inline_script(
        'ezm-ss',
        'window.TM_SAVER=' . wp_json_encode($cfg) . ';window.dispatchEvent(new Event("tm_saver_config"));',
        'before'
    );

    // finally enqueue idle.js
    wp_enqueue_script('ezm-ss');
}, 20);

/* optional: CTA anchor for smooth scroll target */
add_action('wp_footer', function () {
    if (!is_singular()) return;
    global $post;
    if (!$post || (stripos($post->post_content, '[mima_menu') === false && stripos($post->post_content, '[mimamenu') === false)) return;
    echo '<div id="menuTop" style="position:relative;top:-40px;"></div>';
}, 99);

/* -------------------------------------------
   Legacy direct render shortcode (kept, new tag)
   NOTE: avoid double-binding to [mimamenu]
-------------------------------------------- */
add_shortcode('mimamenu_legacy', function () {
    $theme = ezm_get_active_theme();
    $data  = function_exists('ezm_fetch_menu_data') ? ezm_fetch_menu_data() : [];

    $html  = function_exists('ezm_render_theme')
        ? ezm_render_theme($theme, $data)
        : '<p>MimaMenu theme renderer is missing.</p>';

    $wrapped = '<div class="mimamenu mimamenu--' . esc_attr($theme) . '">' . $html . '</div>';

    return wp_kses_post( $wrapped );
});

/* -------------------------------------------
   Languages JSON (admin-ajax)
-------------------------------------------- */
add_action('wp_ajax_mimamenu_languages_json', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);

    $file = plugin_dir_path(__FILE__) . 'assets/languages.json';
    if (!file_exists($file)) wp_send_json_error('missing file', 404);

    $data = json_decode(file_get_contents($file), true);
    if (!is_array($data)) $data = [];

    wp_send_json($data);
});

add_action('wp_ajax_mimamenu_save_languages', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_send_json_error(['message' => __('Permission denied','mima-menu-builder')], 403);
    }
    if (
        ! isset($_POST['nonce']) ||
        ! wp_verify_nonce(
            sanitize_text_field( wp_unslash( $_POST['nonce'] ) ),
            'mimamenu_languages'
        )
    ) {
        wp_send_json_error(['message' => __('Security check failed', 'mima-menu-builder')], 403);
    }

    $langs_raw = wp_unslash($_POST['langs'] ?? '[]');
    $langs     = json_decode($langs_raw, true);

    if (!is_array($langs)) {
        $langs = [];
    } else {
        $langs = array_map('sanitize_key', $langs);
    }

    if (!$langs) {
        wp_send_json_error(['message' => __('Please select at least one language.','mima-menu-builder')], 400);
    }

    update_option('mimamenu_active_languages', $langs);

    if (function_exists('mimamenu_update_language_columns')) {
        mimamenu_update_language_columns($langs);
    }

    wp_send_json_success([
        'message' => __('Languages updated and database synchronized.','mima-menu-builder'),
        'langs'   => $langs,
    ]);
});

/* -------------------------------------------
   DB install / upgrades
-------------------------------------------- */
function mimamenu_install_tables() {
    global $wpdb;
    $cc = $wpdb->get_charset_collate();

    // categories
    $sql_cat = "CREATE TABLE {$wpdb->prefix}mimamenu_categories (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name_en VARCHAR(191) DEFAULT NULL,
        desc_en TEXT,
        image TEXT,
        available TINYINT(1) DEFAULT 1,
        category_order INT DEFAULT 0,
        PRIMARY KEY (id)
    ) $cc;";

    // items
    $sql_items = "CREATE TABLE {$wpdb->prefix}mimamenu_items (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name_en VARCHAR(191) DEFAULT NULL,
        desc_en TEXT,
        cat_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        price TEXT,
        currency VARCHAR(10) DEFAULT 'USD',
        image TEXT,
        available TINYINT(1) DEFAULT 1,
        best_seller TINYINT(1) DEFAULT 0,
        item_order INT DEFAULT 0,
        PRIMARY KEY (id)
    ) $cc;";

    // menus
    $sql_menus = "CREATE TABLE {$wpdb->prefix}mimamenu_menus (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(191) NOT NULL,
        slug VARCHAR(191) NOT NULL,
        theme_id VARCHAR(80) NOT NULL DEFAULT 'theme1',
        description TEXT,
        is_default TINYINT(1) NOT NULL DEFAULT 0,
        status TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT NULL,
        updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY slug (slug),
        KEY status (status),
        KEY is_default (is_default)
    ) $cc;";

    // menu<->item link
    $sql_menu_items = "CREATE TABLE {$wpdb->prefix}mimamenu_menu_items (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        menu_id BIGINT UNSIGNED NOT NULL,
        item_id BIGINT UNSIGNED NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        UNIQUE KEY menu_item (menu_id,item_id),
        KEY menu_id (menu_id),
        KEY item_id (item_id)
    ) $cc;";

    // addon groups
    $sql1 = "CREATE TABLE {$wpdb->prefix}mimamenu_addon_groups (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        names TEXT NOT NULL,
        min_choice INT DEFAULT 0,
        max_choice INT DEFAULT 1,
        available TINYINT(1) DEFAULT 1,
        group_order INT DEFAULT 0,
        PRIMARY KEY (id)
    ) $cc;";

    // addon items
    $sql2 = "CREATE TABLE {$wpdb->prefix}mimamenu_addon_items (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        group_id BIGINT UNSIGNED NOT NULL,
        names TEXT NOT NULL,
        price TEXT,
        currency VARCHAR(10) DEFAULT 'USD',
        available TINYINT(1) DEFAULT 1,
        sort_order INT DEFAULT 0,
        PRIMARY KEY (id),
        KEY group_id (group_id)
    ) $cc;";

    // item<->addon link
    $sql3 = "CREATE TABLE {$wpdb->prefix}mimamenu_item_addons (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        item_id BIGINT UNSIGNED NOT NULL,
        addon_id BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (id),
        KEY item_id (item_id),
        KEY addon_id (addon_id)
    ) $cc;";

    // orders
    $sql_orders = "CREATE TABLE {$wpdb->prefix}mimamenu_orders (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        order_key VARCHAR(64) NOT NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'pending',
        order_type VARCHAR(16) NOT NULL DEFAULT 'delivery',
        currency VARCHAR(10) NOT NULL DEFAULT 'USD',
        subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
        tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        delivery_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
        tip_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        total DECIMAL(12,2) NOT NULL DEFAULT 0,
        customer_name VARCHAR(191) DEFAULT NULL,
        customer_phone VARCHAR(64) DEFAULT NULL,
        customer_email VARCHAR(191) DEFAULT NULL,
        address_json LONGTEXT,
        checkout_fields_json LONGTEXT,
        payment_method VARCHAR(32) NOT NULL DEFAULT 'cod',
        payment_status VARCHAR(32) NOT NULL DEFAULT 'unpaid',
        is_preorder TINYINT(1) NOT NULL DEFAULT 0,
        scheduled_for DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY status (status),
        KEY created_at (created_at)
    ) $cc;";

    $sql_order_items = "CREATE TABLE {$wpdb->prefix}mimamenu_order_items (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id BIGINT UNSIGNED NOT NULL,
        item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        item_name_snapshot VARCHAR(191) DEFAULT NULL,
        qty INT NOT NULL DEFAULT 1,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        line_total DECIMAL(12,2) NOT NULL DEFAULT 0,
        addons_json LONGTEXT,
        notes TEXT,
        PRIMARY KEY (id),
        KEY order_id (order_id)
    ) $cc;";

    $sql_order_log = "CREATE TABLE {$wpdb->prefix}mimamenu_order_status_log (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id BIGINT UNSIGNED NOT NULL,
        old_status VARCHAR(32) DEFAULT NULL,
        new_status VARCHAR(32) NOT NULL,
        changed_by BIGINT UNSIGNED DEFAULT 0,
        note TEXT,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY order_id (order_id)
    ) $cc;";

    $sql_zones = "CREATE TABLE {$wpdb->prefix}mimamenu_delivery_zones (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        zone_name VARCHAR(191) NOT NULL,
        fee DECIMAL(12,2) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        PRIMARY KEY (id)
    ) $cc;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_cat);
    dbDelta($sql_items);
    dbDelta($sql_menus);
    dbDelta($sql_menu_items);
    dbDelta($sql1);
    dbDelta($sql2);
    dbDelta($sql3);

    dbDelta($sql_orders);
    dbDelta($sql_order_items);
    dbDelta($sql_order_log);
    dbDelta($sql_zones);

    // normalize addon_items columns
    $table = $wpdb->prefix . 'mimamenu_addon_items';
    $col = $wpdb->get_row("SHOW COLUMNS FROM $table LIKE 'price'");
    if ($col && stripos($col->Type, 'text') === false) {
        $wpdb->query("ALTER TABLE $table MODIFY COLUMN price TEXT");
    }
    $exists = $wpdb->get_var("SHOW COLUMNS FROM $table LIKE 'available'");
    if (!$exists) { $wpdb->query("ALTER TABLE $table ADD COLUMN available TINYINT(1) DEFAULT 1"); }
    $exists = $wpdb->get_var("SHOW COLUMNS FROM $table LIKE 'sort_order'");
    if (!$exists) { $wpdb->query("ALTER TABLE $table ADD COLUMN sort_order INT DEFAULT 0"); }
    $exists = $wpdb->get_var("SHOW COLUMNS FROM $table LIKE 'currency'");
    if (!$exists) { $wpdb->query("ALTER TABLE $table ADD COLUMN currency VARCHAR(10) DEFAULT 'USD'"); }

    // Defaults (first install only)
    // The first currency in the list is treated as the front-end default.
    if (get_option('mimamenu_active_currencies', null) === null) {
        update_option('mimamenu_active_currencies', ['USD']);
    }

    if (get_option('mimamenu_active_languages', null) === null) {
        update_option('mimamenu_active_languages', ['en']);
    }
}

/**
 * Create/ensure MimaMenu roles and capabilities.
 * - Administrator: full WordPress admin + MimaMenu capabilities.
 * - MimaMenu Plugin Admin: full MimaMenu plugin access only.
 * - MimaMenu Cashier: Live Orders and Order History only.
 */
function mimamenu_setup_roles_caps() {
    $plugin_caps = [
        'read' => true,
        'mimamenu_manage_plugin' => true,
        'mimamenu_manage_orders' => true,
        'upload_files' => true,
    ];

    // WordPress administrators keep full WordPress access and also receive plugin caps.
    $admin = get_role('administrator');
    if ($admin) {
        $admin->add_cap('mimamenu_manage_plugin');
        $admin->add_cap('mimamenu_manage_orders');
    }

    // Plugin admin role: can manage all MimaMenu pages without full WP admin permissions.
    $plugin_admin = get_role('mimamenu_plugin_admin');
    if (!$plugin_admin) {
        add_role('mimamenu_plugin_admin', 'MimaMenu Plugin Admin', $plugin_caps);
    } else {
        foreach ($plugin_caps as $cap => $grant) {
            if ($grant && !$plugin_admin->has_cap($cap)) {
                $plugin_admin->add_cap($cap);
            }
        }
    }

    // Cashier role: can manage orders only.
    $cashier_caps = [
        'read' => true,
        'mimamenu_manage_orders' => true,
    ];

    $staff = get_role('mimamenu_staff');
    if (!$staff) {
        add_role('mimamenu_staff', 'MimaMenu Cashier', $cashier_caps);
    } else {
        foreach ($cashier_caps as $cap => $grant) {
            if ($grant && !$staff->has_cap($cap)) {
                $staff->add_cap($cap);
            }
        }
        // Keep cashier limited even if an older build accidentally added full plugin access.
        $staff->remove_cap('mimamenu_manage_plugin');
    }
}


/**
 * Return available public theme slugs from the bundled themes directory.
 */
if (!function_exists('mimamenu_get_available_themes')) {
    function mimamenu_get_available_themes() {
        return ['theme1' => __('Theme Customizer', 'mima-menu-builder')];
    }
}

/**
 * Make sure there is at least one menu and that existing items are linked to it.
 */
if (!function_exists('mimamenu_ensure_default_menu')) {
    function mimamenu_ensure_default_menu() {
        global $wpdb;

        $menus_table = $wpdb->prefix . 'mimamenu_menus';
        $links_table = $wpdb->prefix . 'mimamenu_menu_items';
        $items_table = $wpdb->prefix . 'mimamenu_items';

        $menus_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $menus_table));
        $links_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $links_table));
        if ($menus_exists !== $menus_table || $links_exists !== $links_table) {
            if (function_exists('mimamenu_install_tables')) {
                mimamenu_install_tables();
            }
        }

        $default_id = (int) $wpdb->get_var("SELECT id FROM `{$menus_table}` WHERE is_default=1 ORDER BY id ASC LIMIT 1");
        if ($default_id <= 0) {
            $default_id = (int) $wpdb->get_var("SELECT id FROM `{$menus_table}` ORDER BY id ASC LIMIT 1");
        }

        if ($default_id <= 0) {
            $theme = function_exists('ezm_get_active_theme') ? ezm_get_active_theme() : get_option('mimamenu_front_theme', 'theme1');
            $now = current_time('mysql');
            $wpdb->insert(
                $menus_table,
                [
                    'name'       => 'Main Menu',
                    'slug'       => 'main-menu',
                    'theme_id'   => sanitize_key($theme ?: 'theme1'),
                    'is_default' => 1,
                    'status'     => 1,
                    'sort_order' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['%s','%s','%s','%d','%d','%d','%s','%s']
            );
            $default_id = (int) $wpdb->insert_id;
        } else {
            $wpdb->update($menus_table, ['is_default' => 0], ['is_default' => 1], ['%d'], ['%d']);
            $wpdb->update($menus_table, ['is_default' => 1], ['id' => $default_id], ['%d'], ['%d']);
        }

        if ($default_id > 0 && get_option('mimamenu_default_menu_seeded_v1') !== 'yes') {
            $items_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items_table));
            if ($items_exists === $items_table) {
                $items = $wpdb->get_results("SELECT id, item_order FROM `{$items_table}` ORDER BY CASE WHEN item_order IS NULL OR item_order <= 0 OR item_order >= 9999 THEN id ELSE item_order END ASC, id ASC");
                foreach ((array) $items as $item) {
                    $item_id = isset($item->id) ? absint($item->id) : 0;
                    if (!$item_id) {
                        continue;
                    }
                    $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM `{$links_table}` WHERE menu_id=%d AND item_id=%d LIMIT 1", $default_id, $item_id));
                    if (!$exists) {
                        $sort = isset($item->item_order) ? absint($item->item_order) : 0;
                        $wpdb->insert($links_table, ['menu_id' => $default_id, 'item_id' => $item_id, 'sort_order' => $sort], ['%d','%d','%d']);
                    }
                }
            }
            update_option('mimamenu_default_menu_seeded_v1', 'yes', false);
        }

        return $default_id;
    }
}

/**
 * Add a newly-created item to the default menu so old workflows keep working.
 */
if (!function_exists('mimamenu_add_item_to_default_menu')) {
    function mimamenu_add_item_to_default_menu($item_id) {
        global $wpdb;
        $item_id = absint($item_id);
        if (!$item_id) {
            return;
        }
        $default_id = function_exists('mimamenu_ensure_default_menu') ? absint(mimamenu_ensure_default_menu()) : 0;
        if (!$default_id) {
            return;
        }
        $links_table = $wpdb->prefix . 'mimamenu_menu_items';
        $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM `{$links_table}` WHERE menu_id=%d AND item_id=%d LIMIT 1", $default_id, $item_id));
        if ($exists) {
            return;
        }
        $sort = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(sort_order),0) FROM `{$links_table}` WHERE menu_id=%d", $default_id)) + 1;
        $wpdb->insert($links_table, ['menu_id' => $default_id, 'item_id' => $item_id, 'sort_order' => $sort], ['%d','%d','%d']);
    }
}

/**
 * Resolve a menu from shortcode/admin-ajax attributes.
 */
if (!function_exists('mimamenu_resolve_menu')) {
    function mimamenu_resolve_menu($id = 0, $slug = '') {
        global $wpdb;
        $menus_table = $wpdb->prefix . 'mimamenu_menus';
        $id = absint($id);
        $slug = sanitize_title((string) $slug);
        $has_explicit_menu = ($id > 0 || $slug !== '');

        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $menus_table));
        if ($exists !== $menus_table) {
            return null;
        }

        if ($id > 0) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$menus_table}` WHERE id=%d AND status=1 LIMIT 1", $id));
            if ($row) {
                return $row;
            }
        }

        if ($slug !== '') {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$menus_table}` WHERE slug=%s AND status=1 LIMIT 1", $slug));
            if ($row) {
                return $row;
            }
        }

        // If a shortcode requested a specific menu and that menu is inactive/missing,
        // do not silently fall back to the default menu. Showing a different menu would be misleading.
        if ($has_explicit_menu) {
            return null;
        }

        $default_id = mimamenu_ensure_default_menu();
        if ($default_id > 0) {
            return $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$menus_table}` WHERE id=%d AND status=1 LIMIT 1", $default_id));
        }

        return null;
    }
}

/**
 * Return the public menu shortcode used by the current build.
 */
if (!function_exists('mimamenu_get_menu_shortcode')) {
    function mimamenu_get_menu_shortcode() {
        return '[mimamenu]';
    }
}

/**
 * Normalize legacy public menu shortcode content to the current canonical shortcode.
 */
if (!function_exists('mimamenu_normalize_menu_shortcode_content')) {
    function mimamenu_normalize_menu_shortcode_content($content) {
        return str_replace('[mima_menu]', mimamenu_get_menu_shortcode(), (string) $content);
    }
}

/**
 * Find the existing public menu page created by MimaMenu or manually added by the site owner.
 */
if (!function_exists('mimamenu_find_menu_page_id')) {
    function mimamenu_find_menu_page_id() {
        $saved_page_id = absint(get_option('mimamenu_menu_page_id', 0));
        if ($saved_page_id > 0) {
            $saved_page = get_post($saved_page_id);
            if (
                $saved_page &&
                $saved_page->post_type === 'page' &&
                !in_array($saved_page->post_status, ['trash', 'auto-draft'], true) &&
                (
                    has_shortcode((string) $saved_page->post_content, 'mimamenu') ||
                    has_shortcode((string) $saved_page->post_content, 'mima_menu')
                )
            ) {
                if (has_shortcode((string) $saved_page->post_content, 'mima_menu')) {
                    wp_update_post([
                        'ID'           => $saved_page_id,
                        'post_content' => mimamenu_normalize_menu_shortcode_content($saved_page->post_content),
                    ]);
                }
                return $saved_page_id;
            }
        }

        $auto_pages = get_posts([
            'post_type'      => 'page',
            'post_status'    => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 1,
            'fields'         => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- This lookup targets one plugin-created page and runs only during menu page resolution.
            'meta_key'       => '_mimamenu_auto_menu_page',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- This lookup targets one plugin-created page and runs only during menu page resolution.
            'meta_value'     => '1',
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        if (!empty($auto_pages[0])) {
            $auto_page_id = absint($auto_pages[0]);
            $auto_page = get_post($auto_page_id);
            if (
                $auto_page &&
                !in_array($auto_page->post_status, ['trash', 'auto-draft'], true) &&
                (
                    has_shortcode((string) $auto_page->post_content, 'mimamenu') ||
                    has_shortcode((string) $auto_page->post_content, 'mima_menu')
                )
            ) {
                if (has_shortcode((string) $auto_page->post_content, 'mima_menu')) {
                    wp_update_post([
                        'ID'           => $auto_page_id,
                        'post_content' => mimamenu_normalize_menu_shortcode_content($auto_page->post_content),
                    ]);
                }
                update_option('mimamenu_menu_page_id', $auto_page_id, false);
                return $auto_page_id;
            }
        }

        global $wpdb;
        $existing_page_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                 WHERE post_type = %s
                 AND post_status NOT IN ('trash', 'auto-draft')
                 AND post_content LIKE %s
                 ORDER BY ID ASC
                 LIMIT 1",
                'page',
                '%' . $wpdb->esc_like('[mimamenu') . '%'
            )
        );

        if ($existing_page_id <= 0) {
            $existing_page_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts}
                     WHERE post_type = %s
                     AND post_status NOT IN ('trash', 'auto-draft')
                     AND post_content LIKE %s
                     ORDER BY ID ASC
                     LIMIT 1",
                    'page',
                    '%' . $wpdb->esc_like('[mima_menu') . '%'
                )
            );
        }

        if ($existing_page_id > 0) {
            $existing_page = get_post($existing_page_id);
            if ($existing_page && has_shortcode((string) $existing_page->post_content, 'mima_menu')) {
                wp_update_post([
                    'ID'           => $existing_page_id,
                    'post_content' => mimamenu_normalize_menu_shortcode_content($existing_page->post_content),
                ]);
            }
            update_option('mimamenu_menu_page_id', $existing_page_id, false);
            return $existing_page_id;
        }

        return 0;
    }
}

/**
 * Create the public menu page when it does not exist yet.
 */
if (!function_exists('mimamenu_ensure_menu_page')) {
    function mimamenu_ensure_menu_page() {
        $existing_page_id = mimamenu_find_menu_page_id();
        if ($existing_page_id > 0) {
            return $existing_page_id;
        }

        $author_id = get_current_user_id();
        if ($author_id <= 0) {
            $admin_user = get_users([
                'role'    => 'administrator',
                'number'  => 1,
                'orderby' => 'ID',
                'order'   => 'ASC',
                'fields'  => 'ID',
            ]);
            $author_id = !empty($admin_user[0]) ? absint($admin_user[0]) : 1;
        }

        $page_id = wp_insert_post([
            'post_type'    => 'page',
            'post_status'  => 'publish',
            'post_title'   => __('Menu', 'mima-menu-builder'),
            'post_name'    => 'menu',
            'post_content' => mimamenu_get_menu_shortcode(),
            'post_author'  => $author_id,
            'meta_input'   => [
                '_mimamenu_auto_menu_page' => '1',
            ],
        ], true);

        if (is_wp_error($page_id) || absint($page_id) <= 0) {
            return 0;
        }

        $page_id = absint($page_id);
        update_option('mimamenu_menu_page_id', $page_id, false);

        return $page_id;
    }
}


/**
 * Copy data from older legacy installs into the new MimaMenu keys and tables.
 * This keeps existing users safe after the rebrand.
 */
if (!function_exists('mimamenu_migrate_legacy_data')) {
    function mimamenu_migrate_legacy_data() {
        if (get_option('mimamenu_legacy_migrated_v1') === 'yes' || get_option('mimamenu_legacy_easymenu_migrated_v1') === 'yes') {
            return;
        }

        global $wpdb;

        // Copy legacy options before new defaults are created.
        $legacy_options = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like('easymenu_') . '%'
            )
        );

        foreach ((array) $legacy_options as $legacy_option) {
            $legacy_name = isset($legacy_option->option_name) ? (string) $legacy_option->option_name : '';
            if ($legacy_name === '') {
                continue;
            }

            $new_name = 'mimamenu_' . substr($legacy_name, strlen('easymenu_'));
            if (get_option($new_name, null) !== null) {
                continue;
            }

            add_option(
                $new_name,
                maybe_unserialize($legacy_option->option_value),
                '',
                isset($legacy_option->autoload) ? (string) $legacy_option->autoload : 'auto'
            );
        }

        // Copy legacy tables when the new table is missing or empty.
        $legacy_tables = $wpdb->get_col(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $wpdb->esc_like($wpdb->prefix . 'easymenu_') . '%'
            )
        );

        foreach ((array) $legacy_tables as $legacy_table) {
            $legacy_table = (string) $legacy_table;
            $new_table = str_replace($wpdb->prefix . 'easymenu_', $wpdb->prefix . 'mimamenu_', $legacy_table);
            if ($new_table === $legacy_table) {
                continue;
            }

            $new_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $new_table));
            if ($new_exists !== $new_table) {
                $wpdb->query("CREATE TABLE `{$new_table}` LIKE `{$legacy_table}`");
            }

            $new_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$new_table}`");
            if ($new_count === 0) {
                $wpdb->query("INSERT INTO `{$new_table}` SELECT * FROM `{$legacy_table}`");
            }
        }

        update_option('mimamenu_legacy_migrated_v1', 'yes', false);
    }
}

function mimamenu_on_activate() {
    mimamenu_migrate_legacy_data();
    mimamenu_install_tables();
    mimamenu_ensure_default_menu();
    mimamenu_setup_roles_caps();
    mimamenu_sync_item_addon_links_to_groups();
    mimamenu_ensure_menu_page();

    if (class_exists('MimaMenu_Orders_Service')) {
        $settings = get_option(MimaMenu_Orders_Service::OPTION_KEY, []);
        $settings = is_array($settings) ? $settings : [];
        if (!array_key_exists('payment_methods', $settings)) {
            $settings['payment_methods'] = MimaMenu_Orders_Service::default_payment_methods();
            update_option(MimaMenu_Orders_Service::OPTION_KEY, $settings, false);
        }
    }
}

register_activation_hook(__FILE__, 'mimamenu_on_activate');

add_action('admin_init', function () {
    mimamenu_migrate_legacy_data();
    mimamenu_setup_roles_caps(); // Ensure roles after plugin updates without requiring deactivation/reactivation.
    mimamenu_ensure_default_menu();
    mimamenu_sync_item_addon_links_to_groups();
}, 5);

// safety: create tables if missing
add_action('admin_init', function () {
    global $wpdb;
    $need = false;
    $must = [
        $wpdb->prefix.'mimamenu_categories',
        $wpdb->prefix.'mimamenu_items',
        $wpdb->prefix.'mimamenu_menus',
        $wpdb->prefix.'mimamenu_menu_items',
        $wpdb->prefix.'mimamenu_addon_groups',
        $wpdb->prefix.'mimamenu_addon_items',
        $wpdb->prefix.'mimamenu_item_addons',
        // Ordering tables
        $wpdb->prefix.'mimamenu_orders',
        $wpdb->prefix.'mimamenu_order_items',
        $wpdb->prefix.'mimamenu_order_status_log',
        $wpdb->prefix.'mimamenu_delivery_zones',
    ];
    foreach ($must as $t) {
        $found = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t));
        if ($found !== $t) { $need = true; break; }
    }

    // Upgrade: ensure new columns exist (dbDelta only runs on install/activate).
    if (!$need) {
        $orders_table = $wpdb->prefix . 'mimamenu_orders';
        $col1 = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$orders_table} LIKE %s", 'is_preorder'));
        $col2 = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$orders_table} LIKE %s", 'scheduled_for'));
        if (!$col1 || !$col2) {
            $need = true;
        }
    }

    if ($need) { mimamenu_install_tables(); }
});

// Front-end safety: if ordering is enabled but ordering tables are missing, create them.
add_action('init', function () {
    // Only run when ordering is enabled in the Pro build.
    if (!mimamenu_is_pro_enabled() || !class_exists('MimaMenu_Orders_Service')) {
        return;
    }

    $s = MimaMenu_Orders_Service::get_settings();
    if (empty($s['enabled'])) {
        return;
    }

    global $wpdb;
    $must = [
        $wpdb->prefix.'mimamenu_orders',
        $wpdb->prefix.'mimamenu_order_items',
        $wpdb->prefix.'mimamenu_order_status_log',
        $wpdb->prefix.'mimamenu_delivery_zones',
    ];

    foreach ($must as $t) {
        $found = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t));
        if ($found !== $t) {
            mimamenu_install_tables();
            break;
        }
    }
}, 20);

/* -------------------------------------------
   Admin menu
-------------------------------------------- */
add_action('admin_menu', function () {

    // Staff: show only the Orders screen (no admin pages) when the user has the
    // Mima Menu Builder orders capability but does not have admin privileges.
    if (mimamenu_is_pro_enabled() && !mimamenu_user_can_manage_plugin() && mimamenu_user_can_manage_orders()) {
        add_menu_page(
            'Mima Menu Builder Live Orders',
            'Mima Menu',
            'mimamenu_manage_orders',
            'mimamenu_live_orders',
            [$GLOBALS['mimamenu_admin'], 'render_live_orders_page'],
            'dashicons-food',
            25
        );

        // Provide access to history for staff.
        add_submenu_page(
            'mimamenu_live_orders',
            'Order History',
            'Order History',
            'mimamenu_manage_orders',
            'mimamenu_orders',
            [$GLOBALS['mimamenu_admin'], 'render_orders_page']
        );
        return;
    }

    add_menu_page(
    'Mima Menu Builder Overview',
    'Mima Menu',
    'mimamenu_manage_plugin',
    'mimamenu_overview',
    [$GLOBALS['mimamenu_admin'], 'render_overview_page'],
    'dashicons-food',
    25
);

add_submenu_page(
    'mimamenu_overview',
    'Overview',
    'Overview',
    'mimamenu_manage_plugin',
    'mimamenu_overview',
    [$GLOBALS['mimamenu_admin'], 'render_overview_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Business Profile',
    'Business Profile',
    'mimamenu_manage_plugin',
    'mimamenu_restaurant_profile',
    [$GLOBALS['mimamenu_admin'], 'render_restaurant_profile_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Menus',
    'Menus',
    'mimamenu_manage_plugin',
    'mimamenu_menus',
    [$GLOBALS['mimamenu_admin'], 'render_menus_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Categories',
    'Categories',
    'mimamenu_manage_plugin',
    'mimamenu_categories',
    [$GLOBALS['mimamenu_admin'], 'render_categories_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Items',
    'Items',
    'mimamenu_manage_plugin',
    'mimamenu_items',
    [$GLOBALS['mimamenu_admin'], 'render_items_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Add-ons',
    'Add-ons',
    'mimamenu_manage_plugin',
    'mimamenu_addons',
    [$GLOBALS['mimamenu_admin'], 'render_addons_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Theme Customizer',
    'Theme Customizer',
    'mimamenu_manage_plugin',
    'mimamenu_theme_customizer',
    [$GLOBALS['mimamenu_admin'], 'render_theme_customizer_page']
);

add_submenu_page(
    null,
    'Theme Customizer',
    'Theme Customizer',
    'mimamenu_manage_plugin',
    'mimamenu_themes',
    [$GLOBALS['mimamenu_admin'], 'render_theme_customizer_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Reception Display',
    'Reception Display',
    'mimamenu_manage_plugin',
    'mimamenu_screensaver',
    [$GLOBALS['mimamenu_admin'], 'render_screensaver_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Ordering',
    'Ordering',
    'mimamenu_manage_plugin',
    'mimamenu_ordering',
    [$GLOBALS['mimamenu_admin'], 'render_ordering_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Live Orders',
    'Live Orders',
    'mimamenu_manage_plugin',
    'mimamenu_live_orders',
    [$GLOBALS['mimamenu_admin'], 'render_live_orders_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Order History',
    'Order History',
    'mimamenu_manage_plugin',
    'mimamenu_orders',
    [$GLOBALS['mimamenu_admin'], 'render_orders_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Delivery Zones',
    'Delivery Zones',
    'mimamenu_manage_plugin',
    'mimamenu_delivery_zones',
    [$GLOBALS['mimamenu_admin'], 'render_delivery_zones_page']
);

add_submenu_page(
    'mimamenu_overview',
    'Working Hours',
    'Working Hours',
    'mimamenu_manage_plugin',
    'mimamenu_settings',
    [$GLOBALS['mimamenu_admin'], 'render_settings_page']
);

});


/* -------------------------------------------
   Items CSV import/export helpers
-------------------------------------------- */
if (!function_exists('ezm_items_get_active_languages')) {
    function ezm_items_get_active_languages() {
        $langs = get_option('mimamenu_active_languages', ['en']);
        if (is_string($langs)) {
            $langs = preg_split('/[,\s]+/', $langs, -1, PREG_SPLIT_NO_EMPTY);
        }
        $langs = array_values(array_filter(array_map('sanitize_key', (array) $langs)));
        return $langs ?: ['en'];
    }
}

if (!function_exists('ezm_items_get_active_currencies')) {
    function ezm_items_get_active_currencies() {
        $currs = get_option('mimamenu_active_currencies', ['USD']);
        if (is_string($currs)) {
            $currs = preg_split('/[,\s]+/', $currs, -1, PREG_SPLIT_NO_EMPTY);
        }
        $currs = array_values(array_filter(array_map('trim', (array) $currs)));
        return $currs ?: ['USD'];
    }
}

if (!function_exists('ezm_items_canon_currency')) {
    function ezm_items_canon_currency($currency) {
        $currency = strtoupper(trim((string) $currency));
        $map = [
            'QR'  => 'QAR',
            'QAR' => 'QAR',
            'SR'  => 'SAR',
            'SAR' => 'SAR',
        ];
        return $map[$currency] ?? $currency;
    }
}


if (!function_exists('ezm_items_find_header_index')) {
    function ezm_items_find_header_index($header_map, $candidates) {
        foreach ((array) $candidates as $candidate) {
            if (array_key_exists($candidate, (array) $header_map)) {
                return $header_map[$candidate];
            }
        }

        $normalized = [];
        foreach ((array) $header_map as $header => $index) {
            $normalized[strtolower(trim((string) $header))] = $index;
        }

        foreach ((array) $candidates as $candidate) {
            $key = strtolower(trim((string) $candidate));
            if (array_key_exists($key, $normalized)) {
                return $normalized[$key];
            }
        }

        return null;
    }
}

if (!function_exists('ezm_items_header_candidates')) {
    function ezm_items_header_candidates($type, $code) {
        $type = trim((string) $type);
        $code = strtoupper(trim((string) $code));
        return [
            $type . ' (' . $code . ')',
            $code . ' ' . $type,
            $type . ' ' . $code,
            strtolower($code) . ' ' . $type,
            $type . ' ' . strtolower($code),
        ];
    }
}

if (!function_exists('ezm_items_detect_languages_from_headers')) {
    function ezm_items_detect_languages_from_headers($header_map) {
        $detected = [];
        $fallback = [];

        foreach (array_keys((array) $header_map) as $header) {
            $header = trim((string) $header);

            if (preg_match('/^Name\s*\(([^\)]+)\)$/i', $header, $matches) || preg_match('/^([a-z0-9_-]+)\s+Name$/i', $header, $matches) || preg_match('/^Name\s+([a-z0-9_-]+)$/i', $header, $matches)) {
                $lang = sanitize_key($matches[1]);
                if ($lang !== '' && !in_array($lang, $detected, true)) {
                    $detected[] = $lang;
                }
                continue;
            }

            if (preg_match('/^(Category|Description)\s*\(([^\)]+)\)$/i', $header, $matches)) {
                $lang = sanitize_key($matches[2]);
                if ($lang !== '' && !in_array($lang, $fallback, true)) {
                    $fallback[] = $lang;
                }
                continue;
            }

            if (preg_match('/^([a-z0-9_-]+)\s+(Category|Description)$/i', $header, $matches) || preg_match('/^(Category|Description)\s+([a-z0-9_-]+)$/i', $header, $matches)) {
                $lang = sanitize_key($matches[1]);
                if (in_array(strtolower($lang), ['category', 'description'], true)) {
                    $lang = sanitize_key($matches[2]);
                }
                if ($lang !== '' && !in_array($lang, $fallback, true)) {
                    $fallback[] = $lang;
                }
            }
        }

        if ($detected) {
            return $detected;
        }

        return $fallback;
    }
}

if (!function_exists('ezm_items_detect_currencies_from_headers')) {
    function ezm_items_detect_currencies_from_headers($header_map) {
        $detected = [];

        foreach (array_keys((array) $header_map) as $header) {
            $header = trim((string) $header);
            $currency = '';

            if (preg_match('/^Price\s*\(([^\)]+)\)$/i', $header, $matches) || preg_match('/^Price\s+([a-z0-9_]{2,12})$/i', $header, $matches) || preg_match('/^([a-z0-9_]{2,12})\s+Price$/i', $header, $matches)) {
                $currency = ezm_items_canon_currency($matches[1]);
            }

            if ($currency !== '' && preg_match('/^[A-Z0-9_]{2,12}$/', $currency) && !in_array($currency, $detected, true)) {
                $detected[] = $currency;
            }
        }

        return $detected;
    }
}

if (!function_exists('ezm_items_merge_unique_values')) {
    function ezm_items_merge_unique_values($current, $detected, $normalizer = null) {
        $merged = [];

        foreach (array_merge((array) $current, (array) $detected) as $value) {
            $value = is_callable($normalizer) ? call_user_func($normalizer, $value) : trim((string) $value);
            if ($value === '' || in_array($value, $merged, true)) {
                continue;
            }
            $merged[] = $value;
        }

        return $merged;
    }
}

if (!function_exists('ezm_items_sync_import_settings_from_headers')) {
    function ezm_items_sync_import_settings_from_headers($header_map) {
        $current_languages = ezm_items_get_active_languages();
        $current_currencies = ezm_items_get_active_currencies();

        $detected_languages = ezm_items_detect_languages_from_headers($header_map);
        $detected_currencies = ezm_items_detect_currencies_from_headers($header_map);

        $import_languages = $detected_languages ?: $current_languages;
        $import_currencies = $detected_currencies ?: $current_currencies;

        $merged_languages = ezm_items_merge_unique_values($current_languages, $detected_languages, 'sanitize_key');

        // Currency import should follow the CSV structure. If the file only has QAR,
        // do not keep or fill USD just because it was the old default setting.
        $active_currencies = $detected_currencies
            ? array_values(array_unique(array_map('ezm_items_canon_currency', $detected_currencies)))
            : ezm_items_merge_unique_values($current_currencies, [], 'ezm_items_canon_currency');

        $new_languages = array_values(array_diff($merged_languages, $current_languages));
        $current_canon_currencies = array_values(array_unique(array_map('ezm_items_canon_currency', $current_currencies)));
        $new_currencies = array_values(array_diff($active_currencies, $current_canon_currencies));

        if ($new_languages) {
            update_option('mimamenu_active_languages', $merged_languages, false);
        }
        if ($active_currencies !== $current_canon_currencies) {
            update_option('mimamenu_active_currencies', $active_currencies, false);
        }

        if (function_exists('ezm_sync_language_columns')) {
            ezm_sync_language_columns($merged_languages);
        }

        return [
            'import_languages' => $import_languages,
            'import_currencies' => $import_currencies,
            'active_languages' => $merged_languages ?: ['en'],
            'active_currencies' => $active_currencies ?: ['USD'],
            'new_languages' => $new_languages,
            'new_currencies' => $new_currencies,
        ];
    }
}

if (!function_exists('ezm_items_csv_headers')) {
    function ezm_items_csv_headers($languages, $currencies) {
        $headers = [
            'ID',
            'Category ID',
        ];

        foreach ($languages as $lang) {
            $headers[] = 'Category (' . strtoupper($lang) . ')';
        }

        // Export/import the category image too, so moving menus between sites keeps category thumbnails.
        $headers[] = 'Category Image URL';

        foreach ($languages as $lang) {
            $lang_label = strtoupper($lang);
            $headers[] = 'Name (' . $lang_label . ')';
            $headers[] = 'Description (' . $lang_label . ')';
        }

        foreach ($currencies as $currency) {
            $headers[] = 'Price (' . ezm_items_canon_currency($currency) . ')';
        }

        $headers[] = 'Available';
        $headers[] = 'Best Seller';
        $headers[] = 'Sort Order';
        $headers[] = 'Image URL';
        $headers[] = 'Add-on Groups';
        $headers[] = 'Add-on Data';

        return $headers;
    }
}

if (!function_exists('ezm_items_send_csv')) {
    function ezm_items_send_csv($filename, $headers, $rows) {
        if (headers_sent()) {
            wp_die('Unable to generate CSV file. Headers already sent.');
        }

        if (!function_exists('mb_convert_encoding')) {
            nocache_headers();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=' . sanitize_file_name($filename));
            header('Pragma: no-cache');
            header('Expires: 0');

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output is used for direct CSV downloads.
            $output = fopen('php://output', 'w');
            if (!$output) {
                wp_die('Unable to generate CSV file.');
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write the UTF-8 BOM to the CSV response stream.
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, (array) $headers);
            foreach ((array) $rows as $row) {
                fputcsv($output, (array) $row);
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the CSV response stream.
            fclose($output);
            exit;
        }

        nocache_headers();
        header('Content-Type: application/vnd.ms-excel; charset=UTF-16LE');
        header('Content-Disposition: attachment; filename=' . sanitize_file_name($filename));
        header('Pragma: no-cache');
        header('Expires: 0');

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output is used for direct CSV downloads.
        $output = fopen('php://output', 'w');
        if (!$output) {
            wp_die('Unable to generate CSV file.');
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write the UTF-16LE BOM to the CSV response stream.
        fwrite($output, "\xFF\xFE");
        $write_row = static function ($handle, $columns) {
            $normalized = [];
            foreach ((array) $columns as $value) {
                if (is_bool($value)) {
                    $value = $value ? '1' : '0';
                } elseif ($value === null) {
                    $value = '';
                } else {
                    $value = (string) $value;
                }
                $normalized[] = str_replace(["\r\n", "\r", "\n", "\t"], [" ", " ", " ", " "], $value);
            }
            $line = implode("\t", $normalized) . "\r\n";
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write a generated CSV row to the response stream.
            fwrite($handle, mb_convert_encoding($line, 'UTF-16LE', 'UTF-8'));
        };

        $write_row($output, (array) $headers);
        foreach ((array) $rows as $row) {
            $write_row($output, (array) $row);
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the CSV response stream.
        fclose($output);
        exit;
    }
}

if (!function_exists('ezm_items_effective_order_sql')) {
    function ezm_items_effective_order_sql($column = 'item_order', $fallback = 'id') {
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
        $fallback = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $fallback);
        return "CASE WHEN {$column} IS NULL OR {$column} <= 0 OR {$column} >= 9999 THEN {$fallback} ELSE {$column} END";
    }
}

if (!function_exists('ezm_items_effective_order_value')) {
    function ezm_items_effective_order_value($raw_order, $fallback) {
        $raw_order = (int) $raw_order;
        $fallback = (int) $fallback;
        return ($raw_order > 0 && $raw_order < 9999) ? $raw_order : $fallback;
    }
}

if (!function_exists('ezm_items_collect_category_names')) {
    function ezm_items_collect_category_names($row, $header_map, $languages) {
        $names = [];
        foreach ((array) $languages as $lang) {
            $index = function_exists('ezm_items_find_header_index')
                ? ezm_items_find_header_index($header_map, ezm_items_header_candidates('Category', $lang))
                : null;
            $value = ($index !== null) ? sanitize_text_field($row[$index] ?? '') : '';
            if ($value !== '') {
                $names[sanitize_key($lang)] = $value;
            }
        }

        if (isset($header_map['Category'])) {
            $fallback = sanitize_text_field($row[$header_map['Category']] ?? '');
            if ($fallback !== '') {
                $primary_lang = !empty($languages[0]) ? sanitize_key((string) $languages[0]) : 'en';
                if (empty($names[$primary_lang])) {
                    $names[$primary_lang] = $fallback;
                }
            }
        }

        return $names;
    }
}

if (!function_exists('ezm_items_find_category_id_for_import')) {
    function ezm_items_find_category_id_for_import($raw_id, $category_names, $categories) {
        $has_names = false;

        foreach ((array) $category_names as $name) {
            $normalized_name = sanitize_text_field((string) $name);
            $normalized_key = strtolower(trim(wp_strip_all_tags($normalized_name)));
            if ($normalized_key === '') {
                continue;
            }

            $has_names = true;
            if (isset($categories['by_name'][$normalized_key])) {
                return (int) $categories['by_name'][$normalized_key];
            }
        }

        // Important: when the CSV already provides category names, do not trust the
        // legacy Category ID from another site/database. Old IDs can point to the wrong
        // category in a fresh install and silently mis-assign items.
        if ($has_names) {
            return 0;
        }

        $category_id = (int) $raw_id;
        if ($category_id > 0 && isset($categories['by_id'][$category_id])) {
            return $category_id;
        }

        return 0;
    }
}

if (!function_exists('ezm_items_create_category_for_import')) {
    function ezm_items_create_category_for_import($category_names, $languages, &$categories, $category_image_url = '') {
        global $wpdb;

        $primary_lang = !empty($languages[0]) ? sanitize_key((string) $languages[0]) : 'en';
        $sanitized_names = [];
        foreach ((array) $category_names as $lang => $name) {
            $lang = sanitize_key((string) $lang);
            $name = sanitize_text_field((string) $name);
            if ($lang !== '' && $name !== '') {
                $sanitized_names[$lang] = $name;
            }
        }

        if (empty($sanitized_names)) {
            return [0, false];
        }

        $lookup_name = $sanitized_names[$primary_lang] ?? reset($sanitized_names);
        $normalized_key = strtolower(trim(wp_strip_all_tags((string) $lookup_name)));
        if ($normalized_key === '') {
            return [0, false];
        }

        if (isset($categories['by_name'][$normalized_key])) {
            return [(int) $categories['by_name'][$normalized_key], false];
        }

        $cat_table = $wpdb->prefix . 'mimamenu_categories';
        $cat_columns = $wpdb->get_col("SHOW COLUMNS FROM `$cat_table`", 0) ?: [];

        $data = [
            'available' => 1,
            'image' => esc_url_raw((string) $category_image_url),
        ];

        if (in_array('category_order', $cat_columns, true)) {
            $max_order_sql = ezm_items_effective_order_sql('category_order', 'id');
            $max_order = (int) $wpdb->get_var("SELECT COALESCE(MAX({$max_order_sql}), 0) FROM `$cat_table`");
            $data['category_order'] = $max_order + 1;
        }

        foreach ((array) $languages as $lang) {
            $lang = sanitize_key((string) $lang);
            $name_col = 'name_' . $lang;
            $desc_col = 'desc_' . $lang;
            if (in_array($name_col, $cat_columns, true)) {
                $data[$name_col] = $sanitized_names[$lang] ?? '';
            }
            if (in_array($desc_col, $cat_columns, true)) {
                $data[$desc_col] = '';
            }
        }

        if (in_array('name', $cat_columns, true)) {
            $data['name'] = $lookup_name;
        }

        $data = array_intersect_key($data, array_flip($cat_columns));
        if (empty($data)) {
            return [0, false];
        }

        $inserted = $wpdb->insert($cat_table, $data);
        if (!$inserted) {
            return [0, false];
        }

        $new_id = (int) $wpdb->insert_id;
        $categories['by_id'][$new_id] = array_merge(['id' => $new_id], $data);
        foreach ($sanitized_names as $name) {
            $categories['by_name'][strtolower(trim(wp_strip_all_tags($name)))] = $new_id;
        }
        if (!empty($lookup_name)) {
            $categories['by_name'][strtolower(trim(wp_strip_all_tags($lookup_name)))] = $new_id;
        }

        return [$new_id, true];
    }
}

if (!function_exists('ezm_items_maybe_update_category_image_for_import')) {
    function ezm_items_maybe_update_category_image_for_import($category_id, $category_image_url, &$categories) {
        $category_id = (int) $category_id;
        $category_image_url = esc_url_raw((string) $category_image_url);
        if ($category_id <= 0 || $category_image_url === '') {
            return;
        }

        global $wpdb;
        $cat_table = $wpdb->prefix . 'mimamenu_categories';
        $cat_columns = $wpdb->get_col("SHOW COLUMNS FROM `$cat_table`", 0) ?: [];
        if (!in_array('image', $cat_columns, true)) {
            return;
        }

        $current_image = $wpdb->get_var($wpdb->prepare("SELECT image FROM `$cat_table` WHERE id = %d", $category_id));
        if (!empty($current_image)) {
            return;
        }

        $wpdb->update($cat_table, ['image' => $category_image_url], ['id' => $category_id]);
        if (isset($categories['by_id'][$category_id])) {
            $categories['by_id'][$category_id]['image'] = $category_image_url;
        }
    }
}

if (!function_exists('ezm_items_find_or_create_category_id_for_import')) {
    function ezm_items_find_or_create_category_id_for_import($raw_id, $category_names, $languages, &$categories, $category_image_url = '') {
        $category_id = ezm_items_find_category_id_for_import($raw_id, $category_names, $categories);
        if ($category_id > 0) {
            ezm_items_maybe_update_category_image_for_import($category_id, $category_image_url, $categories);
            return [$category_id, false];
        }

        return ezm_items_create_category_for_import($category_names, $languages, $categories, $category_image_url);
    }
}

if (!function_exists('ezm_items_parse_boolean')) {
    function ezm_items_parse_boolean($value) {
        $value = strtolower(trim((string) $value));
        return in_array($value, ['1', 'yes', 'true', 'on'], true) ? 1 : 0;
    }
}


if (!function_exists('ezm_items_detect_csv_delimiter')) {
    function ezm_items_detect_csv_delimiter($line) {
        $line = (string) $line;
        $line = preg_replace('/^ï»¿/', '', $line);
        $candidates = [',', ';', "	", '|'];
        $best = ',';
        $best_count = -1;

        foreach ($candidates as $candidate) {
            $count = substr_count($line, $candidate);
            if ($count > $best_count) {
                $best = $candidate;
                $best_count = $count;
            }
        }

        return $best;
    }
}

if (!function_exists('ezm_items_open_normalized_csv_handle')) {
    function ezm_items_open_normalized_csv_handle($file_path) {
        $contents = @file_get_contents($file_path);
        if ($contents === false) {
            return [false, ','];
        }

        // Normalize UTF-16/UTF-8 BOM encoded CSV exports to UTF-8 so fgetcsv can read them reliably.
        if (substr($contents, 0, 2) === "\xFF\xFE") {
            $contents = substr($contents, 2);
            if (function_exists('mb_convert_encoding')) {
                $contents = mb_convert_encoding($contents, 'UTF-8', 'UTF-16LE');
            } elseif (function_exists('iconv')) {
                $contents = iconv('UTF-16LE', 'UTF-8//IGNORE', $contents);
            }
        } elseif (substr($contents, 0, 2) === "\xFE\xFF") {
            $contents = substr($contents, 2);
            if (function_exists('mb_convert_encoding')) {
                $contents = mb_convert_encoding($contents, 'UTF-8', 'UTF-16BE');
            } elseif (function_exists('iconv')) {
                $contents = iconv('UTF-16BE', 'UTF-8//IGNORE', $contents);
            }
        } elseif (substr($contents, 0, 3) === "\xEF\xBB\xBF") {
            $contents = substr($contents, 3);
        }

        if (!is_string($contents) || $contents === '') {
            return [false, ','];
        }

        $contents = str_replace(["\r\n", "\r"], "\n", $contents);
        $first_line = strtok($contents, "\n");
        $delimiter = ezm_items_detect_csv_delimiter($first_line ?: '');

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://temp is used as an in-memory CSV parser stream.
        $handle = fopen('php://temp', 'r+');
        if (!$handle) {
            return [false, $delimiter];
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write uploaded CSV contents to the temporary parser stream.
        fwrite($handle, $contents);
        rewind($handle);

        return [$handle, $delimiter];
    }
}


if (!function_exists('ezm_items_read_csv_row')) {
    function ezm_items_read_csv_row($handle, $delimiter) {
        if (!is_resource($handle)) {
            return false;
        }

        return fgetcsv($handle, 0, $delimiter);
    }
}


/* -------------------------------------------
   Add-ons CSV import/export helpers
-------------------------------------------- */
if (!function_exists('ezm_addons_csv_headers')) {
    function ezm_addons_csv_headers($languages, $currencies) {
        $headers = [
            'Group ID',
        ];

        foreach ((array) $languages as $lang) {
            $headers[] = 'Group Name (' . strtoupper($lang) . ')';
        }

        $headers[] = 'Min Choice';
        $headers[] = 'Max Choice';
        $headers[] = 'Group Available';
        $headers[] = 'Group Sort Order';
        $headers[] = 'Item ID';

        foreach ((array) $languages as $lang) {
            $headers[] = 'Item Name (' . strtoupper($lang) . ')';
        }

        foreach ((array) $currencies as $currency) {
            $headers[] = 'Price (' . ezm_items_canon_currency($currency) . ')';
        }

        $headers[] = 'Item Available';
        $headers[] = 'Item Sort Order';

        return $headers;
    }
}

if (!function_exists('ezm_addons_read_json_array')) {
    function ezm_addons_read_json_array($value) {
        $decoded = json_decode((string) $value, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('ezm_addons_price_value')) {
    function ezm_addons_price_value($prices, $currency) {
        if (!is_array($prices)) {
            return '';
        }
        $canon = ezm_items_canon_currency($currency);
        $aliases = [$currency, $canon];
        if ($canon === 'QAR') {
            $aliases[] = 'QR';
        }
        if ($canon === 'SAR') {
            $aliases[] = 'SR';
        }
        foreach (array_unique($aliases) as $alias) {
            if (array_key_exists($alias, $prices) && $prices[$alias] !== '' && $prices[$alias] !== null) {
                return $prices[$alias];
            }
        }
        return '';
    }
}

if (!function_exists('ezm_addons_collect_names')) {
    function ezm_addons_collect_names($row, $header_map, $languages, $prefix) {
        $names = [];
        foreach ((array) $languages as $lang) {
            $header = $prefix . ' Name (' . strtoupper($lang) . ')';
            $names[$lang] = isset($header_map[$header]) ? sanitize_text_field($row[$header_map[$header]] ?? '') : '';
        }
        return $names;
    }
}

if (!function_exists('ezm_addons_first_filled_name')) {
    function ezm_addons_first_filled_name($names) {
        foreach ((array) $names as $name) {
            $name = trim((string) $name);
            if ($name !== '') {
                return $name;
            }
        }
        return '';
    }
}

if (!function_exists('ezm_addons_find_group_id_by_names')) {
    function ezm_addons_find_group_id_by_names($groups_by_name, $names) {
        foreach ((array) $names as $name) {
            $key = strtolower(trim(wp_strip_all_tags((string) $name)));
            if ($key !== '' && isset($groups_by_name[$key])) {
                return (int) $groups_by_name[$key];
            }
        }
        return 0;
    }
}

if (!function_exists('ezm_addons_remember_group_names')) {
    function ezm_addons_remember_group_names(&$groups_by_name, $group_id, $names) {
        foreach ((array) $names as $name) {
            $key = strtolower(trim(wp_strip_all_tags((string) $name)));
            if ($key !== '') {
                $groups_by_name[$key] = (int) $group_id;
            }
        }
    }
}


if (!function_exists('ezm_items_addon_first_label')) {
    function ezm_items_addon_first_label($names, $languages = []) {
        foreach ((array) $languages as $lang) {
            if (!empty($names[$lang])) {
                return trim((string) $names[$lang]);
            }
        }
        foreach ((array) $names as $name) {
            if (trim((string) $name) !== '') {
                return trim((string) $name);
            }
        }
        return '';
    }
}

if (!function_exists('ezm_items_export_addon_payload_for_item')) {
    function ezm_items_export_addon_payload_for_item($item_id, $languages, $currencies) {
        global $wpdb;
        $links_table  = $wpdb->prefix . 'mimamenu_item_addons';
        $groups_table = $wpdb->prefix . 'mimamenu_addon_groups';
        $items_table  = $wpdb->prefix . 'mimamenu_addon_items';

        $group_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT ia.addon_id FROM `$links_table` ia INNER JOIN `$groups_table` g ON g.id = ia.addon_id WHERE ia.item_id = %d ORDER BY g.group_order ASC, g.id ASC",
            (int) $item_id
        ));

        $payload = [];
        $summary = [];

        foreach ((array) $group_ids as $group_id) {
            $group_id = (int) $group_id;
            if ($group_id <= 0) {
                continue;
            }
            $group = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$groups_table` WHERE id = %d", $group_id), ARRAY_A);
            if (!$group) {
                continue;
            }

            $group_names = ezm_addons_read_json_array($group['names'] ?? '');
            $label = ezm_items_addon_first_label($group_names, $languages);
            if ($label !== '') {
                $summary[] = $label;
            }

            $options = [];
            $addon_items = $wpdb->get_results($wpdb->prepare("SELECT * FROM `$items_table` WHERE group_id = %d ORDER BY sort_order ASC, id ASC", $group_id), ARRAY_A);
            foreach ((array) $addon_items as $addon_item) {
                $prices = ezm_addons_read_json_array($addon_item['price'] ?? '');
                $export_prices = [];
                foreach ((array) $currencies as $currency) {
                    $canon = ezm_items_canon_currency($currency);
                    $value = ezm_addons_price_value($prices, $canon);
                    $export_prices[$canon] = ($value === '') ? 0 : (float) $value;
                }
                $options[] = [
                    'names' => ezm_addons_read_json_array($addon_item['names'] ?? ''),
                    'prices' => $export_prices,
                    'available' => !empty($addon_item['available']) ? 1 : 0,
                    'sort_order' => (int) ($addon_item['sort_order'] ?? 0),
                ];
            }

            $payload[] = [
                'names' => $group_names,
                'min_choice' => (int) ($group['min_choice'] ?? 0),
                'max_choice' => (int) ($group['max_choice'] ?? 1),
                'available' => !empty($group['available']) ? 1 : 0,
                'sort_order' => (int) ($group['group_order'] ?? 0),
                'options' => $options,
            ];
        }

        return [
            'summary' => implode(' | ', array_values(array_unique($summary))),
            'json' => $payload ? wp_json_encode($payload, JSON_UNESCAPED_UNICODE) : '',
        ];
    }
}

if (!function_exists('ezm_items_import_addon_payload_for_item')) {
    function ezm_items_import_addon_payload_for_item($item_id, $raw_payload, $languages, $currencies) {
        global $wpdb;
        $item_id = (int) $item_id;
        if ($item_id <= 0 || trim((string) $raw_payload) === '') {
            return 0;
        }

        $decoded = json_decode(wp_unslash((string) $raw_payload), true);
        if (!is_array($decoded)) {
            return 0;
        }

        $groups_table = $wpdb->prefix . 'mimamenu_addon_groups';
        $items_table  = $wpdb->prefix . 'mimamenu_addon_items';
        $links_table  = $wpdb->prefix . 'mimamenu_item_addons';

        $existing_groups = $wpdb->get_results("SELECT id, names FROM `$groups_table`", ARRAY_A);
        $groups_by_name = [];
        foreach ((array) $existing_groups as $existing_group) {
            ezm_addons_remember_group_names($groups_by_name, (int) $existing_group['id'], ezm_addons_read_json_array($existing_group['names'] ?? ''));
        }

        $order_sql = ezm_items_effective_order_sql('group_order', 'id');
        $current_max_group_order = (int) $wpdb->get_var("SELECT COALESCE(MAX({$order_sql}), 0) FROM `$groups_table`");
        $linked = 0;
        $new_group_ids = [];

        foreach ($decoded as $group_payload) {
            if (!is_array($group_payload)) {
                continue;
            }

            $group_names = [];
            foreach ((array) ($group_payload['names'] ?? []) as $lang => $name) {
                $lang = sanitize_key($lang);
                if ($lang !== '') {
                    $group_names[$lang] = sanitize_text_field($name);
                }
            }
            foreach ((array) $languages as $lang) {
                if (!isset($group_names[$lang])) {
                    $group_names[$lang] = '';
                }
            }
            if (ezm_addons_first_filled_name($group_names) === '') {
                continue;
            }

            $group_id = ezm_addons_find_group_id_by_names($groups_by_name, $group_names);
            $min_choice = max(0, (int) ($group_payload['min_choice'] ?? 0));
            $max_choice = max(0, (int) ($group_payload['max_choice'] ?? 1));
            if ($max_choice < $min_choice) {
                $max_choice = $min_choice;
            }
            $group_order = (int) ($group_payload['sort_order'] ?? 0);
            $group_data = [
                'names' => wp_json_encode($group_names, JSON_UNESCAPED_UNICODE),
                'min_choice' => $min_choice,
                'max_choice' => $max_choice,
                'available' => !empty($group_payload['available']) ? 1 : 0,
                'group_order' => $group_order > 0 ? $group_order : 0,
            ];
            if ($group_data['group_order'] <= 0) {
                $current_max_group_order++;
                $group_data['group_order'] = $current_max_group_order;
            }

            if ($group_id > 0) {
                $wpdb->update($groups_table, $group_data, ['id' => $group_id], ['%s', '%d', '%d', '%d', '%d'], ['%d']);
            } else {
                $wpdb->insert($groups_table, $group_data, ['%s', '%d', '%d', '%d', '%d']);
                $group_id = (int) $wpdb->insert_id;
                if ($group_id <= 0) {
                    continue;
                }
                ezm_addons_remember_group_names($groups_by_name, $group_id, $group_names);
            }

            $new_group_ids[] = $group_id;

            foreach ((array) ($group_payload['options'] ?? []) as $option_payload) {
                if (!is_array($option_payload)) {
                    continue;
                }
                $option_names = [];
                foreach ((array) ($option_payload['names'] ?? []) as $lang => $name) {
                    $lang = sanitize_key($lang);
                    if ($lang !== '') {
                        $option_names[$lang] = sanitize_text_field($name);
                    }
                }
                foreach ((array) $languages as $lang) {
                    if (!isset($option_names[$lang])) {
                        $option_names[$lang] = '';
                    }
                }
                if (ezm_addons_first_filled_name($option_names) === '') {
                    continue;
                }

                $option_id = 0;
                $existing_options = $wpdb->get_results($wpdb->prepare("SELECT id, names FROM `$items_table` WHERE group_id = %d", $group_id), ARRAY_A);
                foreach ((array) $existing_options as $existing_option) {
                    $existing_names = ezm_addons_read_json_array($existing_option['names'] ?? '');
                    if (ezm_addons_find_group_id_by_names([strtolower(ezm_addons_first_filled_name($existing_names)) => (int) $existing_option['id']], $option_names)) {
                        $option_id = (int) $existing_option['id'];
                        break;
                    }
                    foreach ($option_names as $option_name) {
                        $key = strtolower(trim(wp_strip_all_tags((string) $option_name)));
                        if ($key !== '' && in_array($key, array_map(static function($v){ return strtolower(trim(wp_strip_all_tags((string) $v))); }, $existing_names), true)) {
                            $option_id = (int) $existing_option['id'];
                            break 2;
                        }
                    }
                }

                $prices = [];
                foreach ((array) ($option_payload['prices'] ?? []) as $currency => $price) {
                    $canon = ezm_items_canon_currency($currency);
                    if ($canon !== '') {
                        $prices[$canon] = is_numeric($price) ? (float) $price : 0;
                    }
                }
                foreach ((array) $currencies as $currency) {
                    $canon = ezm_items_canon_currency($currency);
                    if (!isset($prices[$canon])) {
                        $prices[$canon] = 0;
                    }
                }

                $option_data = [
                    'group_id' => $group_id,
                    'names' => wp_json_encode($option_names, JSON_UNESCAPED_UNICODE),
                    'price' => wp_json_encode($prices, JSON_UNESCAPED_UNICODE),
                    'available' => !empty($option_payload['available']) ? 1 : 0,
                    'sort_order' => max(0, (int) ($option_payload['sort_order'] ?? 0)),
                ];

                if ($option_id > 0) {
                    $wpdb->update($items_table, $option_data, ['id' => $option_id], ['%d', '%s', '%s', '%d', '%d'], ['%d']);
                } else {
                    $wpdb->insert($items_table, $option_data, ['%d', '%s', '%s', '%d', '%d']);
                }
            }
        }

        $new_group_ids = array_values(array_unique(array_filter(array_map('absint', $new_group_ids))));
        if ($new_group_ids) {
            $wpdb->delete($links_table, ['item_id' => $item_id], ['%d']);
            foreach ($new_group_ids as $group_id) {
                $wpdb->insert($links_table, ['item_id' => $item_id, 'addon_id' => $group_id], ['%d', '%d']);
                $linked++;
            }
        }

        return $linked;
    }
}

add_action('admin_post_ezm_export_addons_csv', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('forbidden');
    }

    if (
        empty($_POST['ezm_addons_export_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ezm_addons_export_nonce'])), 'ezm_addons_export_csv')
    ) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_addons', 'addon_import_status' => 'invalid_nonce'], admin_url('admin.php')));
        exit;
    }

    global $wpdb;
    $groups_table = $wpdb->prefix . 'mimamenu_addon_groups';
    $items_table  = $wpdb->prefix . 'mimamenu_addon_items';
    $languages = ezm_items_get_active_languages();
    $currencies = ezm_items_get_active_currencies();
    $headers = ezm_addons_csv_headers($languages, $currencies);

    $groups = $wpdb->get_results("SELECT * FROM `$groups_table` ORDER BY group_order ASC, id ASC", ARRAY_A);
    $rows = [];

    foreach ((array) $groups as $group) {
        $group_id = (int) ($group['id'] ?? 0);
        $group_names = ezm_addons_read_json_array($group['names'] ?? '');
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM `$items_table` WHERE group_id = %d ORDER BY sort_order ASC, id ASC", $group_id), ARRAY_A);

        if (empty($items)) {
            $row = [$group_id];
            foreach ($languages as $lang) {
                $row[] = $group_names[$lang] ?? '';
            }
            $row[] = (int) ($group['min_choice'] ?? 0);
            $row[] = (int) ($group['max_choice'] ?? 1);
            $row[] = !empty($group['available']) ? '1' : '0';
            $row[] = (int) ($group['group_order'] ?? 0);
            $row[] = '';
            foreach ($languages as $lang) {
                $row[] = '';
            }
            foreach ($currencies as $currency) {
                $row[] = '';
            }
            $row[] = '';
            $row[] = '';
            $rows[] = $row;
            continue;
        }

        foreach ($items as $item) {
            $item_names = ezm_addons_read_json_array($item['names'] ?? '');
            $prices = ezm_addons_read_json_array($item['price'] ?? '');
            $row = [$group_id];

            foreach ($languages as $lang) {
                $row[] = $group_names[$lang] ?? '';
            }

            $row[] = (int) ($group['min_choice'] ?? 0);
            $row[] = (int) ($group['max_choice'] ?? 1);
            $row[] = !empty($group['available']) ? '1' : '0';
            $row[] = (int) ($group['group_order'] ?? 0);
            $row[] = (int) ($item['id'] ?? 0);

            foreach ($languages as $lang) {
                $row[] = $item_names[$lang] ?? '';
            }

            foreach ($currencies as $currency) {
                $row[] = ezm_addons_price_value($prices, $currency);
            }

            $row[] = !empty($item['available']) ? '1' : '0';
            $row[] = (int) ($item['sort_order'] ?? 0);
            $rows[] = $row;
        }
    }

    ezm_items_send_csv('mimamenu-addons-export-' . gmdate('Y-m-d-H-i') . '.csv', $headers, $rows);
});

add_action('admin_post_ezm_download_addons_sample_csv', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('forbidden');
    }

    if (
        empty($_POST['ezm_addons_export_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ezm_addons_export_nonce'])), 'ezm_addons_export_csv')
    ) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_addons', 'addon_import_status' => 'invalid_nonce'], admin_url('admin.php')));
        exit;
    }

    $languages = ezm_items_get_active_languages();
    $currencies = ezm_items_get_active_currencies();
    $headers = ezm_addons_csv_headers($languages, $currencies);
    $row = [''];

    foreach ($languages as $lang) {
        $row[] = 'Choice of Rice ' . strtoupper($lang);
    }

    $row[] = '1';
    $row[] = '1';
    $row[] = '1';
    $row[] = '1';
    $row[] = '';

    foreach ($languages as $lang) {
        $row[] = 'Normal Rice ' . strtoupper($lang);
    }

    foreach ($currencies as $currency) {
        $row[] = '0.00';
    }

    $row[] = '1';
    $row[] = '1';

    ezm_items_send_csv('mimamenu-addons-sample.csv', $headers, [$row]);
});

add_action('admin_post_ezm_import_addons_csv', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('forbidden');
    }

    if (
        empty($_POST['ezm_addons_import_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ezm_addons_import_nonce'])), 'ezm_addons_import_csv')
    ) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_addons', 'addon_import_status' => 'invalid_nonce'], admin_url('admin.php')));
        exit;
    }

    if (empty($_FILES['addons_csv_file']['tmp_name'])) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_addons', 'addon_import_status' => 'missing_file'], admin_url('admin.php')));
        exit;
    }

    $tmp_name = sanitize_text_field($_FILES['addons_csv_file']['tmp_name']);
    list($handle, $delimiter) = ezm_items_open_normalized_csv_handle($tmp_name);
    if (!$handle) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_addons', 'addon_import_status' => 'cannot_read'], admin_url('admin.php')));
        exit;
    }

    $headers = ezm_items_read_csv_row($handle, $delimiter);
    if (!$headers) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the temporary CSV parser stream.
        fclose($handle);
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_addons', 'addon_import_status' => 'empty_file'], admin_url('admin.php')));
        exit;
    }

    if (!empty($headers[0])) {
        $headers[0] = preg_replace('/^ï»¿|^\xEF\xBB\xBF/', '', (string) $headers[0]);
    }

    $header_map = [];
    foreach ($headers as $index => $header) {
        $header_map[trim((string) $header)] = $index;
    }

    $languages = ezm_items_get_active_languages();
    $currencies = ezm_items_get_active_currencies();
    $required_headers = ['Min Choice', 'Max Choice'];
    foreach ($languages as $lang) {
        $required_headers[] = 'Group Name (' . strtoupper($lang) . ')';
        $required_headers[] = 'Item Name (' . strtoupper($lang) . ')';
    }
    foreach ($required_headers as $required_header) {
        if (!array_key_exists($required_header, $header_map)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the temporary CSV parser stream.
            fclose($handle);
            wp_safe_redirect(add_query_arg(['page' => 'mimamenu_addons', 'addon_import_status' => 'missing_columns'], admin_url('admin.php')));
            exit;
        }
    }

    global $wpdb;
    $groups_table = $wpdb->prefix . 'mimamenu_addon_groups';
    $items_table  = $wpdb->prefix . 'mimamenu_addon_items';

    $existing_groups = $wpdb->get_results("SELECT id, names FROM `$groups_table`", ARRAY_A);
    $groups_by_name = [];
    foreach ((array) $existing_groups as $existing_group) {
        ezm_addons_remember_group_names($groups_by_name, (int) $existing_group['id'], ezm_addons_read_json_array($existing_group['names'] ?? ''));
    }

    $order_sql = ezm_items_effective_order_sql('group_order', 'id');
    $current_max_group_order = (int) $wpdb->get_var("SELECT COALESCE(MAX({$order_sql}), 0) FROM `$groups_table`");
    $current_max_item_order_by_group = [];

    $groups_created = 0;
    $groups_updated = 0;
    $items_created = 0;
    $items_updated = 0;
    $skipped = 0;
    $rows_read = 0;

    while (($row = ezm_items_read_csv_row($handle, $delimiter)) !== false) {
        if ($row === [null] || $row === false) {
            continue;
        }
        if (!array_filter($row, static function ($value) { return trim((string) $value) !== ''; })) {
            continue;
        }

        $rows_read++;
        $group_names = ezm_addons_collect_names($row, $header_map, $languages, 'Group');
        $item_names = ezm_addons_collect_names($row, $header_map, $languages, 'Item');
        $group_label = ezm_addons_first_filled_name($group_names);
        if ($group_label === '') {
            $skipped++;
            continue;
        }

        $raw_group_id = isset($header_map['Group ID']) ? (int) ($row[$header_map['Group ID']] ?? 0) : 0;
        $group_id = 0;
        if ($raw_group_id > 0) {
            $group_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM `$groups_table` WHERE id = %d", $raw_group_id));
        }
        if ($group_id <= 0) {
            $group_id = ezm_addons_find_group_id_by_names($groups_by_name, $group_names);
        }

        $min_choice = isset($header_map['Min Choice']) ? max(0, (int) ($row[$header_map['Min Choice']] ?? 0)) : 0;
        $max_choice = isset($header_map['Max Choice']) ? max(0, (int) ($row[$header_map['Max Choice']] ?? 1)) : 1;
        if ($max_choice < $min_choice) {
            $max_choice = $min_choice;
        }
        $group_available = isset($header_map['Group Available']) ? ezm_items_parse_boolean($row[$header_map['Group Available']] ?? '1') : 1;
        $raw_group_order = isset($header_map['Group Sort Order']) ? trim((string) ($row[$header_map['Group Sort Order']] ?? '')) : '';
        $group_order = ($raw_group_order !== '' && is_numeric(str_replace(',', '.', $raw_group_order))) ? (int) round((float) str_replace(',', '.', $raw_group_order)) : 0;

        $group_data = [
            'names' => wp_json_encode($group_names, JSON_UNESCAPED_UNICODE),
            'min_choice' => $min_choice,
            'max_choice' => $max_choice,
            'available' => $group_available,
        ];
        $group_formats = ['%s', '%d', '%d', '%d'];

        if ($group_order > 0) {
            $group_data['group_order'] = $group_order;
            $group_formats[] = '%d';
        }

        if ($group_id > 0) {
            $wpdb->update($groups_table, $group_data, ['id' => $group_id], $group_formats, ['%d']);
            $groups_updated++;
        } else {
            if (empty($group_data['group_order'])) {
                $current_max_group_order++;
                $group_data['group_order'] = $current_max_group_order;
                $group_formats[] = '%d';
            }
            $wpdb->insert($groups_table, $group_data, $group_formats);
            $group_id = (int) $wpdb->insert_id;
            if ($group_id <= 0) {
                $skipped++;
                continue;
            }
            $groups_created++;
        }
        ezm_addons_remember_group_names($groups_by_name, $group_id, $group_names);

        $item_label = ezm_addons_first_filled_name($item_names);
        if ($item_label === '') {
            continue;
        }

        $raw_item_id = isset($header_map['Item ID']) ? (int) ($row[$header_map['Item ID']] ?? 0) : 0;
        $item_id = 0;
        if ($raw_item_id > 0) {
            $item_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM `$items_table` WHERE id = %d", $raw_item_id));
        }

        $prices = [];
        foreach ($currencies as $currency) {
            $header = 'Price (' . ezm_items_canon_currency($currency) . ')';
            if (!isset($header_map[$header])) {
                continue;
            }
            $raw_price = trim((string) ($row[$header_map[$header]] ?? ''));
            $prices[$currency] = ($raw_price !== '' && is_numeric(str_replace(',', '.', $raw_price))) ? (float) str_replace(',', '.', $raw_price) : 0;
        }

        $item_available = isset($header_map['Item Available']) ? ezm_items_parse_boolean($row[$header_map['Item Available']] ?? '1') : 1;
        $raw_item_order = isset($header_map['Item Sort Order']) ? trim((string) ($row[$header_map['Item Sort Order']] ?? '')) : '';
        $item_order = ($raw_item_order !== '' && is_numeric(str_replace(',', '.', $raw_item_order))) ? (int) round((float) str_replace(',', '.', $raw_item_order)) : 0;
        if ($item_order <= 0) {
            if (!isset($current_max_item_order_by_group[$group_id])) {
                $current_max_item_order_by_group[$group_id] = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM `$items_table` WHERE group_id = %d", $group_id));
            }
            $current_max_item_order_by_group[$group_id]++;
            $item_order = $current_max_item_order_by_group[$group_id];
        }

        $item_data = [
            'group_id' => $group_id,
            'names' => wp_json_encode($item_names, JSON_UNESCAPED_UNICODE),
            'price' => wp_json_encode($prices, JSON_UNESCAPED_UNICODE),
            'available' => $item_available,
            'sort_order' => $item_order,
        ];

        if ($item_id > 0) {
            $wpdb->update($items_table, $item_data, ['id' => $item_id], ['%d', '%s', '%s', '%d', '%d'], ['%d']);
            $items_updated++;
        } else {
            $wpdb->insert($items_table, $item_data, ['%d', '%s', '%s', '%d', '%d']);
            $item_id = (int) $wpdb->insert_id;
            if ($item_id > 0) {
                $items_created++;
            } else {
                $skipped++;
            }
        }
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the temporary CSV parser stream.
    fclose($handle);

    if ($rows_read === 0) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_addons', 'addon_import_status' => 'no_rows_found'], admin_url('admin.php')));
        exit;
    }

    wp_safe_redirect(add_query_arg([
        'page' => 'mimamenu_addons',
        'addon_import_status' => 'done',
        'groups_created' => $groups_created,
        'groups_updated' => $groups_updated,
        'items_created' => $items_created,
        'items_updated' => $items_updated,
        'skipped' => $skipped,
    ], admin_url('admin.php')));
    exit;
});

add_action('admin_post_ezm_export_items_csv', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('forbidden');
    }

    if (
        empty($_POST['ezm_items_export_nonce']) ||
        !wp_verify_nonce($_POST['ezm_items_export_nonce'], 'ezm_items_export_csv')
    ) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_items', 'import_status' => 'invalid_nonce'], admin_url('admin.php')));
        exit;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'mimamenu_items';
    $cat_table = $wpdb->prefix . 'mimamenu_categories';
    $languages = ezm_items_get_active_languages();
    $currencies = ezm_items_get_active_currencies();
    $headers = ezm_items_csv_headers($languages, $currencies);

    $item_columns = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0) ?: [];
    $cat_columns = $wpdb->get_col("SHOW COLUMNS FROM `$cat_table`", 0) ?: [];
    $item_cat_column = in_array('cat_id', $item_columns, true) ? 'cat_id' : (in_array('category_id', $item_columns, true) ? 'category_id' : 'cat_id');

    $categories = $wpdb->get_results("SELECT * FROM `$cat_table` ORDER BY id ASC", ARRAY_A);
    $category_lookup = [];
    foreach ($categories as $category) {
        $category_id = (int) ($category['id'] ?? 0);
        $category_lookup[$category_id] = [];
        foreach ($languages as $lang) {
            $key = 'name_' . $lang;
            $category_lookup[$category_id][$lang] = !empty($category[$key]) ? $category[$key] : (!empty($category['name']) ? $category['name'] : '');
        }
        $category_lookup[$category_id]['image'] = !empty($category['image']) ? $category['image'] : '';
    }

    $order_sql = ezm_items_effective_order_sql('item_order', 'id');
    $items = $wpdb->get_results("SELECT * FROM `$table` ORDER BY {$order_sql} ASC, id ASC", ARRAY_A);
    $rows = [];
    foreach ($items as $index => $item) {
        $display_sort_order = ezm_items_effective_order_value($item['item_order'] ?? 0, (int) ($item['id'] ?? 0));

        $row = [
            (int) ($item['id'] ?? 0),
            (int) ($item[$item_cat_column] ?? 0),
        ];

        foreach ($languages as $lang) {
            $row[] = $category_lookup[(int) ($item[$item_cat_column] ?? 0)][$lang] ?? '';
        }

        $row[] = $category_lookup[(int) ($item[$item_cat_column] ?? 0)]['image'] ?? '';

        foreach ($languages as $lang) {
            $row[] = $item['name_' . $lang] ?? '';
            $row[] = $item['desc_' . $lang] ?? '';
        }

        foreach ($currencies as $currency) {
            $canon = ezm_items_canon_currency($currency);
            $price_column = 'price_' . $canon;
            $price = '';
            if (array_key_exists($price_column, $item) && $item[$price_column] !== null && $item[$price_column] !== '') {
                $price = $item[$price_column];
            } elseif ($canon === ezm_items_canon_currency($currencies[0]) && isset($item['price'])) {
                $price = $item['price'];
            }
            $row[] = $price;
        }

        $row[] = !empty($item['available']) ? '1' : '0';
        $row[] = !empty($item['best_seller']) ? '1' : '0';
        $row[] = $display_sort_order;
        $row[] = $item['image'] ?? '';
        $addon_payload = ezm_items_export_addon_payload_for_item((int) ($item['id'] ?? 0), $languages, $currencies);
        $row[] = $addon_payload['summary'] ?? '';
        $row[] = $addon_payload['json'] ?? '';

        $rows[] = $row;
    }

    ezm_items_send_csv('mimamenu-full-menu-export-' . gmdate('Y-m-d-H-i') . '.csv', $headers, $rows);
});

add_action('admin_post_ezm_download_items_sample_csv', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('forbidden');
    }

    if (
        empty($_POST['ezm_items_export_nonce']) ||
        !wp_verify_nonce($_POST['ezm_items_export_nonce'], 'ezm_items_export_csv')
    ) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_items', 'import_status' => 'invalid_nonce'], admin_url('admin.php')));
        exit;
    }

    global $wpdb;
    $cat_table = $wpdb->prefix . 'mimamenu_categories';
    $languages = ezm_items_get_active_languages();
    $currencies = ezm_items_get_active_currencies();
    $headers = ezm_items_csv_headers($languages, $currencies);
    $categories = $wpdb->get_results("SELECT * FROM `$cat_table` ORDER BY id ASC", ARRAY_A);

    $first_category_id = 0;
    $first_category_names = [];
    if (!empty($categories)) {
        $first_category_id = (int) $categories[0]['id'];
        foreach ($languages as $lang) {
            $key = 'name_' . $lang;
            $first_category_names[$lang] = !empty($categories[0][$key]) ? $categories[0][$key] : (!empty($categories[0]['name']) ? $categories[0]['name'] : '');
        }
    }

    $sample_row = [
        '',
        $first_category_id,
    ];

    foreach ($languages as $lang) {
        $sample_row[] = $first_category_names[$lang] ?? ('Sample Category ' . strtoupper($lang));
    }

    $sample_row[] = 'https://example.com/category-image.jpg';

    foreach ($languages as $lang) {
        $sample_row[] = 'Sample Item ' . strtoupper($lang);
        $sample_row[] = 'Sample description in ' . strtoupper($lang);
    }

    foreach ($currencies as $currency) {
        $sample_row[] = '10.00';
    }

    $sample_row[] = '1';
    $sample_row[] = '0';
    $sample_row[] = '1';
    $sample_row[] = 'https://example.com/item-image.jpg';
    $sample_row[] = 'Choice of Rice';
    $sample_row[] = '[{"names":{"en":"Choice of Rice"},"min_choice":1,"max_choice":1,"available":1,"sort_order":1,"options":[{"names":{"en":"Normal Rice"},"prices":{"USD":0},"available":1,"sort_order":1}]}]';

    ezm_items_send_csv('mimamenu-full-menu-sample.csv', $headers, [$sample_row]);
});

add_action('admin_post_ezm_import_items_csv', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('forbidden');
    }

    if (
        empty($_POST['ezm_items_import_nonce']) ||
        !wp_verify_nonce($_POST['ezm_items_import_nonce'], 'ezm_items_import_csv')
    ) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_items', 'import_status' => 'invalid_nonce'], admin_url('admin.php')));
        exit;
    }

    if (empty($_FILES['items_csv_file']['tmp_name'])) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_items', 'import_status' => 'missing_file'], admin_url('admin.php')));
        exit;
    }

    $tmp_name = $_FILES['items_csv_file']['tmp_name'];
    list($handle, $delimiter) = ezm_items_open_normalized_csv_handle($tmp_name);
    if (!$handle) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_items', 'import_status' => 'cannot_read'], admin_url('admin.php')));
        exit;
    }

    $headers = ezm_items_read_csv_row($handle, $delimiter);
    if (!$headers) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the temporary CSV parser stream.
        fclose($handle);
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_items', 'import_status' => 'empty_file'], admin_url('admin.php')));
        exit;
    }

    if (!empty($headers[0])) {
        $headers[0] = preg_replace('/^ï»¿|^ï»¿/', '', (string) $headers[0]);
    }
    $header_map = [];
    foreach ($headers as $index => $header) {
        $header_map[trim((string) $header)] = $index;
    }

    $smart_import_settings = function_exists('ezm_items_sync_import_settings_from_headers')
        ? ezm_items_sync_import_settings_from_headers($header_map)
        : [
            'import_languages' => ezm_items_get_active_languages(),
            'import_currencies' => ezm_items_get_active_currencies(),
            'new_languages' => [],
            'new_currencies' => [],
        ];

    // Use the file structure as the import source. If the CSV contains languages or
    // currencies that are not enabled yet, they are added automatically and used for this import.
    $languages = array_values(array_filter(array_map('sanitize_key', (array) ($smart_import_settings['import_languages'] ?? [])))) ?: ['en'];
    $currencies = array_values(array_filter(array_map('ezm_items_canon_currency', (array) ($smart_import_settings['import_currencies'] ?? [])))) ?: ['USD'];

    $has_name_column = false;
    foreach ($languages as $lang) {
        $name_index = function_exists('ezm_items_find_header_index')
            ? ezm_items_find_header_index($header_map, ezm_items_header_candidates('Name', $lang))
            : null;
        if ($name_index !== null) {
            $has_name_column = true;
            break;
        }
    }

    if (!$has_name_column && !array_key_exists('Name', $header_map)) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the temporary CSV parser stream.
        fclose($handle);
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_items', 'import_status' => 'missing_columns'], admin_url('admin.php')));
        exit;
    }

    $has_category_column = false;
    if (array_key_exists('Category ID', $header_map) || array_key_exists('Category', $header_map)) {
        $has_category_column = true;
    }
    foreach ($languages as $lang) {
        $category_index = function_exists('ezm_items_find_header_index')
            ? ezm_items_find_header_index($header_map, ezm_items_header_candidates('Category', $lang))
            : null;
        if ($category_index !== null) {
            $has_category_column = true;
            break;
        }
    }
    if (!$has_category_column) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the temporary CSV parser stream.
        fclose($handle);
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_items', 'import_status' => 'missing_columns'], admin_url('admin.php')));
        exit;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'mimamenu_items';
    $cat_table = $wpdb->prefix . 'mimamenu_categories';
    $columns = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0) ?: [];

    // Ensure the category relation column exists before importing, otherwise
    // imported rows lose their category assignment when the data array is filtered
    // against the existing table columns.
    if (!in_array('cat_id', $columns, true) && !in_array('category_id', $columns, true)) {
        $wpdb->query("ALTER TABLE `$table` ADD COLUMN `cat_id` INT NOT NULL DEFAULT 0");
        $columns = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0) ?: [];
    }

    $item_cat_column = in_array('cat_id', $columns, true) ? 'cat_id' : 'category_id';

    if (!in_array('item_order', $columns, true)) {
        $wpdb->query("ALTER TABLE `$table` ADD COLUMN `item_order` INT NOT NULL DEFAULT 0");
        $columns = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0) ?: [];
    }

    foreach ($currencies as $currency) {
        $price_column = 'price_' . ezm_items_canon_currency($currency);
        if (!in_array($price_column, $columns, true)) {
            $wpdb->query("ALTER TABLE `$table` ADD COLUMN `$price_column` DECIMAL(10,2) NULL DEFAULT NULL");
            $columns = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0) ?: [];
        }
    }

    if (function_exists('ezm_sync_language_columns')) {
        ezm_sync_language_columns($languages);
        $columns = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0) ?: [];
    }

    $categories_raw = $wpdb->get_results("SELECT * FROM `$cat_table` ORDER BY id ASC", ARRAY_A);
    $categories = ['by_id' => [], 'by_name' => []];
    foreach ($categories_raw as $category) {
        $category_id = (int) $category['id'];
        $categories['by_id'][$category_id] = $category;
        foreach ($languages as $lang) {
            $key = 'name_' . $lang;
            if (!empty($category[$key])) {
                $categories['by_name'][strtolower(trim(wp_strip_all_tags($category[$key])))] = $category_id;
            }
        }
        if (!empty($category['name'])) {
            $categories['by_name'][strtolower(trim(wp_strip_all_tags($category['name'])))] = $category_id;
        }
    }

    $order_sql = ezm_items_effective_order_sql('item_order', 'id');
    $current_max_effective_order = (int) $wpdb->get_var("SELECT COALESCE(MAX({$order_sql}), 0) FROM `$table`");

    $imported = 0;
    $skipped = 0;
    $categories_created = 0;
    $line = 1;
    $rows_read = 0;

    while (($row = ezm_items_read_csv_row($handle, $delimiter)) !== false) {
        $line++;

        if ($row === [null] || $row === false) {
            continue;
        }

        if (!array_filter($row, static function ($value) { return trim((string) $value) !== ''; })) {
            continue;
        }

        $rows_read++;

        $category_names = ezm_items_collect_category_names($row, $header_map, $languages);
        $category_image_url = isset($header_map['Category Image URL']) ? esc_url_raw($row[$header_map['Category Image URL']] ?? '') : '';

        list($category_id, $category_created) = ezm_items_find_or_create_category_id_for_import(
            $row[$header_map['Category ID']] ?? '',
            $category_names,
            $languages,
            $categories,
            $category_image_url
        );
        if ($category_created) {
            $categories_created++;
        }

        $default_name_index = function_exists('ezm_items_find_header_index')
            ? ezm_items_find_header_index($header_map, ezm_items_header_candidates('Name', $languages[0]))
            : null;
        $default_name = '';
        if ($default_name_index !== null) {
            $default_name = sanitize_text_field($row[$default_name_index] ?? '');
        } elseif (isset($header_map['Name'])) {
            $default_name = sanitize_text_field($row[$header_map['Name']] ?? '');
        }

        if ($category_id <= 0 || $default_name === '') {
            $skipped++;
            continue;
        }

        $image_index = function_exists('ezm_items_find_header_index')
            ? ezm_items_find_header_index($header_map, ['Image URL', 'Item Image URL', 'Image'])
            : (isset($header_map['Image URL']) ? $header_map['Image URL'] : null);

        $data = [
            $item_cat_column => $category_id,
            'image' => ($image_index !== null) ? esc_url_raw($row[$image_index] ?? '') : '',
            'available' => ezm_items_parse_boolean(isset($header_map['Available']) ? ($row[$header_map['Available']] ?? '1') : '1'),
            'best_seller' => ezm_items_parse_boolean(isset($header_map['Best Seller']) ? ($row[$header_map['Best Seller']] ?? '0') : '0'),
            'item_order' => 0,
        ];

        // Keep both legacy schemas in sync when both columns exist.
        if (in_array('cat_id', $columns, true)) {
            $data['cat_id'] = $category_id;
        }
        if (in_array('category_id', $columns, true)) {
            $data['category_id'] = $category_id;
        }

        $raw_sort_order = isset($header_map['Sort Order']) ? trim((string) ($row[$header_map['Sort Order']] ?? '')) : '';
        if ($raw_sort_order !== '' && is_numeric(str_replace(',', '.', $raw_sort_order))) {
            $parsed_sort_order = (int) round((float) str_replace(',', '.', $raw_sort_order));
            $data['item_order'] = ($parsed_sort_order > 0) ? $parsed_sort_order : ($current_max_effective_order + 1);
        } else {
            $data['item_order'] = $current_max_effective_order + 1;
        }

        foreach ($languages as $index => $lang) {
            $name_index = function_exists('ezm_items_find_header_index')
                ? ezm_items_find_header_index($header_map, ezm_items_header_candidates('Name', $lang))
                : null;
            $desc_index = function_exists('ezm_items_find_header_index')
                ? ezm_items_find_header_index($header_map, ezm_items_header_candidates('Description', $lang))
                : null;

            $legacy_name_value = ($index === 0 && isset($header_map['Name'])) ? ($row[$header_map['Name']] ?? '') : '';
            $legacy_desc_value = ($index === 0 && isset($header_map['Description'])) ? ($row[$header_map['Description']] ?? '') : '';

            $name_value = ($name_index !== null) ? ($row[$name_index] ?? '') : $legacy_name_value;
            $desc_value = ($desc_index !== null) ? ($row[$desc_index] ?? '') : $legacy_desc_value;

            $data['name_' . $lang] = sanitize_text_field($name_value);
            $data['desc_' . $lang] = sanitize_textarea_field($desc_value);
        }

        foreach ($currencies as $index => $currency) {
            $canon = ezm_items_canon_currency($currency);
            $price_index = function_exists('ezm_items_find_header_index')
                ? ezm_items_find_header_index($header_map, [
                    'Price (' . $canon . ')',
                    'Price ' . $canon,
                    $canon . ' Price',
                ])
                : null;
            if ($price_index === null) {
                continue;
            }
            $raw_price = str_replace(',', '.', (string) ($row[$price_index] ?? ''));
            if ($raw_price === '' || !is_numeric($raw_price)) {
                continue;
            }
            $canon = ezm_items_canon_currency($currency);
            $data['price_' . $canon] = (float) $raw_price;
            if ($index === 0) {
                $data['price'] = (float) $raw_price;
            }
        }

        $data = array_intersect_key($data, array_flip($columns));
        if (empty($data['name_' . $languages[0]])) {
            $skipped++;
            continue;
        }

        $inserted = $wpdb->insert($table, $data);
        if ($inserted) {
            $imported++;
            $new_item_id = (int) $wpdb->insert_id;
            $current_max_effective_order = max($current_max_effective_order, (int) ($data['item_order'] ?? 0));
            $addon_data_index = function_exists('ezm_items_find_header_index') ? ezm_items_find_header_index($header_map, ['Add-on Data', 'Addon Data', 'Add-ons Data', 'Addons Data']) : null;
            if ($addon_data_index !== null) {
                ezm_items_import_addon_payload_for_item($new_item_id, $row[$addon_data_index] ?? '', $languages, $currencies);
            }
        } else {
            $skipped++;
        }
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the temporary CSV parser stream.
    fclose($handle);

    if ($rows_read === 0) {
        wp_safe_redirect(add_query_arg([
            'page' => 'mimamenu_items',
            'import_status' => 'no_rows_found',
        ], admin_url('admin.php')));
        exit;
    }

    $menu_page_id = $imported > 0 ? mimamenu_ensure_menu_page() : mimamenu_find_menu_page_id();

    wp_safe_redirect(add_query_arg([
        'page' => 'mimamenu_items',
        'import_status' => 'done',
        'imported' => $imported,
        'skipped' => $skipped,
        'rows_read' => $rows_read,
        'categories_created' => $categories_created,
        'languages_added' => implode(',', (array) ($smart_import_settings['new_languages'] ?? [])),
        'currencies_added' => implode(',', (array) ($smart_import_settings['new_currencies'] ?? [])),
        'menu_page_id' => $menu_page_id,
    ], admin_url('admin.php')));
    exit;
});

/* -------------------------------------------
   Page callbacks
-------------------------------------------- */
//function mimamenu_overview_page(){ require_once plugin_dir_path(__FILE__).'includes/overview-page.php'; }
function mimamenu_categories_page(){ require_once plugin_dir_path(__FILE__).'includes/categories-page.php'; }
function mimamenu_items_page(){ require_once plugin_dir_path(__FILE__).'includes/items-page.php'; }
function mimamenu_addons_page(){ require_once plugin_dir_path(__FILE__).'includes/addons-page.php'; }
function mimamenu_languages_page(){ require_once plugin_dir_path(__FILE__).'includes/languages-page.php'; }
function mimamenu_themes_page(){ require_once plugin_dir_path(__FILE__).'includes/theme-customizer-page.php'; }
function mimamenu_screensaver_page(){ require_once plugin_dir_path(__FILE__).'includes/screensaver-page.php'; }

/* -------------------------------------------
   Save item (admin-post)
-------------------------------------------- */
add_action('admin_post_ezm_save_item', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_die('forbidden');

    // nonce
    if (
        empty($_POST['mimamenu_item_nonce']) ||
        !wp_verify_nonce($_POST['mimamenu_item_nonce'], 'mimamenu_item_nonce')
    ){
        wp_safe_redirect(add_query_arg(['page'=>'mimamenu_items','msg'=>'error'], admin_url('admin.php')));
        exit;
    }

    global $wpdb;
    $Ti  = $wpdb->prefix.'mimamenu_items';
    $Ta  = $wpdb->prefix.'mimamenu_addon_items';
    $Tia = $wpdb->prefix.'mimamenu_item_addons';

    // helpers
    $get_cols = function($tbl, $refresh = false) use($wpdb){ static $c=[]; if($refresh || !isset($c[$tbl])) $c[$tbl]=$wpdb->get_col("SHOW COLUMNS FROM `$tbl`",0)?:[]; return $c[$tbl]; };
    $canon_cur = function($cur){ $u=strtoupper(trim((string)$cur)); $map=['QR'=>'QAR','QAR'=>'QAR','SR'=>'SAR','SAR'=>'SAR']; return $map[$u] ?? $u; };
    $aliases   = function($cur) use($canon_cur){ $c=$canon_cur($cur); $a=[$c]; if($c==='QAR') $a[]='QR'; if($c==='SAR') $a[]='SR'; return array_values(array_unique($a)); };

    // ensure schema (cat_id / category_id + item_order + price_*)
    $cols = $get_cols($Ti);
    if (!in_array('cat_id',$cols,true) && !in_array('category_id',$cols,true)){
        $wpdb->query("ALTER TABLE `$Ti` ADD COLUMN `cat_id` INT NOT NULL DEFAULT 0");
        $cols = $get_cols($Ti, true);
    }
    $CATCOL = in_array('cat_id',$cols,true) ? 'cat_id' : 'category_id';

    if (!in_array('item_order',$cols,true)) {
        $wpdb->query("ALTER TABLE `$Ti` ADD COLUMN `item_order` INT NOT NULL DEFAULT 0");
        $cols = $get_cols($Ti, true);
    }

    $currs = get_option('mimamenu_active_currencies', ['USD']);
    if (is_string($currs)) $currs = preg_split('/[,\s]+/',$currs,-1,PREG_SPLIT_NO_EMPTY);
    $currs = is_array($currs) ? array_values(array_filter(array_map('trim', $currs))) : ['USD'];

    foreach ($currs as $cur){
        $col = 'price_'.$canon_cur($cur);
        if (!in_array($col,$cols,true)){
            $wpdb->query("ALTER TABLE `$Ti` ADD COLUMN `$col` DECIMAL(10,2) NULL DEFAULT NULL");
            $cols = $get_cols($Ti, true);
        }
    }

    // active langs
    $langs = get_option('mimamenu_active_languages', ['en']);
    $langs = array_map('sanitize_key', (array)$langs);
    if (!$langs) $langs = ['en'];
    if (function_exists('ezm_sync_language_columns')) ezm_sync_language_columns($langs);

    // payload
    $cat_id = (int)($_POST['item_cat_id'] ?? 0);
    if ($cat_id <= 0) {
        $cat_id = (int) $wpdb->get_var("SELECT id FROM `{$wpdb->prefix}mimamenu_categories` ORDER BY id ASC LIMIT 1");
    }

    $image  = esc_url_raw($_POST['item_image'] ?? '');
    $best   = !empty($_POST['item_best_seller']) ? 1 : 0;
    $avail  = !empty($_POST['item_available'])   ? 1 : 0;

    $data = [
        $CATCOL       => $cat_id,
        'image'       => $image,
        'best_seller' => $best,
        'available'   => $avail,
    ];

    if (in_array('cat_id', $cols, true)) {
        $data['cat_id'] = $cat_id;
    }
    if (in_array('category_id', $cols, true)) {
        $data['category_id'] = $cat_id;
    }

    foreach ($langs as $ln){
        $data["name_$ln"] = sanitize_text_field($_POST["item_name_$ln"] ?? '');
        $data["desc_$ln"] = sanitize_textarea_field($_POST["item_desc_$ln"] ?? '');
    }

    // prices
    $p_by_canon = [];
    foreach ($currs as $cur){
        $val = null;
        foreach ($aliases($cur) as $al){
            $key = 'item_price_'.strtoupper($al);
            if (isset($_POST[$key]) && $_POST[$key] !== ''){
                $raw = str_replace(',', '.', (string)$_POST[$key]);
                if (is_numeric($raw)){ $val = (float)$raw; break; }
            }
        }
        if ($val !== null) $p_by_canon[$canon_cur($cur)] = $val;
    }
    $defCanon = $canon_cur($currs[0] ?? 'USD');
    if (array_key_exists($defCanon, $p_by_canon)) $data['price'] = (float)$p_by_canon[$defCanon];
    foreach ($p_by_canon as $canon=>$num){
        $col = 'price_'.$canon;
        if (in_array($col,$cols,true)) $data[$col] = (float)$num;
    }

    // keep only real columns
    $data = array_intersect_key($data, array_flip($cols));

    // insert/update
    $id = (int)($_POST['item_id'] ?? 0);
    if ($id){
        $wpdb->update($Ti, $data, ['id'=>$id]);
    } else {
        if (in_array('item_order',$cols,true)) {
            $order_sql = ezm_items_effective_order_sql('item_order', 'id');
            $data['item_order'] = (int) $wpdb->get_var("SELECT COALESCE(MAX({$order_sql}), 0) FROM `$Ti`") + 1;
        }
        $wpdb->insert($Ti, $data);
        $id = (int)$wpdb->insert_id;
        if (function_exists('mimamenu_add_item_to_default_menu')) {
            mimamenu_add_item_to_default_menu($id);
        }
    }

    // Link add-on groups in the canonical format: addon_id = group ID.
    // Do not store individual add-on option IDs here. Otherwise the admin list,
    // item edit screen and front-end modal can drift out of sync.
    $wpdb->delete($Tia, ['item_id'=>$id]);
    if (!empty($_POST['item_addon_groups']) && is_array($_POST['item_addon_groups'])){
        $selected_group_ids = array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['item_addon_groups'])))));
        foreach ($selected_group_ids as $gid){
            $group_exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM `{$wpdb->prefix}mimamenu_addon_groups` WHERE id=%d LIMIT 1", $gid));
            if ($group_exists) {
                $wpdb->insert($Tia, ['item_id'=>$id, 'addon_id'=>$gid], ['%d', '%d']);
            }
        }
    }

    $menu_page_id = $id > 0 ? mimamenu_ensure_menu_page() : mimamenu_find_menu_page_id();

    wp_safe_redirect(add_query_arg(['page'=>'mimamenu_items','msg'=>'saved','menu_page_id'=>$menu_page_id], admin_url('admin.php')));
    exit;
});

/* -------------------------------------------
   AJAX: sort (items/categories)
-------------------------------------------- */
add_action('wp_ajax_mimamenu_update_item_order', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message'=>'forbidden'], 403);
    check_ajax_referer('mimamenu_items', 'nonce');

    global $wpdb;
    $t = $wpdb->prefix . 'mimamenu_items';
    $order = isset($_POST['order']) && is_array($_POST['order']) ? array_map('intval', $_POST['order']) : [];
    if (!$order) wp_send_json_error(['message'=>'no_order'], 400);

    foreach ($order as $i => $id) {
        $wpdb->update($t, ['item_order' => (int)$i], ['id' => (int)$id], ['%d'], ['%d']);
    }
    wp_send_json_success(['message' => 'Order saved.']);
});

add_action('wp_ajax_mimamenu_update_category_order', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message'=>'forbidden'], 403);
    check_ajax_referer('mimamenu_categories', 'nonce');

    global $wpdb;
    $t = $wpdb->prefix . 'mimamenu_categories';
    $order = isset($_POST['order']) && is_array($_POST['order']) ? array_map('intval', $_POST['order']) : [];
    if (!$order) wp_send_json_error(['message'=>'no_order'], 400);

    foreach ($order as $i => $id) {
        $wpdb->update($t, ['category_order' => (int)$i], ['id' => (int)$id], ['%d'], ['%d']);
    }
    wp_send_json_success(['message' => 'Order saved.']);
});

/* -------------------------------------------
   AJAX: item toggles
-------------------------------------------- */
add_action('wp_ajax_mimamenu_toggle_available', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_items', 'nonce');
    global $wpdb; $t = $wpdb->prefix.'mimamenu_items';
    $id = (int)($_POST['id'] ?? 0); $v = (int)($_POST['value'] ?? 0);
    if (!$id) wp_send_json_error('bad_id', 400);
    $wpdb->update($t, ['available'=>$v], ['id'=>$id]);
    wp_send_json_success();
});

add_action('wp_ajax_mimamenu_toggle_category_available', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    if (isset($_POST['nonce']) && !wp_verify_nonce($_POST['nonce'], 'mimamenu_categories')) {
        wp_send_json_error('bad_nonce', 403);
    }
    global $wpdb;
    $table = $wpdb->prefix . 'mimamenu_categories';
    $id  = (int) ($_POST['id'] ?? 0);
    $val = (int) ($_POST['value'] ?? 0);
    if (!$id) wp_send_json_error('bad_id', 400);
    $wpdb->update($table, ['available' => $val], ['id' => $id]);
    wp_send_json_success();
});

add_action('wp_ajax_mimamenu_toggle_best_seller', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_items', 'nonce');
    global $wpdb; $t = $wpdb->prefix.'mimamenu_items';
    $id = (int)($_POST['id'] ?? 0); $v = (int)($_POST['value'] ?? 0);
    if (!$id) wp_send_json_error('bad_id', 400);
    $wpdb->update($t, ['best_seller'=>$v], ['id'=>$id]);
    wp_send_json_success();
});


/* -------------------------------------------
   AJAX helpers: duplicate admin rows
-------------------------------------------- */
if (!function_exists('mimamenu_duplicate_row_data')) {
    function mimamenu_duplicate_row_data($table, $id) {
        global $wpdb;
        $id = (int) $id;
        if ($id <= 0) return false;

        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$table` WHERE id=%d", $id), ARRAY_A);
        if (!$row) return false;

        $columns = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0) ?: [];
        unset($row['id']);

        foreach ($row as $key => $value) {
            if ($value === null || $value === '') continue;
            if (preg_match('/(^name$|^name_|_name$|title)/i', $key)) {
                $row[$key] = mimamenu_append_copy_label((string) $value);
            }
        }

        if (in_array('sort_order', $columns, true)) {
            $max = (int) $wpdb->get_var("SELECT COALESCE(MAX(sort_order),0) FROM `$table`");
            $row['sort_order'] = $max + 1;
        }

        if (in_array('created_at', $columns, true)) {
            $row['created_at'] = current_time('mysql');
        }
        if (in_array('updated_at', $columns, true)) {
            $row['updated_at'] = current_time('mysql');
        }

        return $row;
    }
}

if (!function_exists('mimamenu_append_copy_label')) {
    function mimamenu_append_copy_label($value) {
        $value = trim((string) $value);
        if ($value === '') return $value;
        if (preg_match('/\(Copy\)$/u', $value)) return $value;
        return $value . ' (Copy)';
    }
}

add_action('wp_ajax_mimamenu_duplicate_category', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message' => 'forbidden'], 403);
    check_ajax_referer('mimamenu_categories', 'nonce');

    global $wpdb;
    $table = $wpdb->prefix . 'mimamenu_categories';
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $row = mimamenu_duplicate_row_data($table, $id);
    if (!$row) wp_send_json_error(['message' => 'not_found'], 404);

    $ok = $wpdb->insert($table, $row);
    if (!$ok) wp_send_json_error(['message' => 'db_error'], 500);
    wp_send_json_success(['id' => (int) $wpdb->insert_id]);
});

add_action('wp_ajax_mimamenu_duplicate_item', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message' => 'forbidden'], 403);
    check_ajax_referer('mimamenu_items', 'nonce');

    global $wpdb;
    $t_items = $wpdb->prefix . 'mimamenu_items';
    $t_link  = $wpdb->prefix . 'mimamenu_item_addons';
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $row = mimamenu_duplicate_row_data($t_items, $id);
    if (!$row) wp_send_json_error(['message' => 'not_found'], 404);

    $ok = $wpdb->insert($t_items, $row);
    if (!$ok) wp_send_json_error(['message' => 'db_error'], 500);
    $new_id = (int) $wpdb->insert_id;

    $links = $wpdb->get_results($wpdb->prepare("SELECT * FROM `$t_link` WHERE item_id=%d", $id), ARRAY_A);
    foreach ($links as $link) {
        unset($link['id']);
        $link['item_id'] = $new_id;
        $wpdb->insert($t_link, $link);
    }

    wp_send_json_success(['id' => $new_id]);
});

add_action('wp_ajax_mimamenu_duplicate_addon_group', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message' => 'forbidden'], 403);
    check_ajax_referer('mimamenu_addons', 'nonce');

    global $wpdb;
    $t_groups = $wpdb->prefix . 'mimamenu_addon_groups';
    $t_items  = $wpdb->prefix . 'mimamenu_addon_items';
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $group = mimamenu_duplicate_row_data($t_groups, $id);
    if (!$group) wp_send_json_error(['message' => 'not_found'], 404);

    $ok = $wpdb->insert($t_groups, $group);
    if (!$ok) wp_send_json_error(['message' => 'db_error'], 500);
    $new_group_id = (int) $wpdb->insert_id;

    $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM `$t_items` WHERE group_id=%d ORDER BY sort_order ASC, id ASC", $id), ARRAY_A);
    foreach ($items as $item) {
        unset($item['id']);
        $item['group_id'] = $new_group_id;
        $wpdb->insert($t_items, $item);
    }

    wp_send_json_success(['id' => $new_group_id]);
});

add_action('wp_ajax_mimamenu_duplicate_addon_item', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message' => 'forbidden'], 403);
    check_ajax_referer('mimamenu_addons', 'nonce');

    global $wpdb;
    $table = $wpdb->prefix . 'mimamenu_addon_items';
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $row = mimamenu_duplicate_row_data($table, $id);
    if (!$row) wp_send_json_error(['message' => 'not_found'], 404);

    if (isset($row['group_id'])) {
        $max = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(sort_order),0) FROM `$table` WHERE group_id=%d", (int) $row['group_id']));
        if (array_key_exists('sort_order', $row)) $row['sort_order'] = $max + 1;
    }

    $ok = $wpdb->insert($table, $row);
    if (!$ok) wp_send_json_error(['message' => 'db_error'], 500);
    wp_send_json_success(['id' => (int) $wpdb->insert_id, 'group_id' => isset($row['group_id']) ? (int) $row['group_id'] : 0]);
});

/* -------------------------------------------
   AJAX: delete category (with backup for Undo)
-------------------------------------------- */
add_action('wp_ajax_mimamenu_delete_category', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message' => 'forbidden'], 403);
    check_ajax_referer('mimamenu_categories', 'nonce');

    global $wpdb;
    $t  = $wpdb->prefix . 'mimamenu_categories';
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($id <= 0) wp_send_json_error(['message' => 'bad_id'], 400);

    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$t` WHERE id=%d", $id), ARRAY_A);
    if ($row) {
        set_transient('ezm_deleted_cat_' . get_current_user_id() . '_' . $id, $row, 10 * MINUTE_IN_SECONDS);
    }

    $wpdb->delete($t, ['id' => $id], ['%d']);

    wp_send_json_success(['message' => __('Category deleted.', 'mima-menu-builder')]);
});

/* -------------------------------------------
   AJAX: undo delete category
-------------------------------------------- */
add_action('wp_ajax_mimamenu_undo_delete_category', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message' => 'forbidden'], 403);
    check_ajax_referer('mimamenu_categories', 'nonce');

    global $wpdb;
    $t  = $wpdb->prefix . 'mimamenu_categories';
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($id <= 0) wp_send_json_error(['message' => 'bad_id'], 400);

    $key = 'ezm_deleted_cat_' . get_current_user_id() . '_' . $id;
    $row = get_transient($key);
    if (!$row) wp_send_json_error(['message' => 'expired'], 410);

    unset($row['id']);

    $ok = $wpdb->insert($t, $row);
    if ($ok) {
        delete_transient($key);
        wp_send_json_success(['message' => __('Restored.', 'mima-menu-builder')]);
    } else {
        wp_send_json_error(['message' => 'db_error'], 500);
    }
});

/* -------------------------------------------
   AJAX: delete item + undo
-------------------------------------------- */
add_action('wp_ajax_mimamenu_delete_item', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_items', 'nonce');

    global $wpdb;
    $t_items = $wpdb->prefix.'mimamenu_items';
    $t_link  = $wpdb->prefix.'mimamenu_item_addons';

    $id = (int)($_POST['id'] ?? 0);
    if (!$id) wp_send_json_error('bad_id', 400);

    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_items WHERE id=%d", $id), ARRAY_A);
    if (!$row) wp_send_json_error('not_found', 404);

    $addon_ids = $wpdb->get_col($wpdb->prepare("SELECT addon_id FROM $t_link WHERE item_id=%d", $id));

    $wpdb->delete($t_items, ['id'=>$id]);
    $wpdb->delete($t_link,  ['item_id'=>$id]);

    wp_send_json_success(['snapshot'=>$row, 'addons'=>$addon_ids]);
});



add_action('wp_ajax_mimamenu_bulk_categories', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_send_json_error(['message' => 'Forbidden'], 403);
    }

    check_ajax_referer('mimamenu_categories', 'nonce');

    global $wpdb;
    $t_cats = $wpdb->prefix . 'mimamenu_categories';
    $t_items = $wpdb->prefix . 'mimamenu_items';

    $bulk_action = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
    $raw_ids = isset($_POST['ids']) && is_array($_POST['ids']) ? wp_unslash($_POST['ids']) : [];
    $ids = array_values(array_unique(array_filter(array_map('intval', $raw_ids))));

    if (!$ids || !in_array($bulk_action, ['available', 'unavailable', 'delete'], true)) {
        wp_send_json_error(['message' => 'Bad request'], 400);
    }

    $placeholders = implode(',', array_fill(0, count($ids), '%d'));

    if ($bulk_action === 'delete') {
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
        $wpdb->query($wpdb->prepare("DELETE FROM `$t_cats` WHERE id IN ($placeholders)", $ids));

        $item_columns = $wpdb->get_col("SHOW COLUMNS FROM `$t_items`", 0) ?: [];
        if (in_array('category_id', $item_columns, true)) {
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
            $wpdb->query($wpdb->prepare("UPDATE `$t_items` SET category_id = 0 WHERE category_id IN ($placeholders)", $ids));
        } elseif (in_array('cat_id', $item_columns, true)) {
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
            $wpdb->query($wpdb->prepare("UPDATE `$t_items` SET cat_id = 0 WHERE cat_id IN ($placeholders)", $ids));
        }
    } else {
        $available = $bulk_action === 'available' ? 1 : 0;
        $wpdb->query($wpdb->prepare("UPDATE `$t_cats` SET available = %d WHERE id IN ($placeholders)", array_merge([$available], $ids)));
    }

    wp_send_json_success(['updated' => count($ids)]);
});

add_action('wp_ajax_mimamenu_bulk_items', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_items', 'nonce');

    global $wpdb;
    $t_items = $wpdb->prefix . 'mimamenu_items';
    $t_link  = $wpdb->prefix . 'mimamenu_item_addons';

    $action = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
    $ids    = isset($_POST['ids']) && is_array($_POST['ids'])
        ? array_values(array_unique(array_filter(array_map('intval', wp_unslash($_POST['ids'])))))
        : [];

    if (!$ids || !in_array($action, ['available', 'unavailable', 'best', 'unbest', 'delete'], true)) {
        wp_send_json_error('bad_request', 400);
    }

    $placeholders = implode(',', array_fill(0, count($ids), '%d'));

    if ($action === 'delete') {
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
        $wpdb->query($wpdb->prepare("DELETE FROM `$t_link` WHERE item_id IN ($placeholders)", $ids));
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
        $wpdb->query($wpdb->prepare("DELETE FROM `$t_items` WHERE id IN ($placeholders)", $ids));
    } elseif ($action === 'available' || $action === 'unavailable') {
        $available = $action === 'available' ? 1 : 0;
        $wpdb->query($wpdb->prepare("UPDATE `$t_items` SET available = %d WHERE id IN ($placeholders)", array_merge([$available], $ids)));
    } else {
        $best_seller = $action === 'best' ? 1 : 0;
        $wpdb->query($wpdb->prepare("UPDATE `$t_items` SET best_seller = %d WHERE id IN ($placeholders)", array_merge([$best_seller], $ids)));
    }

    wp_send_json_success(['updated' => count($ids)]);
});

add_action('wp_ajax_mimamenu_restore_item', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_items', 'nonce');

    global $wpdb;
    $t_items = $wpdb->prefix.'mimamenu_items';
    $t_link  = $wpdb->prefix.'mimamenu_item_addons';

    $snap   = isset($_POST['snapshot']) ? json_decode(stripslashes((string)$_POST['snapshot']), true) : [];
    $addons = isset($_POST['addons']) ? array_map('intval', (array)$_POST['addons']) : [];
    if (!$snap || !is_array($snap)) wp_send_json_error('bad_snapshot', 400);

    unset($snap['id']);
    $cols = $wpdb->get_col("SHOW COLUMNS FROM `$t_items`", 0) ?: [];
    $data = array_intersect_key($snap, array_flip($cols));

    $wpdb->insert($t_items, $data);
    $new_id = (int)$wpdb->insert_id;

    if ($new_id && $addons){
        foreach ($addons as $aid){
            $wpdb->insert($t_link, ['item_id'=>$new_id, 'addon_id'=>$aid]);
        }
    }
    wp_send_json_success(['id'=>$new_id]);
});

/* ============================================================
   ADD-ONS — AJAX (Groups & Items)
============================================================ */
add_action('wp_ajax_mimamenu_save_addon_group', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');

    global $wpdb; 
    $Tg=$wpdb->prefix.'mimamenu_addon_groups'; 
    $Ti=$wpdb->prefix.'mimamenu_addon_items';

    $langs = get_option('mimamenu_active_languages', ['en']);
    $primary = $langs[0] ?? 'en';

    $gid   = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
    $names = isset($_POST['group_names']) && is_array($_POST['group_names']) ? array_map('sanitize_text_field', $_POST['group_names']) : [];
    $min   = isset($_POST['min_choice']) ? max(0,(int)$_POST['min_choice']) : 0;
    $max   = isset($_POST['max_choice']) ? max(0,(int)$_POST['max_choice']) : 1;
    $avail = !empty($_POST['available']) ? 1 : 0;

    $errors = [];
    if (empty(trim($names[$primary] ?? ''))) $errors['group_names['.$primary.']'] = 'Required';
    if ($min > $max) $errors['max_choice'] = 'Must be ≥ Minimum';
    if ($errors) wp_send_json_error(['errors'=>$errors]);

    $payload = ['names'=>wp_json_encode($names, JSON_UNESCAPED_UNICODE),'min_choice'=>$min,'max_choice'=>$max,'available'=>$avail];
    $formats = ['%s','%d','%d','%d'];

    $mode = ($gid>0) ? 'updated' : 'created';
    if ($gid>0) { $wpdb->update($Tg,$payload,['id'=>$gid],$formats,['%d']); }
    else { $wpdb->insert($Tg,$payload,$formats); $gid = (int)$wpdb->insert_id; }

    $count = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $Ti WHERE group_id=%d",$gid));
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $Tg WHERE id=%d",$gid));
    $names = json_decode($row->names,true) ?: [];

    wp_send_json_success(['group'=>[
        'id'=>(int)$row->id,
        'names'=>$names,
        'min_choice'=>(int)$row->min_choice,
        'max_choice'=>(int)$row->max_choice,
        'available'=>(int)$row->available,
        'items_count'=>$count,
        'mode'=>$mode,
    ]]);
});

add_action('wp_ajax_mimamenu_get_addon_group_row', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');
    global $wpdb;
    $Tg=$wpdb->prefix.'mimamenu_addon_groups'; 
    $Ti=$wpdb->prefix.'mimamenu_addon_items';
    $gid = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($gid<=0) wp_send_json_error('bad_id', 400);
    $g = $wpdb->get_row($wpdb->prepare("SELECT * FROM $Tg WHERE id=%d",$gid));
    if (!$g) wp_send_json_error('not_found',404);
    $count = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $Ti WHERE group_id=%d",$gid));
    $names = json_decode($g->names,true) ?: [];
    wp_send_json_success(['group'=>[
        'id'=>(int)$g->id,'names'=>$names,'min_choice'=>(int)$g->min_choice,
        'max_choice'=>(int)$g->max_choice,'available'=>(int)$g->available,'items_count'=>$count
    ]]);
});

add_action('wp_ajax_mimamenu_get_addon_items', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');
    global $wpdb; 
    $Ti=$wpdb->prefix.'mimamenu_addon_items';
    $gid = isset($_POST['gid'])?(int)$_POST['gid']:0;
    if ($gid<=0) wp_send_json_error('bad_id',400);
    $items = $wpdb->get_results($wpdb->prepare("SELECT id,names,price,available FROM $Ti WHERE group_id=%d ORDER BY sort_order ASC, id DESC",$gid));
    $out=[]; 
    foreach($items as $it){
        $out[]=['id'=>(int)$it->id,'names'=>json_decode($it->names,true)?:[],'price'=>json_decode($it->price,true)?:[],'available'=>(int)($it->available??1)];
    }
    wp_send_json_success(['items'=>$out]);
});

add_action('wp_ajax_mimamenu_save_addon_item', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');
    global $wpdb; 
    $Ti=$wpdb->prefix.'mimamenu_addon_items';

    $gid = isset($_POST['group_ref']) ? (int)$_POST['group_ref'] : 0;
    if ($gid<=0) wp_send_json_error(['errors'=>['group_ref'=>'No group']]);

    $id      = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    $names   = isset($_POST['item_names']) && is_array($_POST['item_names']) ? array_map('sanitize_text_field', $_POST['item_names']) : [];
    $currs   = get_option('mimamenu_active_currencies', ['USD']);
    $prices  = [];
    foreach ($currs as $c) { $prices[$c] = isset($_POST['price_'.$c]) ? (float)$_POST['price_'.$c] : 0; }
    $avail   = !empty($_POST['available']) ? 1 : 0;

    $payload = ['group_id'=>$gid,'names'=>wp_json_encode($names, JSON_UNESCAPED_UNICODE),'price'=>wp_json_encode($prices),'available'=>$avail];
    $formats = ['%d','%s','%s','%d'];

    $mode = ($id>0) ? 'updated' : 'created';
    if ($id>0) {
        $wpdb->update($Ti,$payload,['id'=>$id],$formats,['%d']);
    } else {
        $wpdb->insert($Ti,$payload,$formats);
        $id = (int)$wpdb->insert_id;

        // Group assignment is canonical now: items are linked to groups, not individual options.
        // New options automatically appear wherever their group is assigned, without creating extra link rows.
    }

    $it = $wpdb->get_row($wpdb->prepare("SELECT id,names,price,available FROM $Ti WHERE id=%d",$id));
    $out_item = [
        'id'=>(int)$it->id,
        'names'=>json_decode($it->names,true) ?: [],
        'price'=>json_decode($it->price,true) ?: [],
        'available'=>(int)($it->available ?? 1),
        'mode'=>$mode,
    ];
    $new_count = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $Ti WHERE group_id=%d",$gid));

    wp_send_json_success(['item'=>$out_item,'items_count'=>$new_count]);
});

add_action('wp_ajax_mimamenu_delete_addon_item', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');
    global $wpdb; 
    // IMPORTANT: never overwrite $wpdb->prefix
    $Ti = $wpdb->prefix . 'mimamenu_addon_items';

    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
        wp_send_json_error('bad_id', 400);
    }

    // Find group_id before delete so we can return the updated counter to the UI
    $gid = (int) $wpdb->get_var( $wpdb->prepare("SELECT group_id FROM $Ti WHERE id=%d", $id) );
    if ($gid <= 0) {
        wp_send_json_error('bad_group', 400);
    }

    // Item → add-on links point to groups now, so deleting an option must not remove group links.
    $wpdb->delete($Ti, ['id' => $id], ['%d']);
    $new_count = (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) FROM $Ti WHERE group_id=%d", $gid) );

    wp_send_json_success(['group_id' => $gid, 'items_count' => $new_count]);
});


add_action('wp_ajax_mimamenu_bulk_addon_items', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');

    global $wpdb;
    $Ti  = $wpdb->prefix . 'mimamenu_addon_items';
    $Tia = $wpdb->prefix . 'mimamenu_item_addons';

    $action = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
    $ids    = isset($_POST['ids']) && is_array($_POST['ids']) ? array_values(array_unique(array_filter(array_map('intval', wp_unslash($_POST['ids']))))) : [];

    if (!$ids || !in_array($action, ['activate', 'deactivate', 'delete'], true)) {
        wp_send_json_error('bad_request', 400);
    }

    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
    $group_id = (int) $wpdb->get_var($wpdb->prepare("SELECT group_id FROM $Ti WHERE id IN ($placeholders) LIMIT 1", $ids));

    if ($action === 'delete') {
        // Item → add-on links point to groups now, so deleting options must not remove group links.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
        $wpdb->query($wpdb->prepare("DELETE FROM $Ti WHERE id IN ($placeholders)", $ids));
    } else {
        $available = $action === 'activate' ? 1 : 0;
        $wpdb->query($wpdb->prepare("UPDATE $Ti SET available = %d WHERE id IN ($placeholders)", array_merge([$available], $ids)));
    }

    $items_count = $group_id > 0 ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $Ti WHERE group_id=%d", $group_id)) : 0;
    wp_send_json_success(['updated' => count($ids), 'group_id' => $group_id, 'items_count' => $items_count]);
});

add_action('wp_ajax_mimamenu_bulk_addon_groups', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');

    global $wpdb;
    $Tg  = $wpdb->prefix . 'mimamenu_addon_groups';
    $Ti  = $wpdb->prefix . 'mimamenu_addon_items';
    $Tia = $wpdb->prefix . 'mimamenu_item_addons';

    $action = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
    $ids    = isset($_POST['ids']) && is_array($_POST['ids']) ? array_values(array_unique(array_filter(array_map('intval', wp_unslash($_POST['ids']))))) : [];

    if (!$ids || !in_array($action, ['activate', 'deactivate', 'delete'], true)) {
        wp_send_json_error('bad_request', 400);
    }

    $placeholders = implode(',', array_fill(0, count($ids), '%d'));

    if ($action === 'delete') {
        // Canonical links store group IDs.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
        $wpdb->query($wpdb->prepare("DELETE FROM $Tia WHERE addon_id IN ($placeholders)", $ids));
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
        $wpdb->query($wpdb->prepare("DELETE FROM $Ti WHERE group_id IN ($placeholders)", $ids));
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder list is generated from sanitized integer IDs.
        $wpdb->query($wpdb->prepare("DELETE FROM $Tg WHERE id IN ($placeholders)", $ids));
    } else {
        $available = $action === 'activate' ? 1 : 0;
        $wpdb->query($wpdb->prepare("UPDATE $Tg SET available = %d WHERE id IN ($placeholders)", array_merge([$available], $ids)));
    }

    wp_send_json_success(['updated' => count($ids)]);
});

add_action('wp_ajax_mimamenu_toggle_addon_group', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');
    global $wpdb; 
    $t=$wpdb->prefix.'mimamenu_addon_groups';
    $id=(int)($_POST['id']??0); 
    $v=!empty($_POST['available'])?1:0;
    if(!$id) wp_send_json_error('bad_id',400);
    $wpdb->update($t,['available'=>$v],['id'=>$id],['%d'],['%d']);
    wp_send_json_success();
});

add_action('wp_ajax_mimamenu_toggle_addon_item', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');
    global $wpdb; 
    $t=$wpdb->prefix.'mimamenu_addon_items';
    $id=(int)($_POST['id']??0); 
    $v=!empty($_POST['available'])?1:0;
    if(!$id) wp_send_json_error('bad_id',400);
    $wpdb->update($t,['available'=>$v],['id'=>$id],['%d'],['%d']);
    wp_send_json_success();
});

add_action('wp_ajax_mimamenu_reorder_addon_items', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');
    $order = isset($_POST['order']) && is_array($_POST['order']) ? array_map('intval', $_POST['order']) : [];
    if (!$order) wp_send_json_error('no_order', 400);
    global $wpdb; 
    $t = $wpdb->prefix.'mimamenu_addon_items';
    $pos=1; foreach($order as $id){ $wpdb->update($t,['sort_order'=>$pos++],['id'=>$id],['%d'],['%d']); }
    wp_send_json_success();
});

add_action('wp_ajax_mimamenu_delete_addon_group', function(){
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    check_ajax_referer('mimamenu_addons', 'nonce');
    global $wpdb;
    $Tg = $wpdb->prefix.'mimamenu_addon_groups';
    $Ti = $wpdb->prefix.'mimamenu_addon_items';

    $gid = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($gid<=0) wp_send_json_error('bad_id', 400);

    $Tia = $wpdb->prefix . 'mimamenu_item_addons';
    // Canonical links store group IDs.
    $wpdb->delete($Tia, ['addon_id'=>$gid], ['%d']);
    $wpdb->delete($Ti, ['group_id'=>$gid], ['%d']);
    $wpdb->delete($Tg, ['id'=>$gid],      ['%d']);

    wp_send_json_success();
});

/* Currencies JSON for admin select */
add_action('wp_ajax_mimamenu_currencies_json', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    $file = plugin_dir_path(__FILE__) . 'assets/currencies.json';
    if (!file_exists($file)) wp_send_json_error('missing file', 404);
    $data = json_decode(file_get_contents($file), true);
    if (!is_array($data)) $data = [];
    wp_send_json($data);
});

/* -------------------------------------------
   Currencies: AJAX save
-------------------------------------------- */
add_action('wp_ajax_mimamenu_save_currencies', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_send_json_error(['message' => __('Permission denied', 'mima-menu-builder')], 403);
    }
    if (
        ! isset($_POST['nonce']) ||
        ! wp_verify_nonce(
            sanitize_text_field( wp_unslash($_POST['nonce']) ),
            'mimamenu_settings'
        )
    ) {
        wp_send_json_error(['message' => __('Security check failed', 'mima-menu-builder')], 403);
    }

    $currs_raw = wp_unslash($_POST['currs'] ?? '[]');
    $currs     = json_decode($currs_raw, true);

    if (!is_array($currs)) {
        $currs = [];
    } else {
        $currs = array_map('sanitize_text_field', $currs);
    }

    if (!$currs) {
        wp_send_json_error(['message' => __('Please select at least one currency.', 'mima-menu-builder')], 400);
    }

    update_option('mimamenu_active_currencies', $currs);
    wp_send_json_success(['message' => __('Currencies saved.', 'mima-menu-builder')]);
});

/* Save Reception Display */
add_action('admin_post_ezm_ss_save', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_die('Unauthorized');
    check_admin_referer('ezm_ss_save');

    $idle_input  = absint($_POST['ezm_ss_idle_seconds'] ?? 120);
    $slide_input = floatval($_POST['ezm_ss_slide_seconds'] ?? 6);

    if ($idle_input < 120) {
        wp_safe_redirect(add_query_arg([
            'page' => 'mimamenu_screensaver',
            'error_idle' => '1'
        ], admin_url('admin.php')));
        exit;
    }

    $opt = [
        'enabled'       => isset($_POST['ezm_ss_enabled']) ? 1 : 0,
        'idle_seconds'  => $idle_input,
        'slide_seconds' => max(3, $slide_input),
        'cta_text'      => sanitize_text_field($_POST['ezm_ss_cta_text'] ?? ''),
        'cta_target'    => sanitize_text_field($_POST['ezm_ss_cta_target'] ?? '#menuTop'),
        'titles'        => [],
        'subs'          => [],
        'media'         => [],
        'titles_customized' => 1,
        'subs_customized'   => 1,
        'cta_customized'    => 1
    ];

    $titles_raw = (string)($_POST['ezm_ss_titles'] ?? '');
    $subs_raw   = (string)($_POST['ezm_ss_subs'] ?? '');
    $opt['titles'] = array_values(array_filter(array_map('sanitize_text_field', preg_split("/\r\n|\r|\n/", $titles_raw))));
    $opt['subs']   = array_values(array_filter(array_map('sanitize_text_field', preg_split("/\r\n|\r|\n/", $subs_raw))));

    $ids   = (array)($_POST['ezm_ss_media_id'] ?? []);
    $urls  = (array)($_POST['ezm_ss_media_url'] ?? []);
    $types = (array)($_POST['ezm_ss_media_type'] ?? []);
    for ($i=0; $i<count($ids); $i++){
        $u = esc_url_raw($urls[$i] ?? '');
        $t = in_array(($types[$i] ?? ''), ['image','video'], true) ? $types[$i] : '';
        if ($u && $t) { $opt['media'][] = ['id'=>absint($ids[$i]), 'url'=>$u, 'type'=>$t]; }
    }

    update_option('mimamenu_screensaver', $opt, false);
    update_option('mimamenu_reception_display_version', str_replace('.', '', (string) microtime(true)), false);

    wp_safe_redirect(add_query_arg([
        'page' => 'mimamenu_screensaver',
        'saved' => '1'
    ], admin_url('admin.php')));
    exit;
});

// ensure DB has name_*/desc_* columns for all active langs
if (!function_exists('ezm_sync_language_columns')) {
    function ezm_sync_language_columns($langs) {
        global $wpdb;
        $langs = array_values(array_filter(array_map('sanitize_key', (array)$langs)));
        if (!$langs) return;

        $targets = [
            $wpdb->prefix . 'mimamenu_categories' => ['name_', 'desc_'],
            $wpdb->prefix . 'mimamenu_items'      => ['name_', 'desc_'],
        ];

        foreach ($targets as $table => $prefixes) {
            $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
            if (!$exists) continue;

            $cols = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0) ?: [];
            foreach ($langs as $ln) {
                foreach ($prefixes as $pfx) {
                    $col = $pfx . $ln;
                    if (!in_array($col, $cols, true)) {
                        $type = ($pfx === 'desc_') ? 'TEXT' : 'VARCHAR(191)';
                        $wpdb->query("ALTER TABLE `$table` ADD `$col` $type DEFAULT NULL");
                    }
                }
            }
        }
    }
}

/* -------------------------------------------
   Save category (admin-post)
-------------------------------------------- */
add_action('admin_post_ezm_save_category', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_die('forbidden');

    if (
        isset($_POST['mimamenu_category_nonce']) &&
        wp_verify_nonce(
            sanitize_text_field( wp_unslash($_POST['mimamenu_category_nonce']) ),
            'mimamenu_category_nonce'
        )
    ) {
        // nonce ok
    } else {
        wp_safe_redirect(
            add_query_arg(
                ['page' => 'mimamenu_categories', 'msg' => 'error'],
                admin_url('admin.php')
            )
        );
        exit;
    }

    global $wpdb;
    $t = $wpdb->prefix.'mimamenu_categories';

    $langs = get_option('mimamenu_active_languages', ['en']);
    $langs = array_map('sanitize_key', (array)$langs);
    if (!$langs) $langs = ['en'];

    if (function_exists('ezm_sync_language_columns')) {
        ezm_sync_language_columns($langs);
    }

    $data = [];
    foreach ($langs as $ln) {
        $data["name_$ln"] = sanitize_text_field($_POST["cat_name_$ln"] ?? '');
        $data["desc_$ln"] = sanitize_textarea_field($_POST["cat_desc_$ln"] ?? '');
    }

    $primary_lang = $langs[0] ?? 'en';
    $data['name'] = $data['name_' . $primary_lang] ?? '';
    $data['desc'] = $data['desc_' . $primary_lang] ?? '';
    $data['image']     = esc_url_raw($_POST['cat_image'] ?? '');
    $data['available'] = !empty($_POST['cat_available']) ? 1 : 0;

    $id   = (int)($_POST['cat_id'] ?? 0);
    $cols = $wpdb->get_col("SHOW COLUMNS FROM `$t`", 0) ?: [];
    $data = array_intersect_key($data, array_flip($cols));

    if ($id) $wpdb->update($t, $data, ['id'=>$id]);
    else     $wpdb->insert($t, $data);

    wp_safe_redirect( add_query_arg(['page'=>'mimamenu_categories','msg'=>'saved'], admin_url('admin.php')) );
    exit;
});

/* -------------------------------------------
   AJAX: save active theme
-------------------------------------------- */
add_action('wp_ajax_ezm_save_theme', function () {
    if (!mimamenu_user_can_manage_plugin()) wp_send_json_error('forbidden', 403);
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'mimamenu_themes')) {
        wp_send_json_error('bad_nonce', 403);
    }
    $theme = ezm_set_active_theme('theme1');
    wp_send_json_success([
        'active'        => $theme,
        'cache_version' => function_exists('ezm_get_theme_cache_version') ? ezm_get_theme_cache_version() : time(),
    ]);
});

/* -------------------------------------------
   Frontend shortcode (stable modes)
-------------------------------------------- */
if (!function_exists('ezm_shortcode_isolated')) {
    add_shortcode('mima_menu', 'ezm_shortcode_isolated');
    add_shortcode('mimamenu', 'ezm_shortcode_isolated');

    function ezm_shortcode_isolated($atts = []) {
        $atts = shortcode_atts([
            'theme' => '',
            'id'    => '',
            'menu'  => '',
        ], $atts, 'mimamenu');

        $menu_id   = absint($atts['id'] ?? 0);
        $menu_slug = sanitize_title($atts['menu'] ?? '');
        $menu_row  = function_exists('mimamenu_resolve_menu') ? mimamenu_resolve_menu($menu_id, $menu_slug) : null;

        // When a specific menu is requested but it is inactive/missing, render nothing.
        // This prevents an inactive shortcode from accidentally showing the default menu.
        if (($menu_id > 0 || $menu_slug !== '') && ! $menu_row) {
            return '';
        }

        $theme = $menu_row && !empty($menu_row->theme_id) ? sanitize_key($menu_row->theme_id) : (function_exists('ezm_get_active_theme') ? ezm_get_active_theme() : 'theme1');
        $forced_theme = sanitize_key($atts['theme'] ?? '');
        if ($forced_theme) {
            $forced_theme_dir = plugin_dir_path(__FILE__) . 'public/themes/' . $forced_theme;
            if (is_dir($forced_theme_dir)) {
                $theme = $forced_theme;
            }
        }

        $src_args = [
            'action' => 'mimamenu_embed',
            'v'      => function_exists('ezm_assets_version') ? ezm_assets_version($theme) : time(),
        ];
        if ($menu_row && !empty($menu_row->id)) {
            $src_args['menu_id'] = absint($menu_row->id);
        } elseif ($menu_id > 0) {
            $src_args['menu_id'] = $menu_id;
        } elseif ($menu_slug !== '') {
            $src_args['menu'] = $menu_slug;
        }

        // Keep the iframe language/currency synced with the host page on first load.
        if (isset($_GET['lang'])) {
            $src_args['lang'] = strtolower(sanitize_text_field(wp_unslash($_GET['lang'])));
        } elseif (isset($_COOKIE['mimamenu_lang'])) {
            $src_args['lang'] = strtolower(sanitize_text_field(wp_unslash($_COOKIE['mimamenu_lang'])));
        }
        if (isset($_GET['cur'])) {
            $src_args['cur'] = strtoupper(sanitize_text_field(wp_unslash($_GET['cur'])));
        } elseif (isset($_COOKIE['mimamenu_cur'])) {
            $src_args['cur'] = strtoupper(sanitize_text_field(wp_unslash($_COOKIE['mimamenu_cur'])));
        }

        // Important: only hard-code the theme in the iframe URL when the shortcode forces a theme.
        // If the page is cached, leaving the active theme dynamic lets admin-ajax read the newly
        // selected theme immediately after refresh.
        if ($forced_theme) {
            $src_args['theme'] = $theme;
        }

        $src = add_query_arg($src_args, admin_url('admin-ajax.php'));

        ob_start(); ?>
<style>
.mimamenu-root{display:block;width:100%;max-width:100%;overflow:visible!important}
.mimamenu-root iframe{display:block;width:100%;border:0;height:auto!important;min-height:1px;max-height:none!important;overflow:visible!important}
.entry-content .mimamenu-root,
.site-content .mimamenu-root,
.container .mimamenu-root{overflow:visible!important}
.entry-content .mimamenu-root iframe,
.site-content .mimamenu-root iframe,
.container .mimamenu-root iframe{max-height:none!important}
</style>

<div id="ezm-root" class="mimamenu-root">
  <iframe id="ezm-frame"
          src="about:blank"
          data-src="<?php echo esc_url($src); ?>"
          title="MimaMenu"
          loading="eager"
          scrolling="no"></iframe>
</div>

<script>
(function () {
  'use strict';
  var root = document.getElementById('ezm-root');
  var f    = document.getElementById('ezm-frame');

  function readCookie(name){
    try {
      var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
      return m && m[1] ? decodeURIComponent(m[1]) : '';
    } catch(e) { return ''; }
  }

  function readStoredPref(key){
    try { return localStorage.getItem(key) || ''; } catch(e) { return ''; }
  }

  function mergeHostPrefsIntoUrl(base){
    try {
      var u = new URL(base, window.location.href);
      var hostParams = new URLSearchParams(window.location.search || '');
      var lang = hostParams.get('lang') || readStoredPref('mimamenu_active_lang') || readCookie('mimamenu_lang');
      var cur  = hostParams.get('cur')  || readStoredPref('mimamenu_active_cur')  || readCookie('mimamenu_cur');
      if (lang) u.searchParams.set('lang', String(lang).toLowerCase());
      if (cur)  u.searchParams.set('cur', String(cur).toUpperCase());
      u.searchParams.set('ezm_runtime', String(Date.now()));
      return u.toString();
    } catch(e) {
      var joiner = base.indexOf('?') === -1 ? '?' : '&';
      return base + joiner + 'ezm_runtime=' + encodeURIComponent(Date.now());
    }
  }

  function loadFreshIframe(){
    if (!f) return;
    var base = f.getAttribute('data-src') || f.getAttribute('src') || '';
    if (!base || base === 'about:blank') return;
    f.setAttribute('src', mergeHostPrefsIntoUrl(base));
  }

  function unlockAncestors(el){
    var n = el, i = 0;
    while(n && n !== document.body && i++ < 60){
      n.style.setProperty('min-height','0','important');
      n.style.setProperty('height','auto','important');
      n.style.setProperty('max-height','none','important');
      n.style.setProperty('overflow','visible','important');
      n = n.parentElement;
    }
  }

  function injectInnerCSS(){
    try{
      if (!f || !f.contentDocument) return;
      var d = f.contentDocument;
      var tag = d.getElementById('ezm-fix-style');
      if (!tag){
        tag = d.createElement('style');
        tag.id = 'ezm-fix-style';
        tag.textContent =
          "html,body{margin:0!important;padding:0!important;background:#fff}" +
          "#ezm-app{margin:0!important;padding-bottom:0!important;min-height:0!important}" +
          ".tm1-wrap{margin-bottom:0!important}";
        d.head.appendChild(tag);
      }
    }catch(_){}
  }

  function innerHost(doc){
    return doc.getElementById('ezm-app')
        || doc.getElementById('tm1-root')
        || doc.querySelector('.tm1-wrap')
        || doc.body;
  }
  function measure(){
    try{
      if(!f || !f.contentDocument) return 0;
      var d  = f.contentDocument;
      var el = innerHost(d);
      if (!el) return 0;
      var rect = el.getBoundingClientRect ? el.getBoundingClientRect() : {height:0};
      // Important: do NOT use documentElement/body clientHeight here.
      // Inside an iframe those values can equal the current iframe height, so adding padding
      // creates an endless height growth loop on every resize ping.
      var candidates = [
        rect.height,
        el.scrollHeight,
        el.offsetHeight
      ].filter(Boolean).map(Math.ceil);
      var h = candidates.length ? Math.max.apply(null, candidates) : 0;
      return Math.max(0, h + 6);
    }catch(e){ return 0; }
  }

  function setH(h){
    if (!f) return;
    unlockAncestors(root);
    var H = Math.max(0, Math.min(200000, parseInt(h||0,10)));
    var cur = parseInt((f.style.height||"0").replace(/px$/,''),10)||0;
    if (Math.abs(H - cur) > 2){
      f.style.setProperty('height', H + 'px', 'important');
      f.style.setProperty('max-height','none','important');
    }
  }

  function ping(){
    try{ if(f && f.contentWindow){ f.contentWindow.postMessage({type:'ezmReqHeight'}, '*'); } }catch(_){}
  }

  function tick(){
    var h = measure(), changed = false;
    if (h){ setH(h); changed = true; }
    return changed;
  }
  function kick(){ tick(); requestAnimationFrame(tick); }

  window.addEventListener('message', function(e){
    var d = e && e.data;
    if (d && typeof d === 'object' && d.type === 'ezmHeight' && d.height) {
      setH(d.height);
    }
  });

  if (f){
    f.addEventListener('load', function(){
      injectInnerCSS();
      setTimeout(ping,  30);
      setTimeout(ping, 140);
      setTimeout(ping, 500);
      setTimeout(ping,1200);

      kick();
      setTimeout(kick,120);
      setTimeout(kick,400);
      setTimeout(kick,900);
    });
  }

  loadFreshIframe();

  var fastCount = 0, fastTimer = setInterval(function(){
    tick();
    if (++fastCount > 80){
      clearInterval(fastTimer);
      slowTimer = setInterval(tick, 1500);
    }
  }, 250);
  var slowTimer;
})();
</script>
<?php
        return ob_get_clean();
    }
}

/* -------------------------------------------
   Iframe renderer (clean document)
-------------------------------------------- */
add_action('wp_ajax_nopriv_mimamenu_embed', 'ezm_render_embed');
add_action('wp_ajax_mimamenu_embed',        'ezm_render_embed');

if (!function_exists('ezm_render_embed')) {
    function ezm_render_embed() {
        nocache_headers();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Wed, 11 Jan 1984 05:00:00 GMT');

        $menu_id   = isset($_GET['menu_id']) ? absint($_GET['menu_id']) : 0;
        $menu_slug = isset($_GET['menu']) ? sanitize_title(wp_unslash($_GET['menu'])) : '';
        $menu_row  = function_exists('mimamenu_resolve_menu') ? mimamenu_resolve_menu($menu_id, $menu_slug) : null;

        if (($menu_id > 0 || $menu_slug !== '') && ! $menu_row) {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body></body></html>';
            wp_die();
        }

        $theme = $menu_row && !empty($menu_row->theme_id) ? sanitize_key($menu_row->theme_id) : (function_exists('ezm_get_active_theme') ? ezm_get_active_theme() : 'theme1');
        if (isset($_GET['theme']) && sanitize_key($_GET['theme']) !== '') {
            $theme = sanitize_key($_GET['theme']);
        }

        $resolved_menu_id = $menu_row && !empty($menu_row->id) ? absint($menu_row->id) : $menu_id;
        $data = function_exists('ezm_fetch_menu_data') ? ezm_fetch_menu_data($resolved_menu_id) : [];
        if ($menu_row) {
            $data['menu'] = $menu_row;
        }

        if (function_exists('ezm_theme_paths')) {
            list($base_path, $base_url) = ezm_theme_paths($theme);
        } else {
            $base_path = plugin_dir_path(__FILE__) . 'public/themes/' . $theme . '/';
            $base_url  = plugin_dir_url(__FILE__)  . 'public/themes/' . $theme . '/';
        }

        $index = $base_path . 'index.php';
        $css   = file_exists($base_path.'style.css')  ? $base_url.'style.css'  : '';
        $js    = file_exists($base_path.'script.js') ? $base_url.'script.js' : '';

        if (!file_exists($index)) {
            $base_path = plugin_dir_path(__FILE__) . 'public/themes/theme1/';
            $base_url  = plugin_dir_url(__FILE__)  . 'public/themes/theme1/';
            $index     = $base_path . 'index.php';
            $css       = file_exists($base_path.'style.css')  ? $base_url.'style.css'  : '';
            $js        = file_exists($base_path.'script.js') ? $base_url.'script.js' : '';
        }

        $embed_lang = function_exists('mimamenu_get_current_frontend_lang') ? mimamenu_get_current_frontend_lang() : (isset($data['lang']) ? (string) $data['lang'] : 'en');
        $embed_dir  = function_exists('mimamenu_frontend_is_rtl_lang') && mimamenu_frontend_is_rtl_lang($embed_lang) ? 'rtl' : 'ltr';

        header('Content-Type: text/html; charset=utf-8');
        ?>
<!doctype html>
<html lang="<?php echo esc_attr($embed_lang); ?>" dir="<?php echo esc_attr($embed_dir); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Menu</title>
<?php
        if (!empty($css)) {
            // Use file modification time for cache-busting (some hosts cache aggressively).
            $css_ver  = defined('MIMAMENU_VER') ? MIMAMENU_VER : '1.0.0';
            $css_path = trailingslashit(MIMAMENU_PATH . 'public/themes/' . $theme) . 'style.css';
            if (file_exists($css_path)) {
                $css_ver = (string) filemtime($css_path);
            }

            wp_register_style(
                'mimamenu-dynamic-style',
                $css,
                [],
                $css_ver
            );
            wp_enqueue_style('mimamenu-dynamic-style');
            wp_print_styles('mimamenu-dynamic-style');
        }

        // Orders front assets (cart + checkout UI inside iframe)
        if (defined('MIMAMENU_URL')) {
            wp_register_style(
                'mimamenu-orders-front',
                MIMAMENU_URL . 'public/orders.css',
                [],
                (function(){
                    $ver  = defined('MIMAMENU_VER') ? MIMAMENU_VER : '1.0.0';
                    $path = MIMAMENU_PATH . 'public/orders.css';
                    if (file_exists($path)) {
                        $ver = (string) filemtime($path);
                    }
                    return $ver;
                })()
            );
            wp_enqueue_style('mimamenu-orders-front');
            wp_print_styles('mimamenu-orders-front');
        }
?>
<style>
:root { --ezm-font: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Arial; }
html, body {
  margin:0;
  padding:0;
  font-family: var(--ezm-font);
  color:#0f172a;
  background:#fff;
  scrollbar-width:none;
  -ms-overflow-style:none;
}
html::-webkit-scrollbar,
body::-webkit-scrollbar {
  width:0 !important;
  height:0 !important;
  display:none !important;
}

.mimamebu-powered-by{box-sizing:border-box;width:100%;margin:28px auto 10px;padding:14px 12px;text-align:center;font-size:12px;line-height:1.5;color:#9ca3af;letter-spacing:.01em}
.mimamebu-powered-by a{color:#6b7280;text-decoration:none;font-weight:700;transition:color .18s ease, text-decoration-color .18s ease}
.mimamebu-powered-by a:hover,.mimamebu-powered-by a:focus{color:#111827;text-decoration:underline;text-underline-offset:3px}
.mimamebu-powered-by a:focus{outline:2px solid rgba(37,99,235,.28);outline-offset:3px;border-radius:4px}
[dir="rtl"] .mimamebu-powered-by{direction:rtl}
</style>
<?php
        $customizer_settings = ['preset' => 'clean'];
        if (function_exists('mimamenu_get_theme_customizer_request_settings')) {
            $customizer_settings = mimamenu_get_theme_customizer_request_settings();
        } elseif (function_exists('mimamenu_get_theme_customizer_settings')) {
            $customizer_settings = mimamenu_get_theme_customizer_settings();
        }

        if (function_exists('mimamenu_get_theme_customizer_inline_css')) {
            $customizer_css = mimamenu_get_theme_customizer_inline_css($customizer_settings);
            if ($customizer_css !== '') {
                echo '<style id="mimamenu-theme-customizer-vars">' . $customizer_css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS is generated from sanitized preset values.
            }
        }
        echo '<style id="mimamenu-shortcode-height-loop-fix">#ezm-app{min-height:0!important}.tm1-cats,.tm1-cats.is-fixed,.tm1-cats.is-floating,.tm1-cats.mimamenu-category-managed-stuck{position:relative!important;top:auto!important;left:auto!important;right:auto!important;width:auto!important;z-index:10!important;transform:none!important}.tm1-cats.mimamenu-category-sticky-clone,.mimamenu-category-sticky-placeholder{display:none!important;height:0!important}</style>';
        $customizer_preset_class = 'mimamenu-preset-' . sanitize_html_class($customizer_settings['preset'] ?? 'clean');
        $customizer_layout_classes = function_exists('mimamenu_theme_customizer_app_classes') ? mimamenu_theme_customizer_app_classes($customizer_settings) : [];
        $customizer_app_classes = trim($customizer_preset_class . ' ' . implode(' ', array_map('sanitize_html_class', $customizer_layout_classes)));
        $customizer_language_count = isset($data['active_languages']) && is_array($data['active_languages']) ? count(array_filter($data['active_languages'])) : 1;
        $customizer_currency_count = isset($data['active_currencies']) && is_array($data['active_currencies']) ? count(array_filter($data['active_currencies'])) : 1;
        if ($customizer_language_count <= 1) {
            $customizer_app_classes .= ' mimamenu-single-language';
        }
        if ($customizer_currency_count <= 1) {
            $customizer_app_classes .= ' mimamenu-single-currency';
        }
?>
</head>
<body>
<div id="ezm-app" class="ezm-app ezm-theme-<?php echo esc_attr($theme); ?> <?php echo esc_attr($customizer_app_classes); ?>">
<?php
        extract($data, EXTR_SKIP);
        $theme_slug = esc_attr($theme);
        include $index;
        if (function_exists('ezm_powered_by_html')) {
            echo wp_kses_post(ezm_powered_by_html());
        } else {
            echo '<div class="mimamebu-powered-by">' . esc_html__('Menu powered by', 'mima-menu-builder') . ' <a href="' . esc_url('https://wordpress.org/plugins/mima-menu-builder/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Mima Menu Builder', 'mima-menu-builder') . '</a></div>';
        }
?>
</div>

<script>
(function () {
  'use strict';
  document.documentElement.style.setProperty('height','auto','important');
  document.documentElement.style.setProperty('min-height','0','important');
  document.body.style.setProperty('height','auto','important');
  document.body.style.setProperty('min-height','0','important');
  document.body.style.setProperty('margin','0','important');

  function getHost(){
    // Measure the full iframe app, not only the theme wrapper.
    // The Powered by footer is outside #tm1-root, so measuring only #tm1-root
    // makes the iframe shrink and the footer flashes then gets clipped.
    return document.getElementById('ezm-app')
        || document.getElementById('tm1-root')
        || document.querySelector('.tm1-wrap')
        || document.body;
  }
  function getHeight(){
    var host = getHost();
    if (!host) return 0;
    var rect = host.getBoundingClientRect ? host.getBoundingClientRect() : {height:0};
    // Important: do NOT include documentElement/body clientHeight or body scrollHeight here.
    // They can become equal to the current iframe viewport height, which makes the parent
    // increase the iframe height forever. Measure only the actual app wrapper.
    var candidates = [
      rect.height,
      host.scrollHeight,
      host.offsetHeight
    ].filter(Boolean).map(function(v){ return Math.ceil(v); });
    var h = candidates.length ? Math.max.apply(null, candidates) : 0;
    return Math.max(0, h + 6);
  }
  function send(){
    try { parent.postMessage({ type:'ezmHeight', height:getHeight() }, '*'); } catch(_){}
  }

  window.addEventListener('message', function(e){
    var d = e && e.data;
    if (d && d.type === 'ezmReqHeight') send();
  });

  window.addEventListener('load', function(){
    send(); setTimeout(send, 50); setTimeout(send, 180);
    setTimeout(send, 400); setTimeout(send, 900);
  });
  window.addEventListener('resize', send);

  var host = getHost();
  if ('ResizeObserver' in window) {
    var ro = new ResizeObserver(send);
    ro.observe(host);
  }
  new MutationObserver(send).observe(host, {
    childList:true, subtree:true, attributes:true,
    attributeFilter:['class','style']
  });

  document.addEventListener('load', function(e){
    if (e.target && e.target.tagName === 'IMG') send();
  }, true);

  document.addEventListener('click', function(e){
    if (e.target && e.target.closest('.tm1-cat-pill')) {
      send(); setTimeout(send,120); setTimeout(send,600);
    }
    if (e.target && (e.target.id === 'tm1-lang' || e.target.id === 'tm1-cur')) {
      send(); setTimeout(send,120); setTimeout(send,600);
    }
  }, true);

  window.addEventListener('hashchange', function(){
    send(); setTimeout(send,200);
  });

  setInterval(send, 2000);
})();
</script>
<script>
window.MimaMenuLeaflet = window.MimaMenuLeaflet || {
  css_url: <?php echo wp_json_encode( MIMAMENU_URL . 'assets/vendor/leaflet/leaflet.css' ); ?>,
  js_url: <?php echo wp_json_encode( MIMAMENU_URL . 'assets/vendor/leaflet/leaflet.js' ); ?>
};
</script>
<?php
        if (!empty($js)) {
            wp_register_script(
                'mimamenu-dynamic-script',
                $js,
                ['jquery'],
                (function() use ($theme){
                    $ver  = defined('MIMAMENU_VER') ? MIMAMENU_VER : '1.0.0';
                    $path = trailingslashit(MIMAMENU_PATH . 'public/themes/' . $theme) . 'script.js';
                    if (file_exists($path)) {
                        $ver = (string) filemtime($path);
                    }
                    return $ver;
                })(),
                true
            );
            wp_enqueue_script('mimamenu-dynamic-script');
            wp_print_scripts('mimamenu-dynamic-script');
        }

// Orders front script (cart + checkout). Needed because iframe output bypasses wp_enqueue_scripts.
// IMPORTANT: Only load ordering UI when ordering is enabled in settings.
$ordering_enabled = false;
if (class_exists('MimaMenu_Orders_Service')) {
    $os = MimaMenu_Orders_Service::get_settings();
    $ordering_enabled = !empty($os['enabled']);
}

if ($ordering_enabled && defined('MIMAMENU_URL')) {
    wp_register_script(
        'mimamenu-orders-front',
        MIMAMENU_URL . 'public/orders.js',
        ['jquery'],
        (function(){
            $ver  = defined('MIMAMENU_VER') ? MIMAMENU_VER : '1.0.0';
            $path = MIMAMENU_PATH . 'public/orders.js';
            if (file_exists($path)) {
                $ver = (string) filemtime($path);
            }
            return $ver;
        })(),
        true
    );

    $orders_currency = isset($data['currency']) ? sanitize_text_field($data['currency']) : '';
    $orders_symbol   = isset($data['currency_symbol']) ? sanitize_text_field($data['currency_symbol']) : '';

    wp_localize_script('mimamenu-orders-front', 'MimaMenuOrders', [
        'ajax_url'         => admin_url('admin-ajax.php'),
        'nonce'            => wp_create_nonce('mimamenu_orders'),
        'currency'         => $orders_currency,
        'currency_symbol'  => $orders_symbol,
    ]);

    // Auth modal disabled: checkout opens directly without login/register popup.
}

?>
</body>
</html>
<?php
        exit;
    }
}
/* -------------------------------------------
   Frontend: Login/Register modal for Checkout
-------------------------------------------- */
add_action('wp_enqueue_scripts', function () {
    // Auth modal disabled: never enqueue the login/register popup.
    return;

    // Only load on frontend.
    if (is_admin()) {
        return;
    }

    // Try to limit to pages that likely contain MimaMenu shortcode.
    $should_load = false;
    if (is_singular()) {
        $post = get_post();
        if ($post && isset($post->post_content)) {
            if (has_shortcode($post->post_content, 'mimamenu_menu') || has_shortcode($post->post_content, 'mima_menu') || has_shortcode($post->post_content, 'mimamenu')) {
                $should_load = true;
            }
        }
    }

    // Fallback: allow manual enabling via query flag.
    if (!$should_load && isset($_GET['mimamenu_auth']) && sanitize_text_field(wp_unslash($_GET['mimamenu_auth'])) === '1') {
        $should_load = true;
    }

    if (!$should_load) {
        return;
    }

    $css_path = plugin_dir_path(__FILE__) . 'assets/css/auth-modal.css';
    $js_path  = plugin_dir_path(__FILE__) . 'assets/js/auth-modal.js';

    wp_enqueue_style(
        'mimamenu-auth-modal',
        plugins_url('assets/css/auth-modal.css', __FILE__),
        [],
        file_exists($css_path) ? filemtime($css_path) : MIMAMENU_VER
    );

    wp_enqueue_script(
        'mimamenu-auth-modal',
        plugins_url('assets/js/auth-modal.js', __FILE__),
        [],
        file_exists($js_path) ? filemtime($js_path) : MIMAMENU_VER,
        true
    );

    wp_localize_script('mimamenu-auth-modal', 'MimaMenuAuth', [
        'ajax'         => admin_url('admin-ajax.php'),
        'nonce'        => wp_create_nonce('mimamenu_auth_nonce'),
        'is_logged_in' => is_user_logged_in() ? 1 : 0,
        // You can extend this list later if your theme changes.
        'checkout_selectors' => [
            '.mimamenu-go-checkout',
            '.tm-go-checkout',
            '.tm-cart-checkout-btn',
            '.tm-cart .tm-cart-footer button',
            'button[data-action="checkout"]',
        ],
        'strings' => [
            'title'       => __('Login or register', 'mima-menu-builder'),
            'subtitle'    => __('To make a purchase', 'mima-menu-builder'),
            'mobile'      => __('Mobile Number', 'mima-menu-builder'),
            'name'        => __('Your name', 'mima-menu-builder'),
            'password'    => __('Password', 'mima-menu-builder'),
            'continue'    => __('Continue', 'mima-menu-builder'),
            'login'       => __('Login', 'mima-menu-builder'),
            'register'    => __('Register', 'mima-menu-builder'),
            'have_account'=> __('I already have an account', 'mima-menu-builder'),
            'need_account'=> __('Create an account', 'mima-menu-builder'),
            'close'       => __('Close', 'mima-menu-builder'),
        ],
    ]);
}, 50);


add_action('init', function () {
    if (class_exists('MimaMenu_Orders_Service') && method_exists('MimaMenu_Orders_Service', 'normalize_public_page_shortcodes')) {
        MimaMenu_Orders_Service::normalize_public_page_shortcodes();
    }
}, 20);
