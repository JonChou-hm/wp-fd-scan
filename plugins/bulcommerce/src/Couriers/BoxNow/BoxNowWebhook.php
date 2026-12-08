<?php
/**
 * Receives BOX NOW parcel events (the partner webhook) so statuses change
 * right away instead of at the next hourly check.
 *
 * BOX NOW documents no signature for these calls, so an event is only a hint:
 * the address carries a secret key, the parcel must be an active waybill of an
 * order, and the status is then read from the BOX NOW API itself — a forged
 * call can at most trigger one extra status check per parcel per minute.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\BoxNow;

use BulCommerce\Shipping\WaybillService;

final class BoxNowWebhook {

	public const KEY_OPTION = 'bulcom_boxnow_webhook_key';

	/** @param \Closure(\WC_Order[]):mixed|null $refresh */
	public function __construct( private ?\Closure $refresh = null ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public static function key(): string {
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( strlen( $key ) < 32 ) {
			$key = wp_generate_password( 40, false );
			update_option( self::KEY_OPTION, $key, false );
		}
		return $key;
	}

	public static function url(): string {
		return add_query_arg( 'key', self::key(), rest_url( 'bulcom/v1/boxnow/events' ) );
	}

	public function routes(): void {
		register_rest_route(
			'bulcom/v1',
			'/boxnow/events',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn( \WP_REST_Request $r ) => hash_equals( self::key(), (string) $r->get_param( 'key' ) ),
				'callback'            => array( $this, 'receive' ),
			)
		);
	}

	public function receive( \WP_REST_Request $request ): \WP_REST_Response {
		$body   = $request->get_json_params();
		$data   = is_array( $body['data'] ?? null ) ? $body['data'] : ( is_array( $body ) ? $body : array() );
		$parcel = is_string( $data['parcelId'] ?? null ) ? trim( $data['parcelId'] ) : '';
		if ( '' === $parcel || ! preg_match( '/^[A-Za-z0-9-]{1,40}$/', $parcel ) ) {
			return new \WP_REST_Response( array( 'accepted' => false ), 200 );
		}
		// A recently-handled parcel is not reprocessed, so repeated calls for the same event cost nothing.
		$throttle = 'bulcom_boxnow_event_' . md5( $parcel );
		if ( get_transient( $throttle ) ) {
			return new \WP_REST_Response( array( 'accepted' => true ), 200 );
		}
		if ( 'yes' !== \BulCommerce\Shipping\CourierProfiles::get( BoxNowCourier::ID )->get( 'sync_statuses' ) ) {
			return new \WP_REST_Response( array( 'accepted' => false ), 200 );
		}
		$orders = WaybillService::orders_by_waybill( BoxNowCourier::ID, $parcel );
		// And the same parcel among FluentCart's own shipments, which are in its own tables: a shop
		// selling through FluentCart answered this push with "not mine" and learned what the courier
		// had said only at the next hourly round.
		$fluent = \BulCommerce\Store::has_fluent()
			? \BulCommerce\FluentCart\StatusSync::refresh_waybill( \BulCommerce\Shipping\CourierProfiles::get( BoxNowCourier::ID ), $parcel )
			: 0;
		if ( ! $orders && 0 === $fluent ) {
			return new \WP_REST_Response( array( 'accepted' => false ), 200 );
		}
		if ( ! $orders ) {
			// The parcel is a FluentCart one and has been dealt with above.
			set_transient( $throttle, 1, MINUTE_IN_SECONDS );
			return new \WP_REST_Response( array( 'accepted' => true ), 200 );
		}
		try {
			$this->refresh ? ( $this->refresh )( $orders ) : ( new WaybillService() )->refresh( $orders );
		} catch ( \Throwable $e ) {
			// Do not set the throttle on failure, so BOX NOW's retry reprocesses the event instead of it being lost.
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'BulCommerce: BOX NOW webhook refresh failed: ' . $e->getMessage(), array( 'source' => 'bulcommerce' ) );
			}
			return new \WP_REST_Response( array( 'accepted' => false ), 200 );
		}
		// Only now, after it was handled, throttle repeats of the same event.
		set_transient( $throttle, 1, MINUTE_IN_SECONDS );
		return new \WP_REST_Response( array( 'accepted' => true ), 200 );
	}
}
