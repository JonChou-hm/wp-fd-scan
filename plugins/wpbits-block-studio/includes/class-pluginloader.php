<?php

/**
 * Plugin Loader Class
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Handles plugin initialization and dependencies
 */
class PluginLoader {
    use Traits\Singleton;
    /**
     * Constructor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Load required files
     */
    private function load_dependencies() {
        // Load helper functions.
        require_once WPBS_INCLUDES_DIR . 'helpers/helper-paths.php';
        require_once WPBS_INCLUDES_DIR . 'helpers/helper-validation.php';
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action( 'init', array($this, 'register_post_types') );
        add_action( 'init', array($this, 'register_taxonomies') );
        add_action( 'init', array($this, 'register_generated_blocks'), 20 );
        add_action( 'init', array($this, 'check_timber_availability') );
        add_action( 'admin_notices', array($this, 'timber_missing_notice') );
        add_filter(
            'plugins_url',
            array($this, 'filter_generated_block_asset_url'),
            10,
            3
        );
        add_filter(
            'allowed_block_types_all',
            array($this, 'filter_allowed_block_types'),
            10,
            2
        );
    }

    /**
     * Resolve generated block file assets when WordPress registers block.json metadata.
     *
     * WordPress maps block asset paths through get_block_asset_url(). For files
     * outside core/theme directories, that function falls back to plugins_url().
     * Generated blocks live in the configured output directory, which defaults to
     * uploads, so remap only those generated asset paths to their public output URL.
     *
     * @param string $url    Generated plugin URL.
     * @param string $path   Path relative to the plugins URL.
     * @param string $plugin Plugin file path passed to plugins_url().
     * @return string Resolved URL.
     */
    public function filter_generated_block_asset_url( $url, $path, $plugin ) {
        if ( empty( $plugin ) ) {
            return $url;
        }
        $output_dir = wp_normalize_path( wpbs_get_output_directory() );
        $output_url = wpbs_get_output_directory_url();
        if ( empty( $output_dir ) || empty( $output_url ) ) {
            return $url;
        }
        $asset_path = wp_normalize_path( $plugin );
        $output_dir = trailingslashit( $output_dir );
        if ( 0 !== strpos( $asset_path, $output_dir ) ) {
            return $url;
        }
        $relative_path = ltrim( str_replace( $output_dir, '', $asset_path ), '/' );
        if ( '' === $relative_path ) {
            return $url;
        }
        return trailingslashit( $output_url ) . $relative_path;
    }

    /**
     * Check Timber library availability
     */
    public function check_timber_availability() {
        $timber_integration = Timber_Integration::instance();
        if ( $timber_integration->is_timber_available() ) {
            // Initialize Timber if available.
            $timber_integration->initialize();
        }
    }

    /**
     * Display admin notice if Timber is missing
     */
    public function timber_missing_notice() {
        // Only show to users who can install plugins.
        if ( !current_user_can( 'install_plugins' ) ) {
            return;
        }
        $timber_integration = Timber_Integration::instance();
        if ( $timber_integration->is_timber_available() ) {
            return;
        }
        ?>
		<div class="notice notice-warning is-dismissible">
			<p>
				<strong><?php 
        esc_html_e( 'WPBitsBlockStudio:', 'wpbits-block-studio' );
        ?></strong>
				<?php 
        /* translators: "Timber" is a WordPress library name, "Twig" is a template engine name — both should not be translated */
        ?>
				<?php 
        esc_html_e( 'Timber library is required for Twig template support.', 'wpbits-block-studio' );
        ?>
			</p>
			<p>
				<?php 
        /* translators: "Composer" is a PHP dependency manager and should not be translated */
        ?>
				<?php 
        esc_html_e( 'Install via Composer:', 'wpbits-block-studio' );
        ?>
				<code>composer require timber/timber</code>
			</p>
			<p>
				<?php 
        printf( 
            /* translators: %1$s: URL to Timber plugin on WordPress.org */
            esc_html__( 'Or download from: %1$s', 'wpbits-block-studio' ),
            '<a href="https://wordpress.org/plugins/timber-library/" target="_blank" rel="noopener noreferrer">WordPress.org</a>'
         );
        ?>
			</p>
		</div>
		<?php 
    }

