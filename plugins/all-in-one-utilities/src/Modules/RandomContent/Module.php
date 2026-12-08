<?php
/**
 * Random Content module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\RandomContent;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress 7.2 adds a "random content" redirect: /random/ (and
 * /random/category/x/, /random/author/x/, ?random on any archive or
 * search) sends visitors to a random published post with a 302. This
 * module turns it off, optionally keeping it for chosen archives.
 *
 * Built at the owner's request (2026-11-23) as the equivalent of Disable
 * Random Content (https://wordpress.org/plugins/disable-random-content/),
 * written from WordPress's documented filter and query var, not from that
 * plugin's code. Adds a "Random Content" section to the Settings →
 * Performance tab (owned by DisableFeaturesModule), so it must boot
 * after that module; see `ModuleManager::built_in_modules()`.
 *
 * The core on/off filter is hooked from the main plugin file at load
 * time (`Feature::filter_enabled()`), because core may read it before
 * `init` priority 0, when modules boot.
 */
final class Module implements ModuleInterface {

	public const TAB     = 'performance';
	public const SECTION = 'random_content';

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'random_content';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$this->register_settings( aiou()->settings() );

		( new Feature() )->register();
	}

	/**
	 * Register the "Random Content" section.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$settings->add_section(
			self::TAB,
			self::SECTION,
			__( 'Random Content', 'all-in-one-utilities' ),
			__( 'WordPress 7.2 adds /random/ addresses that send visitors to a random post, such as /random/ and /random/category/news/, and the same for ?random on any archive or search. Turn them off if you don\'t want them.', 'all-in-one-utilities' ),
			75
		);

		$settings->add_field(
			self::TAB,
			self::SECTION,
			new Field(
				'enabled',
				__( 'Disable random content', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Turn off /random/ addresses and ?random links', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'What changes', 'all-in-one-utilities' ),
					__( '/random/ addresses stop redirecting: they show "page not found", or your own page if you have one with that address. On archives and searches, ?random is ignored and the normal page is shown. Your posts keep their usual addresses.', 'all-in-one-utilities' ),
					__( 'This only works on WordPress 7.2 and later, the version that added random content. You can switch it on earlier, ahead of the update. WordPress rebuilds its permalinks by itself after you save, so you don\'t need to resave Settings → Permalinks. Switching the setting off, or deactivating the plugin, brings back WordPress\'s normal behavior.', 'all-in-one-utilities' )
				),
				10
			)
		);

		$settings->add_field(
			self::TAB,
			self::SECTION,
			new Field(
				'allow',
				__( 'Keep random links for', 'all-in-one-utilities' ),
				'checklist',
				array(),
				array(
					'choices'     => static function (): array {
						return Archives::choices();
					},
					'empty'       => __( 'No archives can use random links on this site.', 'all-in-one-utilities' ),
					'description' => __( 'Optional. Random links keep working on the archives you tick, for example /random/category/news/ and /category/news/?random. The site-wide /random/ and author archives stay off.', 'all-in-one-utilities' ),
					'depends_on'  => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Why author archives stay off', 'all-in-one-utilities' ),
					__( '/random/author/name/ only redirects for real authors, so it would reveal valid usernames even when author pages are turned off.', 'all-in-one-utilities' )
				),
				20
			)
		);

		$settings->add_field(
			self::TAB,
			self::SECTION,
			new Field(
				'terms',
				__( 'Only these terms', 'all-in-one-utilities' ),
				'textarea',
				'',
				array(
					'description' => __( 'Optional. One category, tag or term slug per line, such as news. When filled, only these terms of the ticked taxonomies keep random links. A subcategory needs its own line. Post type archives are not affected.', 'all-in-one-utilities' ),
					'depends_on'  => 'enabled',
					'rows'        => 4,
				),
				null, // sanitize.
				null, // doc.
				30
			)
		);
	}
}
