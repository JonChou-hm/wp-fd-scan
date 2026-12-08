<?php
/*
Plugin Name: Merchant Center Reviews for WooCommerce
Description: Automate Google Customer Reviews opt-in for WooCommerce with selectable new store widget or legacy badge display and optional GTM events.
Version: 1.0.9
Author: Brumisphère, Agence Webmarketing
Author URI: https://www.brumisphere.com
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: merchant-center-reviews-for-woocommerce
Domain Path: /languages
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Requires Plugins: woocommerce
WC requires at least: 8.0
WC tested up to: 10.7
*/

/*
This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License 
as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied 
warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with this program; if not, see 
https://www.gnu.org/licenses/old-licenses/gpl-2.0.html.
*/

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    die('Access denied.');
}

define('BRUMIGMCREVIEW_VERSION', '1.0.9');


/**
 * Determine whether WooCommerce functions needed by the plugin are available.
 * The Requires Plugins header handles this in modern WordPress, but this guard
 * keeps older supported WordPress versions from fatal errors if WooCommerce is
 * deactivated after this plugin was activated.
 */
function brumigmcreview_is_woocommerce_ready() {
    return class_exists('WooCommerce') && function_exists('wc_get_order');
}

/**
 * Declare compatibility with WooCommerce HPOS/custom order tables.
 * This plugin reads orders through WooCommerce CRUD methods and does not access
 * order posts or order post meta directly.
 */
