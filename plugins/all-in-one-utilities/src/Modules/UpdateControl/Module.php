<?php
/**
 * Update Control module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UpdateControl;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after inspecting "Disable All WordPress Updates" and "Disable WP
 * Notification" -- a single toggle covering both reference plugins'
 * shared core idea (stop WordPress from checking for and nagging about
 * core/plugin/theme updates), rather than two separate near-duplicate
 * modules. Deliberately does *not* port either reference plugin's
 * broader scope: "Disable WP Notification" also removes *every* admin
 * notice sitewide (including from unrelated plugins -- too broad/risky
 * for this toggle's job), and "wp-auto-updater"'s own per-type automatic-
 * update scheduling is a separate, more involved feature left for a
 * future pass if wanted.
 *
 * Note this only affects WordPress' own update *checking* -- it has
 * nothing to do with this plugin family's own update-notification-email
 * toggle, which already exists (Disable Unnecessary Features' "Stop
 * emailing the site admin after a background core update..." field).
 *
 * Adds its own "Updates" section to the existing Settings -> Performance
 * tab (owned by the Disable Unnecessary Features module) -- this module
 * must therefore boot after that one; see `ModuleManager::built_in_modules()`.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'update_control';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_section(
			'performance',
			'updates',
			__( 'Updates', 'all-in-one-utilities' ),
			'',
			90
		);

		$settings->add_field(
			'performance',
			'updates',
			new Field(
				'disable_update_checks',
				__( 'Disable update checking', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Stop WordPress from checking for core, plugin, and theme updates, and hide the related admin nags', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Disable update checking', 'all-in-one-utilities' ),
					'', // short.
					__( 'Useful on a site managed entirely through deployment (updates applied outside wp-admin) where the update nags and background version-check requests are pure noise. This does not affect this plugin\'s own update-notification-email setting elsewhere.', 'all-in-one-utilities' ),
					array(), // examples.
					array( __( 'Your site will no longer be told about security updates through wp-admin. Only enable this if updates are genuinely managed another way.', 'all-in-one-utilities' ) )
				),
				10
			)
		);

		( new Feature() )->register();
	}
}
