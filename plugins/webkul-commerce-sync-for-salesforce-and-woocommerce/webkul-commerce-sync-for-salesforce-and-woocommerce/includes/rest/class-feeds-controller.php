<?php
/**
 * Feed endpoints.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Rest;

use Webkul\SalesforceConnector\Feeds\Feed_Events;
use Webkul\SalesforceConnector\Feeds\Filter_Evaluator;
use Webkul\SalesforceConnector\Feeds\Starter_Mappings;

defined( 'ABSPATH' ) || exit;

/**
 * /feeds routes.
 */
class Feeds_Controller extends Rest_Controller {

	/**
	 * Routes.
	 */
	public function register_routes() {
		$this->route(
			'/feeds',
			array(
				'GET'  => array( 'list_items' ),
				'POST' => array( 'create_item' ),
			)
		);
		$this->route(
			'/feeds/(?P<id>\d+)',
			array(
				'GET'    => array( 'get_item', $this->id_arg() ),
				'PUT'    => array( 'update_item', $this->id_arg() ),
				'DELETE' => array( 'delete_item', $this->id_arg() ),
			)
		);
		$this->route( '/feeds/(?P<id>\d+)/duplicate', array( 'POST' => array( 'duplicate', $this->id_arg() ) ) );
		$this->route(
			'/feeds/starter',
			array(
				'GET' => array(
					'starter',
					array(
						'object' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
		$this->route( '/feed-meta', array( 'GET' => array( 'meta' ) ) );
	}

	/**
	 * Validate events and references.
	 *
	 * @param array $data Data.
	 * @return \WP_Error|null
	 */
	private function validate( array $data ) {
		foreach ( (array) ( $data['events'] ?? array() ) as $event ) {
			if ( ! Feed_Events::is_available( $event ) ) {
				/* translators: %s: event id. */
				return new \WP_Error( 'wksfc_event_unknown', sprintf( __( 'Unknown event "%s".', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $event ), array( 'status' => 400 ) );
			}
		}
		$all    = Feed_Events::all();
		$entity = (string) ( $data['entity'] ?? 'order' );
		foreach ( (array) ( $data['events'] ?? array() ) as $event ) {
			if ( isset( $all[ $event ] ) && $all[ $event ]['entity'] !== $entity ) {
				return new \WP_Error( 'wksfc_event_entity', __( 'All events of a feed must be about the same kind of record (orders or customers).', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 400 ) );
			}
		}
		if ( ! empty( $data['account_id'] ) && ! wksfc()->accounts()->get( (int) $data['account_id'] ) ) {
			return new \WP_Error( 'wksfc_account_not_found', __( 'Salesforce account not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( 'active' === ( $data['status'] ?? '' ) && ( empty( $data['account_id'] ) || empty( $data['sf_object'] ) ) ) {
			return new \WP_Error( 'wksfc_feed_incomplete', __( 'Choose an account and a Salesforce object before activating the feed.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 400 ) );
		}

		/**
		 * Validate feed data before saving. Return WP_Error to reject.
		 *
		 * @since 1.0.0
		 * @param \WP_Error|null $error Error.
		 * @param array          $data  Feed data.
		 */
		return apply_filters( 'wksfc_validate_feed', null, $data );
	}

	/**
	 * GET /feeds.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( \WP_REST_Request $request ) {
		$feeds = wksfc()->feeds()->all( array( 'account_id' => (int) $request->get_param( 'account_id' ) ) );
		return rest_ensure_response( array_map( static fn( $f ) => $f->to_array(), $feeds ) );
	}

	/**
	 * GET /feeds/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( \WP_REST_Request $request ) {
		$feed = wksfc()->feeds()->get( (int) $request['id'] );
		return $feed ? rest_ensure_response( $feed->to_array() ) : new \WP_Error( 'wksfc_feed_not_found', __( 'Feed not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 404 ) );
	}

	/**
	 * POST /feeds.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$data  = (array) $request->get_json_params();
		$error = $this->validate( $data );
		if ( $error ) {
			return $error;
		}
		$feed = wksfc()->feeds()->create( $data );
		if ( is_wp_error( $feed ) ) {
			return $this->error( $feed, 500 );
		}
		$response = rest_ensure_response( $feed->to_array() );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PUT /feeds/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( \WP_REST_Request $request ) {
		$current = wksfc()->feeds()->get( (int) $request['id'] );
		if ( ! $current ) {
			return new \WP_Error( 'wksfc_feed_not_found', __( 'Feed not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 404 ) );
		}
		$data  = (array) $request->get_json_params();
		$error = $this->validate( array_merge( $current->to_array(), $data ) );
		if ( $error ) {
			return $error;
		}
		$feed = wksfc()->feeds()->update( (int) $request['id'], $data );
		return is_wp_error( $feed ) ? $feed : rest_ensure_response( $feed->to_array() );
	}

	/**
	 * DELETE /feeds/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function delete_item( \WP_REST_Request $request ) {
		return rest_ensure_response( array( 'deleted' => wksfc()->feeds()->delete( (int) $request['id'] ) ) );
	}

	/**
	 * POST /feeds/{id}/duplicate.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function duplicate( \WP_REST_Request $request ) {
		$feed = wksfc()->feeds()->get( (int) $request['id'] );
		if ( ! $feed ) {
			return new \WP_Error( 'wksfc_feed_not_found', __( 'Feed not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 404 ) );
		}
		$data = $feed->to_array();
		/* translators: %s: feed name. */
		$data['name']   = sprintf( __( '%s (copy)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $feed->name );
		$data['status'] = 'inactive';
		$copy           = wksfc()->feeds()->create( $data );
		return is_wp_error( $copy ) ? $copy : rest_ensure_response( $copy->to_array() );
	}

	/**
	 * GET /feeds/starter.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function starter( \WP_REST_Request $request ) {
		return rest_ensure_response( Starter_Mappings::get( (string) $request['object'] ) );
	}

	/**
	 * GET /feed-meta – sources, events, operators.
	 *
	 * @return \WP_REST_Response
	 */
	public function meta() {
		$events = array();
		foreach ( Feed_Events::all() as $id => $event ) {
			$events[] = array(
				'id'     => $id,
				'label'  => $event['label'],
				'entity' => $event['entity'],
				'group'  => $event['group'],
			);
		}
		$operators = array();
		foreach ( Filter_Evaluator::operators() as $id => $label ) {
			$operators[] = array(
				'id'    => $id,
				'label' => $label,
			);
		}
		return rest_ensure_response(
			array(
				'sources'   => wksfc()->field_sources()->for_js(),
				'events'    => $events,
				'operators' => $operators,
			)
		);
	}
}
