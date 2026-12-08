<?php
/**
 * Plugin Name:       COD Scale Bridge
 * Plugin URI:        https://codscale.io/en/docs/wordpress-bridge-install
 * Description:       Connect WooCommerce to COD Scale for COD checkout, product and order sync, fulfillment, tracking, and finance operations.
 * Version:           1.4.46
 * Author:            BahaSoft
 * Author URI:        https://codscale.io/en/about
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cod-scale-bridge
 * Requires at least: 5.9
 * Requires PHP:      8.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Collision guard: If another copy or folder of COD Scale Bridge is already loaded, abort gracefully.
if ( defined( 'BAHA_ECOM_BRIDGE_VERSION' ) ) {
    add_action( 'admin_notices', function() {
        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Notice: Another copy of COD Scale Bridge is already active. Please deactivate and remove duplicate COD Scale Bridge plugin folders to prevent conflicts.', 'cod-scale-bridge' ) . '</p></div>';
    } );
    return;
}

// Plugin constants
if ( ! defined( 'BAHA_ECOM_BRIDGE_VERSION' ) ) {
    define( 'BAHA_ECOM_BRIDGE_VERSION', '1.4.46' );
}
if ( ! defined( 'BAHA_ECOM_BRIDGE_PATH' ) ) {
    define( 'BAHA_ECOM_BRIDGE_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'BAHA_ECOM_BRIDGE_URL' ) ) {
    define( 'BAHA_ECOM_BRIDGE_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'BAHA_ECOM_BRIDGE_BASENAME' ) ) {
    define( 'BAHA_ECOM_BRIDGE_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'BAHA_ECOM_DEFAULT_API_URL' ) ) {
    define( 'BAHA_ECOM_DEFAULT_API_URL', 'https://app.codscale.io/api/v1' );
}

// Load components
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-woo-catalog.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-catalog-worker.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-woo-order-snapshot.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-native-order-worker.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-admin.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-embed-signer.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-api.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-woo-order-mirror.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-checkout.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-checkout-proxy.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-woo-checkout-integration.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-adapter-mcp.php';
require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-elementor.php';

/**
 * Initialize the plugin.
 */
if ( ! function_exists( 'baha_ecom_bridge_init' ) ) {
    function baha_ecom_bridge_init() {
        // Admin settings page
        if ( is_admin() ) {
            new Baha_Ecom_Admin();
        }

        // Frontend checkout shortcode
        $checkout = new Baha_Ecom_Checkout();
        new Baha_Ecom_Checkout_Proxy();
        new Baha_Ecom_Woo_Checkout_Integration( $checkout );
        new Baha_Ecom_Adapter_Mcp();
        Baha_Ecom_Woo_Order_Mirror::register_hooks();
        Baha_Ecom_Catalog_Worker::register_hooks();
        Baha_Ecom_Native_Order_Worker::register_hooks();

        // Elementor widget (hooks are no-ops when Elementor is not active).
        new Baha_Ecom_Elementor();
    }
}
add_action( 'plugins_loaded', 'baha_ecom_bridge_init' );
add_filter( 'cron_schedules', array( 'Baha_Ecom_Woo_Order_Mirror', 'cron_schedules' ) );

/**
 * Add transparent service and tracking language to WordPress's privacy guide.
 */
