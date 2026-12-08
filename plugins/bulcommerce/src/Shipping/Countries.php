<?php
/**
 * ISO 3166-1 country codes of Europe (alpha-2 ↔ alpha-3), for couriers that
 * deliver abroad.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Countries {

	private const ALPHA3 = array(
		'AT' => 'AUT', 'BE' => 'BEL', 'BG' => 'BGR', 'HR' => 'HRV', 'CY' => 'CYP', 'CZ' => 'CZE', 'DK' => 'DNK',
		'EE' => 'EST', 'FI' => 'FIN', 'FR' => 'FRA', 'DE' => 'DEU', 'GR' => 'GRC', 'HU' => 'HUN', 'IE' => 'IRL',
		'IT' => 'ITA', 'LV' => 'LVA', 'LT' => 'LTU', 'LU' => 'LUX', 'MT' => 'MLT', 'NL' => 'NLD', 'PL' => 'POL',
		'PT' => 'PRT', 'RO' => 'ROU', 'SK' => 'SVK', 'SI' => 'SVN', 'ES' => 'ESP', 'SE' => 'SWE', 'GB' => 'GBR',
		'CH' => 'CHE', 'NO' => 'NOR', 'IS' => 'ISL', 'LI' => 'LIE', 'RS' => 'SRB', 'MK' => 'MKD', 'AL' => 'ALB',
		'ME' => 'MNE', 'BA' => 'BIH', 'XK' => 'XKX', 'MD' => 'MDA', 'UA' => 'UKR', 'TR' => 'TUR',
	); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing

	public static function alpha3( string $alpha2 ): ?string {
		return self::ALPHA3[ strtoupper( $alpha2 ) ] ?? null;
	}

	public static function alpha2( string $alpha3 ): ?string {
		$found = array_search( strtoupper( $alpha3 ), self::ALPHA3, true );
		return false === $found ? null : $found;
	}
}
