<?php
/**
 * Plugin Name:       DadsFam SMTP
 * Plugin URI:        https://plugins.dadsfam.co.za/
 * Description:       Reliable WordPress email over SMTP, with DadsFam AI: it reads every failure in plain English, checks your mail server and SPF/DKIM/DMARC every day, fixes what is safe, and answers questions about your email. 14+ providers, encrypted credentials, full logging with resend.
 * Version:           2.3.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            DadsFam
 * Author URI:        https://www.dadsfam.co.za
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dadsfam-email-smtp
 * Domain Path:       /languages
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * =============================================================================
 * EXTENSION API
 * -----------------------------------------------------------------------------
 * This plugin is a complete, standalone SMTP mailer. Add-ons (such as the
 * optional DadsFam SMTP PRO add-on) extend it through the documented hooks
 * below. Nothing in this plugin is locked, disabled or reduced in any way.
 *
 * ACTIONS
 *   dfsmtp_loaded                        ( DFSMTP_Mailer $mailer )
 *   dfsmtp_after_configure_mailer        ( PHPMailer $m, array $settings )
 *   dfsmtp_mail_failed                   ( string $error, array $mail, array $settings, int $log_id )
 *   dfsmtp_mail_logged                   ( int $log_id, array $mail, bool $success )
 *   dfsmtp_admin_menu                    ( string $parent_slug )
 *   dfsmtp_admin_enqueue                 ( string $hook )
 *   dfsmtp_register_abilities            ( string $category_slug )   // WP 6.9+ Abilities API / AI (WPVibe)
 *   dfsmtp_settings_page_end             ( array $settings )
 *   dfsmtp_analytics_page_end            ( array $settings )
 *   dfsmtp_log_row_cells                 ( object $row )
 *   dfsmtp_brain_tick / _daily / _letter  ()   // DadsFam AI's scheduled work
 *
 * FILTERS
 *   dfsmtp_configure_mailer              ( bool $handled, PHPMailer $m, array $settings )
 *   dfsmtp_save_settings                 ( array $new, array $existing )
 *   dfsmtp_nav_pages                     ( array $pages )
 *   dfsmtp_log_columns                   ( array $columns )
 *   dfsmtp_log_preview_body              ( string $html, string $body )
 *   dfsmtp_is_pro                        ( bool $is_pro )   // cosmetic badge only
 *   dfsmtp_localize_admin                ( array $data )
 *   dfsmtp_brain_checks                  ( array $checks, array $settings, bool $deep )   // add Doctor checks
 *   dfsmtp_brain_error_rules             ( array $rules )   // teach the Error Reader
 *   dfsmtp_brain_dns_pre                 ( null|array $records, string $name, int $type )   // answer DNS lookups
 *
 * CONSTANTS
 *   DFSMTP_BRAIN_OFF                     true in wp-config.php switches DadsFam AI off completely
 * =============================================================================
 */

// ── Constants ────────────────────────────────────────────────────────────────
define( 'DFSMTP_VERSION', '2.3.1' );
define( 'DFSMTP_FILE', __FILE__ );
define( 'DFSMTP_DIR', plugin_dir_path( __FILE__ ) );
define( 'DFSMTP_URL', plugin_dir_url( __FILE__ ) );
define( 'DFSMTP_SLUG', 'dadsfam-email-smtp' );

// ── Includes ─────────────────────────────────────────────────────────────────
require_once DFSMTP_DIR . 'includes/class-dfsmtp-encryption.php';
require_once DFSMTP_DIR . 'includes/class-dfsmtp-logger.php';
require_once DFSMTP_DIR . 'includes/class-dfsmtp-mailer.php';
require_once DFSMTP_DIR . 'includes/class-dfsmtp-operations.php';
require_once DFSMTP_DIR . 'includes/class-dfsmtp-abilities.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-errors.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-probe.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-dns.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-pulse.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-kinds.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-memory.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-guard.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-inbox.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-doctor.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-lang.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-ask.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-answers.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain-letter.php';
require_once DFSMTP_DIR . 'includes/brain/class-dfsmtp-brain.php';
require_once DFSMTP_DIR . 'includes/admin/class-dfsmtp-admin.php';
require_once DFSMTP_DIR . 'includes/admin/class-dfsmtp-brain-admin.php';

// ── Boot ─────────────────────────────────────────────────────────────────────
add_action(
	'plugins_loaded',
	function () {
		$mailer = DFSMTP_Mailer::instance();
		DFSMTP_Logger::instance();

		// Expose the plugin's actions to the WordPress Abilities API so AI
		// assistants connected through an MCP plugin (e.g. WPVibe) can operate
		// the plugin. No-op on WordPress versions without the Abilities API.
		DFSMTP_Abilities::init();

		// DadsFam AI: watches, checks, explains and fixes; all on this server.
		DFSMTP_Brain::init();

		if ( is_admin() ) {
			DFSMTP_Admin::instance();
			DFSMTP_Brain_Admin::init();
		}

		/**
		 * Fires once the free core is fully loaded.
		 * Add-ons should hook here rather than at plugins_loaded, so they can
		 * rely on DFSMTP_Mailer and DFSMTP_Logger already existing.
		 *
		 * @param DFSMTP_Mailer $mailer
		 */
		do_action( 'dfsmtp_loaded', $mailer );
	},
	5
);

// ── WooCommerce feature compatibility ────────────────────────────────────────
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

// ── Activation / deactivation ────────────────────────────────────────────────
register_activation_hook( __FILE__, 'dfsmtp_activate' );
register_deactivation_hook( __FILE__, 'dfsmtp_deactivate' );

/**
 * Create the log table, schedule maintenance cron and seed default settings.
 */
function dfsmtp_activate(): void {
	DFSMTP_Logger::create_table();

	if ( ! wp_next_scheduled( 'dfsmtp_purge_logs' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'dfsmtp_purge_logs' );
	}
	DFSMTP_Brain::schedule();

	if ( ! get_option( 'dfsmtp_settings' ) ) {
		update_option(
			'dfsmtp_settings',
			array(
				'provider'           => 'smtp',
				'host'               => '',
				'port'               => 587,
				'encryption'         => 'tls',
				'auth'               => true,
				'username'           => '',
				'password'           => '',
				'from_name'          => get_bloginfo( 'name' ),
				'from_email'         => get_option( 'admin_email' ),
				'reply_to'           => '',
				'return_path'        => '',
				'log_enabled'        => true,
				'log_retention_days' => 90,
				'failure_alert'      => true,
			)
		);
	}

	do_action( 'dfsmtp_activated' );
}

/**
 * Clear only the cron events this plugin owns.
 */
function dfsmtp_deactivate(): void {
	wp_clear_scheduled_hook( 'dfsmtp_purge_logs' );
	DFSMTP_Brain::unschedule();
	do_action( 'dfsmtp_deactivated' );
}

// ── Settings link on the Plugins screen ──────────────────────────────────────
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=dfsmtp-settings' ) ) . '">' . esc_html__( 'Settings', 'dadsfam-email-smtp' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}
);
