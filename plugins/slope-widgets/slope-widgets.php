<?php
/*
* Plugin Name: Slope Widgets
* Description: Aggiungi i widget di Slope al sito web WordPress della tua struttura ricettiva! Questo plugin ti permette di mostrare la barra delle prenotazioni, i pacchetti e le promozioni tramite shortcode personalizzabili.
* Version: 4.3.5
* Author: Slope
* Author URI: https://www.slope.it/
* Text Domain: slope-widgets
* Domain Path: /languages
* License: GPLv2 or later
*/

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// We use this constant to invalidate the cache of the plugin's assets
const SLOPE_WIDGETS_CACHE_BUST_VERSION = '4.3.5';

// Current version of the database schema. It is used to check if the database schema needs to be updated.
const SLOPE_SCHEMA_VERSION = '1.0';
// This is the option name used to store the current version of the database schema
const SLOPE_DB_VERSION_OPTION_KEY = 'slope_db_schema_version';

// TODO: At the moment this is used only for the new promotions. Legacy promotions have hardcoded values inside
//  `slope-widgets.js`. We should refactor this to use the same constant in the future.
define(
    'SLOPE_BOOKING_ENGINE_BASE_URL',
    getenv('SLOPE_BOOKING_ENGINE_BASE_URL') !== false ? getenv('SLOPE_BOOKING_ENGINE_BASE_URL') : 'https://booking.slope.it'
);

// Promotions are cached to reduce API request volume and improve performance. Cache expiration time is a balance
// between maintaining data freshness while preventing to many requests. We may need to tweak the value once we have
// more data on actual requests.
define(
    'SLOPE_PROMOTIONS_CACHE_EXPIRATION_SECONDS',
    getenv('SLOPE_PROMOTIONS_CACHE_EXPIRATION_SECONDS') !== false ? getenv('SLOPE_PROMOTIONS_CACHE_EXPIRATION_SECONDS') : 120
);

// This is the path to the plugin directory. It is used to load the plugin's assets and files.
define('SLOPE_WIDGETS_PATH', plugin_dir_path(__FILE__));

// Register PSR-4 autoloader
require_once(SLOPE_WIDGETS_PATH . 'includes/Autoloader.php');
SlopeWidgets\Autoloader::register();

// Use statements for classes we'll instantiate
use SlopeWidgets\Admin\WelcomePage;
use SlopeWidgets\Admin\GlobalSettings;
use SlopeWidgets\Admin\Reservations;
use SlopeWidgets\Admin\Promotions;
use SlopeWidgets\DBUpgrader;
use SlopeWidgets\Settings\ReservationsSettingsProvider;

// NOTE: The order of instantiations is important to render the item of the admin menu in the right order. As we are
// using a mixed approach (class and functions) we need to instantiate the new class before the menu is created by
// `slope_add_page`.
$slope_widgets_welcome_page = new WelcomePage();
$slope_widgets_global_settings = new GlobalSettings();
$slope_widgets_reservations_page = new Reservations();

// Hook
add_action('admin_init', 'slope_init');
add_action('admin_menu', 'slope_add_page');
add_action('admin_enqueue_scripts', 'slope_color_picker');
add_action('admin_enqueue_scripts', 'slope_load_admin');
add_action('init', 'slope_load_js_modules');
add_action('wp_enqueue_scripts', 'slope_load_widgets');
add_action('plugins_loaded', 'slope_load_textdomain');
add_action('plugin_action_links_' . plugin_basename(__FILE__), 'slope_action_links');
add_action('init', 'slope_load_reservations_block');

// NOTE: The order of instantiations is important (see comment above). We want new Promotions class after the old
// menu is created by `slope_add_page`.
$slope_widgets_promotions_page = new Promotions();

/**
 * When the plugin is activated, we store the current version of the database schema.
 */
register_activation_hook(__FILE__, function () {
    add_option(SLOPE_DB_VERSION_OPTION_KEY, SLOPE_SCHEMA_VERSION);
});

add_action('plugins_loaded', function () {
    $dbUpgrader = new DBUpgrader();
    $dbUpgrader->upgradeIfNeeded();
});

/**
 * Redirect to the welcome page after plugin activation
 */
add_action('activated_plugin', function ($plugin) {
    if ($plugin == plugin_basename(__FILE__)) {
        wp_safe_redirect(admin_url('/admin.php?page=slope_welcome'));
        exit();
    }
});

