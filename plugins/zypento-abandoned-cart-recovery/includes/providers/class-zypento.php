<?php
/**
 * The file that defines the core plugin class
 *
 * @link       http://zypento.com
 * @since      1.0.0
 *
 * @package    zypento
 * @subpackage zypento/includes
 */

namespace Zypento_Abandoned_Cart\Providers;

/**
 * The core plugin class.
 *
 * @since      1.0.0
 * @package    zypento
 * @subpackage zypento/includes
 * @author     Zypento <dev@zypento.com>
 */
class Zypento {


	/**
	 * Adds or updates a cart in the Zypento system.
	 *
	 * @param array $cart The cart data to be added or updated.
	 * @return void
	 */
	public function add_cart( $cart ) {

		global $zypento_ac_objects;

		$options = $zypento_ac_objects['utilities']->get_api_keys();

		if ( ! $options ) {
			return;
		}

		$url = ZYPENTO_AC_API_BASE . 'cart/update';

		// Raw values + raw JSON. The platform's cart/update no longer
		// html_entity_decode's the incoming string — we send clean JSON
		// over the wire and json_decode it once on the receiving side.
		// Escaping happens at HTML render time on the platform (email
		// composer, dashboard views), not at transport.
		$payload = array(
			'business_id' => $options['business_id'],
			'api_key'     => $options['api_key'],
			'identifier'  => $cart['session_id'],
			'cart'        => wp_json_encode( $cart ),
		);

		$this->request( $url, $payload );

	}

	/**
	 * Sends a fire-and-forget POST to the Zypento platform.
	 *
	 * Cart-tracking events are eventually-consistent — losing one during
	 * a platform outage is far better than blocking a customer's add-to-
	 * cart for up to 45 seconds. So we set `blocking => false`: WP opens
	 * the TCP connection, writes the request, and returns immediately
	 * without waiting for the response. The `timeout` then only governs
	 * the connect step. Set short (3s) so a slow DNS / network blip
	 * doesn't visibly stall the storefront.
	 *
	 * Trade-off: we can't read the response, so we can't tell whether
	 * the platform accepted the payload. Server-side observability +
	 * the platform's own audit_log are how we verify ingestion. The
	 * function always returns null in this mode.
	 *
	 * @param string $url     The URL to send the request to.
	 * @param array  $payload The data to send in the POST request.
	 * @return null Returns null — non-blocking requests have no response body.
	 */
	public function request( $url, $payload ) {

		$response = wp_remote_request(
			$url,
			array(
				'method'      => 'POST',
				'timeout'     => 3,
				'redirection' => 0,
				'httpversion' => '1.1',
				'blocking'    => true,
				'headers'     => array(),
				'body'        => $payload,
			)
		);

		// With `blocking => false` we can't see HTTP-level failures
		// (the platform's own audit_log is the source of truth there).
		// But local-side failures still return a WP_Error before the
		// request hits the wire: missing curl, DNS resolver gone, URL
		// malformed, etc. Surface those to the WC logger so an admin
		// debugging "why aren't my abandoned carts appearing in
		// Zypento?" has somewhere to look. Log location:
		// WooCommerce → Status → Logs → zypento-cart-recovery-*.
		if ( is_wp_error( $response ) ) {
			self::log( $url, $response );
		}

		return null;

	}

	/**
	 * Write a one-line failure record to WC's logger when available,
	 * fall back to PHP error_log otherwise. Best-effort — logging must
	 * never break the cart-tracking call.
	 */
	private static function log( $url, $wp_error ) {

		$msg = sprintf(
			'[zypento-ac] request to %s failed: %s',
			$url,
			$wp_error->get_error_message()
		);

		try {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error(
					$msg,
					array( 'source' => 'zypento-cart-recovery' )
				);
				return;
			}
		} catch ( \Throwable $e ) { /* swallow */ }

