<?php
/**
 * Plugin Name: Class of Achievers Chatbot & Lead Widget
 * Plugin URI: https://digitalmarketingai.classofachievers.in/features
 * Description: Dynamically embeds a smart AI chatbot on your WordPress site with WhatsApp and Call options. Manage all styling, AI training, and options from your central dashboard.
 * Version: 1.0.0
 * Author: ankurraj01
 * Author URI: https://digitalmarketingai.classofachievers.in/
 * Text Domain: class-of-achievers-chatbot-lead-widget
 * License: GPL2
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Requires PHP: 7.2
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}



// Add a direct link to Settings on the WordPress plugins page
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'smart_ai_chatbot_action_links');
function smart_ai_chatbot_action_links($links) {
    $settings_link = '<a href="options-general.php?page=class-of-achievers-chatbot-lead-widget">Settings</a>';
    array_unshift($links, $settings_link);
    return $links;
}

// Add menu item in WP Settings
add_action('admin_menu', 'smart_ai_chatbot_admin_menu');
function smart_ai_chatbot_admin_menu() {
    add_options_page(
        'Class of Achievers Chatbot Settings', 
        'Class of Achievers Chatbot', 
        'manage_options', 
        'class-of-achievers-chatbot-lead-widget', 
        'smart_ai_chatbot_settings_page'
    );
}

// Display settings page with connection status check
function smart_ai_chatbot_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    
    // Save settings if form is submitted
    if (isset($_POST['smart_ai_chatbot_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['smart_ai_chatbot_nonce'])), 'smart_ai_chatbot_save_settings')) {
        $bot_id = sanitize_text_field($_POST['smart_ai_chatbot_bot_id']);
        update_option('smart_ai_chatbot_bot_id', $bot_id);
        echo '<div class="updated"><p><strong>Settings saved successfully.</strong></p></div>';
    }
    
    $bot_id = get_option('smart_ai_chatbot_bot_id', '');
    $connection_status = 'disconnected';
    $bot_details = null;
    
    // Verify Bot ID by making a remote request to your hosted Fly.io backend
    if (!empty($bot_id)) {
        $response = wp_remote_get("https://digitalmarketingai.fly.dev/chatbot/config/{$bot_id}", array('timeout' => 5));
        
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = wp_remote_retrieve_body($response);
            $bot_details = json_decode($body, true);
            if ($bot_details && !isset($bot_details['error'])) {
                $connection_status = 'connected';
            } else {
                $connection_status = 'invalid';
            }
        } else {
            $connection_status = 'error';
        }
    }
    
    ?>
    <div class="wrap" style="max-width: 800px; margin-top: 20px;">
        <div style="background: #1e1e24; color: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
            
            <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 15px; margin-bottom: 25px;">
                <h1 style="color: #fff; margin: 0; font-size: 24px; font-weight: 700;">🤖 Smart AI Chatbot</h1>
                <a href="https://digitalmarketingai.classofachievers.in/chatbot" target="_blank" style="color: #8a2be2; text-decoration: none; font-weight: 600; font-size: 13px; background: rgba(138, 43, 226, 0.15); padding: 6px 14px; border-radius: 20px; transition: all 0.2s;">Go to Dashboard &rarr;</a>
            </div>

            <!-- Status Alerts -->
            <?php if ($connection_status === 'connected'): ?>
                <div style="background: rgba(37, 211, 102, 0.15); border-left: 4px solid #25D366; color: #dcfce7; padding: 15px; border-radius: 6px; margin-bottom: 25px;">
                    <strong style="color: #25d366;">⚡ Connected Successfully!</strong><br>
                    <span>The Chatbot "<strong><?php echo esc_html($bot_details['name']); ?></strong>" is now active on your website.</span>
                </div>
            <?php elseif ($connection_status === 'invalid'): ?>
                <div style="background: rgba(239, 68, 68, 0.15); border-left: 4px solid #ef4444; color: #fee2e2; padding: 15px; border-radius: 6px; margin-bottom: 25px;">
                    <strong style="color: #ef4444;">❌ Invalid Chatbot ID</strong><br>
                    <span>Please verify the Bot ID from your dashboard and try again.</span>
                </div>
            <?php elseif ($connection_status === 'error'): ?>
                <div style="background: rgba(245, 158, 11, 0.15); border-left: 4px solid #f59e0b; color: #fef3c7; padding: 15px; border-radius: 6px; margin-bottom: 25px;">
                    <strong style="color: #f59e0b;">⚠️ Connection Timeout</strong><br>
                    <span>Unable to connect to the servers to verify your Bot ID. The widget will still attempt to render on front-end.</span>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <?php wp_nonce_field('smart_ai_chatbot_save_settings', 'smart_ai_chatbot_nonce'); ?>
                
                <div style="margin-bottom: 20px;">
                    <label for="smart_ai_chatbot_bot_id" style="display: block; font-weight: 600; font-size: 14px; margin-bottom: 8px; color: #d1d5db;">Chatbot Unique Bot ID</label>
                    <input 
                        type="text" 
                        name="smart_ai_chatbot_bot_id" 
                        id="smart_ai_chatbot_bot_id" 
                        value="<?php echo esc_attr($bot_id); ?>" 
                        placeholder="e.g., 8b065a25-c65d-4076-92d6..." 
                        style="width: 100%; padding: 12px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.15); background: #0c0c0e; color: #fff; font-size: 14px; box-sizing: border-box;"
                        required
                    />
                    <p style="font-size: 12px; color: #9ca3af; margin-top: 6px; line-height: 1.4;">
                        Find this ID in your chatbot dashboard embed code. Example snippet: <code>data-bot-id="YOUR_BOT_ID"</code>.
                    </p>
                </div>

                <div style="margin-top: 30px; display: flex; align-items: center; justify-content: space-between;">
                    <button 
                        type="submit" 
                        style="background: linear-gradient(135deg, #8a2be2, #a855f7); color: #fff; border: none; padding: 12px 30px; border-radius: 30px; font-weight: 600; cursor: pointer; font-size: 14px; box-shadow: 0 4px 15px rgba(138, 43, 226, 0.4); transition: transform 0.2s;"
                    >
                        Save Settings
                    </button>
                    <span style="font-size: 12px; color: #6b7280;">Version 1.0.0</span>
                </div>
            </form>
            
            <div style="margin-top: 35px; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; font-size: 13px; color: #9ca3af; line-height: 1.6;">
                <h3 style="color: #fff; font-size: 15px; margin-top: 0; font-weight: 600;">💡 Centralized Dashboard Management</h3>
                <p>
                    All settings—including <strong>AI Knowledge Training, widget colors, welcome messages, WhatsApp switches, call icons, and lead logs</strong>—are managed centrally on your <a href="https://digitalmarketingai.classofachievers.in/chatbot" target="_blank" style="color: #a855f7; text-decoration: none;">Dashboard</a>. Changes saved there update instantly on your WordPress site!
                </p>
            </div>
            
            <div style="margin-top: 20px; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; font-size: 13px; color: #9ca3af; line-height: 1.6;">
                <h3 style="color: #fff; font-size: 15px; margin-top: 0; font-weight: 600;">💰 Join Our Affiliate Program</h3>
                <p>
                    Earn <strong>recurring commissions</strong> on every purchase made by users you refer. <a href="https://digitalmarketingai.classofachievers.in/affiliate" target="_blank" style="color: #25D366; text-decoration: none; font-weight: 600;">Join the Affiliate Program &rarr;</a>
                </p>
            </div>
            
        </div>
    </div>
    <?php
}

// Inject Chatbot Widget Script to the WordPress Footer
add_action('wp_footer', 'smart_ai_chatbot_inject_footer_script');
function smart_ai_chatbot_inject_footer_script() {
    $bot_id = get_option('smart_ai_chatbot_bot_id', '');
    if (empty($bot_id)) {
        return;
    }
    ?>
    <!-- Smart AI Chatbot Widget -->
    <script 
        src="https://digitalmarketingai.fly.dev/static/chatbot-widget.js" 
        data-bot-id="<?php echo esc_attr($bot_id); ?>" 
        async>
    </script>
    <!-- End Smart AI Chatbot Widget -->
    <?php
}
