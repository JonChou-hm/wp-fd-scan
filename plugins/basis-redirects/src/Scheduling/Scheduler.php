<?php
namespace BasisRedirects\Scheduling;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use BasisRedirects\Model\RedirectRepository;
use BasisRedirects\Settings\Settings;

class Scheduler {

	public function register(): void {
		\add_action( 'init', array( $this, 'maybe_schedule_event' ) );
		\add_action( 'basis_redirects_cron', array( $this, 'run' ) );
	}

	public function maybe_schedule_event(): void {
		if ( ! \wp_next_scheduled( 'basis_redirects_cron' ) ) {
			\wp_schedule_event( time() + 60, 'hourly', 'basis_redirects_cron' );
		}
	}

	public function run(): void {
		$opts    = \get_option( Settings::OPTION_KEY );
		$enabled = isset( $opts['auto_toggle_by_schedule'] ) ? (bool) $opts['auto_toggle_by_schedule'] : true;
		if ( ! $enabled ) {
			return;
		}
		( new RedirectRepository() )->scheduled_toggle();
	}
}
