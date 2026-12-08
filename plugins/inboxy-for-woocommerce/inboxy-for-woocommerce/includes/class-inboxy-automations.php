<?php
/**
 * The store's WhatsApp messages, as Inboxy sets them up.
 *
 * ONE ENGINE PER MESSAGE (2026-10-19)
 * -----------------------------------
 * Until 2.0.6 this tab installed three Inboxy automations ("recipes"): order
 * status updates, abandoned cart recovery and review requests. Inboxy now
 * sets those messages up on its own pages — «Abandoned carts» (up to three
 * reminders, delays, discount codes) and «Order updates» (shipped, out for
 * delivery, delivered, review request, cancelled, refunded, each with its own
 * approved template) — the same way for every store platform. Running a recipe
 * next to them messaged the customer twice.
 *
 * So the tab reads, it does not install. It shows the store's real state from
 * Inboxy (`GET /api/v1/woocommerce/messages-setup`), links to the Inboxy page
 * for this store, and offers to pause an older recipe that still sends one of
 * those messages. It makes no judgement of its own: every state and every
 * reason printed is the one Inboxy returned.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the messages setup from Inboxy, with a short cache.
 */
class Inboxy_Automations {

	/**
	 * Transient holding the last successful read.
	 */
	const CACHE_KEY = 'inboxy_messages_setup';

	/**
	 * How long that read is trusted. Short: a merchant who just switched a
	 * message on in Inboxy comes straight back here to look.
	 */
	const CACHE_TTL = 2 * MINUTE_IN_SECONDS;

	/**
	 * Where the Inboxy pages live.
	 */
	const APP_URL = 'https://app.inboxy.chat';

	/**
	 * The two kinds of message Inboxy sets up on its own pages.
	 */
	const KINDS = array( 'CART_REMINDERS', 'ORDER_UPDATES' );

	/**
	 * The store's setup, from cache when fresh.
	 *
	 * @param bool $force True to bypass the cache, e.g. after a write.
	 * @return array {
	 *     @type bool   $ok    Whether a setup is available at all.
	 *     @type string $error Why not, when $ok is false.
	 *     @type bool   $stale True when this is a cached read after a failed refresh.
	 *     @type array  $setup The setup, exactly as Inboxy returned it.
	 * }
	 */
	public static function setup( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$security = new Inboxy_Security();
		$token    = $security->get_api_token();

		if ( ! $token ) {
			return self::failure( __( 'Connect the plugin to Inboxy first.', 'inboxy-for-woocommerce' ) );
		}

		$api      = new Inboxy_API( $token );
		$response = $api->get_messages_setup( self::site_host() );

		if ( is_wp_error( $response ) ) {
			return self::failure( $response->get_error_message() );
		}

		$state = array(
			'ok'    => true,
			'error' => '',
			'stale' => false,
			'setup' => is_array( $response ) ? $response : array(),
		);

		set_transient( self::CACHE_KEY, $state, self::CACHE_TTL );

		return $state;
	}

	/**
	 * Forget the cached read, so the next one is live.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * A read that could not be refreshed, falling back to the last good one.
	 *
	 * @param string $message Why the live read failed.
	 * @return array A setup array, possibly the previous one marked stale.
	 */
	private static function failure( $message ) {
		$cached = get_transient( self::CACHE_KEY );

		if ( is_array( $cached ) ) {
			$cached['stale'] = true;
			$cached['error'] = $message;
			return $cached;
		}

		return array(
			'ok'    => false,
			'error' => $message,
			'stale' => false,
			'setup' => array(),
		);
	}

	/**
	 * This site's host, so Inboxy picks this store when the company has several.
	 *
	 * @return string The host, or '' when WordPress cannot say.
	 */
	public static function site_host() {
		$host = function_exists( 'home_url' ) ? wp_parse_url( home_url(), PHP_URL_HOST ) : '';
		return is_string( $host ) ? $host : '';
	}

	/**
	 * The Inboxy page Inboxy named for this store, as an absolute URL.
	 *
	 * Only the two e-commerce pages are accepted, so a response can never turn
	 * this button into a link somewhere else.
	 *
	 * @param mixed  $path     The `path` Inboxy returned.
	 * @param string $fallback The page to open when the path is missing or odd.
	 * @return string The URL.
	 */
	public static function page_url( $path, $fallback ) {
		$path = is_string( $path ) ? $path : '';
		if ( ! preg_match( '#^/e-commerce/(abandoned-carts|order-updates)(\?storeId=[A-Za-z0-9_-]{1,64})?$#', $path ) ) {
			$path = $fallback;
		}
		return self::APP_URL . $path;
	}

