<?php
namespace Attic\Admin;

use Attic\Support\Caps;

defined( 'ABSPATH' ) || exit;

final class Menu {

	public const PAGE_SLUG = 'attic-safe-database-audit';

	/** Hook suffix of the network admin page, which loads the same assets. */
	public const NETWORK_HOOK = 'settings_page_attic-network';

	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'register' ] );
		add_action( 'admin_init', [ SettingsPage::class, 'init' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'assets' ] );
		add_action( 'admin_post_attic_restore_batch', [ QuarantinePage::class, 'handle_restore' ] );
		add_action( 'wp_ajax_attic_send_test_mail', [ \Attic\Schedule\EmailDigest::class, 'ajax_send_test' ] );
	}

	public static function register(): void {
		$hook = add_management_page(
			__( 'Attic — Database Audit', 'attic-safe-database-audit' ),
			__( 'Attic', 'attic-safe-database-audit' ),
			Caps::manage(),
			self::PAGE_SLUG,
			[ ScanPage::class, 'render' ]
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, [ ScanPage::class, 'handle_bulk' ] );
		}
	}

	public static function assets( string $hook ): void {
		if ( 'tools_page_' . self::PAGE_SLUG !== $hook && self::NETWORK_HOOK !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'attic-admin',
			plugins_url( 'assets/admin.css', \Attic\ATTIC_FILE ),
			[],
			\Attic\ATTIC_VERSION
		);

		// Chart.js ships with the plugin. Remote-loading assets is disallowed
		// on WordPress.org and would break admin screens on offline installs.
		wp_enqueue_script(
			'attic-chartjs',
			plugins_url( 'assets/vendor/chart.umd.min.js', \Attic\ATTIC_FILE ),
			[],
			'4.4.4',
			true
		);

		wp_enqueue_script(
			'attic-admin',
			plugins_url( 'assets/admin.js', \Attic\ATTIC_FILE ),
			[ 'attic-chartjs' ],
			\Attic\ATTIC_VERSION,
			true
		);

		wp_localize_script(
			'attic-admin',
			'AtticAdmin',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'attic_admin' ),
				'findingsUrl' => admin_url( 'tools.php?page=' . self::PAGE_SLUG . '&view=findings' ),
				'purgeDays' => \Attic\Support\Settings::load()->purge_after_days(),
			'i18n'    => [
				'starting'  => __( 'Starting…', 'attic-safe-database-audit' ),
				'complete'  => __( 'Scan complete.', 'attic-safe-database-audit' ),
				'error'     => __( 'Scan failed. Check the PHP error log.', 'attic-safe-database-audit' ),
				'findings'  => __( 'View findings', 'attic-safe-database-audit' ),
				'stop'      => __( 'Stop scan', 'attic-safe-database-audit' ),
				'stopping'  => __( 'Stopping…', 'attic-safe-database-audit' ),
				'stopped'   => __( 'Scan stopped.', 'attic-safe-database-audit' ),
				'timeout'   => __( 'Request timed out. Click Stop scan to abort, or wait and the scan will retry automatically.', 'attic-safe-database-audit' ),
				'stalled'   => __( 'Scan appears stuck with no progress. Click Stop scan to abort.', 'attic-safe-database-audit' ),
				/* translators: 1: item count, 2: undo window days */
				'confirmQuarantine' => __( 'Quarantine %1$s item(s)? Restorable from Quarantine for %2$s days.', 'attic-safe-database-audit' ),
				'sendingTest'  => __( 'Sending…', 'attic-safe-database-audit' ),
				'testMailFailed' => __( 'Failed to send test email.', 'attic-safe-database-audit' ),
				'testMailError'  => __( 'Request failed.', 'attic-safe-database-audit' ),
				'enterEmail'     => __( 'Enter an email address to send the test email to:', 'attic-safe-database-audit' ),
				/* translators: %s: formatted number of options */
				'chipSoFar'    => __( 'autoloaded across %s options so far this scan.', 'attic-safe-database-audit' ),
				'siteHealthLine' => __( '800 KB (Site Health limit)', 'attic-safe-database-audit' ),
				'chartSeries'  => __( 'Autoloaded bytes', 'attic-safe-database-audit' ),
				/* translators: 1: formatted size, 2: option count */
				'chartTooltip' => __( '%1$s across %2$s options', 'attic-safe-database-audit' ),
				/* translators: 1: sites scanned, 2: total sites */
				'networkProgress' => __( 'Scanned %1$d of %2$d site(s)…', 'attic-safe-database-audit' ),
				/* translators: %d: number of sites */
				'networkDone'     => __( 'Network scan complete: %d site(s) scanned.', 'attic-safe-database-audit' ),
				'networkFailed'   => __( 'Network scan failed.', 'attic-safe-database-audit' ),
			],
			]
		);
	}
}
