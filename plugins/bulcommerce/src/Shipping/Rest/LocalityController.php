<?php
/**
 * Public read-only endpoints for the checkout pickers.
 *
 * The data is each courier's public nomenclature, served from the local
 * copy; no request reaches a courier from here.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Rest;

use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Nomenclature;

final class LocalityController {

	/**
	 * The entry point the boot sequence names without loading this file.
	 *
	 * Routes are all this class has, and routes exist only on a REST request, so naming the class in
	 * the hook instead of building it means the shop's pages never read it.
	 */
	public static function add_routes(): void {
		( new self() )->routes();
	}

	public function routes(): void {
		$couriers = implode( '|', array_map( 'preg_quote', array_keys( CourierProfiles::all() ) ) );
		register_rest_route(
			'bulcom/v1',
			'/(?P<courier>' . $couriers . ')/localities',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'       => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'rate'    => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'lockers' => array(
						'type'     => 'boolean',
						'required' => false,
					),
					'offices' => array(
						'type'     => 'boolean',
						'required' => false,
					),
				),
				'callback'            => array( $this, 'localities' ),
			)
		);
		register_rest_route(
			'bulcom/v1',
			'/(?P<courier>' . $couriers . ')/offices',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'city_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'rate'    => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => array( $this, 'offices' ),
			)
		);
		register_rest_route(
			'bulcom/v1',
			'/(?P<courier>' . $couriers . ')/streets',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'city_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'q'       => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => array( $this, 'streets' ),
			)
		);
		register_rest_route(
			'bulcom/v1',
			'/(?P<courier>' . $couriers . ')/map',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'rate' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => array( $this, 'map' ),
			)
		);
		register_rest_route(
			'bulcom/v1',
			'/(?P<courier>' . $couriers . ')/office-search',
			array(
				'methods'             => 'GET',
				'permission_callback' => static fn() => current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' ),
				'args'                => array(
					'q'       => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'lockers' => array(
						'type'     => 'boolean',
						'required' => false,
					),
				),
				'callback'            => array( $this, 'office_search' ),
			)
		);
	}

	/** Offices matching a search, for the admin's lists (sender office, an order's office). */
	public function office_search( \WP_REST_Request $request ) {
		$profile = CourierProfiles::all()[ (string) $request['courier'] ] ?? null;
		if ( ! $profile ) {
			return new \WP_Error( 'bulcom_unknown', __( 'Unknown courier.', 'bulcommerce' ), array( 'status' => 404 ) );
		}
		$places = $profile->nomenclature();
		if ( ! $places->loaded() ) {
			// Tell the admin the offices are not there yet, instead of an empty list that looks like "no matches".
			return new \WP_Error( 'bulcom_not_loaded', __( 'The courier\'s offices are not loaded yet. Load the courier data first.', 'bulcommerce' ), array( 'status' => 503 ) );
		}
		$items = array_map(
			static fn( array $o ) => array(
				'code'      => (string) $o['code'],
				'name'      => (string) $o['name'],
				'city'      => (string) $o['city'],
				'is_locker' => ! empty( $o['is_locker'] ),
			),
			$places->search_offices( (string) $request['q'], rest_sanitize_boolean( $request['lockers'] ?? true ) )
		);
		return rest_ensure_response( array( 'items' => $items ) );
	}

	public function localities( \WP_REST_Request $request ) {
		$profile = CourierProfiles::all()[ (string) $request['courier'] ] ?? null;
		if ( ! $profile || ! $profile->enabled() ) {
			return new \WP_Error( 'bulcom_disabled', __( 'Courier delivery is not available.', 'bulcommerce' ), array( 'status' => 404 ) );
		}
		$places = $profile->nomenclature();
		if ( ! $places->loaded() ) {
			return new \WP_Error( 'bulcom_not_loaded', __( 'The list of localities is not loaded yet. Please try again later.', 'bulcommerce' ), array( 'status' => 503 ) );
		}
		// A public endpoint that runs a leading-wildcard search over the courier's localities, so it is
		// rate limited like the streets one: a visitor gets a buyer's share, the site a busy day's, and a
		// flood of distinct queries cannot be turned into unbounded database work.
		if ( ! self::within_limits( 'localities' ) ) {
			return rest_ensure_response( array( 'items' => array() ) );
		}
		// The point types the picker is for: the block checkout sends the chosen rate, the classic one puts
		// the method's point types straight in the URL (only for a pickup method; address delivery sends
		// neither). A pickup method then suggests only towns that have a point of a kind it offers, instead
		// of any town the courier reaches (which would show an empty point list after it is chosen).
		if ( '' !== (string) ( $request['rate'] ?? '' ) ) {
			[ $lockers, $offices, $pickup ] = self::kinds( (string) $request['rate'] );
		} elseif ( null !== $request->get_param( 'lockers' ) || null !== $request->get_param( 'offices' ) ) {
			$lockers = rest_sanitize_boolean( $request['lockers'] ?? true );
			$offices = rest_sanitize_boolean( $request['offices'] ?? true );
			$pickup  = true;
		} else {
			$lockers = true;
			$offices = true;
			$pickup  = false;
		}
		$items = array_map(
			static fn( array $c ) => array(
				'id'        => $c['id'],
				'name'      => $c['name'],
				'post_code' => $c['post_code'],
				'region'    => $c['region'],
				// A town abroad shows its country where a Bulgarian one shows its province, so the
				// picker must not write "province" in front of it.
				'abroad'    => ! Nomenclature::is_domestic( $c ),
			),
			$places->search_cities( (string) $request['q'], 15, $lockers, $offices, $pickup )
		);
		$response = rest_ensure_response( array( 'items' => $items ) );
		// Cache a real answer, but never a transient empty one (asked before the nomenclature had
		// loaded, or while the credentials were wrong): an empty result kept for an hour would hide
		// a locality that actually exists, so the buyer types the full name and is told there is none.
		$response->header( 'Cache-Control', $items ? 'public, max-age=3600' : 'no-store' );
		return $response;
	}

	public function offices( \WP_REST_Request $request ) {
		$profile = CourierProfiles::all()[ (string) $request['courier'] ] ?? null;
		if ( ! $profile || ! $profile->enabled() ) {
			return new \WP_Error( 'bulcom_disabled', __( 'Courier delivery is not available.', 'bulcommerce' ), array( 'status' => 404 ) );
		}
		[ $lockers, $offices ] = self::kinds( (string) $request['rate'] );
		return rest_ensure_response( array( 'items' => $profile->nomenclature()->offices_in_city( (int) $request['city_id'], $lockers, $offices ) ) );
	}

	/** Streets and quarters of the chosen locality for the address fields; none when the courier cannot say. */
	public function streets( \WP_REST_Request $request ) {
		$profile = CourierProfiles::all()[ (string) $request['courier'] ] ?? null;
		if ( ! $profile || ! $profile->enabled() ) {
			return new \WP_Error( 'bulcom_disabled', __( 'Courier delivery is not available.', 'bulcommerce' ), array( 'status' => 404 ) );
		}
		$query = mb_substr( trim( (string) $request['q'] ), 0, 60 );
		// The suggestions ask the courier with the shop's own account: a visitor gets a buyer's share
		// of them, and the site as a whole a busy day's; beyond that the buyer types the street as it is.
		if ( ! self::within_limits( 'streets' ) ) {
			return rest_ensure_response( array( 'items' => array() ) );
		}
		$failed = ! $profile->has_credentials();
		try {
			$items = $failed ? array() : $profile->streets( (int) $request['city_id'], $query );
		} catch ( \BulCommerce\Shipping\CourierError $e ) {
			$items  = array(); // the buyer types the street as it is; the courier's list is only a help
			$failed = true;
		}
		$response = rest_ensure_response(
			array(
				'items' => array_map(
					static fn( array $s ) => array(
						'id'   => (int) $s['id'],
						'name' => (string) $s['name'],
						'kind' => (string) $s['kind'],
					),
					$items
				),
			)
		);
		// An answer the courier could not give is not kept by browsers or a CDN.
		$response->header( 'Cache-Control', $failed ? 'no-store' : 'public, max-age=3600' );
		return $response;
	}

	/** Counts a request; false once a visitor or the whole site has made too many in ten minutes. */
	private static function within_limits( string $what ): bool {
		return \BulCommerce\Support\RateLimit::hit(
			array(
				$what . ':ip:' . \BulCommerce\Support\RateLimit::client_ip() => 120,
				$what . ':all'                                                  => 3000,
			)
		);
	}

	/**
	 * Every office and locker of the courier that has a place on the map, for the map shown in the
	 * checkout before a town is chosen: a pin gives both the town and the office.
	 */
	public function map( \WP_REST_Request $request ) {
		$profile = CourierProfiles::all()[ (string) $request['courier'] ] ?? null;
		if ( ! $profile || ! $profile->enabled() || ! $profile->map_inline() ) {
			return new \WP_Error( 'bulcom_disabled', __( 'Courier delivery is not available.', 'bulcommerce' ), array( 'status' => 404 ) );
		}
		[ $lockers, $offices ] = self::kinds( (string) $request['rate'] );
		$places = $profile->nomenclature();
		// Built once per list download: the list is public, but reading every office is not cheap.
		$key    = 'bulcom_map_' . md5( $profile->id() . '|' . $profile->environment() . '|' . (int) $lockers . (int) $offices . '|' . $places->synced_at() );
		$items  = get_transient( $key );
		if ( is_array( $items ) ) {
			$response = rest_ensure_response( array( 'items' => $items ) );
			// Never serve an empty list as cacheable: it would hide offices that appeared since (as the
			// localities endpoint guards too).
			$response->header( 'Cache-Control', $items ? 'public, max-age=3600' : 'no-store' );
			return $response;
		}
		// Only the expensive build below is throttled, not a cached hit above: reading every office of the
		// courier is not cheap, and without this an anonymous flood of cache-missing calls (a courier whose
		// offices carry no coordinates never caches, so every call rebuilds) could be turned into unbounded
		// reads. An over-limit caller gets an empty, uncacheable answer rather than the work.
		if ( ! self::within_limits( 'map' ) ) {
			$response = rest_ensure_response( array( 'items' => array() ) );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}
		$items = array();
		foreach ( $places->offices() as $o ) {
			$locker = ! empty( $o['is_locker'] );
			if ( ! isset( $o['lat'], $o['lng'], $o['city_id'] ) || ( $locker ? ! $lockers : ! $offices ) ) {
				continue;
			}
			$items[] = array(
				'code'      => (string) $o['code'],
				'name'      => (string) $o['name'],
				'address'   => (string) ( $o['address'] ?? '' ),
				'lat'       => (float) $o['lat'],
				'lng'       => (float) $o['lng'],
				'city_id'   => (int) $o['city_id'],
				'city'      => (string) ( $o['city'] ?? '' ),
				'post_code' => (string) ( $o['post_code'] ?? '' ),
				'is_locker' => $locker,
			);
		}
		// Store only a real answer — never a transient empty one (nomenclature mid-sync, or coordinates not
		// yet present), which would otherwise be served as fresh for 12 hours.
		if ( $items ) {
			set_transient( $key, $items, 12 * HOUR_IN_SECONDS );
		}
		$response = rest_ensure_response( array( 'items' => $items ) );
		$response->header( 'Cache-Control', $items ? 'public, max-age=3600' : 'no-store' );
		return $response;
	}

	/**
	 * The pickup-point kinds a delivery method offers (rate "method:instance"), and whether it is a pickup
	 * method at all: a rate that is not one of ours, or an address method, is not a pickup, so the town
	 * search is not narrowed to towns with a point.
	 *
	 * @return array{0:bool,1:bool,2:bool} lockers, offices, is a pickup method
	 */
	private static function kinds( string $rate ): array {
		// FluentCart names the way of delivering in the rate itself, because it has no method instances to
		// look one up in: bulcom_econt:office, :locker, :address. The same endpoints serve both checkouts.
		$fluent = \BulCommerce\FluentCart\Rate::parse( $rate );
		if ( $fluent ) {
			if ( 'address' === $fluent['type'] ) {
				return array( true, true, false );
			}
			return array( 'locker' === $fluent['type'], 'office' === $fluent['type'], true );
		}
		if ( preg_match( '/^(bulcom_[a-z0-9_]+):(\d+)$/', $rate, $m ) && class_exists( '\WC_Shipping_Zones' ) ) {
			$method = \WC_Shipping_Zones::get_shipping_method( (int) $m[2] );
			if ( $method instanceof \BulCommerce\Shipping\Methods\OfficeMethod && $method->id === $m[1] ) {
				return array( $method->includes_lockers(), $method->includes_offices(), true );
			}
		}
		return array( true, true, false );
	}
}
