<?php
/**
 * Plugin Name: Chatonbo - AI Chatbot for WooCommerce, Customer Support & Lead Generation
 * Plugin URI: https://chatonbo.com/solutions/wordpress-agent
 * Description: AI chatbot for WordPress and WooCommerce. Answers visitors from your own content, recommends products, tracks orders and captures leads. Connect your Chatonbo account in one click.
 * Version: 1.0.4
 * Author: Chatonbo
 * Author URI: https://chatonbo.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: chatonbo-ai-chatbot
 */

if (!defined('ABSPATH')) {
    exit;
}

define('CHATONBO_VERSION', '1.0.4');
define('CHATONBO_CONNECT_URL', 'https://chatonbo.com/wp-connect');
define('CHATONBO_OPTION_KEY', 'chatonbo_config');

// ── Admin Settings Page ──

add_action('admin_menu', 'chatonbo_admin_menu');

function chatonbo_admin_menu() {
    add_options_page(
        'Chatonbo Settings',
        'Chatonbo',
        'manage_options',
        'chatonbo',
        'chatonbo_settings_page'
    );
}

add_action('admin_init', 'chatonbo_register_settings');

function chatonbo_register_settings() {
    register_setting('chatonbo_settings', CHATONBO_OPTION_KEY, [
        'type' => 'array',
        'sanitize_callback' => 'chatonbo_sanitize_config',
    ]);
}

function chatonbo_sanitize_config($input) {
    $config = get_option(CHATONBO_OPTION_KEY, []);
    if (isset($input['bot_id'])) {
        $config['bot_id'] = sanitize_text_field($input['bot_id']);
    }
    if (isset($input['api_url'])) {
        $config['api_url'] = esc_url_raw($input['api_url']);
    }
    if (isset($input['enabled'])) {
        $config['enabled'] = (bool) $input['enabled'];
    }
    if (isset($input['webhook_secret'])) {
        $config['webhook_secret'] = sanitize_text_field($input['webhook_secret']);
    }
    return $config;
}

// Handle the return roundtrip from chatonbo.com/wp-connect.
// When the user picks a bot on Chatonbo we land back here with chatonbo_bot_id +
// chatonbo_nonce in the URL. Verify nonce + sanitize, then save and auto-enable.
function chatonbo_handle_connect_return() {
    if (!current_user_can('manage_options')) return null;
    if (!isset($_GET['chatonbo_bot_id'])) return null;
    $incoming_bot_id = sanitize_text_field((string) $_GET['chatonbo_bot_id']);
    $incoming_nonce  = isset($_GET['chatonbo_nonce']) ? sanitize_text_field((string) $_GET['chatonbo_nonce']) : '';

    if (!wp_verify_nonce($incoming_nonce, 'chatonbo_connect')) {
        return ['ok' => false, 'msg' => 'Security check failed. Please try the Connect button again.'];
    }
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $incoming_bot_id)) {
        return ['ok' => false, 'msg' => 'Invalid Bot ID format received.'];
    }
    $config = get_option(CHATONBO_OPTION_KEY, []);
    $config['bot_id']  = $incoming_bot_id;
    $config['enabled'] = true;
    if (empty($config['api_url'])) {
        $config['api_url'] = 'https://chatonbo.com/api';
    }
    update_option(CHATONBO_OPTION_KEY, $config);
    return ['ok' => true, 'msg' => 'Connected to Chatonbo. Your widget is now live on this site.'];
}

