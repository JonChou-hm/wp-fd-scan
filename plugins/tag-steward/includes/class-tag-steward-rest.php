<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_REST {
	private $discovery;
	private $operation;
	private $mutation;
	private $recovery;
	private $store;

	public function __construct( Tag_Steward_Discovery $discovery, Tag_Steward_Operation_Preview $operation, Tag_Steward_Mutation_Engine $mutation, Tag_Steward_Recovery_Engine $recovery, Tag_Steward_Operation_Store $store ) {
		$this->discovery = $discovery;
		$this->operation = $operation;
		$this->mutation  = $mutation;
		$this->recovery  = $recovery;
		$this->store     = $store;
	}

	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			'tag-steward/v1',
			'/capabilities',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'capabilities' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' ) || current_user_can( 'edit_products' );
				},
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/classification-taxonomies',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static function ( WP_REST_Request $request ) {
					return rest_ensure_response( Tag_Steward_Protected::available_taxonomies( sanitize_key( $request['scope'] ) ) );
				},
				'permission_callback' => array( $this, 'protected_permission' ),
				'args'                => $this->protected_scope_args(),
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/classification-terms',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'classification_terms' ),
				'permission_callback' => array( $this, 'protected_permission' ),
				'args'                => array(
					'scope'    => $this->protected_scope_args()['scope'],
					'taxonomy' => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
				),
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/protected',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static function ( WP_REST_Request $request ) {
						return rest_ensure_response( Tag_Steward_Protected::get_enriched_entries( sanitize_key( $request['scope'] ) ) );
					},
					'permission_callback' => array( $this, 'protected_permission' ),
					'args'                => $this->protected_scope_args(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_protected' ),
					'permission_callback' => array( $this, 'protected_permission' ),
					'args'                => array(
						'scope'   => $this->protected_scope_args()['scope'],
						'entries' => array( 'required' => true, 'type' => 'array' ),
					),
				),
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/terms',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'terms' ),
				'permission_callback' => array( $this, 'taxonomy_permission' ),
				'args'                => $this->taxonomy_args(),
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/create-tag-preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_tag_preview' ),
				'permission_callback' => array( $this, 'taxonomy_permission' ),
				'args'                => $this->taxonomy_args(),
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/create-tag',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_tag' ),
				'permission_callback' => array( $this, 'mutation_permission' ),
				'args'                => $this->taxonomy_args(),
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/operation-preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'operation_preview' ),
				'permission_callback' => array( $this, 'taxonomy_permission' ),
				'args'                => $this->taxonomy_args(),
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/preflight-verify',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preflight_verify' ),
				'permission_callback' => array( $this, 'taxonomy_permission' ),
				'args'                => $this->taxonomy_args(),
			)
		);

		register_rest_route(
			'tag-steward/v1',
			'/affected',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'affected' ),
				'permission_callback' => array( $this, 'taxonomy_permission' ),
				'args'                => array_merge(
					$this->taxonomy_args(),
					array(
						'term_ids' => array(
							'required'          => true,
							'type'              => 'array',
							'items'             => array( 'type' => 'integer' ),
							'sanitize_callback' => static function ( $value ) {
								return array_values( array_unique( array_map( 'absint', (array) $value ) ) );
							},
						),
						'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
						'per_page' => array( 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 100 ),
					)
				),
			)
		);

		foreach ( array( 'prepare-operation', 'apply-batch', 'cancel-operation' ) as $route ) {
			register_rest_route(
				'tag-steward/v1',
				'/' . $route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, str_replace( '-', '_', $route ) ),
					'permission_callback' => array( $this, 'mutation_permission' ),
				)
			);
		}

		register_rest_route(
			'tag-steward/v1',
			'/operation-history',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'operation_history' ),
				'permission_callback' => array( $this, 'history_permission' ),
			)
		);
		register_rest_route(
			'tag-steward/v1',
			'/operation-history/(?P<operation_id>[a-f0-9-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'operation_history_record' ),
				'permission_callback' => array( $this, 'history_permission' ),
			)
		);
		register_rest_route( 'tag-steward/v1', '/clear-operation-history', array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'clear_operation_history' ), 'permission_callback' => array( $this, 'history_permission' ) ) );

		register_rest_route( 'tag-steward/v1', '/recovery-preview/(?P<operation_id>[a-f0-9-]+)', array( 'methods' => WP_REST_Server::READABLE, 'callback' => array( $this, 'recovery_preview' ), 'permission_callback' => array( $this, 'history_permission' ) ) );
		register_rest_route( 'tag-steward/v1', '/prepare-recovery', array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'prepare_recovery' ), 'permission_callback' => array( $this, 'mutation_permission' ) ) );
		register_rest_route( 'tag-steward/v1', '/apply-recovery-batch', array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'apply_recovery_batch' ), 'permission_callback' => array( $this, 'mutation_permission' ) ) );
	}

	public function history_permission() {
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_products' );
	}

	public function taxonomy_permission( WP_REST_Request $request ) {
		return Tag_Steward_Taxonomies::can_read( sanitize_key( $request['taxonomy'] ) );
	}

	public function protected_permission( WP_REST_Request $request ) {
		$scope = sanitize_key( $request['scope'] );
		if ( 'post_tag' === $scope ) {
			return current_user_can( 'manage_categories' );
		}
		if ( 'product_tag' === $scope ) {
			return current_user_can( 'manage_woocommerce' );
		}
		return false;
	}

	public function mutation_permission( WP_REST_Request $request ) {
		if ( ! Tag_Steward_Mutation_Engine::enabled() ) {
			return new WP_Error( 'tag_steward_mutations_disabled', __( 'The emergency administrator safety lock is active.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		$taxonomy = sanitize_key( $request->get_param( 'taxonomy' ) ?: ( $request->get_json_params()['taxonomy'] ?? '' ) );
		if ( $taxonomy ) {
			return Tag_Steward_Taxonomies::can_mutate( $taxonomy );
		}
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_products' );
	}

	public function classification_terms( WP_REST_Request $request ) {
		$result = Tag_Steward_Protected::available_terms( sanitize_key( $request['taxonomy'] ), sanitize_key( $request['scope'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function save_protected( WP_REST_Request $request ) {
		$result = Tag_Steward_Protected::save_entries( (array) $request['entries'], sanitize_key( $request['scope'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	private function protected_scope_args() {
		return array(
			'scope' => array(
				'required'          => true,
				'type'              => 'string',
				'enum'              => array( 'post_tag', 'product_tag' ),
				'sanitize_callback' => 'sanitize_key',
			),
		);
	}

	public function capabilities() {
		$modes = array();
		foreach ( Tag_Steward_Taxonomies::all() as $key => $config ) {
			$modes[ $key ] = array(
				'label'       => $config['label'],
				'available'   => taxonomy_exists( $key ) && post_type_exists( $config['post_type'] ),
				'can_read'    => Tag_Steward_Taxonomies::can_read( $key ),
				'post_type'   => $config['post_type'],
			);
		}

		return rest_ensure_response(
			array(
				'version'   => TAG_STEWARD_VERSION,
				'read_only' => ! Tag_Steward_Mutation_Engine::enabled(),
				'mutation_enabled' => Tag_Steward_Mutation_Engine::enabled(),
				'modes'     => $modes,
			)
		);
	}

	public function terms( WP_REST_Request $request ) {
		$result = $this->discovery->get_terms(
			sanitize_key( $request['taxonomy'] ),
			sanitize_text_field( $request->get_param( 'search' ) ?: '' ),
			sanitize_key( $request->get_param( 'orderby' ) ?: 'name' ),
			sanitize_key( $request->get_param( 'order' ) ?: 'asc' )
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function create_tag_preview( WP_REST_Request $request ) {
		$result = $this->validate_create_tag_request( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function create_tag( WP_REST_Request $request ) {
		if ( ! Tag_Steward_Mutation_Engine::enabled() ) {
			return new WP_Error( 'tag_steward_mutations_disabled', __( 'The emergency administrator safety lock is active.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		$params   = (array) $request->get_json_params();
		$preview  = $this->validate_create_tag_request( $params );
		if ( is_wp_error( $preview ) ) {
			return $preview;
		}
		$taxonomy_object = get_taxonomy( $preview['taxonomy'] );
		if ( ! $taxonomy_object || ! current_user_can( $taxonomy_object->cap->manage_terms ) || ! current_user_can( $taxonomy_object->cap->edit_terms ) ) {
			return new WP_Error( 'tag_steward_create_capability', __( 'You do not have permission to create terms in this taxonomy.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		if ( ! empty( $preview['blocking_conflicts'] ) ) {
			return new WP_Error( 'tag_steward_create_conflict', __( 'The tag cannot be created because its name or slug conflicts with an existing term.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		if ( empty( $params['confirmed'] ) ) {
			return new WP_Error( 'tag_steward_create_confirmation', __( 'Confirm the reviewed creation preview before creating the tag.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$expected = isset( $params['expected_fingerprint'] ) ? sanitize_text_field( $params['expected_fingerprint'] ) : '';
		if ( ! $expected || ! hash_equals( $preview['fingerprint'], $expected ) ) {
			return new WP_Error( 'tag_steward_create_preview_drift', __( 'The proposed tag changed after preview. Build and review a new creation preview.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		$result = wp_insert_term( $preview['name'], $preview['taxonomy'], array( 'slug' => $preview['slug'] ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$term = get_term( (int) $result['term_id'], $preview['taxonomy'] );
		if ( ! $term instanceof WP_Term || $term->name !== $preview['name'] || $term->slug !== $preview['slug'] ) {
			return new WP_Error( 'tag_steward_create_verification', __( 'The new tag could not be verified after creation.', 'tag-steward' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response(
			array(
				'result'     => 'success',
				'taxonomy'   => $preview['taxonomy'],
				'term'       => array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'published_count' => 0 ),
				'created_at' => gmdate( 'c' ),
				'note'       => __( 'The new tag was created with zero assignments. No posts or products were changed.', 'tag-steward' ),
			)
		);
	}

	public function affected( WP_REST_Request $request ) {
		$result = $this->discovery->get_affected_content(
			sanitize_key( $request['taxonomy'] ),
			(array) $request['term_ids'],
			absint( $request['page'] ),
			absint( $request['per_page'] )
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function operation_preview( WP_REST_Request $request ) {
		$result = $this->operation->build( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function preflight_verify( WP_REST_Request $request ) {
		$result = $this->operation->verify( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function prepare_operation( WP_REST_Request $request ) {
		$result = $this->mutation->prepare( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function apply_batch( WP_REST_Request $request ) {
		$result = $this->mutation->apply_batch( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function cancel_operation( WP_REST_Request $request ) {
		$result = $this->mutation->cancel( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function operation_history() {
		$records = array_values( array_filter( $this->store->list_for_current_user(), static function ( $record ) {
			return Tag_Steward_Taxonomies::can_read( $record['taxonomy'] );
		} ) );
		return rest_ensure_response( array( 'records' => $records, 'retention_days' => 30, 'maximum_records' => Tag_Steward_Operation_Store::MAX_HISTORY ) );
	}

	public function operation_history_record( WP_REST_Request $request ) {
		$record = $this->store->history_record( sanitize_text_field( $request['operation_id'] ) );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( ! Tag_Steward_Taxonomies::can_read( $record['plan']['taxonomy'] ) ) {
			return new WP_Error( 'tag_steward_history_capability', __( 'You no longer have permission to view this operation record.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		return rest_ensure_response( array( 'record' => $record ) );
	}

	public function clear_operation_history( WP_REST_Request $request ) {
		$params = (array) $request->get_json_params();
		if ( empty( $params['confirmed'] ) ) {
			return new WP_Error( 'tag_steward_history_confirmation', __( 'Confirm that you want to permanently clear your Tag Steward recovery history.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$result = $this->store->clear_history_for_current_user();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'deleted_records' => (int) $result ) );
	}

	public function recovery_preview( WP_REST_Request $request ) {
		$result = $this->recovery->preview( sanitize_text_field( $request['operation_id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function prepare_recovery( WP_REST_Request $request ) {
		$result = $this->recovery->prepare( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function apply_recovery_batch( WP_REST_Request $request ) {
		$result = $this->recovery->apply_batch( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	private function taxonomy_args() {
		return array(
			'taxonomy' => array(
				'required'          => true,
				'type'              => 'string',
				'enum'              => array( 'post_tag', 'product_tag' ),
				'sanitize_callback' => 'sanitize_key',
			),
		);
	}

	private function validate_create_tag_request( array $params ) {
		$taxonomy = isset( $params['taxonomy'] ) ? sanitize_key( $params['taxonomy'] ) : '';
		$config   = Tag_Steward_Taxonomies::get( $taxonomy );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$name = isset( $params['name'] ) ? sanitize_text_field( $params['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'tag_steward_create_name_required', __( 'Enter a name for the new tag.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$raw_slug = isset( $params['slug'] ) ? trim( (string) $params['slug'] ) : '';
		$slug     = sanitize_title( '' !== $raw_slug ? $raw_slug : $name );
		if ( '' === $slug ) {
			return new WP_Error( 'tag_steward_create_invalid_slug', __( 'The proposed tag produces no usable WordPress slug.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		if ( strlen( $slug ) > 200 ) {
			return new WP_Error( 'tag_steward_create_slug_too_long', __( 'The sanitised tag slug exceeds WordPress\'s 200-character limit.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$taxonomy_label = 'product_tag' === $taxonomy ? __( 'WooCommerce Product Tag', 'tag-steward' ) : __( 'WordPress Post Tag', 'tag-steward' );
		$conflicts      = array();
		$existing_name  = get_term_by( 'name', $name, $taxonomy );
		if ( $existing_name ) {
			/* translators: 1: taxonomy label, 2: existing term name, 3: existing term ID, 4: existing term slug. */
			$conflicts[] = sprintf( __( '%1$s “%2$s” already uses this name as term ID %3$d (slug: %4$s).', 'tag-steward' ), $taxonomy_label, $existing_name->name, $existing_name->term_id, $existing_name->slug );
		}
		$existing_slug = get_term_by( 'slug', $slug, $taxonomy );
		if ( $existing_slug && ( ! $existing_name || (int) $existing_name->term_id !== (int) $existing_slug->term_id ) ) {
			/* translators: 1: taxonomy label, 2: existing term name, 3: existing term ID. */
			$conflicts[] = sprintf( __( '%1$s “%2$s” already uses this slug as term ID %3$d.', 'tag-steward' ), $taxonomy_label, $existing_slug->name, $existing_slug->term_id );
		}
		$plan = array( 'taxonomy' => $taxonomy, 'name' => $name, 'slug' => $slug );
		return array(
			'taxonomy'          => $taxonomy,
			'taxonomy_label'    => $config['label'],
			'name'              => $name,
			'slug'              => $slug,
			'published_count'   => 0,
			'blocking_conflicts' => $conflicts,
			'fingerprint'       => Tag_Steward_Snapshot::fingerprint( $plan ),
			'generated_at'      => gmdate( 'c' ),
			'note'              => __( 'Creating this term will not assign it to any post or product.', 'tag-steward' ),
		);
	}
}
