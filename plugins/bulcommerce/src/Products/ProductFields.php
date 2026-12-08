<?php
/**
 * The fields BulCommerce needs from a product, and the one rule for reading and writing them.
 *
 * Two screens set the same four things - the bulk product screen edits fifty at a time, the CSV
 * transfer does thousands - and a second copy of "what counts as a number" or "which VAT rates are
 * allowed" would drift from the first. Both read this.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Products;

use BulCommerce\Documents\OrderLines;
use BulCommerce\Settings;

final class ProductFields {

	/** The measurements, in the order a shop reads them. */
	public const SIZES = array( 'weight', 'length', 'width', 'height' );

	/**
	 * A number as WooCommerce stores it, '' to clear the field, or null when it is not a number at all.
	 *
	 * A comma is taken for a decimal point, because that is how it is typed on a Bulgarian keyboard, and
	 * a negative is not a size.
	 */
	public static function number( string $value ): ?string {
		$value = trim( str_replace( ',', '.', $value ) );
		if ( '' === $value ) {
			return '';
		}
		if ( ! is_numeric( $value ) || (float) $value < 0 ) {
			return null;
		}
		return wc_format_decimal( $value, false, true );
	}

	/**
	 * Whether a VAT rate is one the shop offers. array_key_exists, not a strict search: the choices are
	 * keyed by the rate, and PHP keys a numeric string as an integer, so looking strictly for '9' among
	 * 20, 9 and 0 finds nothing.
	 */
	public static function known_rate( string $rate ): bool {
		return '' === $rate || array_key_exists( $rate, Settings::rate_choices() );
	}

	/** Whether the VAT rate is asked for at all: with WooCommerce's own tax on, it is not ours to set. */
	public static function vat_in_use(): bool {
		return function_exists( 'wc_tax_enabled' ) && ! wc_tax_enabled() && Settings::documents_enabled();
	}

	/**
	 * Put the given fields on a product, without saving it.
	 *
	 * Only keys that are present are touched, so a file with no "height" column leaves the heights
	 * alone. A value that is not a number leaves its field exactly as it was and is counted instead: a
	 * typo in one cell must not empty a weight that was right.
	 *
	 * @param array<string,mixed> $fields weight, length, width, height, vat
	 * @return array{changed:bool,bad:int}
	 */
	public static function apply( \WC_Product $product, array $fields ): array {
		$changed = false;
		$bad     = 0;

		foreach ( self::SIZES as $field ) {
			if ( ! array_key_exists( $field, $fields ) ) {
				continue;
			}
			$value = is_scalar( $fields[ $field ] ) ? self::number( sanitize_text_field( (string) $fields[ $field ] ) ) : null;
			if ( null === $value ) {
				++$bad;
				continue;
			}
			$was = (string) $product->{'get_' . $field}( 'edit' );
			if ( $was !== $value ) {
				$product->{'set_' . $field}( $value );
				$changed = true;
			}
		}

		if ( self::vat_in_use() && array_key_exists( 'vat', $fields ) ) {
			$rate = is_scalar( $fields['vat'] ) ? sanitize_text_field( (string) $fields['vat'] ) : '';
			$was  = (string) $product->get_meta( OrderLines::PRODUCT_RATE_META );
			if ( ! is_scalar( $fields['vat'] ) || ! self::known_rate( $rate ) ) {
				++$bad;
			} elseif ( $was !== $rate ) {
				if ( '' === $rate ) {
					$product->delete_meta_data( OrderLines::PRODUCT_RATE_META );
				} else {
					$product->update_meta_data( OrderLines::PRODUCT_RATE_META, $rate );
				}
				$changed = true;
			}
		}

		return array( 'changed' => $changed, 'bad' => $bad );
	}

	/**
	 * What the fields are now, as they go into a file: the product's own values, never a variation's
	 * inherited ones, so a file that is exported and imported back changes nothing.
	 *
	 * @return array<string,string>
	 */
	public static function read( \WC_Product $product ): array {
		$out = array();
		foreach ( self::SIZES as $field ) {
			$out[ $field ] = (string) $product->{'get_' . $field}( 'edit' );
		}
		$out['vat'] = (string) $product->get_meta( OrderLines::PRODUCT_RATE_META );
		return $out;
	}
}
