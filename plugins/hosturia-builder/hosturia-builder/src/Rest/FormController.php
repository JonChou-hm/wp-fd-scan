<?php
/**
 * Form REST route.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rest;

use Hosturia\Builder\Forms\FormHandler;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /hosturia-builder/v1/form: the Form widget's script sends here.
 * Public on purpose (visitors fill forms); see FormHandler for the checks.
 */
final class FormController {

	/**
	 * Constructor.
	 *
	 * @param \Closure $handler Returns the FormHandler (built on first use).
	 */
	public function __construct( private readonly \Closure $handler ) {}

	/**
	 * Register the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			'hosturia-builder/v1',
			'/form',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'hb_form_document' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'hb_form_node'     => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-z0-9]{1,32}$',
					),
					'hb_form_elapsed'  => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
			)
		);
	}

	/**
	 * Handle a submission.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function submit( WP_REST_Request $request ): WP_REST_Response {
		$handler  = ( $this->handler )();
		$document = (int) $request['hb_form_document'];
		$node     = (string) $request['hb_form_node'];
		$input    = $handler->read_fields(
			$document,
			$node,
			static fn( string $key ): string => is_scalar( $request->get_param( $key ) ) ? sanitize_textarea_field( (string) $request->get_param( $key ) ) : ''
		);
		$result   = $handler->handle( $document, $node, $input, null === $request['hb_form_elapsed'] ? 0 : (int) $request['hb_form_elapsed'] );

		$response = new WP_REST_Response(
			array(
				'message' => $result['message'],
				'errors'  => (object) $result['errors'],
			),
			$result['status']
		);
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}
