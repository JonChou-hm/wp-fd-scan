<?php
/**
 * REST: global settings (docs/redevelopment/PLAN.md §4.4).
 *
 *   GET  smart-swatches/v1/settings  → { values, schema, profile }
 *   POST smart-swatches/v1/settings  { values: { key: value, … } } (a partial patch) → { values, profile }
 *
 * Everything goes through Settings\Repository, so legacy keys are written in their 1.x format and
 * the 1.x framework save hooks still fire.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Rest;

use ShapedPlugin\SmartSwatches\Core\Capabilities;
use ShapedPlugin\SmartSwatches\Settings\ImageSizes;
use ShapedPlugin\SmartSwatches\Settings\Labels;
use ShapedPlugin\SmartSwatches\Settings\Repository;
use ShapedPlugin\SmartSwatches\Settings\Schema;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings endpoint.
 */
final class SettingsController {

	/**
	 * REST namespace shared by every 2.0 endpoint.
	 */
	const REST_NAMESPACE = 'smart-swatches/v1';

	/**
	 * Route.
	 */
	const ROUTE = '/settings';

	/**
	 * Schema keys passed to the admin app (callables and storage details stay on the server).
	 * `internal` + `ui` mark compatibility flags that have no control of their own.
	 */
	const PUBLIC_KEYS = array( 'type', 'tab', 'group', 'default', 'min', 'max', 'step', 'units', 'pro', 'pro_options', 'free_ui', 'open', 'max_length', 'internal', 'ui' );

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the route.
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_settings' ),
					'permission_callback' => array( __CLASS__, 'save_permission' ),
					'args'                => array(
						'values' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Same capability as the settings screen.
	 *
	 * @return bool|WP_Error
	 */
	public static function permission() {
		if ( Capabilities::can_manage() ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to manage Smart Swatches.', 'smart-swatches' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Saving settings: the screen's capability plus the one 1.0.13 required to save (Capabilities::save()).
	 *
	 * @return bool|WP_Error
	 */
	public static function save_permission() {
		$view = self::permission();
		if ( true !== $view ) {
			return $view;
		}
		if ( Capabilities::can_save() ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'Sorry, only an administrator can change the Smart Swatches settings.', 'smart-swatches' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * GET: values, schema and install profile.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_settings() {
		$repository = new Repository();
		return rest_ensure_response(
			array(
				'values'  => self::values( $repository ),
				'schema'  => self::schema(),
				'profile' => $repository->profile(),
			)
		);
	}

	/**
	 * POST: save a partial patch. Nothing is saved when any value is invalid.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_settings( WP_REST_Request $request ) {
		$values = $request->get_param( 'values' );
		if ( ! is_array( $values ) || ! $values ) {
			return new WP_Error( 'ssw_empty_patch', __( 'Nothing to save.', 'smart-swatches' ), array( 'status' => 400 ) );
		}

		$repository = new Repository();
		$result     = $repository->update( $values );
		if ( is_wp_error( $result ) ) {
			$fields = array();
			foreach ( $result->get_error_codes() as $code ) {
				foreach ( (array) $result->get_all_error_data( $code ) as $data ) {
					if ( is_array( $data ) && isset( $data['field'] ) ) {
						$fields[ $data['field'] ] = $result->get_error_message( $code );
					}
				}
			}
			return new WP_Error(
				'ssw_invalid_settings',
				implode( ' ', $result->get_error_messages() ),
				array(
					'status' => 400,
					'fields' => $fields,
				)
			);
		}

		return rest_ensure_response(
			array(
				'values'  => self::values( $repository ),
				'profile' => $repository->profile(),
			)
		);
	}

	/**
	 * Every setting the app reads, normalised.
	 *
	 * @param Repository $repository Repository.
	 * @return array
	 */
	private static function values( Repository $repository ) {
		return (object) $repository->all();
	}

	/**
	 * Field metadata for the UI: type, limits, options (as [ value, label ] pairs to keep their order).
	 *
	 * @return array
	 */
	public static function schema() {
		$out = array();
		foreach ( Schema::fields() as $key => $field ) {
			if ( ! Schema::readable( $field ) ) {
				continue;
			}
			$meta = array_intersect_key( $field, array_flip( self::PUBLIC_KEYS ) );
			// Open enums are image sizes: every registered size plus the original upload, as 1.x and the
			// free plugin list them (labels already translated, with the sizes' current dimensions).
			if ( ! empty( $field['open'] ) ) {
				$field['options'] = ImageSizes::choices();
			}
			// Lists of { value, label } keep their order through JSON. Legacy options are 1.x values that stay
			// valid; the app lists one only while it is selected (PLAN §6.4 #4).
			foreach ( array( 'options', 'legacy_options' ) as $list ) {
				if ( isset( $field[ $list ] ) ) {
					$meta[ $list ] = array();
					foreach ( $field[ $list ] as $value => $label ) {
						$meta[ $list ][] = array(
							'value' => (string) $value,
							// In the site's language (Schema keeps English, Settings\Labels translates).
							'label' => Labels::translate( (string) $label ),
						);
					}
				}
			}
			$out[ $key ] = $meta;
		}
		return (object) $out;
	}
}
