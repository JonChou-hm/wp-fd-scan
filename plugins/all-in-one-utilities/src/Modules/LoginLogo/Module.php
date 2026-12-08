<?php
/**
 * Custom Login Logo module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\LoginLogo;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\LoginPage\Module as LoginPageModule;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after installing and reading the source of Custom Login Logo
 * (https://wordpress.org/plugins/custom-login-logo/) at the user's
 * request -- its readme documents no Pro/paid tier at all, so this is a
 * Free-only module. Replaces WordPress's own logo, link, and title text
 * on the login screen (wp-login.php) with the site's own branding.
 *
 * Its "Login Logo" section lives on Settings → Login Page (moved there
 * from Settings → Media, with a one-time migration of saved values). It
 * registers that tab itself too (first registration wins), so boot order
 * relative to the Login Page module doesn't matter.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'login_logo';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$this->migrate_from_media_tab();
		LoginPageModule::register_tab( aiou()->settings() );
		$this->register_settings( aiou()->settings() );

		( new Feature() )->register();
	}

	/**
	 * Register the "Login Logo" section.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$settings->add_section(
			'login',
			'login_logo',
			__( 'Login Logo', 'all-in-one-utilities' ),
			__( 'Replace the default WordPress logo, link, and title text on the login screen (wp-login.php) with your own branding.', 'all-in-one-utilities' ),
			10
		);

		$settings->add_field(
			'login',
			'login_logo',
			new Field(
				'enabled',
				__( 'Custom login logo', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Replace the login page logo, its link, and its title text', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);

		$settings->add_field(
			'login',
			'login_logo',
			new Field(
				'image_id',
				__( 'Logo image', 'all-in-one-utilities' ),
				'media',
				0,
				array( 'depends_on' => 'enabled' ),
				null, // sanitize.
				new Doc(
					__( 'Logo image', 'all-in-one-utilities' ),
					__( 'Keep it under 320px wide, or part of it may get clipped by the login form.', 'all-in-one-utilities' ),
					__( 'Nothing changes on the login screen until an image is selected here, even with this section turned on.', 'all-in-one-utilities' )
				),
				20
			)
		);

		$settings->add_field(
			'login',
			'login_logo',
			new Field(
				'height',
				__( 'Logo height (px)', 'all-in-one-utilities' ),
				'number',
				84,
				array(
					'depends_on' => 'enabled',
					'min'        => 1,
					'max'        => 500,
					'step'       => 1,
				),
				null, // sanitize.
				new Doc(
					__( 'Logo height', 'all-in-one-utilities' ),
					__( "WordPress's own login logo is 84px square -- that's the default here too. Raise it if your logo is wider or taller than that, so it isn't cropped.", 'all-in-one-utilities' )
				),
				30
			)
		);

		$settings->add_field(
			'login',
			'login_logo',
			new Field(
				'link_url',
				__( 'Logo link', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Link the logo to this site, instead of WordPress.org', 'all-in-one-utilities' ),
					'depends_on'   => 'enabled',
				),
				null, // sanitize.
				null, // doc.
				40
			)
		);

		$settings->add_field(
			'login',
			'login_logo',
			new Field(
				'link_title',
				__( 'Logo title text', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Use this site\'s name as the logo\'s title text, instead of "Powered by WordPress"', 'all-in-one-utilities' ),
					'depends_on'   => 'enabled',
				),
				null, // sanitize.
				null, // doc.
				50
			)
		);
	}

	/**
	 * One-time move of saved values from Settings → Media (where this
	 * section used to live) to Settings → Login Page.
	 *
	 * @return void
	 */
	private function migrate_from_media_tab(): void {

		$media = get_option( 'aiou_settings_media' );

		if ( ! is_array( $media ) || ! isset( $media['login_logo'] ) ) {
			return;
		}

		$login = get_option( 'aiou_settings_login', array() );
		$login = is_array( $login ) ? $login : array();

		if ( ! isset( $login['login_logo'] ) ) {
			$login['login_logo'] = $media['login_logo'];
			update_option( 'aiou_settings_login', $login );
		}

		unset( $media['login_logo'] );
		update_option( 'aiou_settings_media', $media );
	}
}
