<?php
/**
 * Show IDs module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\ShowIds;

use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after installing and reading the source of Simply Show IDs
 * (https://wordpress.org/plugins/simply-show-ids/) at the user's request --
 * a single-tier plugin (last updated 2010, no Pro tier ever existed), so
 * this is a Free-only module. Adds an "ID" column to every admin list
 * table -- posts, pages, any custom post type, Media, categories, tags,
 * any custom taxonomy, Users, and Comments.
 *
 * Registers a new Settings → Admin tab -- the first module to use it, kept
 * separate from the existing tabs since none of them (Performance, Emails,
 * Users, Media, Duplicate Posts) are about the wp-admin screens' own tables
 * themselves. Future small admin-UI toggles can reuse this tab the same
 * way Disable Author Pages/Disable Feeds reuse Performance.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'show_ids';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$this->register_settings( aiou()->settings() );

		( new Feature() )->register();
	}

	/**
	 * Register the Admin tab and its "Show IDs" section.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$settings->add_tab(
			'admin',
			__( 'Admin', 'all-in-one-utilities' ),
			__( 'Make wp-admin your own: the Dashboard, footer, toolbar, and how the admin screens look and behave.', 'all-in-one-utilities' ),
			40
		);

		$settings->add_section(
			'admin',
			'show_ids',
			__( 'Show IDs', 'all-in-one-utilities' ),
			__( 'Add an "ID" column to admin list tables, for easy access to the numeric ID WordPress uses internally for each item.', 'all-in-one-utilities' ),
			10
		);

		$settings->add_field(
			'admin',
			'show_ids',
			new Field(
				'enabled',
				__( 'Show IDs', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Add an ID column to Posts, Pages, Media, Users, Comments, and taxonomy list tables', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);
	}
}
