<?php
namespace Xtra\Addons\Library;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API — registers all /xtra/v1/library/* endpoints consumed by the editor JS.
 *
 * Routes:
 *   GET    /xtra/v1/library/catalog             → bundled Xtra Library catalog (+ saved templates)
 *   POST   /xtra/v1/library/import              → insert-ready content of a catalog template
 *   POST   /xtra/v1/library/create-page         → new draft page from a catalog page template
 *   GET    /xtra/v1/library/saved               → list local templates
 *   POST   /xtra/v1/library/saved               → save new local template
 *   PUT    /xtra/v1/library/saved/{id}          → update local template
 *   DELETE /xtra/v1/library/saved/{id}          → delete local template
 *   POST   /xtra/v1/library/saved/{id}/duplicate → duplicate local template
 */
final class Api {

	const NAMESPACE = 'xtra/v1';

	private static ?Api $instance = null;

	/** @var Local_Source */
	private Local_Source $local;

	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->local = new Local_Source();
	}

	// -------------------------------------------------------------------------
	// Route registration
	// -------------------------------------------------------------------------

	public function register_routes(): void {
		$this->register_catalog_routes();
		$this->register_local_routes();
	}

	private function register_catalog_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/library/catalog',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_catalog' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
			)
		);

		$import_args = array(
			'id'            => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			),
			'import_images' => array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
		);

		register_rest_route(
			self::NAMESPACE,
			'/library/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_catalog_template' ),
				'permission_callback' => array( $this, 'can_import_template' ),
				'args'                => $import_args,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/library/create-page',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_page_from_template' ),
				'permission_callback' => array( $this, 'can_create_page' ),
				'args'                => $import_args,
			)
		);
	}

	private function register_local_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/library/saved',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_local_templates' ),
					'permission_callback' => array( $this, 'can_edit_posts' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_local_template' ),
					'permission_callback' => array( $this, 'can_create_template' ),
					'args'                => $this->save_arg_schema(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/library/saved/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_local_template' ),
					'permission_callback' => array( $this, 'can_read_template' ),
					'args'                => $this->id_arg_schema(),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_local_template' ),
					'permission_callback' => array( $this, 'can_edit_template' ),
					'args'                => $this->id_arg_schema(),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_local_template' ),
					'permission_callback' => array( $this, 'can_delete_template' ),
					'args'                => $this->id_arg_schema(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/library/saved/(?P<id>[\d]+)/duplicate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'duplicate_local_template' ),
				'permission_callback' => array( $this, 'can_duplicate_template' ),
				'args'                => $this->id_arg_schema(),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------------

	public function can_edit_posts(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Insert a bundled template: editing rights, plus upload rights when its images go into the Media Library.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_import_template( \WP_REST_Request $request ): bool {
		return current_user_can( 'edit_posts' ) && $this->may_import_images( $request );
	}

	/**
	 * Create a draft page from a bundled template.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_create_page( \WP_REST_Request $request ): bool {
		return current_user_can( 'edit_pages' ) && $this->may_import_images( $request );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 */
	private function may_import_images( \WP_REST_Request $request ): bool {
		return ! rest_sanitize_boolean( $request->get_param( 'import_images' ) ) || current_user_can( 'upload_files' );
	}

	/**
	 * Saving creates a published template, so it needs the publishing capability.
	 */
	public function can_create_template(): bool {
		return current_user_can( 'publish_posts' );
	}

	/**
	 * Template id of a request, 0 when it is not an existing saved template.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private function template_id( \WP_REST_Request $request ): int {
		$id = absint( $request->get_param( 'id' ) );
		return ( $id && 'xtra_template' === get_post_type( $id ) ) ? $id : 0;
	}

	/**
	 * Read one saved template: signed-in editor + read access to that specific post.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_read_template( \WP_REST_Request $request ): bool {
		$id = $this->template_id( $request );
		return current_user_can( 'edit_posts' ) && ( ! $id || current_user_can( 'read_post', $id ) );
	}

	/**
	 * Edit one saved template: capability for that specific post (own templates, or edit_others_posts).
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_edit_template( \WP_REST_Request $request ): bool {
		$id = $this->template_id( $request );
		return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' ); // A missing id gets a 404 from the callback.
	}

	/**
	 * Delete one saved template.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_delete_template( \WP_REST_Request $request ): bool {
		$id = $this->template_id( $request );
		return $id ? current_user_can( 'delete_post', $id ) : current_user_can( 'edit_posts' );
	}

	/**
	 * Duplicate: read the source and be allowed to publish the copy.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_duplicate_template( \WP_REST_Request $request ): bool {
		$id = $this->template_id( $request );
		return current_user_can( 'publish_posts' ) && ( ! $id || current_user_can( 'read_post', $id ) );
	}

	// -------------------------------------------------------------------------
	// Catalog endpoint callbacks
	// -------------------------------------------------------------------------

	/**
	 * GET /xtra/v1/library/catalog
	 */
	public function get_catalog( \WP_REST_Request $request ): \WP_REST_Response {
		$manifest = Catalog::manifest();

		return rest_ensure_response(
			array(
				'version'    => $manifest['version'],
				// Add-ons may append their own categories and kits through these filters.
				'categories' => array_values( (array) apply_filters( 'xtra_library_categories', $manifest['categories'] ) ),
				'kits'       => array_values( (array) apply_filters( 'xtra_library_kits', $manifest['kits'] ) ),
				'palette'    => $manifest['palette'] ?? array(),
				'items'      => Catalog::items(),
				'saved'      => $this->local->get_items(),
			)
		);
	}

	/**
	 * POST /xtra/v1/library/import
	 */
	public function import_catalog_template( \WP_REST_Request $request ) {
		$result = Catalog::prepare( (string) $request->get_param( 'id' ), (bool) $request->get_param( 'import_images' ) );

		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * POST /xtra/v1/library/create-page
	 */
	public function create_page_from_template( \WP_REST_Request $request ) {
		$result = Catalog::prepare( (string) $request->get_param( 'id' ), (bool) $request->get_param( 'import_images' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return new \WP_Error( 'xtra_no_elementor', esc_html__( 'Elementor is not available.', 'talindo-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		$document = \Elementor\Plugin::$instance->documents->create(
			'wp-page',
			array(
				'post_title'  => $result['title'],
				'post_status' => 'draft',
				'post_type'   => 'page',
			)
		);

		if ( is_wp_error( $document ) ) {
			return $document;
		}

		$document->save(
			array(
				'elements' => $result['content'],
				'settings' => $result['page'],
			)
		);

		return rest_ensure_response(
			array(
				'id'       => $document->get_main_id(),
				'edit_url' => $document->get_edit_url(),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Local endpoint callbacks
	// -------------------------------------------------------------------------

	/**
	 * GET /xtra/v1/library/saved
	 * Returns all local templates for this site.
	 */
	public function get_local_templates( \WP_REST_Request $request ): \WP_REST_Response {
		$items = $this->local->get_items();
		return rest_ensure_response( $items );
	}

	/**
	 * GET /xtra/v1/library/saved/{id}
	 * Element data of one saved template, with fresh element IDs.
	 */
	public function get_local_template( \WP_REST_Request $request ) {
		$content = $this->local->get_data( array( 'template_id' => absint( $request->get_param( 'id' ) ) ) );

		if ( empty( $content ) ) {
			return new \WP_Error( 'xtra_not_found', esc_html__( 'Template not found.', 'talindo-addons-for-elementor' ), array( 'status' => 404 ) );
		}

		// A saved element is stored as one object; the editor expects a list.
		if ( isset( $content['elType'] ) ) {
			$content = array( $content );
		}

		return rest_ensure_response( Catalog::regenerate_ids( $content ) );
	}

	/**
	 * POST /xtra/v1/library/saved
	 * Save the current page or section as a local template.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_local_template( \WP_REST_Request $request ) {
		$data = array(
			'title'   => $request->get_param( 'title' ),
			'type'    => $request->get_param( 'type' ),
			'content' => $request->get_param( 'content' ),
			'tags'    => $request->get_param( 'tags' ),
		);

		$result = Saver::instance()->save( $data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $this->local->get_item( $result ) );
	}

	/**
	 * PUT /xtra/v1/library/saved/{id}
	 * Update an existing local template.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_local_template( \WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'id' ) );

		$data = array_merge(
			array( 'template_id' => $post_id ),
			array_filter(
				array(
					'title'   => $request->get_param( 'title' ),
					'type'    => $request->get_param( 'type' ),
					'content' => $request->get_param( 'content' ),
					'tags'    => $request->get_param( 'tags' ),
				),
				static function ( $v ) {
					return ! is_null( $v ); }
			)
		);

		$success = Saver::instance()->update( $data );

		if ( ! $success ) {
			return new \WP_Error(
				'xtra_update_failed',
				esc_html__( 'Update failed.', 'talindo-addons-for-elementor' ),
				array( 'status' => 400 )
			);
		}

		return rest_ensure_response( $this->local->get_item( $post_id ) );
	}

	/**
	 * DELETE /xtra/v1/library/saved/{id}
	 * Delete a local template.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_local_template( \WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'id' ) );
		$deleted = $this->local->delete_template( $post_id );

		if ( ! $deleted ) {
			return new \WP_Error(
				'xtra_delete_failed',
				esc_html__( 'Delete failed or permission denied.', 'talindo-addons-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		return rest_ensure_response(
			array(
				'deleted'     => true,
				'template_id' => $post_id,
			)
		);
	}

	/**
	 * POST /xtra/v1/library/saved/{id}/duplicate
	 * Duplicate a local template.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function duplicate_local_template( \WP_REST_Request $request ) {
		$template_id = absint( $request->get_param( 'id' ) );
		$result      = Saver::instance()->duplicate( $template_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $this->local->get_item( $result ) );
	}

	// -------------------------------------------------------------------------
	// Argument schemas
	// -------------------------------------------------------------------------

	/**
	 * Common {id} route argument schema.
	 *
	 * @return array
	 */
	private function id_arg_schema(): array {
		return array(
			'id' => array(
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
				'description'       => esc_html__( 'Template ID.', 'talindo-addons-for-elementor' ),
			),
		);
	}

	/**
	 * Argument schema for the save (POST /saved) endpoint.
	 *
	 * @return array
	 */
	private function save_arg_schema(): array {
		return array(
			'title'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			),
			'type'    => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
				'enum'              => Saver::ALLOWED_TYPES,
				'default'           => 'section',
			),
			'content' => array(
				'type'    => 'array',
				'default' => array(),
			),
			'tags'    => array(
				'type'    => 'array',
				'default' => array(),
				'items'   => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		);
	}
}
