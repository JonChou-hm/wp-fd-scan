<?php
/**
 * Country States module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\CountryStates;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after installing and reading the source of My Country States For
 * WooCommerce (https://wordpress.org/plugins/my-country-states-for-woocommerce/)
 * at the user's request. WooCommerce ships no states/provinces for many
 * countries, so customers there type their region by hand; this fills
 * those lists in.
 *
 * A Free feature that only does anything when WooCommerce is active --
 * the brief allows WooCommerce features in Free as long as Free never
 * depends on WooCommerce. Registers its own "WooCommerce" tab on Free's
 * Settings screen, and only while WooCommerce is active. The Woo Add-on
 * adds a per-country state editor on top (hide, rename, add states); see
 * `docs/modules/country-states.md`.
 */
final class Module implements ModuleInterface {

	public const TAB     = 'woocommerce';
	public const SECTION = 'country_states';

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'country_states';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		$this->register_settings( aiou()->settings() );

		( new Feature() )->register();
	}

	/**
	 * Register the "WooCommerce" tab and its "Country States" section.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$settings->add_tab(
			self::TAB,
			__( 'WooCommerce', 'all-in-one-utilities' ),
			__( 'Small fixes for WooCommerce stores. Shown only while WooCommerce is active.', 'all-in-one-utilities' ),
			95
		);

		$settings->add_section(
			self::TAB,
			self::SECTION,
			__( 'Country States', 'all-in-one-utilities' ),
			__( 'WooCommerce has no state or province list for many countries, so customers there type it by hand. This adds the missing lists.', 'all-in-one-utilities' ),
			10
		);

		$settings->add_field(
			self::TAB,
			self::SECTION,
			new Field(
				'enabled',
				__( 'Add missing states', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Show a state/province dropdown at checkout and in addresses for countries WooCommerce has no list for', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Missing states', 'all-in-one-utilities' ),
					__( 'Adds states or provinces for countries such as Afghanistan, Saudi Arabia, the United Arab Emirates, and Russia. Customers pick from a list instead of typing, so shipping zones and tax rates by state work for those countries too.', 'all-in-one-utilities' ),
					__( 'Only countries WooCommerce has no list for are changed. If a later WooCommerce version adds its own list for one of them, WooCommerce\'s list is used instead.', 'all-in-one-utilities' ),
					array(), // examples.
					array( __( 'Orders already placed keep the region text the customer typed.', 'all-in-one-utilities' ) )
				),
				10
			)
		);

		$settings->add_field(
			self::TAB,
			self::SECTION,
			new Field(
				'required',
				__( 'Make the state required', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Customers in these countries must pick a state before they can check out', 'all-in-one-utilities' ),
					'depends_on'   => 'enabled',
				),
				null, // sanitize.
				null, // doc.
				20
			)
		);
	}
}
