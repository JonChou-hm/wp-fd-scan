<?php
/**
 * SOQL escaping helpers.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Never interpolate user data into SOQL without these helpers.
 */
class Soql {

	/**
	 * Quote a string literal.
	 *
	 * @param string $value Value.
	 * @return string Quoted literal including surrounding quotes.
	 */
	public static function quote( $value ) {
		$value = (string) $value;
		$value = str_replace( array( '\\', "'", "\n", "\r", "\t", '"' ), array( '\\\\', "\\'", '\\n', '\\r', '\\t', '\\"' ), $value );
		return "'" . $value . "'";
	}

	/**
	 * Escape a value for LIKE (also quoted).
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function like( $value ) {
		$value = str_replace( array( '%', '_' ), array( '\\%', '\\_' ), (string) $value );
		return self::quote( '%' . $value . '%' );
	}

	/**
	 * Validate an identifier (object / field API name, optionally relationship path).
	 *
	 * @param string $name Name.
	 * @return string|null
	 */
	public static function identifier( $name ) {
		$name = (string) $name;
		return preg_match( '/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z][A-Za-z0-9_]*)*$/', $name ) ? $name : null;
	}

	/**
	 * Validate a Salesforce Id.
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public static function is_id( $id ) {
		return (bool) preg_match( '/^[a-zA-Z0-9]{15}([a-zA-Z0-9]{3})?$/', (string) $id );
	}
}
