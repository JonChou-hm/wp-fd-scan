<?php
/**
 * REST endpoint that saves documents.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rest;

use Hosturia\Builder\Cache\CacheInvalidator;
use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use Hosturia\Builder\Document\DocumentValidator;
use Hosturia\Builder\Document\ValidationException;
use Hosturia\Builder\Frontend\PageController;
use Hosturia\Builder\Styling\DocumentStyleWriter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /hosturia-builder/v1/documents/{id}         saves a document; the server writes its CSS.
 * GET  /hosturia-builder/v1/documents/{id}         returns a document.
 * GET  /hosturia-builder/v1/documents/stale        lists posts whose CSS needs regenerating.
 * POST /hosturia-builder/v1/documents/regenerate   regenerates the CSS of up to 20 posts.
 */
final class DocumentsController {

	/**
	 * Constructor.
	 *
	 * @param \Closure           $validator   Factory returning the DocumentValidator.
	 * @param DocumentRepository $documents   Documents.
	 * @param \Closure           $writer      Factory returning the DocumentStyleWriter.
	 * @param CacheInvalidator   $invalidator Cache purge.
	 * @param LoggerInterface    $logger      Logger.
	 */
	public function __construct(
		private readonly \Closure $validator,
		private readonly DocumentRepository $documents,
		private readonly \Closure $writer,
		private readonly CacheInvalidator $invalidator,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$namespace = (string) Config::get( 'rest.namespace' );

		register_rest_route(
			$namespace,
			'/documents/stale',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'stale' ),
				'permission_callback' => static fn(): bool => current_user_can( Capabilities::EDIT_DOCUMENTS ),
			)
		);

		register_rest_route(
			$namespace,
			'/documents/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'read' ),
				'permission_callback' => array( $this, 'can_edit' ),
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/documents/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save' ),
				'permission_callback' => array( $this, 'can_edit' ),
				'args'                => array(
					'id'       => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'document' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/documents/regenerate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'regenerate' ),
				'permission_callback' => static fn(): bool => current_user_can( Capabilities::EDIT_DOCUMENTS ),
				'args'                => array(
					'ids' => array(
						'type'     => 'array',
						'required' => true,
						'maxItems' => 20,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
			)
		);
	}

	/**
	 * Permission check: builder capability, edit rights on this post, supported type.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function can_edit( WP_REST_Request $request ): bool {
		$post_id = (int) $request['id'];
		$type    = get_post_type( $post_id );

		return false !== $type
			&& in_array( $type, (array) Config::get( 'post_types' ), true )
			&& current_user_can( Capabilities::EDIT_DOCUMENTS )
			&& current_user_can( 'edit_post', $post_id )
			/**
			 * Whether a document may be opened in the editor and saved
			 * (for example to restrict some pages to certain users).
			 *
			 * @param bool $allowed Default true.
			 * @param int  $post_id Post id.
			 */
			&& (bool) apply_filters( 'hosturia_builder/can_edit_document', true, $post_id );
	}

	/**
	 * Return a stored document.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function read( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$record = $this->documents->find( (int) $request['id'] );

		if ( null === $record ) {
			return new WP_Error( 'hosturia_builder_not_found', __( 'This page has no builder content.', 'hosturia-builder' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response( array( 'document' => $record->document->to_array() ) );
	}

	/**
	 * Posts (that the user may edit) whose CSS needs a rebuild.
	 */
	public function stale(): WP_REST_Response {
		$ids = array_values( array_filter( ( $this->writer )()->stale_ids(), static fn( int $id ): bool => current_user_can( 'edit_post', $id ) ) );

		return new WP_REST_Response( array( 'ids' => $ids ) );
	}

	/**
	 * Save a document.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['id'];
		$raw     = $request['document'];

		if ( strlen( (string) wp_json_encode( $raw ) ) > (int) Config::get( 'limits.max_document_bytes' ) ) {
			return new WP_Error( 'hosturia_builder_document_too_large', __( 'The page is too large to save.', 'hosturia-builder' ), array( 'status' => 413 ) );
		}

		try {
			$document = ( $this->validator )()->validate( $raw );
		} catch ( ValidationException $e ) {
			return new WP_Error( 'hosturia_builder_invalid_document', $e->getMessage(), array( 'status' => 400 ) );
		}

		$settings = get_post_type( $post_id ) === TemplatePostType::name() ? json_decode( (string) get_post_meta( $post_id, TemplateRepository::META, true ), true ) : null;
		$doc_type = is_array( $settings ) ? sanitize_key( (string) ( $settings['type'] ?? 'template' ) ) : 'page';

		$css = ( $this->writer )()->save( $post_id, $doc_type, $document );
		if ( null === $css ) {
			return new WP_Error( 'hosturia_builder_save_failed', __( 'The page could not be saved. Please try again.', 'hosturia-builder' ), array( 'status' => 500 ) );
		}

		update_post_meta( $post_id, PageController::META_ENABLED, '1' );
		$this->invalidator->purge_post( $post_id );

		$this->logger->info( 'Document saved.', array( 'post_id' => $post_id ) );

		/**
		 * Fires after a document is saved.
		 *
		 * @param int                                   $post_id  Post id.
		 * @param \Hosturia\Builder\Document\Document $document Document.
		 */
		do_action( 'hosturia_builder/document/saved', $post_id, $document );

		return new WP_REST_Response(
			array(
				'saved'    => true,
				'document' => $document->to_array(),
				'cssBytes' => strlen( $css ),
			)
		);
	}

	/**
	 * Regenerate the CSS of some documents (Tools screen), each one the
	 * user may edit.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function regenerate( WP_REST_Request $request ): WP_REST_Response {
		$done = array();
		foreach ( array_slice( array_map( 'absint', (array) $request['ids'] ), 0, 20 ) as $post_id ) {
			$type = get_post_type( $post_id );
			if ( false !== $type && in_array( $type, (array) Config::get( 'post_types' ), true ) && current_user_can( 'edit_post', $post_id ) && ( $this->writer )()->regenerate( $post_id ) ) {
				$this->invalidator->purge_post( $post_id );
				$done[] = $post_id;
			}
		}

		return new WP_REST_Response( array( 'regenerated' => $done ) );
	}
}
