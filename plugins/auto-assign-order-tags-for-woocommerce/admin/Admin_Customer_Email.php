<?php
namespace PISOL\AAOT\ADMIN;

defined('ABSPATH') || exit;

/**
 * Class for adding order tags to admin order emails
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */
class Admin_Customer_Email {

    /**
     * The single instance of this class
     *
     * @var Admin_Customer_Email
     */
    private static $instance = null;

    /**
     * Email position options
     *
     * @var array
     */
    private $positions = array();

    /**
     * Main instance
     * 
     * Ensures only one instance is loaded or can be loaded.
     *
     * @return Admin_Email
     */
    public static function get_instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    public function __construct() {
        
        add_action('init', array($this, 'init'));
        // Register setting
        add_action('admin_init', array($this, 'register_settings'));

        // Add settings to WooCommerce email settings
        add_filter('woocommerce_email_settings', array($this, 'add_email_settings'));

        // Hook into admin emails at the appropriate position
        $this->hook_email_actions();
    }

    function init(){
        $this->positions = array(
            'after_table' => __('After order details table', 'auto-assign-order-tags-for-woocommerce'),
            'before_table' => __('Before order details table', 'auto-assign-order-tags-for-woocommerce'),
            'disabled' => __('Do not show', 'auto-assign-order-tags-for-woocommerce')
        );
    }

    /**
     * Register plugin settings
     */
    public function register_settings() {
        

        register_setting(
            'pisol_aaot_settings',
            'pisol_aaot_email_position',
            array(
                'default' => 'after_table',
                'sanitize_callback' => array($this, 'sanitize_position')
            )
        );

        register_setting(
            'pisol_aaot_settings',
            'pisol_aaot_customer_email_position',
            array(
                'default' => 'disabled',
                'sanitize_callback' => array($this, 'sanitize_position')
            )
        );
    }

    /**
     * Add settings to WooCommerce email settings
     *
     * @param array $settings WooCommerce email settings
     * @return array Modified settings
     */
    public function add_email_settings($settings) {
        // Simple check to prevent duplicate settings - look for our unique setting ID
        foreach ($settings as $setting) {
            if (isset($setting['id']) && 'pisol_aaot_email_position' === $setting['id']) {
                return $settings; // Settings already added, return unchanged
            }
        }

        // Add our settings at the end of the array
        $settings[] = array(
            'title' => __('Order Tags Display', 'auto-assign-order-tags-for-woocommerce'),
            'type' => 'title',
            'desc' => __('Control how order tags appear in admin order notification emails.', 'auto-assign-order-tags-for-woocommerce'),
            'id' => 'pisol_aaot_email_options'
        );

        $settings[] = array(
            'title' => __('Tags Position in Admin Emails', 'auto-assign-order-tags-for-woocommerce'),
            'desc' => __('Choose where to display order tags in admin notification emails.', 'auto-assign-order-tags-for-woocommerce'),
            'id' => 'pisol_aaot_email_position',
            'default' => 'after_table',
            'type' => 'select',
            'options' => $this->positions,
            'class' => 'wc-enhanced-select'
        );

        $settings[] = array(
            'title' => __('Tags Position in Customer Emails', 'auto-assign-order-tags-for-woocommerce'),
            'desc' => __('Choose where to display order tags in customer notification emails.', 'auto-assign-order-tags-for-woocommerce'),
            'id' => 'pisol_aaot_customer_email_position',
            'default' => 'disabled',
            'type' => 'select',
            'options' => $this->positions,
            'class' => 'wc-enhanced-select'
        );

        $settings[] = array(
            'type' => 'sectionend',
            'id' => 'pisol_aaot_email_options'
        );

        return $settings;
    }

    /**
     * Sanitize position setting
     *
     * @param string $value Position value
     * @return string Sanitized value
     */
    public function sanitize_position($value) {
        if (!isset($this->positions[$value])) {
            return 'after_table'; // Default
        }
        return $value;
    }

    /**
     * Hook into email actions based on chosen position
     */
    public function hook_email_actions() {
        $position = get_option('pisol_aaot_email_position', 'after_table');

        if ('disabled' !== $position) {
            // Only add to admin emails, not customer emails
            $admin_email_types = array(
                'new_order',
                'cancelled_order',
                'failed_order'
            );

            foreach ($admin_email_types as $email_type) {
                if ('before_table' === $position) {
                    add_action('woocommerce_email_before_order_table', array($this, 'display_order_tags'), 10, 4);
                } else { // Default to after_table
                    add_action('woocommerce_email_after_order_table', array($this, 'display_order_tags'), 10, 4);
                }
            }
        }

        $customer_position = get_option('pisol_aaot_customer_email_position', 'disabled');
        if ('disabled' !== $customer_position) {
            $customer_email_types = array(
                'customer_processing_order',
                'customer_completed_order',
                'customer_refunded_order',
                'customer_invoice',
            );

            foreach ($customer_email_types as $email_type) {
                if ('before_table' === $customer_position) {
                    add_action('woocommerce_email_before_order_table', array($this, 'display_order_tags_customer'), 10, 4);
                } else { // Default to after_table
                    add_action('woocommerce_email_after_order_table', array($this, 'display_order_tags_customer'), 10, 4);
                }
            }
        }
    }

