<?php
/**
 * Bot registry loader.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Loads data/bots.php, applies the `nabitrix_bots` filter and drops malformed entries.
 */
final class Bot_Registry {

	/**
	 * Allowed bot classes.
	 */
	const CLASSES = array( 'training', 'search', 'user' );

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * All valid bots keyed by id.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$bots = require NABITRIX_DIR . 'data/bots.php';

		/**
		 * Filters the AI bot registry.
		 *
		 * Each entry: id (a-z, 0-9, dash, up to 40 chars), name, vendor, token (User-Agent substring),
		 * class (training|search|user), and optionally loggable (false for robots.txt-only tokens).
		 *
		 * @param array $bots Registry entries.
		 */
		$bots = apply_filters( 'nabitrix_bots', $bots );

		self::$cache = array();
		if ( is_array( $bots ) ) {
			foreach ( $bots as $bot ) {
				if ( self::is_valid( $bot ) ) {
					self::$cache[ $bot['id'] ] = $bot;
				}
			}
		}

		return self::$cache;
	}

	/**
	 * One bot by id.
	 *
	 * @param string $id Bot id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Forgets the cached registry (tests, or after the filter changes).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$cache = null;
	}

	/**
	 * Whether an entry has everything the rest of the plugin relies on.
	 *
	 * @param mixed $bot Candidate entry.
	 * @return bool
	 */
	private static function is_valid( $bot ) {
		return is_array( $bot )
			&& isset( $bot['id'], $bot['token'], $bot['class'], $bot['name'] )
			&& is_string( $bot['id'] ) && 1 === preg_match( '/^[a-z0-9-]{1,40}$/', $bot['id'] )
			&& is_string( $bot['token'] ) && '' !== $bot['token']
			&& is_string( $bot['name'] )
			&& in_array( $bot['class'], self::CLASSES, true );
	}
}
