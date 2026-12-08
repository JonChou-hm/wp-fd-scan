<?php
/**
 * What the store's owner chose, and a few counters.
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Opnet_Settings {

	const OPTION = 'opnet_settings';
	const STATS  = 'opnet_stats';

	/** At most this many kinds of product, as the network reads a join file. */
	const MAX_CATEGORIES = 5;

	/**
	 * The settings, with every field present.
	 *
	 * @return array{listed:bool,name:string,categories:string[],sign:bool,network:string}
	 */
	public static function get() {
		$saved = get_option( self::OPTION );
		$saved = is_array( $saved ) ? $saved : array();
		$known = self::categories();
		$mine  = array();
		foreach ( (array) ( $saved['categories'] ?? array() ) as $slug ) {
			if ( is_string( $slug ) && isset( $known[ $slug ] ) ) {
				$mine[] = $slug;
			}
		}
		return array(
			'listed'     => ! isset( $saved['listed'] ) || (bool) $saved['listed'],
			'name'       => isset( $saved['name'] ) && is_string( $saved['name'] ) ? $saved['name'] : '',
			'categories' => array_slice( array_values( array_unique( $mine ) ), 0, self::MAX_CATEGORIES ),
			'sign'       => ! isset( $saved['sign'] ) || (bool) $saved['sign'],
			// The owner may name another network; left empty, it is 0cean's own address.
			'network'    => isset( $saved['network'] ) && is_string( $saved['network'] ) && '' !== $saved['network'] ? $saved['network'] : OPNET_NETWORK,
		);
	}

	/** The network's address as the owner gave it: empty when they gave none, and then 0cean's own address is used. */
	public static function network_given() {
		$saved = get_option( self::OPTION );
		$given = is_array( $saved ) && isset( $saved['network'] ) && is_string( $saved['network'] ) ? $saved['network'] : '';
		return untrailingslashit( OPNET_NETWORK ) === $given ? '' : $given;
	}

	/**
	 * @param array $values The fields to keep.
	 */
	public static function save( array $values ) {
		update_option( self::OPTION, $values, true );
	}

	/** True once the owner has said which kinds of product the store sells. */
	public static function configured() {
		$s = self::get();
		return (bool) $s['categories'];
	}

	/**
	 * The kinds of product the network knows: slug => title.
	 *
	 * @return array<string,string>
	 */
	public static function categories() {
		static $list = null;
		if ( null === $list ) {
			$list = require OPNET_DIR . 'includes/categories.php';
		}
		return $list;
	}

	/**
	 * True when the store is open to buyers. A store in WooCommerce's "coming soon" mode shows its products to
	 * nobody, so it sends no offers.
	 */
	public static function open() {
		return 'yes' !== get_option( 'woocommerce_coming_soon', 'no' );
	}

	/** The store's domain as the network names it: lower case, without "www.". */
	public static function domain() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/** The store's name as agents see it. */
	public static function name() {
		$s    = self::get();
		$name = '' !== trim( $s['name'] ) ? $s['name'] : get_bloginfo( 'name' );
		return trim( wp_strip_all_tags( html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** The store's own address that answers agents' requests. */
	public static function endpoint() {
		return rest_url( OPNET_REST . '/offers' );
	}

	/**
	 * @return array{asked:int,last:int,receipts:int}
	 */
	public static function stats() {
		$s = get_option( self::STATS );
		$s = is_array( $s ) ? $s : array();
		return array(
			'asked'    => (int) ( $s['asked'] ?? 0 ),
			'last'     => (int) ( $s['last'] ?? 0 ),
			'receipts' => (int) ( $s['receipts'] ?? 0 ),
		);
	}

	/**
	 * @param string $what "asked" or "receipts".
	 */
	public static function count( $what ) {
		$s = self::stats();
		++$s[ $what ];
		if ( 'asked' === $what ) {
			$s['last'] = time();
		}
		update_option( self::STATS, $s, false );
	}
}
