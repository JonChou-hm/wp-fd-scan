<?php
/**
 * Opt-in settings and the custom-field ("meta") map.
 *
 * @package Feedsmith_Product_Feed
 */

defined( 'ABSPATH' ) || exit;

const FEEDSMITH_SETTINGS_OPTION  = 'feedsmith_settings';
const FEEDSMITH_META_MAX_KEYS    = 100;
const FEEDSMITH_META_MAX_LENGTH  = 2000;
const FEEDSMITH_META_MAX_ALLOWED = 50;
const FEEDSMITH_META_DENY        = '/password|passwd|secret|token|api_key|apikey|license|licence|nonce|private_key|creditcard|authori[sz]ation|(?<![a-z])(card|iban|auth)(?![a-z])/i';

/**
 * Saved settings with safe defaults: everything off.
 *
 * @return array{cost: bool, sales: bool, meta_keys: string[]}
 */
function feedsmith_settings() {
	$saved = get_option( FEEDSMITH_SETTINGS_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	$keys  = isset( $saved['meta_keys'] ) && is_array( $saved['meta_keys'] ) ? $saved['meta_keys'] : array();
	return array(
		'cost'      => ! empty( $saved['cost'] ),
		'sales'     => ! empty( $saved['sales'] ),
		'meta_keys' => feedsmith_sanitize_meta_keys( implode( "\n", array_filter( $keys, 'is_string' ) ) ),
	);
}

/**
 * Whether a meta key may never be output, whatever the settings say.
 *
 * `total_sales` is WooCommerce's own public-looking key; it has its own toggle.
 *
 * @param string $key Meta key.
 * @return bool
 */
function feedsmith_meta_key_denied( $key ) {
	return 'total_sales' === $key || 1 === preg_match( FEEDSMITH_META_DENY, $key );
}

/**
 * Turn the "extra custom fields" text into a clean list of meta keys.
 *
 * @param string $text One key per line.
 * @return string[]
 */
function feedsmith_sanitize_meta_keys( $text ) {
	$keys = array();
	foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
		$key = substr( preg_replace( '/[^A-Za-z0-9_\-:.]/', '', $line ), 0, 191 );
		if ( '' !== $key && ! feedsmith_meta_key_denied( $key ) && ! in_array( $key, $keys, true ) ) {
			$keys[] = $key;
		}
		if ( count( $keys ) >= FEEDSMITH_META_MAX_ALLOWED ) {
			break;
		}
	}
	return $keys;
}

/**
 * One meta value as a string, or null when it must be skipped.
 *
 * Works on the raw stored rows. Only a serialized array with no object marker
 * is handed back to get_post_meta() to decode; everything else serialized is skipped.
 *
 * @param int      $post_id Post ID.
 * @param string   $key     Meta key.
 * @param string[] $rows    Raw stored values for the key.
 * @return string|null
 */
function feedsmith_meta_value( $post_id, $key, $rows ) {
	if ( 1 === count( $rows ) && is_string( $rows[0] ) && is_serialized( $rows[0] ) ) {
		if ( 0 !== strpos( $rows[0], 'a:' ) || preg_match( '/[OC]:\d+:"/', $rows[0] ) ) {
			return null;
		}
		$rows = get_post_meta( $post_id, $key, true );
		if ( ! is_array( $rows ) ) {
			return null;
		}
	}

	$parts = array();
	foreach ( $rows as $row ) {
		if ( is_bool( $row ) ) {
			$row = $row ? 'true' : 'false';
		}
		if ( ! is_scalar( $row ) || ( is_string( $row ) && is_serialized( $row ) ) ) {
			return null;
		}
		$parts[] = (string) $row;
	}

	$value = implode( ', ', $parts );
	return '' === $value || strlen( $value ) > FEEDSMITH_META_MAX_LENGTH ? null : $value;
}

/**
 * Custom fields of one post: public keys plus the keys the merchant allowed.
 *
 * @param int      $post_id Post ID.
 * @param string[] $allowed Extra keys allowed in the settings.
 * @return array<string, string>
 */
function feedsmith_meta( $post_id, $allowed ) {
	$all = get_post_meta( $post_id );
	$out = array();
	foreach ( is_array( $all ) ? $all : array() as $key => $rows ) {
		$key = (string) $key;
		if ( feedsmith_meta_key_denied( $key ) || ! is_array( $rows ) ) {
			continue;
		}
		if ( '_' === substr( $key, 0, 1 ) && ! in_array( $key, $allowed, true ) ) {
			continue;
		}
		$value = feedsmith_meta_value( $post_id, $key, array_values( $rows ) );
		if ( null !== $value ) {
			$out[ $key ] = $value;
		}
	}
	return feedsmith_cap_meta( $out, $allowed );
}

/**
 * Sort by key and keep at most 100 entries; allowed keys are kept first.
 *
 * @param array<string, string> $meta    Meta map.
 * @param string[]              $allowed Extra keys allowed in the settings.
 * @return array<string, string>
 */
function feedsmith_cap_meta( $meta, $allowed ) {
	if ( count( $meta ) > FEEDSMITH_META_MAX_KEYS ) {
		$keep = array();
		foreach ( $allowed as $key ) {
			if ( isset( $meta[ $key ] ) ) {
				$keep[ $key ] = $meta[ $key ];
			}
		}
		ksort( $meta, SORT_STRING );
		$meta = array_slice( $keep + $meta, 0, FEEDSMITH_META_MAX_KEYS, true );
	}
	ksort( $meta, SORT_STRING );
	return $meta;
}

/**
 * Unit cost as a decimal string, or null.
 *
 * WooCommerce core Cost of Goods Sold first (feature `cost_of_goods_sold`,
 * WC 9.5+), then the meta keys of the two common cost plugins.
 *
 * @param WC_Product $product Product.
 * @return string|null
 */
function feedsmith_cost_of_goods( $product ) {
	static $core = null;
	if ( null === $core ) {
		$util = '\Automattic\WooCommerce\Utilities\FeaturesUtil';
		$core = is_callable( array( $util, 'feature_is_enabled' ) ) && $util::feature_is_enabled( 'cost_of_goods_sold' );
	}

	if ( $core && method_exists( $product, 'get_cogs_total_value' ) && method_exists( $product, 'get_cogs_value' ) ) {
		// Total value includes the parent's cost for variations; it is 0.0 when nothing is set.
		$total = (float) $product->get_cogs_total_value();
		if ( $total > 0 || null !== $product->get_cogs_value() ) {
			return (string) wc_format_decimal( $total, wc_get_price_decimals() );
		}
	}

	foreach ( array( '_wc_cog_cost', '_alg_wc_cog_cost' ) as $key ) {
		$value = get_post_meta( $product->get_id(), $key, true );
		if ( is_numeric( $value ) ) {
			return (string) wc_format_decimal( $value, wc_get_price_decimals() );
		}
	}
	return null;
}