function chatonbo_settings_page() {
    $connect_result = chatonbo_handle_connect_return();
    $config = get_option(CHATONBO_OPTION_KEY, []);
    $bot_id = isset($config['bot_id']) ? $config['bot_id'] : '';
    $api_url = isset($config['api_url']) ? $config['api_url'] : 'https://chatonbo.com/api';
    $enabled = isset($config['enabled']) ? (bool) $config['enabled'] : false;
    $webhook_secret = isset($config['webhook_secret']) ? $config['webhook_secret'] : '';

    // Build the Connect URL (only used when bot_id is empty)
    $return_url  = admin_url('options-general.php?page=chatonbo');
    $nonce       = wp_create_nonce('chatonbo_connect');
    $connect_url = CHATONBO_CONNECT_URL . '?return=' . urlencode($return_url) . '&nonce=' . urlencode($nonce);
    ?>
    <div class="wrap">
        <h1>Chatonbo Settings</h1>

        <?php if ($connect_result): ?>
            <div class="notice <?php echo $connect_result['ok'] ? 'notice-success' : 'notice-error'; ?> is-dismissible">
                <p><?php echo esc_html($connect_result['msg']); ?></p>
            </div>
        <?php endif; ?>

        <?php if (empty($bot_id)): ?>
            <div style="background: linear-gradient(135deg, #3a4db7, #7c3aed); color: #fff; padding: 22px 26px; border-radius: 10px; margin: 16px 0 24px; box-shadow: 0 4px 14px rgba(58,77,183,0.18);">
                <h2 style="color: #fff; margin: 0 0 6px; font-size: 18px;">Quick setup: connect to Chatonbo</h2>
                <p style="margin: 0 0 14px; font-size: 14px; opacity: 0.95;">
                    Sign in to Chatonbo or start a 30-day free trial, pick the bot you want on this site, and we&rsquo;ll configure the plugin automatically.
                </p>
                <a href="<?php echo esc_url($connect_url); ?>" class="button button-hero" style="background: #fff; color: #3a4db7; border-color: #fff; font-weight: 600;">
                    Connect to Chatonbo &rarr;
                </a>
            </div>
            <p style="text-align: center; color: #6b7280; font-size: 13px; margin: 0 0 20px;">or set up manually below</p>
        <?php endif; ?>

        <p>Configure your Chatonbo AI chatbot widget. You can set it up manually here or let the Chatonbo dashboard configure it automatically.</p>
        <form method="post" action="options.php">
            <?php settings_fields('chatonbo_settings'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="chatonbo_bot_id">Bot ID</label></th>
                    <td>
                        <input type="text" id="chatonbo_bot_id" name="<?php echo CHATONBO_OPTION_KEY; ?>[bot_id]" value="<?php echo esc_attr($bot_id); ?>" class="regular-text" />
                        <p class="description">Your Chatonbo Bot ID. Find it in the Chatonbo dashboard under your bot's settings.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="chatonbo_api_url">API URL</label></th>
                    <td>
                        <input type="url" id="chatonbo_api_url" name="<?php echo CHATONBO_OPTION_KEY; ?>[api_url]" value="<?php echo esc_attr($api_url); ?>" class="regular-text" />
                        <p class="description">Chatonbo API URL. Default: https://chatonbo.com/api</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="chatonbo_webhook_secret">Webhook Secret</label></th>
                    <td>
                        <input type="text" id="chatonbo_webhook_secret" name="<?php echo CHATONBO_OPTION_KEY; ?>[webhook_secret]" value="<?php echo esc_attr($webhook_secret); ?>" class="regular-text" />
                        <p class="description">Used to verify remote configuration requests from Chatonbo. Set this to match the webhook secret in your Chatonbo installation settings.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Widget Enabled</th>
                    <td>
                        <label>
                            <input type="hidden" name="<?php echo CHATONBO_OPTION_KEY; ?>[enabled]" value="0" />
                            <input type="checkbox" name="<?php echo CHATONBO_OPTION_KEY; ?>[enabled]" value="1" <?php checked($enabled); ?> />
                            Show the chatbot widget on your site
                        </label>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
        <?php if ($enabled && $bot_id): ?>
            <div style="background: #d4edda; border: 1px solid #c3e6cb; padding: 12px 16px; border-radius: 4px; margin-top: 10px;">
                <strong>Widget is active.</strong> The Chatonbo chatbot is being displayed on your site.
            </div>
        <?php elseif (!$bot_id): ?>
            <div style="background: #fff3cd; border: 1px solid #ffeeba; padding: 12px 16px; border-radius: 4px; margin-top: 10px;">
                <strong>Bot ID not set.</strong> Enter your Bot ID above or enable the widget from the Chatonbo dashboard.
            </div>
        <?php endif; ?>
    </div>
    <?php
}

// ── REST API Endpoint for Remote Configuration ──

add_action('rest_api_init', 'chatonbo_register_rest_routes');

function chatonbo_register_rest_routes() {
    // /config: writes plugin options. Auth via HMAC-SHA256 of the request body using
    // the webhook_secret set in Settings > Chatonbo. Both the signature check and the
    // secret-configured check live in the permission_callback so unauthorized requests
    // never reach the handler.
    register_rest_route('chatonbo/v1', '/config', [
        'methods' => 'POST',
        'callback' => 'chatonbo_rest_config',
        'permission_callback' => 'chatonbo_rest_config_permission',
    ]);

    // /status: intentionally public — returns only the plugin version and an enabled
    // flag so the Chatonbo dashboard can confirm the plugin is installed and active.
    // No secrets, no PII, no bot_id — safe for anonymous access.
    register_rest_route('chatonbo/v1', '/status', [
        'methods' => 'GET',
        'callback' => 'chatonbo_rest_status',
        'permission_callback' => '__return_true',
    ]);
}

function chatonbo_rest_config_permission(WP_REST_Request $request) {
    $signature = $request->get_header('X-Chatonbo-Signature');
    if (!$signature) {
        return new WP_Error('rest_forbidden', 'Missing signature', ['status' => 401]);
    }

    $config = get_option(CHATONBO_OPTION_KEY, []);
    $secret = isset($config['webhook_secret']) ? $config['webhook_secret'] : '';

    if (empty($secret)) {
        return new WP_Error('rest_forbidden', 'Webhook secret not configured', ['status' => 403]);
    }

    $body = $request->get_body();
    $expected = hash_hmac('sha256', $body, $secret);

    if (!hash_equals($expected, $signature)) {
        return new WP_Error('rest_forbidden', 'Invalid signature', ['status' => 403]);
    }

    return true;
}

function chatonbo_rest_status() {
    $config = get_option(CHATONBO_OPTION_KEY, []);
    return new WP_REST_Response([
        'plugin' => 'chatonbo',
        'version' => CHATONBO_VERSION,
        'enabled' => isset($config['enabled']) ? (bool) $config['enabled'] : false,
    ], 200);
}

function chatonbo_rest_config(WP_REST_Request $request) {
    $config = get_option(CHATONBO_OPTION_KEY, []);
    $params = $request->get_json_params();

    if (isset($params['bot_id'])) {
        $config['bot_id'] = sanitize_text_field($params['bot_id']);
    }
    if (isset($params['api_url'])) {
        $config['api_url'] = esc_url_raw($params['api_url']);
    }
    if (isset($params['enabled'])) {
        $config['enabled'] = (bool) $params['enabled'];
    }

    update_option(CHATONBO_OPTION_KEY, $config);

    return new WP_REST_Response([
        'success' => true,
        'enabled' => (bool) $config['enabled'],
        'bot_id' => isset($config['bot_id']) ? $config['bot_id'] : null,
    ], 200);
}

// ── Script Injection via wp_footer ──

add_action('wp_footer', 'chatonbo_inject_widget');

function chatonbo_inject_widget() {
    if (is_admin()) {
        return;
    }

    $config = get_option(CHATONBO_OPTION_KEY, []);

    if (empty($config['enabled']) || empty($config['bot_id'])) {
        return;
    }

    $api_url = !empty($config['api_url']) ? $config['api_url'] : 'https://chatonbo.com/api';
    $bot_id = esc_attr($config['bot_id']);
    $widget_url = esc_url(rtrim($api_url, '/') . '/widget.js');

    echo '<script src="' . $widget_url . '" data-bot-id="' . $bot_id . '" defer></script>' . "\n";
}

// ── Activation Hook ──

register_activation_hook(__FILE__, 'chatonbo_activate');

function chatonbo_activate() {
    $config = get_option(CHATONBO_OPTION_KEY);
    if ($config === false) {
        add_option(CHATONBO_OPTION_KEY, [
            'bot_id' => '',
            'api_url' => 'https://chatonbo.com/api',
            'enabled' => false,
            'webhook_secret' => '',
        ]);
    }
}

// ── Deactivation Hook ──

register_deactivation_hook(__FILE__, 'chatonbo_deactivate');

function chatonbo_deactivate() {
    $config = get_option(CHATONBO_OPTION_KEY, []);
    $config['enabled'] = false;
    update_option(CHATONBO_OPTION_KEY, $config);
}

// ── Add settings link on Plugins page ──

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'chatonbo_settings_link');

function chatonbo_settings_link($links) {
    $settings_link = '<a href="options-general.php?page=chatonbo">Settings</a>';
    array_unshift($links, $settings_link);
    return $links;
}
