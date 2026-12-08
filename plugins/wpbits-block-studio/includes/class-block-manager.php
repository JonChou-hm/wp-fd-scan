<?php

/**
 * Block Manager Class
 *
 * Manages block schemas, loading, saving, and retrieval.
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
 * Block Manager class.
 */
class Block_Manager {
    use Traits\Singleton;
    /**
     * Option name for storing block schemas.
     *
     * @var string
     */
    private $option_name = 'wpbs_block_schemas';

    /**
     * Request-level cache for schema lookups by block name.
     *
     * @var array
     */
    private $schema_cache_by_name = array();

    /**
     * Initialize the class.
     */
    protected function init() {
        // Hook into WordPress init if needed.
    }

    /**
     * Determine whether auto-sync must be enabled for a schema.
     *
     * @param array $schema Block schema data.
     * @return bool True when auto-sync is forced on.
     */
    public static function is_auto_sync_forced_for_schema( $schema ) {
        if ( !is_array( $schema ) ) {
            return false;
        }
        return false;
    }

    /**
     * Save a block schema.
     *
     * @param array $data Block schema data.
     * @return array Response with success status and data.
     */
    public function save_block_schema( $data ) {
        // Validate required fields.
        if ( empty( $data['block']['namespace'] ) || empty( $data['block']['slug'] ) ) {
            return array(
                'success' => false,
                'message' => __( 'Block namespace and slug are required.', 'wpbits-block-studio' ),
            );
        }
        $submitted_data = $data;
        $data['autoSync'] = true;
        $schemas = $this->get_all_block_schemas();
        // Generate unique ID if not provided.
        if ( empty( $data['id'] ) ) {
            $data['id'] = $this->generate_block_id( $data['block']['namespace'], $data['block']['slug'] );
        }
        // Check if this is a new block or an update.
        $is_new_block = !isset( $schemas[$data['id']] );
        // Add metadata.
        $data['created_at'] = $data['created_at'] ?? current_time( 'mysql' );
        $data['updated_at'] = current_time( 'mysql' );
        // Initialize checksums array if not provided.
        if ( !isset( $data['checksums'] ) ) {
            $data['checksums'] = array();
        }
        // Initialize autoSync field if not provided (default: false).
        if ( !isset( $data['autoSync'] ) ) {
            $data['autoSync'] = false;
        }
        if ( self::is_auto_sync_forced_for_schema( $data ) ) {
            $data['autoSync'] = true;
        }
        // Initialize template metadata if not provided.
        if ( !isset( $data['templateMetadata'] ) ) {
            $data['templateMetadata'] = array(
                'lastModified' => null,
                'modifiedBy'   => null,
                'version'      => '1.0.0',
            );
        }
        // Update template metadata when template is modified.
        if ( !$is_new_block && isset( $schemas[$data['id']] ) ) {
            $old_template = $schemas[$data['id']]['template'] ?? '';
            $new_template = $data['template'] ?? '';
            // If template content has changed, update metadata.
            if ( $old_template !== $new_template ) {
                $data['templateMetadata']['lastModified'] = current_time( 'mysql' );
                $data['templateMetadata']['modifiedBy'] = get_current_user_id();
            }
        } elseif ( $is_new_block && !empty( $data['template'] ) ) {
            // For new blocks with template, set initial metadata.
            $data['templateMetadata']['lastModified'] = current_time( 'mysql' );
            $data['templateMetadata']['modifiedBy'] = get_current_user_id();
        }
        // Initialize sync_metadata if not provided.
        if ( !isset( $data['sync_metadata'] ) ) {
            $data['sync_metadata'] = array(
                'last_generated'   => null,
                'last_checked'     => null,
                'last_imported'    => null,
                'last_auto_sync'   => null,
                'auto_sync_error'  => null,
                'generation_count' => 0,
            );
        }
        // Preserve existing sync_metadata values if updating.
        if ( !$is_new_block && isset( $schemas[$data['id']]['sync_metadata'] ) ) {
            // Preserve existing values, but allow updates if provided.
            $data['sync_metadata'] = array_merge( $schemas[$data['id']]['sync_metadata'], $data['sync_metadata'] );
        }
        // Save schema.
        $schemas[$data['id']] = $data;
        $saved = update_option( $this->option_name, $schemas );
        if ( $saved ) {
            delete_transient( 'wpbs_auto_sync_blocks' );
            // Trigger cache invalidation.
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            do_action( 'wpbs_schema_updated', $data['id'], $data );
            return array(
                'success' => true,
                'message' => __( 'Block schema saved successfully.', 'wpbits-block-studio' ),
                'data'    => $data,
            );
        }
        return array(
            'success' => false,
            'message' => __( 'Failed to save block schema.', 'wpbits-block-studio' ),
        );
    }