function brumigmcreview_declare_woocommerce_feature_compatibility() {
    if (class_exists('\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
}
add_action('before_woocommerce_init', 'brumigmcreview_declare_woocommerce_feature_compatibility');

/**
 * Normalize scalar values before settings validation.
 */
function brumigmcreview_normalize_scalar($value) {
    if (is_array($value) || is_object($value)) {
        return '';
    }

    return sanitize_text_field(wp_unslash((string) $value));
}

function brumigmcreview_sanitize_merchant_id($value) {
    return preg_replace('/[^0-9]/', '', brumigmcreview_normalize_scalar($value));
}

function brumigmcreview_allowed_opt_in_styles() {
    return array(
        'CENTER_DIALOG'       => __('Display in the center of the screen as a dialog box', 'merchant-center-reviews-for-woocommerce'),
        'BOTTOM_RIGHT_DIALOG' => __('Display at the bottom-right of the screen as a dialog box', 'merchant-center-reviews-for-woocommerce'),
        'BOTTOM_LEFT_DIALOG'  => __('Display at the bottom-left of the screen as a dialog box', 'merchant-center-reviews-for-woocommerce'),
        'TOP_RIGHT_DIALOG'    => __('Display at the top-right of the screen as a dialog box', 'merchant-center-reviews-for-woocommerce'),
        'TOP_LEFT_DIALOG'     => __('Display at the top-left of the screen as a dialog box', 'merchant-center-reviews-for-woocommerce'),
        'BOTTOM_TRAY'         => __('Display at the bottom of the screen', 'merchant-center-reviews-for-woocommerce'),
    );
}

function brumigmcreview_sanitize_opt_in_style($value) {
    $value = brumigmcreview_normalize_scalar($value);
    return array_key_exists($value, brumigmcreview_allowed_opt_in_styles()) ? $value : 'CENTER_DIALOG';
}

function brumigmcreview_allowed_display_modes() {
    return array(
        'do_not_display' => __('Do not display any review widget or badge', 'merchant-center-reviews-for-woocommerce'),
        'store_widget'   => __('New Google store widget (recommended for bottom-left or bottom-right floating display)', 'merchant-center-reviews-for-woocommerce'),
        'legacy_badge'   => __('Legacy Google Customer Reviews badge (for the inline shortcode or old floating badge behavior)', 'merchant-center-reviews-for-woocommerce'),
    );
}

function brumigmcreview_sanitize_badge_mode($value) {
    $value = brumigmcreview_normalize_scalar($value);
    return array_key_exists($value, brumigmcreview_allowed_display_modes()) ? $value : 'store_widget';
}

function brumigmcreview_allowed_store_widget_positions() {
    return array(
        'RIGHT_BOTTOM' => __('Bottom right (Google default)', 'merchant-center-reviews-for-woocommerce'),
        'LEFT_BOTTOM'  => __('Bottom left', 'merchant-center-reviews-for-woocommerce'),
    );
}

function brumigmcreview_sanitize_store_widget_position($value) {
    $value = brumigmcreview_normalize_scalar($value);

    // Accept the legacy plugin values too, so existing settings can be reused safely.
    if ($value === 'BOTTOM_RIGHT') {
        $value = 'RIGHT_BOTTOM';
    } elseif ($value === 'BOTTOM_LEFT') {
        $value = 'LEFT_BOTTOM';
    }

    return array_key_exists($value, brumigmcreview_allowed_store_widget_positions()) ? $value : 'RIGHT_BOTTOM';
}

function brumigmcreview_allowed_legacy_badge_positions() {
    return array(
        'INLINE'       => __('Inline shortcode placement: add [gmc_review_badge] where you want the badge to appear', 'merchant-center-reviews-for-woocommerce'),
        'BOTTOM_RIGHT' => __('Floating bottom-right legacy badge', 'merchant-center-reviews-for-woocommerce'),
        'BOTTOM_LEFT'  => __('Floating bottom-left legacy badge', 'merchant-center-reviews-for-woocommerce'),
    );
}

function brumigmcreview_sanitize_legacy_badge_position($value) {
    $value = brumigmcreview_normalize_scalar($value);
    return array_key_exists($value, brumigmcreview_allowed_legacy_badge_positions()) ? $value : 'INLINE';
}

function brumigmcreview_sanitize_widget_margin($value) {
    return min(300, max(0, absint($value)));
}

/**
 * Deprecated compatibility helpers for the old combined badge-position option.
 */
function brumigmcreview_allowed_badge_positions() {
    return array(
        'DO_NOT_DISPLAY' => __('Do not display any review widget or badge', 'merchant-center-reviews-for-woocommerce'),
        'BOTTOM_RIGHT'   => __('Display at the bottom-right of the screen', 'merchant-center-reviews-for-woocommerce'),
        'BOTTOM_LEFT'    => __('Display at the bottom-left of the screen', 'merchant-center-reviews-for-woocommerce'),
        'INLINE'         => __('Display the legacy Google Customer Reviews badge inline using the shortcode [gmc_review_badge]', 'merchant-center-reviews-for-woocommerce'),
    );
}

function brumigmcreview_sanitize_badge_position($value) {
    $value = brumigmcreview_normalize_scalar($value);
    return array_key_exists($value, brumigmcreview_allowed_badge_positions()) ? $value : 'BOTTOM_RIGHT';
}

function brumigmcreview_get_badge_mode() {
    $mode = get_option('gmc_reviews_badge_mode', '');
    if ($mode !== '') {
        return brumigmcreview_sanitize_badge_mode($mode);
    }

    // Backwards compatibility with the old single dropdown.
    $old_position = get_option('gmc_reviews_badge_position', '');
    if ($old_position === 'DO_NOT_DISPLAY') {
        return 'do_not_display';
    }

    if ($old_position === 'INLINE') {
        return 'legacy_badge';
    }

    return 'store_widget';
}

function brumigmcreview_get_store_widget_position_setting() {
    $position = get_option('gmc_reviews_store_widget_position', '');
    if ($position === '') {
        $position = get_option('gmc_reviews_badge_position', 'BOTTOM_RIGHT');
    }

    return brumigmcreview_sanitize_store_widget_position($position);
}

function brumigmcreview_get_legacy_badge_position_setting() {
    $position = get_option('gmc_reviews_legacy_badge_position', '');
    if ($position === '') {
        $old_position = get_option('gmc_reviews_badge_position', '');
        $position = in_array($old_position, array('INLINE', 'BOTTOM_RIGHT', 'BOTTOM_LEFT'), true) ? $old_position : 'INLINE';
    }

    return brumigmcreview_sanitize_legacy_badge_position($position);
}

/**
 * Map plugin settings to the current Google store widget position values.
 */
function brumigmcreview_get_store_widget_position($position) {
    return brumigmcreview_sanitize_store_widget_position($position);
}

function brumigmcreview_get_store_widget_margin_options() {
    return array(
        'sideMargin'         => brumigmcreview_sanitize_widget_margin(get_option('gmc_reviews_store_widget_side_margin', 36)),
        'bottomMargin'       => brumigmcreview_sanitize_widget_margin(get_option('gmc_reviews_store_widget_bottom_margin', 36)),
        'mobileSideMargin'   => brumigmcreview_sanitize_widget_margin(get_option('gmc_reviews_store_widget_mobile_side_margin', 16)),
        'mobileBottomMargin' => brumigmcreview_sanitize_widget_margin(get_option('gmc_reviews_store_widget_mobile_bottom_margin', 46)),
    );
}

/**
 * Return a numeric GTIN from WooCommerce's built-in global unique ID field or
 * common legacy GTIN meta keys. Empty values are omitted from the Google payload.
 */
function brumigmcreview_get_product_gtin($product) {
    if (!$product) {
        return '';
    }

    $gtin = '';

    if (is_callable(array($product, 'get_global_unique_id'))) {
        $gtin = $product->get_global_unique_id();
    }

    if (empty($gtin) && is_callable(array($product, 'get_meta'))) {
        foreach (array('_global_unique_id', 'global_unique_id', 'gtin', '_gtin', 'ean', '_ean', 'upc', '_upc') as $meta_key) {
            $gtin = $product->get_meta($meta_key, true);
            if (!empty($gtin)) {
                break;
            }
        }
    }

    $gtin = preg_replace('/[^0-9]/', '', (string) $gtin);

    return preg_match('/^[0-9]{8,14}$/', $gtin) ? $gtin : '';
}

function brumigmcreview_sanitize_script_placement($value) {
    $value = brumigmcreview_normalize_scalar($value);
    return in_array($value, array('header', 'footer'), true) ? $value : 'footer';
}

function brumigmcreview_sanitize_delivery_days($value) {
    return max(1, absint($value));
}

function brumigmcreview_sanitize_gtm_event_name($value) {
    $value = preg_replace('/[^A-Za-z0-9_]/', '', brumigmcreview_normalize_scalar($value));
    return $value !== '' ? $value : 'gmc_optin_review';
}

/**
 * Check if WooCommerce is active
 */
function brumigmcreview_activate() {
    if (!brumigmcreview_is_woocommerce_ready()) {
        if (!function_exists('deactivate_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        deactivate_plugins(plugin_basename(__FILE__));

        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>' . esc_html__('This plugin requires WooCommerce to be installed and active.', 'merchant-center-reviews-for-woocommerce') . '</p></div>';
        });
    }
}
register_activation_hook(__FILE__, 'brumigmcreview_activate');

/* Translations */

function brumigmcreview_load_textdomain() {
    load_plugin_textdomain( 'merchant-center-reviews-for-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'brumigmcreview_load_textdomain' );

/**
 * Display an HTML Banner above the Plugin Settings Page
 */
function brumigmcreview_settings_banner() {
    $current_screen = function_exists('get_current_screen') ? get_current_screen() : null;

    // Only display on the custom plugin settings page.
    if (!$current_screen || $current_screen->id !== 'woocommerce_page_wc-gmc-reviews') {
        return;
    }

    $plugin_slug       = 'merchant-center-reviews-for-woocommerce';
    $agency_google_url = 'https://g.page/r/CWlhxVfko2b9EBM/review';
    $host              = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : 'undefined';
    $agency_url        = add_query_arg(
        array(
            'utm_source'   => 'wordpress',
            'utm_medium'   => 'extension',
            'utm_campaign' => 'gmc_reviews_badge',
            'utm_id'       => 'gmc_reviews_badge',
            'utm_content'  => $host,
        ),
        'https://www.brumisphere.com'
    );

    // Retrieve IDs if needed; fallback is the bundled image URL.
    $plugin_image_id = attachment_url_to_postid(plugins_url('assets/icon-256x256.jpg', __FILE__));
    ?>
    <div class="brumi-review-banner">
        <div class="responsive-block">
            <div class="left-column">
                <?php
                if ($plugin_image_id) {
                    echo wp_get_attachment_image(
                        $plugin_image_id,
                        'full',
                        false,
                        array(
                            'alt'   => esc_attr__('Plugin Image', 'merchant-center-reviews-for-woocommerce'),
                            'class' => 'brumi-plugin-image',
                        )
                    );
                } else {
                    echo '<img class="brumi-plugin-image" src="' . esc_url(plugins_url('assets/icon-256x256.jpg', __FILE__)) . '" alt="' . esc_attr__('Plugin Image', 'merchant-center-reviews-for-woocommerce') . '">';
                }
                ?>
                <div>
                    <h2 class="brumi-banner-h2">
                        <?php echo esc_html__('Enjoying Merchant Center Reviews for WooCommerce?', 'merchant-center-reviews-for-woocommerce'); ?>
                    </h2>
                    <p class="brumi-banner-p">
                        <?php
                        echo esc_html__(
                            'If you appreciate our plugin, please consider leaving a review to support Brumisphère, Webmarketing Agency from Bordeaux.',
                            'merchant-center-reviews-for-woocommerce'
                        );
                        echo ' ';
                        echo esc_html__(
                            'Your feedback helps us grow and improve the plugin.',
                            'merchant-center-reviews-for-woocommerce'
                        );
                        ?>
                    </p>
                    <div class="responsive-block brumi-responsive-block-content">
                        <a
                            class="brumi-review-btn"
                            title="Review extension on WordPress.org"
                            href="<?php echo esc_url('https://wordpress.org/support/plugin/' . $plugin_slug . '/reviews/#new-post'); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <?php echo esc_html__('Review extension on WordPress.org', 'merchant-center-reviews-for-woocommerce'); ?>
                        </a>
                        <a
                            class="brumi-review-btn"
                            title="Leave a Review on Google for the Brumisphère Team"
                            href="<?php echo esc_url($agency_google_url); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <?php echo esc_html__('Leave a review on Google', 'merchant-center-reviews-for-woocommerce'); ?>
                        </a>
                    </div>
                </div>
            </div>
            <div class="right-column">
                <a
                    class="brumi-banner-link"
                    title="Google Documentation"
                    href="<?php echo esc_url('https://support.google.com/merchants/topic/14628807'); ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <div class="brumi-link-with-icon">
                        <span class="dashicons dashicons-google"></span>
                        <?php echo esc_html__('Official Doc', 'merchant-center-reviews-for-woocommerce'); ?>
                    </div>
                </a>

                <a
                    class="brumi-banner-link"
                    title="Get support"
                    href="<?php echo esc_url('https://wordpress.org/support/plugin/' . $plugin_slug); ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <div class="brumi-link-with-icon">
                        <span class="dashicons dashicons-sos"></span>
                        <?php echo esc_html__('Get support', 'merchant-center-reviews-for-woocommerce'); ?>
                    </div>
                </a>

                <a
                    class="brumi-banner-link"
                    title="Reach out by email"
                    href="mailto:contact@brumisphere.com?subject=Contact%20-%20Merchant%20Center%20Reviews%20for%20WooCommerce%20WordPress%20Extension"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <div class="brumi-link-with-icon">
                        <span class="dashicons dashicons-email"></span>
                        <?php echo esc_html__('Send email', 'merchant-center-reviews-for-woocommerce'); ?>
                    </div>
                </a>

                <a
                    class="brumi-banner-link"
                    title="Visit our Web Agency Website"
                    href="<?php echo esc_url($agency_url); ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <div class="brumi-link-with-icon">
                        <?php
                        echo '<img class="brumi-agency-logo" src="' . esc_url(plugins_url('assets/ic-brumisphere.webp', __FILE__)) . '" alt="' . esc_attr__('Agency Logo', 'merchant-center-reviews-for-woocommerce') . '">';
                        echo esc_html__('Visit website', 'merchant-center-reviews-for-woocommerce');
                        ?>
                    </div>
                </a>
            </div>
        </div>
    </div>
    <?php
}
add_action('admin_notices', 'brumigmcreview_settings_banner');


/**
 * Enqueue admin CSS for the plugin settings page.
 */
function brumigmcreview_admin_enqueue_scripts($hook) {
    // Load our CSS only on the Google Merchant Center Reviews settings page.
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

    if ($hook === 'woocommerce_page_wc-gmc-reviews' || $page === 'wc-gmc-reviews') {
        wp_enqueue_style(
            'brumigmcreview-admin-css',
            plugins_url('assets/style.css', __FILE__),
            array(),
            BRUMIGMCREVIEW_VERSION . '-admin-layout-3'
        );
    }
}
add_action('admin_enqueue_scripts', 'brumigmcreview_admin_enqueue_scripts');


/**
 * Register plugin settings
 */
function brumigmcreview_settings_init() {

    add_settings_section(
        'gmc_reviews_main_section',
        __('Google Merchant ID', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_section_callback',
        'gmc_reviews_settings_group'
    );

    add_settings_field(
        'gmc_reviews_merchant_id',
        __('Google Merchant Center Merchant ID', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_merchant_id_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_main_section'
    );

    // Checkout opt-in settings
    register_setting('gmc_reviews_settings_group', 'gmc_reviews_opt_in_style', [
        'type' => 'string',
        'sanitize_callback' => 'brumigmcreview_sanitize_opt_in_style',
        'default' => 'CENTER_DIALOG',
    ]);

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_delivery_days', [
        'type' => 'integer',
        'sanitize_callback' => 'brumigmcreview_sanitize_delivery_days',
        'default' => 7,
    ]);

    add_settings_section(
        'gmc_reviews_optin_section',
        __('Checkout Opt-in Settings', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_section_callback',
        'gmc_reviews_settings_group'
    );

    add_settings_field(
        'gmc_reviews_opt_in_style',
        __('Opt-In Style', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_opt_in_style_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_optin_section'
    );

    add_settings_field(
        'gmc_reviews_delivery_days',
        __('Estimated Delivery Days', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_delivery_days_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_optin_section'
    );

    // Store widget / legacy badge display settings.
    register_setting('gmc_reviews_settings_group', 'gmc_reviews_badge_mode', [
        'type' => 'string',
        'sanitize_callback' => 'brumigmcreview_sanitize_badge_mode',
        'default' => 'store_widget',
    ]);

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_store_widget_position', [
        'type' => 'string',
        'sanitize_callback' => 'brumigmcreview_sanitize_store_widget_position',
        'default' => 'RIGHT_BOTTOM',
    ]);

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_store_widget_side_margin', [
        'type' => 'integer',
        'sanitize_callback' => 'brumigmcreview_sanitize_widget_margin',
        'default' => 36,
    ]);

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_store_widget_bottom_margin', [
        'type' => 'integer',
        'sanitize_callback' => 'brumigmcreview_sanitize_widget_margin',
        'default' => 36,
    ]);

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_store_widget_mobile_side_margin', [
        'type' => 'integer',
        'sanitize_callback' => 'brumigmcreview_sanitize_widget_margin',
        'default' => 16,
    ]);

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_store_widget_mobile_bottom_margin', [
        'type' => 'integer',
        'sanitize_callback' => 'brumigmcreview_sanitize_widget_margin',
        'default' => 46,
    ]);

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_legacy_badge_position', [
        'type' => 'string',
        'sanitize_callback' => 'brumigmcreview_sanitize_legacy_badge_position',
        'default' => 'INLINE',
    ]);

    // Keep the old 1.0.8 option registered for backwards-compatible sanitation.
    register_setting('gmc_reviews_settings_group', 'gmc_reviews_badge_position', [
        'type' => 'string',
        'sanitize_callback' => 'brumigmcreview_sanitize_badge_position',
        'default' => 'BOTTOM_RIGHT',
    ]);

    add_settings_section(
        'gmc_reviews_badge_section',
        __('Review Display: New Store Widget or Legacy Badge', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_section_callback',
        'gmc_reviews_settings_group'
    );

    add_settings_field(
        'gmc_reviews_badge_mode',
        __('Display Mode', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_badge_mode_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_badge_section'
    );

    add_settings_field(
        'gmc_reviews_store_widget_position',
        __('New Store Widget Position', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_store_widget_position_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_badge_section'
    );

    add_settings_field(
        'gmc_reviews_store_widget_margins',
        __('New Store Widget Margins', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_store_widget_margins_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_badge_section'
    );

    add_settings_field(
        'gmc_reviews_legacy_badge_position',
        __('Legacy Badge Placement', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_legacy_badge_position_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_badge_section'
    );

    add_settings_field(
        'gmc_reviews_badge_howto',
        __('How to choose', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_badge_howto_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_badge_section'
    );

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_merchant_id', [
        'type'              => 'string',
        'sanitize_callback' => 'brumigmcreview_sanitize_merchant_id',
        'default'           => '',
    ]);    

    // Google Tag Manager section
    register_setting('gmc_reviews_settings_group', 'gmc_reviews_gtm_enabled', [
        'type' => 'boolean',
        'sanitize_callback' => function($value) {
            return (bool) $value;
        },
        'default' => 0,
    ]);

    register_setting('gmc_reviews_settings_group', 'gmc_reviews_gtm_event_name', [
        'type' => 'string',
        'sanitize_callback' => 'brumigmcreview_sanitize_gtm_event_name',
        'default' => 'gmc_optin_review',
    ]);

    add_settings_section(
        'gmc_reviews_gtm_section',
        __('Google Tag Manager Integration', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_section_callback',
        'gmc_reviews_settings_group'
    );

    add_settings_field(
        'gmc_reviews_gtm_enabled',
        __('Enable Google Tag Manager Integration', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_gtm_enabled_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_gtm_section'
    );

    add_settings_field(
        'gmc_reviews_gtm_event_name',
        __('Google Tag Manager Event Name', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_gtm_event_name_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_gtm_section'
    );

    // Register the debug mode setting
    register_setting('gmc_reviews_settings_group', 'brumigmcreview_debug_mode', [
        'type'              => 'boolean',
        'sanitize_callback' => function($value) {
            return (bool) $value;
        },
        'default'           => false,
    ]);
    add_settings_field(
        'brumigmcreview_debug_mode',
        __('Enable Debug Mode', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_debug_mode_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_main_section'
    );    

    // Script placement setting
    register_setting('gmc_reviews_settings_group', 'gmc_reviews_script_placement', [
        'type' => 'string',
        'sanitize_callback' => 'brumigmcreview_sanitize_script_placement',
        'default' => 'footer',
    ]);

    add_settings_field(
        'gmc_reviews_script_placement',
        __('Script Placement', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_script_placement_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_main_section'
    );

    // Optin Count Display
    /*add_settings_field(
        'brumigmcreview_optin_count_display',
        __('Opt-in Count Statistics', 'merchant-center-reviews-for-woocommerce'),
        'brumigmcreview_optin_count_display_field',
        'gmc_reviews_settings_group',
        'gmc_reviews_main_section'
    );*/
}
add_action('admin_init', 'brumigmcreview_settings_init');

/**
 * Settings Section Callback
 */

function brumigmcreview_section_callback($args) {
    if ($args['id'] === 'gmc_reviews_optin_section') {
        echo '<p>' . esc_html(__('Configure the Google Customer Reviews checkout opt-in shown on valid WooCommerce order confirmation pages. You can control the opt-in style, estimated delivery days, and optional Google Tag Manager/dataLayer event.', 'merchant-center-reviews-for-woocommerce')) . '</p>';
    } elseif ($args['id'] === 'gmc_reviews_main_section') {
        echo '<p>' . esc_html(__('Enter your Google Merchant Center Merchant ID. You can find this ID in your Google Merchant Center account under Settings > Account Settings in top right corner.', 'merchant-center-reviews-for-woocommerce')) . '</p>';
    } elseif ($args['id'] === 'gmc_reviews_badge_section') {
       echo '<p>' . esc_html(__('Choose one display mode first, then configure only the matching settings below. Use the new Google store widget for the current floating widget integration, or use the legacy badge only when you need the old inline shortcode or old floating badge behavior.', 'merchant-center-reviews-for-woocommerce')) . '</p>';
    }
}

/**
 * Field Callbacks
 */
function brumigmcreview_merchant_id_field() {
    $merchant_id = brumigmcreview_sanitize_merchant_id(get_option('gmc_reviews_merchant_id', ''));
    echo '<input type="text" id="gmc_reviews_merchant_id" name="gmc_reviews_merchant_id" value="' . esc_attr($merchant_id) . '" />';
}

function brumigmcreview_opt_in_style_field() {
    $opt_in_style = brumigmcreview_sanitize_opt_in_style(get_option('gmc_reviews_opt_in_style', 'CENTER_DIALOG'));
    $styles = brumigmcreview_allowed_opt_in_styles();
    echo '<select id="gmc_reviews_opt_in_style" name="gmc_reviews_opt_in_style">';
    foreach ($styles as $value => $label) {
        echo '<option value="' . esc_attr($value) . '" ' . selected($opt_in_style, $value, false) . '>' . esc_html($value) . '</option>';
    }
    echo '</select>';
    echo '<p>' . esc_html(__('Indicate how the opt-in dialog box is displayed. Choose from the following values:', 'merchant-center-reviews-for-woocommerce')) . '</p>';
    echo '<ul>';
    foreach ($styles as $value => $label) {
        echo '<li><strong>' . esc_html($value) . '</strong>: ' . esc_html($label) . '</li>';
    }
    echo '</ul>';
    echo '<p>' . esc_html(__('The default value is "CENTER_DIALOG".', 'merchant-center-reviews-for-woocommerce')) . '</p>';
}

function brumigmcreview_delivery_days_field() {
    $delivery_days = brumigmcreview_sanitize_delivery_days(get_option('gmc_reviews_delivery_days', 7));
    echo '<input type="number" id="gmc_reviews_delivery_days" name="gmc_reviews_delivery_days" value="' . esc_attr($delivery_days) . '" min="1" />';
    echo '<p>' . esc_html(__('Specify the number of days after the order when the estimated delivery date will be calculated. For example, set this to "7" for one week. This will be used to estimate the delivery date for the customer\'s reviews request.', 'merchant-center-reviews-for-woocommerce')) . '</p>';
}

function brumigmcreview_gtm_enabled_field() {
    $enabled = get_option('gmc_reviews_gtm_enabled', 0);
    echo '<input type="hidden" name="gmc_reviews_gtm_enabled" value="0" />';
    echo '<label for="gmc_reviews_gtm_enabled">';
    echo '<input type="checkbox" id="gmc_reviews_gtm_enabled" name="gmc_reviews_gtm_enabled" value="1" ' . checked(1, $enabled, false) . ' />';
    echo esc_html(__('Enable Google Tag Manager/dataLayer event for review opt-in tracking.', 'merchant-center-reviews-for-woocommerce'));
    echo '</label>';
}

function brumigmcreview_gtm_event_name_field() {
    $event_name = brumigmcreview_sanitize_gtm_event_name(get_option('gmc_reviews_gtm_event_name', 'gmc_optin_review'));
    echo '<input type="text" id="gmc_reviews_gtm_event_name" name="gmc_reviews_gtm_event_name" value="' . esc_attr($event_name) . '" />';
    echo '<p>' . esc_html(__('Set the event name for Google Tag Manager.', 'merchant-center-reviews-for-woocommerce')) . '</p>';
}

function brumigmcreview_badge_mode_field() {
    $mode  = brumigmcreview_get_badge_mode();
    $modes = brumigmcreview_allowed_display_modes();

    echo '<select id="gmc_reviews_badge_mode" name="gmc_reviews_badge_mode">';
    foreach ($modes as $value => $label) {
        echo '<option value="' . esc_attr($value) . '" ' . selected($mode, $value, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select>';

    echo '<p class="description">' . esc_html__('Recommended: New Google store widget. Choose Legacy badge only if you specifically need the old inline shortcode or old badge rendering.', 'merchant-center-reviews-for-woocommerce') . '</p>';
}

function brumigmcreview_store_widget_position_field() {
    $position  = brumigmcreview_get_store_widget_position_setting();
    $positions = brumigmcreview_allowed_store_widget_positions();

    echo '<select id="gmc_reviews_store_widget_position" name="gmc_reviews_store_widget_position">';
    foreach ($positions as $value => $label) {
        echo '<option value="' . esc_attr($value) . '" ' . selected($position, $value, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select>';

    echo '<p class="description">' . esc_html__('Used only when Display Mode is New Google store widget. Google documents bottom-right as the default and bottom-left as the alternate floating position.', 'merchant-center-reviews-for-woocommerce') . '</p>';
}

function brumigmcreview_store_widget_margins_field() {
    $description_id = 'gmc_reviews_store_widget_margins_description';
    $fields = array(
        'gmc_reviews_store_widget_side_margin' => array(
            'label' => __('Desktop side margin', 'merchant-center-reviews-for-woocommerce'),
            'value' => brumigmcreview_sanitize_widget_margin(get_option('gmc_reviews_store_widget_side_margin', 36)),
            'default' => 36,
            'help' => __('Distance from the left or right edge on desktop screens.', 'merchant-center-reviews-for-woocommerce'),
        ),
        'gmc_reviews_store_widget_bottom_margin' => array(
            'label' => __('Desktop bottom margin', 'merchant-center-reviews-for-woocommerce'),
            'value' => brumigmcreview_sanitize_widget_margin(get_option('gmc_reviews_store_widget_bottom_margin', 36)),
            'default' => 36,
            'help' => __('Distance from the bottom edge on desktop screens.', 'merchant-center-reviews-for-woocommerce'),
        ),
        'gmc_reviews_store_widget_mobile_side_margin' => array(
            'label' => __('Mobile side margin', 'merchant-center-reviews-for-woocommerce'),
            'value' => brumigmcreview_sanitize_widget_margin(get_option('gmc_reviews_store_widget_mobile_side_margin', 16)),
            'default' => 16,
            'help' => __('Distance from the left or right edge on mobile screens.', 'merchant-center-reviews-for-woocommerce'),
        ),
        'gmc_reviews_store_widget_mobile_bottom_margin' => array(
            'label' => __('Mobile bottom margin', 'merchant-center-reviews-for-woocommerce'),
            'value' => brumigmcreview_sanitize_widget_margin(get_option('gmc_reviews_store_widget_mobile_bottom_margin', 46)),
            'default' => 46,
            'help' => __('Distance from the bottom edge on mobile screens.', 'merchant-center-reviews-for-woocommerce'),
        ),
    );

    echo '<div class="brumigmcreview-margin-grid" aria-describedby="' . esc_attr($description_id) . '">';

    foreach ($fields as $name => $field) {
        echo '<div class="brumigmcreview-margin-row">';
    
        echo '<div class="brumigmcreview-margin-label">';
        echo '<label for="' . esc_attr($name) . '">' . esc_html($field['label']) . '</label>';
        echo '</div>';
    
        echo '<div class="brumigmcreview-margin-control">';
        echo '<input class="small-text" type="number" min="0" max="300" step="1" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" value="' . esc_attr($field['value']) . '" />';
        echo ' <span class="brumigmcreview-margin-unit">' . esc_html__('px', 'merchant-center-reviews-for-woocommerce') . '</span>';
        echo '<p class="description">' . esc_html($field['help']) . ' ' . sprintf(
            /* translators: %d: default margin value in pixels. */
            esc_html__('Default: %d px.', 'merchant-center-reviews-for-woocommerce'),
            absint($field['default'])
        ) . '</p>';
        echo '</div>';
    
        echo '</div>';
    }
    
    echo '</div>';
    echo '<p id="' . esc_attr($description_id) . '" class="description brumigmcreview-margin-note">' . esc_html__('Used only by the new Google store widget. Leave the default values unless the widget overlaps your theme, chat button, cookie banner, or accessibility controls.', 'merchant-center-reviews-for-woocommerce') . '</p>';
}

function brumigmcreview_legacy_badge_position_field() {
    $position  = brumigmcreview_get_legacy_badge_position_setting();
    $positions = brumigmcreview_allowed_legacy_badge_positions();

    echo '<select id="gmc_reviews_legacy_badge_position" name="gmc_reviews_legacy_badge_position">';
    foreach ($positions as $value => $label) {
        echo '<option value="' . esc_attr($value) . '" ' . selected($position, $value, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select>';

    echo '<p class="description">' . esc_html__('Used only when Display Mode is Legacy Google Customer Reviews badge. For inline placement, add the shortcode [gmc_review_badge] to a page, post, widget, or template area.', 'merchant-center-reviews-for-woocommerce') . '</p>';
}

function brumigmcreview_badge_howto_field() {
    $store_widget_url = 'https://support.google.com/merchants/answer/14632921?hl=en';
    $optin_url        = 'https://support.google.com/merchants/answer/14629205?hl=en';
    ?>
    <div class="brumigmcreview-help-box">
        <p><strong><?php esc_html_e('New store widget mode', 'merchant-center-reviews-for-woocommerce'); ?></strong></p>
        <ol>
            <li><?php esc_html_e('Choose "New Google store widget" in Display Mode.', 'merchant-center-reviews-for-woocommerce'); ?></li>
            <li><?php esc_html_e('Choose Bottom right or Bottom left. The new widget is a floating widget; Google does not document an inline shortcode placement for it.', 'merchant-center-reviews-for-woocommerce'); ?></li>
            <li><?php esc_html_e('Adjust margins only if the widget overlaps another fixed element on your site.', 'merchant-center-reviews-for-woocommerce'); ?></li>
            <li><?php esc_html_e('Make sure your theme outputs a normal HTML5 doctype. Most modern WordPress themes already do this.', 'merchant-center-reviews-for-woocommerce'); ?></li>
        </ol>
        <p><strong><?php esc_html_e('Legacy badge mode', 'merchant-center-reviews-for-woocommerce'); ?></strong></p>
        <ol>
            <li><?php esc_html_e('Choose "Legacy Google Customer Reviews badge" only if you need the old badge behavior.', 'merchant-center-reviews-for-woocommerce'); ?></li>
            <li><?php esc_html_e('For inline placement, select the inline shortcode option and add [gmc_review_badge] where the badge should appear.', 'merchant-center-reviews-for-woocommerce'); ?></li>
            <li><?php esc_html_e('For the old floating badge, select bottom-right or bottom-left under Legacy Badge Placement.', 'merchant-center-reviews-for-woocommerce'); ?></li>
        </ol>
        <p>
            <a href="<?php echo esc_url($store_widget_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open Google store widget instructions', 'merchant-center-reviews-for-woocommerce'); ?></a>
            <?php echo esc_html__(' | ', 'merchant-center-reviews-for-woocommerce'); ?>
            <a href="<?php echo esc_url($optin_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open Google checkout opt-in instructions', 'merchant-center-reviews-for-woocommerce'); ?></a>
        </p>
    </div>
    <?php
}

/**
 * Shortcode for inline badge option
 */
function brumigmcreview_display_badge() {
    $mode     = brumigmcreview_get_badge_mode();
    $position = brumigmcreview_get_legacy_badge_position_setting();

    if ($mode !== 'legacy_badge' || $position !== 'INLINE') {
        return '';
    }

    $merchant_id = brumigmcreview_sanitize_merchant_id(get_option('gmc_reviews_merchant_id', ''));
    if (empty($merchant_id)) {
        return '';
    }

    // Google has not documented an inline placement for the new store widget.
    // Keep the legacy Customer Reviews badge only for shortcode users.
    wp_enqueue_script('google-platform', 'https://apis.google.com/js/platform.js', array(), null, true);
    wp_enqueue_script('brumigmcreview-badge', plugins_url('assets/badge.js', __FILE__), array('google-platform'), BRUMIGMCREVIEW_VERSION, true);

    wp_localize_script('brumigmcreview-badge', 'brumigmcreviewBadgeData', array(
        'mode'         => 'legacy_badge',
        'merchant_id'  => $merchant_id,
        'position'     => 'INLINE',
        'container_id' => 'gmc-badge',
    ));

    return '<div id="gmc-badge" class="gmc-review-badge"></div>';
}
add_shortcode('gmc_review_badge', 'brumigmcreview_display_badge');


// Debug mode settings field
function brumigmcreview_debug_mode_field() {
    $debug_mode = get_option('brumigmcreview_debug_mode', false);
    // Hidden field to ensure the value is sent even when unchecked
    echo '<input type="hidden" name="brumigmcreview_debug_mode" value="0" />';
    echo '<input type="checkbox" id="brumigmcreview_debug_mode" name="brumigmcreview_debug_mode" value="1" ' . checked(1, $debug_mode, false) . ' />';
    echo '<label for="brumigmcreview_debug_mode">' . esc_html__('Enable Debug Mode', 'merchant-center-reviews-for-woocommerce') . '</label>';
}


/**
 * Plugin Action Links
 */
function brumigmcreview_plugin_action_links($links) {
    $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=wc-gmc-reviews')) . '">' . esc_html__('Settings', 'merchant-center-reviews-for-woocommerce') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'brumigmcreview_plugin_action_links');


/**
 * Admin Menu
 */
function brumigmcreview_menu() {
    if (!brumigmcreview_is_woocommerce_ready()) {
        return;
    }

    add_submenu_page(
        'woocommerce',
        __('Google Merchant Center Reviews', 'merchant-center-reviews-for-woocommerce'),
        __('Google Merchant Center Reviews', 'merchant-center-reviews-for-woocommerce'),
        'manage_options',
        'wc-gmc-reviews',
        'brumigmcreview_settings_page'
    );
}
add_action('admin_menu', 'brumigmcreview_menu');

function brumigmcreview_settings_page() {
    if (!empty($_POST)) {
        // Security check
        if (!isset($_POST['brumigmcreview_nonce_field'])) {
            wp_die(esc_html__('Security check failed. Please try again.', 'merchant-center-reviews-for-woocommerce'));
        }
        $nonce = sanitize_text_field(wp_unslash($_POST['brumigmcreview_nonce_field']));
        if (!wp_verify_nonce($nonce, 'brumigmcreview_nonce')) {
            wp_die(esc_html__('Security check failed. Please try again.', 'merchant-center-reviews-for-woocommerce'));
        }
    }
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <p>
            <?php 
            echo sprintf(
                esc_html__(
                    'Before you start, please activate the option on Google Merchant Center (%1$sdocs%2$s) and verify eligibility for the %3$scheckout opt-in form%4$s and %5$sstore widget%6$s.', 
                    'merchant-center-reviews-for-woocommerce'
                ),
                '<a target="_blank" rel="noopener noreferrer" href="' . esc_url('https://support.google.com/merchants/answer/14628991') . '" title="Google Customer Reviews basics docs">',
                '</a>',
                '<a target="_blank" rel="noopener noreferrer" href="' . esc_url('https://support.google.com/merchants/answer/14629205') . '" title="Google Customer Reviews forms opt-in docs">',
                '</a>',
                '<a target="_blank" rel="noopener noreferrer" href="' . esc_url('https://support.google.com/merchants/answer/14632921') . '" title="Google Customer Reviews store widget docs">',
                '</a>'
            ); 
            ?>
        </p>
        <form action="options.php" method="post">
            <?php
            settings_fields('gmc_reviews_settings_group');
            do_settings_sections('gmc_reviews_settings_group');
            wp_nonce_field('brumigmcreview_nonce', 'brumigmcreview_nonce_field');
            submit_button();
            ?>
        </form>
    </div>
    <?php
}


/**
 * Clean up settings on uninstall
 */
function brumigmcreview_cleanup() {
    delete_option('gmc_reviews_merchant_id');
    delete_option('gmc_reviews_opt_in_style');
    delete_option('gmc_reviews_delivery_days');
    delete_option('gmc_reviews_gtm_enabled');
    delete_option('gmc_reviews_gtm_event_name');
    delete_option('gmc_reviews_badge_position');
    delete_option('gmc_reviews_badge_mode');
    delete_option('gmc_reviews_store_widget_position');
    delete_option('gmc_reviews_store_widget_side_margin');
    delete_option('gmc_reviews_store_widget_bottom_margin');
    delete_option('gmc_reviews_store_widget_mobile_side_margin');
    delete_option('gmc_reviews_store_widget_mobile_bottom_margin');
    delete_option('gmc_reviews_legacy_badge_position');
    delete_option('brumigmcreview_debug_mode');
    delete_option('brumigmcreview_optin_count');
    delete_option('gmc_reviews_script_placement');
}
register_uninstall_hook(__FILE__, 'brumigmcreview_cleanup');



/**
 * Admin notice if WooCommerce becomes unavailable after activation.
 */
function brumigmcreview_woocommerce_missing_notice() {
    if (!is_admin() || brumigmcreview_is_woocommerce_ready()) {
        return;
    }

    if (!current_user_can('activate_plugins')) {
        return;
    }

    echo '<div class="notice notice-error"><p>' . esc_html__('Merchant Center Reviews for WooCommerce requires WooCommerce to be installed and active.', 'merchant-center-reviews-for-woocommerce') . '</p></div>';
}
add_action('admin_notices', 'brumigmcreview_woocommerce_missing_notice');

/**
 * Admin notice if Merchant ID is missing
 */
function brumigmcreview_admin_notices() {
    if (!is_admin()) {
        return;
    }
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'woocommerce_page_wc-gmc-reviews') {
        return;
    }
    $merchant_id = get_option('gmc_reviews_merchant_id', '');
    if (empty($merchant_id)) {
        $settings_link = admin_url('admin.php?page=wc-gmc-reviews');
        echo '<div class="notice notice-warning is-dismissible">
            <p>' . esc_html__('Google Merchant Center ID is missing. Please set it in the ', 'merchant-center-reviews-for-woocommerce') . 
            '<a href="' . esc_url($settings_link) . '">' . esc_html__('plugin settings', 'merchant-center-reviews-for-woocommerce') . '</a>.</p>
        </div>';
    }
}
add_action('admin_notices', 'brumigmcreview_admin_notices');


/**
 * Enqueue scripts for Google Merchant Center review and opt-in,
 * building product identifier data automatically per Google guidelines.
 */
function brumigmcreview_enqueue_scripts() {

    if (!brumigmcreview_is_woocommerce_ready() || !function_exists('is_order_received_page')) {
        return;
    }

    $merchant_id = brumigmcreview_sanitize_merchant_id(get_option('gmc_reviews_merchant_id', ''));
    if (empty($merchant_id)) {
        return; // Do not enqueue if Merchant ID is missing.
    }

    $script_placement = brumigmcreview_sanitize_script_placement(get_option('gmc_reviews_script_placement', 'footer'));
    $in_footer        = ($script_placement === 'footer');

    // Display logic: new Google store widget or legacy Google Customer Reviews badge.
    $display_mode = brumigmcreview_get_badge_mode();

    if ($display_mode === 'store_widget') {
        // Google's current badge replacement is the store widget and should be loaded in the document head.
        wp_enqueue_script('google-merchant-widget', 'https://www.gstatic.com/shopping/merchant/merchantwidget.js', array(), null, false);
        wp_enqueue_script('brumigmcreview-badge', plugins_url('assets/badge.js', __FILE__), array('google-merchant-widget'), BRUMIGMCREVIEW_VERSION, false);

        $widget_data = array_merge(
            array(
                'mode'     => 'store_widget',
                'position' => brumigmcreview_get_store_widget_position_setting(),
            ),
            brumigmcreview_get_store_widget_margin_options()
        );

        wp_localize_script('brumigmcreview-badge', 'brumigmcreviewBadgeData', $widget_data);
    } elseif ($display_mode === 'legacy_badge') {
        $legacy_position = brumigmcreview_get_legacy_badge_position_setting();

        if (in_array($legacy_position, array('BOTTOM_RIGHT', 'BOTTOM_LEFT'), true)) {
            wp_enqueue_script('google-platform', 'https://apis.google.com/js/platform.js', array(), null, $in_footer);
            wp_enqueue_script('brumigmcreview-badge', plugins_url('assets/badge.js', __FILE__), array('google-platform'), BRUMIGMCREVIEW_VERSION, $in_footer);

            wp_localize_script('brumigmcreview-badge', 'brumigmcreviewBadgeData', array(
                'mode'        => 'legacy_badge',
                'merchant_id' => $merchant_id,
                'position'    => $legacy_position,
            ));
        }
    }

    // On the Thank You (order-received) page, enqueue the opt-in script.
    if (!is_order_received_page()) {
        return;
    }

    $order_id = absint(get_query_var('order-received'));
    $order    = wc_get_order($order_id);

    if (!$order) {
        return;
    }

    $order_key = isset($_GET['key']) ? wc_clean(wp_unslash($_GET['key'])) : '';
    if (empty($order_key) || !hash_equals((string) $order->get_order_key(), (string) $order_key)) {
        return;
    }

    $email_address = sanitize_email($order->get_billing_email());
    $user_country  = sanitize_text_field($order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country());

    if (empty($email_address) || empty($user_country)) {
        return;
    }

    $delivery_days = brumigmcreview_sanitize_delivery_days(get_option('gmc_reviews_delivery_days', 7));
    $opt_in_style  = brumigmcreview_sanitize_opt_in_style(get_option('gmc_reviews_opt_in_style', 'CENTER_DIALOG'));
    $delivery_date = gmdate('Y-m-d', strtotime('+' . $delivery_days . ' days'));
    $skus          = array();

    // Loop through order items and include product GTIN data only when a valid GTIN is available.
    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        $gtin    = brumigmcreview_get_product_gtin($product);

        if (!empty($gtin)) {
            $skus[] = array('gtin' => $gtin);
        }
    }

    wp_enqueue_script('google-platform', 'https://apis.google.com/js/platform.js', array(), null, $in_footer);
    wp_add_inline_script('google-platform', 'if (typeof gapi !== "undefined" && typeof gapi.load === "function") { gapi.load("surveyoptin", function() {}); }', 'after');
    wp_enqueue_script('brumigmcreview-optin', plugins_url('assets/optin.js', __FILE__), array('google-platform'), BRUMIGMCREVIEW_VERSION, $in_footer);

    // Localize data for the opt-in script.
    wp_localize_script('brumigmcreview-optin', 'brumigmcreviewData', array(
        'merchant_id'             => $merchant_id,
        'order_id'                => $order_id,
        'email'                   => $email_address,
        'delivery_country'        => $user_country,
        'estimated_delivery_date' => $delivery_date,
        'products'                => $skus,
        'opt_in_style'            => $opt_in_style,
    ));

    // GTM/dataLayer event logic (if enabled).
    if (get_option('gmc_reviews_gtm_enabled', false)) {
        wp_enqueue_script('brumigmcreview-gtm-event', plugins_url('assets/gtm-event.js', __FILE__), array(), BRUMIGMCREVIEW_VERSION, $in_footer);

        $order_items = array();
        foreach ($order->get_items() as $item) {
            $product       = $item->get_product();
            $order_items[] = array(
                'product_id'  => $product ? $product->get_id() : '',
                'sku'         => $product ? $product->get_sku() : '',
                'quantity'    => $item->get_quantity(),
                'total_price' => wc_format_decimal($item->get_total(), 2),
            );
        }

        wp_localize_script('brumigmcreview-gtm-event', 'brumigmcreviewGTMData', array(
            'event_name'       => brumigmcreview_sanitize_gtm_event_name(get_option('gmc_reviews_gtm_event_name', 'gmc_optin_review')),
            'order_total'      => wc_format_decimal($order->get_total(), 2),
            'currency'         => $order->get_currency(),
            'shipping_country' => $order->get_shipping_country(),
            'order_id'         => $order->get_order_number(),
            'item_count'       => $order->get_item_count(),
            'order_items'      => $order_items,
        ));
    }
}
add_action( 'wp_enqueue_scripts', 'brumigmcreview_enqueue_scripts' );

/**
 * Debug/utility functions (optional)
 */
function brumigmcreview_log_event($message) {
    if (get_option('brumigmcreview_debug_mode', false) && function_exists('wc_get_logger')) {
        wc_get_logger()->info('[brumigmcreview] ' . $message, ['source' => 'brumigmcreview']);
    }
}

function brumigmcreview_get_currency() {
    return function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '';
}

function brumigmcreview_get_locale() {
    return get_locale();
}

function brumigmcreview_should_render_optin($show_optin) {
    return apply_filters('brumigmcreview_should_render_optin', $show_optin);
}

function brumigmcreview_modify_google_payload($payload) {
    return apply_filters('brumigmcreview_modify_google_payload', $payload);
}

function brumigmcreview_track_optin_display() {
    $count = get_option('brumigmcreview_optin_count', 0);
    update_option('brumigmcreview_optin_count', $count + 1);
}

function brumigmcreview_get_optin_count() {
    return get_option('brumigmcreview_optin_count', 0);
}

/**
 * Render the script placement field
 */
function brumigmcreview_script_placement_field() {
    $placement = brumigmcreview_sanitize_script_placement(get_option('gmc_reviews_script_placement', 'footer'));
    ?>
    <select name="gmc_reviews_script_placement" id="gmc_reviews_script_placement">
        <option value="footer" <?php selected($placement, 'footer'); ?>><?php esc_html_e('Footer (Recommended)', 'merchant-center-reviews-for-woocommerce'); ?></option>
        <option value="header" <?php selected($placement, 'header'); ?>><?php esc_html_e('Header', 'merchant-center-reviews-for-woocommerce'); ?></option>
    </select>
    <p class="description">
        <?php esc_html_e('Choose where to place the Google review scripts. Footer placement can improve page loading times but might not work on all sites. Header placement ensures maximum compatibility but may slightly impact initial page load.', 'merchant-center-reviews-for-woocommerce'); ?>
    </p>
    <?php
}

/**
 * Render the optin count display field
 */
function brumigmcreview_optin_count_display_field() {
    $optin_count = get_option('brumigmcreview_optin_count', 0);
    ?>
    <div class="brumigmcreview-optin-stats">
        <p class="optin-count">
            <strong><?php echo esc_html($optin_count); ?></strong>
            <?php esc_html_e('customers have been shown the review opt-in dialog', 'merchant-center-reviews-for-woocommerce'); ?>
        </p>
        <p class="description">
            <?php esc_html_e('This counter shows how many times the Google review opt-in dialog has been displayed to customers. It helps track the potential review collection opportunities.', 'merchant-center-reviews-for-woocommerce'); ?>
        </p>
    </div>
    <?php
}