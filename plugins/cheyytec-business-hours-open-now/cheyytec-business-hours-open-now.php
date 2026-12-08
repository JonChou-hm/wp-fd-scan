<?php

/**
 * Plugin Name:       Cheyytec Business Hours & Open Now
 * Plugin URI:        https://wordpress.org/plugins/cheyytec-business-hours-open-now/
 * Description:       Show your business opening hours and a live "Open now / Closed" badge anywhere with a shortcode. Set your weekly schedule and let visitors know if you are open right now.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            laylon2021
 * Author URI:        https://profiles.wordpress.org/laylon2021/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cheyytec-business-hours-open-now
 *
 *
 * @package CheyytecBusinessHoursOpenNow
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
    // No direct access.
}
define( 'CHEYYTEC_BHO_VERSION', '1.1.0' );
define( 'CHEYYTEC_BHO_FILE', __FILE__ );
define( 'CHEYYTEC_BHO_PATH', plugin_dir_path( __FILE__ ) );
define( 'CHEYYTEC_BHO_URL', plugin_dir_url( __FILE__ ) );
define( 'CHEYYTEC_BHO_OPTION', 'cheyytec_bho_hours' );
if ( !function_exists( 'cheyytec_bho_fs' ) ) {
    /**
     * Freemius SDK access wrapper.
     *
     * @return Freemius
     */
    function cheyytec_bho_fs() {
        global $cheyytec_bho_fs;
        if ( !isset( $cheyytec_bho_fs ) ) {
            require_once CHEYYTEC_BHO_PATH . 'freemius/start.php';
            $cheyytec_bho_fs = fs_dynamic_init( array(
                'id'               => '34276',
                'slug'             => 'cheyytec-business-hours-open-now',
                'premium_slug'     => 'cheyytec-business-hours-open-now-premium',
                'type'             => 'plugin',
                'public_key'       => 'pk_5bb928857eb0237a1623fa8bc8c47',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'menu'             => array(
                    'slug'    => 'cheyytec-bho-settings',
                    'support' => false,
                    'parent'  => array(
                        'slug' => 'options-general.php',
                    ),
                ),
                'is_live'          => true,
                'is_org_compliant' => true,
            ) );
        }
        return $cheyytec_bho_fs;
    }

    cheyytec_bho_fs();
    do_action( 'cheyytec_bho_fs_loaded' );
}
require_once CHEYYTEC_BHO_PATH . 'includes/class-cheyytec-bho-settings.php';
require_once CHEYYTEC_BHO_PATH . 'includes/class-cheyytec-bho-shortcode.php';
/**
 * Boot the plugin.
 */
function cheyytec_bho_init() {
    Cheyytec_BHO_Settings::init();
    Cheyytec_BHO_Shortcode::init();
}

add_action( 'plugins_loaded', 'cheyytec_bho_init' );
/**
 * Seed a sensible default schedule on activation (Mon-Fri 09:00-17:00).
 */
function cheyytec_bho_activate() {
    if ( false === get_option( CHEYYTEC_BHO_OPTION, false ) ) {
        $default = array();
        for ($day = 1; $day <= 7; $day++) {
            $default[$day] = array(
                'closed' => ( $day >= 6 ? 1 : 0 ),
                'open'   => '09:00',
                'close'  => '17:00',
            );
        }
        add_option( CHEYYTEC_BHO_OPTION, $default );
    }
}

register_activation_hook( __FILE__, 'cheyytec_bho_activate' );