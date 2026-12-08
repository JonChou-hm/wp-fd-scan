<?php
namespace PISOL\AAOT\ADMIN;
/**
 * Telegram Notification Action class
 * 
 * Handles Telegram notifications when order tags are assigned
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 * @subpackage Admin
 */

defined('ABSPATH') || exit;

/**
 * Telegram Notification Action - Singleton class
 * 
 * @since 1.0.0
 */
class Telegram_Notification_Action extends Action{

    /**
     * Instance of this class
     *
     * @var Telegram_Notification_Action
     */
    private static $instance = null;

    /**
     * Get the singleton instance
     *
     * @return Telegram_Notification_Action
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Display the Telegram notification settings form
     *
     * @param WP_Post $post Current tag post
     */
    function field($post){
        // Get saved actions data
        $send_telegram = get_post_meta($post->ID, '_pisol_aaot_action_send_telegram', true);
        $telegram_message = get_post_meta($post->ID, '_pisol_aaot_telegram_message', true);
        $telegram_execution_frequency = get_post_meta($post->ID, '_pisol_aaot_telegram_execution_frequency', true);
        
        // Set defaults if empty
        $send_telegram = !empty($send_telegram) ? $send_telegram : '0';
        $telegram_message = !empty($telegram_message) ? $telegram_message : __('New order #{order_id} has been tagged with {tag_name}. Order total: {order_total}', 'auto-assign-order-tags-for-woocommerce');
        $telegram_execution_frequency = !empty($telegram_execution_frequency) ? $telegram_execution_frequency : 'always';
        
        include PISOL_AAOT_FOLDER_PATH . 'admin/templates/telegram-notification-action.php';
    }

    /**
     * Save the Telegram notification settings
     *
     * @param int $post_id Post ID
     * @param WP_Post $post Current post object
     * @param bool $update Whether this is an existing post being updated
     */
    function save($post_id, $post, $update){
        // Save send telegram setting
        $send_telegram = isset($_POST['pisol_aaot_action_send_telegram']) ? '1' : '0';
        update_post_meta($post_id, '_pisol_aaot_action_send_telegram', $send_telegram);

        // Save telegram message
        if (isset($_POST['pisol_aaot_telegram_message'])) {
            $message = sanitize_textarea_field(wp_unslash($_POST['pisol_aaot_telegram_message']));
            update_post_meta($post_id, '_pisol_aaot_telegram_message', $message);
        }
        
        // Save telegram execution frequency
        if (isset($_POST['pisol_aaot_telegram_execution_frequency'])) {
            $execution_frequency = sanitize_text_field(wp_unslash($_POST['pisol_aaot_telegram_execution_frequency']));
            if (!in_array($execution_frequency, array('always', 'once'))) {
                $execution_frequency = 'always';
            }
            update_post_meta($post_id, '_pisol_aaot_telegram_execution_frequency', $execution_frequency);
        }
    }    /**
     * Maybe send telegram notification when a tag is applied
     *
     * @param int $tag_id Tag ID that was applied
     * @param int $order_id Order ID the tag was applied to
     */
    public function action($tag_id, $order_id, $source, $force = false) {
        // Check if Telegram notification is enabled for this tag
        $send_telegram = get_post_meta($tag_id, '_pisol_aaot_action_send_telegram', true);
        if ('1' !== $send_telegram) {
            return;
        }
        
        // Check execution frequency
        $execution_frequency = get_post_meta($tag_id, '_pisol_aaot_telegram_execution_frequency', true);

        if($force) {
            $execution_frequency = 'always';
        }

        if (empty($execution_frequency)) {
            $execution_frequency = 'always';
        }
        
        // If set to execute only once, check if we've already sent a telegram for this tag-order combination
        if ($execution_frequency === 'once') {
            // Get WC_Order object for proper HPOS support
            $order = wc_get_order($order_id);
            if (!$order) {
                return;
            }
            
            $executed_actions = $order->get_meta('_pisol_aaot_executed_telegram_actions', true);
            if (!is_array($executed_actions)) {
                $executed_actions = array();
            }
            
            // If this tag's telegram has already been sent for this order, don't send again
            if (in_array($tag_id, $executed_actions)) {
                return;
            }
            
            // Add this tag to the list of executed telegram actions for this order
            $executed_actions[] = $tag_id;
            $order->update_meta_data('_pisol_aaot_executed_telegram_actions', $executed_actions);
            $order->save_meta_data();
        }

        // Get bot token and channel ID from settings
        $bot_token = get_option('pisol_aaot_telegram_bot_token', '');
        $channel_id = get_option('pisol_aaot_telegram_channel_id', '');
        
        // If token or channel ID is missing, don't send notification
        if (empty($bot_token) || empty($channel_id)) {
            return;
        }

        // Get message template
        $message = get_post_meta($tag_id, '_pisol_aaot_telegram_message', true);
        
        // Process message with shortcodes (use plain text for Telegram)
        $message = Common::process_message($message, $order_id, $tag_id, false);
        
        // Allow filtering the telegram message
        $message = apply_filters('pisol_aaot_telegram_message', $message, $tag_id, $order_id);
        
        // Allow filtering the telegram bot token
        $bot_token = apply_filters('pisol_aaot_telegram_bot_token', $bot_token, $tag_id, $order_id);
        
        // Allow filtering the telegram channel ID 
        $channel_id = apply_filters('pisol_aaot_telegram_channel_id', $channel_id, $tag_id, $order_id);

        // Send the message to Telegram
        $this->send_telegram_message($bot_token, $channel_id, $message);
    }

    /**
     * Send message to Telegram
     *
     * @param string $bot_token Telegram bot token
     * @param string $channel_id Telegram channel ID
     * @param string $message Message to send
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    private function send_telegram_message($bot_token, $channel_id, $message) {
        $url = "https://api.telegram.org/bot{$bot_token}/sendMessage";
        
        // Strip HTML tags and decode entities as Telegram only supports limited HTML formatting
        $message = wp_strip_all_tags($message);
        $message = html_entity_decode($message, ENT_QUOTES, 'UTF-8');
        
        $args = array(
            'body' => array(
                'chat_id' => $channel_id,
                'text' => $message,
                // Changed from HTML to plain text mode since we're stripping all HTML
                'parse_mode' => '', 
            ),
            'timeout' => 30,
        );
        
        $response = wp_remote_post($url, $args);
        
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            pisol_aaot_error_log("Telegram API request failed: " . $error_message, 'telegram_error');
            return $response;
        }
        
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if (!isset($result['ok']) || $result['ok'] !== true) {
            $error_description = isset($result['description']) ? $result['description'] : __('Unknown Telegram API error', 'auto-assign-order-tags-for-woocommerce');
            $error_code = isset($result['error_code']) ? $result['error_code'] : 'unknown';
            
            pisol_aaot_error_log("Telegram API error: Code {$error_code} - {$error_description}", 'telegram_error');
            return new \WP_Error('telegram_api_error', $error_description);
        }
        
        return true;
    }
}