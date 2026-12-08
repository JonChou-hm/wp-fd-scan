<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Languages {

	private static $provider = null;

	private static $scanned_to = 0;

	public static function provider() {
		if ( null === self::$provider ) {
			if ( Language_Wpml::detect() ) {
				$provider = new Language_Wpml();
			} elseif ( Language_Polylang::detect() ) {
				$provider = new Language_Polylang();
			} else {
				$provider = new Language_None();
			}
			$filtered       = apply_filters( 'search_desk_language_provider', $provider );
			self::$provider = $filtered instanceof Language_Provider ? $filtered : $provider;
		}
		return self::$provider;
	}

	public static function reset() {
		self::$provider = null;
	}

	public static function key( $code ) {
		$key = str_replace( '-', '_', strtolower( (string) $code ) );
		$key = (string) preg_replace( '/[^a-z0-9_]/', '', $key );
		return '' === $key ? 'default' : substr( $key, 0, 20 );
	}

	public static function all() {
		return array_values( array_unique( array_map( array( __CLASS__, 'key' ), self::provider()->all() ) ) );
	}

	public static function current() {
		return self::key( self::provider()->current() );
	}

	public static function default_language() {
		return self::key( self::provider()->default_language() );
	}

	public static function valid( $lang ) {
		if ( null === $lang ) {
			return self::current();
		}
		$key = is_string( $lang ) ? self::key( $lang ) : '';
		return in_array( $key, self::all(), true ) ? $key : self::default_language();
	}

	public static function locale( $lang ) {
		$code = 'default' === $lang ? (string) get_locale() : (string) $lang;
		return strtolower( substr( $code, 0, 2 ) );
	}

	public static function of_product( $id ) {
		return array_values( array_unique( array_map( array( __CLASS__, 'key' ), self::provider()->of_product( (int) $id ) ) ) );
	}

	public static function products( $lang, $after_id, $limit ) {
		self::$scanned_to = (int) $after_id;
		return array_map( 'intval', self::provider()->products( self::code( $lang ), (int) $after_id, (int) $limit ) );
	}

	public static function scanned_to() {
		return self::$scanned_to;
	}

	public static function switch_to( $lang ) {
		self::provider()->switch_to( self::code( $lang ) );
	}

	public static function restore() {
		self::provider()->restore();
	}

	public static function code( $lang ) {
		foreach ( self::provider()->all() as $code ) {
			if ( self::key( $code ) === $lang ) {
				return $code;
			}
		}
		return self::provider()->default_language();
	}

	public static function published_ids( $after_id, $limit ) {
		global $wpdb;
		$with_password = (bool) apply_filters( 'search_desk_index_password_protected', false );
		$ids           = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT ID FROM %i WHERE post_type = %s AND post_status = %s AND ID > %d AND ( %d = 1 OR post_password = %s ) ORDER BY ID ASC LIMIT %d',
				$wpdb->posts,
				'product',
				'publish',
				(int) $after_id,
				$with_password ? 1 : 0,
				'',
				max( 1, (int) $limit )
			)
		);
		$ids           = array_map( 'intval', (array) $ids );
		if ( ! empty( $ids ) ) {
			self::$scanned_to = max( self::$scanned_to, (int) end( $ids ) );
		}
		return $ids;
	}

	public static function filter_page( Language_Provider $provider, $code, $after_id, $limit ) {
		$out    = array();
		$found  = 0;
		$cursor = (int) $after_id;
		for ( $page = 0; $page < 20 && $found < $limit; $page++ ) {
			$ids = self::published_ids( $cursor, $limit );
			if ( empty( $ids ) ) {
				break;
			}
			foreach ( $ids as $id ) {
				$cursor = $id;
				if ( in_array( $code, $provider->of_product( $id ), true ) ) {
					$out[] = $id;
					++$found;
					if ( $found >= $limit ) {
						break;
					}
				}
			}
		}
		self::$scanned_to = $cursor;
		return $out;
	}
}
