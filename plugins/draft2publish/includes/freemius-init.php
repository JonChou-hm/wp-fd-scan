<?php
/**
 * Freemius Integration for Draft2Publish (free WordPress.org build)
 *
 * Provides the in-dashboard Upgrade/Pricing/Account pages and license
 * activation. This is the free (`is_premium => false`) configuration; the
 * premium build ships separately through Freemius.
 *
 * @package Draft2Publish
 * @since 1.0.2
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('draft2_fs')) {

    if (file_exists(DRAFT2_PLUGIN_DIR . 'vendor/freemius/start.php')) {

        /**
         * Create/return the Freemius SDK instance.
         *
         * @return Freemius
         */
        function draft2_fs() {
            global $draft2_fs;

            if (!isset($draft2_fs)) {
                require_once DRAFT2_PLUGIN_DIR . 'vendor/freemius/start.php';

                $draft2_fs = fs_dynamic_init(array(
                    'id'                  => '22716',
                    'slug'                => 'draft2publish',
                    'premium_slug'        => 'draft2publish-pro-premium',
                    'type'                => 'plugin',
                    'public_key'          => 'pk_0e28fe7678a6abd890c24512e6118',
                    'is_premium'          => false,
                    'has_premium_version' => true,
                    'has_addons'          => false,
                    'has_paid_plans'      => true,
                    'is_org_compliant'    => true,
                    'trial'               => array(
                        'days'               => 3,
                        'is_require_payment' => true,
                    ),
                    'menu'                => array(
                        'slug'       => 'draft2publish',
                        'first-path' => 'admin.php?page=draft2publish',
                        'support'    => false,
                        'contact'    => true,
                        'account'    => true,
                    ),
                    'is_live'             => true,
                ));
            }

            return $draft2_fs;
        }

        // Init Freemius.
        $draft2_fs_instance = draft2_fs();
        do_action('draft2_fs_loaded');

    } else {

        /**
         * SDK folder missing — degrade gracefully, plugin stays functional.
         *
         * @return false
         */
        function draft2_fs() {
            return false;
        }
    }
}

if (!function_exists('draft2_upgrade_url')) {
    /**
     * Upgrade URL for the inline Pro nudges. Falls back to the public
     * pricing page when the SDK is unavailable.
     *
     * @return string
     */
    function draft2_upgrade_url() {
        $fs = draft2_fs();
        if ($fs && is_object($fs) && method_exists($fs, 'get_upgrade_url')) {
            return $fs->get_upgrade_url();
        }
        return 'https://draft2publish.ai/pricing';
    }
}
