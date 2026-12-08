<?php
defined( 'ABSPATH' ) || exit;

require_once PIVOFIM_DIR . 'includes/class-pivofim-database.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-paths.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-scanner.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-scan-schedule.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-cron.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-update-tracker.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-notifier.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-settings.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-modules.php';

class Pivofim_Plugin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Flat list of subsystem wiring. Each register() call guards itself
	 * (is_admin(), settings flags) so this method never needs to know why a
	 * given subsystem is or isn't active -- see Pivofim_Cron::register() and
	 * Pivofim_Activator::register_cron_schedules() for the pattern.
	 */
	public function run() {
		Pivofim_Cron::register();
		Pivofim_Update_Tracker::register();
		Pivofim_Settings::register();
		Pivofim_Modules::register();

		if ( is_admin() ) {
			require_once PIVOFIM_DIR . 'admin/class-pivofim-admin.php';
			Pivofim_Admin::register();
		}
	}
}
