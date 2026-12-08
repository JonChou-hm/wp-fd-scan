<?php
/**
 * Plugin Name:       StallRadar Past-Due Monitor for Action Scheduler
 * Plugin URI:        https://re-coder376.github.io/past-due-actions/
 * Description:       Find out why Action Scheduler has past-due actions, which plugin is responsible, and fix it. Diagnoses the cause instead of just deleting rows.
 * Version:           1.3.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Hamza Naimat
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stallradar-past-due-monitor
 *
 * Why this exists
 * ---------------
 * WooCommerce shows "Action Scheduler: 848 past-due actions found; something may
 * be wrong." and then offers no way to find out what. Store owners paste that
 * sentence into search engines - the support forums are full of exactly that
 * text, with numbers from 6 to over ten million - and the existing tools do not
 * answer it:
 *
 *   - Action Scheduler itself is the library generating the warning, not a fix.
 *     Its reviews are people who installed it expecting help: "broken and almost
 *     malicious in nature", "Like a Leech", "Refuses to Support".
 *   - The cleaner plugins delete *completed* actions to shrink the database.
 *     Useful housekeeping, but they do nothing for actions that are stuck.
 *
 * So this plugin answers the question the warning raises: which hooks are
 * backed up, which plugin owns them, why the queue stopped running, and what to
 * do about it.
 *
 * @package PastDueActions
 */

defined( 'ABSPATH' ) || exit;

