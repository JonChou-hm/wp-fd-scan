<?php

/**
 * Freemius SDK loader: licensing, updates and the opt-in screen.
 *
 * The product id and public key come from shared/freemius.json (filled after
 * creating the product at https://dashboard.freemius.com) and are rendered
 * here by shared/bin/sync-freemius.sh. While they are empty the loader is
 * dormant and the plugin runs without licensing. The SDK itself lives in
 * vendor/freemius (a link to shared/freemius-sdk in the repo, copied into zips).
 *
 * Shared across all Plugin Wizards plugins from shared/template; change it there.
 *
 * @package AppWizards\OrdersToGoogleSheets
 */
defined( 'ABSPATH' ) || exit;
if ( !function_exists( 'otgs_fs' ) ) {
    /**
     * Freemius instance, or null while the product is not configured.
     *
     * @return Freemius|null
     */
    function otgs_fs() {
        global $otgs_fs;
        if ( !isset( $otgs_fs ) ) {
            $id = '43661';
            $key = 'pk_c05e82790b76c83f8fd7cdf1d8123';
            $sdk = OTGS_PATH . 'vendor/freemius/start.php';
            if ( '' === $id || '' === $key || !is_readable( $sdk ) ) {
                $otgs_fs = null;
                return null;
            }
            require_once $sdk;
            $otgs_fs = fs_dynamic_init( array(
                'id'               => $id,
                'slug'             => 'app-wizards-order-sync',
                'premium_slug'     => 'orders-to-google-sheets-for-woocommerce-premium',
                'type'             => 'plugin',
                'public_key'       => $key,
                'is_premium'       => false,
                'premium_suffix'   => '',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'first-path'  => 'admin.php?page=otgs-sheets',
                    'account'     => false,
                    'contact'     => false,
                    'support'     => false,
                    'pricing'     => false,
                    'addons'      => false,
                    'affiliation' => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $otgs_fs;
    }

    /**
     * Data removal on uninstall (respects the "Remove data" setting). WordPress
     * runs it through Freemius's after_uninstall hook, or directly when the
     * SDK is dormant.
     */
    function otgs_fs_uninstall() {
        include OTGS_PATH . 'includes/uninstall.php';
    }

    if ( otgs_fs() ) {
        // The SDK registers its own uninstall hook and fires this one from it.
        otgs_fs()->add_action( 'after_uninstall', 'otgs_fs_uninstall' );
        do_action( 'otgs_fs_loaded' );
    } else {
        register_uninstall_hook( OTGS_FILE, 'otgs_fs_uninstall' );
    }
}