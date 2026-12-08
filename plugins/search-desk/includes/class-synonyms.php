<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Synonyms {

	const OPTION     = 'search_desk_synonyms';
	const MAX_GROUPS = 2000;
	const MAX_WORDS  = 20;
	const MAX_CHARS  = 64;

	private static $data = null;

	public static function get( $lang = '' ) {
		$groups = self::data()['norm'];
		$filtered = apply_filters( 'search_desk_synonyms', $groups, (string) $lang );
		return is_array( $filtered ) ? $filtered : $groups;
	}

	public static function groups() {
		return self::data()['groups'];
	}

	public static function expand( $token, $lang = '' ) {
		$out = array();
		foreach ( self::get( $lang ) as $group ) {
			if ( in_array( $token, (array) $group, true ) ) {
				foreach ( $group as $word ) {
					if ( $word !== $token && ! in_array( $word, $out, true ) ) {
						$out[] = (string) $word;
					}
				}
			}
		}
		return $out;
	}

	public static function add( array $words ) {
		$new = self::clean_group( $words );
		if ( count( $new ) < 2 ) {
			return false;
		}
		$groups = array();
		$norm   = array_map( array( __CLASS__, 'key' ), $new );
		foreach ( self::groups() as $group ) {
			if ( array_intersect( array_map( array( __CLASS__, 'key' ), $group ), $norm ) ) {
				$new  = self::clean_group( array_merge( $group, $new ) );
				$norm = array_map( array( __CLASS__, 'key' ), $new );
				continue;
			}
			$groups[] = $group;
		}
		$groups[] = $new;
		if ( count( $groups ) > self::MAX_GROUPS ) {
			return false;
		}
		self::save( $groups );
		return true;
	}

	public static function parse( $text ) {
		$groups  = array();
		$skipped = array();
		$dropped = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$left  = array();
			$words = self::clean_group( preg_split( '/[|,]/', $line ), $left );
			$keys  = array_unique( array_filter( array_map( array( __CLASS__, 'key' ), $words ) ) );
			if ( count( $words ) < 2 || count( $keys ) < 2 || count( $groups ) >= self::MAX_GROUPS ) {
				$skipped[] = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( $line ) ) );
				continue;
			}
			$groups[] = $words;
			$dropped  = array_merge( $dropped, $left );
		}
		return array(
			'groups'        => $groups,
			'skipped'       => count( $skipped ),
			'skipped_lines' => $skipped,
			'dropped'       => array_values( array_unique( $dropped ) ),
		);
	}

	public static function save( array $groups ) {
		$clean = array();
		$norm  = array();
		foreach ( $groups as $group ) {
			$words = self::clean_group( is_array( $group ) ? $group : array() );
			$keys  = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'key' ), $words ) ) ) );
			if ( count( $words ) < 2 || count( $keys ) < 2 ) {
				continue;
			}
			$clean[] = $words;
			$norm[]  = $keys;
			if ( count( $clean ) >= self::MAX_GROUPS ) {
				break;
			}
		}
		update_option(
			self::OPTION,
			array(
				'groups'  => $clean,
				'norm'    => $norm,
				'version' => substr( md5( wp_json_encode( $norm ) ), 0, 12 ),
			),
			false
		);
		self::$data = null;
	}

	public static function version() {
		return (string) self::data()['version'];
	}

	public static function reset() {
		self::$data = null;
	}

	public static function key( $word ) {
		$tokens = Text::tokenize( $word );
		return isset( $tokens[0] ) ? $tokens[0] : '';
	}

	private static function clean_group( $words, &$dropped = array() ) {
		$out = array();
		foreach ( is_array( $words ) ? $words : array() as $word ) {
			if ( ! is_string( $word ) ) {
				continue;
			}
			$word = trim( sanitize_text_field( $word ) );
			if ( '' === $word ) {
				continue;
			}
			if ( Text::length( $word ) > self::MAX_CHARS || count( Text::tokenize( $word ) ) !== 1 ) {
				$dropped[] = $word;
				continue;
			}
			if ( ! in_array( $word, $out, true ) ) {
				$out[] = $word;
			}
			if ( count( $out ) >= self::MAX_WORDS ) {
				break;
			}
		}
		return $out;
	}

	private static function data() {
		if ( null === self::$data ) {
			$stored     = get_option( self::OPTION, array() );
			self::$data = array(
				'groups'  => isset( $stored['groups'] ) && is_array( $stored['groups'] ) ? $stored['groups'] : array(),
				'norm'    => isset( $stored['norm'] ) && is_array( $stored['norm'] ) ? $stored['norm'] : array(),
				'version' => isset( $stored['version'] ) && is_string( $stored['version'] ) ? $stored['version'] : '0',
			);
		}
		return self::$data;
	}
}
