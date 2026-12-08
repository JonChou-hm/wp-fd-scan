<?php
/**
 * Catalog limits: products per search_catalog and storefront cards (options + filters).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Catalog_Config
 */
class Kinedio_Catalog_Config {

	const SEARCH_LIMIT_MIN     = 1;
	const SEARCH_LIMIT_MAX     = 12;
	const STOREFRONT_CARDS_MIN = 1;
	const STOREFRONT_CARDS_ABS = 6;

	/**
	 * Maximum number of products returned by each search_catalog (admin default + hard cap of 12).
	 *
	 * @return int
	 */
	public static function get_search_limit() {
		$v = (int) get_option( 'kinedio_search_catalog_limit', 3 );
		$v = max( self::SEARCH_LIMIT_MIN, min( self::SEARCH_LIMIT_MAX, $v ) );
		$v = (int) apply_filters( 'kinedio_search_catalog_limit', $v );
		return max( self::SEARCH_LIMIT_MIN, min( self::SEARCH_LIMIT_MAX, $v ) );
	}

	/**
	 * How many product cards to show in the UI (≤ search limit, hard cap 6).
	 *
	 * @return int
	 */
	public static function get_cards_max() {
		$v = (int) get_option( 'kinedio_storefront_cards_max', 3 );
		$v = max( self::STOREFRONT_CARDS_MIN, min( self::STOREFRONT_CARDS_ABS, $v ) );
		$v = min( $v, self::get_search_limit() );
		$v = (int) apply_filters( 'kinedio_cards_max', $v );
		return max( self::STOREFRONT_CARDS_MIN, min( self::STOREFRONT_CARDS_ABS, min( $v, self::get_search_limit() ) ) );
	}

	/**
	 * After saving options: ensure cards ≤ search limit.
	 *
	 * @return void
	 */
	public static function repair_cards_vs_limit() {
		$lim   = self::get_search_limit();
		$cards = (int) get_option( 'kinedio_storefront_cards_max', 3 );
		$cards = max( self::STOREFRONT_CARDS_MIN, min( self::STOREFRONT_CARDS_ABS, $cards ) );
		if ( $cards > $lim ) {
			update_option( 'kinedio_storefront_cards_max', $lim, false );
		}
	}

	/**
	 * Whether the store runs in catalog-only mode (no online checkout).
	 *
	 * @return bool
	 */
	public static function is_catalog_only_mode() {
		return (bool) get_option( 'kinedio_catalog_only_mode', false );
	}

	/**
	 * Whether catalog tool payloads should include in_stock (actionable when checkout is enabled).
	 *
	 * @return bool
	 */
	public static function expose_stock_in_tool_payloads() {
		$expose = ! self::is_catalog_only_mode();
		return (bool) apply_filters( 'kinedio_expose_stock_in_tool_payloads', $expose );
	}
}
