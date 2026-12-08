<?php
/**
 * Disable Author Pages module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DisableAuthorPages;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after installing and reading the source of Disable Author Pages
 * (https://wordpress.org/plugins/disable-author-pages/) at the user's
 * request -- a single-tier plugin with no Pro counterpart, so this is a
 * Free-only module. Redirects author archive pages (`/author/name/`)
 * elsewhere, since they serve little purpose on most sites and expose
 * which usernames exist on a multi-author or single-admin install.
 *
 * Adds its own "Author Pages" section to the existing Settings →
 * Performance tab (owned by the Disable Unnecessary Features module) --
 * this module must therefore boot after that one; see
 * `ModuleManager::built_in_modules()`.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'disable_author_pages';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$this->register_settings( aiou()->settings() );

		( new Feature() )->register();
	}

	/**
	 * Register the "Author Pages" section.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$settings->add_section(
			'security',
			'author_pages',
			__( 'Author Pages', 'all-in-one-utilities' ),
			__( 'Author archive pages (e.g. /author/jane/) list everything one user has published. Most sites, especially single-author ones, don\'t need them -- and the URL itself reveals a valid username.', 'all-in-one-utilities' ),
			30
		);

		$settings->add_field(
			'security',
			'author_pages',
			new Field(
				'enabled',
				__( 'Disable author pages', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Stop showing author archive pages', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);

		$settings->add_field(
			'security',
			'author_pages',
			new Field(
				'response',
				__( 'Visitors get', 'all-in-one-utilities' ),
				'select',
				'redirect',
				array(
					'choices'    => array(
						'redirect' => __( 'A redirect to the page below', 'all-in-one-utilities' ),
						'404'      => __( 'A "page not found" (404) error', 'all-in-one-utilities' ),
					),
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Redirect or 404', 'all-in-one-utilities' ),
					__( 'A 404 tells visitors and search engines the page doesn\'t exist. A redirect sends them somewhere useful instead. "Redirect to" and "Redirect type" only apply to the redirect.', 'all-in-one-utilities' )
				),
				15
			)
		);

		$settings->add_field(
			'security',
			'author_pages',
			new Field(
				'destination_page',
				__( 'Redirect to', 'all-in-one-utilities' ),
				'page',
				0,
				array(
					'none_label' => __( 'Homepage', 'all-in-one-utilities' ),
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				null, // doc.
				20
			)
		);

		$settings->add_field(
			'security',
			'author_pages',
			new Field(
				'status_code',
				__( 'Redirect type', 'all-in-one-utilities' ),
				'select',
				'301',
				array(
					'choices'    => array(
						'301' => __( '301 (permanent)', 'all-in-one-utilities' ),
						'307' => __( '307 (temporary)', 'all-in-one-utilities' ),
					),
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Redirect type', 'all-in-one-utilities' ),
					__( 'Use 307 while you\'re still deciding -- search engines treat a 301 as permanent and may update their index accordingly.', 'all-in-one-utilities' )
				),
				30
			)
		);

		$settings->add_field(
			'security',
			'author_pages',
			new Field(
				'admin_only',
				__( 'Limit to administrators', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Only disable the author page for users with the Administrator role', 'all-in-one-utilities' ),
					'depends_on'   => 'enabled',
				),
				null, // sanitize.
				null, // doc.
				40
			)
		);

		$settings->add_field(
			'security',
			'author_pages',
			new Field(
				'redirect_invalid',
				__( 'Also handle invalid requests', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Treat requests for an author that doesn\'t exist the same way', 'all-in-one-utilities' ),
					'depends_on'   => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Why this matters', 'all-in-one-utilities' ),
					__( 'Without this, an invalid author ID 404s while a valid (but disabled) one redirects -- letting an attacker tell real user IDs apart from made-up ones just by watching which response they get.', 'all-in-one-utilities' )
				),
				50
			)
		);

		$settings->add_field(
			'security',
			'author_pages',
			new Field(
				'hide_author_link',
				__( 'Hide author links', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Blank out the author link URL used in post bylines and archives', 'all-in-one-utilities' ),
					'depends_on'   => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Hide author links', 'all-in-one-utilities' ),
					__( 'Best-effort: this empties the URL author links point to, but whether a theme still renders a (now empty) link element depends on the theme itself.', 'all-in-one-utilities' )
				),
				60
			)
		);
	}
}
