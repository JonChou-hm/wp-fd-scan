<?php
namespace Attic;

use Attic\Support\Schema;
use Attic\Support\Settings;
use Attic\Admin\Menu;
use Attic\Scan\Scanner;
use Attic\Schedule\EmailDigest;
use Attic\Usage\AutoloadTracker;

final class Plugin {

	public function boot(): void {
		// Cheap on every request: the cron schedule filter has to be
		// registered before anything reads wp_get_schedules(), and the usage
		// tracker samples real front-end traffic (it opts itself out of cron
		// and CLI runs).
		add_filter( 'cron_schedules', [ self::class, 'cron_schedules' ] );
		add_action( 'attic_scheduled_scan', [ Scanner::class, 'run_scheduled' ] );

		AutoloadTracker::init();

		// Everything below either touches the schema or reconciles the cron
		// schedule. Neither belongs on an uncached front-end page view, so
		// they run only where they can matter.
		if ( self::in_management_context() ) {
			Schema::init();
			EmailDigest::update_schedule();
		}

		// A settings save is the one front-end-reachable event that must
		// re-reconcile the schedule immediately.
		add_action( 'update_option_' . Settings::OPTION, [ EmailDigest::class, 'update_schedule' ] );

		if ( defined( 'WP_CLI' ) && \WP_CLI ) {
			Cli\Commands::register();
		}

		if ( is_admin() ) {
			Menu::init();
			Scanner::init_ajax();
		}

		Multisite\NetworkAdmin::init();
	}

	/**
	 * Contexts where Attic's own storage and schedule need to be current:
	 * the admin, WP-CLI, and cron (which runs the scheduled scan itself).
	 */
	private static function in_management_context(): bool {
		return is_admin()
			|| wp_doing_cron()
			|| ( defined( 'WP_CLI' ) && \WP_CLI );
	}

	/**
	 * @param array<string,array{interval:int,display:string}> $schedules
	 * @return array<string,array{interval:int,display:string}>
	 */
	public static function cron_schedules( array $schedules ): array {
		$schedules['monthly'] ??= [
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Every 30 days', 'attic-safe-database-audit' ),
		];
		return $schedules;
	}
}