		// Fallback: PHP error log. Tagged so admins can grep.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( $msg );

	}

	/**
	 * Notify Zypento that a recovery email's cart-link was clicked.
	 *
	 * Sends the per-email token (zypento_ac_t URL param) the email
	 * composer minted at compose time. The platform looks the token
	 * up in recovery_message_links to attribute the click to the
	 * exact email that sent it — works cross-device because the
	 * token is self-identifying.
	 *
	 * Fire-and-forget — a click ping failure must not break the
	 * customer's checkout flow.
	 *
	 * @param string $token      Per-email token from the recovery
	 *                           URL (zypento_ac_t param). Required.
	 * @param string $session_id The plugin's session cookie value if
	 *                           present (informational hint).
	 * @param string $code       The zypento_ac_code URL param —
	 *                           informational only ('none' or coupon).
	 * @return void
	 */
	public function link_clicked( $token, $session_id, $code ) {

		global $zypento_ac_objects;

		if ( '' === (string) $token ) {
			return;
		}

		$options = $zypento_ac_objects['utilities']->get_api_keys();
		if ( ! $options ) {
			return;
		}

		$url = ZYPENTO_AC_API_BASE . 'cart/link-clicked';

		$payload = array(
			'business_id' => $options['business_id'],
			'api_key'     => $options['api_key'],
			'token'       => (string) $token,
			'identifier'  => (string) $session_id,
			'code'        => (string) $code,
		);

		$this->request( $url, $payload );

	}

	/**
	 * Surgical customer-info merge for an existing cart row.
	 *
	 * Used by the checkout-info-capture JS shim. Doesn't touch cart
	 * items — only merges email + name into the stored cart JSON.
	 * The full cart payload (with items) is owned by add_cart(); that
	 * path can't be reused from the REST handler because WC()->cart
	 * isn't reliably populated in REST API context and would overwrite
	 * the cart row's items with empty.
	 *
	 * Method name retained for backwards-compat; covers email + name.
	 *
	 * @param string $session_id The plugin's own session cookie value.
	 * @param string $email      The customer's billing email (required).
	 * @param string $first_name Captured billing first name. Optional.
	 * @param string $last_name  Captured billing last name. Optional.
	 * @return void
	 */
	public function update_email( $session_id, $email, $first_name = '', $last_name = '' ) {

		global $zypento_ac_objects;

		$options = $zypento_ac_objects['utilities']->get_api_keys();

		if ( ! $options ) {
			return;
		}

		$url = ZYPENTO_AC_API_BASE . 'cart/update-email';

		$payload = array(
			'business_id' => $options['business_id'],
			'api_key'     => $options['api_key'],
			'identifier'  => $session_id,
			'email'       => $email,
		);

		// Only include name fields when populated — the platform side
		// merges only what's present, so omitting an empty value
		// preserves any previously-stored value.
		if ( '' !== (string) $first_name ) {
			$payload['first_name'] = $first_name;
		}
		if ( '' !== (string) $last_name ) {
			$payload['last_name'] = $last_name;
		}

		$this->request( $url, $payload );

	}

	/**
	 * Closes a cart in the Zypento system.
	 *
	 * @param array $cart The cart data to be closed.
	 * @return void
	 */
	public function close_cart( $cart ) {

		global $zypento_ac_objects;

		$options = $zypento_ac_objects['utilities']->get_api_keys();

		if ( ! $options ) {
			return;
		}

		$url = ZYPENTO_AC_API_BASE . 'cart/delete';

		// Raw values — same rationale as add_cart() above.
		$payload = array(
			'business_id' => $options['business_id'],
			'api_key'     => $options['api_key'],
			'identifier'  => $cart['session_id'],
		);

		$this->request( $url, $payload );

	}


	/**
	 * Recovers a cart in the Zypento system.
	 *
	 * @param array $cart The cart data to be recovered.
	 * @return void
	 */
	public function recover_cart( $cart ) {

		global $zypento_ac_objects;

		$options = $zypento_ac_objects['utilities']->get_api_keys();

		if ( ! $options ) {
			return;
		}

		$url = ZYPENTO_AC_API_BASE . 'cart/recover';

		// Raw values + plain wp_json_encode. JSON_FORCE_OBJECT is
		// avoided (turns cart items[] into objects, breaks forEach on
		// any consumer); esc_html is avoided (was double-escaping —
		// the platform now expects clean JSON and json_decodes once).
		$payload = array(
			'business_id' => $options['business_id'],
			'api_key'     => $options['api_key'],
			'identifier'  => $cart['session_id'],
			'cart'        => wp_json_encode( $cart ),
		);

		$this->request( $url, $payload );

	}

}
