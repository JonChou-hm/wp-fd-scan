<?php
/**
 * Translated labels for statuses and reason codes (never raw remote text).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status and reason labels.
 */
final class Labels {

	/**
	 * Label for a link status (or "ignored").
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status( $status ) {
		$map = array(
			'all'          => __( 'All', 'linkastra-broken-link-scanner' ),
			'ok'           => __( 'OK', 'linkastra-broken-link-scanner' ),
			'redirect_ok'  => __( 'Redirects', 'linkastra-broken-link-scanner' ),
			'broken'       => __( 'Broken', 'linkastra-broken-link-scanner' ),
			'blocked'      => __( 'Blocked', 'linkastra-broken-link-scanner' ),
			'server_error' => __( 'Server errors', 'linkastra-broken-link-scanner' ),
			'unverified'   => __( 'Unverified', 'linkastra-broken-link-scanner' ),
			'skipped'      => __( 'Skipped', 'linkastra-broken-link-scanner' ),
			'ignored'      => __( 'Ignored', 'linkastra-broken-link-scanner' ),
			'pending'      => __( 'Not checked yet', 'linkastra-broken-link-scanner' ),
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : ucfirst( str_replace( '_', ' ', (string) $status ) );
	}

	/**
	 * One-line explanation of a status (for card tooltips and the help tab).
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_help( $status ) {
		$map = array(
			'broken'       => __( 'The page does not exist (404/410), the domain does not exist, or the link failed repeatedly.', 'linkastra-broken-link-scanner' ),
			'server_error' => __( 'The other site answered with a server error (5xx). Rechecked; marked broken only if it persists.', 'linkastra-broken-link-scanner' ),
			'blocked'      => __( 'The other site refused the check (login required or bot protection). Usually fine for visitors; never counted as broken.', 'linkastra-broken-link-scanner' ),
			'unverified'   => __( 'Could not be checked right now (timeout, connection or rate limit). Rechecked automatically.', 'linkastra-broken-link-scanner' ),
			'redirect_ok'  => __( 'Works, but redirects to another address. Consider updating the link.', 'linkastra-broken-link-scanner' ),
			'ok'           => __( 'Works.', 'linkastra-broken-link-scanner' ),
			'skipped'      => __( 'Not checked: unsafe address (private network, unusual port, credentials in the link), or your server could not reach your own site.', 'linkastra-broken-link-scanner' ),
			'ignored'      => __( 'You chose to ignore these links. They are not checked.', 'linkastra-broken-link-scanner' ),
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : '';
	}

	/**
	 * How a link was checked, for the Details panel.
	 *
	 * @param string $method Stored checked_method (HEAD, GET, WP).
	 * @return string
	 */
	public static function method( $method ) {
		$method = (string) $method;

		if ( \Linkastra\BrokenLinkScanner\Http\InternalResolver::METHOD === $method ) {
			return __( 'Inside WordPress (no request needed)', 'linkastra-broken-link-scanner' );
		}

		if ( '' === $method ) {
			return '—';
		}

		/* translators: %s: HTTP method, e.g. HEAD or GET. */
		return sprintf( __( '%s request', 'linkastra-broken-link-scanner' ), \Linkastra\BrokenLinkScanner\Support\Ascii::upper( $method ) );
	}

