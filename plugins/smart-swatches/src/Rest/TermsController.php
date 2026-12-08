<?php
/**
 * REST: an attribute's terms with their swatches (docs/redevelopment/PLAN.md Phase 9).
 *
 *   GET    smart-swatches/v1/attributes/{id}/terms                     → { attribute, terms }
 *   POST   smart-swatches/v1/attributes/{id}/terms { terms }           → { created, errors }     (Setup Wizard)
 *   PUT    smart-swatches/v1/attributes/{id}/terms { terms, order }    → { updated, errors }     (Setup Wizard, in batches)
 *   DELETE smart-swatches/v1/attributes/{id}/terms { ids }             → { deleted }
 *
 * WooCommerce's attribute capability (`manage_product_terms`), like the term screens.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Rest;

use ShapedPlugin\SmartSwatches\Domain\TermStore;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Terms endpoint.
 */
final class TermsController {

	/**
	 * Route (under the attributes route).
	 */
	const ROUTE = '/attributes/(?P<id>\d+)/terms';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function register_routes() {
		$ns         = SettingsController::REST_NAMESPACE;
		$permission = array( AttributesController::class, 'can_edit_attributes' );
		$can_edit   = array( __CLASS__, 'can_edit_terms' );
		$terms      = array(
			'type'     => 'array',
			'required' => true,
			'items'    => array( 'type' => 'object' ),
		);
		register_rest_route(
			$ns,
			self::ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_items' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_items' ),
					'permission_callback' => $can_edit,
					'args'                => array( 'terms' => $terms ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_items' ),
					'permission_callback' => $can_edit,
					'args'                => array(
						'terms' => $terms,
						'order' => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'integer' ),
							'default' => array(),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_items' ),
					'permission_callback' => array( __CLASS__, 'can_delete_terms' ),
					'args'                => array(
						'ids' => array(
							'type'     => 'array',
							'required' => true,
							'items'    => array( 'type' => 'integer' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Create, change or import terms: Manage Product Terms, plus the attribute taxonomy's own capability
	 * to edit terms, as WordPress's terms endpoint checks it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function can_edit_terms( WP_REST_Request $request ) {
		return self::can( $request, 'edit_terms' );
	}

	/**
	 * Delete terms: Manage Product Terms, plus the attribute taxonomy's own capability to delete terms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function can_delete_terms( WP_REST_Request $request ) {
		return self::can( $request, 'delete_terms' );
	}

	/**
	 * Manage Product Terms and a capability of the attribute's taxonomy (`edit_terms`, `delete_terms`).
	 * An unknown attribute passes here: the callback answers 404.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $cap     Taxonomy capability name.
	 * @return true|\WP_Error
	 */
	private static function can( WP_REST_Request $request, $cap ) {
		$allowed = AttributesController::can_edit_attributes();
		if ( true !== $allowed ) {
			return $allowed;
		}
		$taxonomy = get_taxonomy( wc_attribute_taxonomy_name_by_id( (int) $request['id'] ) );
		if ( $taxonomy && isset( $taxonomy->cap->$cap ) && ! current_user_can( $taxonomy->cap->$cap ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to change these terms.', 'smart-swatches' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * Store of the requested attribute.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return TermStore|\WP_Error
	 */
	private static function store( WP_REST_Request $request ) {
		return TermStore::for_attribute( (int) $request['id'] );
	}

	/**
	 * Run a callback with the store, or return its error.
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param callable        $callback ( TermStore ) → data.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function with_store( WP_REST_Request $request, callable $callback ) {
		$store = self::store( $request );
		return is_wp_error( $store ) ? $store : rest_ensure_response( $callback( $store ) );
	}

	/**
	 * GET: the attribute and its terms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_items( WP_REST_Request $request ) {
		return self::with_store(
			$request,
			static function ( TermStore $store ) {
				return array(
					'attribute' => $store->attribute(),
					'terms'     => $store->all(),
				);
			}
		);
	}

	/**
	 * POST: create terms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_items( WP_REST_Request $request ) {
		return self::with_store(
			$request,
			static function ( TermStore $store ) use ( $request ) {
				return $store->create( (array) $request['terms'] );
			}
		);
	}

	/**
	 * PUT: update terms and the custom order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update_items( WP_REST_Request $request ) {
		return self::with_store(
			$request,
			static function ( TermStore $store ) use ( $request ) {
				return $store->update( (array) $request['terms'], (array) $request['order'] );
			}
		);
	}

	/**
	 * DELETE: delete terms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_items( WP_REST_Request $request ) {
		return self::with_store(
			$request,
			static function ( TermStore $store ) use ( $request ) {
				return array( 'deleted' => $store->delete( (array) $request['ids'] ) );
			}
		);
	}
}
