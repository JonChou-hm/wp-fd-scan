<?php
/**
 * REST: the store's attributes (docs/redevelopment/PLAN.md §4.4).
 *
 *   GET  smart-swatches/v1/attributes                       → [ { id, name, slug, taxonomy, type, terms, settings }, … ]
 *        settings: Domain\AttributeSettings::get() plus `own_size` (the live preview draws swatches with them)
 *   GET  smart-swatches/v1/attributes/custom                → [ { key, name, products }, … ] custom product attributes
 *        (Domain\CustomAttributes; Attribute Priority lists the names no store attribute has)
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Rest;

use ShapedPlugin\SmartSwatches\Domain\AttributeSettings;
use ShapedPlugin\SmartSwatches\Domain\CustomAttributes;
use ShapedPlugin\SmartSwatches\Domain\StoreAttributes;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attributes endpoint.
 */
final class AttributesController {

	/**
	 * Route.
	 */
	const ROUTE = '/attributes';

	/**
	 * Custom product attributes route.
	 */
	const CUSTOM_ROUTE = '/attributes/custom';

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
		register_rest_route(
			SettingsController::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_items' ),
				'permission_callback' => array( SettingsController::class, 'permission' ),
			)
		);
		register_rest_route(
			SettingsController::REST_NAMESPACE,
			self::CUSTOM_ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_custom' ),
				'permission_callback' => array( SettingsController::class, 'permission' ),
			)
		);
	}

	/**
	 * Permission of the attribute routes.
	 *
	 * @return true|WP_Error
	 */
	public static function can_edit_attributes() {
		if ( current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to manage attributes.', 'smart-swatches' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * GET: attributes with term counts and swatch settings.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_items() {
		$items = array_map(
			static function ( $item ) {
				$item['settings'] = AttributeSettings::get( $item['id'] ) + array( 'own_size' => AttributeSettings::has_size( $item['id'] ) );
				return $item;
			},
			StoreAttributes::all( true )
		);
		return rest_ensure_response( $items );
	}

	/**
	 * GET custom: custom product attribute names used for variations.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_custom() {
		return rest_ensure_response( CustomAttributes::all() );
	}
}
