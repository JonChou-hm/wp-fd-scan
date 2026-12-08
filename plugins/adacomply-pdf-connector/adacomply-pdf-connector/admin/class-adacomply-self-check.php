<?php
/**
 * Admin self-check: can the receive route be reached over HTTP?
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calls this site's own /receive health route, like ADAComply does, and
 * turns the answer into one plain sentence for the admin page.
 */
final class ADAComply_Self_Check {

	const TRANSIENT = 'adacomply_self_check';

	/**
	 * Result, from a short cache or a new check.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array array( 'ok' => bool, 'message' => string ).
	 */
	public static function result( $fresh = false ) {
		$cached = $fresh ? false : get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['ok'], $cached['message'] ) ) {
			return $cached;
		}
		$result = self::run();
		set_transient( self::TRANSIENT, $result, $result['ok'] ? 10 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * One GET to the health route.
	 *
	 * @return array
	 */
	public static function run() {
		$url  = ADAComply_Settings::connector_url() . '/receive';
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'   => 3,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for calls to the site itself.
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'headers'   => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			ADAComply_Logger::warning( 'Self-check could not call ' . $url . ': ' . $resp->get_error_message() );
			/* translators: %s: error message. */
			return self::answer( false, sprintf( __( 'This site could not call its own receive address (%s). Some hosts block a site from calling itself; if so, this test cannot tell whether ADAComply can reach you.', 'adacomply-pdf-connector' ), $resp->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( 200 === $code && is_array( $data ) && ! empty( $data['ok'] ) ) {
			return self::answer( true, __( 'Self-check passed: the receive address answers, so ADAComply can deliver fixed PDFs.', 'adacomply-pdf-connector' ) );
		}
		$blockers = ADAComply_Rest_Access::known_blockers();
		ADAComply_Logger::warning( sprintf( 'Self-check: receive route answered HTTP %d (plugins that can block the REST API: %s)', $code, $blockers ? implode( ', ', $blockers ) : 'none known' ) );
		/* translators: %d: HTTP status code. */
		$message = sprintf( __( 'This site blocks its own receive address (HTTP %d). ADAComply cannot deliver fixed PDFs until the address is allowed.', 'adacomply-pdf-connector' ), $code );
		if ( $blockers ) {
			/* translators: %s: plugin names. */
			$message .= ' ' . sprintf( __( 'Active plugins that can block the WordPress REST API: %s. In its settings, allow the REST routes that start with adacomply/v1.', 'adacomply-pdf-connector' ), implode( ', ', $blockers ) );
		} else {
			$message .= ' ' . __( 'A security plugin, the host firewall, or a server rule may block /wp-json/ or ?rest_route=. Please allow adacomply/v1.', 'adacomply-pdf-connector' );
		}
		return self::answer( false, $message );
	}

	/**
	 * Echo the result as a notice box.
	 *
	 * @param array $result Result.
	 */
	public static function render( array $result ) {
		printf(
			'<div class="notice notice-%1$s inline adacomply-self-check"><p>%2$s</p></div>',
			esc_attr( $result['ok'] ? 'success' : 'error' ),
			esc_html( $result['message'] )
		);
	}

	/**
	 * Build a result.
	 *
	 * @param bool   $ok      Passed.
	 * @param string $message Text.
	 * @return array
	 */
	private static function answer( $ok, $message ) {
		return array(
			'ok'      => (bool) $ok,
			'message' => $message,
		);
	}
}
