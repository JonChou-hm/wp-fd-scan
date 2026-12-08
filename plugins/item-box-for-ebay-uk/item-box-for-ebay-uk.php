<?php
/*
Plugin Name: Item Box for eBay UK
Description: Displays items from eBay.co.uk in your post or page using a shortcode.
Version: 2.5
Author: Web Hippo
Author URI: https://webhippo.co.uk
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

// Prevent direct access to the file.
if (!defined('ABSPATH')) exit;

/**
 * Register settings page in WordPress admin.
 */
function ebay_uk_register_settings_page() {
    add_options_page(
        'eBay UK API Settings',
        'eBay UK API Settings',
        'manage_options',
        'ebay-uk-api-settings',
        'ebay_uk_settings_page_html'
    );
}
add_action('admin_menu', 'ebay_uk_register_settings_page');

// Settings page HTML.
function ebay_uk_settings_page_html() {
    if (!current_user_can('manage_options')) {
        return;
    }

    // Save API credentials
    if (isset($_POST['ebay_uk_nonce'], $_POST['ebay_uk_client_id'], $_POST['ebay_uk_client_secret'])) {
        // Validate nonce
        $nonce = sanitize_text_field(wp_unslash($_POST['ebay_uk_nonce']));
        if (!wp_verify_nonce($nonce, 'ebay_uk_save_settings')) {
            echo '<div class="error"><p>Invalid request. Please try again.</p></div>';
            return;
        }

        // Sanitize and save input data
        $client_id = sanitize_text_field(wp_unslash($_POST['ebay_uk_client_id']));
        $client_secret = sanitize_text_field(wp_unslash($_POST['ebay_uk_client_secret']));
        update_option('ebay_uk_client_id', $client_id);
        update_option('ebay_uk_client_secret', $client_secret);
        echo '<div class="updated"><p>API credentials saved successfully.</p></div>';
    }

    $client_id = get_option('ebay_uk_client_id', '');
    $client_secret = get_option('ebay_uk_client_secret', '');
    ?>
    <div class="wrap">
        <h1>eBay UK API Settings</h1>
        <form method="POST">
            <?php wp_nonce_field('ebay_uk_save_settings', 'ebay_uk_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th><label for="ebay_uk_client_id">eBay Client ID:</label></th>
                    <td>
                        <input type="text" id="ebay_uk_client_id" name="ebay_uk_client_id" value="<?php echo esc_attr($client_id); ?>" class="regular-text" required />
                    </td>
                </tr>
                <tr>
                    <th><label for="ebay_uk_client_secret">eBay Client Secret:</label></th>
                    <td>
                        <input type="text" id="ebay_uk_client_secret" name="ebay_uk_client_secret" value="<?php echo esc_attr($client_secret); ?>" class="regular-text" required />
                    </td>
                </tr>
            </table>
            <?php submit_button('Save API Credentials'); ?>
        </form>
    </div>
    <?php
}

/**
 * Generate and save OAuth token.
 */
function ebay_uk_generate_oauth_token() {
    $client_id = get_option('ebay_uk_client_id');
    $client_secret = get_option('ebay_uk_client_secret');

    if (empty($client_id) || empty($client_secret)) {
        return false;
    }

    $endpoint = 'https://api.ebay.com/identity/v1/oauth2/token';
    $headers = [
        'Authorization' => 'Basic ' . base64_encode("$client_id:$client_secret"),
        'Content-Type' => 'application/x-www-form-urlencoded'
    ];
    $body = [
        'grant_type' => 'client_credentials',
        'scope' => 'https://api.ebay.com/oauth/api_scope'
    ];

    $response = wp_remote_post($endpoint, [
        'headers' => $headers,
        'body' => http_build_query($body)
    ]);

    if (is_wp_error($response)) {
        return false;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!isset($data['access_token'])) {
        return false;
    }

    update_option('ebay_uk_oauth_token', $data['access_token']);
    update_option('ebay_uk_oauth_token_expires_at', time() + $data['expires_in']);
    return $data['access_token'];
}

/**
 * Fetch item data from eBay API.
 */
function ebay_uk_fetch_item_data($item_id) {
    $token = get_option('ebay_uk_oauth_token');
    $expires_at = get_option('ebay_uk_oauth_token_expires_at');

    if (empty($token) || time() > $expires_at) {
        $token = ebay_uk_generate_oauth_token();
    }

    if (!$token) {
        return false;
    }

    $endpoint = "https://api.ebay.com/buy/browse/v1/item/v1|$item_id|0";
    $response = wp_remote_get($endpoint, [
        'headers' => [
            'Authorization' => "Bearer $token",
            'Content-Type' => 'application/json'
        ]
    ]);

    if (is_wp_error($response)) {
        return false;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($data) || isset($data['errors'])) {
        return false;
    }

    // Ensure the URL is for eBay UK
    $uk_url = str_replace('ebay.com', 'ebay.co.uk', $data['itemWebUrl']);

    return [
        'title' => $data['title'] ?? 'No Title Found',
        'image' => $data['image']['imageUrl'] ?? plugin_dir_url(__FILE__) . 'assets/placeholder.png',
        'url' => $uk_url . '?mkcid=1&mkrid=710-53481-19255-0&siteid=3&campid=5338669597&customid=&toolid=10001&mkevt=1'
    ];
}

/**
 * Shortcode to display a single eBay item.
 */
function ebay_uk_item_shortcode($atts) {
    $atts = shortcode_atts(['item_id' => ''], $atts, 'ebay_item');

    if (empty($atts['item_id'])) {
        return '<p>Error: No eBay item ID provided.</p>';
    }

    $item_ids = explode(',', $atts['item_id']);
    ob_start();
    echo '<div class="ebay-container">';
    foreach ($item_ids as $item_id) {
        $item_data = ebay_uk_fetch_item_data(trim($item_id));
        if (!$item_data) {
            echo '<p>Error fetching data for item ID: ' . esc_html($item_id) . '</p>';
            continue;
        }

        ?>
        <div class="ebay-item-box">
            <?php
            $image_html = sprintf(
                '<img src="%s" alt="%s" />',
                esc_url($item_data['image']),
                esc_attr($item_data['title'])
            );
            echo wp_kses($image_html, [
                'img' => [
                    'src' => [],
                    'alt' => [],
                    'width' => [],
                    'height' => [],
                ],
            ]);
            ?>
            <h3><?php echo esc_html($item_data['title']); ?></h3>
            <a href="<?php echo esc_url($item_data['url']); ?>" target="_blank" class="ebay-item-button">View on eBay UK</a>
        </div>
        <?php
    }
    echo '</div>';
    return ob_get_clean();
}
add_shortcode('ebay_item', 'ebay_uk_item_shortcode');

/**
 * Enqueue plugin CSS.
 */
function ebay_uk_enqueue_styles() {
    wp_enqueue_style('ebay-uk-styles', plugin_dir_url(__FILE__) . 'css/styles.css', [], '2.5');
}
add_action('wp_enqueue_scripts', 'ebay_uk_enqueue_styles');
