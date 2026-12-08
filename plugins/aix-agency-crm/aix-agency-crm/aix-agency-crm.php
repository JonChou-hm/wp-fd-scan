<?php

/**
 * Plugin Name: AIX Agency CRM
 * Plugin URI: https://aixplugins.com/
 * Description: AIX Agency CRM for WordPress: companies, people, deals, pipelines, tasks and notes, with an optional AI Copilot service.
 * Version: 1.0.5
 * Author: aixplugins
 * Author URI: https://aixplugins.com
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: aix-agency-crm
 *
 *
 * @package ClientCrafter
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( function_exists( 'clientcrafter_fs' ) ) {
    // Another copy already loaded the SDK; let Freemius pick the active one.
    clientcrafter_fs()->set_basename( false, __FILE__ );
} else {
    /**
     * DO NOT REMOVE THIS IF, IT IS ESSENTIAL FOR THE
     * `function_exists` CALL ABOVE TO PROPERLY WORK.
     */
    if ( !function_exists( 'clientcrafter_fs' ) ) {
        /**
         * Freemius SDK accessor.
         *
         * @return Freemius
         */
        function clientcrafter_fs() {
            global $clientcrafter_fs;
            if ( !isset( $clientcrafter_fs ) ) {
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $clientcrafter_fs = fs_dynamic_init( array(
                    'id'               => '45713',
                    'slug'             => 'clientcrafter',
                    'premium_slug'     => 'clientcrafter-premium',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_485aefe9b08359cf9ada46ed16fd0',
                    'is_premium'       => false,
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'       => 'clientcrafter',
                        'first-path' => 'admin.php?page=clientcrafter',
                        'account'    => true,
                        'contact'    => true,
                        'support'    => false,
                        'pricing'    => true,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $clientcrafter_fs;
        }

        clientcrafter_fs();
        // Opt-in is optional; do not pre-tick sharing the plugins & themes list.
        clientcrafter_fs()->add_filter( 'permission_extensions_default', '__return_false' );
        clientcrafter_fs()->add_filter(
            'connect_message',
            'clientcrafter_fs_connect_message',
            10,
            6
        );
        clientcrafter_fs()->add_filter(
            'connect_message_on_update',
            'clientcrafter_fs_connect_message',
            10,
            6
        );
        // Keep Freemius in its lane: no redirect after activation, its notices only on
        // AIX Agency CRM's own screens, and no deactivation survey or affiliate prompt.
        clientcrafter_fs()->add_filter( 'redirect_on_activation', '__return_false' );
        clientcrafter_fs()->add_filter(
            'show_admin_notice',
            'clientcrafter_fs_show_admin_notice',
            10,
            2
        );
        clientcrafter_fs()->add_filter( 'show_deactivation_feedback_form', '__return_false' );
        clientcrafter_fs()->add_filter( 'show_affiliate_program_notice', '__return_false' );
        do_action( 'clientcrafter_fs_loaded' );
    }
    define( 'CLIENTCRAFTER_VERSION', '1.0.5' );
    define( 'CLIENTCRAFTER_PLUGIN_FILE', __FILE__ );
    define( 'CLIENTCRAFTER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'CLIENTCRAFTER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/plugin.php';
}