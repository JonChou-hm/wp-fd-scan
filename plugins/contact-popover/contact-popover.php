<?php 
/**
 * Plugin name: Contact Popover
 * Description: A simple plugin to display contact information using a popover feature.
 * Version:     1.0.2
 * Author:      MD.Muslim
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Text Domain: contact-popover
 * Domain Path: /languages
 */

 // Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
    exit;
}

// Define plugin path constant.
define('CONTPO_PLUGIN_PATH', plugin_dir_path(__FILE__));

/**
 * Main plugin class.
 */
class contpo_contact_popover {

    /**
     * Constructor - Add necessary WordPress hooks.
     */
    public function __construct() {
        add_action('admin_menu', [$this, 'contpo_admin_menu_page']);
        add_action('admin_init', [$this, 'contpo_register_settings']);
        add_shortcode('contpo_contact_popover', [$this, 'contpo_contact_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'contpo_enqueue_frontend_assets']);
    }

    /**
     * Enqueue frontend assets (CSS).
     */
    public function contpo_enqueue_frontend_assets() {
        wp_enqueue_style(
            'contpo-style',
            plugins_url('assets/css/contpo-style.css', __FILE__),
            [],
            '1.0'
        );
    }

    /**
     * Register plugin settings.
     */
    public function contpo_register_settings() {
        require_once CONTPO_PLUGIN_PATH . 'includes/register-settings.php';
    }

    /**
     * Add admin menu page for plugin settings.
     */
    public function contpo_admin_menu_page() {
        add_menu_page(
            'Contact Popover Settings',
            'Contact Popover',
            'manage_options',
            'contact-popover',
            [$this, 'contpo_admin_menu_page_settings'],
            'dashicons-email-alt',
            64
        );
    }

    /**
     * Render admin settings page.
     */
    public function contpo_admin_menu_page_settings() {
        require_once CONTPO_PLUGIN_PATH . 'includes/admin-page.php';
    }

    /**
     * Shortcode handler to display the contact popover.
     */
    public function contpo_contact_shortcode() {
        $contpo_name = esc_html(get_option('contpo_contact_name', ''));
        $contpo_phone = esc_html(get_option('contpo_contact_phone', ''));
        $contpo_email = esc_html(get_option('contpo_contact_email', ''));
        $contpo_address = esc_html(get_option('contpo_contact_address', ''));
        $contpo_website = esc_html(get_option('contpo_contact_website', ''));
        $contpo_position = esc_html(get_option('contpo_contact_position', 'top'));
        $contpo_button_color = esc_html(get_option('contpo_button_color', '#0073aa'));
        $contpo_button_text_color = esc_html(get_option('contpo_button_text_color', '#ffffff'));
        $contpo_close_btn_color = esc_html(get_option('contpo_close_button_color', '#eeeeee'));
        $contpo_close_btn_text_color = esc_html(get_option('contpo_close_button_text_color', '#000000'));

        ob_start();
        ?>
            <div class="contpo-wrapper">
                <button 
                    popovertarget="contpoPopover"
                    class="contpo-button <?php echo esc_attr($this->get_button_position_class($contpo_position)); ?>"
                    style="background-color: <?php echo esc_attr($contpo_button_color); ?>; color: <?php echo esc_attr($contpo_button_text_color); ?>;">
                    Show Contact Info
                </button>

                <div id="contpoPopover" popover class="contpo-popover">
                    <p><strong>Name :</strong> <?php echo esc_html($contpo_name); ?></p>
                    <p><strong>Phone :</strong> <?php echo esc_html($contpo_phone); ?></p>
                    <p><strong>Email :</strong> <?php echo esc_html($contpo_email); ?></p>
                    <p><strong>Address :</strong> <?php echo esc_html($contpo_address); ?></p>
                    <p><strong>Website :</strong> <a href="<?php echo esc_attr($contpo_website); ?>" target="_blank"><?php echo esc_html($contpo_website); ?></a></p>

                    <button popovertarget="contpoPopover" class="contpo-close-btn"
                        style="background-color: <?php echo esc_attr($contpo_close_btn_color); ?>; color: <?php echo esc_attr($contpo_close_btn_text_color); ?>;">
                        Close
                    </button>
                </div>
            </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Helper function to get button positioning style.
     */
    private function get_button_position_class($contpo_position) { 
      return 'contpo-pos-' . esc_attr($contpo_position);
    }
}

new contpo_contact_popover();





