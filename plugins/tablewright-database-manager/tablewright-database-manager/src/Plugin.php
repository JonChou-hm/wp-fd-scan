<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Abilities\Registrar;
use Tablewright\DatabaseManager\Actions\AutoCleanup;
use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\Alerts\Alerts;
use Tablewright\DatabaseManager\Cli\Commands;
use Tablewright\DatabaseManager\Growth\Snapshots;
use Tablewright\DatabaseManager\Modules\Registry;
use Tablewright\DatabaseManager\SiteHealth\Tests;
use Tablewright\DatabaseManager\Trash\Schema;
use Tablewright\DatabaseManager\Trash\Trash;
use Tablewright\DatabaseManager\Comments\AutoComments;
use Tablewright\DatabaseManager\Embeds\AutoEmbeds;
use Tablewright\DatabaseManager\Woo\AutoOrders;

final class Plugin {
	public const CRON = 'tablewright_dm_daily';

	public static function boot(): void {
		// Activation does nothing but prepare tables and a daily job. No scan, no outbound request.
		add_action( self::CRON, array( self::class, 'daily' ) );
		Registrar::register();
		Tests::register();
		// Modules boot after every plugin has loaded, so add-ons have had their chance to register.
		add_action( 'init', array( Registry::class, 'boot' ), 20 );
		if ( is_admin() ) {
			Alerts::register();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Commands::register();
		}
		if ( is_admin() ) {
			AdminPage::register();
			add_action( 'admin_init', array( self::class, 'ensureCron' ) );
			add_action( 'admin_notices', array( Schema::class, 'notice' ) );
		}
	}

	public static function activate(): void {
		Schema::ensure();
		self::ensureCron();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function ensureCron(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/** Cheap totals for the growth chart, removal of expired trash, and the optional automatic cleanup. */
	public static function daily(): void {
		Snapshots::record();
		Trash::purgeExpired();
		AutoCleanup::run();
		Alerts::evaluate( true );
		// Last, each on its own, so a failure in one can't stop the others or the jobs above.
		foreach ( array( array( AutoOrders::class, 'run' ), array( AutoComments::class, 'run' ), array( AutoEmbeds::class, 'run' ) ) as $job ) {
			try {
				$job();
			} catch ( \Throwable $e ) {
				error_log( 'Tablewright Database Manager: an automatic run failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}
}
