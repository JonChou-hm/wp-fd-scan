<?php
/**
 * Where a courier's FluentCart settings are kept.
 *
 * The courier's account - the user name, the password, the sender address - stays in BulCommerce, in
 * one place, because the same account prints the waybills. What belongs to the shop's delivery, and so
 * changes from shop to shop, is kept where a FluentCart merchant goes looking for it: FluentCart's own
 * carrier screen, in FluentCart's own settings store.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

final class CarrierSettings extends \FluentCart\App\Modules\Shipping\Carriers\Core\BaseCarrierSettings {

	public function __construct( private string $courier_id ) {
		// The name is FluentCart's, declared on the class this one extends; renaming it here would simply
		// leave its own property unset and every setting at its default.
		$this->metaKey = 'fluent_cart_carrier_settings_bulcom_' . $courier_id; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- FluentCart's own property name.
	}

	/**
	 * Off until the merchant turns it on: a courier whose account is filled in for WooCommerce must not
	 * start pricing a FluentCart checkout by itself.
	 *
	 * @return array<string,string>
	 */
	public function getDefaults(): array {
		return array(
			'is_active'   => 'no',
			'live_price'  => 'yes',
			'to_office'   => 'yes',
			'to_address'  => 'yes',
			'to_locker'   => 'yes',
			'price_table' => '',
			'free_over'   => '',
		);
	}

	public function yes( string $key ): bool {
		return 'yes' === (string) $this->get( $key );
	}

	public function text( string $key ): string {
		return trim( (string) $this->get( $key ) );
	}

	/**
	 * The price table as the merchant typed it.
	 *
	 * FluentCart's carrier settings render one line per field, so the table is typed on one line with
	 * semicolons ("3=4.90; 10=6.90") and turned back into the lines PriceTable reads. A merchant who
	 * pastes real lines in is understood too.
	 */
	public function table_definition(): string {
		return str_replace( ';', "\n", $this->text( 'price_table' ) );
	}
}