    /**
     * Get a single block schema by ID.
     *
     * @param string $id Block schema ID.
     * @return array|null Block schema or null if not found.
     */
    public function get_block_schema( $id ) {
        $schemas = $this->get_all_block_schemas();
        $schema = $schemas[$id] ?? null;
        if ( $schema ) {
            // Ensure autoSync has a default value (for backward compatibility).
            if ( !isset( $schema['autoSync'] ) ) {
                $schema['autoSync'] = false;
            }
            if ( self::is_auto_sync_forced_for_schema( $schema ) ) {
                $schema['autoSync'] = true;
            }
        }
        return $schema;
    }

    /**
     * Get a block schema by block name (namespace/slug).
     *
     * Uses request-level caching for performance optimization.
     *
     * @param string $block_name Block name in format 'namespace/slug'.
     * @return array|null Block schema or null if not found.
     */
    public function get_block_schema_by_name( $block_name ) {
        // Check cache first.
        if ( isset( $this->schema_cache_by_name[$block_name] ) ) {
            return $this->schema_cache_by_name[$block_name];
        }
        $schemas = $this->get_all_block_schemas();
        foreach ( $schemas as $schema ) {
            if ( !isset( $schema['block']['namespace'] ) || !isset( $schema['block']['slug'] ) ) {
                continue;
            }
            $schema_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];
            if ( $schema_name === $block_name ) {
                // Cache the result for this request.
                $this->schema_cache_by_name[$block_name] = $schema;
                return $schema;
            }
        }
        // Cache null result to avoid repeated lookups.
        $this->schema_cache_by_name[$block_name] = null;
        return null;
    }

    /**
     * Get all block schemas.
     *
     * @return array Array of block schemas.
     */
    public function get_all_block_schemas() {
        $schemas = get_option( $this->option_name, array() );
        $schemas = ( is_array( $schemas ) ? $schemas : array() );
        foreach ( $schemas as $id => $schema ) {
            // Ensure autoSync has a default value (for backward compatibility).
            if ( !isset( $schema['autoSync'] ) ) {
                $schemas[$id]['autoSync'] = false;
            }
            if ( self::is_auto_sync_forced_for_schema( $schemas[$id] ) ) {
                $schemas[$id]['autoSync'] = true;
            }
        }
        return $schemas;
    }

    /**
     * Delete a block schema.
     *
     * @param string $id Block schema ID.
     * @return array Response with success status.
     */
    public function delete_block_schema( $id ) {
        $schemas = $this->get_all_block_schemas();
        if ( !isset( $schemas[$id] ) ) {
            return array(
                'success' => false,
                'message' => __( 'Block schema not found.', 'wpbits-block-studio' ),
            );
        }
        unset($schemas[$id]);
        update_option( $this->option_name, $schemas );
        // Trigger cache invalidation.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        do_action( 'wpbs_schema_updated', $id, null );
        return array(
            'success' => true,
            'message' => __( 'Block schema deleted successfully.', 'wpbits-block-studio' ),
        );
    }

    /**
     * Import a block from a theme or plugin.
     *
     * @param string $path Path to the block directory.
     * @return array Response with success status and imported data.
     */
    public function import_block_from_theme( $path ) {
        $fs = Filesystem_Helper::instance();
        $block_json_path = trailingslashit( $path ) . 'block.json';
        if ( !$fs->exists( $block_json_path ) ) {
            return array(
                'success' => false,
                'message' => __( 'block.json not found in the specified path.', 'wpbits-block-studio' ),
            );
        }
        // Read and parse block.json.
        $block_json = $fs->read_file( $block_json_path );
        // Find the start of the actual JSON object/array.
        $obj_pos = strpos( $block_json, '{' );
        $arr_pos = strpos( $block_json, '[' );
        if ( false !== $obj_pos || false !== $arr_pos ) {
            $start_pos = ( false !== $obj_pos && (false === $arr_pos || $obj_pos < $arr_pos) ? $obj_pos : $arr_pos );
            $block_json = substr( $block_json, $start_pos );
        }
        $block_data = json_decode( $block_json, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return array(
                'success' => false,
                'message' => __( 'Invalid JSON in block.json file.', 'wpbits-block-studio' ),
            );
        }
        // Convert to our schema format.
        $schema = $this->convert_block_json_to_schema( $block_data, $path );
        // Save the imported schema.
        return $this->save_block_schema( $schema );
    }

    /**
     * Export a block to a ZIP file.
     *
     * @param string $id Block schema ID.
     * @return array Response with success status and file path.
     */
    public function export_block_to_zip( $id ) {
        $schema = $this->get_block_schema( $id );
        if ( !$schema ) {
            return array(
                'success' => false,
                'message' => __( 'Block schema not found.', 'wpbits-block-studio' ),
            );
        }
        // Generate block files first.
        $generator = Block_Generator::instance();
        $temp_path = $this->get_temp_export_path( $id );
        $result = $generator->generate_block( $schema, $temp_path );
        if ( !$result['success'] ) {
            return $result;
        }
        // Create ZIP file.
        $zip_path = $this->create_zip_from_directory( $temp_path, $schema['block']['slug'] );
        if ( !$zip_path ) {
            return array(
                'success' => false,
                'message' => __( 'Failed to create ZIP file.', 'wpbits-block-studio' ),
            );
        }
        // Clean up temp directory.
        $this->delete_directory( $temp_path );
        return array(
            'success'  => true,
            'message'  => __( 'Block exported successfully.', 'wpbits-block-studio' ),
            'zip_path' => $zip_path,
            'zip_url'  => $this->get_zip_url( $zip_path ),
        );
    }

    /**
     * Import a block from a ZIP file.
     *
     * Extracts the ZIP, validates block.json, converts to schema, checks for
     * slug conflicts, assigns a new ID, saves the schema, and generates block files.
     * Cleans up temp directory and uploaded ZIP file regardless of success or failure.
     *
     * @param string $zip_file_path Path to the uploaded ZIP file.
     * @return array Response with success status and data.
     */
    public function import_block_from_zip( $zip_file_path ) {
        $fs = Filesystem_Helper::instance();
        $temp_path = null;
        try {
            // 1. Validate ZipArchive is available.
            if ( !class_exists( 'ZipArchive' ) ) {
                return array(
                    'success' => false,
                    'message' => __( 'The ZipArchive PHP extension is not available.', 'wpbits-block-studio' ),
                );
            }
            // 2. Extract ZIP to a temp directory.
            $upload_dir = wp_upload_dir();
            $temp_base = trailingslashit( $upload_dir['basedir'] ) . 'wpbits-block-studio/wpbs-temp';
            $temp_path = trailingslashit( $temp_base ) . 'import-' . time() . '-' . wp_rand();
            // Ensure parent wpbs-temp directory exists.
            if ( !$fs->exists( $temp_base ) && !$fs->mkdir( $temp_base ) ) {
                return array(
                    'success' => false,
                    'message' => __( 'Failed to create temporary directory for extraction.', 'wpbits-block-studio' ),
                );
            }
            if ( !$fs->mkdir( $temp_path ) ) {
                return array(
                    'success' => false,
                    'message' => __( 'Failed to create temporary directory for extraction.', 'wpbits-block-studio' ),
                );
            }
            $zip = new \ZipArchive();
            if ( $zip->open( $zip_file_path ) !== true ) {
                return array(
                    'success' => false,
                    'message' => __( 'Failed to extract the ZIP file.', 'wpbits-block-studio' ),
                );
            }
            $zip->extractTo( $temp_path );
            $zip->close();
            // 3. Locate block.json — handle both root-level and single subdirectory.
            $block_json_path = null;
            $block_dir = null;
            if ( $fs->exists( trailingslashit( $temp_path ) . 'block.json' ) ) {
                // block.json at root level.
                $block_json_path = trailingslashit( $temp_path ) . 'block.json';
                $block_dir = $temp_path;
            } else {
                // Check for block.json inside a single subdirectory.
                $entries = scandir( $temp_path );
                $subdirs = array();
                foreach ( $entries as $entry ) {
                    if ( '.' === $entry || '..' === $entry ) {
                        continue;
                    }
                    if ( is_dir( trailingslashit( $temp_path ) . $entry ) ) {
                        $subdirs[] = $entry;
                    }
                }
                if ( count( $subdirs ) === 1 ) {
                    $subdir_path = trailingslashit( $temp_path ) . $subdirs[0];
                    if ( $fs->exists( trailingslashit( $subdir_path ) . 'block.json' ) ) {
                        $block_json_path = trailingslashit( $subdir_path ) . 'block.json';
                        $block_dir = $subdir_path;
                    }
                }
            }
            if ( !$block_json_path ) {
                return array(
                    'success' => false,
                    'message' => __( 'The ZIP does not contain a valid block export. A block.json file is required.', 'wpbits-block-studio' ),
                );
            }
            // 4. Read and validate block.json.
            $block_json_content = $fs->read_file( $block_json_path );
            if ( false === $block_json_content ) {
                return array(
                    'success' => false,
                    'message' => __( 'The block.json file could not be read.', 'wpbits-block-studio' ),
                );
            }
            $block_data = json_decode( $block_json_content, true );
            if ( json_last_error() !== JSON_ERROR_NONE ) {
                return array(
                    'success' => false,
                    'message' => __( 'The block.json file contains invalid JSON.', 'wpbits-block-studio' ),
                );
            }
            if ( empty( $block_data['name'] ) ) {
                return array(
                    'success' => false,
                    'message' => __( "The block.json file is missing the required 'name' field.", 'wpbits-block-studio' ),
                );
            }
            // 5. Convert block.json to internal schema format.
            $schema = $this->convert_block_json_to_schema( $block_data, $block_dir );
            // 6. Read template files from the extracted directory.
            $block_dir_trail = trailingslashit( $block_dir );
            // 7. Check slug uniqueness across all existing blocks.
            $slug = $schema['block']['slug'];
            $schemas = $this->get_all_block_schemas();
            foreach ( $schemas as $existing_schema ) {
                if ( isset( $existing_schema['block']['slug'] ) && $existing_schema['block']['slug'] === $slug ) {
                    return array(
                        'success' => false,
                        'message' => sprintf( 
                            /* translators: %s: block slug */
                            __( "A block with the slug '%s' already exists. Please rename the block before importing.", 'wpbits-block-studio' ),
                            $slug
                         ),
                    );
                }
            }
            // 8. Assign a new unique block ID.
            $namespace = $schema['block']['namespace'];
            $schema['id'] = $this->generate_block_id( $namespace, $slug );
            // 9. Save the schema to the database.
            $save_result = $this->save_block_schema( $schema );
            if ( !$save_result['success'] ) {
                return array(
                    'success' => false,
                    'message' => __( 'Failed to save the imported block to the database.', 'wpbits-block-studio' ),
                );
            }
            // 10. Generate block files via Block_Generator.
            $generator = Block_Generator::instance();
            $output_path = wpbs_get_output_directory();
            $gen_result = $generator->generate_block( $save_result['data'], $output_path );
            if ( !$gen_result['success'] ) {
                return array(
                    'success' => false,
                    'message' => sprintf( 
                        /* translators: %s: error details */
                        __( 'Block imported to database but file generation failed: %s', 'wpbits-block-studio' ),
                        $gen_result['message']
                     ),
                );
            }
            $block_title = $schema['block']['title'] ?? $slug;
            return array(
                'success' => true,
                'message' => sprintf( 
                    /* translators: %s: block title */
                    __( 'Block "%s" imported successfully.', 'wpbits-block-studio' ),
                    $block_title
                 ),
                'data'    => array(
                    'block_id'    => $schema['id'],
                    'block_name'  => $namespace . '/' . $slug,
                    'block_title' => $block_title,
                ),
            );
        } finally {
            // Always clean up temp directory.
            if ( $temp_path && $fs->exists( $temp_path ) ) {
                $this->delete_directory( $temp_path );
            }
            // Always clean up uploaded ZIP file.
            if ( $fs->exists( $zip_file_path ) ) {
                $fs->delete( $zip_file_path );
            }
        }
    }

    /**
     * Replace the 'wpbits-block-studio' text domain with a custom text domain
     * in all PHP and JS files within a directory (recursively).
     *
     * @param string              $directory   Path to the directory.
     * @param string              $text_domain The new text domain to use.
     * @param Filesystem_Helper   $fs          Filesystem helper instance.
     */
    private function replace_text_domain_in_directory( $directory, $text_domain, $fs ) {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ( $iterator as $file ) {
            if ( !$file->isFile() ) {
                continue;
            }
            $ext = strtolower( $file->getExtension() );
            if ( !in_array( $ext, array('php', 'js'), true ) ) {
                continue;
            }
            $file_path = $file->getPathname();
            $content = $fs->read_file( $file_path );
            if ( false === $content || strpos( $content, "'wpbits-block-studio'" ) === false ) {
                continue;
            }
            $content = str_replace( "'wpbits-block-studio'", "'{$text_domain}'", $content );
            $fs->write_file( $file_path, $content );
        }
    }

    /**
     * Get block checksums.
     *
     * @param string $id Block ID.
     * @return array Checksums for all files.
     */
    public function get_block_checksums( $id ) {
        $schema = $this->get_block_schema( $id );
        if ( !$schema ) {
            return array();
        }
        return ( isset( $schema['checksums'] ) ? $schema['checksums'] : array() );
    }

    /**
     * Update block checksums.
     *
     * @param string $id Block ID.
     * @param array  $checksums Checksums array.
     * @return bool Success status.
     */
    public function update_block_checksums( $id, $checksums ) {
        $schemas = $this->get_all_block_schemas();
        if ( !isset( $schemas[$id] ) ) {
            return false;
        }
        $schemas[$id]['checksums'] = $checksums;
        $schemas[$id]['updated_at'] = current_time( 'mysql' );
        // Update sync metadata.
        if ( !isset( $schemas[$id]['sync_metadata'] ) ) {
            $schemas[$id]['sync_metadata'] = array();
        }
        $schemas[$id]['sync_metadata']['last_checked'] = current_time( 'mysql' );
        return update_option( $this->option_name, $schemas );
    }

    /**
     * Get block file paths.
     *
     * @param string $id Block ID.
     * @return array File paths keyed by filename.
     */
    public function get_block_file_paths( $id ) {
        $schema = $this->get_block_schema( $id );
        if ( !$schema ) {
            return array();
        }
        // Use global output directory (ignore per-block output path).
        $output_path = wpbs_get_output_directory();
        $block_slug = $schema['block']['slug'];
        $block_dir = trailingslashit( $output_path ) . $block_slug;
        $block_dir_trail = trailingslashit( $block_dir );
        $is_dynamic = !empty( $schema['block']['isDynamic'] );
        $is_custom_render = false;
        $include_readme = !empty( $schema['output']['includeReadme'] );
        $has_icon_svg = false;
        $has_template = !empty( $schema['template'] );
        $uses_file_render = apply_filters( 'wpbs_uses_file_render_mode', false, $schema );
        // Return all files that SHOULD exist based on the schema, regardless of whether they currently exist.
        // This allows the sync system to detect missing files properly.
        $file_paths = array();
        // Core block files (always tracked).
        $file_paths['block.json'] = $block_dir_trail . 'block.json';
        $file_paths['index.js'] = $block_dir_trail . 'index.js';
        $file_paths['style.css'] = $block_dir_trail . 'style.css';
        $file_paths['editor.css'] = $block_dir_trail . 'editor.css';
        $file_paths['frontend.js'] = $block_dir_trail . 'frontend.js';
        $file_paths['.wpbs-lock'] = $block_dir_trail . '.wpbs-lock';
        // Template files - based on templateMode and is_dynamic.
        // For auto-sync blocks, always track template.twig if it exists on disk,
        // even if schema['template'] is empty (handles blocks created before auto-sync was enabled).
        $twig_file_path = $block_dir_trail . 'template.twig';
        $twig_exists_on_disk = file_exists( $twig_file_path );
        if ( !$is_custom_render && ($has_template || $twig_exists_on_disk) ) {
            // Always track template.twig as it's the modern unified format.
            $file_paths['template.twig'] = $twig_file_path;
        }
        // Track render.php only when the generator actually creates or preserves it.
        if ( $uses_file_render && ($is_custom_render || $is_dynamic || $has_template) ) {
            $file_paths['render.php'] = $block_dir_trail . 'render.php';
        }
        // Track icon.svg if it should exist based on schema.
        if ( $has_icon_svg ) {
            $file_paths['icon.svg'] = $block_dir_trail . 'icon.svg';
        }
        // Track README.md if it should be included.
        if ( $include_readme ) {
            $file_paths['README.md'] = $block_dir_trail . 'README.md';
        }
        return $file_paths;
    }

    /**
     * Generate a unique block ID.
     *
     * @param string $block_namespace Block namespace.
     * @param string $slug Block slug.
     * @return string Generated ID.
     */
    private function generate_block_id( $block_namespace, $slug ) {
        return \sanitize_key( $block_namespace . '_' . $slug . '_' . time() );
    }

    /**
     * Convert block.json format to our schema format.
     *
     * @param array  $block_data Block.json data.
     * @param string $path Block directory path.
     * @return array Schema in our format.
     */
    protected function convert_block_json_to_schema( $block_data, $path ) {
        // Parse namespace and slug from name.
        $name_parts = explode( '/', $block_data['name'] ?? '' );
        $namespace = $name_parts[0] ?? 'custom';
        $slug = $name_parts[1] ?? 'block';
        // Determine isDynamic: prefer wpbs config, fallback to wpbs config, fallback to render.php file check.
        $fs = Filesystem_Helper::instance();
        $wpbs_config = $block_data['wpbs'] ?? $block_data['wpbs'] ?? array();
        if ( isset( $wpbs_config['isDynamic'] ) ) {
            $is_dynamic = (bool) $wpbs_config['isDynamic'];
        } else {
            $is_dynamic = $fs->exists( trailingslashit( $path ) . 'render.php' );
        }
        // Flatten attributes: merge wpbs namespace into attribute root level.
        $attributes = $this->flatten_block_json_attributes( $block_data['attributes'] ?? array() );
        $schema = array(
            'block'      => array(
                'namespace'   => $namespace,
                'slug'        => $slug,
                'title'       => $block_data['title'] ?? '',
                'description' => $block_data['description'] ?? '',
                'category'    => $block_data['category'] ?? 'widgets',
                'icon'        => $block_data['icon'] ?? 'block-default',
                'keywords'    => $block_data['keywords'] ?? array(),
                'isDynamic'   => $is_dynamic,
                'supports'    => $block_data['supports'] ?? array(),
                'example'     => $block_data['example'] ?? array(),
            ),
            'attributes' => $attributes,
            'autoSync'   => (bool) ($wpbs_config['autoSync'] ?? false),
            'style'      => array(),
            'output'     => array(
                'path'          => '',
                'overwrite'     => false,
                'includeReadme' => true,
            ),
        );
        // Add locationRules from wpbs namespace if present.
        if ( !empty( $wpbs_config['locationRules'] ) ) {
            $schema['locationRules'] = $wpbs_config['locationRules'];
        }
        return $schema;
    }

    /**
     * Flatten block.json attributes by merging wpbs namespace into attribute root.
     *
     * Converts block.json format (with nested wpbs objects) to internal schema format
     * (where wpbs fields like label, control, order are at the attribute root level).
     * Supports both 'wpbs' (new) and 'wpbs' (legacy) namespace keys for backwards compatibility.
     *
     * @param array $attributes Attributes in block.json format.
     * @return array Attributes in internal schema format.
     */
    private function flatten_block_json_attributes( $attributes ) {
        $flattened = array();
        if ( !is_array( $attributes ) ) {
            return $flattened;
        }
        foreach ( $attributes as $key => $attr ) {
            // Start with base attribute (type, default).
            $flattened[$key] = array(
                'type'    => $attr['type'] ?? 'string',
                'default' => $attr['default'] ?? '',
            );
            // Merge any non-standard root-level properties (exclude known keys).
            $exclude_keys = array(
                'type',
                'default',
                'wpbs',
                'wpbs'
            );
            foreach ( $attr as $attr_key => $attr_val ) {
                if ( !in_array( $attr_key, $exclude_keys, true ) ) {
                    $flattened[$key][$attr_key] = $attr_val;
                }
            }
            // Merge wpbs namespace contents into attribute root (prefer 'wpbs', fallback to 'wpbs').
            $attr_config = $attr['wpbs'] ?? $attr['wpbs'] ?? null;
            if ( isset( $attr_config ) && is_array( $attr_config ) ) {
                $flattened[$key] = array_merge( $flattened[$key], $attr_config );
            }
            // Handle nested array attributes recursively.
            if ( isset( $flattened[$key]['attributes'] ) && is_array( $flattened[$key]['attributes'] ) ) {
                $flattened[$key]['attributes'] = $this->flatten_block_json_attributes( $flattened[$key]['attributes'] );
            }
        }
        return $flattened;
    }

    /**
     * Get temporary export path.
     *
     * @param string $id Block ID.
     * @return string Temporary path.
     */
    private function get_temp_export_path( $id ) {
        $upload_dir = wp_upload_dir();
        return trailingslashit( $upload_dir['basedir'] ) . 'wpbits-block-studio/wpbs-temp/' . $id;
    }

    /**
     * Create a ZIP file from directory.
     *
     * @param string $source_dir Source directory.
     * @param string $block_slug Block slug for ZIP filename.
     * @return string|false ZIP file path or false on failure.
     */
    private function create_zip_from_directory( $source_dir, $block_slug ) {
        if ( !class_exists( 'ZipArchive' ) ) {
            return false;
        }
        $upload_dir = wp_upload_dir();
        $zip_dir = trailingslashit( $upload_dir['basedir'] ) . 'wpbits-block-studio/wpbs-exports';
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $zip_dir ) ) {
            $fs->mkdir( $zip_dir );
        }
        $zip_file = trailingslashit( $zip_dir ) . sanitize_file_name( $block_slug ) . '.zip';
        $zip = new \ZipArchive();
        if ( $zip->open( $zip_file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) !== true ) {
            return false;
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source_dir), \RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ( $files as $file ) {
            if ( !$file->isDir() ) {
                // Exclude .wpbs-lock files so imported blocks are treated as new.
                if ( basename( $file->getRealPath() ) === '.wpbs-lock' ) {
                    continue;
                }
                $file_path = $file->getRealPath();
                $relative_path = substr( $file_path, strlen( $source_dir ) + 1 );
                $zip->addFile( $file_path, $relative_path );
            }
        }
        $zip->close();
        return $zip_file;
    }

    /**
     * Get ZIP file URL.
     *
     * @param string $zip_path ZIP file path.
     * @return string ZIP file URL.
     */
    private function get_zip_url( $zip_path ) {
        $upload_dir = wp_upload_dir();
        return str_replace( $upload_dir['basedir'], $upload_dir['baseurl'], $zip_path );
    }

    /**
     * Delete a directory recursively.
     *
     * @param string $dir Directory path.
     * @return bool Success status.
     */
    private function delete_directory( $dir ) {
        $fs = Filesystem_Helper::instance();
        return $fs->delete_directory( $dir );
    }

}
