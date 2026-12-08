<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once plugin_dir_path( __FILE__ ) . 'includes/class-db.php';

Sobiforms_DB::drop_tables();

wp_clear_scheduled_hook( 'sobiforms_purge_export_jobs' );

delete_option( 'sobiforms_db_version' );
delete_option( 'sobiforms_save_submissions' );
delete_option( 'sobiforms_retention_days' );
delete_option( 'sobiforms_smtp_accounts' );
delete_option( 'sobiforms_enabled_apps' );
delete_option( 'sobiforms_webhook_settings' );
delete_option( 'sobiforms_webhooks_globally_enabled' );
delete_option( 'sobiforms_use_akismet' );
delete_option( 'sobiforms_rate_limit_per_hour' );
delete_option( 'sobiforms_turnstile_enabled' );
delete_option( 'sobiforms_turnstile_site_key' );
delete_option( 'sobiforms_turnstile_secret_key' );
delete_option( 'sobiforms_inbox_pro' );
delete_option( 'sobiforms_inbox_portal_options' );
