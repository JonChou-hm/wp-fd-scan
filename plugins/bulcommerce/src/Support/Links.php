<?php
/**
 * Where BulCommerce lives: its maker's site, the product page and the ways to reach support.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Support;

final class Links {

	public const AUTHOR         = 'wpsupporting';
	public const HOME           = 'https://wpsupporting.com/';
	public const PRODUCT        = 'https://wpsupporting.com/store/bulcommerce';
	public const CONTACT        = 'https://wpsupporting.com/contact';
	public const SUPPORT_POLICY = 'https://wpsupporting.com/support-policy';
	public const ACCOUNT        = 'https://wpsupporting.com/account';
	public const EMAIL          = 'info@wpsupporting.com';

	/**
	 * Links under the plugin's name on the Plugins screen.
	 *
	 * @param string[] $meta
	 * @return string[]
	 */
	public static function row_meta( $meta, $file ): array {
		$meta = (array) $meta;
		if ( plugin_basename( BULCOMMERCE_FILE ) !== $file ) {
			return $meta;
		}
		$meta[] = self::anchor( self::PRODUCT, __( 'Product page', 'bulcommerce' ) );
		$meta[] = self::anchor( self::CONTACT, __( 'Support', 'bulcommerce' ) );
		return $meta;
	}

	private static function anchor( string $url, string $text ): string {
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>';
	}
}
