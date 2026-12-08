<?php

/**
 * Plugin Name: Tendforge Margin Lens for WooCommerce
 * Plugin URI:  https://tendforge.com/en/profit-lens/
 * Description: Profit & COGS reports for WooCommerce. Gross profit dashboard, per-order profit, and top products by margin — built on WooCommerce's native Cost of Goods Sold.
 * Version:     1.2.0
 * Author:      Tendforge
 * Author URI:  https://tendforge.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tendforge-margin-lens-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 9.5
 * WC tested up to: 10.8
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'tfml_fs' ) ) {
    // Another Margin Lens build is already loaded — tell Freemius this file is the
    // premium basename so it can auto-deactivate the free copy (prevents redeclare).
    tfml_fs()->set_basename( false, __FILE__ );
} else {
    if ( !defined( 'TFML_VERSION' ) ) {
        define( 'TFML_VERSION', '1.2.0' );
        define( 'TFML_PLUGIN_FILE', __FILE__ );
        define( 'TFML_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
        define( 'TFML_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    }
    // ── Freemius SDK ──────────────────────────────────────────────────────────
    // Single-plugin freemium: this is the premium codebase; Freemius auto-builds
    // the free (wp.org) version by stripping /includes/premium/ (@fs_premium_only).
    if ( !function_exists( 'tfml_fs' ) ) {
        function tfml_fs() {
            global $tfml_fs;
            if ( !isset( $tfml_fs ) ) {
                require_once TFML_PLUGIN_DIR . 'vendor/freemius/start.php';
                $tfml_fs = fs_dynamic_init( array(
                    'id'               => '33511',
                    'slug'             => 'tendforge-margin-lens-for-woocommerce',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_14e7618b1e0d2404a1e87d32e482c',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'anonymous_mode'   => true,
                    'menu'             => array(
                        'slug'       => 'tfml-margin-reports',
                        'first-path' => 'plugins.php',
                        'support'    => false,
                        'contact'    => false,
                        'pricing'    => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $tfml_fs;
        }

        tfml_fs();
        do_action( 'tfml_fs_loaded' );
    }
    register_deactivation_hook( __FILE__, function () {
        wp_clear_scheduled_hook( 'tfmlp_send_email_report' );
    } );
    // Data cleanup on uninstall — via Freemius (replaces the WP-native uninstall.php,
    // which Freemius's deployment does not allow). Only removes this plugin's own data;
    // WooCommerce's COGS values are left untouched.
    tfml_fs()->add_action( 'after_uninstall', function () {
        $tfml_cleanup = function () {
            global $wpdb;
            $wpdb->query( "DELETE FROM {$wpdb->options}\n\t\t\t\t WHERE option_name LIKE '\\_transient\\_tfml\\_report\\_%'\n\t\t\t\t    OR option_name LIKE '\\_transient\\_timeout\\_tfml\\_report\\_%'\n\t\t\t\t    OR option_name = 'tfml_cache_generation'" );
            delete_option( 'tfmlp_settings' );
            wp_clear_scheduled_hook( 'tfmlp_send_email_report' );
            $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_tfml_backfilled'" );
            // phpcs:ignore
            $tfml_hpos = $wpdb->prefix . 'wc_orders_meta';
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tfml_hpos ) ) === $tfml_hpos ) {
                $wpdb->query( "DELETE FROM {$tfml_hpos} WHERE meta_key = '_tfml_backfilled'" );
                // phpcs:ignore
            }
        };
        if ( is_multisite() ) {
            foreach ( get_sites( array(
                'fields' => 'ids',
                'number' => 0,
            ) ) as $tfml_site_id ) {
                switch_to_blog( $tfml_site_id );
                $tfml_cleanup();
                restore_current_blog();
            }
        } else {
            $tfml_cleanup();
        }
    } );
    add_action( 'before_woocommerce_init', function () {
        if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cost_of_goods_sold', __FILE__, true );
        }
    } );
    add_action( 'init', function () {
        // Bundled translations; wordpress.org language packs take precedence once available.
        load_plugin_textdomain( 'tendforge-margin-lens-for-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    } );
    // "Settings" link on the Plugins screen. (Freemius adds Upgrade / Activate License.)
    add_filter( 'plugin_action_links_' . plugin_basename( TFML_PLUGIN_FILE ), function ( $links ) {
        if ( !(function_exists( 'tfml_fs' ) && tfml_fs()->can_use_premium_code()) ) {
            $links['tfml_go_pro'] = '<a href="' . esc_url( 'https://checkout.freemius.com/plugin/33511/plan/55110/' ) . '" target="_blank" rel="noopener" style="color:#15803d;font-weight:600;">' . esc_html__( 'Go Pro', 'tendforge-margin-lens-for-woocommerce' ) . '</a>';
        }
        $links = array(
            'tfml_settings' => '<a href="' . esc_url( admin_url( 'admin.php?page=tfml-margin-reports' ) ) . '">' . esc_html__( 'Settings', 'tendforge-margin-lens-for-woocommerce' ) . '</a>',
        ) + $links;
        return $links;
    } );
    // Remove Freemius's optional "Opt In" (reconnect) action link. In anonymous mode opt-in is
    // optional, and its connect screen collides with our own admin menu. Activate License stays.
    add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
        foreach ( $links as $k => $html ) {
            if ( is_string( $html ) && (false !== strpos( $html, 'fs_action=' ) || false !== strpos( $html, '-pricing' )) ) {
                unset($links[$k]);
            }
        }
        return $links;
    }, 10000 );
    add_action( 'plugins_loaded', function () {
        if ( !class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', function () {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'Margin Lens for WooCommerce requires WooCommerce to be installed and active.', 'tendforge-margin-lens-for-woocommerce' ) . '</p></div>';
            } );
            return;
        }
        if ( version_compare( WC_VERSION, '9.5', '<' ) ) {
            add_action( 'admin_notices', function () {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'Margin Lens for WooCommerce requires WooCommerce 9.5 or newer (the version that introduced Cost of Goods Sold). Please update WooCommerce.', 'tendforge-margin-lens-for-woocommerce' ) . '</p></div>';
            } );
            return;
        }
        require_once TFML_PLUGIN_DIR . 'includes/class-tfml-cogs-status.php';
        require_once TFML_PLUGIN_DIR . 'includes/class-tfml-reports-query.php';
        require_once TFML_PLUGIN_DIR . 'includes/class-tfml-admin-page.php';
        require_once TFML_PLUGIN_DIR . 'includes/class-tfml-list-columns.php';
        require_once TFML_PLUGIN_DIR . 'includes/class-tfml-ajax.php';
        TFML_Admin_Page::init();
        TFML_List_Columns::init();
        TFML_Ajax::init();
        // ── Pro features (loaded only for licensed users; stripped from the free build) ──
        $tfml_use_premium = function_exists( 'tfml_fs' ) && tfml_fs()->can_use_premium_code() || defined( 'TFML_DEV_PREMIUM' ) && TFML_DEV_PREMIUM;
        // dev/CI bypass
        if ( $tfml_use_premium ) {
            foreach ( array(
                'class-tfmlp-settings.php',
                'class-tfmlp-backfill.php',
                'class-tfmlp-costs.php',
                'class-tfmlp-customers.php',
                'class-tfmlp-products.php',
                'class-tfmlp-dashboard.php',
                'class-tfmlp-export.php',
                'class-tfmlp-email-report.php'
            ) as $tfml_pf ) {
                require_once TFML_PLUGIN_DIR . 'includes/premium/' . $tfml_pf;
            }
            TFMLP_Settings::init();
            TFMLP_Backfill::init();
            TFMLP_Dashboard::init();
            TFMLP_Export::init();
            TFMLP_Email_Report::init();
        }
    } );
}