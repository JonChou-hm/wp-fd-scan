<?php
/**
 * Add-on "Checkout form": the shop decides which WooCommerce checkout fields the buyer sees, in what
 * order, under what name, and which of them must be filled — for the billing address, the delivery
 * address and the order note. Switched off, WooCommerce's own fields are used, exactly as before:
 * nothing is deleted and every change is taken back by switching it off.
 *
 * The classic checkout takes each address on its own, as WooCommerce builds it.
 *
 * The block checkout is built differently: WooCommerce draws both addresses from one description of
 * the fields (per country), so a field cannot be shown for one address and hidden for the other
 * there. What the two addresses have in common is applied, and always the gentler of the two: a
 * field disappears only when it is hidden for both, and it is asked for only when both ask for it.
 * That way no buyer is ever stopped by a field the shop meant to be optional. The company, the
 * second address line and the telephone have a setting of their own in WooCommerce, used by both
 * checkouts; that setting is followed instead, so the two never disagree.
 *
 * Two fields are left alone: the country (WooCommerce prices the delivery and the VAT by it, and the
 * block checkout refuses to hide it) and the e-mail of the payer (the order confirmation goes there).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Settings;

final class CheckoutForm {

	public const OPTION = 'bulcom_checkout_form';

	/** The groups of the checkout, as WooCommerce names them. */
	public const GROUPS = array( 'billing', 'shipping', 'order' );

	/** The fields of each group, in WooCommerce's own order. */
	private const FIELDS = array(
		'billing'  => array( 'first_name', 'last_name', 'company', 'country', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone', 'email' ),
		'shipping' => array( 'first_name', 'last_name', 'company', 'country', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone' ),
		'order'    => array( 'comments' ),
	);

	/** Neither hidden nor made optional: WooCommerce needs them. */
	public const LOCKED = array( 'billing_country', 'shipping_country', 'billing_email' );

	/** The address fields the compact checkout takes over while it is switched on. */
	private const COMPACT_FIELDS = array( 'country', 'state', 'postcode', 'city', 'address_1', 'address_2' );

	/**
	 * The three fields WooCommerce itself switches on or off for the whole shop
	 * (Settings → Advanced → Checkout fields, and the same on the block checkout).
	 */


	public static function enabled(): bool {
		return Settings::yes( 'checkout_form' );
	}

	/**
	 * Fields another add-on is in charge of while it is on, so this one leaves them alone: the compact
	 * checkout replaces the address with the courier locality and office, so its address fields are
	 * shown locked here and neither reordered, hidden nor made required by the checkout form.
	 *
	 * @return array<int,string> the field keys (billing_… / shipping_…)
	 */
	public static function managed_keys(): array {
		if ( ! class_exists( \BulCommerce\Shipping\Checkout\CompactLayout::class ) || ! \BulCommerce\Shipping\Checkout\CompactLayout::enabled() ) {
			return array();
		}
		$out = array();
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( self::COMPACT_FIELDS as $short ) {
				$out[] = $group . '_' . $short;
			}
		}
		return $out;
	}

	/** True while the checkout form must leave this field to another add-on (the compact checkout). */
	public static function is_managed( string $key ): bool {
		return in_array( $key, self::managed_keys(), true );
	}

	/** The classic checkout asks separately whether the order note is offered at all. */
	public function order_notes_field( $enabled ) {
		return self::enabled() ? self::shown( 'order', 'order_comments' ) : $enabled;
	}

	/* ---------------------------------------------------------------- settings */

	/**
	 * What WooCommerce itself does with a field, before the shop changes anything.
	 *
	 * @return array<string,array{label:string,required:bool,show:bool}>
	 */
	public static function wc_defaults( string $group ): array {
		$out     = array();
		$address = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_default_address_fields() : array();
		foreach ( self::FIELDS[ $group ] ?? array() as $short ) {
			$key         = $group . '_' . $short;
			$field       = $address[ $short ] ?? array();
			$out[ $key ] = array(
				'label'    => (string) ( $field['label'] ?? '' ) ?: self::own_label( $group, $short ),
				'required' => self::default_required( $group, $short, $field ),
				'show'     => self::default_shown( $group, $short ),
			);
		}
		return $out;
	}

	/**
	 * What the field is called on the settings screen when WooCommerce does not describe it in an
	 * address — the e-mail and the note, and any field WooCommerce is hiding for the whole shop.
	 */
	private static function own_label( string $group, string $short ): string {
		return match ( $short ) {
			'email'      => __( 'Email address', 'bulcommerce' ),
			'phone'      => __( 'Phone', 'bulcommerce' ),
			'comments'   => __( 'Order notes', 'bulcommerce' ),
			'first_name' => __( 'First name', 'bulcommerce' ),
			'last_name'  => __( 'Last name', 'bulcommerce' ),
			'company'    => __( 'Company name', 'bulcommerce' ),
			'country'    => __( 'Country / Region', 'bulcommerce' ),
			'address_1'  => __( 'Street address', 'bulcommerce' ),
			'address_2'  => __( 'Apartment, suite, etc.', 'bulcommerce' ),
			'city'       => __( 'Town / City', 'bulcommerce' ),
			'state'      => __( 'Region', 'bulcommerce' ),
			'postcode'   => __( 'Postcode', 'bulcommerce' ),
			default      => $short,
		};
	}

	/** @param array<string,mixed> $field */
	private static function default_required( string $group, string $short, array $field ): bool {
		if ( 'billing_email' === $group . '_' . $short ) {
			return true;
		}
		if ( 'order' === $group ) {
			return false;
		}
		if ( isset( CheckoutFormHooks::WC_OPTIONS[ $short ] ) ) {
			return 'required' === self::wc_visibility( $short );
		}
		return (bool) ( $field['required'] ?? false );
	}

	private static function default_shown( string $group, string $short ): bool {
		if ( isset( CheckoutFormHooks::WC_OPTIONS[ $short ] ) ) {
			return 'hidden' !== self::wc_visibility( $short );
		}
		if ( 'order' === $group ) {
			return 'yes' === get_option( 'woocommerce_enable_order_comments', 'yes' );
		}
		return true;
	}

	/** WooCommerce's own choice for the company, the second address line and the telephone. */
	private static function wc_visibility( string $short ): string {
		$stored = (string) get_option( CheckoutFormHooks::WC_OPTIONS[ $short ] ?? '', '' );
		if ( in_array( $stored, array( 'hidden', 'optional', 'required' ), true ) ) {
			return $stored;
		}
		return 'phone' === $short ? 'required' : 'optional';
	}

	/**
	 * The shop's own list for a group: what it saved, then every field it has not seen yet, in
	 * WooCommerce's order. Switched off, this is WooCommerce's own form.
	 *
	 * @return array<int,array{key:string,show:string,required:string,label:string}>
	 */
	public static function group( string $group ): array {
		$defaults = self::wc_defaults( $group );
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) && is_array( $stored[ $group ] ?? null ) ? $stored[ $group ] : array();
		$out      = array();
		$seen     = array();
		foreach ( $stored as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key = (string) ( $row['key'] ?? '' );
			if ( ! isset( $defaults[ $key ] ) || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			// A field another add-on runs (the compact checkout) is shown as it is, never hidden here.
			$fixed        = in_array( $key, self::LOCKED, true ) || self::is_managed( $key );
			$out[]        = array(
				'key'      => $key,
				'show'     => $fixed || 'yes' === ( $row['show'] ?? '' ) ? 'yes' : 'no',
				'required' => in_array( $key, self::LOCKED, true ) || ( ! self::is_managed( $key ) && 'yes' === ( $row['required'] ?? '' ) ) ? 'yes' : 'no',
				'label'    => self::is_managed( $key ) ? '' : (string) ( $row['label'] ?? '' ),
			);
		}
		foreach ( $defaults as $key => $default ) {
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$out[] = array(
				'key'      => $key,
				'show'     => $default['show'] ? 'yes' : 'no',
				'required' => $default['required'] ? 'yes' : 'no',
				'label'    => '',
			);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $input  the posted form: order[group][] and fields[group][key][…]
	 */
	public static function save( array $input ): void {
		$existing = get_option( self::OPTION, array() );
		$existing = is_array( $existing ) ? $existing : array();
		$saved    = array();
		foreach ( self::GROUPS as $group ) {
			$defaults = self::wc_defaults( $group );
			$order    = array_map( 'strval', (array) ( $input['order'][ $group ] ?? array() ) );
			$fields   = is_array( $input['fields'][ $group ] ?? null ) ? $input['fields'][ $group ] : array();
			$rows     = array();
			$seen     = array();
			foreach ( $order as $key ) {
				if ( ! isset( $defaults[ $key ] ) || isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				// A field the compact checkout runs is locked in the form, so its inputs are not posted:
				// what the shop set before it turned that add-on on is kept, ready for when it turns it off.
				if ( self::is_managed( $key ) ) {
					// No row saved before (the compact checkout was on from the start): fall back to
					// WooCommerce's own default for the field, not a flat "shown, not required" — or
					// state / postcode / city would silently become optional once compact is off again.
					$wc     = $defaults[ $key ] ?? array( 'show' => true, 'required' => false );
					$rows[] = self::stored_row( $existing, $group, $key ) ?? array(
						'key'      => $key,
						'show'     => ! empty( $wc['show'] ) ? 'yes' : 'no',
						'required' => ! empty( $wc['required'] ) ? 'yes' : 'no',
						'label'    => '',
					);
					continue;
				}
				$row    = is_array( $fields[ $key ] ?? null ) ? $fields[ $key ] : array();
				$locked = in_array( $key, self::LOCKED, true );
				$rows[] = array(
					'key'      => $key,
					'show'     => $locked || Settings::ticked( $row['show'] ?? '' ) ? 'yes' : 'no',
					'required' => $locked || Settings::ticked( $row['required'] ?? '' ) ? 'yes' : 'no',
					'label'    => mb_substr( trim( sanitize_text_field( (string) ( $row['label'] ?? '' ) ) ), 0, 60 ),
				);
			}
			$saved[ $group ] = $rows;
		}
		update_option( self::OPTION, $saved, false );
	}

	/**
	 * A field's row as it was saved before, or null when there is none.
	 *
	 * @param array<string,mixed> $existing
	 * @return array{key:string,show:string,required:string,label:string}|null
	 */
	private static function stored_row( array $existing, string $group, string $key ): ?array {
		foreach ( (array) ( $existing[ $group ] ?? array() ) as $row ) {
			if ( is_array( $row ) && ( $row['key'] ?? '' ) === $key ) {
				return array(
					'key'      => $key,
					'show'     => 'no' === ( $row['show'] ?? '' ) ? 'no' : 'yes',
					'required' => 'yes' === ( $row['required'] ?? '' ) ? 'yes' : 'no',
					'label'    => (string) ( $row['label'] ?? '' ),
				);
			}
		}
		return null;
	}

	/* ------------------------------------------------------------ the checkout */

	/**
	 * The classic checkout: each address exactly as the shop set it.
	 *
	 * @param mixed $fields
	 * @return mixed
	 */
	public function classic_fields( $fields ) {
		// Only the shop's front — never a wp-admin screen that happens to read the checkout fields.
		if ( ! self::enabled() || is_admin() || ! is_array( $fields ) ) {
			return $fields;
		}
		foreach ( self::GROUPS as $group ) {
			if ( ! isset( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
				continue;
			}
			$position = 0;
			foreach ( self::group( $group ) as $row ) {
				$key = $row['key'];
				if ( ! isset( $fields[ $group ][ $key ] ) || self::is_managed( $key ) ) {
					continue; // the compact checkout runs this field: left as it built it
				}
				$position += 10;
				if ( 'yes' !== $row['show'] ) {
					unset( $fields[ $group ][ $key ] );
					continue;
				}
				$fields[ $group ][ $key ]['priority'] = $position;
				if ( '' !== $row['label'] ) {
					$fields[ $group ][ $key ]['label'] = $row['label'];
				}
				if ( ! in_array( $key, self::LOCKED, true ) ) {
					$fields[ $group ][ $key ]['required'] = 'yes' === $row['required'];
				}
			}
		}
		return $fields;
	}

	/**
	 * What the shop changed, for the block checkout: one description for both addresses, and always
	 * the gentler of the two, so a buyer is never stopped by a field meant to be optional.
	 *
	 * Only what differs from WooCommerce is written, so every country keeps its own labels and rules
	 * for the fields the shop did not touch.
	 *
	 * @return array<string,array{label?:string,required?:bool,hidden?:bool,priority?:int}>
	 */
	public static function block_changes(): array {
		$rows = array();
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$defaults = self::wc_defaults( $group );
			$position = 0;
			foreach ( self::group( $group ) as $row ) {
				$position += 10;
				$short = substr( $row['key'], strlen( $group ) + 1 );
				if ( in_array( $row['key'], self::LOCKED, true ) || self::is_managed( $row['key'] ) ) {
					continue; // a field left alone, or one the compact checkout runs
				}
				$rows[ $short ][] = array(
					'hidden'   => 'yes' !== $row['show'],
					'required' => 'yes' === $row['required'],
					'label'    => $row['label'],
					'priority' => $position,
					'default'  => $defaults[ $row['key'] ] ?? array( 'label' => '', 'required' => false, 'show' => true ),
					// WooCommerce's own setting says whether these three are shown and asked for;
					// here only where they stand and what they are called is written.
					'wc'       => isset( CheckoutFormHooks::WC_OPTIONS[ $short ] ),
				);
			}
		}
		$out = array();
		foreach ( $rows as $short => $both ) {
			$change   = array();
			$default  = $both[0]['default'];
			$hidden   = array_reduce( $both, static fn( $carry, $one ) => $carry && $one['hidden'], true );
			$required = array_reduce( $both, static fn( $carry, $one ) => $carry && $one['required'], true );
			$label    = '';
			foreach ( $both as $one ) {
				$label = '' !== $one['label'] ? $one['label'] : $label;
			}
			if ( empty( $both[0]['wc'] ) ) {
				if ( $hidden ) {
					// A hidden field must never stay required, or a country's own locale could keep it
					// required-and-hidden and the block checkout could not be submitted there.
					$change['hidden']   = true;
					$change['required'] = false;
				} elseif ( $required !== (bool) $default['required'] ) {
					$change['required'] = $required;
				}
			}
			if ( '' !== $label ) {
				$change['label'] = $label;
			}
			$change['priority'] = (int) $both[0]['priority'];
			$out[ $short ]      = $change;
		}
		return self::drop_unchanged_order( $out );
	}

	/**
	 * The order is only written when the shop actually moved a field: otherwise every country would
	 * lose the order WooCommerce gives it.
	 *
	 * @param array<string,array<string,mixed>> $changes
	 * @return array<string,array<string,mixed>>
	 */
	private static function drop_unchanged_order( array $changes ): array {
		$order   = array_keys( $changes );
		$natural = array_values( array_filter( self::FIELDS['billing'], static fn( $short ) => in_array( $short, $order, true ) ) );
		if ( $order === $natural ) {
			foreach ( $changes as $short => $change ) {
				unset( $changes[ $short ]['priority'] );
			}
		}
		return array_filter( $changes, static fn( $change ) => array() !== $change );
	}

	/**
	 * The block checkout reads the fields per country: the shop's changes are written into every
	 * country it sells to, so the form the buyer sees and the checks the order goes through agree.
	 *
	 * @param mixed $locales
	 * @return mixed
	 */
	public function country_locale( $locales ) {
		// The block checkout reads this on the front (page render) and the Store API validates on REST;
		// wp-admin reads it too (order editing, the shipping-zone editor, the block editor), and there
		// the shop's checkout form must not change a thing — only the buyer's checkout is shaped here.
		if ( ! self::enabled() || is_admin() || ! is_array( $locales ) ) {
			return $locales;
		}
		$changes = self::block_changes();
		if ( ! $changes ) {
			return $locales;
		}
		// A country WooCommerce has no rules of its own for is not in the list yet: the shop's changes
		// have to reach it too, or the block checkout would draw the form differently there.
		$countries = function_exists( 'WC' ) && WC()->countries
			? array_keys( array_merge( (array) WC()->countries->get_allowed_countries(), (array) WC()->countries->get_shipping_countries() ) )
			: array();
		foreach ( array_unique( array_merge( array_keys( $locales ), $countries ) ) as $country ) {
			if ( 'default' === $country ) {
				continue;
			}
			$locale = is_array( $locales[ $country ] ?? null ) ? $locales[ $country ] : array();
			foreach ( $changes as $short => $change ) {
				$locale[ $short ] = array_merge( is_array( $locale[ $short ] ?? null ) ? $locale[ $short ] : array(), $change );
			}
			$locales[ $country ] = $locale;
		}
		return $locales;
	}

	/**
	 * The company, the second address line and the telephone: WooCommerce's own setting, answered
	 * from the shop's list so both checkouts agree. Hidden for both addresses hides it; asked for by
	 * both asks for it; anything else leaves it optional.
	 *
	 * @param mixed $pre
	 * @return mixed
	 */
	public static function visibility_option( string $short, $value ) {
		// The shop's own list is read from WooCommerce's setting for these three fields: while it is
		// being read, WooCommerce's stored answer is given, or the two would call each other forever.
		// On the admin screens WooCommerce keeps showing what the merchant set there.
		// Only the shop's front reads these three the way we mean: the front-end checkout and the
		// front-facing WC-AJAX and Store API (none of them wp-admin). In wp-admin — including its
		// admin-ajax — WooCommerce keeps showing exactly what the merchant set on its own screens.
		// address_2 is one of the fields the compact checkout runs: while it is on, leave WooCommerce's own.
		if ( ! self::enabled() || self::$reading || is_admin() || self::is_managed( 'billing_' . $short ) ) {
			return $value;
		}
		self::$reading = true;
		try {
			return self::answer_visibility( $short, $value );
		} finally {
			self::$reading = false;
		}
	}

	/** True while the shop's list is being built out of WooCommerce's own settings. */
	private static bool $reading = false;

	/**
	 * @param mixed $pre
	 * @return mixed
	 */
	private static function answer_visibility( string $short, $value ) {
		$hidden   = true;
		$required = true;
		$found    = false;
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( self::group( $group ) as $row ) {
				if ( $row['key'] !== $group . '_' . $short ) {
					continue;
				}
				$found    = true;
				$hidden   = $hidden && 'yes' !== $row['show'];
				$required = $required && 'yes' === $row['required'];
			}
		}
		if ( ! $found ) {
			return $value;
		}
		return $hidden ? 'hidden' : ( $required ? 'required' : 'optional' );
	}

	/** Is this field shown to the buyer? */
	public static function shown( string $group, string $key ): bool {
		foreach ( self::group( $group ) as $row ) {
			if ( $row['key'] === $key ) {
				return 'yes' === $row['show'];
			}
		}
		return true;
	}

	/**
	 * The order note has no setting of its own on the block checkout: when the shop hides it, it is
	 * taken out of the page with a rule of two lines.
	 */
	public function assets(): void {
		if ( ! self::enabled() || is_admin() || ! function_exists( 'is_checkout' ) || ! is_checkout() || self::shown( 'order', 'order_comments' ) ) {
			return;
		}
		wp_register_style( 'bulcom-checkout-form', false, array(), BULCOMMERCE_VERSION );
		wp_enqueue_style( 'bulcom-checkout-form' );
		wp_add_inline_style( 'bulcom-checkout-form', '.wc-block-checkout__order-notes{display:none}' );
	}
}
