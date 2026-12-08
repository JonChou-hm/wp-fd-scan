<?php
/**
 * Options of the plugin (all saved with autoload off) and their validation.
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Potatos_Settings {

	const DEFAULT_ADDRESS = 'https://api.potatos.app';
	const KEY_PATTERN     = '/^ptk_[A-Za-z0-9]{40}$/';
	const CHAT_PATTERN    = '/^pck_[A-Za-z0-9]{20}$/';

	/**
	 * Every option name (uninstall.php deletes them).
	 *
	 * @return string[]
	 */
	public static function option_names() {
		return array(
			'potatos_api_key',
			'potatos_address',
			'potatos_sync_enabled',
			'potatos_chat_key',
			'potatos_chat_enabled',
			'potatos_store',
			'potatos_state',
			'potatos_import',
			'potatos_problems',
			'potatos_last_sent',
			'potatos_blocked',
		);
	}

	/**
	 * Save an option without autoload.
	 *
	 * @param string $name  Option.
	 * @param mixed  $value Value.
	 */
	private static function put( $name, $value ) {
		update_option( $name, $value, false );
	}

	/** @return string */
	public static function api_key() {
		$key = (string) get_option( 'potatos_api_key', '' );
		return preg_match( self::KEY_PATTERN, $key ) ? $key : '';
	}

	/**
	 * Save the key (empty removes it). The caller validates with valid_key().
	 *
	 * @param string $key Key.
	 */
	public static function set_api_key( $key ) {
		self::put( 'potatos_api_key', $key );
	}

	/**
	 * Is this a well-shaped API key?
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function valid_key( $key ) {
		return (bool) preg_match( self::KEY_PATTERN, $key );
	}

	/**
	 * Is this a well-shaped chat key?
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function valid_chat_key( $key ) {
		return (bool) preg_match( self::CHAT_PATTERN, $key );
	}

	/**
	 * What the screen shows instead of the key: ptk_ and 8 characters.
	 *
	 * @return string
	 */
	public static function key_prefix() {
		$key = self::api_key();
		return '' === $key ? '' : substr( $key, 0, 12 ) . '…';
	}

	/**
	 * Clean an address: https only (http for local developer hosts), no trailing slash.
	 *
	 * @param string $address Raw address.
	 * @return string Empty when not acceptable.
	 */
	public static function clean_address( $address ) {
		$address = untrailingslashit( trim( (string) $address ) );
		$parts   = wp_parse_url( $address );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		if ( isset( $parts['path'] ) && '' !== $parts['path'] ) {
			return '';
		}
		if ( isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		if ( 'https' === $parts['scheme'] ) {
			return $address;
		}
		if ( 'http' === $parts['scheme'] && in_array( $host, array( 'localhost', '127.0.0.1', 'host.docker.internal' ), true ) ) {
			return $address;
		}
		return '';
	}

	/** @return string */
	public static function address() {
		$address = self::clean_address( (string) get_option( 'potatos_address', self::DEFAULT_ADDRESS ) );
		return '' === $address ? self::DEFAULT_ADDRESS : $address;
	}

	/** @param string $address A cleaned address. */
	public static function set_address( $address ) {
		self::put( 'potatos_address', $address );
	}

	/** @return string */
	public static function api_base() {
		return self::address() . '/api/ext/v1';
	}

	/** @return string */
	public static function chat_script_url() {
		return self::address() . '/public/v1/chat.js';
	}

	/** @return bool */
	public static function sync_enabled() {
		return (bool) get_option( 'potatos_sync_enabled', false );
	}

	/** @param bool $on On or off. */
	public static function set_sync_enabled( $on ) {
		self::put( 'potatos_sync_enabled', $on ? 1 : 0 );
	}

	/** @return string */
	public static function chat_key() {
		$key = (string) get_option( 'potatos_chat_key', '' );
		return self::valid_chat_key( $key ) ? $key : '';
	}

	/** @param string $key Chat key or empty. */
	public static function set_chat_key( $key ) {
		self::put( 'potatos_chat_key', $key );
	}

	/** @return bool */
	public static function chat_enabled() {
		return (bool) get_option( 'potatos_chat_enabled', false );
	}

	/** @param bool $on On or off. */
	public static function set_chat_enabled( $on ) {
		self::put( 'potatos_chat_enabled', $on ? 1 : 0 );
	}

	/**
	 * Cached answer of GET /me.
	 *
	 * @return array
	 */
	public static function store() {
		$store = get_option( 'potatos_store', array() );
		return is_array( $store ) ? $store : array();
	}

	/** @param array $store Store info. */
	public static function set_store( array $store ) {
		self::put( 'potatos_store', $store );
	}

	/**
	 * Connection state: ok, invalid_key, store_unavailable or empty (never connected).
	 *
	 * @return string
	 */
	public static function state() {
		return (string) get_option( 'potatos_state', '' );
	}

	/** @param string $state State. */
	public static function set_state( $state ) {
		self::put( 'potatos_state', $state );
	}

	/**
	 * Kinds ("orders", "customers") the key may not send.
	 *
	 * @return array
	 */
	public static function blocked() {
		$blocked = get_option( 'potatos_blocked', array() );
		return is_array( $blocked ) ? $blocked : array();
	}

	/**
	 * Remember that a kind is refused by the key.
	 *
	 * @param string $kind orders or customers.
	 */
	public static function block( $kind ) {
		$blocked          = self::blocked();
		$blocked[ $kind ] = 1;
		self::put( 'potatos_blocked', $blocked );
	}

	/** Forget every blocked kind (a key passed the test). */
	public static function clear_blocked() {
		self::put( 'potatos_blocked', array() );
	}

	/**
	 * Is sending of this kind possible right now?
	 *
	 * @param string $kind orders or customers.
	 * @return bool
	 */
	public static function can_send( $kind ) {
		if ( '' === self::api_key() || ! self::sync_enabled() || 'ok' !== self::state() ) {
			return false;
		}
		$blocked = self::blocked();
		return empty( $blocked[ $kind ] );
	}

	/**
	 * The problems list (newest first).
	 *
	 * @return array
	 */
	public static function problems() {
		$list = get_option( 'potatos_problems', array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Add a problem; only the last 20 stay.
	 *
	 * @param string $what    Order number or user.
	 * @param string $code    Code.
	 * @param string $message Message.
	 */
	public static function add_problem( $what, $code, $message ) {
		// The same problem for the same order or user shows once (the newest).
		$list = array();
		foreach ( self::problems() as $old ) {
			if ( ! ( isset( $old['what'], $old['code'] ) && (string) $what === $old['what'] && (string) $code === $old['code'] ) ) {
				$list[] = $old;
			}
		}
		array_unshift(
			$list,
			array(
				'time'    => time(),
				'what'    => (string) $what,
				'code'    => (string) $code,
				'message' => (string) $message,
			)
		);
		self::put( 'potatos_problems', array_slice( $list, 0, 20 ) );
	}

	/** Empty the problems list. */
	public static function clear_problems() {
		self::put( 'potatos_problems', array() );
	}

	/** @return int Unix time of the last accepted send, 0 if never. */
	public static function last_sent() {
		return (int) get_option( 'potatos_last_sent', 0 );
	}

	/** Remember that something was just sent. */
	public static function touch_last_sent() {
		self::put( 'potatos_last_sent', time() );
	}

	/**
	 * The past-orders job.
	 *
	 * @return array Empty when none.
	 */
	public static function import_job() {
		$job = get_option( 'potatos_import', array() );
		return is_array( $job ) ? $job : array();
	}

	/** @param array $job The job. */
	public static function set_import_job( array $job ) {
		self::put( 'potatos_import', $job );
	}
}