    /**
     * Register custom post types
     */
    public function register_post_types() {
        // Register block schema post type.
        register_post_type( 'wpbs_block_schema', array(
            'label'           => _x( 'Block Schemas', 'post type label', 'wpbits-block-studio' ),
            'public'          => false,
            'show_ui'         => false,
            'show_in_rest'    => true,
            'supports'        => array('title', 'editor', 'custom-fields'),
            'capability_type' => 'post',
            'capabilities'    => array(
                'create_posts' => 'manage_options',
            ),
            'map_meta_cap'    => true,
        ) );
    }

    /**
     * Register taxonomies
     */
    public function register_taxonomies() {
        // Register block categories taxonomy.
        register_taxonomy( 'wpbs_block_category', 'wpbs_block_schema', array(
            'label'        => _x( 'Block Categories', 'taxonomy label', 'wpbits-block-studio' ),
            'public'       => false,
            'show_ui'      => false,
            'show_in_rest' => true,
            'hierarchical' => true,
        ) );
    }

    /**
     * Register all generated blocks from schemas
     */
    public function register_generated_blocks() {
        $block_schemas = get_option( 'wpbs_block_schemas', array() );
        if ( empty( $block_schemas ) ) {
            return;
        }
        foreach ( $block_schemas as $schema ) {
            if ( empty( $schema['block']['namespace'] ) || empty( $schema['block']['slug'] ) ) {
                continue;
            }
            $block_slug = $schema['block']['slug'];
            // Auto-generate block files only if they don't exist or schema is newer.
            $block_dir = trailingslashit( wpbs_get_output_directory() ) . $block_slug;
            $block_js_path = $block_dir . '/index.js';
            // Auto-sync blocks use generated files as the source of truth on page load.
            // Do not use updated_at here: sync metadata/checksum writes can update the
            // schema without representing a user edit, which would overwrite manual files.
            $is_auto_sync = (bool) apply_filters(
                'wpbs_auto_sync_enabled_for_block',
                true,
                $schema,
                $schema['id'] ?? ''
            );
            // Only generate if files don't exist or, for non-auto-sync blocks, schema
            // was updated more recently than the generated file.
            $should_generate = !file_exists( $block_js_path );
            $block_json_path = $block_dir . '/block.json';
            if ( !$should_generate && $this->block_metadata_needs_asset_upgrade( $block_json_path ) ) {
                $should_generate = true;
            }
            if ( !$is_auto_sync && !$should_generate && file_exists( $block_js_path ) && !empty( $schema['updated_at'] ) ) {
                $file_time = filemtime( $block_js_path );
                // Convert schema updated_at to UTC timestamp to match filemtime().
                $schema_time = get_gmt_from_date( $schema['updated_at'], 'U' );
                $should_generate = $schema_time > $file_time;
            }
            if ( $should_generate && $is_auto_sync && !empty( $schema['id'] ) && class_exists( Sync_Manager::class ) ) {
                $sync_status = Sync_Manager::instance()->check_block_sync_status( $schema['id'], false );
                if ( (!empty( $sync_status['changed_files'] ) || !empty( $sync_status['block_json_edited'] )) && empty( $sync_status['missing_files'] ) ) {
                    $should_generate = false;
                }
            }
            if ( $should_generate ) {
                $this->auto_generate_block( $schema );
            }
            // Check if generation was successful.
            if ( !file_exists( $block_js_path ) ) {
                continue;
            }
            // Register the block type.
            $block_args = array();
            // Add render callback if block has a template (works for both static preview and dynamic blocks).
            $has_template = !empty( $schema['template'] ) || file_exists( $block_dir . '/template.twig' );
            if ( $has_template || !empty( $schema['block']['isDynamic'] ) ) {
                $block_args['render_callback'] = function ( $attributes, $content, $block ) use($schema, $block_dir, $block_slug) {
                    $render_engine = Twig_Render_Engine::instance();
                    $is_dynamic = !empty( $schema['block']['isDynamic'] );
                    $template = '';
                    $template = $block_slug . '/template.twig';
                    return wp_kses_post( $render_engine->render_block(
                        $template,
                        $attributes,
                        $content,
                        $block,
                        $is_dynamic
                    ) );
                };
            }
            $registered_block = register_block_type( $block_dir, $block_args );
            if ( $registered_block ) {
                $this->set_generated_block_script_translations( $registered_block );
            }
        }
    }

