<?php
/**
 * Plugin Name: Zeventra – Event Calendar, Ticketing & Booking Manager with Elementor
 * Description: Free Stripe payments, QR tickets & check-in, recurring events, and Elementor widgets for WordPress event calendars, booking, and ticketing.
 * Version: 1.1.3
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Plugin URI: https://zeventra.zozothemes.com/
 * Author: zozothemes
 * Author URI: https://zozothemes.com
 * Text Domain: zeventra
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Zeventra;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants
define( 'ZEVENTRA_VERSION', '1.1.3' );
define( 'ZEVENTRA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZEVENTRA_PLUGIN_FILE', __FILE__ );
define( 'ZEVENTRA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

class Plugin {

    private static $instance = null;

    public static function get_instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_filter( 'body_class', [ $this, 'body_class' ] );
        add_action( 'admin_notices', [ $this, 'elementor_required_notice' ] );
        add_action( 'wp_footer', [ $this, 'render_booking_modal' ], 5 );

        $this->load_dependencies();
        $this->load_assets();

        // Template loaders
        add_filter( 'template_include', [ $this, 'load_templates' ], 99 );


        // Activation/Deactivation
        register_activation_hook( ZEVENTRA_PLUGIN_FILE, [ $this, 'activate' ] );
        register_deactivation_hook( ZEVENTRA_PLUGIN_FILE, [ $this, 'deactivate' ] );
    }

    /**
     * Add zeventra body class to the body tag.
     *
     * @param array $classes
     * @return array
     */
    public function body_class( $classes ) {
        $classes[] = 'zeventra';
        return $classes;
    }

    /**
     * Show Elementor-required notice only on Zeventra-relevant admin screens.
     *
     * @return void
     */
    public function elementor_required_notice() {
        if ( did_action( 'elementor/loaded' ) ) {
            return;
        }

        echo '<div class="notice notice-warning"><p>';
        echo '<strong>' . esc_html__( 'Zeventra:', 'zeventra' ) . '</strong> ';
        echo esc_html__( 'Elementor is required for Elementor widgets.', 'zeventra' );
        echo '</p></div>';
    }

    /**
     * Output booking modal markup on single events (native + Elementor templates).
     *
     * @return void
     */
    public function render_booking_modal() {
        if ( is_admin() || ! is_singular( 'zozo_event' ) ) {
            return;
        }

        if ( did_action( 'zozo_booking_modal_printed' ) ) {
            return;
        }

        do_action( 'zozo_booking_modal_printed' );
        ?>
            <div id="zozo-booking-modal" class="zozo-booking-modal">
                <div class="zozo-booking-modal-overlay"></div>
                <div class="zozo-booking-modal-content">
                    <button type="button" class="zozo-booking-close"><i class="fa-solid fa-xmark"></i></button>
                    <div id="zozo-booking-modal-body"></div>
                </div>
            </div>
        <?php
        if ( class_exists( '\Zeventra\Frontend\Shortcodes' ) ) {
            \Zeventra\Frontend\Shortcodes::login_modal();
        }
    }

    public function load_dependencies() {
        require_once ZEVENTRA_PLUGIN_DIR . 'includes/Dependencies.php';
    }

    /**
     * Load centralized CSS/JS asset manager.
     *
     * @return void
     */
    public function load_assets() {
        require_once ZEVENTRA_PLUGIN_DIR . 'includes/Assets.php';
    }

    public function load_templates($template) {
        if (is_singular('zozo_event')) {
            $custom = ZEVENTRA_PLUGIN_DIR . 'cpts/templates/single-event.php';
            if (file_exists($custom)) {
                return $custom;
            }
        }

        if ( is_singular( 'zozo_schedule' ) ) {
            $custom = ZEVENTRA_PLUGIN_DIR . 'cpts/templates/schedule.php';
            if ( file_exists( $custom ) ) {
                return $custom;
            }
        }

        if (is_tax('zozo_organizer')) {
            $custom = ZEVENTRA_PLUGIN_DIR . 'cpts/templates/organizer.php';
            if (file_exists($custom)) {
                return $custom;
            }
        }

        if (is_tax('zozo_location')) {
            $custom = ZEVENTRA_PLUGIN_DIR . 'cpts/templates/location.php';
            if (file_exists($custom)) {
                return $custom;
            }
        }

        if (is_tax('zozo_speaker')) {
            $custom = ZEVENTRA_PLUGIN_DIR . 'cpts/templates/speaker.php';
            if (file_exists($custom)) {
                return $custom;
            }
        }

        if (is_tax(['zozo_event_category', 'zozo_event_tag', 'zozo_event_label'])) {
            $custom = ZEVENTRA_PLUGIN_DIR . 'cpts/templates/taxonomy-event.php';
            if (file_exists($custom)) {
                return $custom;
            }
        }

        if (is_post_type_archive('zozo_event')) {
            $custom = ZEVENTRA_PLUGIN_DIR . 'cpts/templates/archive-event.php';
            if (file_exists($custom)) {
                return $custom;
            }
        }

        return $template;
    }

    public static function activate() {
        if ( function_exists( 'flush_rewrite_rules' ) ) {
            flush_rewrite_rules();
        }
    }

    public static function deactivate() {
        // Clear Zeventra-owned cron so it does not remain scheduled after deactivation.
        wp_clear_scheduled_hook( 'zozo_eb_daily_occurrence_sync' );

        if ( function_exists( 'flush_rewrite_rules' ) ) {
            flush_rewrite_rules();
        }
    }

}

Plugin::get_instance();
