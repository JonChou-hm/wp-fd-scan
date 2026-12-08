<?php
/**
 * Currency pairs offered in the Foreign Exchange Rates editor.
 *
 * One list feeds both the native editor and the optional ACF PRO field, so
 * administrators pick a pair from a dropdown instead of typing it. Developers can
 * add or remove pairs with the `cbah_currency_pairs` filter.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBAH_Currency_Pairs {

	/**
	 * Currency codes and their names.
	 *
	 * @return array<string,string>
	 */
	private static function get_currencies() {
		return array(
			'NGN' => __( 'Nigerian Naira', 'spindle-market-research' ),
			'USD' => __( 'US Dollar', 'spindle-market-research' ),
			'EUR' => __( 'Euro', 'spindle-market-research' ),
			'GBP' => __( 'British Pound', 'spindle-market-research' ),
			'CNY' => __( 'Chinese Yuan', 'spindle-market-research' ),
			'JPY' => __( 'Japanese Yen', 'spindle-market-research' ),
			'CAD' => __( 'Canadian Dollar', 'spindle-market-research' ),
			'AUD' => __( 'Australian Dollar', 'spindle-market-research' ),
			'CHF' => __( 'Swiss Franc', 'spindle-market-research' ),
			'AED' => __( 'UAE Dirham', 'spindle-market-research' ),
			'INR' => __( 'Indian Rupee', 'spindle-market-research' ),
			'ZAR' => __( 'South African Rand', 'spindle-market-research' ),
			'GHS' => __( 'Ghanaian Cedi', 'spindle-market-research' ),
			'KES' => __( 'Kenyan Shilling', 'spindle-market-research' ),
			'XOF' => __( 'West African CFA Franc', 'spindle-market-research' ),
		);
	}

	/**
	 * Pairs as array( base, quote ), most-used first.
	 *
	 * @return array[]
	 */
	private static function get_default_pairs() {
		$pairs = array();
		foreach ( array( 'USD', 'EUR', 'GBP', 'CNY', 'JPY', 'CAD', 'AUD', 'CHF', 'AED', 'INR', 'ZAR', 'GHS', 'KES', 'XOF' ) as $base ) {
			$pairs[] = array( $base, 'NGN' );
		}
		// Major cross rates for context beside the naira rates.
		$pairs[] = array( 'EUR', 'USD' );
		$pairs[] = array( 'GBP', 'USD' );
		$pairs[] = array( 'USD', 'JPY' );
		$pairs[] = array( 'USD', 'CNY' );

		return $pairs;
	}

	/**
	 * Dropdown choices: pair code => readable label.
	 *
	 * @return array<string,string>
	 */
	public static function get_choices() {
		$currencies = self::get_currencies();
		$choices    = array();

		foreach ( self::get_default_pairs() as $pair ) {
			$choices[ $pair[0] . '/' . $pair[1] ] = $pair[0] . '/' . $pair[1] . ' — ' . $currencies[ $pair[0] ] . ' / ' . $currencies[ $pair[1] ];
		}

		/**
		 * Filters the currency pairs shown in the Foreign Exchange Rates dropdown.
		 *
		 * @param array<string,string> $choices Pair code (for example "USD/NGN") => label.
		 */
		$choices = apply_filters( 'cbah_currency_pairs', $choices );

		$valid = array();
		foreach ( (array) $choices as $code => $label ) {
			$code = strtoupper( trim( (string) $code ) );
			if ( preg_match( '#^[A-Z]{3}/[A-Z]{3}$#', $code ) ) {
				$valid[ $code ] = (string) $label;
			}
		}

		return $valid;
	}
}
