<?php

/**
 * Plugin Name:       Dewebkiller Store Style Customizer for WooCommerce
 * Plugin URI:        https://dewebkiller.com/
 * Description:       Easily customize the color and style of your default WooCommerce store.
 * Requires at least: 6.0
 * Tested up to:      7.0
 * Requires Plugins:  woocommerce
 * Requires PHP:      8.0
 * Version:           1.2
 * Author:            Dewebkiller
 * Author URI:        https://niresh.com.np/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dewebkiller-store-style-customizer
 * WC requires at least: 9.0
 * WC tested up to:   9.0
 */

if (!defined('ABSPATH')) {
  exit;
}

/**
 * Plugin Constants
 * Prefixed with DEWESTST (Dewebkiller Store Style Customizer)
 */
define('DEWESTST_VERSION', '1.0.0');
define('DEWESTST_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DEWESTST_PLUGIN_URL', plugin_dir_url(__FILE__));

// Load additional OOP components
require_once DEWESTST_PLUGIN_DIR . 'includes/class-dewestst-customizer.php';
new DEWESTST_Customizer();


// Declare compatibility with WooCommerce custom order tables (HPOS)
add_action('before_woocommerce_init', function () {
  if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
    \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
  }
});

/**
 * Enqueue quantity buttons frontend scripts and styles on single product page
 */
add_action('wp_enqueue_scripts', function () {
  if (is_product()) {
    wp_enqueue_style(
      'dewestst-qty-style',
      DEWESTST_PLUGIN_URL . 'assets/css/quantity.css',
      array(),
      DEWESTST_VERSION
    );

    wp_enqueue_script(
      'dewestst-qty-buttons',
      DEWESTST_PLUGIN_URL . 'assets/js/quantity.js',
      ['jquery', 'wc-add-to-cart-variation'],
      DEWESTST_VERSION,
      true
    );
  }
});
// ---- SETTINGS TAB ----

/**
 * Add a custom "Style Switcher" tab to WooCommerce settings pages array.
 *
 * @param array $tabs Existing WooCommerce settings tabs.
 * @return array Updated settings tabs array containing dewestst_style_switcher.
 */
add_filter('woocommerce_settings_tabs_array', 'dewestst_add_settings_tab', 9999);
function dewestst_add_settings_tab($tabs)
{
  $tabs['dewestst_style_switcher'] = __('Style Switcher', 'dewebkiller-store-style-customizer');
  return $tabs;
}

// ---- REGISTER SETTINGS ----

/**
 * Render settings fields on the WooCommerce settings tab screen.
 */
add_action('woocommerce_settings_tabs_dewestst_style_switcher', 'dewestst_settings_tab');
function dewestst_settings_tab()
{
  if (!current_user_can('manage_woocommerce')) {
    wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'dewebkiller-store-style-customizer'));
  }
  woocommerce_admin_fields(dewestst_get_settings());
}

/**
 * Save style customizer settings when form options are updated.
 */
add_action('woocommerce_update_options_dewestst_style_switcher', 'dewestst_update_settings');
function dewestst_update_settings()
{
  if (!current_user_can('manage_woocommerce')) {
    wp_die(esc_html__('You do not have sufficient permissions to save these settings.', 'dewebkiller-store-style-customizer'));
  }

  check_admin_referer('woocommerce-settings');

  woocommerce_update_options(dewestst_get_settings());
}

/**
 * Retrieve configuration array defining customizer settings layout and fields.
 *
 * @return array Settings fields description list.
 */
