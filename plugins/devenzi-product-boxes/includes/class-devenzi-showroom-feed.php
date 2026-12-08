<?php
/**
 * What the free version needs of shop feeds: the currencies it knows, reading a price as people type it,
 * EANs and the link a product entry keeps to a feed item. The feeds themselves are part of Pro; without
 * it, entries linked to a feed keep their last price and link like typed ones.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Feed {

	/** Whitelist for codes in price texts, so "UVP" is not read as a currency. */
	const CURRENCIES = array( 'EUR', 'USD', 'GBP', 'CHF', 'PLN', 'CZK', 'SEK', 'NOK', 'DKK', 'HUF', 'AUD', 'CAD', 'JPY' );

	/** 48 h without a trusted run hides a feed's prices. */
	const MAX_AGE = 172800;

	public static function money( $s, &$currency = '', $dot = false ) {
		$s = trim( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $s ) {
			return '';
		}
		if ( preg_match_all( '/(?<![A-Za-z])([A-Za-z]{3})(?![A-Za-z])/', $s, $m ) ) {
			foreach ( $m[1] as $code ) {
				if ( in_array( strtoupper( $code ), self::CURRENCIES, true ) ) {
					$currency = strtoupper( $code );
					break;
				}
			}
		}
		if ( '' === $currency ) {
			$signs = array(
				'€' => 'EUR',
				'£' => 'GBP',
				'$' => 'USD',
			);
			foreach ( $signs as $sign => $code ) {
				if ( false !== strpos( $s, $sign ) ) {
					$currency = $code;
					break;
				}
			}
		}
		// Spaces between digits group thousands, including no-break and narrow no-break spaces.
		$s = (string) preg_replace( '/(?<=\d)[ \t\x{00A0}\x{202F}]+(?=\d)/u', '', $s );
		if ( ! preg_match( '/\d[\d.,\']*/', $s, $m ) ) {
			return '';
		}
		$n     = rtrim( str_replace( "'", '', $m[0] ), '.,' );
		$comma = strrpos( $n, ',' );
		$point = strrpos( $n, '.' );
		if ( false !== $comma && false !== $point ) {
			// Both: the later one is the decimal mark.
			$dec = $comma > $point ? ',' : '.';
			$n   = str_replace( ',' === $dec ? '.' : ',', '', $n );
			$n   = str_replace( ',', '.', $n );
		} elseif ( false !== $comma || false !== $point ) {
			$sep = false !== $comma ? ',' : '.';
			$pos = false !== $comma ? $comma : $point;
			// Repeated, or followed by exactly three digits: thousands ("1.299"), but "0.990" is decimal.
			if ( substr_count( $n, $sep ) > 1 || ( 3 === strlen( $n ) - $pos - 1 && '0' !== substr( $n, 0, $pos ) && ! ( $dot && '.' === $sep ) ) ) {
				$n = str_replace( $sep, '', $n );
			} else {
				$n = str_replace( $sep, '.', $n );
			}
		}
		$v = (float) $n;
		return $v > 0 ? number_format( $v, 2, '.', '' ) : '';
	}

	/** 8–14 digits, else ''. */
	public static function ean( $s ) {
		$s = preg_replace( '/[\s\-]/', '', (string) $s );
		return preg_match( '/^\d{8,14}$/', $s ) ? $s : '';
	}

	/** A linked entry ({ f, k }) in valid form, else null. */
	public static function ref( $v ) {
		if ( ! is_array( $v ) || ! isset( $v['f'], $v['k'] ) || ! is_scalar( $v['f'] ) || ! is_scalar( $v['k'] ) ) {
			return null;
		}
		$f = (int) $v['f'];
		$k = strtolower( (string) $v['k'] );
		return $f > 0 && preg_match( '/^[a-f0-9]{32}$/', $k ) ? array(
			'f' => $f,
			'k' => $k,
		) : null;
	}

	/** Stock as the product stores it: 'in', 'out' or '' (unknown). */
	public static function stock_word( $n ) {
		$n = (int) $n;
		return 1 === $n ? 'in' : ( 0 === $n ? 'out' : '' );
	}

	/** A linked entry whose feed exists (only while Pro loads feeds), else null. */
	public static function live_ref( $v ) {
		$ref = self::ref( $v );
		/**
		 * Whether a feed exists. Pro answers it; without Pro, links to feeds count as no link.
		 *
		 * @param bool $exists  False.
		 * @param int  $feed_id Feed id.
		 */
		return $ref && apply_filters( 'devenzi_showroom_feed_exists', false, $ref['f'] ) ? $ref : null;
	}

	/** Time of the feed's last complete import, 0 if none. */
	public static function confirmed( $feed_id ) {
		/**
		 * Time of a feed's last complete import.
		 *
		 * @param int $at      0.
		 * @param int $feed_id Feed id.
		 */
		return (int) apply_filters( 'devenzi_showroom_feed_confirmed', 0, (int) $feed_id );
	}

	/** No trusted complete import within MAX_AGE: visitors see no price from this feed. */
	public static function stale( $feed_id ) {
		return self::confirmed( $feed_id ) < time() - self::MAX_AGE;
	}

	/** True when an entry's price came from a stale feed; a removed feed's last price stays. */
	public static function price_off( $e ) {
		$ref = self::live_ref( is_array( $e ) && isset( $e['feed'] ) ? $e['feed'] : null );
		return $ref && ! empty( $e['feed_price'] ) && self::stale( $ref['f'] );
	}
}
