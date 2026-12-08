<?php
/**
 * GET|PUT /smie/v1/settings (PRD §8 — Setări).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Log;
use SavuMarius\ImportExport\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Citirea și salvarea setărilor.
 */
class SettingsController extends Controller {

	/**
	 * Înregistrează rutele.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'permission_check' ),
					'args'                => array(
						'options'                  => array( 'type' => 'object' ),
						'file_days'                => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => Settings::MAX_DAYS,
						),
						'log_days'                 => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => Settings::MAX_DAYS,
						),
						'debug'                    => array( 'type' => 'boolean' ),
						'delete_data_on_uninstall' => array( 'type' => 'boolean' ),
					),
				),
			)
		);
	}

	/**
	 * Setările curente.
	 *
	 * @return WP_REST_Response
	 */
	public function get_item() {
		return new WP_REST_Response( $this->response( Settings::get() ) );
	}

	/**
	 * Salvează setările primite.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$data = array();
		foreach ( array_keys( Settings::defaults() ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$data[ $key ] = $request->get_param( $key );
			}
		}
		// Ștergerea datelor la dezinstalare e o decizie de administrator, nu de Shop Manager.
		if ( ! empty( $data['delete_data_on_uninstall'] ) && ! current_user_can( 'delete_plugins' ) ) {
			return new WP_Error( 'smie_forbidden', __( 'Only an administrator who can delete plugins can choose to delete the plugin data on uninstall.', 'savu-marius-import-export' ), array( 'status' => 403 ) );
		}
		return new WP_REST_Response( $this->response( Settings::update( $data ) ) );
	}

	/**
	 * Setările, plus informațiile de care are nevoie pagina.
	 *
	 * @param array $settings Setările.
	 * @return array
	 */
	private function response( array $settings ) {
		return array(
			'settings'      => $settings,
			'defaults'      => Settings::defaults(),
			'logs_url'      => admin_url( 'admin.php?page=wc-status&tab=logs&source=' . rawurlencode( Log::SOURCE ) ),
			'can_uninstall' => current_user_can( 'delete_plugins' ),
		);
	}
}