	/**
	 * Human reason for a stored error code.
	 *
	 * @param string $code Reason code (may carry _unconfirmed, persistent_ or redirect_ affixes).
	 * @return string
	 */
	public static function reason( $code ) {
		$code = (string) $code;

		if ( '' === $code ) {
			return '';
		}

		$suffix = '';

		if ( '_unconfirmed' === substr( $code, -12 ) ) {
			$code   = substr( $code, 0, -12 );
			$suffix = ' ' . __( '(confirming — rechecked within the hour)', 'linkastra-broken-link-scanner' );
		}

		if ( 0 === strpos( $code, 'persistent_' ) ) {
			/* translators: %s: reason, e.g. "Timed out". */
			return sprintf( __( 'Kept failing: %s', 'linkastra-broken-link-scanner' ), self::reason( substr( $code, 11 ) ) ) . $suffix;
		}

		if ( 0 === strpos( $code, 'redirect_' ) && ! in_array( $code, array( 'redirect_loop', 'redirect_without_location' ), true ) ) {
			/* translators: %s: reason, e.g. "Private network address". */
			return sprintf( __( 'Redirects to an unsafe address: %s', 'linkastra-broken-link-scanner' ), self::reason( substr( $code, 9 ) ) ) . $suffix;
		}

		if ( preg_match( '/^http_(\d{3})$/', $code, $m ) ) {
			/* translators: %s: HTTP status code. */
			return sprintf( __( 'HTTP %s response', 'linkastra-broken-link-scanner' ), $m[1] ) . $suffix;
		}

		$map = array(
			'not_found'                 => __( 'Page not found (404)', 'linkastra-broken-link-scanner' ),
			'gone'                      => __( 'Page permanently removed (410)', 'linkastra-broken-link-scanner' ),
			'dns_not_found'             => __( 'Domain not found', 'linkastra-broken-link-scanner' ),
			'dns_error'                 => __( 'Domain lookup failed', 'linkastra-broken-link-scanner' ),
			'dns_unavailable'           => __( 'This server\'s DNS was unavailable', 'linkastra-broken-link-scanner' ),
			'timeout'                   => __( 'Timed out', 'linkastra-broken-link-scanner' ),
			'connection_failed'         => __( 'Could not connect', 'linkastra-broken-link-scanner' ),
			'connection_reset'          => __( 'Connection dropped', 'linkastra-broken-link-scanner' ),
			'tls_error'                 => __( 'Secure connection (SSL/TLS) failed', 'linkastra-broken-link-scanner' ),
			'too_many_redirects'        => __( 'Too many redirects', 'linkastra-broken-link-scanner' ),
			'redirect_loop'             => __( 'Redirect loop', 'linkastra-broken-link-scanner' ),
			'redirect_without_location' => __( 'Redirect without a destination', 'linkastra-broken-link-scanner' ),
			'invalid_redirect'          => __( 'Redirects to an invalid address', 'linkastra-broken-link-scanner' ),
			'bot_protection'            => __( 'Bot protection challenge', 'linkastra-broken-link-scanner' ),
			'private_address'           => __( 'Private network address', 'linkastra-broken-link-scanner' ),
			'internal_missing'          => __( 'Page not found on this site: no published post, page, category or file has this address.', 'linkastra-broken-link-scanner' ),
			'internal_unpublished'      => __( 'This content is not published (draft, private, scheduled or in the trash), so visitors get "page not found".', 'linkastra-broken-link-scanner' ),
			'internal_file_missing'     => __( 'File not found on this site.', 'linkastra-broken-link-scanner' ),
			'curl_required'             => __( 'Not checked: this server\'s PHP has no cURL extension, which Linkastra needs to check other websites safely. Ask your host to enable PHP cURL.', 'linkastra-broken-link-scanner' ),
			'pin_mismatch'              => __( 'Not checked for safety: the connection did not go to the address that was verified.', 'linkastra-broken-link-scanner' ),
			'own_site_unreachable'      => __( 'Your server could not connect to your own site (loopback request failed). Checked again daily.', 'linkastra-broken-link-scanner' ),
			'ambiguous_ip'              => __( 'Unusual IP address format', 'linkastra-broken-link-scanner' ),
			'port_not_allowed'          => __( 'Port not allowed (see Settings)', 'linkastra-broken-link-scanner' ),
			'credentials'               => __( 'Contains a username/password', 'linkastra-broken-link-scanner' ),
			'invalid_url'               => __( 'Invalid address', 'linkastra-broken-link-scanner' ),
			'unsupported_scheme'        => __( 'Unsupported address type', 'linkastra-broken-link-scanner' ),
			'rejected_by_wordpress'     => __( 'Refused by WordPress\' safety check', 'linkastra-broken-link-scanner' ),
			'invalid_response'          => __( 'Invalid response', 'linkastra-broken-link-scanner' ),
			'request_failed'            => __( 'Request failed', 'linkastra-broken-link-scanner' ),
		);

		$label = isset( $map[ $code ] ) ? $map[ $code ] : ( 0 === strpos( $code, 'curl_' ) ? __( 'Connection error', 'linkastra-broken-link-scanner' ) : __( 'Other error', 'linkastra-broken-link-scanner' ) );

		return $label . $suffix;
	}

	/**
	 * Label for where a link was found.
	 *
	 * @param string $source html|block|elementor.
	 * @return string
	 */
	public static function source( $source ) {
		$map = array(
			'html'      => __( 'Content', 'linkastra-broken-link-scanner' ),
			'block'     => __( 'Block', 'linkastra-broken-link-scanner' ),
			'elementor' => __( 'Elementor', 'linkastra-broken-link-scanner' ),
		);

		return isset( $map[ $source ] ) ? $map[ $source ] : (string) $source;
	}
}
