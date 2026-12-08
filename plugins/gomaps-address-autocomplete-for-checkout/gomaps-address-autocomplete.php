<?php
/*
Plugin Name: GoMaps Address Autocomplete for Checkout
Plugin URI: https://app.gomaps.pro/ref/8MSGL552
Description: Enhance your WooCommerce checkout experience with real-time address autocomplete for billing and shipping fields using the GoMaps API. Improve accuracy, reduce cart abandonment, and streamline the customer journey.
Version: 1.0.0
Author: GoMaps
Author URI: https://gomaps.pro
Text Domain: gomaps-address-autocomplete-for-checkout
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Requires at least: 5.0
Tested up to: 6.8
Stable tag: 1.0.0
Requires PHP: 7.2
WC requires at least: 4.0
WC tested up to: 8.0
*/

if (!defined('ABSPATH')) exit;

// Add Settings Link to Plugin List
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'gomaps_plugin_settings_link');
function gomaps_plugin_settings_link($links) {
    $settings_link = '<a href="admin.php?page=gomaps-autocomplete">' . esc_html__('Settings', 'gomaps-address-autocomplete-for-checkout') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}

// Admin Menu
add_action('admin_menu', 'gomaps_autocomplete_menu');
function gomaps_autocomplete_menu() {
    add_menu_page(
        esc_html__('GoMaps Settings', 'gomaps-address-autocomplete-for-checkout'),
        esc_html__('GoMaps AutoComplete', 'gomaps-address-autocomplete-for-checkout'),
        'manage_options',
        'gomaps-autocomplete',
        'gomaps_autocomplete_settings_page',
        'dashicons-location-alt',
        56
    );
}


add_action('before_woocommerce_init', function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables', // HPOS feature key
            __FILE__, // your plugin file
            true // true = compatible
        );
    }
});





// Register Settings
add_action('admin_init', 'gomaps_autocomplete_settings');
function gomaps_autocomplete_settings() {
    register_setting('gomaps-settings-group', 'gomaps_api_key', [
        'type' => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'show_in_rest' => false,
    ]);

    register_setting('gomaps-settings-group', 'gomaps_billing_enabled', [
        'type' => 'boolean',
        'sanitize_callback' => 'rest_sanitize_boolean',
        'show_in_rest' => false,
    ]);

    register_setting('gomaps-settings-group', 'gomaps_shipping_enabled', [
        'type' => 'boolean',
        'sanitize_callback' => 'rest_sanitize_boolean',
        'show_in_rest' => false,
    ]);

    register_setting('gomaps-settings-group', 'gomaps_allowed_countries', [
        'type' => 'array',
        'sanitize_callback' => function($value) {
            return array_filter(array_map('sanitize_text_field', (array) $value));
        },
        'default' => ['US'],
        'show_in_rest' => false,
    ]);
}

