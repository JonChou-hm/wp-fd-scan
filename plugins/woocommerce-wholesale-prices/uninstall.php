<?php
/**
 * Uninstall WooCommerce Wholesale Prices.
 *
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * @package WooCommerceWholeSalePrices
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit();
}

wp_clear_scheduled_hook( 'wwp_cron_request_review' );
wp_clear_scheduled_hook( 'wwp_cron_install_acfwf_notice' );
wp_clear_scheduled_hook( 'wwp_wc_admin_note_join_store_owner_tips' );
wp_clear_scheduled_hook( 'wwp_wc_admin_note_wws_bundle' );
wp_clear_scheduled_hook( 'wwp_wc_admin_note_wws_youtube' );

// Delete options.
delete_option( 'wwp_activation_date' );
delete_option( 'wwp_admin_notice_getting_started_show' );

// The plugin isn't loaded at uninstall, so load the customer import names and file storage. These
// files only define constants and classes; nothing in them needs WooCommerce at load time.
require_once __DIR__ . '/woocommerce-wholesale-prices.options.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-export.php';

if ( ! function_exists( 'wwp_uninstall_customer_import_data' ) ) {
    /**
     * Remove every trace of customer imports from the current site: the inbox note's cron event,
     * the scheduled import actions, the options, the job posts with their meta, and the private
     * upload folder with its uploaded and failed-rows files (which hold customer personal data).
     *
     * @since 2.4.0
     * @see   https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1114
     */
    function wwp_uninstall_customer_import_data() {
        global $wpdb;

        wp_clear_scheduled_hook( WWP_Customer_Import_Export::NOTE_CRON_HOOK );

        // Action Scheduler only loads with WooCommerce. When WooCommerce is inactive, pending import
        // actions stay behind and fail later as "no callbacks"; they hold job IDs, not customer data.
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( '', array(), WWP_Customer_Import_Export::ACTION_GROUP );
        }

        delete_option( WWP_CUSTOMER_IMPORT_COMPLETED_TS );
        delete_option( WWP_IMPORT_CUSTOMERS_NOTE_RESOLVED );
        delete_option( WWP_CUSTOMER_IMPORT_USAGE_COUNTS );

        // The post type and its statuses aren't registered at uninstall, so get_posts() would skip
        // the jobs. wp_delete_post() then removes each job's meta, including stored file paths.
        $job_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off uninstall lookup of an unregistered post type.
            $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", WWP_Customer_Import_Export::POST_TYPE )
        );

        foreach ( $job_ids as $job_id ) {
            wp_delete_post( (int) $job_id, true );
        }

        WWP_Customer_Import_Storage::remove_dir();
    }
}

// Each site of a network keeps its own jobs, files, options and scheduled actions. Restore after
// every site so the rest of the plugin deletion runs on the site it started on.
if ( is_multisite() ) {
    foreach ( get_sites(
        array(
            'fields' => 'ids',
            'number' => 0,
        )
    ) as $wwp_site_id ) {
        switch_to_blog( $wwp_site_id );
        wwp_uninstall_customer_import_data();
        restore_current_blog();
    }
} else {
    wwp_uninstall_customer_import_data();
}