function slope_load_js_modules()
{
    wp_enqueue_script(
        'slope_modules_js',
        plugins_url('js/slope-modules.js', __FILE__),
        [],
        SLOPE_WIDGETS_CACHE_BUST_VERSION,
        ['in_footer' => false]
    );

    $scriptOptions = [
        'force_mobile_layout' => ReservationsSettingsProvider::isMobileLayoutForced(),
    ];
    wp_add_inline_script(
        'slope_modules_js',
        'const slpWidgetOptions = ' . wp_json_encode($scriptOptions),
        'before'
    );
}

function slope_color_picker()
{
    wp_enqueue_style('wp-color-picker', '', [], SLOPE_WIDGETS_CACHE_BUST_VERSION);
    wp_enqueue_script(
        'slope-color-picker',
        plugins_url('js/slope-colorpicker.js', __FILE__),
        ['wp-color-picker'],
        SLOPE_WIDGETS_CACHE_BUST_VERSION,
        ['in_footer' => true]
    );
}

// callback slope-widgets-admin
function slope_load_admin()
{
    wp_enqueue_style(
        'slope-admin-css',
        plugins_url('css/slope-admin.css', __FILE__),
        [],
        SLOPE_WIDGETS_CACHE_BUST_VERSION
    );
    wp_enqueue_script(
        'slope-admin-js',
        plugins_url('js/slope-admin.js', __FILE__),
        [],
        SLOPE_WIDGETS_CACHE_BUST_VERSION,
        ['in_footer' => false]
    );
}

function slope_load_widgets()
{
    wp_enqueue_style(
        'slope_widgets_css',
        plugins_url('css/slope-widgets.css', __FILE__),
        [],
        SLOPE_WIDGETS_CACHE_BUST_VERSION
    );
    wp_enqueue_script(
        'slope_js',
        plugins_url('js/slope-widgets.js', __FILE__),
        ['jquery-ui-core'],
        SLOPE_WIDGETS_CACHE_BUST_VERSION,
        true
    );

    slope_legacy_promotions_style();
    slope_legacy_promotions_layout_select();
}

// Register the settings of Slope fields
function slope_init()
{
    // Slope promotions legacy
    register_setting(
        'slope_promotions_options',
        'slope_promotions_options',
        ['sanitize_callback' => 'slope_sanitize_legacy_promotions_options']
    );
    add_settings_section('promotions_section', '', 'slope_promotions_intro', 'slope_promotions_page');
}

/**
 * TODO: This is going to be removed in a future release. As legacy form is disabled it should never be submitted, but
 *  we need to provide a sanitize callback to avoid issues with the settings API.
 * @param mixed[]|mixed $input
 * @return mixed[]
 */
function slope_sanitize_legacy_promotions_options($input): array
{
    if (!is_array($input)) {
        return [];
    }

    return $input;
}

// Setting of the domain of the translations
function slope_load_textdomain()
{
    load_plugin_textdomain('slope-widgets', false, basename(dirname(__FILE__)) . '/languages/');
}

// Adds the entries to the lateral menu
function slope_add_page()
{
    // Slug is an alphanumeric string used to identify the page in the menu. Should be unique for this menu page so we use the plugin's main file path.
    $slug = 'slope-widgets/slope-widgets.php';
    add_submenu_page($slug, 'Promotions [Deprecato]', 'Promotions [Deprecato]', 'manage_options', 'slope_promotions', 'slope_promotions_options_page');
}

// Add the settings link on the plugin listing page.
function slope_action_links($links)
{
    return array_merge(
        [
            '<a href="' . esc_url(admin_url('/admin.php?page=slope_settings')) . '">' . __('Settings', 'slope-widgets') . '</a>'
        ],
        $links
    );
}

function slope_load_reservations_block()
{
    wp_register_script(
        'slope-reservations-block',
        plugins_url('js/slope-reservations-block.js', __FILE__),
        ['wp-blocks', 'wp-element'],
        SLOPE_WIDGETS_CACHE_BUST_VERSION,
        ['in_footer' => false]
    );

    global $wp_version;

    if (version_compare($wp_version, '5', '>=')) {
        register_block_type('slope-plugins/slope-reservations', array(
            'editor_script' => 'slope-reservations-block',
        ));
    }
}

/**
 * Include plugin PHP files through a single guarded entry point.
 */
function slope_include_file(string $filePath)
{
    if (!defined('ABSPATH')) {
        exit;
    }

    include($filePath);
}

//include plugin promotions functionalities
// TODO: This is going to be removed in a future release
slope_include_file(SLOPE_WIDGETS_PATH . 'slope-promotions-legacy.php');

// Include promotion list partials
slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/promotions/partials/promotionsList.ajax.php');
