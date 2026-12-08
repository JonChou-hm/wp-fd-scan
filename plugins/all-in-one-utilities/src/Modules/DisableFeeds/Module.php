<?php
/**
 * Disable Feeds module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DisableFeeds;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after installing and reading the source of Disable Feeds
 * (https://wordpress.org/plugins/disable-feeds/) at the user's request
 * -- another single-tier plugin with no Pro counterpart, so this is a
 * Free-only module. Useful for sites running WordPress purely as a CMS,
 * where RSS/Atom/RDF feeds are pure overhead nobody subscribes to.
 *
 * Adds its own "Feeds" section to the existing Settings → Performance
 * tab (owned by the Disable Unnecessary Features module) -- this module
 * must therefore boot after that one; see
 * `ModuleManager::built_in_modules()`.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'disable_feeds';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$this->register_settings( aiou()->settings() );

		( new Feature() )->register();
	}

	/**
	 * Register the "Feeds" section.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$settings->add_section(
			'performance',
			'feeds',
			__( 'Feeds', 'all-in-one-utilities' ),
			__( 'RSS/Atom/RDF feeds are only useful if people actually subscribe to your content. If you run WordPress mainly as a CMS, they\'re pure overhead.', 'all-in-one-utilities' ),
			70
		);

		$settings->add_field(
			'performance',
			'feeds',
			new Field(
				'enabled',
				__( 'Disable feeds', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Block every RSS/Atom/RDF feed request and remove feed discovery links from the page head', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);

		$settings->add_field(
			'performance',
			'feeds',
			new Field(
				'mode',
				__( 'When a feed is requested', 'all-in-one-utilities' ),
				'select',
				'redirect',
				array(
					'choices'    => array(
						'redirect' => __( 'Redirect to the matching page', 'all-in-one-utilities' ),
						'404'      => __( 'Return a 404 Not Found', 'all-in-one-utilities' ),
					),
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Redirect vs. 404', 'all-in-one-utilities' ),
					__( 'Redirecting sends visitors (and search engines) to the normal page instead of a dead end; a 404 is more blunt but makes it unambiguous that the feed itself no longer exists.', 'all-in-one-utilities' )
				),
				20
			)
		);

		$settings->add_field(
			'performance',
			'feeds',
			new Field(
				'allow_main',
				__( 'Keep the main site feeds', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Still allow the global post feed and global comment feed; disable every other feed (categories, tags, authors, search, individual post comments, etc.)', 'all-in-one-utilities' ),
					'depends_on'   => 'enabled',
				),
				null, // sanitize.
				null, // doc.
				30
			)
		);
	}
}
