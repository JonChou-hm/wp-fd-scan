<?php
/**
 * The join file: the store's own word to the network, served from the store's own domain.
 *
 * It is made on request from the settings, so there is no file to write or to forget. The network reads it at
 * OPNET_JOIN_PATH whenever the store's domain is named to it (docs/JOIN.md of the network).
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Opnet_Join_File {

	/**
	 * Answer the join file's address and stop; any other address is left to WordPress. The network reads it at the
	 * root of the domain. A site in a folder of its domain answers it in that folder too, so the owner can look at it;
	 * the settings screen says the network cannot read it there.
	 */
	public static function maybe_serve() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return;
		}
		$path = untrailingslashit( $path );
		if ( OPNET_JOIN_PATH !== $path && self::folder() . OPNET_JOIN_PATH !== $path ) {
			return;
		}
		$doc = self::document();
		nocache_headers();
		header( 'Access-Control-Allow-Origin: *' );
		// wp_send_json() writes the JSON with its content type and status, and stops.
		if ( null === $doc ) {
			wp_send_json( array( 'error' => 'not_set_up' ), 404 );
		}
		wp_send_json( $doc, 200, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * What the file says now; null until the owner has chosen the store's kinds of product.
	 *
	 * @return array|null
	 */
	public static function document() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return null;
		}
		$s = Opnet_Settings::get();
		if ( ! $s['listed'] ) {
			return array( 'listed' => false );
		}
		if ( ! $s['categories'] ) {
			return null;
		}
		$doc = array(
			'listed'     => true,
			'name'       => Opnet_Settings::name(),
			'categories' => $s['categories'],
			'endpoint'   => Opnet_Settings::endpoint(),
		);
		if ( $s['sign'] ) {
			$keys = Opnet_Sign::keys( true );
			if ( $keys ) {
				$doc['key'] = $keys['public'];
			}
		}
		$doc['software'] = '0cean-for-woocommerce/' . OPNET_VERSION;
		return $doc;
	}

	/** The join file's address on this store. */
	public static function address() {
		return home_url( OPNET_JOIN_PATH );
	}

	/** The folder of its domain this site is in, such as "/shop"; empty when it is at the root of the domain. */
	public static function folder() {
		$path = wp_parse_url( home_url(), PHP_URL_PATH );
		return is_string( $path ) ? untrailingslashit( $path ) : '';
	}
}
