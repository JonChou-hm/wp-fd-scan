<?php
/**
 * Plugin Name: SMSTunnel Notifications for Elementor Forms
 * Plugin URI: https://smstunnel.io/integrations/elementor-forms
 * Description: Send SMS notifications via SMSTunnel when Elementor Forms are submitted. Adds an SMS action to Elementor Form widget. Optional end-to-end encryption.
 * Version: 1.0.3
 * Author: SMSTunnel.io
 * Author URI: https://smstunnel.io
 * Text Domain: smstunnel-notifications-for-elementor-forms
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Requires Plugins: elementor, smstunnel
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SMSTUNNEL_ELEMENTOR_VERSION', '1.0.3');
define('SMSTUNNEL_ELEMENTOR_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SMSTUNNEL_ELEMENTOR_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SMSTUNNEL_ELEMENTOR_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main SMSTunnel Notifications for Elementor Forms Plugin Class
 */
class SMSTunnel_Elementor_Forms {

    /**
     * Singleton instance
     */
    private static $instance = null;

    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        // This object is created on plugins_loaded, so the actions are registered on
        // Elementor Pro's own hook, which only fires when Elementor Pro is active.
        add_action('elementor_pro/forms/actions/register', array($this, 'register_form_action'));
        add_action('admin_notices', array($this, 'check_dependencies'));
        add_filter('plugin_row_meta', array($this, 'add_play_badge_to_plugin_row'), 10, 2);
    }

    /**
     * Display admin notices for missing dependencies
     */
    public function check_dependencies() {
        // Only the people who can install and activate the missing plugins need these notices.
        if (!current_user_can('activate_plugins')) {
            return;
        }

        if (!did_action('elementor_pro/init')) {
            echo '<div class="notice notice-error"><p>';
            echo wp_kses(
                __('<strong>SMSTunnel Notifications for Elementor Forms</strong> requires <strong>Elementor Pro</strong> to be installed and activated.', 'smstunnel-notifications-for-elementor-forms'),
                array('strong' => array())
            );
            echo '</p></div>';
            return;
        }

        if (!function_exists('smstunnel_send_sms')) {
            echo '<div class="notice notice-warning is-dismissible"><p>';
            echo wp_kses(
                sprintf(
                    /* translators: %s: URL to SMSTunnel plugin page */
                    __('<strong>SMSTunnel Notifications for Elementor Forms</strong>: The SMSTunnel plugin is not active. SMS notifications will not be sent until you install and configure the <a href="%s" target="_blank">SMSTunnel</a> plugin.', 'smstunnel-notifications-for-elementor-forms'),
                    'https://smstunnel.io/wordpress'
                ),
                array(
                    'strong' => array(),
                    'a'      => array(
                        'href'   => array(),
                        'target' => array(),
                    ),
                )
            );
            echo '</p>';
            echo wp_kses_post(self::app_note());
            echo '</div>';
        }
    }

    /**
     * Official Google Play badge, linked to the SMSTunnel app.
     *
     * The image ships with the plugin, so nothing is loaded from a remote host.
     *
     * @param int $height Badge height in pixels.
     * @return string Escaped HTML.
     */
    private static function play_badge($height = 48) {
        $height = (int) $height;

        return '<a href="' . esc_url('https://play.google.com/store/apps/details?id=io.smstunnel.app') . '" target="_blank" rel="noopener noreferrer">'
            . '<img src="' . esc_url(plugins_url('images/google-play-badge.png', __FILE__)) . '"'
            . ' alt="' . esc_attr__('Get it on Google Play', 'smstunnel-notifications-for-elementor-forms') . '"'
            . ' width="' . (int) round($height * 646 / 250) . '" height="' . $height . '">'
            . '</a>';
    }

    /**
     * Short note about the phone app, followed by the badge.
     *
     * @return string Escaped HTML.
     */
    public static function app_note() {
        return '<p>' . esc_html__('You also need the SMSTunnel app on your phone.', 'smstunnel-notifications-for-elementor-forms') . ' ' . self::play_badge() . '</p>';
    }

    /**
     * Add the Google Play badge to this plugin's row on the Plugins page.
     *
     * @param string[] $links Links in the plugin row.
     * @param string   $file  Basename of the plugin in this row.
     * @return string[] Links in the plugin row.
     */
    public function add_play_badge_to_plugin_row($links, $file) {
        if (plugin_basename(__FILE__) === $file) {
            $links[] = self::play_badge(28);
        }
        return $links;
    }

    /**
     * Register form action
     */
    public function register_form_action($form_actions_registrar) {
        // The action classes extend Elementor Pro's base class; without it, loading them would stop the site.
        if (!class_exists('\ElementorPro\Modules\Forms\Classes\Action_Base')) {
            return;
        }

        require_once SMSTUNNEL_ELEMENTOR_PLUGIN_DIR . 'includes/class-sms-action.php';

        $form_actions_registrar->register(new SMSTunnel_Elementor_SMS_Action());
        $form_actions_registrar->register(new SMSTunnel_Elementor_SMS_2_Action());
    }
}

// Initialize plugin
add_action('plugins_loaded', function() {
    SMSTunnel_Elementor_Forms::get_instance();
}, 20);
