<?php

/*
Plugin Name: Snapshotify
Description: Secure your website with complete backup, restore, and migration under one plugin, featuring automated backups, one-click restores, cloud storage integrations, scheduled snapshots, easy site cloning, migration workflows, and reliable recovery when things go wrong.
Plugin URI: https://daftplug.com/snapshotify/
Version: 1.5.0
Author: DaftPlug
Author URI: https://daftplug.com/
License: GPLv3
Text Domain: snapshotify
Domain Path: /languages
Requires at least: 6.2
Requires PHP: 7.4
*/
namespace DaftPlug\Snapshotify;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( function_exists( '\\DaftPlug\\Snapshotify\\snapshotify_pro' ) ) {
    \DaftPlug\Snapshotify\snapshotify_pro()->set_basename( false, __FILE__ );
} else {
    $snapshotify_autoload_path = __DIR__ . '/vendor/autoload.php';
    if ( file_exists( $snapshotify_autoload_path ) ) {
        require_once $snapshotify_autoload_path;
    }
    // Init Freemius SDK
    if ( !function_exists( '\\DaftPlug\\Snapshotify\\snapshotify_pro' ) ) {
        // Create a helper function for easy SDK access.
        function snapshotify_pro() {
            global $snapshotify_pro;
            if ( !isset( $snapshotify_pro ) ) {
                // Include Freemius SDK.
                // SDK is auto-loaded through composer
                $snapshotify_pro = \fs_dynamic_init( [
                    'id'                             => '28500',
                    'slug'                           => 'snapshotify',
                    'premium_slug'                   => 'snapshotify-pro',
                    'type'                           => 'plugin',
                    'public_key'                     => 'pk_bd8436899cf2f81f3d5d2dd4a6cf1',
                    'is_premium'                     => false,
                    'premium_suffix'                 => 'Pro',
                    'has_addons'                     => false,
                    'has_paid_plans'                 => true,
                    'is_org_compliant'               => true,
                    'bundle_id'                      => '20420',
                    'bundle_public_key'              => 'pk_fe5ea0f481c10a8938d37ffed52b9',
                    'bundle_license_auto_activation' => true,
                    'menu'                           => [
                        'slug'       => 'snapshotify',
                        'first-path' => 'admin.php?page=snapshotify',
                        'pricing'    => true,
                        'contact'    => true,
                        'account'    => true,
                        'support'    => true,
                        'addons'     => false,
                    ],
                    'is_live'                        => true,
                ] );
            }
            return $snapshotify_pro;
        }

    }
    // Init Freemius.
    \DaftPlug\Snapshotify\snapshotify_pro();
    // No trials anywhere: Pro is enabled from daftplug.com. Removing the
    // 'trial' config only clears the SDK's own trial-days value — it still
    // offers a trial whenever the API has told it the plan has one, which is
    // what kept the "Start Trial" menu item and its counter alive. This is the
    // supported way to refuse, and it also stops the promotion re-arming.
    \DaftPlug\Snapshotify\snapshotify_pro()->add_filter( 'show_trial', '__return_false' );
    // The promotion is a sticky notice, so an install that already saw one
    // keeps it until it is retracted. Clear it once rather than waiting for a
    // user to dismiss something we no longer offer.
    add_action( 'admin_init', function () {
        if ( get_option( 'snapshotify_trial_retracted' ) ) {
            return;
        }
        // FS_Admin_Notices::instance() is a singleton keyed on the slug, so this
        // is the same manager the SDK built during init; Freemius keeps its own
        // reference private and exposes no getter.
        if ( class_exists( 'FS_Admin_Notices' ) ) {
            \FS_Admin_Notices::instance( 'snapshotify' )->remove_sticky( 'trial_promotion' );
        }
        update_option( 'snapshotify_trial_retracted', 1, false );
    } );
    // Signal that SDK was initiated.
    do_action( 'snapshotify_pro_loaded' );
    // Define Constants
    define( 'SNAPSHOTIFY_VERSION', '1.5.0' );
    define( 'SNAPSHOTIFY_FILE', __FILE__ );
    define( 'SNAPSHOTIFY_BASENAME', plugin_basename( __FILE__ ) );
    define( 'SNAPSHOTIFY_DIR_URL', plugin_dir_url( __FILE__ ) );
    define( 'SNAPSHOTIFY_DIR_PATH', plugin_dir_path( __FILE__ ) );
    define( 'SNAPSHOTIFY_UPLOAD_DIR', trailingslashit( wp_upload_dir()['basedir'] ) . 'snapshotify/' );
    define( 'SNAPSHOTIFY_UPLOAD_URL', trailingslashit( wp_upload_dir()['baseurl'] ) . 'snapshotify/' );
    // Include Helpers
    require_once SNAPSHOTIFY_DIR_PATH . 'includes/helpers/Utils.php';
    // Include Admin
    require_once SNAPSHOTIFY_DIR_PATH . 'includes/admin/Admin.php';
    // Include Features
    require_once SNAPSHOTIFY_DIR_PATH . 'includes/features/Features.php';
    // Activation
    register_activation_hook( SNAPSHOTIFY_FILE, function () {
        Features\Backup\Backuper::maybeBootstrap();
        // Re-arm the scheduled-backups cron right away (deactivation cleared it).
        // Without this, a reactivated site wouldn't back up again until an admin
        // visited wp-admin. Class is premium-only, hence the guard.
        if ( class_exists( Features\Backup\Schedule::class ) ) {
            Features\Backup\Schedule::reschedule();
        }
    } );
    // Deactivation. Use the cron hook name directly — wp_clear_scheduled_hook
    // works whether the Schedule class is loaded (premium) or not (free build).
    register_deactivation_hook( SNAPSHOTIFY_FILE, function () {
        wp_clear_scheduled_hook( 'snapshotify_run_scheduled_backup' );
        flush_rewrite_rules();
    } );
    // Initialize Admin and Features
    add_action( 'init', function () {
        new Admin();
        new Features();
    } );
}