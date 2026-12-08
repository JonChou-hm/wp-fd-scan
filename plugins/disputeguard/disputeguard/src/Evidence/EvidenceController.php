<?php
/**
 * REST endpoint answering signed evidence.requested callbacks.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Evidence;

use DisputeGuard\WooCommerce\Api\Client;
use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Logger;
use DisputeGuard\WooCommerce\Security\InvalidSignature;
use DisputeGuard\WooCommerce\Security\SignatureVerifier;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Sync\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * POST /wp-json/disputeguard/v1/evidence (connect-protocol.md §4).
 *
 * 401 on bad signature, 404 when no order matches, 200 + EvidenceResponse otherwise
 * (or 202 + async push when the `disputeguard_evidence_async` filter opts in).
 */
class EvidenceController {

	const ASYNC_HOOK = 'disputeguard_submit_evidence';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Order locator.
	 *
	 * @var OrderLocator
	 */
	private $locator;

	/**
	 * Evidence builder.
	 *
	 * @var EvidenceBuilder
	 */
	private $builder;

	/**
	 * API client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Queue.
	 *
	 * @var Queue
	 */
	private $queue;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param OrderLocator    $locator  Locator.
	 * @param EvidenceBuilder $builder  Builder.
	 * @param Client          $client   Client.
	 * @param Queue           $queue    Queue.
	 * @param Logger          $logger   Logger.
	 */
	public function __construct( Settings $settings, OrderLocator $locator, EvidenceBuilder $builder, Client $client, Queue $queue, Logger $logger ) {
		$this->settings = $settings;
		$this->locator  = $locator;
		$this->builder  = $builder;
		$this->client   = $client;
		$this->queue    = $queue;
		$this->logger   = $logger;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( self::ASYNC_HOOK, array( $this, 'submit_async' ), 10, 2 );
	}

	/**
	 * Register the REST route.
	 */
	public function register_routes(): void {
		register_rest_route(
			Config::REST_NAMESPACE,
			Config::REST_EVIDENCE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'authorize' ),
			)
		);
	}

	/**
	 * Permission callback: verify the HMAC signature over the raw body.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function authorize( $request ) {
		$verifier = new SignatureVerifier( $this->settings->signing_secret() );
		$header   = $request->get_header( 'x_disputeguard_signature' );

		try {
			$verifier->verify( (string) $request->get_body(), is_string( $header ) ? $header : null );
		} catch ( InvalidSignature $e ) {
			// Unsigned POSTs are public noise: WooCommerce log only, once a minute, never the settings page log.
			if ( false === get_transient( 'disputeguard_rejected_log' ) ) {
				set_transient( 'disputeguard_rejected_log', 1, MINUTE_IN_SECONDS );
				$delivery = $request->get_header( 'x_disputeguard_delivery' );
				$this->logger->warning_wc_only(
					'Rejected evidence callback: ' . $e->getMessage(),
					array(
						'reason'   => $e->reason(),
						'delivery' => substr( sanitize_text_field( is_string( $delivery ) ? $delivery : '' ), 0, 64 ),
					)
				);
			}
			return new \WP_Error( 'disputeguard_invalid_signature', __( 'Invalid signature.', 'disputeguard' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * Handle a verified callback.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle( $request ) {
		$payload = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $payload ) ) {
			return self::respond( array( 'message' => 'Invalid JSON body.' ), 400 );
		}

		$type = isset( $payload['type'] ) ? (string) $payload['type'] : (string) $request->get_header( 'x_disputeguard_event' );
		if ( 'evidence.requested' !== $type ) {
			// Acknowledge unknown event types so the platform does not retry them.
			return self::respond( array( 'received' => true ), 200 );
		}

		$data       = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : array();
		$dispute_id = isset( $data['dispute']['id'] ) ? (string) $data['dispute']['id'] : '';

		$order = $this->locator->locate( $data );
		if ( null === $order ) {
			$this->logger->info( 'Evidence requested for a dispute with no matching order.', array( 'dispute' => $dispute_id ) );
			return self::respond( array( 'message' => 'No matching order.' ), 404 );
		}

		/**
		 * Filters whether evidence is built asynchronously (202 + POST /disputes/{id}/evidence).
		 * Useful for very large stores where building evidence may approach the 20s timeout.
		 *
		 * @param bool      $async Whether to answer asynchronously.
		 * @param \WC_Order $order Order.
		 * @param array     $data  evidence.requested data.
		 */
		if ( '' !== $dispute_id && apply_filters( 'disputeguard_evidence_async', false, $order, $data ) ) {
			$this->queue->enqueue(
				self::ASYNC_HOOK,
				array(
					'order_id'   => (int) $order->get_id(),
					'dispute_id' => $dispute_id,
				)
			);
			return self::respond( array( 'queued' => true ), 202 );
		}

		try {
			$evidence = $this->builder->build( $order, $data );
		} catch ( \Throwable $e ) {
			$this->logger->error( sprintf( 'Building evidence for order #%s failed: %s', $order->get_order_number(), $e->getMessage() ) );
			return self::respond( array( 'message' => 'Evidence could not be built.' ), 500 );
		}

		$this->logger->info( sprintf( 'Answered evidence request for order #%s.', $order->get_order_number() ), array( 'dispute' => $dispute_id ) );

		return self::respond( $evidence, 200 );
	}

	/**
	 * Job: build evidence and push it via POST /disputes/{id}/evidence.
	 *
	 * @param int|string $order_id   Order id.
	 * @param string     $dispute_id Dispute id.
	 */
	public function submit_async( $order_id, $dispute_id ): void {
		$order = $this->locator->by_id( (string) $order_id );
		if ( null === $order || '' === (string) $dispute_id ) {
			return;
		}
		$response = $this->client->submit_evidence( (string) $dispute_id, $this->builder->build( $order ) );
		if ( ! $response->ok() && 409 !== $response->status() ) {
			$this->logger->error( sprintf( 'Pushing evidence for dispute %s failed: %s', $dispute_id, $response->summary() ) );
		}
	}

	/**
	 * JSON response that is never cached.
	 *
	 * @param array<string, mixed> $body   Body.
	 * @param int                  $status Status.
	 * @return \WP_REST_Response
	 */
	private static function respond( array $body, int $status ) {
		if ( empty( $body['fields'] ) && array_key_exists( 'fields', $body ) ) {
			$body['fields'] = new \stdClass(); // Encode as {} rather than [].
		}
		$response = new \WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
