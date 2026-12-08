<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores plugin settings. The connection token lives in its own non-autoloaded
 * non-autoloaded option and is never sent to the browser.
 */
class HTchat_Settings {
	const OPTION       = 'htchat_settings';
	const TOKEN_OPTION = 'htchat_connection_token';

	public static function defaults() {
		return array(
			'mode'            => '',      // '' | 'connected' | 'manual'
			'widget_key'      => '',
			'workspace_name'  => '',
			'account_email'   => '',
			'connection_id'   => '',
			'enabled'         => true,
			'exclude_paths'   => '',
			'display_pages'   => 'all',
			'hide_cart'       => false,
			'hide_checkout'   => false,
			'hide_account'    => false,
			'hide_funnels'    => false,
			'last_verify_at'  => 0,
			'last_verify_ok'  => null,
			'last_verify'     => array(),
			'link_problem'    => '',
		);
	}

	public static function get() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public static function update( array $changes ) {
		$s = array_merge( self::get(), $changes );
		update_option( self::OPTION, $s );
		return $s;
	}

	public static function is_valid_widget_key( $key ) {
		return is_string( $key ) && (bool) preg_match( '/^htc_[A-Za-z0-9_\-]{6,80}$/', $key );
	}

	private static function crypto_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'htchat', true );
	}

	public static function set_token( $token ) {
		// Stored as-is (non-autoloaded, never sent to the browser). Encrypting with
		// site salts broke on hosts whose salts differ between requests.
		update_option( self::TOKEN_OPTION, 'plain:' . $token, false );
	}

	public static function get_token() {
		$v = get_option( self::TOKEN_OPTION, '' );
		if ( ! is_string( $v ) || '' === $v ) {
			return '';
		}
		if ( 0 === strpos( $v, 'plain:' ) ) {
			return substr( $v, 6 );
		}
		if ( 0 === strpos( $v, 'enc:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $v, 4 ), true );
			if ( $raw && strlen( $raw ) > 16 ) {
				$dec = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::crypto_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
				return false === $dec ? '' : $dec;
			}
		}
		return '';
	}

	public static function clear_connection() {
		delete_option( self::TOKEN_OPTION );
		delete_transient( 'htchat_status_cache' );
		self::update(
			array(
				'mode'           => '',
				'widget_key'     => '',
				'workspace_name' => '',
				'account_email'  => '',
				'connection_id'  => '',
				'last_verify_at' => 0,
				'last_verify_ok' => null,
				'last_verify'    => array(),
			)
		);
	}
}
