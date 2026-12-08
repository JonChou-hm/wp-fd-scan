<?php
namespace PISOL\AAOT\ADMIN;
/**
 * Email Notification Action class
 * 
 * Handles email notifications when order tags are assigned
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 * @subpackage Admin
 */

defined('ABSPATH') || exit;

/**
 * Email Notification Action - Singleton class
 * 
 * @since 1.0.0
 */
class Email_Notification_Action Extends Action{

    /**
     * Instance of this class
     *
     * @var Email_Notification_Action
     */
    private static $instance = null;

    /**
     * Get the singleton instance
     *
     * @return Email_Notification_Action
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    function field($post){
        // Get saved actions data
        $send_email = get_post_meta($post->ID, '_pisol_aaot_action_send_email', true);
        $email_recipient = get_post_meta($post->ID, '_pisol_aaot_email_recipient', true);
        $email_subject = get_post_meta($post->ID, '_pisol_aaot_email_subject', true);
        $email_message = get_post_meta($post->ID, '_pisol_aaot_email_message', true);
        $email_execution_frequency = get_post_meta($post->ID, '_pisol_aaot_email_execution_frequency', true);
        
        // Set defaults if empty
        $send_email = !empty($send_email) ? $send_email : '0';
        $email_recipient = !empty($email_recipient) ? $email_recipient : get_option('admin_email');
        $email_subject = !empty($email_subject) ? $email_subject : __('New order with tag: {tag_name}', 'auto-assign-order-tags-for-woocommerce');
        $email_message = !empty($email_message) ? $email_message : __('A new order #{order_id} has been tagged with {tag_name}.', 'auto-assign-order-tags-for-woocommerce');
        $email_execution_frequency = !empty($email_execution_frequency) ? $email_execution_frequency : 'always';
        
        include PISOL_AAOT_FOLDER_PATH . 'admin/templates/email-notification-action.php';
    }

    function save($post_id, $post, $update){
        // Save send email setting
        $send_email = isset($_POST['pisol_aaot_action_send_email']) ? '1' : '0';
        update_post_meta($post_id, '_pisol_aaot_action_send_email', $send_email);

        // Save email recipient
        if (isset($_POST['pisol_aaot_email_recipient'])) {
            $recipients = sanitize_text_field(wp_unslash($_POST['pisol_aaot_email_recipient']));
            update_post_meta($post_id, '_pisol_aaot_email_recipient', $recipients);
        }

        // Save email subject
        if (isset($_POST['pisol_aaot_email_subject'])) {
            $subject = sanitize_text_field(wp_unslash($_POST['pisol_aaot_email_subject']));
            update_post_meta($post_id, '_pisol_aaot_email_subject', $subject);
        }

        // Save email message
        if (isset($_POST['pisol_aaot_email_message'])) {
            $message = sanitize_textarea_field(wp_unslash($_POST['pisol_aaot_email_message']));
            update_post_meta($post_id, '_pisol_aaot_email_message', $message);
        }
        
        // Save email execution frequency
        if (isset($_POST['pisol_aaot_email_execution_frequency'])) {
            $execution_frequency = sanitize_text_field(wp_unslash($_POST['pisol_aaot_email_execution_frequency']));
            if (!in_array($execution_frequency, array('always', 'once'))) {
                $execution_frequency = 'always';
            }
            update_post_meta($post_id, '_pisol_aaot_email_execution_frequency', $execution_frequency);
        }
    }   /**
     * Maybe send email notification when a tag is applied
     *
     * @param int $tag_id Tag ID that was applied
     * @param int $order_id Order ID the tag was applied to
     */
    public function action($tag_id, $order_id, $source, $force = false) {
        $send_email = get_post_meta($tag_id, '_pisol_aaot_action_send_email', true);
        if ('1' !== $send_email) {
            return;
        }
        
        // Check execution frequency
        $execution_frequency = get_post_meta($tag_id, '_pisol_aaot_email_execution_frequency', true);

        if($force) {
            $execution_frequency = 'always';
        }

        if (empty($execution_frequency)) {
            $execution_frequency = 'always';
        }

        $order = wc_get_order($order_id);
        
        // If set to execute only once, check if we've already sent an email for this tag-order combination
        if ($execution_frequency === 'once') {
            // Get WC_Order object for proper HPOS support
            
            if (!$order) {
                return;
            }
            
            $executed_actions = $order->get_meta('_pisol_aaot_executed_email_actions', true);
            if (!is_array($executed_actions)) {
                $executed_actions = array();
            }
            
            // If this tag's email has already been sent for this order, don't send again
            if (in_array($tag_id, $executed_actions)) {
                return;
            }
            
            // Add this tag to the list of executed email actions for this order
            $executed_actions[] = $tag_id;
            $order->update_meta_data('_pisol_aaot_executed_email_actions', $executed_actions);
            $order->save_meta_data();
        }

        // Get email content
        $email_recipient = get_post_meta($tag_id, '_pisol_aaot_email_recipient', true);
        $email_subject = get_post_meta($tag_id, '_pisol_aaot_email_subject', true);
        $email_message = get_post_meta($tag_id, '_pisol_aaot_email_message', true);

        if($order){
            $customer_email = $order->get_billing_email();

            $email_recipient = str_replace('{billing_email}', $customer_email, $email_recipient);
        }
        
        // Process subject with shortcodes (using plain text for subject)
        $email_subject = Common::process_message($email_subject, $order_id, $tag_id, false);
        
        // Allow filtering the email subject
        $email_subject = apply_filters('pisol_aaot_email_subject', $email_subject, $tag_id, $order_id);

        // Process message with shortcodes (using HTML for message body)
        $email_message = Common::process_message($email_message, $order_id, $tag_id, true);
        
        // Allow filtering the email message
        $email_message = apply_filters('pisol_aaot_email_message', $email_message, $tag_id, $order_id);
        
        // Allow filtering the email recipient
        $email_recipient = apply_filters('pisol_aaot_email_recipient', $email_recipient, $tag_id, $order_id);

        if (!empty($email_recipient)) {
            self::send_email($email_recipient, $email_subject, $email_message);
        }
    }

    static function send_email($email_recipient, $email_subject, $email_message){
        if(!function_exists('WC')) {
            return false;
        }
        
        $mailer = WC()->mailer();
        $email_heading = $email_subject;
        $message_body  = $email_message;

        $wrapped_message = $mailer->wrap_message( $email_heading, $message_body );
        $headers = array('Content-Type: text/html; charset=UTF-8');
        return $mailer->send( $email_recipient, $email_subject, $wrapped_message, $headers );
    }
}