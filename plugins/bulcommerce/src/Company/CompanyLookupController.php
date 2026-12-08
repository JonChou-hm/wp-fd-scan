<?php
/**
 * GET bulcom/v1/company?eik=… for the checkout: company name, address and VAT
 * number of a VAT-registered company. Public (buyers are often guests), so each
 * visitor is limited to a few lookups per ten minutes.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Company;

final class CompanyLookupController {

	public const LIMIT = 20;

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		register_rest_route(
			'bulcom/v1',
			'/company',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'eik' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => array( $this, 'lookup' ),
			)
		);
	}

	public const GLOBAL_LIMIT = 300;

	/** "woocommerce-" actions get a nonce tied to the shop session for guests, not one shared by every guest. */
	private const NONCE_ACTION = 'woocommerce-bulcom-company-lookup';

	public static function nonce(): string {
		return wp_create_nonce( self::NONCE_ACTION );
	}

	public function lookup( \WP_REST_Request $request ) {
		// The nonce shows the call came from a page of this shop and relaxes the rate limit — but it is
		// NOT required. WooCommerce ties a guest's nonce to their cart session, which is unreliable in a
		// REST context (behind a CDN, in incognito), so requiring it 403'd the EIK auto-fill for most
		// guests. The endpoint only reads public VIES data and is rate limited either way.
		$trusted = (bool) wp_verify_nonce( (string) $request->get_header( 'x_bulcom_nonce' ), self::NONCE_ACTION );
		if ( ! EikValidator::is_valid( EikValidator::normalize( (string) $request['eik'] ) ) ) {
			return rest_ensure_response(
				array(
					'status'  => CompanyLookup::INVALID_EIK,
					'message' => __( 'This EIK is not valid.', 'bulcommerce' ),
				)
			); // no VIES call, so nothing counted
		}
		// A company VIES already answered for is served from the cache and costs nothing: not counted.
		$eik    = EikValidator::normalize( (string) $request['eik'] );
		$vat    = VatNumber::parse( 'BG' . substr( $eik, 0, 9 ) );
		$cached = $vat && is_array( get_transient( 'bulcom_vies_' . md5( (string) $vat ) ) );
		if ( ! $cached ) {
			// Per visitor: the shop session, and the address too (a new session is only a dropped cookie
			// away), with room for many buyers behind one address.
			$limits = array(
				// A trusted (nonce-bearing) call gets the wider limit; an untrusted one the base limit,
				// enough for a real buyer's few lookups but not for using the shop as a VIES proxy.
				'lookup:ip:' . \BulCommerce\Support\RateLimit::client_ip() => $trusted ? self::LIMIT * 5 : self::LIMIT,
				'lookup:all'                                                  => self::GLOBAL_LIMIT,
			);
			if ( function_exists( 'WC' ) && WC()->session ) {
				$limits[ 'lookup:session:' . WC()->session->get_customer_id() ] = self::LIMIT;
			}
			if ( ! \BulCommerce\Support\RateLimit::hit( $limits ) ) {
				return new \WP_Error( 'bulcom_too_many', __( 'Too many company lookups. Please fill in the details yourself or try again in a few minutes.', 'bulcommerce' ), array( 'status' => 429 ) );
			}
		}

		$result = ( new CompanyLookup() )->lookup( (string) $request['eik'] );
		$result['message'] = match ( $result['status'] ) {
			CompanyLookup::FOUND          => __( 'Company details filled in from the EU VAT register (VIES). Please check them.', 'bulcommerce' ),
			CompanyLookup::NOT_REGISTERED => __( 'The company is not in the EU VAT register (VIES). Please fill in its details.', 'bulcommerce' ),
			CompanyLookup::INVALID_EIK    => __( 'This EIK is not valid.', 'bulcommerce' ),
			default                       => __( 'Company details cannot be looked up right now. Please fill them in.', 'bulcommerce' ),
		};
		$response = rest_ensure_response( $result );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
