<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Settings {

	const OPTION = 'search_desk_settings';

	const SOURCES = array( 'sku', 'product_cat', 'product_tag', 'attributes', 'short_description', 'description', 'custom_fields' );

	const ATTACH = array( 'attach_core', 'attach_wc', 'attach_theme', 'attach_elementor' );

	const MAX_CUSTOM_KEYS = 20;

	private static $cache = null;

	public static function defaults() {
		return array(
			'enabled'               => 1,
			'sources'               => array(
				'sku'               => 1,
				'product_cat'       => 1,
				'product_tag'       => 1,
				'attributes'        => 1,
				'short_description' => 1,
				'description'       => 1,
				'custom_fields'     => 0,
			),
			'custom_field_keys'     => array(),
			'match_mode'            => 'any',
			'fuzzy'                 => 1,
			'plural'                => 1,
			'tag_narrowing'         => 0,
			'respect_out_of_stock'  => 1,
			'default_sort'          => 'relevance',
			'results_products_only' => 1,
			'suggestions'           => 1,
			'attach_core'           => 1,
			'attach_wc'             => 1,
			'attach_theme'          => 1,
			'attach_elementor'      => 1,
			'custom_selector'       => '',
			'min_chars'             => 2,
			'max_results'           => 6,
			'suggest_terms'         => 0,
			'ga_event'              => 0,
			'elementor_query_id'    => 'search_desk',
			'delete_data'           => 0,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = self::sanitize( is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function source( $source ) {
		$sources = self::get( 'sources' );
		return ! empty( $sources[ $source ] );
	}

	public static function reset() {
		self::$cache = null;
	}

	public static function save( array $values ) {
		update_option( self::OPTION, self::sanitize( $values ), true );
		self::reset();
	}

	public static function update( array $values ) {
		self::save( array_merge( self::all(), $values ) );
	}

	public static function sanitize( array $values ) {
		$clean = self::defaults();
		$flags = array( 'enabled', 'fuzzy', 'plural', 'tag_narrowing', 'respect_out_of_stock', 'results_products_only', 'suggestions', 'suggest_terms', 'ga_event', 'delete_data', 'attach_core', 'attach_wc', 'attach_theme', 'attach_elementor' );
		foreach ( $flags as $flag ) {
			if ( isset( $values[ $flag ] ) && is_scalar( $values[ $flag ] ) ) {
				$clean[ $flag ] = self::flag( $values[ $flag ] );
			}
		}
		if ( isset( $values['sources'] ) && is_array( $values['sources'] ) ) {
			foreach ( self::SOURCES as $source ) {
				if ( isset( $values['sources'][ $source ] ) && is_scalar( $values['sources'][ $source ] ) ) {
					$clean['sources'][ $source ] = self::flag( $values['sources'][ $source ] );
				}
			}
		}
		if ( isset( $values['custom_field_keys'] ) ) {
			$clean['custom_field_keys'] = self::meta_keys( $values['custom_field_keys'] );
		}
		if ( isset( $values['match_mode'] ) && in_array( $values['match_mode'], array( 'any', 'all' ), true ) ) {
			$clean['match_mode'] = $values['match_mode'];
		}
		if ( isset( $values['default_sort'] ) && in_array( $values['default_sort'], array( 'relevance', 'store' ), true ) ) {
			$clean['default_sort'] = $values['default_sort'];
		}
		if ( isset( $values['min_chars'] ) && is_numeric( $values['min_chars'] ) ) {
			$clean['min_chars'] = max( 1, min( 5, (int) $values['min_chars'] ) );
		}
		if ( isset( $values['max_results'] ) && is_numeric( $values['max_results'] ) ) {
			$clean['max_results'] = max( 1, min( 12, (int) $values['max_results'] ) );
		}
		if ( isset( $values['custom_selector'] ) && is_string( $values['custom_selector'] ) ) {
			$clean['custom_selector'] = self::selector( $values['custom_selector'] );
		}
		if ( isset( $values['elementor_query_id'] ) && is_string( $values['elementor_query_id'] ) && preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $values['elementor_query_id'] ) ) {
			$clean['elementor_query_id'] = $values['elementor_query_id'];
		}
		return $clean;
	}

	public static function selector( $selector ) {
		$selector = trim( (string) preg_replace( '/\s+/', ' ', $selector ) );
		if ( '' === $selector || strlen( $selector ) > 200 || ! preg_match( '/^[A-Za-z0-9 _\-#.\[\]=:>,*()~+^$|"\']+$/', $selector ) ) {
			return '';
		}
		return $selector;
	}

	public static function meta_keys( $keys ) {
		if ( is_string( $keys ) ) {
			$keys = preg_split( '/[\r\n,]+/', $keys );
		}
		$out = array();
		foreach ( is_array( $keys ) ? $keys : array() as $key ) {
			if ( ! is_string( $key ) ) {
				continue;
			}
			$key = trim( $key );
			if ( preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $key ) && ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
			if ( count( $out ) >= self::MAX_CUSTOM_KEYS ) {
				break;
			}
		}
		return $out;
	}

	public static function document_signature() {
		$s = self::all();
		return md5( wp_json_encode( array( $s['sources'], $s['custom_field_keys'] ) ) );
	}

	public static function generation() {
		$s = self::all();
		return substr( md5( wp_json_encode( array( $s['sources'], $s['match_mode'], $s['fuzzy'], $s['plural'], $s['tag_narrowing'], Synonyms::version() ) ) ), 0, 12 );
	}

	private static function flag( $value ) {
		return in_array( $value, array( 1, '1', true, 'on', 'yes' ), true ) ? 1 : 0;
	}
}
