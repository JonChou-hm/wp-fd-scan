<?php
/**
 * Plugin Name: Clavyz Easy Mobile Menu Lite
 * Plugin URI: https://vigitals.de/shop/
 * Description: Responsive mobile navigation with customizable layouts, WordPress menus and optional Elementor integration.
 * Version: 2026.100.2.2
 * Author: Vigitals
 * Author URI: https://vigitals.de/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Domain Path: /languages
 * Text Domain: clavyz-easy-mobile-menu-lite
 */

defined( 'ABSPATH' ) || exit;

// A runtime checker or another loader may include this entry file again.
if ( defined( 'CLAVYZ_EASY_MOBILE_MENU_LITE_BOOTSTRAPPED' ) ) {
    return;
}
define( 'CLAVYZ_EASY_MOBILE_MENU_LITE_BOOTSTRAPPED', true );

// Editions are switched explicitly so saved settings and user data remain available.

/** Find installed sibling editions without assuming their directory or entry filename. */
if ( ! function_exists( 'clavyz_mobile_lite_editions' ) ) {
    function clavyz_mobile_lite_editions( $candidates = null ) {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $matches = array();
        $plugins = get_plugins(); // WordPress caches plugin metadata.
        if ( is_array( $candidates ) ) {
            $plugins = array_intersect_key( $plugins, array_fill_keys( $candidates, true ) );
        }
        foreach ( $plugins as $basename => $headers ) {
            if ( plugin_basename( __FILE__ ) === $basename ) {
                continue;
            }
            if ( in_array( $headers['TextDomain'], array( 'clavyz-easy-mobile-menu', 'clavyz-easy-mobile-menu-lite', 'clavyz-easy-mobile-menu-pro', 'vizy-mobile-menu' ), true ) || in_array( strtolower( $headers['Name'] ), array( 'clavyz easy mobile menu lite', 'clavyz easy mobile menu pro', 'vizy mobile menu', 'vizy mobile menu lite', 'vizy mobile menu pro' ), true ) ) {
                $matches[] = $basename;
            }
        }
        return $matches;
    }
}

/** Include network and per-site activation state when activating network-wide. */
if ( ! function_exists( 'clavyz_mobile_lite_conflict' ) ) {
    function clavyz_mobile_lite_conflict( $network_wide = false ) {
        $active = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
        }
        $active = array_values( array_diff( $active, array( plugin_basename( __FILE__ ) ) ) );
        if ( $active && clavyz_mobile_lite_editions( $active ) ) {
            return true;
        }
        if ( $network_wide && is_multisite() ) {
            $conflicts = clavyz_mobile_lite_editions();
            if ( ! $conflicts ) {
                return false;
            }
            $offset = 0;
            do {
                $sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset, 'orderby' => 'id', 'order' => 'ASC' ) );
                foreach ( $sites as $site_id ) {
                    if ( array_intersect( $conflicts, (array) get_blog_option( $site_id, 'active_plugins', array() ) ) ) {
                        return true;
                    }
                }
                $offset += 100;
            } while ( count( $sites ) === 100 );
        }
        return false;
    }
}

register_activation_hook( __FILE__, static function ( $network_wide ) {
    if ( clavyz_mobile_lite_conflict( $network_wide ) ) {
        wp_die( esc_html__( 'Deactivate the other edition or the previous plugin before activating this edition. Your saved settings are retained.', 'clavyz-easy-mobile-menu-lite' ) );
    }
} );

/** Explain paused output without changing the administrator's active-plugin list. */
if ( ! function_exists( 'clavyz_mobile_lite_notice' ) ) {
    function clavyz_mobile_lite_notice() {
        if ( current_user_can( 'activate_plugins' ) ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'This edition is paused because another edition is active. Deactivate the other edition to use this one. Your saved settings are retained.', 'clavyz-easy-mobile-menu-lite' ) . '</p></div>';
        }
    }
}

add_action( 'init', static function () {
    load_plugin_textdomain( 'clavyz-easy-mobile-menu-lite', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Keep bundled translations available for direct ZIP installations.
}, 1 );

if ( defined( 'CLAVYZ_EASY_MOBILE_MENU_PATH' ) ) {
    return;
}
if ( clavyz_mobile_lite_conflict() ) {
    add_action( 'admin_notices', 'clavyz_mobile_lite_notice' );
    add_action( 'network_admin_notices', 'clavyz_mobile_lite_notice' );
    return;
}


define( 'CLAVYZ_EASY_MOBILE_MENU_VERSION', '2026.100.2.2' );
define( 'CLAVYZ_EASY_MOBILE_MENU_PATH', plugin_dir_path( __FILE__ ) );
define( 'CLAVYZ_EASY_MOBILE_MENU_URL', plugin_dir_url( __FILE__ ) );
define( 'CLAVYZ_EASY_MOBILE_MENU_BASENAME', plugin_basename( __FILE__ ) );

require_once CLAVYZ_EASY_MOBILE_MENU_PATH . 'includes/admin.php';

if ( ! function_exists( 'clavyz_easy_mobile_menu_clear_logo_cache' ) ) {
    function clavyz_easy_mobile_menu_clear_logo_cache(): void {
        delete_transient( 'clavyz_easy_mobile_menu_logo_fallback' );
    }
}
add_action( 'save_post_elementor_library', 'clavyz_easy_mobile_menu_clear_logo_cache' );
add_action( 'customize_save_after', 'clavyz_easy_mobile_menu_clear_logo_cache' );
add_action( 'switch_theme', 'clavyz_easy_mobile_menu_clear_logo_cache' );
add_action( 'update_option_site_logo', 'clavyz_easy_mobile_menu_clear_logo_cache' );
add_action( 'update_option_elementor_active_kit', 'clavyz_easy_mobile_menu_clear_logo_cache' );
add_action( 'set_object_terms', static function ( $object_id, $terms, $tt_ids, $taxonomy ) {
    if ( 'elementor_library_type' === $taxonomy ) {
        clavyz_easy_mobile_menu_clear_logo_cache();
    }
}, 10, 4 );
add_action( 'deleted_post', static function ( $post_id, $post ) {
    if ( $post instanceof WP_Post && 'elementor_library' === $post->post_type ) {
        clavyz_easy_mobile_menu_clear_logo_cache();
    }
}, 10, 2 );

require_once CLAVYZ_EASY_MOBILE_MENU_PATH . 'includes/settings.php';
require_once CLAVYZ_EASY_MOBILE_MENU_PATH . 'includes/frontend.php';
require_once CLAVYZ_EASY_MOBILE_MENU_PATH . 'includes/setup-admin.php';
