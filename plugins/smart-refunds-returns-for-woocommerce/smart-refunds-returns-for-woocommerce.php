<?php

/**
 * Plugin Name: Smart Refunds & Returns for WooCommerce
 * Plugin URI: https://wpsolutionsplus.com/product/smart-refunds-returns-for-woocommerce/
 * Description: Customer self-service refunds and returns, from My Account or straight from the order tracking page with no account required. Includes an approval workflow, conditional visibility rules and an EU-compliant withdrawal flow.
 * Version: 1.1.4
 * Author: WpSolutions+
 * Author URI: https://wpsolutionsplus.com
 * Text Domain: smart-refunds-returns-for-woocommerce
 * Domain Path: /lang/
 * Requires Plugins: woocommerce
 * Requires at least: 6.4
 * Tested up to: 7.0
 * WC requires at least: 10.5
 * WC tested up to: 10.9
 * Requires PHP: 7.4
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * Copyright 2026 HEADPLUS
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @package SmartRefundsReturns
 */
use Automattic\WooCommerce\Utilities\FeaturesUtil;
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'srrfw_fs' ) ) {
    // Another copy of this plugin (free or premium) is already loaded and has
    // defined srrfw_fs(). Hand this file’s basename to Freemius so it can
    // auto-deactivate the duplicate, and do NOT run the bootstrap again.
    srrfw_fs()->set_basename( false, __FILE__ );
} else {
    define( 'WPSP_SRW_VERSION', '1.1.4' );
    define( 'WPSP_SRW_FILE', __FILE__ );
    define( 'WPSP_SRW_DIR', __DIR__ );
    define( 'WPSP_SRW_TEXT_DOMAIN', 'smart-refunds-returns-for-woocommerce' );
    require_once __DIR__ . '/vendor/autoload.php';
    /**
     * Freemius bootstrap.
     *
     * srrfw_fs() is the single entry point to the licensing SDK, initialised as
     * early as possible because the premium build reads it while registering its
     * own features. The SDK lives in /vendor/freemius and is downloaded from the
     * Freemius dashboard (SDK Integration > Download SDK); it is not part of our
     * own source tree.
     *
     * The config below mirrors the dashboard-generated snippet for product 35180.
     */
    if ( !function_exists( 'srrfw_fs' ) ) {
        function srrfw_fs() {
            global $srrfw_fs;
            if ( !isset( $srrfw_fs ) ) {
                $sdk = __DIR__ . '/vendor/freemius/start.php';
                // Fail soft if the SDK folder has not been added yet: show a notice
                // rather than a fatal white screen. The plugin itself keeps working,
                // because none of its features depend on the answer.
                if ( !file_exists( $sdk ) ) {
                    add_action( 'admin_notices', static function () {
                        printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Smart Refunds & Returns for WooCommerce is missing its licensing SDK (the /vendor/freemius folder). Add it before going live.', 'smart-refunds-returns-for-woocommerce' ) );
                    } );
                    return null;
                }
                require_once $sdk;
                $srrfw_fs = fs_dynamic_init( array(
                    'id'               => '35180',
                    'slug'             => 'smart-refunds-returns-for-woocommerce',
                    'premium_slug'     => 'smart-refunds-returns-for-woocommerce-pro',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_522b613f7ac7bbf40ccede6347b0d',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'first-path' => 'plugins.php',
                        'support'    => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $srrfw_fs;
        }

        // Init Freemius.
        srrfw_fs();
        // Signal that the SDK was initiated.
        do_action( 'srrfw_fs_loaded' );
    }
    /**
     * Declare compatibility with WooCommerce HPOS and cart/checkout blocks.
     */
    add_action( 'before_woocommerce_init', static function () {
        if ( class_exists( FeaturesUtil::class ) ) {
            FeaturesUtil::declare_compatibility( 'custom_order_tables', WPSP_SRW_FILE );
            FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WPSP_SRW_FILE );
        }
    } );
    /*
     * Translations are loaded automatically. Since WordPress 4.6 the just-in-time
     * loader picks a plugin's own /lang folder up from the "Domain Path" header
     * (and, once hosted, language packs from translate.wordpress.org), so calling
     * load_plugin_textdomain() by hand is redundant and flagged by Plugin Check.
     */
    /**
     * Boot the plugin once WooCommerce is available.
     */
    add_action( 'plugins_loaded', static function () {
        if ( !class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', static function () {
                printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Smart Refunds & Returns for WooCommerce requires WooCommerce to be installed and active.', 'smart-refunds-returns-for-woocommerce' ) );
            } );
            return;
        }
        $plugin_info = new \SrwVendor\Srw_Plugin_Info();
        $plugin_info->set_plugin_file_name( plugin_basename( WPSP_SRW_FILE ) );
        $plugin_info->set_plugin_name( 'Smart Refunds & Returns for WooCommerce' );
        $plugin_info->set_plugin_dir( WPSP_SRW_DIR );
        $plugin_info->set_class_name( \HeadPlus\SmartRefunds\Plugin::class );
        $plugin_info->set_version( WPSP_SRW_VERSION );
        $plugin_info->set_product_id( 'smart-refunds-returns-for-woocommerce' );
        $plugin_info->set_text_domain( WPSP_SRW_TEXT_DOMAIN );
        $plugin_info->set_plugin_url( plugins_url( '', WPSP_SRW_FILE ) );
        $plugin_info->set_plugin_shops( array() );
        ( new \HeadPlus\SmartRefunds\Plugin($plugin_info) )->init();
    }, -50 );
    /**
     * Flush rewrite rules so the My Account refund endpoint works right away.
     */
    register_activation_hook( __FILE__, static function () {
        flush_rewrite_rules();
    } );
}