function dewestst_get_settings()
{
  return apply_filters('dewestst_style_switcher_settings', array(

    array(
      'type' => 'title',
      'id' => 'dewestst_manual_fields_wrapper_start',
      'class' => '',
    ),

    array(
      'title' => __('Use Preset Theme', 'dewebkiller-store-style-customizer'),
      'desc' => __('Enable to use a pre-defined theme.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_use_preset',
      'type' => 'checkbox',
      'default' => 'no',
      'desc_tip' => false,
    ),

    // Preset Section
    array(
      'type' => 'sectionstart',
      'id' => 'dewestst_preset_section',
      'class' => 'dewestst-show-if-preset-enabled',
    ),

    array(
      'title' => __('Select Preset Theme', 'dewebkiller-store-style-customizer'),
      'desc' => __('Choose a pre-designed theme pack.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_style_preset',
      'class' => 'dewestst-show-if-preset-enabled ',
      'type' => 'select',
      'options' => array(
        'default' => __('Default Violet', 'dewebkiller-store-style-customizer'),
        'blue' => __('Modern Blue', 'dewebkiller-store-style-customizer'),
        'green' => __('Nature Green', 'dewebkiller-store-style-customizer'),
      ),
      'default' => 'default',
    ),

    array(
      'type' => 'sectionend',
      'id' => 'dewestst_toggle_section_end'
    ),

    array(
      'type' => 'title',
      'id' => 'dewestst_primary_color_section_start',
      'class' => 'dewestst-hide-if-preset-enabled', // Hidden if preset ON
    ),
    array(
      'title' => __('Primary Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Change primary color used across WooCommerce elements.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_primary_color',
      'type' => 'color',
      'default' => '#800080',
      'class' => 'dewestst-hide-if-preset-enabled ', // Applied to input
    ),
    array(
      'title' => __('Hover Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Change hover color used across WooCommerce elements.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_hover_color',
      'type' => 'color',
      'default' => '#ff4848',
      'class' => 'dewestst-hide-if-preset-enabled ', // Applied to input
    ),
    array(
      'type' => 'sectionend',
      'id' => 'dewestst_primary_color_section_end'
    ),
    array(
      'type' => 'title',
      'id' => 'dewestst_radius_typography_section_start',
      'class' => 'dewestst-hide-if-preset-enabled', // Hidden if preset ON
    ),
    array(
      'title' => __('Button Border Radius', 'dewebkiller-store-style-customizer'),
      'desc' => __('Set border radius for buttons (e.g., 4).', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_button_radius',
      'type' => 'number',
      'default' => 4,
      'custom_attributes' => array('min' => 0, 'max' => 50),
      'class' => 'dewestst-hide-if-preset-enabled',
    ),
    array(
      'title' => __('Typography (Font Family)', 'dewebkiller-store-style-customizer'),
      'desc' => __('Enter font family name (e.g., "Open Sans", sans-serif).', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_font_family',
      'type' => 'text',
      'default' => '"Open Sans", sans-serif',
      'class' => 'dewestst-hide-if-preset-enabled',
    ),
    array(
      'type' => 'sectionend',
      'id' => 'dewestst_radius_typography_section_end',
    ),

    array(
      'title' => __('Sale Badge', 'dewebkiller-store-style-customizer'),
      'type' => 'title',
      'id' => 'dewestst_sale_badge_start',
      'class' => 'dewestst-hide-if-preset-enabled',
    ),
    array(
      'title' => __('Background Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Background color of the sale badge.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_sale_badge_bg',
      'type' => 'color',
      'default' => '#800080',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Border Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Border color of the sale badge.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_sale_badge_border_color',
      'type' => 'color',
      'default' => '#800080',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Button Text Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Text color of the sale badge.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_sale_badge_text_color',
      'type' => 'color',
      'default' => '#ffffff',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Hover Background', 'dewebkiller-store-style-customizer'),
      'desc' => __('Background color of the sale badge on hover.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_sale_badge_hover_bg',
      'type' => 'color',
      'default' => '#800080',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Hover Text Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Text color of the sale badge on hover.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_sale_badge_hover_color',
      'type' => 'color',
      'default' => '#ffffff',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Font Size', 'dewebkiller-store-style-customizer'),
      'desc' => __('Font size for the sale badge (px).', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_sale_badge_font_size',
      'type' => 'number',
      'default' => 14,
      'custom_attributes' => array('min' => 8, 'max' => 30),
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Font Weight', 'dewebkiller-store-style-customizer'),
      'desc' => __('Font weight for the sale badge (e.g., bold, normal, 600).', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_sale_badge_font_weight',
      'type' => 'text',
      'default' => 'bold',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),

    array(
      'type' => 'sectionend',
      'id' => 'dewestst_sale_badge_end',
    ),


    array(
      'title' => __('Quantity Button Style', 'dewebkiller-store-style-customizer'),
      'type' => 'title',
      'id' => 'dewestst_qty_section_start',
    ),
    array(
      'title' => __('Border Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Border color of the quantity pill.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_qty_border_color',
      'type' => 'color',
      'default' => '#d0d0d0',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Button Text Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Default color of the − and + symbols.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_qty_btn_color',
      'type' => 'color',
      'default' => '#555555',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Hover Background', 'dewebkiller-store-style-customizer'),
      'desc' => __('Background color of +/- buttons on hover.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_qty_hover_bg',
      'type' => 'color',
      'default' => '#222222',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),
    array(
      'title' => __('Hover Text Color', 'dewebkiller-store-style-customizer'),
      'desc' => __('Text color of +/- buttons on hover.', 'dewebkiller-store-style-customizer'),
      'id' => 'dewestst_qty_hover_color',
      'type' => 'color',
      'default' => '#ffffff',
      'class' => 'dewestst-hide-if-preset-enabled ',
    ),

    array(
      'type' => 'sectionend',
      'id' => 'dewestst_style_switcher_section_end'
    )
  ));
}

// ---- FRONTEND STYLES ----
add_action('wp_enqueue_scripts', 'dewestst_enqueue_frontend_styles', 999);
function dewestst_enqueue_frontend_styles()
{
  if (!is_woocommerce() && !is_cart() && !is_checkout() && !is_account_page())
    return;

  $use_preset = apply_filters('dewestst_get_use_preset', get_option('dewestst_use_preset', 'no'));
  $selected_preset = apply_filters('dewestst_get_style_preset', get_option('dewestst_style_preset', 'default'));

  if ($use_preset === 'yes') {
    switch ($selected_preset) {
      case 'blue':
        $primary_color = '#0073aa';
        $button_hover_color = '#005177';
        $button_radius = 6;
        $qty_border_color = '#0073aa';
        $qty_hover_bg = '#0073aa';
        $qty_hover_color = '#ffffff';
        $qty_btn_color = '#0073aa';
        $sale_badge_bg = '#0073aa';
        $sale_badge_border_color = '#0073aa';
        $sale_badge_text_color = '#ffffff';
        $sale_badge_hover_bg = '#005177';
        $sale_badge_hover_color = '#ffffff';
        $sale_badge_font_size = 14;
        $sale_badge_font_weight = 'bold';
        break;
      case 'green':
        $primary_color = '#50c878';
        $button_hover_color = '#3eb063';
        $button_radius = 8;
        $qty_border_color = '#50c878';
        $qty_hover_bg = '#50c878';
        $qty_hover_color = '#ffffff';
        $qty_btn_color = '#50c878';
        $sale_badge_bg = '#50c878';
        $sale_badge_border_color = '#50c878';
        $sale_badge_text_color = '#ffffff';
        $sale_badge_hover_bg = '#3eb063';
        $sale_badge_hover_color = '#ffffff';
        $sale_badge_font_size = 14;
        $sale_badge_font_weight = 'bold';
        break;
      default:
        $primary_color = '#800080';
        $button_hover_color = '#660066';
        $button_radius = 4;
        $qty_border_color = '#800080';
        $qty_hover_bg = '#800080';
        $qty_hover_color = '#ffffff';
        $qty_btn_color = '#800080';
        $sale_badge_bg = '#800080';
        $sale_badge_border_color = '#800080';
        $sale_badge_text_color = '#ffffff';
        $sale_badge_hover_bg = '#660066';
        $sale_badge_hover_color = '#ffffff';
        $sale_badge_font_size = 14;
        $sale_badge_font_weight = 'bold';
        break;
    }
  } else {
    $primary_color = sanitize_hex_color(apply_filters('dewestst_get_primary_color', get_option('dewestst_primary_color', '#800080')));
    $button_hover_color = sanitize_hex_color(get_option('dewestst_hover_color', '#ff4848'));
    $button_radius = absint(apply_filters('dewestst_get_button_radius', get_option('dewestst_button_radius', 4)));
    $qty_border_color = sanitize_hex_color(get_option('dewestst_qty_border_color', '#d0d0d0'));
    $qty_btn_color = sanitize_hex_color(get_option('dewestst_qty_btn_color', '#555555'));
    $qty_hover_bg = sanitize_hex_color(get_option('dewestst_qty_hover_bg', '#222222'));
    $qty_hover_color = sanitize_hex_color(get_option('dewestst_qty_hover_color', '#ffffff'));
    $sale_badge_bg = sanitize_hex_color(get_option('dewestst_sale_badge_bg', '#800080'));
    $sale_badge_border_color = sanitize_hex_color(get_option('dewestst_sale_badge_border_color', '#800080'));
    $sale_badge_text_color = sanitize_hex_color(get_option('dewestst_sale_badge_text_color', '#ffffff'));
    $sale_badge_hover_bg = sanitize_hex_color(get_option('dewestst_sale_badge_hover_bg', '#800080'));
    $sale_badge_hover_color = sanitize_hex_color(get_option('dewestst_sale_badge_hover_color', '#ffffff'));
    $sale_badge_font_size = absint(get_option('dewestst_sale_badge_font_size', 14));
    $sale_badge_font_weight = dewestst_sanitize_font_weight(get_option('dewestst_sale_badge_font_weight', 'bold'));
  }

  $font_family = dewestst_sanitize_font_family(apply_filters('dewestst_get_font_family', get_option('dewestst_font_family', '"Open Sans", sans-serif')));

  $dynamic_css = "
        body.woocommerce, body.woocommerce-page {
            font-family: " . $font_family . ";
        }

        .woocommerce span.onsale {
            background-color: " . sanitize_hex_color($sale_badge_bg) . " !important;
            border: 1px solid " . sanitize_hex_color($sale_badge_border_color) . " !important;
            color: " . sanitize_hex_color($sale_badge_text_color) . " !important;
            font-size: " . absint($sale_badge_font_size) . "px !important;
            font-weight: " . dewestst_sanitize_font_weight($sale_badge_font_weight) . " !important;
        }
        .woocommerce span.onsale:hover {
            background-color: " . sanitize_hex_color($sale_badge_hover_bg) . " !important;
            border-color: " . sanitize_hex_color($sale_badge_hover_bg) . " !important;
            color: " . sanitize_hex_color($sale_badge_hover_color) . " !important;
        }

        .woocommerce a.button,
        .woocommerce button.button,
        .woocommerce input.button,
        .woocommerce #respond input#submit,
        .woocommerce a.button.alt,
        .woocommerce button.button.alt,
        .woocommerce input.button.alt,
        .woocommerce #respond input#submit.alt {
            background-color: " . sanitize_hex_color($primary_color) . " !important;
            border-radius: " . sanitize_html_class($button_radius) . "px !important;
        }
        .wc-block-components-button:not(.is-style-outline),
        .wp-block-button__link:not(.is-style-outline),
        .wc-block-cart__submit-button:not(.is-style-outline),
        .wc-block-checkout__submit-button:not(.is-style-outline),
        .wc-block-components-checkout-place-order-button:not(.is-style-outline),
        .wp-block-woocommerce-proceed-to-checkout-block a:not(.is-style-outline),
        .wc-block-mini-cart__footer .wp-block-button__link,
        .wc-block-mini-cart__footer-actions .wp-block-button__link,
        .add_to_cart_button,
        .single_add_to_cart_button {
            background-color: " . sanitize_hex_color($primary_color) . " !important;
            border-radius: " . sanitize_html_class($button_radius) . "px !important;
        }
        .woocommerce a.button:hover,
        .woocommerce button.button:hover,
        .woocommerce input.button:hover,
        .woocommerce #respond input#submit:hover,
        .woocommerce a.button.alt:hover,
        .woocommerce button.button.alt:hover,
        .woocommerce input.button.alt:hover,
        .woocommerce #respond input#submit.alt:hover,
        .wc-block-components-button:not(.is-style-outline):hover,
        .wp-block-button__link:not(.is-style-outline):hover,
        .wc-block-cart__submit-button:not(.is-style-outline):hover,
        .wc-block-checkout__submit-button:not(.is-style-outline):hover,
        .wc-block-components-checkout-place-order-button:not(.is-style-outline):hover,
        .wp-block-woocommerce-proceed-to-checkout-block a:not(.is-style-outline):hover,
        .wc-block-mini-cart__footer .wp-block-button__link:hover,
        .wc-block-mini-cart__footer-actions .wp-block-button__link:hover,
        .add_to_cart_button:hover,
        .single_add_to_cart_button:hover {
            background-color: " . sanitize_hex_color($button_hover_color) . " !important;
        }
        .wc-block-components-button.is-style-outline,
        .wp-block-button__link.is-style-outline,
        .wc-block-cart__submit-button.is-style-outline,
        .wc-block-checkout__submit-button.is-style-outline,
        .wc-block-components-checkout-place-order-button.is-style-outline,
        .wp-block-woocommerce-proceed-to-checkout-block a.is-style-outline,
        .wc-block-mini-cart__footer .wp-block-button__link.is-style-outline,
        .wc-block-mini-cart__footer-actions .wp-block-button__link.is-style-outline,
        .add_to_cart_button.is-style-outline,
        .single_add_to_cart_button.is-style-outline {
            border-color: " . sanitize_hex_color($primary_color) . " !important;
        }
        .woocommerce-message,
        .woocommerce-info {
            border-color: " . sanitize_hex_color($primary_color) . ";
        }

        .wc-block-components-product-sale-badge {
            background-color: " . sanitize_hex_color($sale_badge_bg) . " !important;
            color: " . sanitize_hex_color($sale_badge_text_color) . " !important;
            border-color: " . sanitize_hex_color($sale_badge_border_color) . " !important;
            border-radius: " . sanitize_html_class($button_radius) . "px !important;
            font-family: " . $font_family . " !important;
            font-size: " . absint($sale_badge_font_size) . "px !important;
            font-weight: " . dewestst_sanitize_font_weight($sale_badge_font_weight) . " !important;
        }
        .wc-block-components-product-sale-badge:hover {
            background-color: " . sanitize_hex_color($sale_badge_hover_bg) . " !important;
            color: " . sanitize_hex_color($sale_badge_hover_color) . " !important;
            border-color: " . sanitize_hex_color($sale_badge_hover_bg) . " !important;
        }

        /* Quantity pill — dynamic colors */
        .woocommerce .quantity {
            border-color: " . sanitize_hex_color($qty_border_color) . " !important;
            border-radius: " . sanitize_html_class($button_radius) . "px !important;
        }
        .woocommerce .quantity .qty-btn {
            color: " . sanitize_hex_color($qty_btn_color) . " !important;
        }
        .woocommerce .quantity .qty-btn:hover {
            background-color: " . sanitize_hex_color($qty_hover_bg) . " !important;
            color: " . sanitize_hex_color($qty_hover_color) . " !important;
            border-color: " . sanitize_hex_color($qty_hover_bg) . " !important;
        }

    ";

  // Try all possible parent handles — attach to whichever is enqueued
  $attached = false;

  foreach (['woocommerce-general', 'wc-blocks-style', 'wp-block-library'] as $handle) {
    if (wp_style_is($handle, 'enqueued')) {
      wp_add_inline_style($handle, $dynamic_css);
      $attached = true;
      break;
    }
  }

  // Also try the quantity CSS handle we enqueue ourselves on product pages
  if (wp_style_is('dewestst-qty-style', 'enqueued')) {
    wp_add_inline_style('dewestst-qty-style', $dynamic_css);
    $attached = true;
  }

  // Fallback: register a dummy handle — always works
  if (!$attached) {
    wp_register_style('dewestst-dynamic', false, array(), DEWESTST_VERSION);
    wp_enqueue_style('dewestst-dynamic');
    wp_add_inline_style('dewestst-dynamic', $dynamic_css);
  }
}

// ---- ADMIN ASSETS ----

add_action('admin_enqueue_scripts', 'dewestst_enqueue_admin_assets');
function dewestst_enqueue_admin_assets($hook_suffix)
{
  if (!current_user_can('manage_woocommerce')) {
    return;
  }

  global $current_tab;

  if ('woocommerce_page_wc-settings' !== $hook_suffix || 'dewestst_style_switcher' !== $current_tab) {
    return;
  }

  // Enqueue admin styles
  wp_enqueue_style('dewestst-admin-css', plugins_url('/assets/css/admin.css', __FILE__), array(), DEWESTST_VERSION);

  // Enqueue admin script
  wp_enqueue_script('dewestst-admin-js', plugins_url('/assets/js/admin.js', __FILE__), ['jquery', 'wp-color-picker'], DEWESTST_VERSION, true);
}

/**
 * Sanitize a font-family string to prevent CSS injection.
 * Only allows alphanumeric characters, spaces, commas, hyphens, underscores, and single/double quotes.
 *
 * @param string $value The raw font-family input.
 * @return string Sanitized font-family.
 */
function dewestst_sanitize_font_family($value)
{
  $sanitized = preg_replace('/[^a-zA-Z0-9\s,\-\'"]/', '', $value);
  return sanitize_text_field($sanitized);
}

/**
 * Sanitize a font-weight string to prevent CSS injection.
 * Only allows alphanumeric characters.
 *
 * @param string $value The raw font-weight input.
 * @return string Sanitized font-weight.
 */
function dewestst_sanitize_font_weight($value)
{
  $sanitized = preg_replace('/[^a-zA-Z0-9]/', '', $value);
  return sanitize_text_field($sanitized);
}

// Option-level sanitization filters to secure all saved values in the database
add_filter('pre_update_option_dewestst_primary_color', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_sale_badge_font_size', 'absint');
add_filter('pre_update_option_dewestst_sale_badge_font_weight', 'dewestst_sanitize_font_weight');
add_filter('pre_update_option_dewestst_hover_color', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_qty_border_color', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_qty_btn_color', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_qty_hover_bg', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_qty_hover_color', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_sale_badge_bg', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_sale_badge_border_color', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_sale_badge_text_color', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_sale_badge_hover_bg', 'sanitize_hex_color');
add_filter('pre_update_option_dewestst_sale_badge_hover_color', 'sanitize_hex_color');

add_filter('pre_update_option_dewestst_button_radius', 'absint');

add_filter('pre_update_option_dewestst_font_family', 'dewestst_sanitize_font_family');

add_filter('pre_update_option_dewestst_use_preset', function ($value) {
  return in_array($value, array('yes', 'no'), true) ? $value : 'no';
});

add_filter('pre_update_option_dewestst_style_preset', function ($value) {
  return in_array($value, array('default', 'blue', 'green'), true) ? $value : 'default';
});

/**
 * Synchronize WooCommerce options updates to Customizer theme mods.
 */
add_action('woocommerce_update_options_dewestst_style_switcher', 'dewestst_sync_options_to_theme_mods');
function dewestst_sync_options_to_theme_mods()
{
  $use_preset = get_option('dewestst_use_preset', 'no');
  $preset = ($use_preset === 'yes') ? get_option('dewestst_style_preset', 'default') : 'custom';
  set_theme_mod('dewestst_selected_preset', $preset);
  set_theme_mod('dewestst_primary_color', get_option('dewestst_primary_color', '#800080'));
  set_theme_mod('dewestst_button_radius', get_option('dewestst_button_radius', 4));
  set_theme_mod('dewestst_font_family', get_option('dewestst_font_family', '"Open Sans", sans-serif'));
}
