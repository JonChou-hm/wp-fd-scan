<?php
/**
 * Export and import routes.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rest;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use Hosturia\Builder\Transfer\SiteTransfer;
use Hosturia\Builder\Transfer\TemplateTransfer;
use Hosturia\Builder\Transfer\TransferAccess;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET  /transfer/{id}        export one template or page
 * POST /transfer/template    import a template (inactive draft)
 * POST /transfer/page/{id}   import a page design into a page
 * GET  /transfer/site        export the site (the designs the user may edit)
 * POST /transfer/site        import a whole-site file
 */
final class TransferController {

	// Schema of the post id in the route.
	private const ID_ARG = array(
		'type'     => 'integer',
		'minimum'  => 1,
		'required' => true,
	);

	private const MAX_BYTES = 20 * 1024 * 1024;

	/**
	 * Constructor.
	 *
	 * @param \Closure $designs Returns the TemplateTransfer.
	 * @param \Closure $site    Returns the SiteTransfer.
	 */
	public function __construct(
		private readonly \Closure $designs,
		private readonly \Closure $site
	) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$namespace = (string) Config::get( 'rest.namespace' );
		$data      = array(
			'data' => array(
				'type'     => 'object',
				'required' => true,
			),
		);

		register_rest_route(
			$namespace,
			'/transfer/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export' ),
				'permission_callback' => array( $this, 'can_edit' ),
				'args'                => array( 'id' => self::ID_ARG ),
			)
		);
		register_rest_route(
			$namespace,
			'/transfer/template',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_template' ),
				'permission_callback' => static fn(): bool => current_user_can( Capabilities::EDIT_TEMPLATES ),
				'args'                => $data,
			)
		);
		register_rest_route(
			$namespace,
			'/transfer/page/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_page' ),
				'permission_callback' => array( $this, 'can_import_page' ),
				'args'                => $data + array( 'id' => self::ID_ARG ),
			)
		);
		register_rest_route(
			$namespace,
			'/transfer/site',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_site' ),
					'permission_callback' => static fn(): bool => current_user_can( Capabilities::MANAGE_SETTINGS ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_site' ),
					'permission_callback' => static fn(): bool => current_user_can( Capabilities::MANAGE_SETTINGS ) && current_user_can( Capabilities::EDIT_TEMPLATES ),
					'args'                => $data,
				),
			)
		);
	}

	/**
	 * Whether the user may export or replace this post's design.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function can_edit( WP_REST_Request $request ): bool {
		return TransferAccess::can_export( absint( $request['id'] ) );
	}

	/**
	 * Whether the user may replace this page's design with an imported one:
	 * only builder pages (not templates, which have their own import).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function can_import_page( WP_REST_Request $request ): bool {
		return TemplatePostType::name() !== get_post_type( absint( $request['id'] ) ) && $this->can_edit( $request );
	}

	/**
	 * Export one design.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function export( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data = ( $this->designs )()->export( (int) $request['id'] );

		return null === $data
			? new WP_Error( 'hosturia_builder_not_found', __( 'This has no builder design to export.', 'hosturia-builder' ), array( 'status' => 404 ) )
			: $this->no_store( new WP_REST_Response( $data ) );
	}

	/**
	 * Import a template.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$too_big = $this->too_big( $request );
		if ( null !== $too_big ) {
			return $too_big;
		}
		$id = ( $this->designs )()->import_template( $request['data'] );

		return is_wp_error( $id ) ? $id : new WP_REST_Response( array( 'id' => $id ), 201 );
	}

	/**
	 * Import a page design into a page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$too_big = $this->too_big( $request );
		if ( null !== $too_big ) {
			return $too_big;
		}
		$id = ( $this->designs )()->import_page( $request['data'], (int) $request['id'] );

		return is_wp_error( $id ) ? $id : new WP_REST_Response( array( 'id' => $id ) );
	}

	/**
	 * Export the site: the global colors and fonts (settings permission, checked
	 * by the route) and every design this user may edit (checked per post).
	 */
	public function export_site(): WP_REST_Response {
		return $this->no_store( new WP_REST_Response( ( $this->site )()->export() ) );
	}

	/**
	 * Import a whole-site file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_site( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$too_big = $this->too_big( $request );
		if ( null !== $too_big ) {
			return $too_big;
		}
		$report = ( $this->site )()->import( $request['data'] );

		return is_wp_error( $report ) ? $report : new WP_REST_Response( $report );
	}

	/**
	 * Refuse files over the size limit.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function too_big( WP_REST_Request $request ): ?WP_Error {
		return strlen( (string) $request->get_body() ) > self::MAX_BYTES
			? new WP_Error( 'hosturia_builder_import_size', __( 'The file is too large.', 'hosturia-builder' ), array( 'status' => 413 ) )
			: null;
	}

	/**
	 * Exports contain unpublished designs: never cache them.
	 *
	 * @param WP_REST_Response $response Response.
	 */
	private function no_store( WP_REST_Response $response ): WP_REST_Response {
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}
}
