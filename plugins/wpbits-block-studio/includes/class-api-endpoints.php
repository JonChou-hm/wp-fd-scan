<?php

/**
 * API Endpoints Class
 *
 * Registers all REST API endpoints for the plugin.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * API Endpoints class.
 */
class API_Endpoints {
    use Traits\Singleton;
    use Traits\RestResponse;
    /**
     * REST API namespace.
     *
     * @var string
     */
    private $namespace = 'wpbs/v1';

    /**
     * Block Manager instance.
     *
     * @var Block_Manager
     */
    private $block_manager;

    /**
     * Block Generator instance.
     *
     * @var Block_Generator
     */
    private $block_generator;

    /**
     * JSON Handler instance.
     *
     * @var JSON_Handler
     */
    private $json_handler;

    /**
     * Sync Manager instance.
     *
     * @var Sync_Manager
     */
    private $sync_manager;

    /**
     * Initialize the class.
     */
    protected function init() {
        $this->block_manager = Block_Manager::instance();
        $this->block_generator = Block_Generator::instance();
        $this->json_handler = JSON_Handler::instance();
        $this->sync_manager = Sync_Manager::instance();
        add_action( 'rest_api_init', array($this, 'register_routes') );
    }

    /**
     * Register REST API routes.
     */
    public function register_routes() {
        // Block CRUD operations.
        register_rest_route( $this->namespace, '/blocks', array(array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_blocks'),
            'permission_callback' => array($this, 'check_permission'),
        ), array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'create_block'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => $this->get_block_schema(),
        )) );
        register_rest_route( $this->namespace, '/blocks/(?P<id>[a-zA-Z0-9_-]+)', array(array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_block'),
            'permission_callback' => array($this, 'check_permission'),
        ), array(
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => array($this, 'update_block'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => $this->get_block_schema(),
        ), array(
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => array($this, 'delete_block'),
            'permission_callback' => array($this, 'check_permission'),
        )) );
        // Block generation and export.
        register_rest_route( $this->namespace, '/blocks/(?P<id>[a-zA-Z0-9_-]+)/generate', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'generate_block'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        register_rest_route( $this->namespace, '/blocks/(?P<id>[a-zA-Z0-9_-]+)/export', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'export_block'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        // Schema validation.
        register_rest_route( $this->namespace, '/validate', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'validate_schema'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        // Slug uniqueness check.
        register_rest_route( $this->namespace, '/check-slug', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'check_slug_availability'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'slug'       => array(
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_key',
                ),
                'exclude_id' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_key',
                ),
            ),
        ) );
        // Settings.
        register_rest_route( $this->namespace, '/settings', array(array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_settings'),
            'permission_callback' => array($this, 'check_settings_permission'),
        ), array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'update_settings'),
            'permission_callback' => array($this, 'check_settings_permission'),
        )) );
        // Role management endpoints.
        register_rest_route( $this->namespace, '/roles', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_roles'),
            'permission_callback' => array($this, 'check_role_management_permission'),
        ) );
        register_rest_route( $this->namespace, '/roles/mappings', array(array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_role_mappings'),
            'permission_callback' => array($this, 'check_role_management_permission'),
        ), array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'update_role_mappings'),
            'permission_callback' => array($this, 'check_role_management_permission'),
        )) );
        register_rest_route( $this->namespace, '/roles/capabilities', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_capabilities'),
            'permission_callback' => array($this, 'check_role_management_permission'),
        ) );
        register_rest_route( $this->namespace, '/roles/reset', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'reset_role_mappings'),
            'permission_callback' => array($this, 'check_role_management_permission'),
        ) );
        // Templates.
        register_rest_route( $this->namespace, '/templates', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_templates'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        // Import existing block.
        register_rest_route( $this->namespace, '/import', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'import_block'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'path' => array(
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            ),
        ) );
        // Available blocks (WordPress core + custom blocks).
        register_rest_route( $this->namespace, '/available-blocks', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_available_blocks'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        // Sync operations.
        register_rest_route( $this->namespace, '/sync-status', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_sync_status'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'force_refresh' => array(
                    'type'              => 'boolean',
                    'default'           => false,
                    'sanitize_callback' => 'rest_sanitize_boolean',
                ),
            ),
        ) );
        register_rest_route( $this->namespace, '/sync/import/(?P<block_id>[a-zA-Z0-9_-]+)', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'import_block_files'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        register_rest_route( $this->namespace, '/sync/discard/(?P<block_id>[a-zA-Z0-9_-]+)', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'discard_file_changes'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        register_rest_route( $this->namespace, '/sync/regenerate/(?P<block_id>[a-zA-Z0-9_-]+)', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'regenerate_block_files'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        register_rest_route( $this->namespace, '/sync/diff/(?P<block_id>[a-zA-Z0-9_-]+)', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_block_diff'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        // New block detection.
        register_rest_route( $this->namespace, '/sync/detect-new', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'detect_new_blocks'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        register_rest_route( $this->namespace, '/sync/import-new', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'import_new_block'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'block_dir' => array(
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            ),
        ) );
        // Orphaned block detection.
        register_rest_route( $this->namespace, '/sync/detect-orphaned', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'detect_orphaned_blocks'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        register_rest_route( $this->namespace, '/sync/remove-orphaned', array(
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => array($this, 'remove_orphaned_block'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'block_dir' => array(
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            ),
        ) );
        // Bulk block deletion.
        register_rest_route( $this->namespace, '/blocks/bulk-delete', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'bulk_delete_blocks'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'block_ids' => array(
                    'required'          => true,
                    'type'              => 'array',
                    'items'             => array(
                        'type' => 'string',
                    ),
                    'validate_callback' => function ( $param ) {
                        return is_array( $param ) && !empty( $param );
                    },
                ),
            ),
        ) );
        // Bulk block duplication.
        register_rest_route( $this->namespace, '/blocks/bulk-duplicate', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'bulk_duplicate_blocks'),
            'permission_callback' => array($this, 'check_permission'),
            'args'                => array(
                'block_ids' => array(
                    'required'          => true,
                    'type'              => 'array',
                    'items'             => array(
                        'type' => 'string',
                    ),
                    'validate_callback' => function ( $param ) {
                        return is_array( $param ) && !empty( $param );
                    },
                ),
            ),
        ) );
        // Get available content types (post types and taxonomies).
        register_rest_route( $this->namespace, '/content-types', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_content_types'),
            'permission_callback' => array($this, 'check_permission'),
        ) );
        // Local icons endpoint.
        register_rest_route( $this->namespace, '/local-icons', array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_local_icons'),
            'permission_callback' => array($this, 'check_read_permission'),
        ) );
        // Import block from ZIP file.
        register_rest_route( $this->namespace, '/import-zip', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'import_block_from_zip'),
            'permission_callback' => array($this, 'check_write_permission'),
        ) );
        // Table preferences.
        register_rest_route( $this->namespace, '/preferences/table', array(array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array($this, 'get_table_preferences'),
            'permission_callback' => array($this, 'check_preferences_permission'),
        ), array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'save_table_preferences'),
            'permission_callback' => array($this, 'check_preferences_permission'),
            'args'                => array(
                'sort'         => array(
                    'required' => false,
                    'type'     => 'object',
                ),
                'perPage'      => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
                'hiddenFields' => array(
                    'required' => false,
                    'type'     => 'array',
                    'items'    => array(
                        'type' => 'string',
                    ),
                ),
            ),
        )) );
    }

    /**
     * Get all blocks.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_blocks( $request ) {
        // Validate request (even if we don't use specific parameters, we validate the request object).
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $this->maybe_auto_sync_before_read();
        $blocks = $this->block_manager->get_all_block_schemas();
        return $this->success_response( array_values( $blocks ), __( 'Blocks retrieved successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Get a single block.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_block( $request ) {
        $id = $request->get_param( 'id' );
        $this->maybe_auto_sync_before_read( $id );
        $block = $this->block_manager->get_block_schema( $id );
        if ( !$block ) {
            return $this->error_response( __( 'Block not found.', 'wpbits-block-studio' ), 404 );
        }
        // Compute filesModified flag for warning banner logic.
        $block['filesModified'] = $this->check_files_modified( $id, $block );
        return $this->success_response( $block );
    }

    /**
     * Run auto-sync before returning block schema data to the admin UI.
     *
     * The global auto-sync hook is throttled to protect normal page loads. REST
     * reads for the block editor are different: they are the moment the user
     * expects manually edited files to appear in the UI.
     *
     * @param string|null $block_id Optional block ID for a targeted sync.
     * @return void
     */
    private function maybe_auto_sync_before_read( $block_id = null ) {
        if ( !class_exists( Auto_Sync_Manager::class ) ) {
            return;
        }
        $auto_sync_manager = Auto_Sync_Manager::instance();
        if ( $block_id ) {
            $block = $this->block_manager->get_block_schema( $block_id );
            if ( $block && apply_filters(
                'wpbs_auto_sync_enabled_for_block',
                true,
                $block,
                $block_id
            ) ) {
                $auto_sync_manager->auto_sync_block( $block_id );
            }
            return;
        }
        $auto_sync_manager->check_and_sync_blocks();
    }

    /**
     * Check if block source files have been modified after generation.
     *
     * Compares filemtime of template, CSS, and JS files against the
     * generated_at timestamp stored in the block's .wpbs-lock file.
     *
     * Edge cases:
     * - Missing .wpbs-lock file or invalid generated_at → false (show banner)
     * - Block directory doesn't exist → false (show banner)
     * - File doesn't exist on disk → true (hide banner, per Requirement 4.4)
     * - Filesystem error (filemtime returns false) → true (hide banner)
     *
     * @since 1.0.0
     * @param string $block_id Block ID.
     * @param array  $schema   Block schema data.
     * @return bool True if any source file's mtime > generated_at.
     */
    private function check_files_modified( $block_id, $schema ) {
        $fs = Filesystem_Helper::instance();
        // Determine block directory.
        $output_path = wpbs_get_output_directory();
        $block_slug = ( isset( $schema['block']['slug'] ) ? $schema['block']['slug'] : '' );
        if ( empty( $block_slug ) ) {
            return false;
        }
        $block_dir = trailingslashit( $output_path ) . $block_slug;
        if ( !$fs->exists( $block_dir ) ) {
            return false;
        }
        $block_dir_trail = trailingslashit( $block_dir );
        $lock_file = $block_dir_trail . '.wpbs-lock';
        if ( !$fs->exists( $lock_file ) ) {
            return false;
        }
        $lock_content = $fs->read_file( $lock_file );
        if ( false === $lock_content ) {
            return false;
        }
        $lock_data = json_decode( $lock_content, true );
        if ( !is_array( $lock_data ) ) {
            return false;
        }
        // Use created_at — the immutable timestamp from when the block was first generated.
        $created_at_str = ( isset( $lock_data['created_at'] ) ? $lock_data['created_at'] : null );
        if ( !$created_at_str ) {
            return false;
        }
        $created_at = strtotime( $created_at_str );
        if ( false === $created_at || $created_at <= 0 ) {
            return false;
        }
        // Use created_at as the sole reference time — it is the immutable timestamp
        // from when the block was first generated and never changes.
        // We intentionally do NOT use lock_mtime here: the lock file is rewritten on
        // every auto-sync pass, so its mtime is always more recent than any user edit,
        // making file_mtime > reference_time permanently false.
        $reference_time = $created_at;
        // Check source files — if any has mtime > reference_time, files have been modified externally.
        $files_to_check = array(
            'template.twig',
            'style.css',
            'editor.css',
            'frontend.js'
        );
        foreach ( $files_to_check as $filename ) {
            $file_path = $block_dir_trail . $filename;
            if ( !$fs->exists( $file_path ) ) {
                continue;
            }
            $file_mtime = $fs->filemtime( $file_path );
            if ( false === $file_mtime ) {
                continue;
            }
            if ( $file_mtime > $reference_time ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Create a new block.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function create_block( $request ) {
        // Check manage blocks permission.
        if ( !$this->check_write_permission() ) {
            return $this->error_response( __( 'You do not have permission to manage blocks.', 'wpbits-block-studio' ), 403 );
        }
        $data = $request->get_json_params();
        // Check if data is empty.
        if ( empty( $data ) || empty( $data['block'] ) ) {
            return $this->error_response( __( 'Block data is required.', 'wpbits-block-studio' ), 400, array(
                'block' => __( 'Block configuration is required.', 'wpbits-block-studio' ),
            ) );
        }
        // Sanitize schema.
        $schema = $this->json_handler->sanitize_schema( $data );
        // Server-side slug sanitization fallback.
        $slug = sanitize_title( $schema['block']['slug'] ?? '' );
        $title = $schema['block']['title'] ?? '';
        // Fallback: if slug is empty but title exists, generate from title.
        if ( empty( $slug ) && !empty( $title ) ) {
            $slug = sanitize_title( $title );
        }
        // Validation: both empty.
        if ( empty( $slug ) && empty( $title ) ) {
            return $this->error_response( __( 'A slug or title is required.', 'wpbits-block-studio' ), 400 );
        }
        $schema['block']['slug'] = $slug;
        // Validate schema.
        $validation = $this->json_handler->validate_schema( $schema );
        if ( !$validation['success'] ) {
            // Check if this is a duplicate slug error.
            if ( isset( $validation['errors']['slug_duplicate'] ) ) {
                return $this->error_response( 
                    $validation['errors']['slug_duplicate'],
                    409,
                    // HTTP 409 Conflict.
                    $validation['errors']
                 );
            }
            // Other validation errors return 400.
            return $this->error_response( __( 'Schema validation failed.', 'wpbits-block-studio' ), 400, $validation['errors'] );
        }
        // Save block.
        $result = $this->block_manager->save_block_schema( $schema );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 500 );
        }
        // Clear sync cache.
        $this->sync_manager->clear_cache();
        $generation_result = $this->generate_files_for_saved_schema( $result['data'] );
        if ( !$generation_result['success'] ) {
            return $this->error_response( $generation_result['message'], 500 );
        }
        return $this->success_response( $result['data'], $result['message'], 201 );
    }

    /**
     * Update an existing block.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function update_block( $request ) {
        // Check manage blocks permission.
        if ( !$this->check_write_permission() ) {
            return $this->error_response( __( 'You do not have permission to manage blocks.', 'wpbits-block-studio' ), 403 );
        }
        $id = $request->get_param( 'id' );
        $data = $request->get_json_params();
        // Check if block exists.
        $existing = $this->block_manager->get_block_schema( $id );
        if ( !$existing ) {
            return $this->error_response( __( 'Block not found.', 'wpbits-block-studio' ), 404 );
        }
        // Preserve ID for duplicate check exclusion.
        $data['id'] = $id;
        // Sanitize schema.
        $schema = $this->json_handler->sanitize_schema( $data );
        // Ensure ID is preserved in schema before validation.
        $schema['id'] = $id;
        // Server-side slug sanitization fallback.
        $slug = sanitize_title( $schema['block']['slug'] ?? '' );
        $title = $schema['block']['title'] ?? '';
        // Fallback: if slug is empty but title exists, generate from title.
        if ( empty( $slug ) && !empty( $title ) ) {
            $slug = sanitize_title( $title );
        }
        // Validation: both empty.
        if ( empty( $slug ) && empty( $title ) ) {
            return $this->error_response( __( 'A slug or title is required.', 'wpbits-block-studio' ), 400 );
        }
        $schema['block']['slug'] = $slug;
        // Validate schema.
        $validation = $this->json_handler->validate_schema( $schema );
        if ( !$validation['success'] ) {
            // Check if this is a duplicate slug error.
            if ( isset( $validation['errors']['slug_duplicate'] ) ) {
                return $this->error_response( 
                    $validation['errors']['slug_duplicate'],
                    409,
                    // HTTP 409 Conflict.
                    $validation['errors']
                 );
            }
            // Other validation errors return 400.
            return $this->error_response( __( 'Schema validation failed.', 'wpbits-block-studio' ), 400, $validation['errors'] );
        }
        // Save block.
        $result = $this->block_manager->save_block_schema( $schema );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 500 );
        }
        // Clear sync cache.
        $this->sync_manager->clear_cache( $id );
        // Clear auto-sync blocks cache when autoSync setting changes.
        delete_transient( 'wpbs_auto_sync_blocks' );
        $generation_result = $this->generate_files_for_saved_schema( $result['data'] );
        if ( !$generation_result['success'] ) {
            return $this->error_response( $generation_result['message'], 500 );
        }
        return $this->success_response( $result['data'], $result['message'] );
    }

    /**
     * Generate block files after an explicit UI create/update save.
     *
     * Auto-sync imports filesystem edits into the database. A UI save is the
     * opposite direction, so the saved schema must be written back to disk.
     *
     * @param array $schema Saved block schema.
     * @return array Generation result.
     */
    private function generate_files_for_saved_schema( $schema ) {
        if ( empty( $schema['output'] ) || !is_array( $schema['output'] ) ) {
            $schema['output'] = array();
        }
        $schema['output']['overwrite'] = true;
        $output_path = wpbs_get_output_directory();
        return $this->block_generator->generate_block( $schema, $output_path );
    }

    /**
     * Delete a block.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function delete_block( $request ) {
        // Check manage blocks permission.
        if ( !$this->check_delete_permission() ) {
            return $this->error_response( __( 'You do not have permission to manage blocks.', 'wpbits-block-studio' ), 403 );
        }
        $id = $request->get_param( 'id' );
        $result = $this->block_manager->delete_block_schema( $id );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 404 );
        }
        // Clear sync cache.
        $this->sync_manager->clear_cache( $id );
        return $this->success_response( null, $result['message'] );
    }

    /**
     * Bulk delete blocks.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function bulk_delete_blocks( $request ) {
        $block_ids = $request->get_param( 'block_ids' );
        // Validate that block_ids is an array and not empty.
        if ( !is_array( $block_ids ) || empty( $block_ids ) ) {
            return $this->error_response( __( 'Block IDs must be a non-empty array.', 'wpbits-block-studio' ), 400 );
        }
        $deleted_count = 0;
        $failed_count = 0;
        $failed_blocks = array();
        // Loop through each block ID and attempt deletion.
        foreach ( $block_ids as $id ) {
            $result = $this->block_manager->delete_block_schema( $id );
            if ( $result['success'] ) {
                ++$deleted_count;
            } else {
                ++$failed_count;
                $failed_blocks[$id] = $result['message'];
            }
        }
        // If all deletions failed, return error.
        if ( 0 === $deleted_count ) {
            return $this->error_response( __( 'Failed to delete any blocks.', 'wpbits-block-studio' ), 400, array(
                'failed_blocks' => $failed_blocks,
            ) );
        }
        // Return success with details about the operation.
        $message = sprintf( 
            /* translators: %1$d: number of deleted blocks */
            _n(
                '%1$d block deleted successfully.',
                '%1$d blocks deleted successfully.',
                $deleted_count,
                'wpbits-block-studio'
            ),
            $deleted_count
         );
        if ( $failed_count > 0 ) {
            $message .= sprintf( 
                /* translators: %1$d: number of failed deletions */
                _n(
                    ' %1$d deletion failed.',
                    ' %1$d deletions failed.',
                    $failed_count,
                    'wpbits-block-studio'
                ),
                $failed_count
             );
        }
        // Clear sync cache.
        $this->sync_manager->clear_cache();
        return $this->success_response( array(
            'deleted_count' => $deleted_count,
            'failed_count'  => $failed_count,
            'failed_blocks' => $failed_blocks,
        ), $message );
    }

    /**
     * Bulk duplicate blocks.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function bulk_duplicate_blocks( $request ) {
        // Check write permission.
        if ( !$this->check_write_permission() ) {
            return $this->error_response( __( 'You do not have permission to manage blocks.', 'wpbits-block-studio' ), 403 );
        }
        $block_ids = $request->get_param( 'block_ids' );
        // Validate that block_ids is an array and not empty.
        if ( !is_array( $block_ids ) || empty( $block_ids ) ) {
            return $this->error_response( __( 'Block IDs must be a non-empty array.', 'wpbits-block-studio' ), 400 );
        }
        $schemas = $this->block_manager->get_all_block_schemas();
        $duplicated = 0;
        $failed = 0;
        $errors = array();
        $new_block_ids = array();
        foreach ( $block_ids as $block_id ) {
            // Check if the source block exists.
            $original_schema = $schemas[$block_id] ?? null;
            if ( !$original_schema ) {
                ++$failed;
                $errors[] = sprintf( 
                    /* translators: %s: block ID */
                    __( "Block '%s' not found.", 'wpbits-block-studio' ),
                    $block_id
                 );
                continue;
            }
            $original_slug = $original_schema['block']['slug'] ?? '';
            $original_title = $original_schema['block']['title'] ?? '';
            $original_namespace = $original_schema['block']['namespace'] ?? '';
            $new_slug = $original_slug . '-copy';
            // Check for slug conflicts across all existing schemas (including newly duplicated ones).
            $slug_exists = false;
            foreach ( $schemas as $existing_schema ) {
                if ( isset( $existing_schema['block']['slug'] ) && $existing_schema['block']['slug'] === $new_slug ) {
                    $slug_exists = true;
                    break;
                }
            }
            if ( $slug_exists ) {
                ++$failed;
                $errors[] = sprintf( 
                    /* translators: 1: block ID, 2: conflicting slug */
                    __( "Block '%1\$s' slug conflict: '%2\$s' already exists.", 'wpbits-block-studio' ),
                    $block_id,
                    $new_slug
                 );
                continue;
            }
            // Clone the schema and modify for the duplicate.
            $new_schema = $original_schema;
            $new_schema['id'] = sanitize_key( $original_namespace . '_' . $new_slug . '_' . time() );
            $new_schema['block']['slug'] = $new_slug;
            $new_schema['block']['title'] = $original_title . ' (Copy)';
            $new_schema['created_at'] = current_time( 'mysql' );
            $new_schema['updated_at'] = current_time( 'mysql' );
            unset($new_schema['checksums']);
            unset($new_schema['sync_metadata']);
            // Save the duplicated block.
            $result = $this->block_manager->save_block_schema( $new_schema );
            if ( $result['success'] ) {
                ++$duplicated;
                $new_block_ids[] = $new_schema['id'];
                // Update local schemas to detect conflicts for subsequent iterations.
                $schemas[$new_schema['id']] = $new_schema;
            } else {
                ++$failed;
                $errors[] = sprintf( 
                    /* translators: 1: block ID, 2: error message */
                    __( "Block '%1\$s' duplication failed: %2\$s", 'wpbits-block-studio' ),
                    $block_id,
                    $result['message']
                 );
            }
        }
        // Clear sync cache.
        $this->sync_manager->clear_cache();
        // Build response.
        if ( $failed > 0 ) {
            $message = __( 'Bulk duplicate completed with errors.', 'wpbits-block-studio' );
            $response_data = array(
                'duplicated' => $duplicated,
                'failed'     => $failed,
                'errors'     => $errors,
            );
            if ( !empty( $new_block_ids ) ) {
                $response_data['new_block_ids'] = $new_block_ids;
            }
            // If some succeeded, return 200 with partial success info.
            if ( $duplicated > 0 ) {
                return new \WP_REST_Response(array(
                    'success' => false,
                    'message' => $message,
                    'data'    => $response_data,
                ), 200);
            }
            // If all failed, return error.
            return $this->error_response( $message, 400, $response_data );
        }
        $message = sprintf( 
            /* translators: %d: number of duplicated blocks */
            _n(
                '%d block duplicated successfully.',
                '%d blocks duplicated successfully.',
                $duplicated,
                'wpbits-block-studio'
            ),
            $duplicated
         );
        return $this->success_response( array(
            'duplicated'    => $duplicated,
            'failed'        => 0,
            'new_block_ids' => $new_block_ids,
        ), $message );
    }

    /**
     * Get available content types (post types and taxonomies).
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_content_types( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        // Get all public post types.
        $post_types = get_post_types( array(
            'public' => true,
        ), 'objects' );
        $post_type_options = array();
        foreach ( $post_types as $post_type ) {
            $post_type_options[] = array(
                'label' => $post_type->label,
                'value' => $post_type->name,
            );
        }
        // Get all public taxonomies.
        $taxonomies = get_taxonomies( array(
            'public' => true,
        ), 'objects' );
        $taxonomy_options = array();
        foreach ( $taxonomies as $taxonomy ) {
            $taxonomy_options[] = array(
                'label' => $taxonomy->label,
                'value' => $taxonomy->name,
            );
        }
        return $this->success_response( array(
            'post_types' => $post_type_options,
            'taxonomies' => $taxonomy_options,
        ), __( 'Content types retrieved successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Generate block files.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function generate_block( $request ) {
        $id = $request->get_param( 'id' );
        $schema = $this->block_manager->get_block_schema( $id );
        if ( !$schema ) {
            return $this->error_response( __( 'Block not found.', 'wpbits-block-studio' ), 404 );
        }
        // Use global output directory (ignore per-block output path).
        $output_path = wpbs_get_output_directory();
        // Generate block.
        $result = $this->block_generator->generate_block( $schema, $output_path );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 500 );
        }
        return $this->success_response( $result, $result['message'] );
    }

    /**
     * Export block to ZIP.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function export_block( $request ) {
        // Check manage blocks permission.
        if ( !$this->check_export_permission() ) {
            return $this->error_response( __( 'You do not have permission to manage blocks.', 'wpbits-block-studio' ), 403 );
        }
        $id = $request->get_param( 'id' );
        $result = $this->block_manager->export_block_to_zip( $id );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 500 );
        }
        return $this->success_response( array(
            'zip_url'  => $result['zip_url'],
            'zip_path' => $result['zip_path'],
        ), $result['message'] );
    }

    /**
     * Validate schema.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function validate_schema( $request ) {
        $data = $request->get_json_params();
        // Check for required block data.
        if ( empty( $data ) || empty( $data['block'] ) ) {
            return $this->success_response( array(
                'valid'  => false,
                'errors' => array(
                    'block' => __( 'Block configuration is required.', 'wpbits-block-studio' ),
                ),
            ), __( 'Schema has validation errors.', 'wpbits-block-studio' ) );
        }
        $result = $this->json_handler->validate_schema( $data );
        // Return validation result even if there are errors (don't throw 400).
        // This allows the frontend to display validation messages.
        return $this->success_response( array(
            'valid'  => $result['success'],
            'errors' => $result['errors'] ?? array(),
        ), ( $result['success'] ? __( 'Schema is valid.', 'wpbits-block-studio' ) : __( 'Schema has validation errors.', 'wpbits-block-studio' ) ) );
    }

    /**
     * Check if a namespace/slug combination is available.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function check_slug_availability( $request ) {
        $slug = $request->get_param( 'slug' );
        $exclude_id = $request->get_param( 'exclude_id' );
        // Use JSON_Handler to check for duplicates (slug only, namespace is irrelevant).
        $duplicate_check = $this->json_handler->check_duplicate_slug( $slug, $exclude_id );
        if ( $duplicate_check['is_duplicate'] ) {
            $existing = $duplicate_check['existing_block'];
            return $this->success_response( array(
                'available'      => false,
                'existing_block' => $existing,
                'message'        => sprintf(
                    /* translators: 1: slug, 2: existing block title, 3: existing namespace */
                    __( 'A block with slug "%1$s" already exists: "%2$s" (namespace: %3$s)', 'wpbits-block-studio' ),
                    $existing['slug'],
                    $existing['title'],
                    $existing['namespace']
                ),
            ) );
        }
        return $this->success_response( array(
            'available' => true,
            'message'   => __( 'This slug is available.', 'wpbits-block-studio' ),
        ) );
    }

    /**
     * Get main plugin header data for export defaults.
     *
     * Reads Author, Author URI, Version, Requires at least, and Requires PHP
     * from the main block-studio.php plugin header.
     *
     * @return array Plugin header data with keys: Author, AuthorURI, Version, RequiresWP, RequiresPHP.
     */
    private function get_plugin_header_data() {
        if ( !function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $plugin_data = get_plugin_data( WPBS_PLUGIN_FILE, false, false );
        return array(
            'Author'      => $plugin_data['Author'] ?? '',
            'AuthorURI'   => $plugin_data['AuthorURI'] ?? '',
            'Version'     => $plugin_data['Version'] ?? '1.0.0',
            'RequiresWP'  => $plugin_data['RequiresWP'] ?? '6.5',
            'RequiresPHP' => $plugin_data['RequiresPHP'] ?? '8.0',
        );
    }

    /**
     * Get plugin settings.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_settings( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $stored_settings = get_option( 'wpbs_settings', array() );
        $settings = $stored_settings;
        // Provide defaults.
        $defaults = array(
            'default_namespace' => 'custom',
            'default_category'  => 'widgets',
        );
        $settings = wp_parse_args( $settings, $defaults );
        unset($settings['default_output']);
        unset($settings['default_template_mode'], $settings['custom_categories']);
        return $this->success_response( $settings );
    }

    /**
     * Update plugin settings.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function update_settings( $request ) {
        $data = $request->get_json_params();
        $existing_settings = get_option( 'wpbs_settings', array() );
        // Sanitize base settings (always allowed).
        $settings = array(
            'default_namespace' => sanitize_key( $data['default_namespace'] ?? 'custom' ),
            'default_category'  => sanitize_key( $data['default_category'] ?? 'widgets' ),
        );
        // Save settings first so wpbs_get_output_directory() resolves the new path.
        update_option( 'wpbs_settings', $settings );
        // Clear plugin-owned caches that can be affected by settings changes.
        $this->clear_settings_related_caches();
        return $this->success_response( $settings, __( 'Settings updated successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Clear plugin-owned caches affected by settings changes.
     */
    private function clear_settings_related_caches() {
        $transients = array(
            'wpbs_block_cache',
            'wpbs_template_cache',
            'wpbs_available_blocks',
            'wpbs_local_icons',
            'wpbs_auto_sync_blocks',
            'wpbs_auto_sync_last_check'
        );
        foreach ( $transients as $transient_name ) {
            delete_transient( $transient_name );
            if ( function_exists( 'delete_site_transient' ) ) {
                delete_site_transient( $transient_name );
            }
        }
        // Sync status uses per-block transient keys, so use the existing targeted clearer.
        $this->sync_manager->clear_cache();
    }

    /**
     * Get available templates.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_templates( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $template_manager = Template_Manager::instance();
        $templates = $template_manager->get_all_templates();
        return $this->success_response( $templates );
    }

    /**
     * Import existing block.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function import_block( $request ) {
        $path = $request->get_param( 'path' );
        $result = $this->block_manager->import_block_from_theme( $path );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 400 );
        }
        return $this->success_response( $result['data'] ?? null, $result['message'] );
    }

    /**
     * Get available blocks (WordPress core + custom blocks).
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_available_blocks( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $blocks = $this->block_generator->get_available_blocks();
        return $this->success_response( $blocks, __( 'Available blocks retrieved successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Get sync status for all blocks.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_sync_status( $request ) {
        $force_refresh = $request->get_param( 'force_refresh' );
        $sync_status = $this->sync_manager->check_sync_status( $force_refresh );
        return $this->success_response( $sync_status, __( 'Sync status retrieved successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Import block from filesystem to database.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function import_block_files( $request ) {
        $block_id = $request->get_param( 'block_id' );
        $result = $this->sync_manager->import_block_from_files( $block_id );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 400 );
        }
        return $this->success_response( $result['data'], $result['message'] );
    }

    /**
     * Discard file changes and regenerate from database.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function discard_file_changes( $request ) {
        $block_id = $request->get_param( 'block_id' );
        $result = $this->sync_manager->discard_file_changes( $block_id );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 400 );
        }
        return $this->success_response( $result['data'], $result['message'] );
    }

    /**
     * Force regenerate block files from database.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function regenerate_block_files( $request ) {
        $block_id = $request->get_param( 'block_id' );
        $result = $this->sync_manager->regenerate_block_files( $block_id );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 400 );
        }
        return $this->success_response( $result['data'], $result['message'] );
    }

    /**
     * Get file differences for a block.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_block_diff( $request ) {
        $block_id = $request->get_param( 'block_id' );
        $result = $this->sync_manager->get_block_diff( $block_id );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 404 );
        }
        return $this->success_response( $result['data'], __( 'Block diff retrieved successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Detect new block folders in filesystem.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function detect_new_blocks( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $result = $this->sync_manager->detect_new_blocks();
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 500 );
        }
        return $this->success_response( $result['data'], __( 'New blocks detected successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Import new block from filesystem.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function import_new_block( $request ) {
        $block_dir = $request->get_param( 'block_dir' );
        // Validate path is within output directory.
        $generated_blocks_dir = realpath( wpbs_get_output_directory() );
        $block_dir_real = realpath( $block_dir );
        if ( false === $block_dir_real || strpos( $block_dir_real, $generated_blocks_dir ) !== 0 ) {
            return $this->error_response( __( 'Invalid block directory path.', 'wpbits-block-studio' ), 400 );
        }
        $result = $this->sync_manager->import_new_block( $block_dir_real );
        if ( !$result['success'] ) {
            $status_code = 400;
            if ( isset( $result['error_code'] ) && 'name_conflict' === $result['error_code'] ) {
                $status_code = 409;
                // Conflict.
            }
            // Include detailed errors and details in response.
            $error_data = array(
                'message' => $result['message'],
            );
            if ( isset( $result['errors'] ) ) {
                $error_data['errors'] = $result['errors'];
            }
            if ( isset( $result['details'] ) ) {
                $error_data['details'] = $result['details'];
            }
            return new \WP_REST_Response($error_data, $status_code);
        }
        return $this->success_response( $result['data'], $result['message'], 201 );
    }

    /**
     * Detect orphaned block folders in filesystem.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function detect_orphaned_blocks( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $result = $this->sync_manager->detect_orphaned_blocks();
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 500 );
        }
        return $this->success_response( $result['data'], __( 'Orphaned blocks detected successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Remove orphaned block directory.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function remove_orphaned_block( $request ) {
        $block_dir = $request->get_param( 'block_dir' );
        // Validate path is within output directory.
        $generated_blocks_dir = realpath( wpbs_get_output_directory() );
        $block_dir_real = realpath( $block_dir );
        if ( false === $block_dir_real || strpos( $block_dir_real, $generated_blocks_dir ) !== 0 ) {
            return $this->error_response( __( 'Invalid block directory path.', 'wpbits-block-studio' ), 400 );
        }
        $result = $this->sync_manager->remove_orphaned_block( $block_dir_real );
        if ( !$result['success'] ) {
            return $this->error_response( $result['message'], 400 );
        }
        return $this->success_response( $result['data'], $result['message'] );
    }

    /**
     * Check if user has permission to access the API (for write operations).
     *
     * @return bool True if user has permission.
     */
    public function check_permission() {
        $role_manager = Role_Manager::instance();
        return $role_manager->current_user_can( 'manage_blocks' );
    }

    /**
     * Check if user has permission to read blocks.
     *
     * Less restrictive than write permissions.
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public function check_read_permission() {
        $role_manager = Role_Manager::instance();
        return $role_manager->current_user_can( 'manage_blocks' );
    }

    /**
     * Check if user has permission to write/create/update blocks.
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public function check_write_permission() {
        $role_manager = Role_Manager::instance();
        return $role_manager->current_user_can( 'manage_blocks' );
    }

    /**
     * Check if user has permission to delete blocks.
     *
     * Most restrictive permission level.
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public function check_delete_permission() {
        $role_manager = Role_Manager::instance();
        return $role_manager->current_user_can( 'manage_blocks' );
    }

    /**
     * Check if user has permission to export blocks.
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public function check_export_permission() {
        $role_manager = Role_Manager::instance();
        return $role_manager->current_user_can( 'manage_blocks' );
    }

    /**
     * Check if user has permission to manage settings.
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public function check_settings_permission() {
        $role_manager = Role_Manager::instance();
        return $role_manager->current_user_can( 'manage_blocks' );
    }

    /**
     * Check if user has permission to manage roles (administrators only).
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public function check_role_management_permission() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Get all available roles.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_roles( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $role_manager = Role_Manager::instance();
        $roles = $role_manager->get_available_roles();
        return $this->success_response( $roles, __( 'Roles retrieved successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Get role mappings.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_role_mappings( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $role_manager = Role_Manager::instance();
        $mappings = $role_manager->get_role_mappings();
        return $this->success_response( $mappings, __( 'Role mappings retrieved successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Update role mappings.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function update_role_mappings( $request ) {
        $data = $request->get_json_params();
        if ( empty( $data ) || !is_array( $data ) ) {
            return $this->error_response( __( 'Role mappings data is required.', 'wpbits-block-studio' ), 400 );
        }
        $role_manager = Role_Manager::instance();
        $result = $role_manager->update_role_mappings( $data );
        if ( !$result ) {
            return $this->error_response( __( 'Failed to update role mappings.', 'wpbits-block-studio' ), 500 );
        }
        return $this->success_response( $role_manager->get_role_mappings(), __( 'Role mappings updated successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Get capability definitions.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_capabilities( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $role_manager = Role_Manager::instance();
        $capabilities = $role_manager->get_capability_definitions();
        return $this->success_response( $capabilities, __( 'Capabilities retrieved successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Reset role mappings to defaults.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function reset_role_mappings( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        $role_manager = Role_Manager::instance();
        $result = $role_manager->reset_to_defaults();
        if ( !$result ) {
            return $this->error_response( __( 'Failed to reset role mappings.', 'wpbits-block-studio' ), 500 );
        }
        return $this->success_response( $role_manager->get_role_mappings(), __( 'Role mappings reset to defaults successfully.', 'wpbits-block-studio' ) );
    }

    /**
     * Get local icons endpoint.
     *
     * Returns local icons discovered from block directories.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_local_icons( $request ) {
        // Validate request.
        if ( !$request instanceof \WP_REST_Request ) {
            return $this->error_response( __( 'Invalid request.', 'wpbits-block-studio' ), 400 );
        }
        try {
            // Get Block_Generator instance.
            $block_generator = Block_Generator::instance();
            // Call get_local_icons() method.
            $local_icons = $block_generator->get_local_icons();
            // Return success response with local icons array.
            return $this->success_response( $local_icons, __( 'Local icons retrieved successfully.', 'wpbits-block-studio' ) );
        } catch ( \Exception $e ) {
            // Handle errors gracefully - return empty array on failure.
            return $this->success_response( array(), __( 'No local icons found.', 'wpbits-block-studio' ) );
        }
    }

    /**
     * Import a block from a ZIP file upload.
     *
     * Validates the uploaded file, moves it to a temp location, and delegates
     * to Block_Manager::import_block_from_zip() for extraction and import.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function import_block_from_zip( $request ) {
        // 1. Get uploaded file from request.
        $files = $request->get_file_params();
        if ( empty( $files['file'] ) ) {
            return $this->error_response( __( 'No file was uploaded.', 'wpbits-block-studio' ), 400 );
        }
        $file = $files['file'];
        // 2. Validate the file has a .zip extension or mime type.
        $file_ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        $file_type = $file['type'];
        if ( 'zip' !== $file_ext && 'application/zip' !== $file_type && 'application/x-zip-compressed' !== $file_type ) {
            return $this->error_response( __( 'The uploaded file is not a valid ZIP archive.', 'wpbits-block-studio' ), 400 );
        }
        // 3. Use wp_handle_upload() to move the file to a temp location.
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $upload_overrides = array(
            'test_form' => false,
            'mimes'     => array(
                'zip' => 'application/zip',
            ),
        );
        $uploaded_file = wp_handle_upload( $file, $upload_overrides );
        if ( isset( $uploaded_file['error'] ) ) {
            return $this->error_response( $uploaded_file['error'], 500 );
        }
        // 4. Call Block_Manager to import the block from the uploaded ZIP.
        $result = $this->block_manager->import_block_from_zip( $uploaded_file['file'] );
        if ( !$result['success'] ) {
            // Determine appropriate HTTP status code based on error message.
            $status = 500;
            $message = $result['message'];
            // 400 for validation errors (invalid ZIP, missing/invalid block.json).
            if ( strpos( $message, 'block.json' ) !== false || strpos( $message, 'not a valid' ) !== false || strpos( $message, 'invalid JSON' ) !== false || strpos( $message, 'missing' ) !== false || strpos( $message, 'does not contain' ) !== false ) {
                $status = 400;
            }
            // 409 for slug conflict.
            if ( strpos( $message, 'already exists' ) !== false ) {
                $status = 409;
            }
            return $this->error_response( $message, $status );
        }
        // 5. Clear sync cache after successful import.
        $this->sync_manager->clear_cache();
        // 6. Return success response with block data.
        return $this->success_response( $result['data'], $result['message'], 201 );
    }

    /**
     * Check if user has permission to manage table preferences.
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public function check_preferences_permission() {
        $role_manager = Role_Manager::instance();
        return $role_manager->current_user_can( 'manage_blocks' );
    }

    /**
     * Get table preferences for the current user.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function get_table_preferences( $request ) {
        $user_id = get_current_user_id();
        if ( !$user_id ) {
            return $this->error_response( __( 'User not authenticated.', 'wpbits-block-studio' ), 401 );
        }
        $preferences = get_user_meta( $user_id, 'wpbs_table_preferences', true );
        // Return defaults if empty or not set.
        if ( empty( $preferences ) || !is_array( $preferences ) ) {
            $preferences = array(
                'sort'         => array(
                    'field'     => 'title',
                    'direction' => 'asc',
                ),
                'perPage'      => 20,
                'hiddenFields' => array(),
            );
        }
        return $this->success_response( $preferences );
    }

    /**
     * Save table preferences for the current user.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response Response object.
     */
    public function save_table_preferences( $request ) {
        $user_id = get_current_user_id();
        if ( !$user_id ) {
            return $this->error_response( __( 'User not authenticated.', 'wpbits-block-studio' ), 401 );
        }
        $allowed_sort_fields = array(
            'title',
            'namespace',
            'category',
            'status',
            'dateModified'
        );
        $allowed_sort_directions = array('asc', 'desc');
        $allowed_hidden_fields = array(
            'namespace',
            'category',
            'status',
            'dateModified'
        );
        $preferences = array();
        // Validate and sanitize sort.
        $sort = $request->get_param( 'sort' );
        if ( !empty( $sort ) && is_array( $sort ) ) {
            $sort_field = ( isset( $sort['field'] ) ? sanitize_text_field( $sort['field'] ) : '' );
            $sort_direction = ( isset( $sort['direction'] ) ? sanitize_text_field( $sort['direction'] ) : '' );
            if ( !in_array( $sort_field, $allowed_sort_fields, true ) ) {
                return $this->error_response( __( 'Invalid sort field.', 'wpbits-block-studio' ), 400 );
            }
            if ( !in_array( $sort_direction, $allowed_sort_directions, true ) ) {
                return $this->error_response( __( 'Invalid sort direction.', 'wpbits-block-studio' ), 400 );
            }
            $preferences['sort'] = array(
                'field'     => $sort_field,
                'direction' => $sort_direction,
            );
        }
        // Validate and sanitize perPage.
        $per_page = $request->get_param( 'perPage' );
        if ( null !== $per_page ) {
            $per_page = absint( $per_page );
            if ( $per_page < 5 || $per_page > 100 ) {
                return $this->error_response( __( 'perPage must be between 5 and 100.', 'wpbits-block-studio' ), 400 );
            }
            $preferences['perPage'] = $per_page;
        }
        // Validate and sanitize hiddenFields.
        $hidden_fields = $request->get_param( 'hiddenFields' );
        if ( null !== $hidden_fields ) {
            if ( !is_array( $hidden_fields ) ) {
                return $this->error_response( __( 'hiddenFields must be an array.', 'wpbits-block-studio' ), 400 );
            }
            $sanitized_hidden = array();
            foreach ( $hidden_fields as $field ) {
                $field = sanitize_text_field( $field );
                if ( in_array( $field, $allowed_hidden_fields, true ) ) {
                    $sanitized_hidden[] = $field;
                }
            }
            $preferences['hiddenFields'] = $sanitized_hidden;
        }
        // Merge with existing preferences to preserve unset fields.
        $existing = get_user_meta( $user_id, 'wpbs_table_preferences', true );
        if ( !empty( $existing ) && is_array( $existing ) ) {
            $preferences = array_merge( $existing, $preferences );
        }
        update_user_meta( $user_id, 'wpbs_table_preferences', $preferences );
        return $this->success_response( null, __( 'Preferences saved.', 'wpbits-block-studio' ) );
    }

    /**
     * Get block schema for validation.
     *
     * @return array Schema definition.
     */
    public function get_block_schema() {
        return array(
            'block'      => array(
                'type'       => 'object',
                'required'   => true,
                'properties' => array(
                    'name'        => array(
                        'type' => 'string',
                    ),
                    'title'       => array(
                        'type' => 'string',
                    ),
                    'description' => array(
                        'type' => 'string',
                    ),
                    'category'    => array(
                        'type' => 'string',
                    ),
                    'icon'        => array(
                        'type' => 'string',
                    ),
                    'keywords'    => array(
                        'type' => 'array',
                    ),
                ),
            ),
            'attributes' => array(
                'type' => 'object',
            ),
            'style'      => array(
                'type' => 'object',
            ),
            'output'     => array(
                'type' => 'object',
            ),
        );
    }

}
