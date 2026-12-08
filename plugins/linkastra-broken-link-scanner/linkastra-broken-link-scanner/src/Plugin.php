<?php
/**
 * Plugin bootstrap: registers runtime hooks.
 *
 * Nothing is hooked on the front end. Later phases register their own
 * services from here (admin UI, cron, CLI).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner;

use Linkastra\BrokenLinkScanner\Database\Installer;
use Linkastra\BrokenLinkScanner\Database\Retention;
use Linkastra\BrokenLinkScanner\Lifecycle\Activator;
use Linkastra\BrokenLinkScanner\Lifecycle\Schedules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
final class Plugin {

	/**
	 * Absolute path of the main plugin file.
	 *
	 * @var string
	 */
	private $file;

	/**
	 * Whether hooks were already registered (boot is idempotent).
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Constructor.
	 *
	 * @param string $file Main plugin file.
	 */
	public function __construct( $file ) {
		$this->file = $file;
	}

	/**
	 * Register runtime hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot() {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ) );

		// Multisite: give new sites their tables, and let core drop ours when a site is deleted.
		add_action( 'wp_initialize_site', array( $this, 'on_initialize_site' ), 200 );
		add_filter( 'wpmu_drop_tables', array( $this, 'filter_drop_tables' ), 10, 2 );

		if ( is_admin() ) {
			( new Admin\AdminPage( $this->file ) )->register();
			Admin\Privacy::register();
		}

		// WP-CLI: wp linkastra-scanner … (loaded only when WP-CLI runs).
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli\Command::register();
		}

		// Background maintenance and scanning.
		Cron\Scheduler::register();
		Jobs\Requeue::register();
		add_action( Keys::CRON_RETENTION, array( Retention::class, 'cron' ) );
		add_action( Keys::CRON_RETENTION_FOLLOW_UP, array( Retention::class, 'cron' ) );
	}

	/**
	 * Apply schema upgrades after a plugin update (activation hooks do not run on update).
	 *
	 * @return void
	 */
	public function maybe_upgrade() {
		if ( ( new Installer() )->maybe_upgrade() ) {
			Schedules::ensure();
		}
	}

	/**
	 * Install tables on a newly created site when the plugin is network-active.
	 *
	 * @param \WP_Site|object $site New site object.
	 * @return void
	 */
	public function on_initialize_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active_for_network( plugin_basename( $this->file ) ) ) {
			return;
		}

		switch_to_blog( (int) $site->blog_id );

		try {
			Activator::install_current_site();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Add the deleted site's plugin tables to core's drop list.
	 *
	 * @param string[] $tables  Tables core will drop.
	 * @param int      $site_id ID of the site being deleted.
	 * @return string[]
	 */
	public function filter_drop_tables( $tables, $site_id ) {
		$wpdb   = $GLOBALS['wpdb'];
		$prefix = $wpdb->get_blog_prefix( (int) $site_id );

		foreach ( Keys::TABLES as $table ) {
			$tables[] = $prefix . $table;
		}

		return array_values( array_unique( $tables ) );
	}

	/**
	 * Reset boot state (tests only).
	 *
	 * @return void
	 */
	public static function reset_for_tests() {
		self::$booted = false;
	}
}
