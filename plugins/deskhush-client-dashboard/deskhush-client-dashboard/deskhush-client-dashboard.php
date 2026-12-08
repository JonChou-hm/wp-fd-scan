<?php

/**
 * Plugin Name:       Deskhush Client Dashboard
 * Description:       Client handoff admin chrome (menus for client roles). For your own promotional notice cleanup, use Deskhush Notice Cleaner.
 * Version:           0.2.9
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Jason Madden
 * License:           GPL-2.0-or-later
 * Text Domain:       deskhush-client-dashboard
 */
defined( 'ABSPATH' ) || exit;
// Freemius Free + Premium ZIPs share globals. Bootstrap only once (conditional fn defs).
if ( !function_exists( 'dhcd_fs' ) ) {
    define( 'DHCD_VERSION', '0.2.9' );
    define( 'DHCD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'DHCD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    $dhcd_includes = [
        'DHCD_Experience'     => 'includes/class-dhcd-experience.php',
        'DHCD_Menu_Hider'     => 'includes/class-dhcd-menu-hider.php',
        'DHCD_Admin_Page'     => 'includes/class-dhcd-admin-page.php',
        'DHCD_View_As'        => 'includes/class-dhcd-view-as.php',
        'DHCD_Login_Redirect' => 'includes/class-dhcd-login-redirect.php',
    ];
    foreach ( $dhcd_includes as $dhcd_class => $dhcd_rel ) {
        if ( !class_exists( $dhcd_class, false ) ) {
            require_once DHCD_PLUGIN_DIR . $dhcd_rel;
        }
    }
    if ( !function_exists( 'dhcd_uninstall_cleanup' ) ) {
        require_once DHCD_PLUGIN_DIR . 'includes/class-dhcd-uninstaller.php';
    }
    /**
     * Single-site only for v1 (ADR-09).
     */
    function dhcd_site_supported() : bool {
        return !is_multisite();
    }

    /**
     * Admin notice when running on unsupported Multisite.
     */
    function dhcd_unsupported_multisite_notice() : void {
        if ( !current_user_can( 'activate_plugins' ) ) {
            return;
        }
        echo '<div class="notice notice-warning"><p>';
        echo esc_html__( 'Deskhush Client Dashboard does not support WordPress Multisite in v1. Use a single-site install.', 'deskhush-client-dashboard' );
        echo '</p></div>';
    }

    /**
     * Freemius SDK access. The array must be written inline so the Free ZIP sets is_premium to false.
     *
     * @return object
     */
    function dhcd_fs() {
        global $dhcd_fs;
        if ( !isset( $dhcd_fs ) ) {
            $sdk = dirname( __FILE__ ) . '/vendor/freemius/wordpress-sdk/start.php';
            if ( !is_readable( $sdk ) ) {
                $sdk = dirname( __FILE__ ) . '/vendor/freemius/start.php';
            }
            if ( is_readable( $sdk ) ) {
                require_once $sdk;
            }
            if ( function_exists( 'fs_dynamic_init' ) ) {
                $dhcd_fs = fs_dynamic_init( array(
                    'id'               => '40782',
                    'slug'             => 'deskhush-client-dashboard',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_d6a7da5a85de3c422faf02ae55f54',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Premium',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'deskhush-client-dashboard',
                        'support' => false,
                        'parent'  => array(
                            'slug' => 'options-general.php',
                        ),
                    ),
                    'is_live'          => true,
                ) );
            }
        }
        if ( !isset( $dhcd_fs ) ) {
            // Do not name a method is__premium_only — Freemius Free preprocessor strips those.
            $dhcd_fs = new class {
                public function __call( string $name, array $arguments ) {
                    if ( 'is__premium_only' === $name ) {
                        return false;
                    }
                    return null;
                }

                public function is_premium_build() : bool {
                    return false;
                }

                public function is_free_plan() : bool {
                    return true;
                }

                public function can_use_premium_code() : bool {
                    return false;
                }

                public function get_upgrade_url() : string {
                    return '#';
                }

            }
;
        }
        return $dhcd_fs;
    }

    // Init Freemius.
    dhcd_fs();
    // Signal that SDK was initiated.
    do_action( 'dhcd_fs_loaded' );
    /**
     * Activation callback.
     */
    function dhcd_activate() : void {
        // Multisite is unsupported in v1 (ADR-09). Activation must still complete cleanly;
        // dhcd_init() shows an admin notice and skips feature boot on Multisite.
        require_once DHCD_PLUGIN_DIR . 'includes/class-dhcd-activator.php';
        DHCD_Activator::activate();
    }

    /**
     * Deactivation callback.
     */
    function dhcd_deactivate() : void {
        require_once DHCD_PLUGIN_DIR . 'includes/class-dhcd-deactivator.php';
        DHCD_Deactivator::deactivate();
    }

    register_activation_hook( __FILE__, 'dhcd_activate' );
    register_deactivation_hook( __FILE__, 'dhcd_deactivate' );
    register_uninstall_hook( __FILE__, 'dhcd_uninstall_cleanup' );
    /**
     * Boot plugin features.
     */
    function dhcd_init() : void {
        if ( !dhcd_site_supported() ) {
            add_action( 'admin_notices', 'dhcd_unsupported_multisite_notice' );
            return;
        }
        $store = new DHCD_Experience();
        // Login redirect must register outside the admin-only gate.
        ( new DHCD_Login_Redirect($store) )->register_hooks();
        if ( !is_admin() ) {
            return;
        }
        ( new DHCD_View_As($store) )->register_hooks();
        ( new DHCD_Menu_Hider($store) )->register_hooks();
        ( new DHCD_Admin_Page($store) )->register_hooks();
    }

    add_action( 'plugins_loaded', 'dhcd_init' );
} else {
    /**
     * Second Free/Pro copy loaded — show notice; do not redeclare.
     */
    if ( !function_exists( 'dhcd_duplicate_install_notice' ) ) {
        /**
         * Admin notice when Free and Pro are both present.
         */
        function dhcd_duplicate_install_notice() : void {
            if ( !current_user_can( 'activate_plugins' ) ) {
                return;
            }
            echo '<div class="notice notice-error"><p>';
            echo esc_html__( 'Deskhush Client Dashboard Free and Pro cannot run at the same time. Deactivate one, then activate the other.', 'deskhush-client-dashboard' );
            echo '</p></div>';
        }

    }
    add_action( 'admin_notices', 'dhcd_duplicate_install_notice' );
}