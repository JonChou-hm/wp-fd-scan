<?php
/**
 * JSON and CSV export of the library. Credentials, tokens, synced Amazon data
 * and click statistics are deliberately left out.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Export {

	/** CSV columns: field => heading. Lists are joined with " | ". */
	const COLUMNS = array(
		'id'        => 'id',
		'title'     => 'title',
		'subtitle'  => 'subtitle',
		'url'       => 'url',
		'asin'      => 'asin',
		'ean'       => 'ean',
		'shop'      => 'shop',
		'price'     => 'price',
		'old_price' => 'old_price',
		'currency'  => 'currency',
		'rating'    => 'rating',
		'reviews'   => 'reviews',
		'badge'     => 'badge',
		'category'  => 'category',
		'image'     => 'image',
		'features'  => 'features',
		'pros'      => 'pros',
		'cons'      => 'cons',
		'offers'    => 'also_at',
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function register_rest() {
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/export',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( WP_REST_Request $req ) {
					return 'csv' === $req['format'] ? array( 'csv' => self::csv() ) : self::json();
				},
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/** All products, including those not used in any comparison. */
	private static function products() {
		return array_map(
			static function ( $p ) {
				// Site-specific sync state, not product data.
				unset( $p['feed'], $p['stock'], $p['feed_price'], $p['updated'] );
				return $p;
			},
			Devenzi_Showroom_Store::get_products()
		);
	}

	public static function json() {
		$settings = Devenzi_Showroom_Settings::get();
		unset( $settings['setupDone'] );
		return array(
			'plugin'      => 'showroom',
			'version'     => DEVENZI_SHOWROOM_VERSION,
			'exported'    => gmdate( 'c' ),
			'site'        => home_url( '/' ),
			'products'    => self::products(),
			'comparisons' => Devenzi_Showroom_Store::list_layouts( -1 ),
			'styles'      => get_option( 'devenzi_showroom_styles', array() ),
			'settings'    => $settings,
		);
	}

	/** Products as CSV with BOM for Excel; German locales get ";" as Excel expects there. */
	public static function csv() {
		$sep = 0 === strpos( determine_locale(), 'de' ) ? ';' : ',';
		$fh  = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- an in-memory stream (php://temp), not a file.
		fputcsv( $fh, array_values( self::COLUMNS ), $sep, '"', '' );
		foreach ( self::products() as $p ) {
			$row = array();
			foreach ( array_keys( self::COLUMNS ) as $k ) {
				$v = isset( $p[ $k ] ) ? $p[ $k ] : '';
				if ( 'offers' === $k ) {
					$v = implode(
						' | ',
						array_map(
							static function ( $o ) use ( $sep ) {
								$price = isset( $o['price'] ) ? (string) $o['price'] : '';
								$price = ';' === $sep ? str_replace( '.', ',', $price ) : $price;
								return trim( ( isset( $o['shop'] ) ? $o['shop'] . ' ' : '' ) . ( isset( $o['url'] ) ? $o['url'] : '' ) . ( '' !== $price ? ' ' . $price : '' ) );
							},
							is_array( $v ) ? $v : array()
						)
					);
				} elseif ( is_array( $v ) ) {
					$v = implode( ' | ', array_map( 'strval', $v ) );
				}
				$v = (string) $v;
				// German Excel reads 19.99 as text and 4.5 as a date.
				if ( ';' === $sep && in_array( $k, array( 'price', 'old_price', 'rating' ), true ) ) {
					$v = preg_replace( '/(\d)\.(\d)/', '$1,$2', $v );
				}
				// Prevent CSV formula injection.
				if ( '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) && ! is_numeric( $v ) ) {
					$v = "'" . $v;
				}
				$row[] = $v;
			}
			fputcsv( $fh, $row, $sep, '"', '' );
		}
		rewind( $fh );
		$out = stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- an in-memory stream (php://temp), not a file.
		return "\xEF\xBB\xBF" . $out;
	}
}
