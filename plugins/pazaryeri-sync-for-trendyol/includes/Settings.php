<?php
namespace WooTrendyolSync;

class Settings {
	const OPTION = 'tysync_settings';

	public static function defaults() {
		return array(
			'seller_id'       => '',
			'api_key'         => '',
			'api_secret'      => '',
			'stage'           => 0,
			'store_front'     => '',
			'barcode_source'  => 'meta',   // meta (_trendyol_barcode) | sku | gtin (_global_unique_id, WC 9.2+)
			'unmanaged_stock' => 0,
			'interval'        => 'hourly',
			'sync_prices'     => 0,
			'price_multiplier' => 1,
		);
	}

	public static function all() {
		return wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function configured() {
		$s = self::all();
		return '' !== $s['seller_id'] && '' !== $s['api_key'] && '' !== $s['api_secret'];
	}

	public static function sanitize( $in ) {
		$d   = self::defaults();
		$old = self::all();
		$out = array(
			'seller_id'       => preg_replace( '/\D/', '', (string) ( $in['seller_id'] ?? '' ) ),
			'api_key'         => sanitize_text_field( $in['api_key'] ?? '' ),
			// blank secret field = keep existing one (it is never echoed back)
			'api_secret'      => '' !== ( $in['api_secret'] ?? '' ) ? sanitize_text_field( $in['api_secret'] ) : $old['api_secret'],
			'stage'           => empty( $in['stage'] ) ? 0 : 1,
			'store_front'     => strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $in['store_front'] ?? '' ) ) ),
			'barcode_source'  => in_array( $in['barcode_source'] ?? '', array( 'meta', 'sku', 'gtin' ), true ) ? $in['barcode_source'] : $d['barcode_source'],
			'unmanaged_stock' => max( 0, min( 20000, (int) ( $in['unmanaged_stock'] ?? 0 ) ) ),
			'interval'        => in_array( $in['interval'] ?? '', array( 'tysync_15min', 'hourly', 'twicedaily', 'daily' ), true ) ? $in['interval'] : 'hourly',
			'sync_prices'     => empty( $in['sync_prices'] ) ? 0 : 1,
			'price_multiplier' => max( 0.01, min( 100, (float) ( $in['price_multiplier'] ?? 1 ) ) ),
		);
		$out = apply_filters( 'tysync_sanitize_settings', $out, (array) $in );
		Cron::reschedule( $out['interval'] );
		return $out;
	}
}
