<?php
/**
 * Login Page module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\LoginPage;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Login Page: everything about wp-login.php in one tab --
 *
 * - **Logo** (the Login Logo module's section, moved here from Media);
 * - **Background** (`Background`): a background color and/or image;
 * - **Elements & Behavior** (`Elements`): page title, a message above the
 *   form, which links show, "Remember Me" default, redirects;
 * - **texts** for the login, registration, lost-password, and
 *   reset-password screens (`Texts`): every label, button, link, and
 *   message.
 *
 * Pro adds a "Design" section (premade templates, color palette, side
 * image) to this same tab; its templates use the Background section's
 * color and image.
 */
final class Module implements ModuleInterface {

	public const TAB = 'login';

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'login_page';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		self::register_tab( $settings );
		$this->register_preview( $settings );
		$this->register_background( $settings );
		$this->register_elements( $settings );
		$this->register_texts( $settings );

		( new Background() )->register();
		( new Texts() )->register();
		( new Elements() )->register();
	}

	/**
	 * Register the tab (first registration wins, so the Login Logo module
	 * can call this too, whichever boots first).
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	public static function register_tab( SettingsRegistry $settings ): void {
		$settings->add_tab(
			self::TAB,
			__( 'Login Page', 'all-in-one-utilities' ),
			__( 'Customize wp-login.php: the logo, background, every label, button, and message on the login, registration, and password screens, and which links are shown.', 'all-in-one-utilities' ),
			27
		);
	}

	/**
	 * The "Preview login page" button.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_preview( SettingsRegistry $settings ): void {

		$settings->add_section(
			self::TAB,
			'login_preview',
			__( 'Preview', 'all-in-one-utilities' ),
			__( 'Save your changes, then open the login page in a new tab to see them. You stay logged in -- WordPress still shows the login form.', 'all-in-one-utilities' ),
			1
		);

		$screens = array(
			'login'        => __( 'Login', 'all-in-one-utilities' ),
			'register'     => __( 'Registration', 'all-in-one-utilities' ),
			'lostpassword' => __( 'Lost password', 'all-in-one-utilities' ),
		);

		$priority = 10;

		foreach ( $screens as $action => $label ) {
			$settings->add_field(
				self::TAB,
				'login_preview',
				new Field(
					'preview_' . $action,
					$label,
					'button_link',
					'',
					array(
						'url'          => 'login' === $action ? wp_login_url() : add_query_arg( 'action', $action, wp_login_url() ),
						'button_label' => __( 'Open preview', 'all-in-one-utilities' ),
						'new_tab'      => true,
					),
					null, // sanitize.
					null, // doc.
					$priority
				)
			);
			$priority += 10;
		}
	}

	/**
	 * Background.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_background( SettingsRegistry $settings ): void {

		$settings->add_section(
			self::TAB,
			Background::SECTION,
			__( 'Background', 'all-in-one-utilities' ),
			__( 'Give the login page your own background color or image.', 'all-in-one-utilities' ),
			12
		);

		$settings->add_field(
			self::TAB,
			Background::SECTION,
			new Field(
				'color',
				__( 'Background color', 'all-in-one-utilities' ),
				'color',
				'',
				array( 'description' => __( 'Leave empty for WordPress\'s light gray.', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);

		$settings->add_field(
			self::TAB,
			Background::SECTION,
			new Field(
				'image',
				__( 'Background image', 'all-in-one-utilities' ),
				'media',
				0,
				array( 'description' => __( 'Shown behind the login form. A large, calm image (1920 pixels wide or more) works best.', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				20
			)
		);

		$settings->add_field(
			self::TAB,
			Background::SECTION,
			new Field(
				'style',
				__( 'Image layout', 'all-in-one-utilities' ),
				'select',
				'cover',
				array( 'choices' => Background::style_choices() ),
				null, // sanitize.
				null, // doc.
				30
			)
		);
	}

	/**
	 * Elements & Behavior.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_elements( SettingsRegistry $settings ): void {

		$section = 'login_elements';

		$settings->add_section(
			self::TAB,
			$section,
			__( 'Elements & Behavior', 'all-in-one-utilities' ),
			__( 'Choose what the login page shows and where users go after logging in or out.', 'all-in-one-utilities' ),
			20
		);

		$fields = array(
			new Field(
				'page_title',
				__( 'Browser tab title', 'all-in-one-utilities' ),
				'text',
				'',
				array(
					'placeholder' => __( 'Log In ‹ {site_name} — WordPress', 'all-in-one-utilities' ),
					'description' => __( 'Leave empty for WordPress\'s own title. {site_name} is replaced with your site name.', 'all-in-one-utilities' ),
				),
				null, // sanitize.
				null, // doc.
				10
			),
			new Field(
				'login_message',
				__( 'Message above the login form', 'all-in-one-utilities' ),
				'textarea',
				'',
				array(
					'rows'        => 3,
					'description' => __( 'For example, a welcome note or support contact. Shown on the login screen only; leave empty for none.', 'all-in-one-utilities' ),
				),
				null, // sanitize.
				null, // doc.
				20
			),
			new Field(
				'hide_back_to_site',
				__( '"Go to site" link', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Hide the "← Go to site" link', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				30
			),
			new Field(
				'hide_lost_password_link',
				__( '"Lost your password?" link', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Hide the "Lost your password?" link', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				40
			),
			new Field(
				'hide_register_link',
				__( '"Register" link', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Hide the "Register" link', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Hiding the "Register" link', 'all-in-one-utilities' ),
					__( 'Only hides the link. To stop people registering, untick "Anyone can register" in Settings → General.', 'all-in-one-utilities' )
				),
				50
			),
			new Field(
				'hide_privacy_link',
				__( 'Privacy policy link', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Hide the privacy policy link', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				60
			),
			new Field(
				'hide_language_switcher',
				__( 'Language switcher', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Hide the language dropdown', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				70
			),
			new Field(
				'remember_me_checked',
				__( '"Remember Me"', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Tick "Remember Me" by default', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				80
			),
			new Field(
				'login_redirect',
				__( 'After logging in, go to', 'all-in-one-utilities' ),
				'text',
				'',
				array(
					'placeholder' => admin_url(),
					'description' => __( 'A page on this site. Leave empty for WordPress\'s default (the dashboard, or the page the user was trying to open).', 'all-in-one-utilities' ),
				),
				static function ( $value ): string {
					return esc_url_raw( trim( (string) $value ) );
				},
				null, // doc.
				90
			),
			new Field(
				'logout_redirect',
				__( 'After logging out, go to', 'all-in-one-utilities' ),
				'text',
				'',
				array(
					'placeholder' => home_url( '/' ),
					'description' => __( 'A page on this site. Leave empty to show the login page again.', 'all-in-one-utilities' ),
				),
				static function ( $value ): string {
					return esc_url_raw( trim( (string) $value ) );
				},
				null, // doc.
				100
			),
		);

		foreach ( $fields as $field ) {
			$settings->add_field( self::TAB, $section, $field );
		}
	}

	/**
	 * One section per wp-login.php screen, plus the shared links.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_texts( SettingsRegistry $settings ): void {

		$priority = 30;

		foreach ( Texts::definitions() as $section => $definition ) {

			$settings->add_section( self::TAB, $section, $definition['label'], $definition['description'], $priority );
			$priority += 10;

			$field_priority = 10;

			foreach ( $definition['fields'] as $field_id => $field ) {

				$settings->add_field(
					self::TAB,
					$section,
					new Field(
						$field_id,
						$field[2],
						'text',
						'',
						array(
							'placeholder' => self::wordpress_default( $field[0], $field[1] ),
							'description' => 'back_to_site' === $field_id ? __( 'Use {site_name} for your site name.', 'all-in-one-utilities' ) : '',
						),
						null, // sanitize.
						null, // doc.
						$field_priority
					)
				);

				$field_priority += 10;
			}
		}
	}

	/**
	 * WordPress's own wording for a string, in the site's language, for
	 * use as a field placeholder.
	 *
	 * @param string      $text    Original English string.
	 * @param string|null $context Gettext context.
	 * @return string
	 */
	private static function wordpress_default( string $text, ?string $context ): string {

		// phpcs:disable WordPress.WP.I18n -- deliberately looking up core's own strings (domain 'default') by their msgid, to show what each field replaces.
		$translated = null === $context ? translate( $text, 'default' ) : translate_with_gettext_context( $text, $context, 'default' );
		// phpcs:enable

		return str_replace( '%s', '{site_name}', html_entity_decode( $translated, ENT_QUOTES, 'UTF-8' ) );
	}
}
