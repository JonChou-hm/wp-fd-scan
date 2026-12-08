<?php
/**
 * Add DialogPay settings page to the admin menu.
 */
if (!defined('ABSPATH')) {
    exit;
}

// P8: token helpers are used by this page even if the REST classes are not loaded.
require_once DIALOGPAY_PLUGIN_DIR . 'includes/auth/class-auth.php';

function dialogpay_add_admin_menu()
{
    add_menu_page(
        __('DialogPay Settings', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'),
        __('DialogPay', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'),
        'manage_options',
        'dialogpay-settings',
        'dialogpay_settings_page',
        'dashicons-admin-generic',
        100
    );

    add_submenu_page(
        'dialogpay-settings',
        __('Abandoned Carts', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'),
        __('Abandoned Carts', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'),
        'manage_options',
        'dialogpay-abandoned-carts',
        'dialogpay_abandoned_carts_page'
    );
}
add_action('admin_menu', 'dialogpay_add_admin_menu');

/**
 * Generate a random secret key in Base64 format.
 */
function dialogpay_generate_secret_key()
{
    $random_bytes = random_bytes(32); // Generate 32 random bytes (256 bits)
    return rtrim(strtr(base64_encode($random_bytes), '+/', '-_'), '='); // URL-safe Base64 encoding
}

/**
 * P8: connection token for DialogPay = a refresh token (30 days, revocable).
 * It does NOT contain the secret key. DialogPay exchanges it on
 * POST /token/refresh for 1-hour access tokens.
 */
function dialogpay_generate_admin_token($secret_key)
{
    if (empty($secret_key) || $secret_key === 'default-secret-key') {
        return '';
    }
    return Dialogpay_API_Auth::issue_token('refresh', $secret_key);
}

/**
 * Callback function for the settings page.
 */
function dialogpay_settings_page()
{
    // Check if user is allowed to manage options
    if (!current_user_can('manage_options')) {
        return;
    }

    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_admin_referer('dialogpay_save_settings'); // Verify nonce

        if (isset($_POST['regenerate_auth_key'])) {
            // Generate a new secret key
            $new_key = dialogpay_generate_secret_key();
            update_option('dialogpay_auth_secret_key', $new_key);
            // Reset the token state when a new key is generated
            delete_option('dialogpay_token_state');
            echo '<div class="updated"><p>' . esc_html__('Secret key regenerated successfully. Token state reset.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce') . '</p></div>';
        }

        if (isset($_POST['revoke_all_tokens'])) {
            // P8: invalidate every access and refresh token issued so far.
            Dialogpay_API_Auth::revoke_all_tokens();
            delete_option('dialogpay_token_state');
            echo '<div class="updated"><p>' . esc_html__('All API tokens have been revoked. Reveal a new connection token and update it in DialogPay.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce') . '</p></div>';
        }

        if (isset($_POST['reveal_auth_token'])) {
            update_option('dialogpay_token_state', 'revealed');
            $show_token_now = true;
            echo '<div class="updated"><p>' . esc_html__('Token revealed. Please copy it now, as it will not be shown again.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce') . '</p></div>';
        }

        if (isset($_POST['save_settings'])) {
            // Save Webhook Settings
            if (isset($_POST['dialogpay_webhook_url'])) {
                update_option('dialogpay_webhook_url', esc_url_raw(trim($_POST['dialogpay_webhook_url'])));
            }
            if (isset($_POST['dialogpay_webhook_secret'])) {
                update_option('dialogpay_webhook_secret', sanitize_text_field($_POST['dialogpay_webhook_secret']));
            }

            echo '<div class="updated"><p>' . esc_html__('Settings saved successfully.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce') . '</p></div>';
        }
    }

    // Get options
    $secret_key = get_option('dialogpay_auth_secret_key', 'default-secret-key');

    // Auto-fix if it's still default (in case activation hook didn't run)
    if ($secret_key === 'default-secret-key' || empty($secret_key)) {
        $secret_key = dialogpay_generate_secret_key();
        update_option('dialogpay_auth_secret_key', $secret_key);
    }

    $webhook_url = get_option('dialogpay_webhook_url', '');
    $webhook_secret = get_option('dialogpay_webhook_secret', '');
    $token_state = get_option('dialogpay_token_state', 'not_generated');

    // Generate permanent token to display
    $permanent_token = dialogpay_generate_admin_token($secret_key);
    // ensure $show_token_now is defined if it wasn't a POST request
    if (!isset($show_token_now)) {
        $show_token_now = false;
    }
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('DialogPay Settings', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></h1>
        <form method="post" action="">
            <?php wp_nonce_field('dialogpay_save_settings'); ?>

            <h2><?php esc_html_e('Authentication', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">
                        <label><?php esc_html_e('Connection Token', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <?php if ($token_state !== 'revealed'): ?>
                            <?php submit_button(__('Reveal Token', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), 'primary', 'reveal_auth_token', false); ?>
                            <p class="description"><?php echo wp_kses(__('Click to reveal the connection token for <strong>DialogPay</strong> (valid 30 days, renewed automatically by DialogPay). <strong>It will only be shown once.</strong>', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), ['strong' => []]); ?></p>

                        <?php elseif ($token_state === 'revealed' && $show_token_now): ?>
                            <textarea id="dialogpay_permanent_token" class="large-text code" rows="3" readonly style="font-family: monospace;"><?php echo esc_textarea($permanent_token); ?></textarea>
                            <p class="description" style="color: #d63638;"><strong><?php esc_html_e('Copy this token now! It will be permanently hidden after you leave this page.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></strong></p>

                        <?php elseif ($token_state === 'revealed'): ?>
                            <p style="color: #007cba; font-weight: 600;"><?php esc_html_e('Token has been revealed and is now hidden for security.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></p>
                            <p class="description"><?php esc_html_e('If you lost your token, use "Revoke all tokens" below and reveal a new one.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label><?php esc_html_e('Revoke Access', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <?php submit_button(__('Revoke all tokens', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), 'delete', 'revoke_all_tokens', false, ['onclick' => "return confirm('" . esc_js(__('Revoke all API tokens? DialogPay will lose access until you give it a new connection token.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce')) . "');"]); ?>
                        <p class="description"><?php esc_html_e('Immediately blocks every access and connection token issued so far.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></p>
                    </td>
                </tr>
            </table>

            <hr>

            <h2><?php esc_html_e('Webhooks', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></h2>
            <p class="description"><?php esc_html_e('Configure webhooks to receive updates for Order Creation, Update, and Fulfillment.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">
                        <label for="dialogpay_webhook_url"><?php esc_html_e('Webhook URL', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <input type="url" id="dialogpay_webhook_url" name="dialogpay_webhook_url" value="<?php echo esc_attr($webhook_url); ?>" class="regular-text" placeholder="https://your-webhook-url.com">
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="dialogpay_webhook_secret"><?php esc_html_e('Webhook Secret', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <input type="text" id="dialogpay_webhook_secret" name="dialogpay_webhook_secret" value="<?php echo esc_attr($webhook_secret); ?>" class="regular-text">
                        <p class="description"><?php esc_html_e('Secret used to sign the webhook payload (HMAC SHA256).', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></p>
                    </td>
                </tr>
            </table>

            <?php submit_button(__('Save Settings', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), 'primary', 'save_settings'); ?>
        </form>
    </div>
    <?php
}

require_once DIALOGPAY_PLUGIN_DIR . 'admin/abandoned-carts-page.php';