if ( ! function_exists( 'baha_ecom_bridge_add_privacy_policy_content' ) ) {
    function baha_ecom_bridge_add_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        $content  = '<p>' . esc_html__(
            'When a site administrator connects this plugin, COD Scale receives the store identity and URL, plugin version, product catalog, checkout configuration, orders, customer contact and delivery details, shopper-selected checkout attachments, fulfillment status, attribution identifiers, and operational diagnostics needed to provide the connected service.',
            'cod-scale-bridge'
        ) . '</p>';
        $content .= '<p>' . esc_html__(
            'Browser tracking integrations for Meta, TikTok, Google Ads, Google Analytics, and Snapchat are loaded only when the site administrator enables the corresponding integration in the connected COD Scale workspace. The site owner remains responsible for configuring the appropriate visitor consent mode.',
            'cod-scale-bridge'
        ) . '</p>';
        $content .= '<p>' . wp_kses(
            sprintf(
                /* translators: 1: COD Scale privacy URL, 2: terms URL, 3: support URL. */
                __( 'Read the COD Scale <a href="%1$s">privacy policy</a> and <a href="%2$s">terms of service</a>, or contact <a href="%3$s">COD Scale support</a>.', 'cod-scale-bridge' ),
                esc_url( 'https://codscale.io/en/privacy' ),
                esc_url( 'https://codscale.io/en/terms' ),
                esc_url( 'https://codscale.io/en/support' )
            ),
            array(
                'a' => array(
                    'href' => array(),
                ),
            )
        ) . '</p>';

        wp_add_privacy_policy_content(
            esc_html__( 'COD Scale Bridge', 'cod-scale-bridge' ),
            wp_kses_post( $content )
        );
    }
}
add_action( 'admin_init', 'baha_ecom_bridge_add_privacy_policy_content' );

/**
 * Add the lightweight bridge heartbeat cadence used by founder diagnostics.
 */
if ( ! function_exists( 'baha_ecom_bridge_heartbeat_schedule' ) ) {
    function baha_ecom_bridge_heartbeat_schedule( $schedules ) {
        $schedules['baha_ecom_every_fifteen_minutes'] = array(
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display' => __( 'Every 15 minutes (COD Scale Bridge)', 'cod-scale-bridge' ),
        );

        return $schedules;
    }
}
add_filter( 'cron_schedules', 'baha_ecom_bridge_heartbeat_schedule' );

if ( ! function_exists( 'baha_ecom_bridge_schedule_heartbeat' ) ) {
    function baha_ecom_bridge_schedule_heartbeat() {
        if ( ! wp_next_scheduled( 'baha_ecom_bridge_heartbeat' ) ) {
            wp_schedule_event( time() + MINUTE_IN_SECONDS, 'baha_ecom_every_fifteen_minutes', 'baha_ecom_bridge_heartbeat' );
        }
    }
}

if ( ! function_exists( 'baha_ecom_bridge_run_heartbeat' ) ) {
    function baha_ecom_bridge_run_heartbeat() {
        if ( Baha_Ecom_Api::is_configured() ) {
            Baha_Ecom_Api::report_bridge_heartbeat( 'scheduled' );
        }
    }
}
add_action( 'baha_ecom_bridge_heartbeat', 'baha_ecom_bridge_run_heartbeat' );

/**
 * Run idempotent upgrade work after normal WordPress updates (activation hooks
 * do not run when an installed plugin is replaced in place).
 */
if ( ! function_exists( 'baha_ecom_bridge_maybe_upgrade' ) ) {
    function baha_ecom_bridge_maybe_upgrade() {
        if ( get_option( 'baha_ecom_bridge_installed_version' ) === BAHA_ECOM_BRIDGE_VERSION ) {
            baha_ecom_bridge_schedule_heartbeat();
            return;
        }

        Baha_Ecom_Checkout::ensure_thank_you_page();
        baha_ecom_bridge_schedule_heartbeat();
        update_option( 'baha_ecom_bridge_installed_version', BAHA_ECOM_BRIDGE_VERSION, false );
    }
}
add_action( 'init', 'baha_ecom_bridge_maybe_upgrade', 5 );

/**
 * Return whether the host can sign dashboard SSO requests.
 *
 * @return bool
 */
if ( ! function_exists( 'baha_ecom_bridge_has_sodium' ) ) {
    function baha_ecom_bridge_has_sodium() {
        return function_exists( 'sodium_crypto_sign_detached' );
    }
}

/**
 * The administrator-facing sodium requirement message.
 *
 * @return string
 */