    /**
     * Display order tags in the email
     *
     * @param \WC_Order $order Order object
     * @param bool $sent_to_admin Whether the email is sent to admin
     * @param bool $plain_text Whether email is plain text
     * @param \WC_Email $email Email object
     */
    public function display_order_tags($order, $sent_to_admin, $plain_text, $email) {
        // Only show in admin emails
        if (!$sent_to_admin) {
            return;
        }

        // Get email ID to ensure we only show in relevant emails
        $email_id = $email->id;
        if (!in_array($email_id, array('new_order', 'cancelled_order', 'failed_order'), true)) {
            return;
        }

        // Get assigned tags
        $tag_ids = $order->get_meta('_aaot_order_tags', true);
        if (!is_array($tag_ids) || empty($tag_ids)) {
            return;
        }

        // Start output
        if ($plain_text) {
            echo "\n\n" . esc_html__('Order Tags:', 'auto-assign-order-tags-for-woocommerce') . "\n\n";
            foreach ($tag_ids as $tag_id) {
                echo "- " . esc_html(get_the_title($tag_id)) . "\n";
            }
            echo "\n\n";
        } else {
            echo '<h2>' . esc_html__('Order Tags', 'auto-assign-order-tags-for-woocommerce') . '</h2>';
            echo '<div class="pisol-aaot-email-tags" style="margin-bottom: 20px;">';
            
            foreach ($tag_ids as $tag_id) {
                // Get the tag color
                $color = get_post_meta($tag_id, '_pisol_aaot_tag_color', true);
                if (empty($color)) {
                    $color = '#aaaaaa'; // Default color
                }
                
                // Get contrasting text color for better visibility
                $text_color = $this->get_contrasting_text_color($color);
                
                // Get the tag description
                $tag = get_post($tag_id);
                $description = '';
                if ($tag && $tag->post_type === 'pisol_aaot_tags') {
                    $description = wp_strip_all_tags($tag->post_content);
                }
                $description_attr = !empty($description) ? ($description) : '';
                
                // Output the tag with inline styles for email compatibility
                echo '<span style="display: inline-block; margin: 0 5px 5px 0; padding: 5px 10px; border-radius: 3px; background-color: ' 
                    . esc_attr($color) . '; color: ' . esc_attr($text_color) 
                    . ';" title="' . esc_attr($description_attr) . '">' . esc_html(get_the_title($tag_id)) . '</span>';
            }
            
            echo '</div>';
        }
    }

    public function display_order_tags_customer($order, $sent_to_admin, $plain_text, $email) {
        // Only show in admin emails
        if ($sent_to_admin) {
            return;
        }

        // Get email ID to ensure we only show in relevant emails
        $email_id = $email->id;
        if (!in_array($email_id, array(
                'customer_processing_order',
                'customer_completed_order',
                'customer_refunded_order',
                'customer_invoice',
            ), true)) {
            return;
        }

        // Get assigned tags
        $tag_ids = $order->get_meta('_aaot_order_tags', true);
        if (!is_array($tag_ids) || empty($tag_ids)) {
            return;
        }

        // Start output
        if ($plain_text) {
            echo "\n\n" . esc_html__('Order Tags:', 'auto-assign-order-tags-for-woocommerce') . "\n\n";
            foreach ($tag_ids as $tag_id) {
                echo "- " . esc_html(get_the_title($tag_id)) . "\n";
            }
            echo "\n\n";
        } else {
            echo '<h2>' . esc_html__('Order Tags', 'auto-assign-order-tags-for-woocommerce') . '</h2>';
            echo '<div class="pisol-aaot-email-tags" style="margin-bottom: 20px;">';
            
            foreach ($tag_ids as $tag_id) {
                // Get the tag color
                $color = get_post_meta($tag_id, '_pisol_aaot_tag_color', true);
                if (empty($color)) {
                    $color = '#aaaaaa'; // Default color
                }
                
                // Get contrasting text color for better visibility
                $text_color = $this->get_contrasting_text_color($color);
                
                // Get the tag description
                $tag = get_post($tag_id);
                $description = '';
                if ($tag && $tag->post_type === 'pisol_aaot_tags') {
                    $description = wp_strip_all_tags($tag->post_content);
                }
                $description_attr = !empty($description) ? ($description) : '';
                
                // Output the tag with inline styles for email compatibility
                echo '<span style="display: inline-block; margin: 0 5px 5px 0; padding: 5px 10px; border-radius: 3px; background-color: ' 
                    . esc_attr($color) . '; color: ' . esc_attr($text_color) 
                    . ';" title="' . esc_attr($description_attr) . '">' . esc_html(get_the_title($tag_id)) . '</span>';
            }
            
            echo '</div>';
        }
    }

    /**
     * Get contrasting text color (black or white) based on background color
     * 
     * @param string $hex_color Hex color code
     * @return string Black or white color code
     */
    private function get_contrasting_text_color($hex_color) {
        // Remove # if present
        $hex_color = ltrim($hex_color, '#');
        
        // Convert to RGB
        $r = hexdec(substr($hex_color, 0, 2));
        $g = hexdec(substr($hex_color, 2, 2));
        $b = hexdec(substr($hex_color, 4, 2));
        
        // Calculate luminance
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        
        return ($luminance > 0.5) ? '#000000' : '#ffffff';
    }
}