	/**
	 * The merchant-facing label for the cart reminders' phase.
	 *
	 * @param string $phase One of Inboxy's setup phases.
	 * @return string A translated label.
	 */
	public static function phase_label( $phase ) {
		switch ( $phase ) {
			case 'ACTIVE':
				return __( 'Running', 'inboxy-for-woocommerce' );
			case 'PAUSED':
				return __( 'Paused', 'inboxy-for-woocommerce' );
			case 'IN_REVIEW':
				return __( 'Waiting for Meta approval', 'inboxy-for-woocommerce' );
			case 'DRAFT':
				return __( 'Draft, not sent to Meta yet', 'inboxy-for-woocommerce' );
			case 'REJECTED':
				return __( 'Rejected by Meta', 'inboxy-for-woocommerce' );
			default:
				return __( 'Not set up', 'inboxy-for-woocommerce' );
		}
	}

	/**
	 * The merchant-facing label for one order-update message's state.
	 *
	 * @param string $state One of Inboxy's card states.
	 * @return string A translated label.
	 */
	public static function card_state_label( $state ) {
		switch ( $state ) {
			case 'active':
				return __( 'Running', 'inboxy-for-woocommerce' );
			case 'paused':
				return __( 'Paused', 'inboxy-for-woocommerce' );
			case 'review':
				return __( 'Waiting for Meta approval', 'inboxy-for-woocommerce' );
			case 'rejected':
				return __( 'Rejected by Meta', 'inboxy-for-woocommerce' );
			default:
				return __( 'Not set up', 'inboxy-for-woocommerce' );
		}
	}

	/**
	 * The merchant-facing name of one order-update message.
	 *
	 * @param string $event One of Inboxy's order-update events.
	 * @return string A translated name.
	 */
	public static function event_label( $event ) {
		switch ( $event ) {
			case 'SHIPPED':
				return __( 'Order shipped', 'inboxy-for-woocommerce' );
			case 'OUT_FOR_DELIVERY':
				return __( 'Out for delivery', 'inboxy-for-woocommerce' );
			case 'DELIVERED':
				return __( 'Delivered', 'inboxy-for-woocommerce' );
			case 'REVIEW_REQUEST':
				return __( 'Review request', 'inboxy-for-woocommerce' );
			case 'CANCELLED':
				return __( 'Cancelled', 'inboxy-for-woocommerce' );
			case 'REFUNDED':
				return __( 'Refunded', 'inboxy-for-woocommerce' );
			default:
				return (string) $event;
		}
	}

	/**
	 * The older automations still sending one kind of message.
	 *
	 * @param array  $setup The setup Inboxy returned.
	 * @param string $kind  CART_REMINDERS or ORDER_UPDATES.
	 * @return array List of `array( 'id', 'name', 'recipe', 'awaiting', 'doubling' )`.
	 */
	public static function still_running( array $setup, $kind ) {
		$items = isset( $setup['stillRunning'] ) && is_array( $setup['stillRunning'] ) ? $setup['stillRunning'] : array();
		$out   = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['kind'], $item['id'] ) || $kind !== $item['kind'] ) {
				continue;
			}
			$out[] = array(
				'id'       => (string) $item['id'],
				'name'     => isset( $item['name'] ) ? (string) $item['name'] : '',
				'recipe'   => ! empty( $item['recipe'] ),
				'awaiting' => isset( $item['state'] ) && 'AWAITING_APPROVAL' === $item['state'],
				// False when Inboxy's page is not set up for this store yet: the
				// older automation is then the only sender, not a duplicate.
				'doubling' => ! isset( $item['doubling'] ) || ! empty( $item['doubling'] ),
			);
		}

		return $out;
	}

	/**
	 * Whether a submitted kind is one Inboxy knows.
	 *
	 * @param string $kind The submitted kind.
	 * @return bool
	 */
	public static function is_kind( $kind ) {
		return in_array( $kind, self::KINDS, true );
	}
}