    /**
     * Load script translations for generated block scripts registered from block.json.
     *
     * @param \WP_Block_Type $block_type Registered block type.
     */
    private function set_generated_block_script_translations( $block_type ) {
        $handles = array();
        foreach ( array('editor_script_handles', 'script_handles', 'view_script_handles') as $property ) {
            if ( !empty( $block_type->{$property} ) && is_array( $block_type->{$property} ) ) {
                $handles = array_merge( $handles, $block_type->{$property} );
            }
        }
        foreach ( array('editor_script', 'script', 'view_script') as $property ) {
            if ( !empty( $block_type->{$property} ) && is_string( $block_type->{$property} ) ) {
                $handles[] = $block_type->{$property};
            }
        }
        foreach ( array_unique( array_filter( $handles ) ) as $handle ) {
            wp_set_script_translations( $handle, 'wpbits-block-studio', WPBS_PLUGIN_DIR . 'languages' );
        }
    }

    /**
     * Check if an existing generated block.json still uses the old asset shape.
     *
     * @param string $block_json_path Path to block.json.
     * @return bool True when the generated metadata should be regenerated.
     */
    private function block_metadata_needs_asset_upgrade( $block_json_path ) {
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $block_json_path ) ) {
            return true;
        }
        $content = $fs->read_file( $block_json_path );
        if ( false === $content ) {
            return false;
        }
        $metadata = json_decode( (string) $content, true );
        if ( !is_array( $metadata ) ) {
            return false;
        }
        return empty( $metadata['viewStyle'] ) || empty( $metadata['viewScript'] ) || !empty( $metadata['style'] );
    }

    /**
     * Auto-generate block files if they don't exist or need updating.
     *
     * @param array $schema Block schema.
     */
    private function auto_generate_block( $schema ) {
        $generator = Block_Generator::instance();
        $output_path = wpbs_get_output_directory();
        // Force overwrite to enable regeneration when schema changes.
        $schema['output']['overwrite'] = true;
        $generator->generate_block( $schema, $output_path );
    }

    /**
     * Filter allowed block types based on location rules
     *
     * @param bool|array               $allowed_block_types Array of block type slugs, or boolean to enable/disable all.
     * @param \WP_Block_Editor_Context $block_editor_context The current block editor context.
     * @return bool|array Filtered allowed block types.
     */
    public function filter_allowed_block_types( $allowed_block_types, $block_editor_context ) {
        // Get current post type.
        $post_type = null;
        if ( !empty( $block_editor_context->post ) ) {
            $post_type = get_post_type( $block_editor_context->post );
        }
        // If no post type, don't filter.
        if ( !$post_type ) {
            return $allowed_block_types;
        }
        // Get all block schemas.
        $block_schemas = get_option( 'wpbs_block_schemas', array() );
        if ( empty( $block_schemas ) ) {
            return $allowed_block_types;
        }
        // If $allowed_block_types is true, get all registered blocks.
        if ( true === $allowed_block_types ) {
            $allowed_block_types = array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() );
        }
        // If it's still not an array, return as is.
        if ( !is_array( $allowed_block_types ) ) {
            return $allowed_block_types;
        }
        // Filter blocks based on location rules.
        foreach ( $block_schemas as $schema ) {
            // Skip if location rules are not enabled.
            if ( empty( $schema['locationRules']['enabled'] ) ) {
                continue;
            }
            $location_rules = $schema['locationRules'];
            $block_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];
            // Check if block should be excluded from this post type.
            if ( !empty( $location_rules['excludePostTypes'] ) && is_array( $location_rules['excludePostTypes'] ) ) {
                if ( in_array( $post_type, $location_rules['excludePostTypes'], true ) ) {
                    // Remove block from allowed list.
                    $allowed_block_types = array_diff( $allowed_block_types, array($block_name) );
                    continue;
                }
            }
            // Check if block should be shown only on specific post types.
            if ( !empty( $location_rules['postTypes'] ) && is_array( $location_rules['postTypes'] ) ) {
                if ( !in_array( $post_type, $location_rules['postTypes'], true ) ) {
                    // Remove block from allowed list.
                    $allowed_block_types = array_diff( $allowed_block_types, array($block_name) );
                }
            }
        }
        return array_values( $allowed_block_types );
    }

    /**
     * Build attribute schema for block registration.
     *
     * Handles complex array types by building
     * the complete JSON schema including the items property.
     *
     * @param array $attr Attribute configuration.
     * @return array Attribute schema for WordPress block registration.
     */
    private function build_attribute_schema( $attr ) {
        $type = $attr['type'] ?? 'string';
        $default = $attr['default'] ?? '';
        // Determine control type from wpbs namespace or top-level.
        $control_type = $attr['wpbs']['control'] ?? $attr['control'] ?? '';
        // Fix for object types with array defaults (e.g., image controls).
        // WordPress REST API validation requires object types to have object or null defaults.
        if ( 'object' === $type && is_array( $default ) && empty( $default ) ) {
            $default = null;
        }
        $schema = array(
            'type'    => $type,
            'default' => $default,
        );
        // Preserve 'wpbs' metadata in the registered attribute so that the Twig render
        // engine's WP_Block_Type_Registry fallback path can read control-type and
        // format settings (e.g., datetimeFormat) for automatic date formatting.
        // Without this, the server-side editor preview shows raw ISO date strings.
        if ( !empty( $attr['wpbs'] ) && is_array( $attr['wpbs'] ) ) {
            $schema['wpbs'] = $attr['wpbs'];
        } elseif ( !empty( $attr['control'] ) ) {
            // DB-stored schemas keep control/format at the top level of $attr (not nested
            // under 'wpbs'). Build a wpbs sub-object from the relevant keys so the registry
            // path behaves identically to the Schema_Cache_Manager path.
            $wpbs_keys = array(
                'control',
                'label',
                'dateFormat',
                'datetimeFormat',
                'timeFormat',
                'required'
            );
            $wpbs = array();
            foreach ( $wpbs_keys as $key ) {
                if ( isset( $attr[$key] ) ) {
                    $wpbs[$key] = $attr[$key];
                }
            }
            if ( !empty( $wpbs ) ) {
                $schema['wpbs'] = $wpbs;
            }
        }
        // For array types, build the items schema.
        if ( 'array' === $type && !empty( $attr['attributes'] ) ) {
            // Build properties for each nested attribute.
            $properties = array();
            foreach ( $attr['attributes'] as $sub_key => $sub_attr ) {
                $sub_type = $sub_attr['type'] ?? 'string';
                $sub_default = $sub_attr['default'] ?? '';
                // Fix for nested object types with array defaults.
                if ( 'object' === $sub_type && is_array( $sub_default ) && empty( $sub_default ) ) {
                    $sub_default = null;
                }
                // For object types that can be null (like images), use oneOf to allow both null and object.
                // Also allow string to handle URL parameter edge cases where 'null' is sent as a string.
                if ( 'object' === $sub_type ) {
                    $properties[$sub_key] = array(
                        'oneOf' => array(array(
                            'type' => 'null',
                        ), array(
                            'type' => 'string',
                        ), array(
                            'type'                 => 'object',
                            'additionalProperties' => true,
                        )),
                    );
                } else {
                    $properties[$sub_key] = array(
                        'type' => $sub_type,
                    );
                }
                // Add default if it's not empty or if it's a boolean/number.
                // For null defaults (fixed object types), always include them.
                if ( null === $sub_default || '' !== $sub_default || 'boolean' === $sub_type || 'number' === $sub_type || 'integer' === $sub_type ) {
                    $properties[$sub_key]['default'] = $sub_default;
                }
            }
            // Define the items schema for the array.
            $schema['items'] = array(
                'type'       => 'object',
                'properties' => $properties,
            );
        }
        // For top-level object types, also allow additional properties.
        if ( 'object' === $type ) {
            $schema['additionalProperties'] = true;
        }
        return $schema;
    }

}
