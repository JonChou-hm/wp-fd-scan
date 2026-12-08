<?php
/**
 * Plugin Name:       Hostingforall Domain Checker
 * Description:       Turn your website into a domain sales platform. Let visitors check domain availability and buy domains directly via WooCommerce.
 * Version: 4.6.0
 * Author:            Hosting for ALL
 * Author URI:        https://hostingforall.nl
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hostingforall-domain-checker
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plugin constants.
 */
if ( ! defined( 'HFADC_VERSION' ) ) {
    define( 'HFADC_VERSION', '4.6.0' );
}
if ( ! defined( 'HFADC_PLUGIN_FILE' ) ) {
    define( 'HFADC_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'HFADC_PLUGIN_PATH' ) ) {
    define( 'HFADC_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'HFADC_PLUGIN_URL' ) ) {
    define( 'HFADC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'HFADC_SETTINGS_SLUG' ) ) {
    define( 'HFADC_SETTINGS_SLUG', 'hfadc_domain_checker_settings' );
}
if ( ! defined( 'HFADC_OPTIONS_GROUP' ) ) {
    define( 'HFADC_OPTIONS_GROUP', 'hfadc_options_group' );
}

/**
 * Plugin basenames (used for conflict handling and admin links).
 */
if ( ! defined( 'HFADC_FREE_PLUGIN_BASENAME' ) ) {
    define( 'HFADC_FREE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) ); // hostingforall-domain-checker/hostingforall-domain-checker.php
}
if ( ! defined( 'HFADC_PRO_PLUGIN_BASENAME' ) ) {
    define( 'HFADC_PRO_PLUGIN_BASENAME', 'hfa-domainchecker-pro/hfa-domainchecker-pro.php' );
}

if ( ! function_exists( 'hfadc_get_supported_pro_basenames' ) ) {
    function hfadc_get_supported_pro_basenames() {
        return [
            'hfa-domainchecker-pro/hfa-domainchecker-pro.php',
            'hostingforall-domainchecker-pro/hfa-domainchecker-pro.php',
            'hostingforall-domainchecker-pro/hostingforall-domainchecker-pro.php',
            'hfa-domainchecker-pro/hostingforall-domainchecker-pro.php',
        ];
    }
}

if ( ! function_exists( 'hfadc_is_pro_plugin_active' ) ) {
    function hfadc_is_pro_plugin_active() {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach ( hfadc_get_supported_pro_basenames() as $pro_basename ) {
            if ( is_plugin_active( $pro_basename ) ) {
                return true;
            }
        }

        $active_plugins = (array) get_option( 'active_plugins', [] );
        foreach ( $active_plugins as $plugin_basename ) {
            if ( ! is_string( $plugin_basename ) ) {
                continue;
            }
            if (
                str_ends_with( $plugin_basename, '/hfa-domainchecker-pro.php' )
                || str_ends_with( $plugin_basename, '/hostingforall-domainchecker-pro.php' )
            ) {
                return true;
            }
        }

        return false;
    }
}

if ( ! function_exists( 'hfadc_request_targets_free_plugin' ) ) {
    function hfadc_request_targets_free_plugin() {
        $action  = filter_input( INPUT_GET, 'action', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        $action2 = filter_input( INPUT_GET, 'action2', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

        if ( ! is_string( $action ) || '' === $action ) {
            $action = filter_input( INPUT_POST, 'action', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        }
        if ( ! is_string( $action2 ) || '' === $action2 ) {
            $action2 = filter_input( INPUT_POST, 'action2', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        }

        $plugin = filter_input( INPUT_GET, 'plugin', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        if ( ! is_string( $plugin ) || '' === $plugin ) {
            $plugin = filter_input( INPUT_POST, 'plugin', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        }

        if ( in_array( $action, array( 'deactivate', 'delete-selected' ), true ) && HFADC_FREE_PLUGIN_BASENAME === $plugin ) {
            return true;
        }

        $bulk_actions = array( 'deactivate-selected', 'delete-selected' );
        if ( in_array( $action, $bulk_actions, true ) || in_array( $action2, $bulk_actions, true ) ) {
            $checked = filter_input( INPUT_POST, 'checked', FILTER_SANITIZE_FULL_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY );
            if ( null === $checked || false === $checked ) {
                $checked = filter_input( INPUT_GET, 'checked', FILTER_SANITIZE_FULL_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY );
            }
            if ( ! is_array( $checked ) ) {
                $checked = array();
            }

            foreach ( $checked as $checked_plugin ) {
                if ( HFADC_FREE_PLUGIN_BASENAME === sanitize_text_field( (string) $checked_plugin ) ) {
                    return true;
                }
            }
        }

        return false;
    }
}

add_action( 'admin_init', function() {
    if ( ! is_admin() || ! current_user_can( 'activate_plugins' ) ) {
        return;
    }

    if ( ! hfadc_is_pro_plugin_active() ) {
        return;
    }

    if ( ! hfadc_request_targets_free_plugin() ) {
        return;
    }

    wp_die(
        esc_html__( 'Hostingforall Domain Checker cannot be deactivated or deleted while Hostingforall Domain Checker Pro is active.', 'hostingforall-domain-checker' ),
        esc_html__( 'Dependency Required', 'hostingforall-domain-checker' ),
        array( 'back_link' => true )
    );
} );

add_filter( 'plugin_action_links_' . HFADC_FREE_PLUGIN_BASENAME, function( $actions ) {
    if ( hfadc_is_pro_plugin_active() ) {
        unset( $actions['deactivate'] );
        array_unshift(
            $actions,
            '<span class="hfadc-required-by-pro">' . esc_html__( 'Required by Hostingforall Domain Checker Pro', 'hostingforall-domain-checker' ) . '</span>'
        );
    }

    return $actions;
} );

/**
 * Force a specific locale for this plugin, if configured in settings.
 *
 * This allows the plugin language to differ from the WordPress site language.
 */
function hfadc_get_forced_plugin_locale() {
    $options = get_option( 'hfadc_settings' );
    $forced  = '';

    if ( is_array( $options ) && isset( $options['force_plugin_language'] ) ) {
        $forced = sanitize_text_field( $options['force_plugin_language'] );
    }

    return $forced;
}

function hfadc_filter_plugin_locale( $locale, $domain ) {
    if ( 'hostingforall-domain-checker' !== $domain ) {
        return $locale;
    }

    $forced = hfadc_get_forced_plugin_locale();
    if ( ! empty( $forced ) ) {
        return $forced;
    }

    return $locale;
}
add_filter( 'plugin_locale', 'hfadc_filter_plugin_locale', 10, 2 );

/**
 * Load plugin textdomain.
 */
add_action( 'plugins_loaded', 'hfadc_load_textdomain' );
function hfadc_load_textdomain() {
    $domain = 'hostingforall-domain-checker';

    // Determine which locale we should use for THIS plugin.
    // We intentionally load the .mo file directly because WordPress core has moved
    // more logic to determine_locale(), which makes the plugin_locale filter
    // unreliable for per-plugin language switching.
    $forced = hfadc_get_forced_plugin_locale();
    $locale = ! empty( $forced ) ? $forced : determine_locale();

    // Make sure we don't keep an older translation in memory when the setting changes.
    if ( function_exists( 'unload_textdomain' ) ) {
        unload_textdomain( $domain );
    }

    $mofile = trailingslashit( HFADC_PLUGIN_PATH ) . 'languages/' . $domain . '-' . $locale . '.mo';
    $legacy_mofile = trailingslashit( HFADC_PLUGIN_PATH ) . 'languages/hfa-domainchecker-' . $locale . '.mo';

    // If a specific locale is forced and no translation file exists for it, we should NOT fall back to the site locale.
    // This is especially important for forcing English (en_US): English strings are the plugin defaults, so loading
    // a fallback translation would undo the user's choice.
    if ( ! empty( $forced ) && ! file_exists( $mofile ) && ! file_exists( $legacy_mofile ) ) {
        return;
    }

    if ( file_exists( $mofile ) ) {
        load_textdomain( $domain, $mofile );
        return;
    }

    if ( file_exists( $legacy_mofile ) ) {
        load_textdomain( $domain, $legacy_mofile );
        return;
    }

    // No manual load_plugin_textdomain fallback.
    // WordPress.org handles loading language packs automatically.
}

// HPOS Compatibility
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

// 1) Helper functions first.
require_once HFADC_PLUGIN_PATH . 'includes/hdc-functions.php';

// 2) Core classes (NO external updater, NO license manager in FREE build).
require_once HFADC_PLUGIN_PATH . 'includes/class-hdc-admin.php';
require_once HFADC_PLUGIN_PATH . 'includes/class-hdc-shortcode.php';
require_once HFADC_PLUGIN_PATH . 'includes/class-hdc-ajax.php';

// 3) Init.
new HFADC_Admin();
new HFADC_Shortcode();
new HFADC_Ajax();

// Elementor widget registration
function hfadc_init_elementor_widget() {
    if ( class_exists( '\Elementor\Widget_Base' ) ) {
        require_once __DIR__ . '/includes/class-hdc-elementor-widget.php';
require_once __DIR__ . '/includes/class-hdc-wpml-elementor.php';
        add_action( 'elementor/widgets/register', function( $widgets_manager ) {
            $widgets_manager->register( new \HFADC_Elementor_Widget() );
        } );
    }
}
add_action( 'init', 'hfadc_init_elementor_widget' );

// No upsell links on the FREE plugin row in Plugins list.


