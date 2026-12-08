<?php
namespace WooTrendyolSync\Api;

/**
 * Endpoints and auth were taken from developers.trendyol.com (checked 2026-10-20):
 * - Base URL prod https://apigw.trendyol.com/integration , stage https://stageapigw.trendyol.com/integration
 * - HTTP Basic auth: API Key = username, API Secret = password
 * - User-Agent header required: "{sellerId} - SelfIntegration" or "{sellerId} - {IntegratorName}"
 * - storeFrontCode header: documented as required for international storefronts;
 *   it is only sent when configured. Verified live 2026-10-20: NOT needed for TR (all GETs return 200 without it).
 */
class TrendyolHttpClient implements TrendyolClientInterface {
	const PROD  = 'https://apigw.trendyol.com/integration';
	const STAGE = 'https://stageapigw.trendyol.com/integration';

	protected $seller_id;
	protected $api_key;
	protected $api_secret;
	protected $base;
	protected $store_front;
	protected $integrator;

	public function __construct( $seller_id, $api_key, $api_secret, $stage = false, $store_front = '', $integrator = 'SelfIntegration' ) {
		$this->seller_id   = (string) $seller_id;
		$this->api_key     = (string) $api_key;
		$this->api_secret  = (string) $api_secret;
		$this->base        = $stage ? self::STAGE : self::PROD;
		$this->store_front = (string) $store_front;
		$this->integrator  = $integrator;
	}

	public static function build_url( $base, $seller_id, $path, array $query = array() ) {
		$url = rtrim( $base, '/' ) . str_replace( '{sellerId}', rawurlencode( (string) $seller_id ), $path );
		return $query ? $url . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : $url;
	}

	public function headers() {
		$h = array(
			'Authorization' => 'Basic ' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth required by Trendyol.
				$this->api_key . ':' . $this->api_secret
			),
			'User-Agent'    => $this->seller_id . ' - ' . $this->integrator,
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json',
		);
		if ( '' !== $this->store_front ) {
			$h['storeFrontCode'] = $this->store_front;
		}
		return $h;
	}

	/**
	 * Low-level transport. Overridden in unit tests so no real HTTP call is made.
	 * @return array{code:int,body:string}
	 */
	protected function transport( $method, $url, array $args ) {
		$args['method'] = $method;
		$res            = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			throw new TrendyolException( esc_html( $res->get_error_message() ) );
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $res ),
			'body' => (string) wp_remote_retrieve_body( $res ),
		);
	}

	protected function request( $method, $path, array $query = array(), $body = null ) {
		$args = array(
			'headers' => $this->headers(),
			'timeout' => 30,
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res  = $this->transport( $method, self::build_url( $this->base, $this->seller_id, $path, $query ), $args );
		$code = $res['code'];
		$json = json_decode( $res['body'], true );
		if ( $code < 200 || $code >= 300 ) {
			throw new TrendyolException( esc_html( sprintf( 'Trendyol HTTP %d: %s', $code, substr( $res['body'], 0, 500 ) ) ), (int) $code );
		}
		return is_array( $json ) ? $json : array();
	}

	public function update_price_and_inventory( array $items ) {
		$json = $this->request( 'POST', '/inventory/sellers/{sellerId}/products/price-and-inventory', array(), array( 'items' => array_values( $items ) ) );
		return isset( $json['batchRequestId'] ) ? (string) $json['batchRequestId'] : '';
	}

	public function get_batch_request( $batch_request_id ) {
		return $this->request( 'GET', '/product/sellers/{sellerId}/products/batch-requests/' . rawurlencode( $batch_request_id ) );
	}
}
