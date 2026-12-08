<?php
/**
 * Log endpoints.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * /logs routes.
 */
class Logs_Controller extends Rest_Controller {

	/**
	 * Routes.
	 */
	public function register_routes() {
		$text = array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		);
		$this->route(
			'/logs',
			array(
				'GET'    => array(
					'list_items',
					array(
						'page'       => array(
							'type'    => 'integer',
							'default' => 1,
						),
						'per_page'   => array(
							'type'    => 'integer',
							'default' => 20,
						),
						'status'     => $text,
						'sf_object'  => $text,
						'search'     => $text,
						'date_from'  => $text,
						'date_to'    => $text,
						'wc_type'    => $text,
						'wc_id'      => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'account_id' => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'feed_id'    => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'orderby'    => $text,
						'order'      => $text,
					),
				),
				'DELETE' => array(
					'delete_items',
					array(
						'ids' => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'integer' ),
							'default' => array(),
						),
						'all' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		$this->route( '/logs/(?P<id>\d+)', array( 'GET' => array( 'get_item', $this->id_arg() ) ) );
		$this->route(
			'/logs/resend',
			array(
				'POST' => array(
					'resend',
					array(
						'ids'   => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'required' => true,
						),
						'force' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * GET /logs.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( \WP_REST_Request $request ) {
		$params = $request->get_params();
		$result = wksfc()->log_repository()->query( $params );
		$feeds  = array();
		foreach ( wksfc()->feeds()->all() as $feed ) {
			$feeds[ $feed->id ] = $feed->name;
		}
		foreach ( $result['items'] as &$item ) {
			$item['feed_name'] = $feeds[ $item['feed_id'] ] ?? '';
			$item['wc_url']    = $this->wc_url( $item['wc_type'], $item['wc_id'] );
			$item['sf_url']    = $this->sf_url( $item['account_id'], $item['sf_id'] );
		}
		unset( $item );
		$response = rest_ensure_response( $result['items'] );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / max( 1, (int) $request['per_page'] ) ) ) );
		$response->header( 'X-WKSFC-Objects', implode( ',', wksfc()->log_repository()->objects() ) );
		return $response;
	}

	/**
	 * GET /logs/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( \WP_REST_Request $request ) {
		$log = wksfc()->log_repository()->get( (int) $request['id'] );
		if ( ! $log ) {
			return new \WP_Error( 'wksfc_log_not_found', __( 'Log entry not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 404 ) );
		}
		$log['wc_url'] = $this->wc_url( $log['wc_type'], $log['wc_id'] );
		$log['sf_url'] = $this->sf_url( $log['account_id'], $log['sf_id'] );
		return rest_ensure_response( $log );
	}

	/**
	 * DELETE /logs.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function delete_items( \WP_REST_Request $request ) {
		if ( $request['all'] ) {
			wksfc()->log_repository()->clear();
			return rest_ensure_response( array( 'deleted' => 'all' ) );
		}
		return rest_ensure_response( array( 'deleted' => wksfc()->log_repository()->delete( (array) $request['ids'] ) ) );
	}

	/**
	 * POST /logs/resend – rerun the feed of each selected entry.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function resend( \WP_REST_Request $request ) {
		$results = array();
		$done    = array();
		foreach ( wksfc()->log_repository()->get_many( array_slice( (array) $request['ids'], 0, 50 ) ) as $log ) {
			$key = $log['wc_type'] . ':' . $log['wc_id'] . ':' . $log['feed_id'];
			if ( isset( $done[ $key ] ) ) {
				continue;
			}
			$done[ $key ] = true;
			if ( 'order' === $log['wc_type'] && $log['feed_id'] ) {
				$order = wc_get_order( $log['wc_id'] );
				if ( $order ) {
					$results = array_merge(
						$results,
						wksfc()->runner()->run_for_order(
							$order,
							'manual',
							array(
								'manual'   => true,
								'force'    => (bool) $request['force'],
								'feed_ids' => array( $log['feed_id'] ),
							)
						)
					);
				}
			} elseif ( 'product' === $log['wc_type'] ) {
				$r         = wksfc()->product_sync()->sync( $log['wc_id'], $log['account_id'] );
				$results[] = array(
					'status'  => is_wp_error( $r ) ? 'error' : 'success',
					'message' => is_wp_error( $r ) ? $r->get_error_message() : __( 'Product synced.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				);
			} else {
				/**
				 * Resend a log entry of a custom type (Pro: customers).
				 *
				 * @since 1.0.0
				 * @param array|null $result Result row or null.
				 * @param array      $log    Log entry.
				 * @param bool       $force  Skip filters.
				 */
				$custom = apply_filters( 'wksfc_resend_log', null, $log, (bool) $request['force'] );
				if ( $custom ) {
					$results[] = $custom;
				}
			}
		}
		return rest_ensure_response( array( 'results' => $results ) );
	}

	/**
	 * Admin URL of the WooCommerce record.
	 *
	 * @param string $type Type.
	 * @param int    $id   Id.
	 * @return string
	 */
	private function wc_url( $type, $id ) {
		if ( ! $id ) {
			return '';
		}
		if ( 'order' === $type ) {
			$order = wc_get_order( $id );
			return $order ? $order->get_edit_order_url() : '';
		}
		if ( 'product' === $type ) {
			return (string) get_edit_post_link( $id, 'raw' );
		}
		if ( 'customer' === $type ) {
			return get_edit_user_link( $id );
		}
		return '';
	}

	/**
	 * Salesforce record URL.
	 *
	 * @param int    $account_id Account.
	 * @param string $sf_id      Id.
	 * @return string
	 */
	private function sf_url( $account_id, $sf_id ) {
		static $instances = array();
		if ( ! $sf_id || ! $account_id ) {
			return '';
		}
		if ( ! isset( $instances[ $account_id ] ) ) {
			$account                  = wksfc()->accounts()->get( $account_id );
			$instances[ $account_id ] = $account ? rtrim( $account->credential( 'instance_url' ), '/' ) : '';
		}
		return $instances[ $account_id ] ? $instances[ $account_id ] . '/' . $sf_id : '';
	}
}
