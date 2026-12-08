<?php
/**
 * Library routes for the editor.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rest;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Library\LocalLibrary;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * The built-in design library (shipped with the plugin, nothing is loaded
 * from another site):
 *
 * GET  /library               catalog
 * GET  /library/{id}          validated nodes of one design, for the live preview
 * POST /library/{id}/import   validated nodes, pictures copied into the media library
 *
 * All need the edit-documents capability.
 */
final class LibraryController {

	private const ID_PATTERN = '(?P<id>[a-z0-9-]{1,80})';

	/**
	 * Constructor.
	 *
	 * @param \Closure $library  Returns the LocalLibrary.
	 * @param \Closure $importer Returns the Importer.
	 */
	public function __construct(
		private readonly \Closure $library,
		private readonly \Closure $importer
	) {}

	/**
	 * Schema of the design id in the route.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function id_arg(): array {
		return array(
			'id' => array(
				'type'     => 'string',
				'pattern'  => '^[a-z0-9-]{1,80}$',
				'required' => true,
			),
		);
	}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$namespace  = (string) Config::get( 'rest.namespace' );
		$permission = static fn(): bool => current_user_can( Capabilities::EDIT_DOCUMENTS );

		register_rest_route(
			$namespace,
			'/library',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'catalog' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			$namespace,
			'/library/' . self::ID_PATTERN,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $permission,
				'args'                => self::id_arg(),
			)
		);

		register_rest_route(
			$namespace,
			'/library/' . self::ID_PATTERN . '/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import' ),
				'permission_callback' => $permission,
				'args'                => self::id_arg(),
			)
		);
	}

	/**
	 * The catalog.
	 */
	public function catalog(): WP_REST_Response {
		/** Library. @var LocalLibrary $library */
		$library = ( $this->library )();

		return new WP_REST_Response( array( 'items' => $library->manifest() ) );
	}

	/**
	 * Validated nodes of a design for the live preview (pictures stay the
	 * plugin's own files; nothing is added to the media library).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->nodes( (string) $request['id'], false );
	}

	/**
	 * Validated nodes of a design, its pictures copied into the media library
	 * (for users who may upload files).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->nodes( (string) $request['id'], current_user_can( 'upload_files' ) );
	}

	/**
	 * One design's validated nodes.
	 *
	 * @param string $id            Design id.
	 * @param bool   $import_images Copy its pictures into the media library.
	 * @return WP_REST_Response|WP_Error
	 */
	private function nodes( string $id, bool $import_images ): WP_REST_Response|WP_Error {
		$item = ( $this->library )()->item( $id );
		if ( null === $item ) {
			return new WP_Error( 'hosturia_builder_library_not_found', __( 'This design does not exist.', 'hosturia-builder' ), array( 'status' => 404 ) );
		}

		$nodes = ( $this->importer )()->nodes( $item, $import_images );
		if ( is_wp_error( $nodes ) ) {
			return $nodes;
		}

		return new WP_REST_Response(
			array(
				'kind'  => $item['kind'],
				'title' => $item['title'],
				'nodes' => $nodes,
			)
		);
	}
}