define( 'QWATCH_VERSION', '1.3.4' );
// The admin page slug lives here rather than on QWATCH_Admin because the
// alert email and the webhook payload both link to the page, and both run
// from cron where the admin class is never loaded.
define( 'QWATCH_PAGE', 'stallradar-past-due-monitor' );
define( 'QWATCH_FILE', __FILE__ );
define( 'QWATCH_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Licensing, through Freemius.
 *
 * Only in builds that carry the SDK; see the note on the guard below. Loaded
 * before anything else because the SDK has to hook in ahead of the admin menu
 * it attaches itself to. Nothing outside pro/ ever asks about a licence, so
 * swapping the vendor later is a rewrite of one file and nothing else.
 *
 * anonymous_mode is on deliberately. A plugin installed by somebody whose
 * store has just stopped processing orders should not open with a request for
 * their email address; they can skip the opt-in and get straight to the
 * diagnosis. Consent that has to be extracted from someone mid-outage is not
 * worth having.
 */
/**
 * Free and paid cannot both run.
 *
 * Freemius generates two builds from this codebase and they install into
 * different folders, so a customer who buys after installing the free version
 * ends up with both present. Whichever loads second finds qwatch_fs() already
 * defined; it hands the SDK its own file path and stops, and the SDK
 * deactivates the duplicate rather than letting two copies fight over the same
 * cron event and the same options.
 *
 * The nested function_exists check below looks redundant and is not: PHP hoists
 * function declarations, so without the inner guard the outer one would already
 * see qwatch_fs() defined in this very file and never run the bootstrap at all.
 *
 * The file_exists test alongside it is what lets the wordpress.org build ship
 * with no vendor directory: everything below this block is the plugin proper
 * and runs either way, so removing freemius/ removes the licensing and nothing
 * else. That build cleans up through uninstall.php instead of after_uninstall.
 */
if ( function_exists( 'qwatch_fs' ) ) {
	qwatch_fs()->set_basename( true, __FILE__ );
} else {

	if ( file_exists( QWATCH_PATH . 'freemius/start.php' ) && ! function_exists( 'qwatch_fs' ) ) {
		/**
		 * The Freemius instance.
		 *
		 * @return Freemius
		 */
		function qwatch_fs() {
			global $qwatch_fs;

			if ( ! isset( $qwatch_fs ) ) {
				require_once QWATCH_PATH . 'freemius/start.php';

				$qwatch_fs = fs_dynamic_init(
					array(
						'id'                  => '38014',
						'slug'                => 'stallradar-past-due-monitor',
						'type'                => 'plugin',
						'public_key'          => 'pk_8fe65bbc94721ebf1ba0286f12e92',
						'is_premium'          => false,
						'premium_suffix'      => 'Pro',
						'has_premium_version' => true,
						'has_addons'          => false,
						'has_paid_plans'      => true,
						'menu'                => array(
							'slug'       => 'stallradar-past-due-monitor',
							'parent'     => array( 'slug' => 'tools.php' ),
							// From QWATCH_PAGE, not typed out: a hard-coded copy here
							// kept the pre-rename slug and sent every new licence
							// holder to a "not allowed" page.
							'first-path' => 'tools.php?page=' . QWATCH_PAGE,
							'contact'    => false,
							'support'    => false,
						),
						'anonymous_mode'      => true,
						'is_org_compliant'    => true,
					)
				);
			}

			return $qwatch_fs;
		}

		qwatch_fs();

		/**
		 * Removal runs through the SDK rather than uninstall.php.
		 *
		 * WordPress honours exactly one uninstall.php per plugin, and the SDK
		 * ships its own to clear its data. A second one in the plugin root wins
		 * silently and the SDK's cleanup never happens, so both have to go through
		 * this hook instead.
		 */
		qwatch_fs()->add_action(
			'after_uninstall',
			static function () {
				require_once QWATCH_PATH . 'includes/class-qwatch-uninstall.php';
				QWATCH_Uninstall::run();
			}
		);

		do_action( 'qwatch_fs_loaded' );
	}

	/**
	 * Boot only when Action Scheduler is actually present.
	 *
	 * It ships inside WooCommerce, WPForms, Jetpack and others rather than being
	 * installed directly, so checking for the library beats checking for any one
	 * plugin. Without it there is nothing to monitor and every query below would
	 * hit a table that does not exist.
	 */
	add_action(
		'plugins_loaded',
		static function () {
			if ( ! class_exists( 'ActionScheduler' ) && ! function_exists( 'as_get_scheduled_actions' ) ) {
				add_action(
					'admin_notices',
					static function () {
						if ( ! current_user_can( 'manage_options' ) ) {
							return;
						}
						echo '<div class="notice notice-warning"><p>';
						esc_html_e(
							'Past-Due Actions needs Action Scheduler, which ships with WooCommerce, WPForms, Jetpack and similar plugins. Nothing to monitor until one of those is active.',
							'stallradar-past-due-monitor'
						);
						echo '</p></div>';
					}
				);
				return;
			}

			require_once QWATCH_PATH . 'includes/class-qwatch-scanner.php';
			require_once QWATCH_PATH . 'includes/class-qwatch-diagnostics.php';
			require_once QWATCH_PATH . 'includes/class-qwatch-repair.php';
			require_once QWATCH_PATH . 'includes/class-qwatch-alerts.php';

			// Everything paid for lives under pro/ and is absent from the copy
			// on wordpress.org, which may not ship functionality it disables.
			// The free plugin is complete on its own; this only adds.
			//
			// Before QWATCH_Alerts::init(), not after: that call schedules the
			// cron event at the current frequency, and hourly checking is a
			// filter this registers. Wiring it afterwards would schedule daily
			// on every load and only correct itself when settings were saved.
			if ( file_exists( QWATCH_PATH . 'pro/class-qwatch-pro.php' ) ) {
				require_once QWATCH_PATH . 'pro/class-qwatch-pro.php';
				QWATCH_Pro::init();
			}

			// Before anything reads an option: an upgrade from the old
			// prefix has to move the stored values first, or a configured
			// site comes back up with its settings apparently blank.
			require_once QWATCH_PATH . 'includes/class-qwatch-migrate.php';
			QWATCH_Migrate::run();

			QWATCH_Alerts::init();

			if ( is_admin() ) {
				require_once QWATCH_PATH . 'includes/class-qwatch-admin.php';
				QWATCH_Admin::init();
			}
		}
	);

	register_deactivation_hook(
		QWATCH_FILE,
		static function () {
			wp_clear_scheduled_hook( 'qwatch_daily_check' );
		}
	);

}
