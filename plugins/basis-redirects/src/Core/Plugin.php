<?php
namespace BasisRedirects\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use BasisRedirects\Http\RedirectManager;
use BasisRedirects\Admin\Admin;
use BasisRedirects\Settings\Settings;
use BasisRedirects\Monitoring\UrlMonitor;
use BasisRedirects\Scheduling\Scheduler;
use BasisRedirects\Scanner\Crawler;
use BasisRedirects\Model\Migration;

class Plugin {

	private static $instance;

	public static function instance(): self {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot(): void {
		// Run lightweight upgrade checks (add new columns, etc.)
		$this->maybe_upgrade();

		// Init settings
		( new Settings() )->register();

		// Init admin
		if ( \is_admin() ) {
			( new Admin() )->register();
		}

		// Scheduler for optional physical toggling by schedule
		( new Scheduler() )->register();
		// Link scanner crawler
		( new Crawler() )->register();

		// Init redirect manager
		( new RedirectManager() )->register();

		// Init URL monitor for auto-redirects on slug change
		( new UrlMonitor() )->register();
	}

	private function maybe_upgrade(): void {
		$opt_key = 'basis_redirects_db_version';
		$current = \get_option( $opt_key );
		$target  = defined( 'BASIS_REDIRECTS_VERSION' ) ? BASIS_REDIRECTS_VERSION : '0.1.0';
		if ( $current !== $target ) {
			// Ensure tables exist/are updated for this site
			Migration::create_tables();
			\update_option( $opt_key, $target, false );
		}
	}
}