// Admin Enqueue Scripts and Styles
add_action('admin_enqueue_scripts', 'gomaps_admin_enqueue_scripts');
function gomaps_admin_enqueue_scripts($hook_suffix) {
    // Only enqueue on the plugin's settings page
    if ('toplevel_page_gomaps-autocomplete' !== $hook_suffix) {
        return;
    }

    // Enqueue Select2 CSS (local file)
    wp_enqueue_style('select2', plugin_dir_url(__FILE__) . 'assets/css/select2.min.css', array(), '4.1.0-rc.0');

    // Add inline style for the switch toggle
    wp_add_inline_style('select2', '
        .switch {
          position: relative; display: inline-block; width: 48px; height: 24px;
        }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider {
          position: absolute; cursor: pointer;
          background-color: #ccc; top: 0; left: 0; right: 0; bottom: 0;
          border-radius: 24px; transition: .4s;
        }
        .slider:before {
          position: absolute; content: ""; height: 18px; width: 18px;
          left: 3px; bottom: 3px;
          background-color: white; border-radius: 50%; transition: .4s;
        }
        input:checked + .slider { background-color: #28a745; }
        input:checked + .slider:before { transform: translateX(24px); }
    ');

    // Enqueue Select2 JS (local file)
    wp_enqueue_script('select2', plugin_dir_url(__FILE__) . 'assets/js/select2.min.js', array('jquery'), '4.1.0-rc.0', true);

    // Enqueue custom admin script
    wp_enqueue_script('gomaps-admin-script', plugin_dir_url(__FILE__) . 'gomaps-admin.js', array('jquery', 'select2'), '1.0.0', true);

    // Localize script with data for JavaScript
    $allowed_countries = (array)get_option('gomaps_allowed_countries', ['US']);
    wp_localize_script('gomaps-admin-script', 'gomapsAdminSettings', array(
        'selectedCountries' => $allowed_countries, // Escaped later when used in JS
        'apiKey' => get_option('gomaps_api_key'), // Escaped later when used in JS
        'resetConfirm' => esc_js(__('Reset all fields to default?', 'gomaps-address-autocomplete-for-checkout')),
        'validApiKey' => esc_html__('✅ Valid API Key', 'gomaps-address-autocomplete-for-checkout'),
        'invalidApiKey' => esc_html__('❌ Invalid API Key', 'gomaps-address-autocomplete-for-checkout'),
        // translators: %1$s: total requests used, %2$s: total requests allowed
        'requestsUsed' => esc_html__('Requests used: %1$s / %2$s', 'gomaps-address-autocomplete-for-checkout'),
        'countryOptions' => [ // Add more countries as needed
            "US" => esc_html__("United States", 'gomaps-address-autocomplete-for-checkout'),
            "IN" => esc_html__("India", 'gomaps-address-autocomplete-for-checkout'),
            "CA" => esc_html__("Canada", 'gomaps-address-autocomplete-for-checkout'),
            "GB" => esc_html__("United Kingdom", 'gomaps-address-autocomplete-for-checkout'),
            "AU" => esc_html__("Australia", 'gomaps-address-autocomplete-for-checkout'),
            "FR" => esc_html__("France", 'gomaps-address-autocomplete-for-checkout'),
            "DE" => esc_html__("Germany", 'gomaps-address-autocomplete-for-checkout'),
            // Add other countries here
        ]
    ));
}

// Settings Page HTML
function gomaps_autocomplete_settings_page() {
?>
<div class="wrap" style="padding: 40px 20px; background-color: #f9fafb; font-family: 'Segoe UI', sans-serif;">
  <div style="display: flex; gap: 40px; flex-wrap: wrap;">
    <div style="flex: 1; min-width: 320px; background: white; padding: 30px 40px; border-radius: 12px; box-shadow: 0 6px 20px rgba(0,0,0,0.06);">

      <div style="text-align: center; margin-bottom: 30px;">
        <img src="https://app.gomaps.pro/_next/image?url=%2Flogo.png&w=1920&q=75" alt="GoMaps" style="height: 50px; margin-bottom: 10px;" />
        <h2 style="font-size: 20px; font-weight: 600; color: #222;"><?php esc_html_e('WooCommerce Address Autocomplete by GoMaps', 'gomaps-address-autocomplete-for-checkout'); ?></h2>
      </div>

      <form method="post" action="options.php">
        <?php settings_fields('gomaps-settings-group'); ?>
        <?php do_settings_sections('gomaps-settings-group'); ?>

        <div style="margin-bottom: 20px;">
          <label style="font-size: 14px; font-weight: 600; display: block; margin-bottom: 6px;"><?php esc_html_e('API Key', 'gomaps-address-autocomplete-for-checkout'); ?></label>
          <input type="text" id="gomaps_api_key" name="gomaps_api_key" value="<?php echo esc_attr(get_option('gomaps_api_key')); ?>" placeholder="<?php esc_attr_e('GoMaps.pro API Key', 'gomaps-address-autocomplete-for-checkout'); ?>" style="width: 100%; padding: 10px 12px; border-radius: 6px; border: 1px solid #ccc; background: #f1f5f9;" />
        <div style="margin-top: 8px;">
  <a href="https://app.gomaps.pro/ref/8MSGL552" target="_blank" style="color: #28a745; font-weight: 600;"><?php esc_html_e('🗝️ Get API Key', 'gomaps-address-autocomplete-for-checkout'); ?></a>
  <small style="display:block; color: #777;"><?php esc_html_e('(Referral link – we may earn a commission)', 'gomaps-address-autocomplete-for-checkout'); ?></small>
</div>
          <div id="apiKeyResult" style="margin-top: 6px; font-size: 13px;"></div>
        </div>

        <div style="margin-bottom: 20px;">
          <label style="font-size: 14px; font-weight: 600; display: block; margin-bottom: 6px;"><?php esc_html_e('Enable Billing Address Suggestion', 'gomaps-address-autocomplete-for-checkout'); ?></label>
          <label class="switch">
            <input type="checkbox" name="gomaps_billing_enabled" value="1" <?php checked(1, get_option('gomaps_billing_enabled'), true); ?> />
            <span class="slider"></span>
          </label>
        </div>

        <div style="margin-bottom: 20px;">
          <label style="font-size: 14px; font-weight: 600; display: block; margin-bottom: 6px;"><?php esc_html_e('Enable Shipping Address Suggestion', 'gomaps-address-autocomplete-for-checkout'); ?></label>
          <label class="switch">
            <input type="checkbox" name="gomaps_shipping_enabled" value="1" <?php checked(1, get_option('gomaps_shipping_enabled'), true); ?> />
            <span class="slider"></span>
          </label>
        </div>

        <div style="margin-bottom: 20px;">
          <label style="font-size: 14px; font-weight: 600; display: block; margin-bottom: 6px;"><?php esc_html_e('Limit to Countries', 'gomaps-address-autocomplete-for-checkout'); ?></label>
          <select id="gomaps_allowed_countries" name="gomaps_allowed_countries[]" multiple="multiple" style="width: 100%;"></select>
          <small style="display: block; margin-top: 6px; color: #666;"><?php esc_html_e('You can select multiple countries.', 'gomaps-address-autocomplete-for-checkout'); ?></small>
        </div>

        <div style="display: flex; gap: 10px; margin-top: 30px;">
          <button type="submit" class="button button-primary" style="background: #28a745; border: none; padding: 10px 20px; border-radius: 6px; font-weight: 600;"><?php esc_html_e('Save Settings', 'gomaps-address-autocomplete-for-checkout'); ?></button>
          <button type="button" id="resetDefaults" class="button" style="background: #dc3545; color: white; padding: 10px 20px; border-radius: 6px;"><?php esc_html_e('Reset', 'gomaps-address-autocomplete-for-checkout'); ?></button>
        </div>


  <h3 style="font-size: 18px; margin-bottom: 15px;">❓ <?php esc_html_e('Frequently Asked Questions', 'gomaps-address-autocomplete-for-checkout'); ?></h3>
  <ul style="list-style: disc; padding-left: 20px; color: #333; font-size: 14px;">
    <li><strong><?php esc_html_e('Where do I get the API Key?', 'gomaps-address-autocomplete-for-checkout'); ?></strong><br>
        <?php
        // translators: %s: GoMaps Dashboard link
        printf(esc_html__('Visit %s → Create a project → Generate API Key.', 'gomaps-address-autocomplete-for-checkout'), '<a href="https://app.gomaps.pro" target="_blank">GoMaps Dashboard</a>');
        ?>
    </li>
    <li><strong><?php esc_html_e('How many free requests are included?', 'gomaps-address-autocomplete-for-checkout'); ?></strong><br><?php esc_html_e('You get 500 free requests per month. Paid plans are affordable.', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li><strong><?php esc_html_e('Does this plugin work without WooCommerce?', 'gomaps-address-autocomplete-for-checkout'); ?></strong><br><?php esc_html_e('No, it only works on WooCommerce checkout pages.', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li><strong><?php esc_html_e('Can I enable only billing or only shipping?', 'gomaps-address-autocomplete-for-checkout'); ?></strong><br><?php esc_html_e('Yes! You can toggle either or both independently.', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li><strong><?php esc_html_e('Can I limit autocomplete by country?', 'gomaps-address-autocomplete-for-checkout'); ?></strong><br><?php esc_html_e('Yes, just select your desired countries in the country list.', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li><strong><?php esc_html_e('Need help?', 'gomaps-address-autocomplete-for-checkout'); ?></strong>
        <?php
        // translators: %s: developer email address
        printf(esc_html__('Contact %s', 'gomaps-address-autocomplete-for-checkout'), '<a href="mailto:karan@gomaps.pro">karan@gomaps.pro</a>');
        ?>
    </li>
  </ul>


      </form>
    </div>

    <div style="flex: 1; min-width: 300px; padding: 20px;">
  <h3 style="font-size: 18px; font-weight: 600; margin-bottom: 15px;">🚀 <?php esc_html_e('What is GoMaps?', 'gomaps-address-autocomplete-for-checkout'); ?></h3>
  <p style="font-size: 14px; color: #333; margin-bottom: 10px;">
    <strong><?php esc_html_e('GoMaps', 'gomaps-address-autocomplete-for-checkout'); ?></strong> <?php esc_html_e('is a powerful and privacy-conscious alternative to traditional map APIs like Google Maps. It offers fast and affordable location-based services including:', 'gomaps-address-autocomplete-for-checkout'); ?>
  </p>
  <ul style="padding-left: 20px; font-size: 14px; color: #444;">
    <li>📍 <?php esc_html_e('Address Autocomplete', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li>🌐 <?php esc_html_e('Geocoding & Reverse Geocoding', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li>🗺️ <?php esc_html_e('Custom Tiles & Map Styles', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li>⚡ <?php esc_html_e('Lightning-fast API with global coverage', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li>🔐 <?php esc_html_e('No forced data sharing with big tech', 'gomaps-address-autocomplete-for-checkout'); ?></li>
  </ul>

  <p style="margin-top: 15px; font-size: 14px; color: #333;">
    <?php esc_html_e('This plugin integrates GoMaps Autocomplete directly into your WooCommerce checkout, helping users fill in billing and shipping addresses faster, improving conversion and data quality.', 'gomaps-address-autocomplete-for-checkout'); ?>
  </p>

  <h3 style="margin-top: 30px; font-size: 16px; font-weight: 600;">🧰 <?php esc_html_e('How to Get Started', 'gomaps-address-autocomplete-for-checkout'); ?></h3>
  <ol style="padding-left: 18px; color: #333; font-size: 14px;">
    <li>🔐
        <?php
        // translators: %s: GoMaps app URL
        printf(esc_html__('Visit %s', 'gomaps-address-autocomplete-for-checkout'), '<a href="https://app.gomaps.pro" target="_blank">app.gomaps.pro</a>');
        ?>
    </li>
    <li>🧾 <?php esc_html_e('Create an account (free)', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li>🏢 <?php esc_html_e('Set up your first company', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li>📦 <?php esc_html_e('Create a project', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li>🔑 <?php esc_html_e('Generate your API key', 'gomaps-address-autocomplete-for-checkout'); ?></li>
    <li>⚙️ <?php esc_html_e('Paste the key above & enable billing/shipping fields', 'gomaps-address-autocomplete-for-checkout'); ?></li>
  </ol>

  <div style="margin-top: 15px; font-size: 13px; color: #555;">
    ✅ <?php esc_html_e('You get', 'gomaps-address-autocomplete-for-checkout'); ?>
    <?php
    // translators: %s: number of free requests (e.g., 500)
    printf(esc_html__('%s free requests monthly.', 'gomaps-address-autocomplete-for-checkout'), '<strong>' . esc_html__('500', 'gomaps-address-autocomplete-for-checkout') . '</strong>');
    ?><br />
    💳 <?php esc_html_e('Affordable paid plans start at just a few dollars.', 'gomaps-address-autocomplete-for-checkout'); ?><br />
    👨‍💻 <?php esc_html_e('Developer-friendly and open to feedback.', 'gomaps-address-autocomplete-for-checkout'); ?>
  </div>

  <div style="margin-top: 25px;">
    <h4 style="font-size: 15px; font-weight: 600;">🎥 <?php esc_html_e('Watch Setup Video', 'gomaps-address-autocomplete-for-checkout'); ?></h4>
    <iframe width="100%" height="200" src="https://www.youtube.com/embed/YOUR_VIDEO_ID" frameborder="0" allowfullscreen style="border-radius: 8px;"></iframe>
  </div>

  <div style="margin-top: 20px; font-size: 13px; color: #666;">
    👋 <?php esc_html_e('Need help?', 'gomaps-address-autocomplete-for-checkout'); ?>
    <?php
    // translators: %s: developer email address
    printf(esc_html__('Email us at %s', 'gomaps-address-autocomplete-for-checkout'), '<a href="mailto:karan@gomaps.pro">karan@gomaps.pro</a>');
    ?><br />
    🔗 <?php esc_html_e('Learn more:', 'gomaps-address-autocomplete-for-checkout'); ?> <a href="https://gomaps.pro" target="_blank">https://gomaps.pro</a>
  </div>


  <div style="margin-top: 40px; text-align: center; font-size: 13px; color: #888;">
    <?php
    // translators: %s: GoMaps company name with link
    printf(esc_html__('Made with ❤️ by %s', 'gomaps-address-autocomplete-for-checkout'), '<a href="https://gomaps.pro" target="_blank" style="color: #0073aa; font-weight: 500;">GoMaps</a>');
    ?> ·
    <?php
    // translators: %s: developer email address
    printf(esc_html__('Contact: %s', 'gomaps-address-autocomplete-for-checkout'), '<a href="mailto:karan@gomaps.pro">karan@gomaps.pro</a>');
    ?>
  </div>
</div>
<?php
}

// Load Script on Checkout Only
add_action('wp_enqueue_scripts', 'gomaps_enqueue_checkout_script');
function gomaps_enqueue_checkout_script() {
    if (!is_checkout()) return;
    $key = get_option('gomaps_api_key');
    if (!$key) return; // Don't load if API key is not set

    $billing_enabled = (bool)get_option('gomaps_billing_enabled', false);
    $shipping_enabled = (bool)get_option('gomaps_shipping_enabled', false);
    $allowed_countries = (array)get_option('gomaps_allowed_countries', ['US']);

    // Only enqueue if either billing or shipping autocomplete is enabled
    if (!$billing_enabled && !$shipping_enabled) {
        return;
    }

    wp_enqueue_script(
        'gomaps-autocomplete',
        plugin_dir_url(__FILE__) . 'gomaps-autocomplete.js',
        array('jquery'), // Add jQuery as a dependency if gomaps-autocomplete.js uses it
        '1.0.0', // Version number
        true    // Load in footer
    );

    wp_localize_script(
        'gomaps-autocomplete',
        'gomapsSettings',
        array(
            'apiKey' => $key, // Sanitized when saved, used in fetch URL so safe.
            'billingEnabled' => $billing_enabled,
            'shippingEnabled' => $shipping_enabled,
            'countries' => $allowed_countries, // Sanitized when saved, used in JS
        )
    );
}