if ( ! function_exists( 'baha_ecom_bridge_sodium_requirement_message' ) ) {
    function baha_ecom_bridge_sodium_requirement_message() {
        return __( 'COD Scale Bridge requires PHP with the sodium extension enabled. Please contact your hosting provider.', 'cod-scale-bridge' );
    }
}

/**
 * Display the sodium dependency failure after a host runtime change.
 */
if ( ! function_exists( 'baha_ecom_bridge_sodium_admin_notice' ) ) {
    function baha_ecom_bridge_sodium_admin_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php echo esc_html( baha_ecom_bridge_sodium_requirement_message() ); ?></p>
        </div>
        <?php
    }
}

/**
 * Disable the plugin if sodium disappears after activation.
 */
if ( ! function_exists( 'baha_ecom_bridge_check_sodium_on_admin_init' ) ) {
    function baha_ecom_bridge_check_sodium_on_admin_init() {
        if ( baha_ecom_bridge_has_sodium() ) {
            return;
        }

        deactivate_plugins( BAHA_ECOM_BRIDGE_BASENAME );
        add_action( 'admin_notices', 'baha_ecom_bridge_sodium_admin_notice' );
    }
}
add_action( 'admin_init', 'baha_ecom_bridge_check_sodium_on_admin_init' );

/**
 * Activation hook - set default options.
 */
if ( ! function_exists( 'baha_ecom_bridge_activate' ) ) {
    function baha_ecom_bridge_activate() {
        if ( ! baha_ecom_bridge_has_sodium() ) {
            deactivate_plugins( BAHA_ECOM_BRIDGE_BASENAME );
            wp_die(
                esc_html( baha_ecom_bridge_sodium_requirement_message() ),
                esc_html__( 'Plugin activation failed', 'cod-scale-bridge' ),
                array( 'back_link' => true )
            );
        }

        if ( ! get_option( 'baha_ecom_api_url' ) ) {
            add_option( 'baha_ecom_api_url', BAHA_ECOM_DEFAULT_API_URL );
        }
        if ( ! get_option( 'baha_ecom_api_key' ) ) {
            add_option( 'baha_ecom_api_key', '' );
        }
        if ( get_option( Baha_Ecom_Woo_Checkout_Integration::OPTION_PRODUCT_PAGE_ENABLED, null ) === null ) {
            add_option( Baha_Ecom_Woo_Checkout_Integration::OPTION_PRODUCT_PAGE_ENABLED, '0' );
        }
        if ( get_option( Baha_Ecom_Woo_Checkout_Integration::OPTION_REPLACE_CHECKOUT_ENABLED, null ) === null ) {
            add_option( Baha_Ecom_Woo_Checkout_Integration::OPTION_REPLACE_CHECKOUT_ENABLED, '0' );
        }
        Baha_Ecom_Checkout::ensure_thank_you_page();
        baha_ecom_bridge_schedule_heartbeat();
        update_option( 'baha_ecom_bridge_installed_version', BAHA_ECOM_BRIDGE_VERSION, false );
    }
}
register_activation_hook( __FILE__, 'baha_ecom_bridge_activate' );

/**
 * Deactivation hook - cleanup if needed.
 */
if ( ! function_exists( 'baha_ecom_bridge_deactivate' ) ) {
    function baha_ecom_bridge_deactivate() {
        wp_clear_scheduled_hook( Baha_Ecom_Woo_Order_Mirror::STATUS_SYNC_HOOK );
        wp_clear_scheduled_hook( Baha_Ecom_Woo_Order_Mirror::STATUS_SYNC_KICK_HOOK );
        wp_clear_scheduled_hook( 'baha_ecom_bridge_heartbeat' );
        Baha_Ecom_Catalog_Worker::deactivate();
        Baha_Ecom_Native_Order_Worker::deactivate();
        // Options are preserved on deactivation so settings survive disable/enable cycles.
        // Only remove on uninstall (see uninstall.php).
    }
}
register_deactivation_hook( __FILE__, 'baha_ecom_bridge_deactivate' );
