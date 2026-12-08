<?php

/**
 * Plugin Name: WPBits Block Studio
 * Plugin URI: https://wpbits.net/block-studio-gutenberg-block-generator/
 * Description: Build Gutenberg blocks visually. Generate real, editable WordPress block code with visual attribute editing, Twig templates, and file synchronization.
 * Version: 1.0.1
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Wpbits
 * Author URI: https://wpbits.net
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wpbits-block-studio
 * Domain Path: /languages
 *
 * @package WPBitsBlockStudio
 */
// -------------------------------------------------------------------------
// Freemius SDK Integration (matches Freemius Dashboard snippet exactly)
// -------------------------------------------------------------------------
namespace {
    defined( 'ABSPATH' ) || exit;
    if ( !function_exists( 'wpbs_fs' ) ) {
        // Create a helper function for easy SDK access.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
        function wpbs_fs() {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
            global $wpbs_fs;
            if ( !isset( $wpbs_fs ) ) {
                // Determine SDK path (Composer installs to wordpress-sdk subfolder).
                $sdk_path = dirname( __FILE__ ) . '/vendor/freemius/wordpress-sdk/start.php';
                if ( !file_exists( $sdk_path ) ) {
                    return null;
                }
                // Include Freemius SDK.
                require_once $sdk_path;
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                $wpbs_fs = fs_dynamic_init( array(
                    'id'               => '29374',
                    'slug'             => 'wpbits-block-studio',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_cea743da2bbfcd2e27dba499212d7',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'wpbits-block-studio',
                        'support' => false,
                    ),
                    'is_live'          => true,
                ) );
                $wpbs_fs->add_action( 'after_uninstall', function () {
                    $settings = get_option( 'wpbs_settings', array() );
                    if ( !empty( $settings['keep_data_on_uninstall'] ) ) {
                        return;
                    }
                    delete_option( 'wpbs_block_schemas' );
                    delete_option( 'wpbs_settings' );
                    delete_option( 'wpbs_migration_version' );
                    $upload_dir = wp_upload_dir();
                    $wpbs_dir = trailingslashit( $upload_dir['basedir'] ) . 'wpbits-block-studio';
                    if ( file_exists( $wpbs_dir ) ) {
                        global $wp_filesystem;
                        if ( !function_exists( 'WP_Filesystem' ) ) {
                            require_once ABSPATH . 'wp-admin/includes/file.php';
                        }
                        WP_Filesystem();
                        $wp_filesystem->delete( $wpbs_dir, true );
                    }
                    $users = get_users( array(
                        'fields' => 'ID',
                    ) );
                    foreach ( $users as $user_id ) {
                        $meta_keys = get_user_meta( $user_id );
                        foreach ( $meta_keys as $meta_key => $meta_value ) {
                            if ( strpos( $meta_key, 'wpbs_' ) === 0 ) {
                                delete_user_meta( $user_id, $meta_key );
                            }
                        }
                    }
                    $known_transients = array(
                        'wpbs_block_cache',
                        'wpbs_template_cache',
                        'wpbs_sync_status',
                        'wpbs_available_blocks'
                    );
                    foreach ( $known_transients as $transient_name ) {
                        delete_transient( $transient_name );
                        delete_site_transient( $transient_name );
                    }
                    wp_cache_flush();
                } );
            }
            return $wpbs_fs;
        }

        // Init Freemius.
        wpbs_fs();
        // Signal that SDK was initiated.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        do_action( 'wpbs_fs_loaded' );
    }
}
namespace WPBitsBlockStudio {
    // Exit if accessed directly.
    if ( !defined( 'ABSPATH' ) ) {
        exit;
    }
    // Prevent loading the plugin twice during Freemius free-to-premium switch.
    if ( defined( 'WPBS_VERSION' ) ) {
        return;
    }
    // Deactivate the other version (free/pro) if both are active simultaneously.
    // Required because Freemius SDK hardcodes '-premium' but our pro slug is '-pro'.
    add_action( 'admin_init', function () {
        if ( !function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $plugin_folder = dirname( plugin_basename( __FILE__ ) );
        $main_file = basename( __FILE__ );
        if ( str_ends_with( $plugin_folder, '-pro' ) ) {
            // Keep only the premium package active.
            $other = str_replace( '-pro', '', $plugin_folder ) . '/' . $main_file;
        } else {
            // Keep only the standard package active.
            $other = $plugin_folder . '-pro/' . $main_file;
        }
        if ( is_plugin_active( $other ) ) {
            deactivate_plugins( $other );
        }
    } );
    // Define plugin constants.
    define( 'WPBS_VERSION', '1.0.0' );
    define( 'WPBS_PLUGIN_FILE', __FILE__ );
    define( 'WPBS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'WPBS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    define( 'WPBS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
    define( 'WPBS_MIN_PHP_VERSION', '8.0' );
    define( 'WPBS_MIN_WP_VERSION', '6.5' );
    // Autoload classes via Strauss (scoped dependencies) or Composer.
    if ( file_exists( WPBS_PLUGIN_DIR . 'includes/vendor/autoload.php' ) ) {
        require_once WPBS_PLUGIN_DIR . 'includes/vendor/autoload.php';
    } elseif ( file_exists( WPBS_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
        require_once WPBS_PLUGIN_DIR . 'vendor/autoload.php';
    }
    // Manual autoloader fallback.
    spl_autoload_register( function ( $class_name ) {
        $prefix = 'WPBitsBlockStudio\\';
        $base_dir = WPBS_PLUGIN_DIR . 'includes/';
        $len = strlen( $prefix );
        if ( strncmp( $prefix, $class_name, $len ) !== 0 ) {
            return;
        }
        $relative_class = substr( $class_name, $len );
        if ( strpos( $relative_class, 'Traits\\' ) === 0 ) {
            $trait_name = str_replace( 'Traits\\', '', $relative_class );
            $kebab_name = str_replace( '_', '-', $trait_name );
            $kebab_name = preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', $kebab_name );
            $kebab_name = strtolower( $kebab_name );
            $file = $base_dir . 'traits/trait-' . $kebab_name . '.php';
        } else {
            $with_hyphens = str_replace( '_', '-', $relative_class );
            $kebab_name = preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', $with_hyphens );
            $kebab_name = strtolower( $kebab_name );
            $wpcs_name = strtolower( str_replace( array('_', '-'), '', $relative_class ) );
            $file_wpcs = $base_dir . 'class-' . $wpcs_name . '.php';
            $file_kebab = $base_dir . 'class-' . $kebab_name . '.php';
            $file = ( file_exists( $file_wpcs ) ? $file_wpcs : $file_kebab );
        }
        if ( file_exists( $file ) ) {
            require $file;
        }
    } );
    if ( !function_exists( 'WPBitsBlockStudio\\wpbs_init' ) ) {
        /**
         * Initialize the plugin
         *
         * @since 1.0.0
         * @return Main Main plugin instance.
         */
        function wpbs_init() {
            return Main::instance();
        }

    }
    // Kickstart the plugin.
    wpbs_init();
    if ( !function_exists( 'WPBitsBlockStudio\\wpbs' ) ) {
        /**
         * Helper function to get plugin instance
         *
         * @since 1.0.0
         * @return Main Main plugin instance.
         */
        function wpbs() {
            return Main::instance();
        }

    }
}