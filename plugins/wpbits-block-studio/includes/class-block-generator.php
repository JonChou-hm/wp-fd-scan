<?php

/**
 * Block Generator Class
 *
 * Generates actual block files from schema using templates.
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
 * Block Generator class.
 */
class Block_Generator {
    use Traits\Singleton;
    /**
     * Template Manager instance.
     *
     * @var Template_Manager
     */
    private $template_manager;

    /**
     * Flag to track if we're parsing for edit or save function.
     *
     * @var bool
     */
    private $is_parsing_for_edit = false;

    /**
     * Current attributes being processed for template parsing.
     *
     * @var array
     */
    private $current_attributes = array();

    /**
     * Map of conditional attribute markers to their data.
     *
     * @var array
     */
    private $conditional_attrs_map = array();

    /**
     * Initialize the class.
     */
    protected function init() {
        $this->template_manager = Template_Manager::instance();
        // Clear local icons cache when blocks are deleted.
        add_action(
            'wpbs_schema_updated',
            array($this, 'clear_local_icons_cache'),
            10,
            2
        );
    }

    /**
     * Clear local icons cache.
     *
     * Called when a block schema is updated or deleted to ensure
     * the local icons list stays fresh.
     *
     * @param string $block_id Block ID.
     * @param array|null $schema Block schema (null if deleted).
     */
    public function clear_local_icons_cache( $block_id, $schema ) {
        delete_transient( 'wpbs_local_icons' );
    }

    /**
     * Parse default value from string to appropriate type.
     *
     * Handles JSON strings, JavaScript-style arrays/objects, and boolean strings.
     *
     * @param mixed $default_value The default value to parse.
     * @return mixed Parsed default value.
     */
    private function parse_default_value( $default_value ) {
        // Only process non-empty strings.
        if ( !is_string( $default_value ) || empty( $default_value ) ) {
            return $default_value;
        }
        // Try to decode if it looks like JSON or JavaScript array/object.
        if ( '[' === $default_value[0] || '{' === $default_value[0] ) {
            // First, try standard JSON decode.
            $decoded = json_decode( $default_value, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                return $decoded;
            }
            // If JSON decode fails, try converting JavaScript-style syntax to JSON.
            // Replace single quotes with double quotes for array/object values.
            $json_compatible = preg_replace( "/'/", '"', $default_value );
            $decoded = json_decode( $json_compatible, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                return $decoded;
            }
        }
        // Parse boolean strings.
        if ( 'true' === $default_value ) {
            return true;
        } elseif ( 'false' === $default_value ) {
            return false;
        }
        return $default_value;
    }

    /**
     * Get available blocks (WordPress core + custom blocks).
     *
     * @return array List of available blocks with metadata.
     */
    public function get_available_blocks() {
        $available_blocks = array();
        // Get ALL registered blocks from WordPress block registry (server-side).
        $registry = \WP_Block_Type_Registry::get_instance();
        $blocks = $registry->get_all_registered();
        foreach ( $blocks as $block_name => $block_type ) {
            // Skip widget-group and other non-insertable blocks.
            if ( strpos( $block_name, 'core/widget-group' ) === 0 ) {
                continue;
            }
            // Get title - if empty, try to get from schema or use name.
            $title = $block_type->title;
            if ( empty( $title ) ) {
                // Try to get from plugin's schema.
                $block_manager = Block_Manager::instance();
                $schemas = $block_manager->get_all_block_schemas();
                foreach ( $schemas as $schema ) {
                    $schema_name = ($schema['block']['namespace'] ?? '') . '/' . ($schema['block']['slug'] ?? '');
                    if ( $schema_name === $block_name ) {
                        $title = $schema['block']['title'] ?? $block_name;
                        break;
                    }
                }
                if ( empty( $title ) ) {
                    $title = $block_name;
                }
            }
            // Get category - if null/empty, try to get from schema or use 'widgets'.
            $category = $block_type->category;
            if ( empty( $category ) ) {
                // Try to get from plugin's schema.
                $block_manager = Block_Manager::instance();
                $schemas = $block_manager->get_all_block_schemas();
                foreach ( $schemas as $schema ) {
                    $schema_name = ($schema['block']['namespace'] ?? '') . '/' . ($schema['block']['slug'] ?? '');
                    if ( $schema_name === $block_name ) {
                        $category = $schema['block']['category'] ?? 'widgets';
                        break;
                    }
                }
                if ( empty( $category ) ) {
                    $category = 'widgets';
                }
            }
            // Include all registered blocks (core, third-party, and custom).
            $available_blocks[] = array(
                'name'        => $block_name,
                'title'       => $title,
                'icon'        => $this->normalize_block_icon( $block_type->icon ?? 'block-default' ),
                'category'    => $category,
                'description' => $block_type->description ?? '',
                'isCustom'    => strpos( $block_name, 'core/' ) !== 0,
            );
        }
        // Get custom blocks generated by the plugin.
        $block_manager = Block_Manager::instance();
        $custom_schemas = $block_manager->get_all_block_schemas();
        foreach ( $custom_schemas as $schema ) {
            if ( !empty( $schema['block']['namespace'] ) && !empty( $schema['block']['slug'] ) ) {
                $block_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];
                // Check if this block is already in the list (from registry).
                $exists = false;
                foreach ( $available_blocks as $existing_block ) {
                    if ( $existing_block['name'] === $block_name ) {
                        $exists = true;
                        break;
                    }
                }
                // Only add if not already in the list.
                if ( !$exists ) {
                    $available_blocks[] = array(
                        'name'        => $block_name,
                        'title'       => $schema['block']['title'] ?? $block_name,
                        'icon'        => $schema['block']['icon'] ?? 'block-default',
                        'category'    => $schema['block']['category'] ?? 'widgets',
                        'description' => $schema['block']['description'] ?? '',
                        'isCustom'    => true,
                    );
                }
            }
        }
        // Sort blocks by title.
        usort( $available_blocks, function ( $a, $b ) {
            return strcmp( $a['title'], $b['title'] );
        } );
        return $available_blocks;
    }

    /**
     * Scan generated-blocks directory for local icon files.
     *
     * Discovers icon.svg files in block directories and builds metadata
     * for each local icon including id, slug, block name, path, and url.
     *
     * @return array Array of LocalIcon objects with metadata.
     */
    private function scan_local_icons() {
        $local_icons = array();
        // Use the configured output directory instead of hardcoded path.
        $blocks_dir = wpbs_get_output_directory();
        // Check if directory exists.
        if ( !is_dir( $blocks_dir ) ) {
            return $local_icons;
        }
        // Get all subdirectories in generated-blocks/.
        $block_dirs = glob( trailingslashit( $blocks_dir ) . '*', GLOB_ONLYDIR );
        if ( false === $block_dirs ) {
            return $local_icons;
        }
        foreach ( $block_dirs as $block_dir ) {
            $icon_file = $block_dir . '/icon.svg';
            // Check if icon.svg exists in this block directory.
            if ( file_exists( $icon_file ) ) {
                $block_slug = basename( $block_dir );
                // Read block.json to get block title (fallback to directory name).
                $block_json_file = $block_dir . '/block.json';
                $block_name = $block_slug;
                if ( file_exists( $block_json_file ) ) {
                    $block_json_content = file_get_contents( $block_json_file );
                    if ( false !== $block_json_content ) {
                        $block_json = json_decode( $block_json_content, true );
                        if ( isset( $block_json['title'] ) ) {
                            $block_name = $block_json['title'];
                        }
                    }
                }
                // Build LocalIcon metadata with proper URL.
                $output_url = wpbs_get_output_directory_url();
                $local_icons[] = array(
                    'id'        => 'local-' . $block_slug,
                    'slug'      => $block_slug,
                    'blockName' => $block_name,
                    'path'      => $icon_file,
                    'url'       => trailingslashit( $output_url ) . $block_slug . '/icon.svg',
                );
            }
        }
        return $local_icons;
    }

    /**
     * Get local icons with caching.
     *
     * This method checks the WordPress transient cache for local icons.
     * If the cache exists, it returns the cached data. Otherwise, it scans
     * for local icons, stores the result in a transient with 1 hour expiration,
     * and returns the local icons array.
     *
     * @return array Array of local icon metadata.
     */
    public function get_local_icons() {
        // Check transient cache first.
        $cached_icons = get_transient( 'wpbs_local_icons' );
        if ( false !== $cached_icons ) {
            return $cached_icons;
        }
        // Cache miss - scan for local icons.
        $local_icons = $this->scan_local_icons();
        // Store result in transient with 1 hour expiration.
        set_transient( 'wpbs_local_icons', $local_icons, HOUR_IN_SECONDS );
        return $local_icons;
    }

    /**
     * Normalize block icon to a consistent format.
     *
     * @param mixed $icon Block icon (string, array, or object).
     * @return string Normalized icon name.
     */
    private function normalize_block_icon( $icon ) {
        // If icon is a string, return it.
        if ( is_string( $icon ) ) {
            return $icon;
        }
        // If icon is an array or object with 'src' property.
        if ( is_array( $icon ) && isset( $icon['src'] ) ) {
            return ( is_string( $icon['src'] ) ? $icon['src'] : 'block-default' );
        }
        if ( is_object( $icon ) && isset( $icon->src ) ) {
            return ( is_string( $icon->src ) ? $icon->src : 'block-default' );
        }
        // Default fallback.
        return 'block-default';
    }

    /**
     * Determine if a template is a Twig template or HTML template.
     *
     * @param string $template_content Template content.
     * @param array  $schema Block schema.
     * @return bool True if template is Twig, false if HTML.
     */
    private function is_twig_template( $template_content, $schema ) {
        $template_mode = 'twig';
        if ( 'twig' === $template_mode ) {
            return true;
        }
        if ( 'html' === $template_mode || 'php' === $template_mode ) {
            return false;
        }
        // Detect based on content when needed.
        // Look for Twig syntax patterns
        $twig_patterns = array(
            '/\\{\\{.*?\\}\\}/',
            // {{ variable }}
            '/\\{\\%.*?\\%\\}/',
            // {% if %}, {% for %}, etc.
            '/\\{\\#.*?\\#\\}/',
            // {# comment #}
            '/\\|[a-zA-Z_]+/',
        );
        foreach ( $twig_patterns as $pattern ) {
            if ( preg_match( $pattern, $template_content ) ) {
                return true;
            }
        }
        // Default to HTML if no Twig patterns found
        return false;
    }

    /**
     * Get template content with fallback logic.
     *
     * Checks for template content in the following order:
     * 1. Schema template property (primary source - handles UI saves and auto-sync imports)
     * 2. Twig template file on disk (fallback for blocks with empty schema template)
     * 4. Empty Twig template as default
     *
     * @param array  $schema    Block schema.
     * @param string $block_dir Block directory path.
     * @return array Template information with 'content', 'type', and 'source' keys.
     */
    public function get_template_content_with_fallback( $schema, $block_dir ) {
        $fs = Filesystem_Helper::instance();
        // 1. Schema template is always the primary source when available.
        // This handles: UI saves (fresh schema), generation, and normal rendering
        // after auto-sync has imported file changes into the database.
        if ( !empty( $schema['template'] ) ) {
            $content = $schema['template'];
            $content = JSON_Handler::instance()->sanitize_twig_template( $content );
            return array(
                'content' => $content,
                'type'    => 'twig',
                'source'  => 'schema',
            );
        }
        // 2. Check for template.twig file on disk (handles cases where schema template
        // is empty but file exists, e.g., blocks created before auto-sync was active).
        $twig_template_path = trailingslashit( $block_dir ) . 'template.twig';
        if ( $fs->exists( $twig_template_path ) ) {
            $file_content = $fs->read_file( $twig_template_path );
            if ( !empty( $file_content ) ) {
                $file_content = JSON_Handler::instance()->sanitize_twig_template( $file_content );
                return array(
                    'content' => $file_content,
                    'type'    => 'twig',
                    'source'  => 'file',
                );
            }
        }
        // 3. Check database for saved template (legacy fallback).
        $block_id = $schema['id'] ?? null;
        if ( $block_id ) {
            $saved_template = get_post_meta( $block_id, '_wpbs_template', true );
            if ( !empty( $saved_template ) ) {
                $saved_template = JSON_Handler::instance()->sanitize_twig_template( $saved_template );
                return array(
                    'content' => $saved_template,
                    'type'    => 'twig',
                    'source'  => 'database',
                );
            }
        }
        // 4. Return empty template as default.
        return array(
            'content' => '',
            'type'    => 'twig',
            'source'  => 'default',
        );
    }

    /**
     * Generate block files from schema.
     *
     * @param array  $schema Block schema.
     * @param string $output_path Output directory path.
     * @return array Response with success status.
     */
    public function generate_block( $schema, $output_path ) {
        // Validate schema.
        if ( empty( $schema['block']['namespace'] ) || empty( $schema['block']['slug'] ) ) {
            return array(
                'success' => false,
                'message' => __( 'Invalid schema: namespace and slug are required.', 'wpbits-block-studio' ),
            );
        }
        $namespace = $schema['block']['namespace'];
        $slug = $schema['block']['slug'];
        // Determine output path.
        if ( empty( $output_path ) ) {
            $output_path = $this->get_default_output_path( $namespace, $slug );
        }
        // Create block directory structure.
        $block_dir = trailingslashit( $output_path ) . $slug;
        if ( !$this->create_block_structure( $block_dir, $schema ) ) {
            return array(
                'success' => false,
                'message' => __( 'Failed to create block directory structure.', 'wpbits-block-studio' ),
            );
        }
        // Generate files.
        $files_generated = array();
        try {
            if ( empty( $files_generated ) ) {
                // Generate block.json from database schema.
                $files_generated['block.json'] = $this->generate_block_json( $schema, $block_dir );
                // Generate index.js (contains all block logic - no separate edit.js/save.js needed).
                $files_generated['index.js'] = $this->generate_index_js( $schema, $block_dir );
                // Generate index.asset.php with script dependencies (including wp-i18n).
                $files_generated['index.asset.php'] = $this->generate_asset_file( $schema, $block_dir );
                // Don't generate edit.js and save.js - everything is in index.js now.
                // $files_generated['edit.js'] = $this->generate_edit_js( $schema, $block_dir );.
                // if ( ! $schema['block']['isDynamic'] ) {.
                // $files_generated['save.js'] = $this->generate_save_js( $schema, $block_dir );.
                // }.
                $has_template = !empty( $schema['template'] ) || file_exists( trailingslashit( $block_dir ) . 'template.twig' );
                // Generate CSS files.
                $files_generated['style.css'] = $this->generate_style_scss( $schema, $block_dir );
                $files_generated['editor.css'] = $this->generate_editor_scss( $schema, $block_dir );
                $files_generated['frontend.js'] = $this->generate_frontend_js( $schema, $block_dir );
                // Generate README.md.
                if ( !empty( $schema['output']['includeReadme'] ) ) {
                    $files_generated['README.md'] = $this->generate_readme( $schema, $block_dir );
                }
                // Generate template files for both static and dynamic blocks.
                $is_dynamic = $schema['block']['isDynamic'] ?? false;
                // Get template content with fallback to database and file system
                $template_info = $this->get_template_content_with_fallback( $schema, $block_dir );
                $template_content = $template_info['content'];
                $template_type = $template_info['type'];
                if ( empty( $template_content ) ) {
                    // Use appropriate template generation based on block type
                    if ( $is_dynamic ) {
                        $template_content = $this->generate_dynamic_template_preview( $schema );
                    } else {
                        $template_content = $this->generate_default_twig_template( $schema );
                    }
                    $template_type = 'twig';
                }
                // Generate template.twig file if template content exists
                if ( !empty( $template_content ) ) {
                    // Temporarily set template content for file generation
                    $temp_schema = $schema;
                    $temp_schema['template'] = $template_content;
                    $files_generated['template.twig'] = $this->generate_template_file( $temp_schema, $block_dir, $is_dynamic );
                }
                // Generate .wpbs-lock file.
                $files_generated['.wpbs-lock'] = $this->generate_lock_file( $block_dir, $schema );
            }
        } catch ( \Exception $e ) {
            return array(
                'success' => false,
                'message' => sprintf( 
                    /* translators: %1$s: error message */
                    __( 'Error generating block files: %1$s', 'wpbits-block-studio' ),
                    $e->getMessage()
                 ),
            );
        }
        // Calculate checksums for all generated files.
        $checksums = $this->calculate_file_checksums( $block_dir, array_keys( $files_generated ) );
        // Store checksums in database via Block_Manager.
        $block_manager = Block_Manager::instance();
        $block_id = $schema['id'] ?? null;
        if ( $block_id ) {
            $block_manager->update_block_checksums( $block_id, $checksums );
        }
        // Build success message.
        $success_message = __( 'Block files generated successfully.', 'wpbits-block-studio' );
        // Clear local icons cache since block files may have changed.
        delete_transient( 'wpbs_local_icons' );
        return array(
            'success'   => true,
            'message'   => $success_message,
            'path'      => $block_dir,
            'files'     => $files_generated,
            'checksums' => $checksums,
        );
    }

    /**
     * Format attributes for block.json including nested wpbs configuration.
     *
     * @param array $attributes Attributes from database schema.
     * @return array Formatted attributes for block.json.
     */
    private function format_attributes_for_json( $attributes ) {
        $formatted = array();
        if ( !is_array( $attributes ) ) {
            return $formatted;
        }
        foreach ( $attributes as $key => $attr ) {
            $attr_type = $attr['type'] ?? 'string';
            $control_type = $attr['control'] ?? 'text';
            // Determine appropriate default based on type.
            $default_value = $attr['default'] ?? null;
            $default_value = $this->parse_default_value( $default_value );
            // CRITICAL FIX: Normalize checkbox and multi-select default values
            // If the control is checkbox or multi-select and default is boolean true, convert to empty array
            if ( in_array( $control_type, array('checkbox', 'multi-select'), true ) ) {
                if ( is_bool( $default_value ) || $default_value === true || $default_value === 'true' ) {
                    $default_value = array();
                } elseif ( !is_array( $default_value ) ) {
                    // If it's not an array and not a boolean, try to parse it as JSON
                    if ( is_string( $default_value ) && !empty( $default_value ) ) {
                        $parsed = json_decode( $default_value, true );
                        if ( json_last_error() === JSON_ERROR_NONE && is_array( $parsed ) ) {
                            $default_value = $parsed;
                        } else {
                            $default_value = array();
                        }
                    } else {
                        $default_value = array();
                    }
                }
            }
            // Coerce null or empty string to appropriate type default.
            if ( null === $default_value || '' === $default_value && in_array( $attr_type, array(
                'array',
                'object',
                'number',
                'boolean'
            ), true ) ) {
                switch ( $attr_type ) {
                    case 'number':
                        $default_value = 0;
                        break;
                    case 'boolean':
                        $default_value = false;
                        break;
                    case 'array':
                        $default_value = array();
                        break;
                    case 'object':
                        $default_value = new \stdClass();
                        break;
                    default:
                        $default_value = '';
                        break;
                }
            }
            // Build the attribute definition.
            $formatted[$key] = array(
                'type'    => $attr_type,
                'default' => $default_value,
            );
            // Add wpbs namespace with all control-specific settings.
            $wpbs_config = array();
            // Basic fields.
            $basic_fields = array(
                'label',
                'control',
                'group',
                'order',
                'required',
                'help',
                'placeholder',
                'showWhen'
            );
            foreach ( $basic_fields as $field ) {
                if ( isset( $attr[$field] ) ) {
                    $wpbs_config[$field] = $attr[$field];
                }
            }
            // Control-specific options (control_type already defined above).
            // Options for select/radio/checkbox/combobox/multi-select.
            if ( in_array( $control_type, array(
                'select',
                'radio',
                'checkbox',
                'combobox',
                'multi-select'
            ), true ) ) {
                if ( isset( $attr['options'] ) ) {
                    $wpbs_config['options'] = $attr['options'];
                }
            }
            // Range control.
            if ( 'range' === $control_type ) {
                $range_fields = array(
                    'min',
                    'max',
                    'step',
                    'withInputField',
                    'allowReset',
                    'resetFallbackValue',
                    'marks'
                );
                foreach ( $range_fields as $field ) {
                    if ( isset( $attr[$field] ) ) {
                        $wpbs_config[$field] = $attr[$field];
                    }
                }
            }
            // Unit control.
            if ( 'unit' === $control_type && isset( $attr['units'] ) ) {
                $wpbs_config['units'] = $attr['units'];
            }
            // Image control.
            if ( 'image' === $control_type ) {
                $image_fields = array('returnFormat', 'allowedTypes');
                foreach ( $image_fields as $field ) {
                    if ( isset( $attr[$field] ) ) {
                        $wpbs_config[$field] = $attr[$field];
                    }
                }
            }
            // Date controls.
            if ( in_array( $control_type, array('date-picker', 'datetime-picker', 'time-picker'), true ) ) {
                if ( 'date-picker' === $control_type && isset( $attr['dateFormat'] ) ) {
                    $wpbs_config['dateFormat'] = $attr['dateFormat'];
                }
                if ( 'datetime-picker' === $control_type && isset( $attr['datetimeFormat'] ) ) {
                    $wpbs_config['datetimeFormat'] = $attr['datetimeFormat'];
                }
                if ( 'time-picker' === $control_type && isset( $attr['timeFormat'] ) ) {
                    $wpbs_config['timeFormat'] = $attr['timeFormat'];
                }
            }
            // Textarea control.
            if ( 'textarea' === $control_type && isset( $attr['editor'] ) ) {
                $wpbs_config['editor'] = $attr['editor'];
            }
            // Add wpbs namespace if not empty.
            if ( !empty( $wpbs_config ) ) {
                $formatted[$key]['wpbs'] = $wpbs_config;
            }
        }
        return $formatted;
    }

    /**
     * Generate block.json file.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    public function generate_block_json( $schema, $block_dir ) {
        // Read template file directly to avoid caching issues.
        // The Template_Manager caching doesn't work reliably in all environments.
        $template_path = WPBS_PLUGIN_DIR . 'templates/block-stubs/block.json.txt';
        clearstatcache( true, $template_path );
        $fs = Filesystem_Helper::instance();
        if ( $fs->exists( $template_path ) ) {
            $template = $fs->read_file( $template_path );
        } else {
            // Fallback to template manager if file doesn't exist.
            $template = $this->template_manager->get_template( 'block.json' );
        }
        /**
         * Filter the block.json template source before placeholder replacement.
         *
         * Pro uses this to add file-render metadata only when that output mode
         *
         * @param string $template  Raw block.json template source.
         * @param array  $schema    Block schema.
         * @param string $block_dir Block output directory.
         */
        $template = apply_filters(
            'wpbs_block_json_template_source',
            $template,
            $schema,
            $block_dir
        );
        $block = $schema['block'];
        $attrs = $schema['attributes'] ?? array();
        // Prepare attributes in block.json format with recursive wpbs formatting.
        $block_attributes = $this->format_attributes_for_json( $attrs );
        // Fix supports and example to be objects, not arrays (WordPress expects objects).
        $supports = $block['supports'] ?? array();
        $example = $block['example'] ?? array();
        // Ensure empty arrays become empty objects in JSON.
        if ( empty( $supports ) ) {
            $supports = new \stdClass();
        }
        if ( empty( $example ) ) {
            $example = new \stdClass();
        }
        // Build wpbs configuration object.
        $wpbs_config = array();
        // Always add isDynamic flag to preserve block type.
        $wpbs_config['isDynamic'] = (bool) ($block['isDynamic'] ?? false);
        // Add locationRules configuration if enabled.
        if ( !empty( $schema['locationRules']['enabled'] ) ) {
            $wpbs_config['locationRules'] = $schema['locationRules'];
        }
        // Add autoSync setting.
        $wpbs_config['autoSync'] = (bool) ($schema['autoSync'] ?? false);
        // Prepare replacements.
        $replacements = array(
            '{{BLOCK_NAMESPACE}}'   => $block['namespace'],
            '{{BLOCK_SLUG}}'        => $block['slug'],
            '{{BLOCK_TITLE}}'       => $block['title'],
            '{{BLOCK_CATEGORY}}'    => $block['category'] ?? 'widgets',
            '{{BLOCK_ICON}}'        => $block['icon'] ?? 'block-default',
            '{{BLOCK_DESCRIPTION}}' => $block['description'] ?? '',
            '{{BLOCK_KEYWORDS}}'    => wp_json_encode( $block['keywords'] ?? array() ),
            '{{BLOCK_ATTRIBUTES}}'  => wp_json_encode( $block_attributes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
            '{{BLOCK_SUPPORTS}}'    => wp_json_encode( $supports, JSON_PRETTY_PRINT ),
            '{{BLOCK_EXAMPLE}}'     => wp_json_encode( $example, JSON_PRETTY_PRINT ),
            '{{WPBS_CONFIG}}'       => ( !empty( $wpbs_config ) ? wp_json_encode( $wpbs_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) : '' ),
        );
        // Handle conditional sections.
        if ( $block['isDynamic'] ) {
            $template = str_replace( '{{#IF_DYNAMIC}}', '', $template );
            $template = str_replace( '{{/IF_DYNAMIC}}', '', $template );
        } else {
            $template = preg_replace( '/{{#IF_DYNAMIC}}.*?{{\\/IF_DYNAMIC}}/s', '', $template );
        }
        // Handle wpbs config conditional.
        if ( !empty( $wpbs_config ) ) {
            $template = str_replace( '{{#IF_WPBS_CONFIG}}', '', $template );
            $template = str_replace( '{{/IF_WPBS_CONFIG}}', '', $template );
        } else {
            $template = preg_replace( '/{{#IF_WPBS_CONFIG}}.*?{{\\/IF_WPBS_CONFIG}}/s', '', $template );
        }
        $content = $this->fill_template( $template, $replacements );
        return $this->write_file( $block_dir . '/block.json', $content );
    }

    /**
     * Generate index.asset.php file with script dependencies.
     *
     * Creates a WordPress-standard asset file that declares script dependencies
     * (including wp-i18n) for the generated block. This ensures proper dependency
     * loading when blocks are registered via register_block_type() with block.json.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    public function generate_asset_file( $schema, $block_dir ) {
        $dependencies = array(
            'wp-blocks',
            'wp-element',
            'wp-block-editor',
            'wp-components',
            'wp-i18n',
            'wp-data',
            'wp-url',
            'wp-api-fetch',
            'wp-polyfill'
        );
        // Add wp-server-side-render dependency for dynamic blocks.
        if ( !empty( $schema['block']['isDynamic'] ) ) {
            $dependencies[] = 'wp-server-side-render';
        }
        $version = ( defined( 'WPBS_VERSION' ) ? WPBS_VERSION : '1.0.0' );
        // Build PHP array literal for dependencies without var_export.
        if ( empty( $dependencies ) ) {
            $deps_literal = 'array()';
        } else {
            $deps_literal = "array(\n\t\t'" . implode( "',\n\t\t'", $dependencies ) . "',\n\t)";
        }
        $content = "<?php\n";
        $content .= "// This file is generated by WPBitsBlockStudio. Do not edit manually.\n";
        $content .= "return array(\n";
        $content .= "\t'dependencies' => " . $deps_literal . ",\n";
        $content .= "\t'version'      => '" . addslashes( $version ) . "',\n";
        $content .= ");\n";
        return $this->write_file( $block_dir . '/index.asset.php', $content );
    }

    /**
     * Generate index.js file (Plain JavaScript, no build required).
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    public function generate_index_js( $schema, $block_dir ) {
        $template = $this->template_manager->get_template( 'index.js' );
        $is_static = !$schema['block']['isDynamic'];
        $attributes = $schema['attributes'] ?? array();
        $nested_content_config = array();
        // Prepare attributes JSON.
        $block_attributes = array();
        foreach ( $attributes as $key => $attr ) {
            // Determine attribute type based on control and return format.
            $attr_type = $attr['type'] ?? 'string';
            $default_value = $attr['default'] ?? '';
            // Parse JSON strings for array/object types.
            $default_value = $this->parse_default_value( $default_value );
            // Override type for range and number controls - they should always be number type.
            if ( ($attr['control'] ?? '') === 'range' || ($attr['control'] ?? '') === 'number' ) {
                $attr_type = 'number';
                $default_value = ( isset( $attr['default'] ) ? floatval( $attr['default'] ) : 0 );
            }
            // Override type for image controls based on return format.
            if ( ($attr['control'] ?? '') === 'image' ) {
                $return_format = $attr['returnFormat'] ?? 'url';
                if ( 'array' === $return_format ) {
                    $attr_type = 'object';
                    // Only set null if no default was provided.
                    if ( !isset( $attr['default'] ) ) {
                        $default_value = null;
                    }
                } else {
                    $attr_type = 'string';
                    // Only set empty string if no default was provided.
                    if ( !isset( $attr['default'] ) ) {
                        $default_value = '';
                    }
                }
            }
            // Handle link controls - object type with proper structure.
            if ( ($attr['control'] ?? '') === 'link' ) {
                $attr_type = 'object';
                // Only set default structure if no default was provided.
                if ( !isset( $attr['default'] ) || empty( $attr['default'] ) ) {
                    $default_value = array(
                        'url'           => '',
                        'title'         => '',
                        'opensInNewTab' => false,
                        'nofollow'      => false,
                    );
                }
            }
            // Handle checkbox and multi-select controls - array type.
            if ( ($attr['wpbs']['control'] ?? $attr['control'] ?? '') === 'checkbox' || ($attr['wpbs']['control'] ?? $attr['control'] ?? '') === 'multi-select' ) {
                $attr_type = 'array';
                // Ensure default is an array. If not provided or invalid, use empty array.
                if ( !isset( $attr['default'] ) || !is_array( $default_value ) ) {
                    $default_value = array();
                }
            }
            // Handle other new control types - string type.
            $string_controls = array(
                'combobox',
                'radio',
                'unit',
                'datetime-picker',
                'date-picker',
                'time-picker'
            );
            if ( in_array( $attr['control'] ?? '', $string_controls, true ) ) {
                $attr_type = 'string';
                // Only set empty string if no default was provided.
                if ( !isset( $attr['default'] ) ) {
                    $default_value = '';
                }
            }
            $block_attributes[$key] = array(
                'type'    => $attr_type,
                'default' => $default_value,
            );
        }
        $has_nested_content = false;
        $attribute_controls_plain_js = $this->generate_attribute_controls( $attributes, $schema );
        // Generate validation logic for required fields.
        $validation_checks = array();
        foreach ( $attributes as $key => $attr ) {
            if ( !empty( $attr['required'] ) ) {
                $label = $attr['label'] ?? $key;
                // Different validation based on control type and return format.
                $is_empty_check = "!attributes.{$key} || attributes.{$key} === ''";
                if ( ($attr['control'] ?? '') === 'image' ) {
                    $return_format = $attr['returnFormat'] ?? 'url';
                    if ( 'array' === $return_format ) {
                        $is_empty_check = "!attributes.{$key} || !attributes.{$key}.url";
                    } elseif ( 'id' === $return_format ) {
                        $is_empty_check = "!attributes.{$key} || attributes.{$key} === 0";
                    }
                }
                $validation_checks[] = "{ field: '{$key}', label: __('{$label}', 'wpbits-block-studio'), isEmpty: {$is_empty_check} }";
            }
        }
        $validation_code = ( !empty( $validation_checks ) ? 'const requiredFields = [' . implode( ', ', $validation_checks ) . "];\n\t\t\tconst missingFields = requiredFields.filter(f => f.isEmpty);\n\t\t\tconst hasErrors = missingFields.length > 0;" : 'const hasErrors = false;' );
        // Generate plain JS attribute display.
        $attribute_display_plain_js = '';
        $attribute_display_edit_js = '';
        // Check if custom template is provided for static blocks.
        $template_content = '';
        $template_has_wrapper = false;
        if ( $is_static ) {
            // Get template content with fallback logic
            $template_info = $this->get_template_content_with_fallback( $schema, $block_dir );
            $template_content = $template_info['content'];
            $template_type = $template_info['type'];
            $template_source = $template_info['source'];
            // If no template content, generate default Twig template
            if ( empty( $template_content ) ) {
                $template_content = $this->generate_default_twig_template( $schema );
                $template_type = 'twig';
                $template_source = 'auto-generated';
            }
            // Log template source for debugging
            Debug_Logger::log( 'WPBS: Using template from ' . $template_source . ' (type: ' . $template_type . ') for block: ' . $schema['block']['namespace'] . '/' . $schema['block']['slug'] );
        }
        $has_template = !empty( $template_content );
        if ( $is_static && $has_template ) {
            // Determine if this is a Twig template or HTML template based on template type
            $is_twig_template = 'twig' === $template_type;
            if ( $is_twig_template ) {
                // Use Twig-to-JavaScript converter for Twig templates
                try {
                    // Check if the required classes exist before instantiating
                    if ( class_exists( 'WPBitsBlockStudio\\Twig_To_JS_Converter' ) && class_exists( 'WPBitsBlockStudio\\JavaScript_Code_Generator' ) && class_exists( 'WPBitsBlockStudio\\Twig_Template_Parser' ) ) {
                        $twig_converter = Twig_To_JS_Converter::instance();
                        // Pass the full schema attributes (which include 'control', 'dateFormat', etc.) so
                        // the Twig-to-JS converter can detect date/time control types and apply the
                        // automatic formatting IIFE. $block_attributes only contains 'type'/'default'.
                        $full_attributes = ( !empty( $schema['attributes'] ) ? $schema['attributes'] : $block_attributes );
                        $conversion_result_save = $twig_converter->convert_template(
                            $template_content,
                            $full_attributes,
                            false,
                            $schema
                        );
                        $conversion_result_edit = $twig_converter->convert_template(
                            $template_content,
                            $full_attributes,
                            true,
                            $schema
                        );
                        if ( $conversion_result_save['success'] && $conversion_result_edit['success'] ) {
                            // Convert function declaration to function call
                            $twig_function_save = $conversion_result_save['javascript'];
                            $twig_function_edit = $conversion_result_edit['javascript'];
                            $attribute_display_plain_js = "({$twig_function_save})(attributes)";
                            $attribute_display_edit_js = "({$twig_function_edit})(attributes)";
                            // Log successful conversion for debugging
                            Debug_Logger::log( 'WPBS: Twig template conversion successful for block: ' . $schema['block']['namespace'] . '/' . $schema['block']['slug'] );
                        } else {
                            // Log conversion failure and fallback to HTML processing
                            Debug_Logger::log( 'WPBS: Twig template conversion failed' );
                            // Fallback to HTML processing
                            $attribute_display_plain_js = $this->parse_html_template_to_js(
                                $template_content,
                                $has_nested_content,
                                false,
                                $attributes
                            );
                            $attribute_display_edit_js = $this->parse_html_template_to_js(
                                $template_content,
                                $has_nested_content,
                                true,
                                $attributes
                            );
                        }
                    } else {
                        // Fallback to HTML processing if Twig converter classes are not available
                        Debug_Logger::log( 'WPBS: Twig converter classes not available, falling back to HTML processing' );
                        $attribute_display_plain_js = $this->parse_html_template_to_js(
                            $template_content,
                            $has_nested_content,
                            false,
                            $attributes
                        );
                        $attribute_display_edit_js = $this->parse_html_template_to_js(
                            $template_content,
                            $has_nested_content,
                            true,
                            $attributes
                        );
                    }
                } catch ( \Exception $e ) {
                    // Fallback to HTML processing if Twig converter is not available
                    Debug_Logger::log( 'WPBS: Twig converter error, falling back to HTML processing: ' . $e->getMessage() );
                    $attribute_display_plain_js = $this->parse_html_template_to_js(
                        $template_content,
                        $has_nested_content,
                        false,
                        $attributes
                    );
                    $attribute_display_edit_js = $this->parse_html_template_to_js(
                        $template_content,
                        $has_nested_content,
                        true,
                        $attributes
                    );
                }
            } else {
                // Parse HTML template and convert to JavaScript el() code (legacy support).
                $attribute_display_plain_js = $this->parse_html_template_to_js(
                    $template_content,
                    $has_nested_content,
                    false,
                    $attributes
                );
                $attribute_display_edit_js = $this->parse_html_template_to_js(
                    $template_content,
                    $has_nested_content,
                    true,
                    $attributes
                );
            }
            // Check if the processed template already has the block wrapper class
            $block_class = 'wp-block-' . $schema['block']['namespace'] . '-' . $schema['block']['slug'];
            // Use regex for more robust wrapper detection
            $has_wrapper = preg_match( '/className\\s*:\\s*[\'"]' . preg_quote( $block_class, '/' ) . '[\'"]/', $attribute_display_edit_js ) || preg_match( '/[\'"]className[\'"]\\s*:\\s*[\'"]' . preg_quote( $block_class, '/' ) . '[\'"]/', $attribute_display_edit_js );
            // Debug: Log wrapper detection
            Debug_Logger::log( 'WPBS: Template processing for ' . $block_class . ' - has wrapper: ' . (( $has_wrapper ? 'YES' : 'NO' )) );
            Debug_Logger::log( 'WPBS: Template content snippet: ' . substr( $attribute_display_edit_js, 0, 200 ) . '...' );
            // If template already has wrapper, we'll use it directly without additional wrapper
            if ( $has_wrapper ) {
                // Mark that we have a custom wrapper to avoid duplication in template
                $template_has_wrapper = true;
                Debug_Logger::log( 'WPBS: Marked template as having wrapper for: ' . $block_class );
            }
        } else {
            // Generate default attribute display.
            foreach ( $attributes as $key => $attr ) {
                $attr_type = $attr['type'] ?? 'string';
                $control_type = $attr['wpbs']['control'] ?? $attr['control'] ?? 'text';
                $label = $attr['wpbs']['label'] ?? $attr['label'] ?? $key;
                // Handle different attribute types for display.
                if ( 'link' === $control_type ) {
                    // Special handling for link controls - render as actual link.
                    $attribute_display_plain_js .= "\n\t\t\t\tattributes.{$key}?.url && ";
                    $attribute_display_plain_js .= "el('a', {";
                    $attribute_display_plain_js .= "\n\t\t\t\t\thref: attributes.{$key}?.url,";
                    $attribute_display_plain_js .= "\n\t\t\t\t\ttitle: attributes.{$key}?.title || '',";
                    $attribute_display_plain_js .= "\n\t\t\t\t\ttarget: attributes.{$key}?.opensInNewTab ? '_blank' : undefined,";
                    $attribute_display_plain_js .= "\n\t\t\t\t\trel: attributes.{$key}?.opensInNewTab ? 'noopener noreferrer' : undefined";
                    $attribute_display_plain_js .= "\n\t\t\t\t}, '{$label}'),";
                } elseif ( 'array' === $attr_type || 'object' === $attr_type ) {
                    // Convert arrays/objects to JSON string for display.
                    $attribute_display_plain_js .= "\n\t\t\t\tel('div', { className: '{$key}' }, JSON.stringify(attributes.{$key})),";
                } elseif ( in_array( $control_type, array('date-picker', 'datetime-picker', 'time-picker'), true ) ) {
                    // Format date/time values using custom format.
                    $format_field = '';
                    $js_format = '';
                    if ( 'date-picker' === $control_type ) {
                        $format_field = 'dateFormat';
                        $js_format = $attr['dateFormat'] ?? 'MM/DD/YYYY';
                    } elseif ( 'datetime-picker' === $control_type ) {
                        $format_field = 'datetimeFormat';
                        $js_format = $attr['datetimeFormat'] ?? 'MM/DD/YYYY HH:mm';
                    } else {
                        // time-picker.
                        $format_field = 'timeFormat';
                        $js_format = $attr['timeFormat'] ?? 'HH:mm';
                    }
                    $js_format = esc_js( $js_format );
                    $attribute_display_plain_js .= "\n\t\t\t\tel('div', { className: '{$key}' }, (() => {";
                    $attribute_display_plain_js .= "\n\t\t\t\t\tif (!attributes.{$key}) return '';";
                    $attribute_display_plain_js .= "\n\t\t\t\t\ttry {";
                    if ( 'time-picker' === $control_type ) {
                        // Time picker - parse time string.
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tconst parts = attributes.{$key}.split(':');";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tif (parts.length < 2) return attributes.{$key};";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tconst hours = parseInt(parts[0], 10);";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tconst minutes = parseInt(parts[1], 10);";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tconst seconds = parts.length > 2 ? parseInt(parts[2], 10) : 0;";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tif (isNaN(hours) || isNaN(minutes)) return attributes.{$key};";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tconst formatMap = {";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'HH': String(hours).padStart(2, '0'),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'mm': String(minutes).padStart(2, '0'),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'ss': String(seconds).padStart(2, '0'),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'h': String(hours % 12 || 12),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'A': hours >= 12 ? 'PM' : 'AM'";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t};";
                    } else {
                        // Date picker or datetime picker - parse date.
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tconst date = new Date(attributes.{$key});";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tif (isNaN(date.getTime())) return attributes.{$key};";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\tconst formatMap = {";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'YYYY': date.getFullYear(),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'MM': String(date.getMonth() + 1).padStart(2, '0'),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'DD': String(date.getDate()).padStart(2, '0'),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'HH': String(date.getHours()).padStart(2, '0'),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'mm': String(date.getMinutes()).padStart(2, '0'),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'ss': String(date.getSeconds()).padStart(2, '0'),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'h': String(date.getHours() % 12 || 12),";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'A': date.getHours() >= 12 ? 'PM' : 'AM',";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t\t'MMMM': date.toLocaleDateString('en-US', { month: 'long' })";
                        $attribute_display_plain_js .= "\n\t\t\t\t\t\t};";
                    }
                    $attribute_display_plain_js .= "\n\t\t\t\t\t\tlet formatted = '{$js_format}';";
                    $attribute_display_plain_js .= "\n\t\t\t\t\t\tObject.keys(formatMap).forEach(token => {";
                    $attribute_display_plain_js .= "\n\t\t\t\t\t\t\tformatted = formatted.replace(new RegExp(token, 'g'), formatMap[token]);";
                    $attribute_display_plain_js .= "\n\t\t\t\t\t\t});";
                    $attribute_display_plain_js .= "\n\t\t\t\t\t\treturn formatted;";
                    $attribute_display_plain_js .= "\n\t\t\t\t\t} catch (e) {";
                    $attribute_display_plain_js .= "\n\t\t\t\t\t\treturn attributes.{$key};";
                    $attribute_display_plain_js .= "\n\t\t\t\t\t}";
                    $attribute_display_plain_js .= "\n\t\t\t\t})()),";
                } else {
                    // Strings, numbers, booleans can be displayed directly.
                    // Check if this is a textarea with TinyMCE editor - render HTML instead of escaping
                    $editor_type = $attr['wpbs']['editor'] ?? $attr['editor'] ?? 'default';
                    if ( 'textarea' === $control_type && 'tinymce' === $editor_type ) {
                        // Use dangerouslySetInnerHTML to render HTML content from TinyMCE
                        $attribute_display_plain_js .= "\n\t\t\t\tel('div', { className: '{$key}', dangerouslySetInnerHTML: { __html: attributes.{$key} || '' } }),";
                    } else {
                        // Default: escape content for security
                        $attribute_display_plain_js .= "\n\t\t\t\tel('div', { className: '{$key}' }, attributes.{$key}),";
                    }
                }
            }
            $attribute_display_edit_js = $attribute_display_plain_js;
        }
        $editor_view_append_code = '';
        $save_view_append_code = '';
        $save_view_wrapped_code = $attribute_display_plain_js;
        // Define conditional tags and their values.
        $conditional_tags = array(
            'IF_DYNAMIC'                     => !$is_static,
            'IF_STATIC'                      => $is_static,
            'IF_CUSTOM_TEMPLATE_HAS_WRAPPER' => $is_static && !empty( $template_content ) && isset( $template_has_wrapper ) && $template_has_wrapper,
        );
        // Process conditional tags in the template.
        foreach ( $conditional_tags as $tag => $is_enabled ) {
            if ( $is_enabled ) {
                // Keep the positive (#) section, remove its markers.
                // Process nested tags by making the regex more specific if possible, but standard non-greedy works for non-overlapping sibling tags.
                $template = preg_replace( "/\\{\\{#{$tag}\\}\\}(.*?)\\{\\{\\/{$tag}\\}\\}/s", '$1', $template );
                // Remove the negative (^) section entirely.
                $template = preg_replace( "/\\{\\{\\^{$tag}\\}\\}.*?\\{\\{\\/{$tag}\\}\\}/s", '', $template );
            } else {
                // Remove the positive (#) section entirely.
                $template = preg_replace( "/\\{\\{#{$tag}\\}\\}.*?\\{\\{\\/{$tag}\\}\\}/s", '', $template );
                // Keep the negative (^) section, remove its markers.
                $template = preg_replace( "/\\{\\{\\^{$tag}\\}\\}(.*?)\\{\\{\\/{$tag}\\}\\}/s", '$1', $template );
            }
        }
        // Final safety check: strip any remaining markers if the regex failed to find pairs.
        foreach ( $conditional_tags as $tag => $is_enabled ) {
            $template = str_replace( array("{{#{$tag}}}", "{{^{$tag}}}", "{{/{$tag}}}"), '', $template );
        }
        $has_extended_nested_content = false;
        $editor_extension_code = '';
        $dynamic_block_content = '';
        // Use server-side rendering logic for editor preview for ALL blocks with a template.
        // This ensures consistency between editor and frontend and avoids complex JS conversion issues.
        if ( $has_template || !$is_static ) {
            $dynamic_block_content_done = false;
            if ( !$dynamic_block_content_done ) {
                // use ServerSideRender.
                $dynamic_block_content = "(() => {\n";
                $dynamic_block_content .= "\t\t\t\t\tconst { useMemo } = wp.element;\n";
                $dynamic_block_content .= "\t\t\t\t\tconst filteredAttributes = useMemo(() => {\n";
                $dynamic_block_content .= "\t\t\t\t\t\treturn Object.keys(attributes).reduce((acc, key) => {\n";
                $dynamic_block_content .= "\t\t\t\t\t\t\tif (key.endsWith('OpenStates') || key.endsWith('DraggedIndex')) {\n";
                $dynamic_block_content .= "\t\t\t\t\t\t\t\treturn acc;\n";
                $dynamic_block_content .= "\t\t\t\t\t\t\t}\n";
                $dynamic_block_content .= "\t\t\t\t\t\t\tacc[key] = attributes[key];\n";
                $dynamic_block_content .= "\t\t\t\t\t\t\treturn acc;\n";
                $dynamic_block_content .= "\t\t\t\t\t\t}, {});\n";
                $dynamic_block_content .= "\t\t\t\t\t}, [JSON.stringify(attributes)]);\n\n";
                $dynamic_block_content .= "\t\t\t\t\treturn el(ServerSideRender, {\n";
                $dynamic_block_content .= "\t\t\t\t\t\tblock: '" . $schema['block']['namespace'] . '/' . $schema['block']['slug'] . "',\n";
                $dynamic_block_content .= "\t\t\t\t\t\tattributes: filteredAttributes\n";
                $dynamic_block_content .= "\t\t\t\t\t});\n";
                $dynamic_block_content .= "\t\t\t\t})()";
            }
        }
        $post_selector_data_fetching = '';
        // attributes now contain full post objects
        // Extract supports from schema.
        $supports = $schema['block']['supports'] ?? array();
        $supports_json = wp_json_encode( (object) $supports, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        // Generate icon code - use SVG if available, otherwise use icon string.
        $icon_code = $this->generate_icon_code( $schema, $block_dir );
        $replacements = array(
            '{{BLOCK_NAMESPACE}}'             => $schema['block']['namespace'],
            '{{BLOCK_SLUG}}'                  => $schema['block']['slug'],
            '{{BLOCK_TITLE}}'                 => $schema['block']['title'],
            '{{BLOCK_CATEGORY}}'              => $schema['block']['category'] ?? 'widgets',
            '{{BLOCK_ICON}}'                  => $icon_code,
            '{{BLOCK_DESCRIPTION}}'           => $schema['block']['description'] ?? '',
            '{{BLOCK_KEYWORDS}}'              => wp_json_encode( $schema['block']['keywords'] ?? array() ),
            '{{BLOCK_ATTRIBUTES_JSON}}'       => wp_json_encode( $block_attributes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
            '{{BLOCK_SUPPORTS_JSON}}'         => $supports_json,
            '{{ATTRIBUTE_CONTROLS_PLAIN_JS}}' => $attribute_controls_plain_js,
            '{{ATTRIBUTE_DISPLAY_PLAIN_JS}}'  => $attribute_display_plain_js,
            '{{ATTRIBUTE_DISPLAY_EDIT_JS}}'   => $attribute_display_edit_js,
            '{{VALIDATION_CODE}}'             => $validation_code,
            '{{EDITOR_VIEW_APPEND_CODE}}'     => $editor_view_append_code,
            '{{SAVE_VIEW_APPEND_CODE}}'       => $save_view_append_code,
            '{{SAVE_VIEW_WRAPPED_CODE}}'      => $save_view_wrapped_code,
            '{{DYNAMIC_BLOCK_CONTENT}}'       => $dynamic_block_content,
            '{{POST_SELECTOR_DATA_FETCHING}}' => $post_selector_data_fetching,
        );
        $content = $this->fill_template( $template, $replacements );
        // Post-process: Replace SVG icon markers with proper object syntax.
        // The template has icon: '{{BLOCK_ICON}}', which becomes icon: '__SVG_ICON_START__...__SVG_ICON_END__'.
        // We need to remove the quotes around the marker.
        $content = preg_replace( "/icon: '__SVG_ICON_START__(.*?)__SVG_ICON_END__'/s", 'icon: $1', $content );
        return $this->write_file( $block_dir . '/index.js', $content );
    }

    /**
     * Generate edit.js file.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    public function generate_edit_js( $schema, $block_dir ) {
        $template = $this->template_manager->get_template( 'edit.js' );
        $attributes = $schema['attributes'] ?? array();
        $is_static = empty( $schema['wpbs']['isDynamic'] );
        // Generate attribute controls.
        $attribute_controls = '';
        $attribute_display = '';
        // Get template content for unified rendering if static
        $template_content = '';
        $template_type = '';
        if ( $is_static ) {
            $template_info = $this->get_template_content_with_fallback( $schema, $block_dir );
            $template_content = ( $template_info['content'] ?: $this->generate_default_twig_template( $schema ) );
            $template_type = ( $template_info['type'] ?: 'twig' );
        }
        foreach ( $attributes as $key => $attr ) {
            $control_type = $attr['control'] ?? 'text';
            $label = $attr['label'] ?? $key;
            // Generate control based on type.
            $attribute_controls .= $this->generate_attribute_control( $key, $attr, 'wpbits-block-studio' );
        }
        // Prepare attribute declarations.
        $attribute_declarations = '';
        foreach ( $attributes as $key => $attr ) {
            $attribute_declarations .= "\tconst {$key} = attributes.{$key};\n";
        }
        // Generate attribute display focusing on Twig if static
        if ( $is_static && !empty( $template_content ) ) {
            try {
                $converter = Twig_To_JS_Converter::instance();
                $attribute_display = $converter->convert( $template_content, $attributes, array(
                    'context' => 'edit',
                ) );
            } catch ( \Exception $e ) {
                $attribute_display = 'el("div", { className: "error" }, "Twig Error: ' . esc_js( $e->getMessage() ) . '")';
            }
        } else {
            foreach ( $attributes as $key => $attr ) {
                $attribute_display .= "\t\t\t\t<div className=\"{$key}\">{" . $key . "}</div>\n";
            }
        }
        $replacements = array(
            '{{BLOCK_NAMESPACE}}'        => $schema['block']['namespace'],
            '{{BLOCK_SLUG}}'             => $schema['block']['slug'],
            '{{ATTRIBUTE_DECLARATIONS}}' => $attribute_declarations,
            '{{ATTRIBUTE_CONTROLS}}'     => $attribute_controls,
            '{{ATTRIBUTE_DISPLAY}}'      => $attribute_display,
        );
        $content = $this->fill_template( $template, $replacements );
        return $this->write_file( $block_dir . '/edit.js', $content );
    }

    /**
     * Generate save.js file.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    public function generate_save_js( $schema, $block_dir ) {
        $template = $this->template_manager->get_template( 'save.js' );
        $attributes = $schema['attributes'] ?? array();
        $is_static = empty( $schema['wpbs']['isDynamic'] );
        // Prepare attribute declarations.
        $attribute_declarations = '';
        foreach ( $attributes as $key => $attr ) {
            $attribute_declarations .= "\tconst {$key} = attributes.{$key};\n";
        }
        // Generate attribute display focusing on Twig if static
        $attribute_display = '';
        if ( $is_static ) {
            $template_info = $this->get_template_content_with_fallback( $schema, $block_dir );
            $template_content = ( $template_info['content'] ?: $this->generate_default_twig_template( $schema ) );
            try {
                $converter = Twig_To_JS_Converter::instance();
                $attribute_display = $converter->convert( $template_content, $attributes, array(
                    'context' => 'save',
                ) );
            } catch ( \Exception $e ) {
                $attribute_display = 'el("div", { className: "error" }, "Twig Error: ' . esc_js( $e->getMessage() ) . '")';
            }
        } else {
            $attribute_display = $this->generate_save_attribute_display( $attributes );
        }
        $replacements = array(
            '{{BLOCK_NAMESPACE}}'        => $schema['block']['namespace'],
            '{{BLOCK_SLUG}}'             => $schema['block']['slug'],
            '{{ATTRIBUTE_DECLARATIONS}}' => $attribute_declarations,
            '{{DATA_FETCHING_CODE}}'     => '',
            '{{ATTRIBUTE_DISPLAY}}'      => $attribute_display,
        );
        $content = $this->fill_template( $template, $replacements );
        return $this->write_file( $block_dir . '/save.js', $content );
    }

    /**
     * Generate attribute display code for save.js.
     *
     * @param array $attributes Block attributes.
     * @return string JSX code for attribute display.
     */
    private function generate_save_attribute_display( $attributes ) {
        $display = '';
        foreach ( $attributes as $key => $attr ) {
            $control_type = $attr['control'] ?? 'text';
            $label = $attr['label'] ?? ucfirst( $key );
            $display .= "\t\t\t\t<div className=\"{$key}\">{" . $key . "}</div>\n";
        }
        return $display;
    }

    /**
     * Determine whether file-based render mode is active for a schema.
     *
     * @param array $schema Block schema.
     * @return bool
     */
    private function uses_file_render_mode( $schema ) {
        return (bool) apply_filters( 'wpbs_uses_file_render_mode', false, $schema );
    }

    /**
     * Generate attribute extraction code for PHP templates.
     *
     * @param array $attributes Block attributes.
     * @return string PHP code for attribute extraction.
     */
    private function generate_attribute_extraction( $attributes ) {
        $attribute_extraction = '';
        foreach ( $attributes as $key => $attr ) {
            $control_type = $attr['control'] ?? 'text';
            // Handle different default values based on control type.
            if ( 'multi-select' === $control_type || 'checkbox' === $control_type ) {
                $attribute_extraction .= '$' . $key . " = \$attributes['{$key}'] ?? array();\n";
            } elseif ( 'image' === $control_type ) {
                $return_format = $attr['returnFormat'] ?? 'url';
                if ( 'array' === $return_format ) {
                    $attribute_extraction .= '$' . $key . " = \$attributes['{$key}'] ?? null;\n";
                } else {
                    $attribute_extraction .= '$' . $key . " = \$attributes['{$key}'] ?? '';\n";
                }
            } elseif ( 'link' === $control_type ) {
                $attribute_extraction .= '$' . $key . " = \$attributes['{$key}'] ?? array( 'url' => '', 'title' => '', 'opensInNewTab' => false );\n";
            } elseif ( 'toggle' === $control_type ) {
                $default = $attr['default'] ?? false;
                $default_str = ( $default ? 'true' : 'false' );
                $attribute_extraction .= '$' . $key . " = \$attributes['{$key}'] ?? {$default_str};\n";
            } elseif ( 'number' === $control_type || 'range' === $control_type ) {
                $default = $attr['default'] ?? 0;
                $attribute_extraction .= '$' . $key . " = \$attributes['{$key}'] ?? {$default};\n";
            } else {
                $default = $attr['default'] ?? '';
                $attribute_extraction .= '$' . $key . " = \$attributes['{$key}'] ?? '" . esc_attr( $default ) . "';\n";
            }
        }
        return $attribute_extraction;
    }

    /**
     * Generate attribute display code for PHP templates.
     *
     * @param array $attributes Block attributes.
     * @return string PHP code for attribute display.
     */
    private function generate_attribute_display( $attributes ) {
        $attribute_display = '';
        foreach ( $attributes as $key => $attr ) {
            $control_type = $attr['control'] ?? 'text';
            $label = $attr['label'] ?? ucfirst( $key );
            if ( 'toggle' === $control_type ) {
                // Generate conditional display for toggle.
                $attribute_display .= "\t\t<?php if ( \${$key} ) : ?>\n";
                $attribute_display .= "\t\t\t<div class=\"{$key}-enabled\">\n";
                $attribute_display .= "\t\t\t\t<!-- Content when {$label} is enabled -->\n";
                $attribute_display .= "\t\t\t\t<p><?php echo esc_html__( '{$label} is enabled', 'wpbits-block-studio' ); ?></p>\n";
                $attribute_display .= "\t\t\t</div>\n";
                $attribute_display .= "\t\t<?php endif; ?>\n";
            } elseif ( 'multi-select' === $control_type || 'checkbox' === $control_type ) {
                // Generate multi-select/checkbox output.
                $attribute_display .= "\t\t<?php if ( ! empty( \${$key} ) ) : ?>\n";
                $attribute_display .= "\t\t\t<div class=\"{$key}-multiselect\">\n";
                $attribute_display .= "\t\t\t\t<?php foreach ( \${$key} as \$item ) : ?>\n";
                $attribute_display .= "\t\t\t\t\t<div class=\"multiselect-item\">\n";
                $attribute_display .= "\t\t\t\t\t\t<div class=\"text\"><?php echo esc_html( \$item ?? '' ); ?></div>\n";
                $attribute_display .= "\t\t\t\t\t</div>\n";
                $attribute_display .= "\t\t\t\t<?php endforeach; ?>\n";
                $attribute_display .= "\t\t\t</div>\n";
                $attribute_display .= "\t\t<?php endif; ?>\n";
            } elseif ( 'color' === $control_type ) {
                // Generate color control with style attribute.
                $attribute_display .= "\t\t<?php if ( ! empty( \${$key} ) ) : ?>\n";
                $attribute_display .= "\t\t\t<div class=\"{$key}\" style=\"color: <?php echo esc_attr( \${$key} ); ?>\">\n";
                $attribute_display .= "\t\t\t\t<!-- Content with {$label} color -->\n";
                $attribute_display .= "\t\t\t\t<p><?php echo esc_html__( 'Content styled with {$label}', 'wpbits-block-studio' ); ?></p>\n";
                $attribute_display .= "\t\t\t</div>\n";
                $attribute_display .= "\t\t<?php endif; ?>\n";
            } elseif ( in_array( $control_type, array('date-picker', 'datetime-picker', 'time-picker'), true ) ) {
                // Generate date/time control with custom formatted output.
                $attribute_display .= "\t\t<?php if ( ! empty( \${$key} ) ) : ?>\n";
                $attribute_display .= "\t\t\t<div class=\"{$key}\">\n";
                // Get custom format settings.
                $date_format = $attr['dateFormat'] ?? 'MM/DD/YYYY';
                $datetime_format = $attr['datetimeFormat'] ?? 'MM/DD/YYYY HH:mm';
                $time_format = $attr['timeFormat'] ?? 'HH:mm';
                // Convert custom format to PHP date format.
                if ( 'date-picker' === $control_type ) {
                    $php_format = $this->convert_js_format_to_php( $date_format );
                    $attribute_display .= "\t\t\t\t<time datetime=\"<?php echo esc_attr( \${$key} ); ?>\"><?php echo esc_html( wp_date( '{$php_format}', strtotime( \${$key} ) ) ); ?></time>\n";
                } elseif ( 'datetime-picker' === $control_type ) {
                    $php_format = $this->convert_js_format_to_php( $datetime_format );
                    $attribute_display .= "\t\t\t\t<time datetime=\"<?php echo esc_attr( \${$key} ); ?>\"><?php echo esc_html( wp_date( '{$php_format}', strtotime( \${$key} ) ) ); ?></time>\n";
                } else {
                    // time-picker.
                    $php_format = $this->convert_js_format_to_php( $time_format );
                    $attribute_display .= "\t\t\t\t<time><?php echo esc_html( wp_date( '{$php_format}', strtotime( \${$key} ) ) ); ?></time>\n";
                }
                $attribute_display .= "\t\t\t</div>\n";
                $attribute_display .= "\t\t<?php endif; ?>\n";
            } elseif ( 'unit' === $control_type ) {
                // Generate unit control with value and unit.
                $attribute_display .= "\t\t<?php if ( ! empty( \${$key} ) ) : ?>\n";
                $attribute_display .= "\t\t\t<div class=\"{$key}\">\n";
                $attribute_display .= "\t\t\t\t<!-- Unit value {$label} unit value (e.g., width, height, margin) -->\n";
                $attribute_display .= "\t\t\t\t<p><?php echo esc_html__( 'Unit value {$label}: ', 'wpbits-block-studio' ); ?><code><?php echo esc_html( \${$key} ); ?></code></p>\n";
                $attribute_display .= "\t\t\t</div>\n";
                $attribute_display .= "\t\t<?php endif; ?>\n";
            } elseif ( 'image' === $control_type ) {
                $return_format = $attr['returnFormat'] ?? 'url';
                if ( 'array' === $return_format ) {
                    $attribute_display .= "\t\t<?php if ( ! empty( \${$key}['url'] ) ) : ?>\n";
                    $attribute_display .= "\t\t\t<img src=\"<?php echo esc_url( \${$key}['url'] ); ?>\" alt=\"<?php echo esc_attr( \${$key}['alt'] ?? '' ); ?>\" />\n";
                    $attribute_display .= "\t\t<?php endif; ?>\n";
                } else {
                    $attribute_display .= "\t\t<?php if ( ! empty( \${$key} ) ) : ?>\n";
                    $attribute_display .= "\t\t\t<img src=\"<?php echo esc_url( \${$key} ); ?>\" alt=\"\" />\n";
                    $attribute_display .= "\t\t<?php endif; ?>\n";
                }
            } elseif ( 'link' === $control_type ) {
                // Generate link control with proper escaping and conditional attributes.
                $attribute_display .= "\t\t<?php if ( ! empty( \${$key}['url'] ) ) : ?>\n";
                $attribute_display .= "\t\t\t<a href=\"<?php echo esc_url( \${$key}['url'] ); ?>\"\n";
                $attribute_display .= "\t\t\t   <?php if ( ! empty( \${$key}['title'] ) ) : ?>title=\"<?php echo esc_attr( \${$key}['title'] ); ?>\"<?php endif; ?>\n";
                $attribute_display .= "\t\t\t   <?php if ( ! empty( \${$key}['opensInNewTab'] ) ) : ?>target=\"_blank\" rel=\"noopener noreferrer\"<?php endif; ?>>\n";
                $attribute_display .= "\t\t\t\t{$label}\n";
                $attribute_display .= "\t\t\t</a>\n";
                $attribute_display .= "\t\t<?php endif; ?>\n";
            } elseif ( 'textarea' === $control_type ) {
                // Generate textarea control with appropriate escaping based on editor type.
                $editor_type = $attr['editor'] ?? 'default';
                $attribute_display .= "\t\t<?php if ( ! empty( \${$key} ) ) : ?>\n";
                $attribute_display .= "\t\t\t<div class=\"{$key}\">\n";
                if ( 'tinymce' === $editor_type ) {
                    // TinyMCE editor - render HTML content with wp_kses_post sanitization.
                    $attribute_display .= "\t\t\t\t<?php echo wp_kses_post( \${$key} ); // HTML Content from TinyMCE ?>\n";
                } else {
                    // Default editor - escape HTML entities for plain text.
                    $attribute_display .= "\t\t\t\t<?php echo esc_html( \${$key} ); // Plain Text Content ?>\n";
                }
                $attribute_display .= "\t\t\t</div>\n";
                $attribute_display .= "\t\t<?php endif; ?>\n";
            } else {
                $attribute_display .= "\t\t<div class=\"{$key}\">\n";
                $attribute_display .= "\t\t\t<?php echo esc_html( \${$key} ); ?>\n";
                $attribute_display .= "\t\t</div>\n";
            }
        }
        return $attribute_display;
    }

    /**
     * Generate Twig attribute examples for template auto-generation.
     *
     * Creates comprehensive Twig template examples based on block attributes.
     * Works for both static and dynamic blocks with unified Twig syntax.
     *
     * @param array $attributes Block attributes.
     * @return string Twig template code with attribute examples.
     */
    private function generate_twig_attribute_examples( $attributes ) {
        if ( empty( $attributes ) ) {
            return "{# No attributes defined - add some in the Attributes tab #}\n<p>{{ 'Hello from your unified Twig block!'|esc_html }}</p>\n\n{# Example of using WordPress integration variables #}\n{% if post.title %}\n\t<p>{{ 'Current post: '|esc_html }}{{ post.title|esc_html }}</p>\n{% endif %}";
        }
        $examples = '';
        foreach ( $attributes as $key => $attr ) {
            $control_type = $attr['control'] ?? 'text';
            $label = $attr['label'] ?? ucfirst( $key );
            switch ( $control_type ) {
                case 'toggle':
                    $examples .= "\t{# {$label} Toggle Control #}\n";
                    $examples .= "\t{% if {$key} %}\n";
                    $examples .= "\t<div class=\"{$key}-enabled\">\n";
                    $examples .= "\t\t<p>{{ '{$label} is enabled'|esc_html }}</p>\n";
                    $examples .= "\t</div>\n";
                    $examples .= "\t{% endif %}\n\n";
                    break;
                case 'image':
                    $return_format = $attr['returnFormat'] ?? 'url';
                    $examples .= "\t{# {$label} Image Control #}\n";
                    if ( 'array' === $return_format ) {
                        $examples .= "\t{% if {$key} and {$key}.url %}\n";
                        $examples .= "\t\t<figure class=\"{$key}-image\">\n";
                        $examples .= "\t\t<img src=\"{{ {$key}.url|esc_url }}\" \n";
                        $examples .= "\t\t     alt=\"{{ {$key}.alt|default('{$label}')|esc_attr }}\" \n";
                        $examples .= "\t\t     {% if {$key}.width %}width=\"{{ {$key}.width|esc_attr }}\"{% endif %}\n";
                        $examples .= "\t\t     {% if {$key}.height %}height=\"{{ {$key}.height|esc_attr }}\"{% endif %} />\n";
                        $examples .= "\t\t</figure>\n";
                        $examples .= "\t{% endif %}\n\n";
                    } else {
                        $examples .= "\t{% if {$key} %}\n";
                        $examples .= "\t\t<img src=\"{{ {$key}|esc_url }}\" alt=\"{{ '{$label}'|esc_attr }}\" class=\"{$key}-image\" />\n";
                        $examples .= "\t{% endif %}\n\n";
                    }
                    break;
                case 'link':
                    $examples .= "\t{# Display {$label} link #}\n";
                    $examples .= "\t{% if {$key} and {$key}.url %}\n";
                    $examples .= "\t\t<a href=\"{{ {$key}.url|esc_url }}\" \n";
                    $examples .= "\t\t   {% if {$key}.opensInNewTab %}target=\"_blank\" rel=\"noopener noreferrer\"{% endif %}>\n";
                    $examples .= "\t\t{{ ({$key}.title ?: '{$label}')|esc_html }}\n";
                    $examples .= "\t\t</a>\n";
                    $examples .= "\t{% endif %}\n\n";
                    break;
                case 'checkbox':
                case 'multi-select':
                    $examples .= "\t{# {$label} #}\n";
                    $examples .= "\t{% if {$key} is iterable and {$key}|length > 0 %}\n";
                    $examples .= "\t\t<div class=\"{$key}\">\n";
                    $examples .= "\t\t<ul class=\"checkbox-values\">\n";
                    $examples .= "\t\t\t{% for value in {$key} %}\n";
                    $examples .= "\t\t\t<li>{{ value|esc_html }}</li>\n";
                    $examples .= "\t\t\t{% endfor %}\n";
                    $examples .= "\t\t</ul>\n";
                    $examples .= "\t\t</div>\n";
                    $examples .= "\t{% endif %}\n\n";
                    break;
                case 'textarea':
                    // Detect editor property from wpbs configuration or fallback to attr directly.
                    // Default to 'default' if not specified for backward compatibility.
                    $editor_type = $attr['wpbs']['editor'] ?? $attr['editor'] ?? 'default';
                    $examples .= "\t{# {$label} #}\n";
                    $examples .= "\t{% if {$key} %}\n";
                    // Both default and TinyMCE textareas render HTML content with wp_kses_post sanitization.
                    // wp_kses_post is registered with is_safe => ['html'], so autoescape leaves it intact.
                    // TinyMCE provides a visual editor, while default is plain text input.
                    if ( 'tinymce' === $editor_type ) {
                        $examples .= "\t\t{# HTML Content from TinyMCE editor - sanitized and rendered as HTML #}\n";
                    } else {
                        $examples .= "\t\t{# HTML Content from textarea - sanitized and rendered as HTML #}\n";
                    }
                    $examples .= "\t\t<div class=\"{$key}\">{{ {$key}|wp_kses_post }}</div>\n";
                    $examples .= "\t{% endif %}\n\n";
                    break;
                default:
                    $examples .= "\t{# {$label} #}\n";
                    $examples .= "\t{% if {$key} %}\n";
                    if ( 'color' === $control_type ) {
                        $examples .= "\t\t<div class=\"{$key}\" style=\"color: {{ {$key}|esc_attr }}\">{{ {$key} }}</div>\n";
                    } else {
                        $examples .= "\t\t<div class=\"{$key}\">{{ {$key}|esc_html }}</div>\n";
                    }
                    $examples .= "\t{% endif %}\n\n";
                    break;
            }
        }
        // Remove trailing spaces and tabs from each line, but preserve newlines.
        $lines = explode( "\n", $examples );
        $lines = array_map( function ( $line ) {
            // Remove trailing whitespace only
            return rtrim( $line, " \t" );
        }, $lines );
        $result = rtrim( implode( "\n", $lines ) );
        // Debug: Log attribute examples generation
        Debug_Logger::log( 'WPBS generate_twig_attribute_examples - Result length: ' . strlen( $result ) );
        Debug_Logger::log( 'WPBS generate_twig_attribute_examples - Result newlines: ' . substr_count( $result, "\n" ) );
        Debug_Logger::log( 'WPBS generate_twig_attribute_examples - Result tabs: ' . substr_count( $result, "\t" ) );
        Debug_Logger::log( 'WPBS generate_twig_attribute_examples - First 200 chars: ' . substr( $result, 0, 200 ) );
        return $result;
    }

    /**
     * Generate style.css file.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    public function generate_style_scss( $schema, $block_dir ) {
        $file_path = $block_dir . '/style.css';
        $namespace = $schema['block']['namespace'];
        $slug = $schema['block']['slug'];
        // Check if file already exists - if so, don't add header comment.
        $file_exists = file_exists( $file_path );
        $content = '';
        // Only add header comment for new files.
        if ( !$file_exists ) {
            $content .= "/**\n";
            $content .= " * Frontend styles for {$namespace}/{$slug}\n";
            $content .= " *\n";
            $content .= " * This file contains the styles for the block on the frontend.\n";
            $content .= " * Add block styles below.\n";
            $content .= " */\n\n";
        }
        if ( !$file_exists ) {
            // Only add example wrapper for new files.
            $content .= ".wp-block-{$namespace}-{$slug} {\n";
            $content .= "\t/* Add your styles here */\n";
            $content .= "}\n\n";
        }
        // If the file already exists and there is no new content to write
        // skip writing to preserve the file's
        // existing content and mtime. This is critical for the filesModified
        // detection — overwriting with empty content resets mtime and breaks it.
        if ( $file_exists && empty( $content ) ) {
            return true;
        }
        return $this->write_file( $file_path, $content );
    }

    /**
     * Generate editor.css file.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    public function generate_editor_scss( $schema, $block_dir ) {
        $file_path = $block_dir . '/editor.css';
        $namespace = $schema['block']['namespace'];
        $slug = $schema['block']['slug'];
        // Check if file already exists - if so, don't add header comment.
        $file_exists = file_exists( $file_path );
        $content = '';
        // Only add header comment for new files.
        if ( !$file_exists ) {
            $content .= "/**\n";
            $content .= " * Editor styles for {$namespace}/{$slug}\n";
            $content .= " *\n";
            $content .= " * This file contains the styles for the block in the editor.\n";
            $content .= " * Add editor styles below.\n";
            $content .= " */\n\n";
        }
        if ( !$file_exists ) {
            // Only add example wrapper for new files.
            $content .= ".wp-block-{$namespace}-{$slug} {\n";
            $content .= "\t/* Add your editor-specific styles here */\n";
            $content .= "}\n";
        }
        // If the file already exists and there is no new content to write
        // skip writing to preserve the file's
        // existing content and mtime. This is critical for the filesModified
        // detection — overwriting with empty content resets mtime and breaks it.
        if ( $file_exists && empty( $content ) ) {
            return true;
        }
        return $this->write_file( $file_path, $content );
    }

    /**
     * Generate frontend.js file.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    private function generate_frontend_js( $schema, $block_dir ) {
        $file_path = $block_dir . '/frontend.js';
        $file_exists = file_exists( $file_path );
        $frontend_js = '';
        if ( '' === trim( (string) $frontend_js ) ) {
            if ( $file_exists ) {
                return true;
            }
            $frontend_js = "/**\n";
            $frontend_js .= " * Frontend JavaScript for this block.\n";
            $frontend_js .= " *\n";
            $frontend_js .= " * Add frontend behavior below. This file is loaded on pages where the block appears.\n";
            $frontend_js .= " */\n";
        }
        return $this->write_file( $file_path, $frontend_js );
    }

    /**
     * Generate README.md file.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return bool Success status.
     */
    public function generate_readme( $schema, $block_dir ) {
        // Read template file directly to avoid caching issues.
        $template_path = WPBS_PLUGIN_DIR . 'templates/block-stubs/README.md.txt';
        clearstatcache( true, $template_path );
        $fs = Filesystem_Helper::instance();
        if ( $fs->exists( $template_path ) ) {
            $template = $fs->read_file( $template_path );
        } else {
            // Fallback to template manager if file doesn't exist.
            $template = $this->template_manager->get_template( 'README.md' );
        }
        $attributes = $schema['attributes'] ?? array();
        // Generate attribute documentation.
        $attribute_docs = '';
        foreach ( $attributes as $key => $attr ) {
            $attribute_docs .= "\n### {$key}\n";
            $attribute_docs .= '- **Type:** ' . ($attr['type'] ?? 'string') . "\n";
            $default_value = $attr['default'] ?? 'N/A';
            if ( is_array( $default_value ) ) {
                $default_value = \wp_json_encode( $default_value );
            }
            $attribute_docs .= '- **Default:** ' . $default_value . "\n";
            $attribute_docs .= '- **Description:** ' . ($attr['label'] ?? $key) . "\n";
        }
        $replacements = array(
            '{{BLOCK_NAMESPACE}}'   => $schema['block']['namespace'],
            '{{BLOCK_SLUG}}'        => $schema['block']['slug'],
            '{{BLOCK_TITLE}}'       => $schema['block']['title'],
            '{{BLOCK_DESCRIPTION}}' => $schema['block']['description'] ?? '',
            '{{ATTRIBUTE_DOCS}}'    => $attribute_docs,
        );
        $content = $this->fill_template( $template, $replacements );
        return $this->write_file( $block_dir . '/README.md', $content );
    }

    /**
     * Sanitize SVG content to prevent XSS attacks.
     *
     * Removes script tags, event handlers, and other potentially dangerous content.
     *
     * @since 1.0.0
     * @param string $svg_content SVG content to sanitize.
     * @return string Sanitized SVG content.
     */
    private function sanitize_svg( $svg_content ) {
        // Remove script tags.
        $svg_content = preg_replace( '/<script\\b[^>]*>(.*?)<\\/script>/is', '', $svg_content );
        // Remove event handlers.
        $svg_content = preg_replace( '/on\\w+\\s*=\\s*["\'][^"\']*["\']/i', '', $svg_content );
        // Remove javascript: protocol.
        $svg_content = preg_replace( '/javascript:/i', '', $svg_content );
        // Use WordPress's kses with allowed SVG tags.
        $allowed_svg = array(
            'svg'      => array(
                'xmlns'       => array(),
                'viewbox'     => array(),
                'width'       => array(),
                'height'      => array(),
                'fill'        => array(),
                'stroke'      => array(),
                'class'       => array(),
                'aria-hidden' => array(),
                'role'        => array(),
            ),
            'path'     => array(
                'd'            => array(),
                'fill'         => array(),
                'stroke'       => array(),
                'class'        => array(),
                'transform'    => array(),
                'opacity'      => array(),
                'fill-rule'    => array(),
                'clip-rule'    => array(),
                'stroke-width' => array(),
            ),
            'circle'   => array(
                'cx'     => array(),
                'cy'     => array(),
                'r'      => array(),
                'fill'   => array(),
                'stroke' => array(),
                'class'  => array(),
            ),
            'rect'     => array(
                'x'      => array(),
                'y'      => array(),
                'width'  => array(),
                'height' => array(),
                'fill'   => array(),
                'stroke' => array(),
                'rx'     => array(),
                'ry'     => array(),
                'class'  => array(),
            ),
            'g'        => array(
                'fill'      => array(),
                'transform' => array(),
                'class'     => array(),
            ),
            'polygon'  => array(
                'points' => array(),
                'fill'   => array(),
                'stroke' => array(),
                'class'  => array(),
            ),
            'polyline' => array(
                'points' => array(),
                'fill'   => array(),
                'stroke' => array(),
                'class'  => array(),
            ),
            'line'     => array(
                'x1'     => array(),
                'y1'     => array(),
                'x2'     => array(),
                'y2'     => array(),
                'stroke' => array(),
                'class'  => array(),
            ),
        );
        return wp_kses( $svg_content, $allowed_svg );
    }

    /**
     * Generate icon code for registerBlockType.
     *
     * Returns either an SVG React element or a string icon name.
     * Note: The template has icon: '{{BLOCK_ICON}}', so we return the value
     * that goes INSIDE the quotes, or we return it with special markers to replace the whole line.
     *
     * Priority: iconSVG from schema > icon.svg file > icon string > 'block-default'
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory path.
     * @return string Icon code for JavaScript.
     */
    private function generate_icon_code( $schema, $block_dir ) {
        $icon_name = $schema['block']['icon'] ?? '';
        // Priority 3: Handle local icon references (local-{slug}).
        if ( !empty( $icon_name ) && strpos( $icon_name, 'local-' ) === 0 ) {
            $block_slug = str_replace( 'local-', '', $icon_name );
            // Build path to the local icon using the output directory.
            $output_dir = wpbs_get_output_directory();
            $local_icon_path = trailingslashit( $output_dir ) . $block_slug . '/icon.svg';
            if ( file_exists( $local_icon_path ) ) {
                $svg_content = file_get_contents( $local_icon_path );
                if ( !empty( $svg_content ) ) {
                    return $this->format_svg_icon_code( $svg_content );
                }
            }
        }
        // Priority 4: Check if icon.svg file exists in block directory (only if not using custom/local reference).
        $icon_svg_path = trailingslashit( $block_dir ) . 'icon.svg';
        $fs = Filesystem_Helper::instance();
        if ( $fs->exists( $icon_svg_path ) ) {
            $icon_svg_content = $fs->read_file( $icon_svg_path );
            if ( !empty( $icon_svg_content ) ) {
                return $this->format_svg_icon_code( $icon_svg_content );
            }
        }
        // Priority 5: Use the icon string if provided (dashicon name).
        if ( !empty( $icon_name ) ) {
            return esc_js( $icon_name );
        }
        // Priority 6: Default fallback.
        return 'block-default';
    }

    /**
     * Format SVG content as icon code for JavaScript.
     *
     * @param string $svg_content SVG content.
     * @return string Formatted icon code with markers.
     */
    private function format_svg_icon_code( $svg_content ) {
        // Clean the SVG.
        $svg_clean = trim( $svg_content );
        // Remove XML declaration if present.
        $svg_clean = preg_replace( '/<\\?xml[^?]*\\?>/i', '', $svg_clean );
        $svg_clean = trim( $svg_clean );
        // Map of SVG/HTML attributes to their React (camelCase) equivalents.
        $react_attr_map = array(
            'viewbox'                     => 'viewBox',
            'stroke-width'                => 'strokeWidth',
            'stroke-linecap'              => 'strokeLinecap',
            'stroke-linejoin'             => 'strokeLinejoin',
            'stroke-dasharray'            => 'strokeDasharray',
            'stroke-dashoffset'           => 'strokeDashoffset',
            'stroke-miterlimit'           => 'strokeMiterlimit',
            'stroke-opacity'              => 'strokeOpacity',
            'fill-opacity'                => 'fillOpacity',
            'fill-rule'                   => 'fillRule',
            'clip-path'                   => 'clipPath',
            'clip-rule'                   => 'clipRule',
            'font-size'                   => 'fontSize',
            'font-family'                 => 'fontFamily',
            'font-weight'                 => 'fontWeight',
            'text-anchor'                 => 'textAnchor',
            'text-decoration'             => 'textDecoration',
            'dominant-baseline'           => 'dominantBaseline',
            'alignment-baseline'          => 'alignmentBaseline',
            'baseline-shift'              => 'baselineShift',
            'stop-color'                  => 'stopColor',
            'stop-opacity'                => 'stopOpacity',
            'flood-color'                 => 'floodColor',
            'flood-opacity'               => 'floodOpacity',
            'color-interpolation'         => 'colorInterpolation',
            'color-interpolation-filters' => 'colorInterpolationFilters',
            'xmlns:xlink'                 => 'xmlnsXlink',
        );
        // Extract SVG attributes including viewBox.
        if ( preg_match( '/<svg([^>]*)>/', $svg_clean, $matches ) ) {
            $svg_attrs = $matches[1];
            // Remove the SVG opening and closing tags but keep the content.
            $svg_content = preg_replace( '/<\\/?svg[^>]*>/', '', $svg_clean );
            // Parse attributes string into an array.
            $attrs = array();
            preg_match_all(
                '/([a-zA-Z0-9:-]+)=["\']([^"\']*)["\']/',
                $svg_attrs,
                $attr_matches,
                PREG_SET_ORDER
            );
            foreach ( $attr_matches as $attr ) {
                $attrs[$attr[1]] = $attr[2];
            }
            // Create attribute spread string for React with proper camelCase names.
            $attr_spread = '';
            foreach ( $attrs as $name => $value ) {
                // Convert attribute name to React-compatible camelCase.
                $react_name = $react_attr_map[strtolower( $name )] ?? $name;
                $attr_spread .= "'{$react_name}': '{$value}', ";
            }
            // Escape for JavaScript template literal.
            $svg_content_escaped = str_replace( array('\\', '`', '$'), array('\\\\', '\\`', '\\$'), $svg_content );
            // Return a marker with all original SVG attributes preserved.
            return "__SVG_ICON_START__{ src: el('svg', { " . $attr_spread . ' dangerouslySetInnerHTML: { __html: `' . $svg_content_escaped . '` } }) }__SVG_ICON_END__';
        }
        // Fallback to original SVG if parsing fails.
        $svg_escaped = str_replace( array('\\', '`', '$'), array('\\\\', '\\`', '\\$'), $svg_clean );
        return "__SVG_ICON_START__{ src: el('svg', { dangerouslySetInnerHTML: { __html: `" . $svg_escaped . '` } }) }__SVG_ICON_END__';
    }

    /**
     * Generate template file for a block.
     *
     * Generates only template.twig file for both static and dynamic blocks.
     * All blocks now use the unified Twig template system.
     *
     * @param array  $schema     Block schema containing template content.
     * @param string $block_dir  Directory path for the block.
     * @param bool   $is_dynamic Whether the block is dynamic (unused, kept for compatibility).
     * @return bool Success status.
     */
    private function generate_template_file( $schema, $block_dir, $is_dynamic ) {
        // Use template field.
        $template = $schema['template'] ?? '';
        if ( empty( $template ) ) {
            // Generate default Twig template if none provided
            $template = $this->generate_default_twig_template( $schema );
        }
        $template = JSON_Handler::instance()->sanitize_twig_template( $template );
        // Validate template content
        if ( class_exists( 'WPBitsBlockStudio\\Twig_Template_Parser' ) ) {
            $parser = Twig_Template_Parser::instance();
            $validation = $parser->validate_syntax( $template );
            if ( !$validation['valid'] ) {
                // Log validation error but continue with template generation
                Debug_Logger::log( 'WPBS: Twig template validation failed: ' . $validation['error'] );
            }
        }
        // Only write template.twig if the file doesn't exist yet, or if the content
        // has changed. Skipping unnecessary writes preserves the file's mtime, which
        // is essential for the filesModified banner detection in check_files_modified().
        $twig_file_path = $block_dir . '/template.twig';
        $fs = Filesystem_Helper::instance();
        $existing_content = ( $fs->exists( $twig_file_path ) ? $fs->read_file( $twig_file_path ) : null );
        $block_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];
        if ( null !== $existing_content && $existing_content === $template ) {
            // Content unchanged — skip write to preserve mtime.
            Debug_Logger::log( "WPBS: Skipped template.twig write for {$block_name} (content unchanged)" );
            return true;
        }
        $success = $this->write_file( $twig_file_path, $template );
        Debug_Logger::log( "WPBS: Generated template.twig for {$block_name}" );
        return $success;
    }

    /**
     * Generate default Twig template when none is provided.
     *
     * Creates a comprehensive default template with attribute examples.
     *
     * @param array $schema Block schema.
     * @return string Default Twig template content.
     */
    private function generate_default_twig_template( $schema ) {
        $attributes = $schema['attributes'] ?? array();
        $block_namespace = $schema['block']['namespace'];
        $block_slug = $schema['block']['slug'];
        $template = "<div {{ wrapper_attributes }}>\n";
        $template .= "\t{# Block: {$block_namespace}/{$block_slug} #}\n";
        if ( !empty( $attributes ) ) {
            $template .= "\t{# Attribute examples - customize as needed #}\n";
            // Get attribute examples and adjust indentation from 2 tabs to 1 tab
            $examples = $this->generate_twig_attribute_examples( $attributes );
            $lines = explode( "\n", $examples );
            $lines = array_map( function ( $line ) {
                // Remove one leading tab (examples have \t\t, we want \t)
                if ( substr( $line, 0, 1 ) === "\t" ) {
                    $line = substr( $line, 1 );
                }
                return $line;
            }, $lines );
            $template .= implode( "\n", $lines );
        } else {
            $template .= "\t<p>{{ 'Hello from your unified Twig block!'|esc_html }}</p>\n";
        }
        $template .= "</div>\n";
        return $template;
    }

    /**
     * Generate .wpbs-lock file.
     *
     * @param string $block_dir Block directory.
     * @param array  $schema Block schema.
     * @param bool   $update_timestamp Whether to update the generated_at timestamp.
     * @return bool Success status.
     */
    private function generate_lock_file( $block_dir, $schema, $update_timestamp = true ) {
        $block_id = $schema['id'] ?? '';
        $lock_file_path = $block_dir . '/.wpbs-lock';
        // Get plugin version.
        if ( !defined( 'WPBS_VERSION' ) ) {
            $plugin_version = '1.0.0';
        } else {
            $plugin_version = WPBS_VERSION;
        }
        // If lock file exists and we shouldn't update timestamp, preserve the existing generated_at.
        $existing_generated_at = null;
        $existing_created_at = null;
        $fs = Filesystem_Helper::instance();
        if ( $fs->exists( $lock_file_path ) ) {
            $existing_content = $fs->read_file( $lock_file_path );
            if ( $existing_content ) {
                $existing_data = json_decode( $existing_content, true );
                // Always preserve created_at once set — it never changes.
                if ( isset( $existing_data['created_at'] ) ) {
                    $existing_created_at = $existing_data['created_at'];
                }
                // Preserve generated_at only when $update_timestamp is false.
                if ( !$update_timestamp && isset( $existing_data['generated_at'] ) ) {
                    $existing_generated_at = $existing_data['generated_at'];
                }
            }
        }
        $lock_data = array(
            'managed_by'   => 'WPBitsBlockStudio',
            'version'      => $plugin_version,
            'created_at'   => ( $existing_created_at ? $existing_created_at : gmdate( 'Y-m-d\\TH:i:s\\Z' ) ),
            'generated_at' => ( $existing_generated_at ? $existing_generated_at : gmdate( 'Y-m-d\\TH:i:s\\Z' ) ),
            'block_id'     => $block_id,
            'warning'      => 'This block is managed by WPBitsBlockStudio. Edit via UI or import changes through plugin settings.',
            'instructions' => 'This block is managed by WPBitsBlockStudio. Edit via the plugin UI or import changes through plugin settings.',
        );
        $lock_content = wp_json_encode( $lock_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        // Skip writing if the lock file already exists and content is identical.
        // This prevents the lock file's mtime from being reset on every auto-sync,
        // which would break the filesModified banner detection.
        if ( $fs->exists( $lock_file_path ) ) {
            $current = $fs->read_file( $lock_file_path );
            if ( $current === $lock_content ) {
                return true;
            }
        }
        return $this->write_file( $lock_file_path, $lock_content );
    }

    /**
     * Generate attribute control code.
     *
     * @param string $key Attribute key.
     * @param array  $attr Attribute definition.
     * @param string $block_namespace Block namespace.
     * @return string Control code.
     */
    private function generate_attribute_control( $key, $attr, $block_namespace ) {
        $control = $attr['control'] ?? 'text';
        $label = $attr['label'] ?? $key;
        $control_code = '';
        switch ( $control ) {
            case 'textarea':
                $control_code = "<TextareaControl\n";
                $control_code .= "\tlabel={__( '{$label}', '{$block_namespace}' )}\n";
                $control_code .= "\tvalue={{$key}}\n";
                $control_code .= "\tonChange={(value) => setAttributes({ {$key}: value })}\n";
                $control_code .= "/>\n";
                break;
            case 'number':
                $control_code = "<TextControl\n";
                $control_code .= "\tlabel={__( '{$label}', '{$block_namespace}' )}\n";
                $control_code .= "\ttype=\"number\"\n";
                $control_code .= "\tvalue={{$key}}\n";
                $control_code .= "\tonChange={(value) => setAttributes({ {$key}: Number(value) })}\n";
                $control_code .= "/>\n";
                break;
            default:
                $control_code = "<TextControl\n";
                $control_code .= "\tlabel={__( '{$label}', '{$block_namespace}' )}\n";
                $control_code .= "\tvalue={{$key}}\n";
                $control_code .= "\tonChange={(value) => setAttributes({ {$key}: value })}\n";
                $control_code .= "/>\n";
                break;
        }
        return $control_code;
    }

    /**
     * Sort attributes by their order property.
     *
     * @param array $attributes Attributes to sort.
     * @return array Sorted attributes.
     */
    private function sort_attributes_by_order( $attributes ) {
        uasort( $attributes, function ( $a, $b ) {
            $order_a = $a['order'] ?? 0;
            $order_b = $b['order'] ?? 0;
            return $order_a - $order_b;
        } );
        return $attributes;
    }

    /**
     * Generate flat list of attribute controls.
     *
     * @param array $attributes Block attributes.
     * @param array $schema Block schema.
     * @return string Generated JavaScript code for flat controls.
     */
    private function generate_attribute_controls( $attributes, $schema ) {
        $block_namespace = 'wpbits-block-studio';
        $controls = array();
        // Sort attributes by order.
        $sorted_attributes = $this->sort_attributes_by_order( $attributes );
        foreach ( $sorted_attributes as $key => $attr ) {
            $snippet = $this->generate_attribute_control_plain_js( $key, $attr, $block_namespace );
            $snippet = trim( $snippet );
            if ( !empty( $snippet ) ) {
                $snippet = rtrim( $snippet, ',' );
                $controls[] = $snippet;
            }
        }
        if ( empty( $controls ) ) {
            return '';
        }
        return "el(PanelBody, { title: __('Settings', '{$block_namespace}'), initialOpen: true },\n" . implode( ",\n", $controls ) . "\n)";
    }

    /**
     * Generate plain JavaScript attribute control code (no JSX).
     *
     * @param string $key Attribute key.
     * @param array  $attr Attribute definition.
     * @param string $block_namespace Block namespace.
     * @return string Control code using createElement.
     */
    private function generate_attribute_control_plain_js( $key, $attr, $block_namespace ) {
        $control = $attr['control'] ?? 'text';
        $label = $attr['label'] ?? $key;
        $is_required = !empty( $attr['required'] );
        $control = $attr['control'] ?? 'text';
        $control_name = str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $control ) ) );
        $class_name = 'WPBitsBlockStudio\\Control_Types\\' . $control_name . '_Control';
        // Ensure all control classes are loaded. A proper autoloader would be better.
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-base-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-text-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-textarea-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-number-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-select-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-toggle-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-color-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-image-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-range-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-checkbox-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-combobox-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-radio-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-unit-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-link-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-datetime-picker-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-date-picker-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-time-picker-control.php';
        require_once WPBS_PLUGIN_DIR . 'includes/control-types/class-multi-select-control.php';
        if ( !class_exists( $class_name ) ) {
            $class_name = 'WPBitsBlockStudio\\Control_Types\\Text_Control';
        }
        $control_instance = new $class_name($key, $attr, $block_namespace);
        $control_code = $control_instance->render();
        // Check if this attribute has conditional visibility rules.
        $show_when = $attr['showWhen'] ?? null;
        if ( !empty( $show_when ) ) {
            $condition = $this->generate_condition_check_js( $show_when );
            if ( !empty( $condition ) ) {
                // Wrap the control code with the conditional check.
                $control_code = "{$condition} && {$control_code}";
            }
        }
        return $control_code;
    }

    /**
     * Generate JavaScript condition check expression for conditional control visibility.
     *
     * @param array $show_when ShowWhen configuration array.
     * @return string JavaScript condition expression or empty string.
     */
    private function generate_condition_check_js( $show_when ) {
        if ( empty( $show_when ) || !is_array( $show_when ) ) {
            return '';
        }
        $logic = $show_when['logic'] ?? 'all';
        $conditions = $show_when['conditions'] ?? array();
        if ( empty( $conditions ) ) {
            return '';
        }
        $expressions = array();
        foreach ( $conditions as $condition ) {
            $attribute = $condition['attribute'] ?? '';
            $operator = $condition['operator'] ?? 'equals';
            $value = $condition['value'] ?? '';
            if ( empty( $attribute ) ) {
                continue;
            }
            $attr_ref = "attributes.{$attribute}";
            $js_value = $this->format_js_value( $value );
            switch ( $operator ) {
                case 'equals':
                    $expressions[] = "{$attr_ref} === {$js_value}";
                    break;
                case 'notEquals':
                    $expressions[] = "{$attr_ref} !== {$js_value}";
                    break;
                case 'greaterThan':
                    $expressions[] = "{$attr_ref} > {$js_value}";
                    break;
                case 'lessThan':
                    $expressions[] = "{$attr_ref} < {$js_value}";
                    break;
                case 'greaterThanOrEqual':
                    $expressions[] = "{$attr_ref} >= {$js_value}";
                    break;
                case 'lessThanOrEqual':
                    $expressions[] = "{$attr_ref} <= {$js_value}";
                    break;
                case 'contains':
                    // Handle both strings and arrays.
                    $expressions[] = "({$attr_ref} && (typeof {$attr_ref} === 'string' ? {$attr_ref}.includes({$js_value}) : Array.isArray({$attr_ref}) && {$attr_ref}.includes({$js_value})))";
                    break;
                case 'notContains':
                    $expressions[] = "(!{$attr_ref} || (typeof {$attr_ref} === 'string' ? !{$attr_ref}.includes({$js_value}) : !Array.isArray({$attr_ref}) || !{$attr_ref}.includes({$js_value})))";
                    break;
                case 'startsWith':
                    $expressions[] = "({$attr_ref} && typeof {$attr_ref} === 'string' && {$attr_ref}.startsWith({$js_value}))";
                    break;
                case 'endsWith':
                    $expressions[] = "({$attr_ref} && typeof {$attr_ref} === 'string' && {$attr_ref}.endsWith({$js_value}))";
                    break;
                case 'isEmpty':
                    // Handle both strings and arrays.
                    $expressions[] = "(!{$attr_ref} || {$attr_ref} === '' || (Array.isArray({$attr_ref}) && {$attr_ref}.length === 0))";
                    break;
                case 'isNotEmpty':
                    $expressions[] = "({$attr_ref} && {$attr_ref} !== '' && (!Array.isArray({$attr_ref}) || {$attr_ref}.length > 0))";
                    break;
                default:
                    // Default to equals for unknown operators.
                    $expressions[] = "{$attr_ref} === {$js_value}";
                    break;
            }
        }
        if ( empty( $expressions ) ) {
            return '';
        }
        // Combine expressions with the appropriate logical operator.
        $connector = ( 'any' === $logic ? ' || ' : ' && ' );
        return '(' . implode( $connector, $expressions ) . ')';
    }

    /**
     * Format a PHP value as a JavaScript value.
     *
     * @param mixed $value The value to format.
     * @return string JavaScript representation of the value.
     */
    private function format_js_value( $value ) {
        if ( is_bool( $value ) ) {
            return ( $value ? 'true' : 'false' );
        }
        if ( is_numeric( $value ) ) {
            return (string) $value;
        }
        if ( is_string( $value ) ) {
            return "'" . addslashes( $value ) . "'";
        }
        if ( is_array( $value ) || is_object( $value ) ) {
            return wp_json_encode( $value );
        }
        if ( is_null( $value ) ) {
            return 'null';
        }
        return "'" . addslashes( (string) $value ) . "'";
    }

    /**
     * Parse HTML template with placeholders and convert to JavaScript el() code.
     *
     * @param string $html_template HTML template with {{attributeName}} placeholders.
     * @param bool   $is_edit Whether this is for the edit function (true) or save function (false).
     * @param array  $attributes Block attributes for processing.
     * @return string JavaScript el() code.
     */
    private function parse_html_template_to_js(
        $html_template,
        $has_inner_blocks = false,
        $is_edit = false,
        $attributes = array()
    ) {
        // Store the is_edit flag and attributes for use in convert_node_to_js.
        $this->is_parsing_for_edit = $is_edit;
        $this->current_attributes = $attributes;
        // First, process conditionals before parsing HTML.
        $html_template = $this->preprocess_conditionals( $html_template );
        // Load HTML using DOMDocument.
        $dom = new \DOMDocument();
        // Suppress warnings for HTML5 tags and wrap in div.
        libxml_use_internal_errors( true );
        $dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html_template . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        libxml_clear_errors();
        // Get the wrapper div.
        $wrapper = $dom->getElementsByTagName( 'div' )->item( 0 );
        if ( !$wrapper ) {
            // Fallback if parsing failed.
            return "\n\t\t\t\tel('div', {}, '" . esc_js( $html_template ) . "')";
        }
        // Convert child nodes to el() code.
        $js_code = '';
        $elements = array();
        foreach ( $wrapper->childNodes as $node ) {
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
            $element_code = $this->convert_node_to_js( $node, 4 );
            if ( !empty( trim( $element_code ) ) ) {
                $elements[] = trim( $element_code, " \t\n\r\x00\v," );
                // Remove trailing commas
            }
        }
        // Join elements with commas, ensuring no double commas
        if ( !empty( $elements ) ) {
            $js_code = "\n\t\t\t\t" . implode( ",\n\t\t\t\t", $elements );
        }
        return $js_code;
    }

    /**
     * Preprocess inline conditionals within HTML tags.
     *
     * Handles conditionals that appear inside HTML element tags, like:
     * <a href="url" {{#if condition}}title="value"{{/if}}>.
     *
     * Converts them to data attributes that can be processed during JS generation.
     *
     * @param string $html HTML template.
     * @return string Processed HTML with inline conditionals converted.
     */
    private function preprocess_inline_conditionals( $html ) {
        // Check for null or empty HTML
        if ( empty( $html ) ) {
            return $html;
        }
        // Support both legacy {{#if }} and standard Twig {% if %} syntax.
        // We use a more robust regex that ensures we stay within the tag bounds.
        $patterns = array(
            'legacy' => '/(<[a-zA-Z][^>]*?\\s+)\\{\\{#if\\s+([\\w\\.\\?]+)\\}\\}((?:(?!\\{\\{#if|\\{\\{\\/if).)*?)\\{\\{\\/if\\}\\}/s',
            'twig'   => '/(<[a-zA-Z][^>]*?\\s+)\\{\\%\\s*if\\s+([^%]+)\\s*%\\}((?:(?!(?:\\{\\%\\s*if|\\{\\%\\s*endif)).)*?)\\{\\%\\s*endif\\s*%\\}/s',
        );
        // Process multiple times to handle multiple inline conditionals in the same tag.
        $max_iterations = 20;
        $iteration = 0;
        $matches_found = true;
        while ( $matches_found && $iteration < $max_iterations ) {
            $matches_found = false;
            $previous_html = $html;
            foreach ( $patterns as $type => $pattern ) {
                if ( preg_match( $pattern, $html ) ) {
                    $matches_found = true;
                    $html = preg_replace_callback( $pattern, function ( $matches ) {
                        $before_tag = $matches[1];
                        // <tag part before conditional (includes trailing space).
                        $condition = trim( $matches[2] );
                        // Condition name/expression.
                        $content = trim( $matches[3] );
                        // Attribute content.
                        // Use a unique marker ID.
                        $marker_id = 'CONDITIONAL_' . md5( $condition . $content . microtime() );
                        if ( !isset( $this->conditional_attrs_map ) ) {
                            $this->conditional_attrs_map = array();
                        }
                        $this->conditional_attrs_map[$marker_id] = array(
                            'condition' => $condition,
                            'content'   => $content,
                        );
                        // Return the tag with the marker.
                        return $before_tag . ' data-wpbs-cond-' . $marker_id . '="1"';
                    }, $html );
                }
            }
            if ( $previous_html === $html ) {
                break;
            }
            ++$iteration;
        }
        return $html;
    }

    /**
     * Process conditional attribute markers in generated JavaScript.
     *
     * Replaces comment markers with actual conditional JavaScript expressions.
     *
     * @param string $js_code Generated JavaScript code.
     * @return string Processed JavaScript with conditionals expanded.
     */
    private function process_conditional_markers( $js_code ) {
        if ( empty( $this->conditional_attrs_map ) ) {
            return $js_code;
        }
        foreach ( $this->conditional_attrs_map as $marker_id => $cond_data ) {
            $condition = $cond_data['condition'];
            $content = $cond_data['content'];
            // Convert condition to JS path with optional chaining.
            $condition_js = $this->convert_to_js_optional_chaining( $condition );
            // Parse the content to extract attribute(s) and value(s).
            preg_match_all(
                '/([\\w-]+)="([^"]*)"/',
                $content,
                $all_attrs,
                PREG_SET_ORDER
            );
            $attr_parts = array();
            foreach ( $all_attrs as $attr_match ) {
                $attr_name = $attr_match[1];
                $attr_value = $attr_match[2];
                // Convert attribute name.
                if ( 'class' === $attr_name ) {
                    $attr_name = 'className';
                }
                // Handle placeholders in the value.
                if ( preg_match_all( '/\\{\\{([\\w\\.\\?]+)\\}\\}/', $attr_value, $value_matches ) ) {
                    if ( preg_match( '/^\\{\\{([\\w\\.\\?]+)\\}\\}$/', $attr_value, $single_match ) ) {
                        $js_path = $this->convert_to_js_optional_chaining( $single_match[1] );
                        $attr_parts[] = "{$attr_name}: {$condition_js} ? {$js_path} : undefined";
                    } else {
                        $js_value = $attr_value;
                        foreach ( $value_matches[1] as $placeholder ) {
                            $js_path = $this->convert_to_js_optional_chaining( $placeholder );
                            $js_value = str_replace( '{{' . $placeholder . '}}', '\' + ' . $js_path . ' + \'', $js_value );
                        }
                        $js_value = preg_replace( "/^'' \\+ /", '', $js_value );
                        $js_value = preg_replace( "/ \\+ ''\$/", '', $js_value );
                        $attr_parts[] = "{$attr_name}: {$condition_js} ? '" . $js_value . "' : undefined";
                    }
                } else {
                    // Plain value.
                    $attr_parts[] = "{$attr_name}: {$condition_js} ? '" . esc_js( $attr_value ) . "' : undefined";
                }
            }
            // Replace the marker with the conditional attributes.
            $replacement = ', ' . implode( ', ', $attr_parts );
            $js_code = str_replace( '<!--' . $marker_id . '-->', $replacement, $js_code );
        }
        // Clear the map for next use.
        $this->conditional_attrs_map = array();
        return $js_code;
    }

    /**
     * Preprocess conditional statements and nested loops in HTML template.
     *
     * Handles nested conditionals and nested loops by processing from innermost to outermost.
     *
     * @param string $html HTML template.
     * @return string Processed HTML with conditionals and loops converted to special markers.
     */
    private function preprocess_conditionals( $html ) {
        // Check for null or empty HTML
        if ( empty( $html ) ) {
            return $html;
        }
        // First, process inline conditionals within HTML tags (e.g., {{#if attr}}title="value"{{/if}}).
        $html = $this->preprocess_inline_conditionals( $html );
        // Pattern: {{#if attributeName}}content{{/if}}.
        // Uses negative lookahead to match only conditionals that don't contain nested {{#if}}.
        // This ensures we process innermost conditionals first.
        $pattern = '/\\{\\{#if\\s+([\\w\\.\\?]+)\\}\\}((?:(?!\\{\\{#if).)*?)\\{\\{\\/if\\}\\}/s';
        // Process conditionals in a loop to handle nested conditionals.
        // Each iteration processes the innermost conditionals first.
        $max_iterations = 20;
        // Prevent infinite loops.
        $iteration = 0;
        while ( preg_match( $pattern, $html ) && $iteration < $max_iterations ) {
            $previous_html = $html;
            $html = preg_replace_callback( $pattern, function ( $matches ) {
                $condition = $matches[1];
                $content = $matches[2];
                // Check for {{else}} in the content.
                if ( strpos( $content, '{{else}}' ) !== false ) {
                    list( $if_content, $else_content ) = explode( '{{else}}', $content, 2 );
                    // Use base64 encoding to avoid quote conflicts in nested structures
                    $if_encoded = base64_encode( $if_content );
                    $else_encoded = base64_encode( $else_content );
                    return '<span data-if="' . \esc_attr( $condition ) . '" data-then-b64="' . $if_encoded . '" data-else-b64="' . $else_encoded . '"></span>';
                } else {
                    // No else clause.
                    $then_encoded = base64_encode( $content );
                    return '<span data-if="' . \esc_attr( $condition ) . '" data-then-b64="' . $then_encoded . '"></span>';
                }
            }, $html );
            // If nothing changed, break to avoid infinite loop.
            if ( $previous_html === $html ) {
                break;
            }
            ++$iteration;
        }
        return $html;
    }

    /**
     * Convert a DOM node to JavaScript el() code.
     *
     * @param \DOMNode $node DOM node.
     * @param int      $indent Indentation level.
     * @return string JavaScript code.
     */
    private function convert_node_to_js( $node, $indent = 4 ) {
        $tabs = str_repeat( "\t", $indent );
        // Handle text nodes.
        if ( XML_TEXT_NODE === $node->nodeType ) {
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
            $text = trim( $node->textContent );
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
            if ( empty( $text ) ) {
                return '';
            }
            // Check for {{attributeName}} placeholders (including optional chaining).
            if ( preg_match_all( '/\\{\\{([\\w\\.\\?]+)\\}\\}/', $text, $matches ) ) {
                // Check if the entire text is just a single placeholder.
                if ( preg_match( '/^\\{\\{([\\w\\.\\?]+)\\}\\}$/', $text, $single_match ) ) {
                    // Just the placeholder - return attribute reference directly without quotes.
                    $js_path = $this->convert_to_js_optional_chaining( $single_match[1] );
                    return "\n" . $tabs . $js_path;
                }
                // Replace placeholders with attribute references.
                $js_text = $text;
                foreach ( $matches[1] as $attr_name ) {
                    $js_path = $this->convert_to_js_optional_chaining( $attr_name );
                    $js_text = str_replace( '{{' . $attr_name . '}}', '\' + ' . $js_path . ' + \'', $js_text );
                }
                // Clean up concatenation.
                $js_text = preg_replace( "/^'' \\+ /", '', $js_text );
                $js_text = preg_replace( "/ \\+ ''\$/", '', $js_text );
                return "\n" . $tabs . "'" . $js_text . "'";
            } else {
                // Plain text.
                return "\n" . $tabs . "'" . esc_js( $text ) . "'";
            }
        }
        // Handle element nodes.
        if ( XML_ELEMENT_NODE === $node->nodeType ) {
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
            $tag_name = $node->nodeName;
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
            // Check if this is a conditional marker.
            if ( 'span' === $tag_name && $node->hasAttribute( 'data-if' ) ) {
                return $this->convert_conditional_to_js( $node, $indent );
            }
            // Check if this is a loop marker.
            if ( 'span' === $tag_name && $node->hasAttribute( 'data-each' ) ) {
                return '';
            }
            // Build attributes object.
            $attrs = array();
            $conditional_attrs = array();
            // Store conditional attributes separately.
            if ( $node->hasAttributes() ) {
                foreach ( $node->attributes as $attr ) {
                    $attr_name = $attr->nodeName;
                    // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
                    $attr_value = $attr->nodeValue;
                    // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
                    // Handle conditional attributes (data-wpbs-cond-MARKER="1").
                    if ( strpos( $attr_name, 'data-wpbs-cond-' ) === 0 ) {
                        $marker_id = str_replace( 'data-wpbs-cond-', '', $attr_name );
                        if ( isset( $this->conditional_attrs_map[$marker_id] ) ) {
                            $conditional_attrs[] = $this->conditional_attrs_map[$marker_id];
                        }
                        continue;
                        // Don't add this to regular attrs.
                    }
                    // Convert class to className.
                    if ( 'class' === $attr_name ) {
                        $attr_name = 'className';
                    }
                    // Always quote attribute names to support special characters and reserved words
                    $attr_part_name = "'{$attr_name}'";
                    $attrs[$attr_part_name] = $attr_value;
                }
            }
            // Convert attributes to JavaScript object.
            $attrs_js = '{';
            if ( !empty( $attrs ) ) {
                $attr_parts = array();
                foreach ( $attrs as $name => $value ) {
                    // Special handling for style attribute - must be an object in React.
                    // Note: $name already contains quotes here.
                    if ( "'style'" === $name ) {
                        $attr_parts[] = " {$name}: " . $this->convert_style_to_js_object( $value );
                    } elseif ( preg_match_all( '/\\{\\{([\\w\\.\\?]+)\\}\\}/', $value, $matches ) ) {
                        // Check if value contains {{attributeName}} placeholders (including optional chaining).
                        // If entire value is just {{attributeName}}, use attribute reference directly.
                        if ( preg_match( '/^\\{\\{([\\w\\.\\?]+)\\}\\}$/', $value, $single_match ) ) {
                            $js_path = $this->convert_to_js_optional_chaining( $single_match[1] );
                            $attr_parts[] = " {$name}: {$js_path}";
                        } else {
                            // Mixed content - use string concatenation.
                            $js_value = $value;
                            foreach ( $matches[1] as $attr_name_placeholder ) {
                                $js_path = $this->convert_to_js_optional_chaining( $attr_name_placeholder );
                                $js_value = str_replace( '{{' . $attr_name_placeholder . '}}', '\' + ' . $js_path . ' + \'', $js_value );
                            }
                            // Clean up concatenation.
                            $js_value = preg_replace( "/^'' \\+ /", '', $js_value );
                            $js_value = preg_replace( "/ \\+ ''\$/", '', $js_value );
                            $attr_parts[] = " {$name}: '" . $js_value . "'";
                        }
                    } else {
                        // Plain value - use as string.
                        $attr_parts[] = " {$name}: '" . esc_js( $value ) . "'";
                    }
                }
                // Process conditional attributes from inline conditionals.
                foreach ( $conditional_attrs as $cond_attr ) {
                    $condition = $cond_attr['condition'];
                    $content = trim( $cond_attr['content'] );
                    // Parse the content to extract attribute(s) and value(s).
                    // Can handle: attribute="value" or multiple like: target="_blank" rel="noopener".
                    preg_match_all(
                        '/([\\w-]+)="([^"]*)"/',
                        $content,
                        $all_attrs,
                        PREG_SET_ORDER
                    );
                    foreach ( $all_attrs as $attr_match ) {
                        $cond_attr_name = $attr_match[1];
                        $cond_attr_value = $attr_match[2];
                        // Convert attribute name.
                        if ( 'class' === $cond_attr_name ) {
                            $cond_attr_name = 'className';
                        }
                        // Convert condition to JS path with optional chaining.
                        $condition_js = $this->convert_to_js_optional_chaining( $condition );
                        // Always quote attribute names.
                        $cond_attr_js_name = "'{$cond_attr_name}'";
                        // Handle placeholders in the value.
                        if ( preg_match_all( '/\\{\\{([\\w\\.\\?]+)\\}\\}/', $cond_attr_value, $value_matches ) ) {
                            if ( preg_match( '/^\\{\\{([\\w\\.\\?]+)\\}\\}$/', $cond_attr_value, $single_match ) ) {
                                $js_path = $this->convert_to_js_optional_chaining( $single_match[1] );
                                $attr_parts[] = " {$cond_attr_js_name}: {$condition_js} ? {$js_path} : undefined";
                            } else {
                                $js_value = $cond_attr_value;
                                foreach ( $value_matches[1] as $placeholder ) {
                                    $js_path = $this->convert_to_js_optional_chaining( $placeholder );
                                    $js_value = str_replace( '{{' . $placeholder . '}}', '\' + ' . $js_path . ' + \'', $js_value );
                                }
                                $js_value = preg_replace( "/^'' \\+ /", '', $js_value );
                                $js_value = preg_replace( "/ \\+ ''\$/", '', $js_value );
                                $attr_parts[] = " {$cond_attr_js_name}: {$condition_js} ? '" . $js_value . "' : undefined";
                            }
                        } else {
                            // Plain value.
                            $attr_parts[] = " {$cond_attr_js_name}: {$condition_js} ? '" . esc_js( $cond_attr_value ) . "' : undefined";
                        }
                    }
                }
                // Automatic handling for <a> tags with link control attributes.
                // If href uses a link control (e.g., {{linkname.url}}), add conditional target and rel.
                $href_key = "'href'";
                if ( 'a' === $tag_name && isset( $attrs[$href_key] ) ) {
                    $href_value = $attrs[$href_key];
                    // Check if href is a link control reference (e.g., {{linkname.url}}).
                    if ( preg_match( '/^\\{\\{([\\w]+)\\.url\\}\\}$/', $href_value, $link_match ) ) {
                        $link_attr_name = $link_match[1];
                        // Add conditional target attribute for opensInNewTab.
                        $attr_parts[] = " 'target': attributes.{$link_attr_name}?.opensInNewTab ? '_blank' : undefined";
                        // Build rel attribute dynamically based on opensInNewTab and nofollow.
                        $attr_parts[] = " 'rel': (() => { const parts = []; if (attributes.{$link_attr_name}?.opensInNewTab) parts.push('noopener', 'noreferrer'); if (attributes.{$link_attr_name}?.nofollow) parts.push('nofollow'); return parts.length > 0 ? parts.join(' ') : undefined; })()";
                    }
                }
                $attrs_js .= implode( ',', $attr_parts ) . ' ';
            }
            $attrs_js .= '}';
            // Process children.
            $children_js = '';
            $child_elements = array();
            if ( $node->hasChildNodes() ) {
                foreach ( $node->childNodes as $child ) {
                    // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
                    $child_code = $this->convert_node_to_js( $child, $indent + 1 );
                    if ( !empty( trim( $child_code ) ) ) {
                        $child_elements[] = trim( $child_code, " \t\n\r\x00\v," );
                    }
                }
            }
            // Join child elements with commas
            if ( !empty( $child_elements ) ) {
                $children_js = implode( ',', $child_elements );
            }
            // Build el() call without trailing comma (parent will add comma)
            if ( !empty( $children_js ) ) {
                return "\n" . $tabs . "el('{$tag_name}', {$attrs_js}," . $children_js . "\n" . $tabs . ')';
            } else {
                return "\n" . $tabs . "el('{$tag_name}', {$attrs_js})";
            }
        }
        return '';
    }

    /**
     * Convert conditional marker node to JavaScript ternary expression.
     *
     * @param \DOMNode $node Conditional marker node.
     * @param int      $indent Indentation level.
     * @return string JavaScript code.
     */
    private function convert_conditional_to_js( $node, $indent ) {
        $tabs = str_repeat( "\t", $indent );
        $condition = $node->getAttribute( 'data-if' );
        // Validate condition
        if ( empty( $condition ) ) {
            Debug_Logger::log( 'WPBS: Empty condition in convert_conditional_to_js' );
            return '';
        }
        // Check for base64 encoded template first (new approach)
        $then_b64 = $node->getAttribute( 'data-then-b64' );
        if ( !empty( $then_b64 ) ) {
            // Decode base64 content
            $then = base64_decode( $then_b64 );
            if ( false === $then ) {
                Debug_Logger::log( 'WPBS: Failed to decode base64 content in convert_conditional_to_js' );
                return '';
            }
        } else {
            // Fallback to old JSON approach for backward compatibility
            $then_raw = $node->getAttribute( 'data-then' );
            // The data-then attribute contains JSON-encoded HTML content with HTML entity encoded quotes
            // First decode the HTML entities, then JSON decode
            $then_decoded = html_entity_decode( $then_raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $then = \json_decode( $then_decoded, true );
            if ( json_last_error() !== JSON_ERROR_NONE ) {
                Debug_Logger::log( 'WPBS: JSON decode error in convert_conditional_to_js: ' . json_last_error_msg() );
                return '';
            }
        }
        // If template is empty or null, return empty
        if ( empty( $then ) ) {
            return '';
        }
        // Parse the 'then' content recursively.
        $then_parsed = $this->parse_html_template_to_js(
            $then,
            false,
            $this->is_parsing_for_edit,
            $this->current_attributes
        );
        // Clean up the parsed content - remove leading/trailing whitespace and commas
        $then_parsed = trim( $then_parsed, " \t\n\r\x00\v," );
        // Handle else content
        $else_raw = ( $node->hasAttribute( 'data-else' ) ? $node->getAttribute( 'data-else' ) : '' );
        $else_b64 = ( $node->hasAttribute( 'data-else-b64' ) ? $node->getAttribute( 'data-else-b64' ) : '' );
        if ( !empty( $else_b64 ) ) {
            // Decode base64 content
            $else = base64_decode( $else_b64 );
        } elseif ( !empty( $else_raw ) ) {
            // Fallback to old JSON approach for backward compatibility
            $else_decoded = html_entity_decode( $else_raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $else = \json_decode( $else_decoded, true );
        } else {
            $else = '';
        }
        if ( !empty( $else ) ) {
            // Parse the 'else' content recursively.
            $else_parsed = $this->parse_html_template_to_js(
                $else,
                false,
                $this->is_parsing_for_edit,
                $this->current_attributes
            );
            $else_parsed = trim( $else_parsed, " \t\n\r\x00\v," );
            // Convert condition to proper JS path with optional chaining
            $condition_js = $this->convert_to_js_optional_chaining( $condition );
            // Generate ternary expression WITHOUT trailing comma (parent will add comma if needed)
            return "\n" . $tabs . "{$condition_js} ? (" . $then_parsed . "\n" . $tabs . ') : (' . $else_parsed . "\n" . $tabs . ')';
        } else {
            // Just conditional rendering (no else).
            // Skip if then_parsed is empty to avoid generating invalid syntax like "condition && ()".
            if ( empty( $then_parsed ) ) {
                return '';
            }
            // Convert condition to proper JS path with optional chaining
            $condition_js = $this->convert_to_js_optional_chaining( $condition );
            $enhanced_condition = $condition_js;
            // Generate conditional expression WITHOUT trailing comma (parent will add comma if needed)
            return "\n" . $tabs . "{$enhanced_condition} && (" . $then_parsed . "\n" . $tabs . ')';
        }
    }

    /**
     * Convert attribute path to JavaScript with optional chaining support.
     *
     * Converts "image.url" to "attributes.image?.url" and "title" to "attributes.title"
     *
     * @param string $path Attribute path (may include dots and optional chaining).
     * @return string JavaScript attribute access expression.
     */
    private function convert_to_js_optional_chaining( $path ) {
        // Check for null or empty path
        if ( empty( $path ) ) {
            return 'null';
        }
        $base_field = explode( '.', $path )[0];
        // Check if this is a date/time field that needs formatting.
        if ( isset( $this->current_attributes[$base_field] ) ) {
            $attr = $this->current_attributes[$base_field];
            $control_type = $attr['control'] ?? 'text';
            // Check if this is a date/time picker field.
            if ( in_array( $control_type, array('date-picker', 'datetime-picker', 'time-picker'), true ) ) {
                // Generate formatting function for date/time fields.
                $format_field = '';
                $js_format = '';
                if ( 'date-picker' === $control_type ) {
                    $js_format = $attr['dateFormat'] ?? 'MM/DD/YYYY';
                } elseif ( 'datetime-picker' === $control_type ) {
                    $js_format = $attr['datetimeFormat'] ?? 'MM/DD/YYYY HH:mm';
                } else {
                    // time-picker.
                    $js_format = $attr['timeFormat'] ?? 'HH:mm';
                }
                $js_format = esc_js( $js_format );
                // Return formatted function instead of raw attribute.
                $format_function = "(() => {\n\t\t\t\t\tif (!attributes.{$base_field}) return '';\n\t\t\t\t\ttry {";
                if ( 'time-picker' === $control_type ) {
                    // Time picker - parse time string.
                    $format_function .= "\n\t\t\t\t\t\tconst parts = attributes.{$base_field}.split(':');\n\t\t\t\t\t\tif (parts.length < 2) return attributes.{$base_field};\n\t\t\t\t\t\tconst hours = parseInt(parts[0], 10);\n\t\t\t\t\t\tconst minutes = parseInt(parts[1], 10);\n\t\t\t\t\t\tconst seconds = parts.length > 2 ? parseInt(parts[2], 10) : 0;\n\t\t\t\t\t\tif (isNaN(hours) || isNaN(minutes)) return attributes.{$base_field};\n\t\t\t\t\t\tconst formatMap = {\n\t\t\t\t\t\t\t'HH': String(hours).padStart(2, '0'),\n\t\t\t\t\t\t\t'mm': String(minutes).padStart(2, '0'),\n\t\t\t\t\t\t\t'ss': String(seconds).padStart(2, '0'),\n\t\t\t\t\t\t\t'h': String(hours % 12 || 12),\n\t\t\t\t\t\t\t'A': hours >= 12 ? 'PM' : 'AM'\n\t\t\t\t\t\t};";
                } else {
                    // Date picker or datetime picker - parse date.
                    $format_function .= "\n\t\t\t\t\t\tconst date = new Date(attributes.{$base_field});\n\t\t\t\t\t\tif (isNaN(date.getTime())) return attributes.{$base_field};\n\t\t\t\t\t\tconst formatMap = {\n\t\t\t\t\t\t\t'YYYY': date.getFullYear(),\n\t\t\t\t\t\t\t'MM': String(date.getMonth() + 1).padStart(2, '0'),\n\t\t\t\t\t\t\t'DD': String(date.getDate()).padStart(2, '0'),\n\t\t\t\t\t\t\t'HH': String(date.getHours()).padStart(2, '0'),\n\t\t\t\t\t\t\t'mm': String(date.getMinutes()).padStart(2, '0'),\n\t\t\t\t\t\t\t'ss': String(date.getSeconds()).padStart(2, '0'),\n\t\t\t\t\t\t\t'h': String(date.getHours() % 12 || 12),\n\t\t\t\t\t\t\t'A': date.getHours() >= 12 ? 'PM' : 'AM',\n\t\t\t\t\t\t\t'MMMM': date.toLocaleDateString('en-US', { month: 'long' })\n\t\t\t\t\t\t};";
                }
                $format_function .= "\n\t\t\t\t\t\tlet formatted = '{$js_format}';\n\t\t\t\t\t\tObject.keys(formatMap).forEach(token => {\n\t\t\t\t\t\t\tformatted = formatted.replace(new RegExp(token, 'g'), formatMap[token]);\n\t\t\t\t\t\t});\n\t\t\t\t\t\treturn formatted;\n\t\t\t\t\t} catch (e) {\n\t\t\t\t\t\treturn attributes.{$base_field};\n\t\t\t\t\t}\n\t\t\t\t})()";
                return $format_function;
            }
        }
        // Check if path contains optional chaining marker (?).
        if ( strpos( $path, '?' ) !== false ) {
            // Already has optional chaining - just prepend attributes.
            return 'attributes.' . $path;
        }
        // Check if path contains dots (nested property access).
        if ( strpos( $path, '.' ) !== false ) {
            // Split by dots and add optional chaining.
            $parts = explode( '.', $path );
            $first = array_shift( $parts );
            // Build path with optional chaining.
            $js_path = 'attributes.' . $first;
            foreach ( $parts as $part ) {
                $js_path .= '?.' . $part;
            }
            return $js_path;
        }
        // Simple attribute access.
        return 'attributes.' . $path;
    }

    /**
     * Convert CSS style string to JavaScript style object.
     *
     * Converts "background-color:{{color}}" to { backgroundColor: attributes.color }
     *
     * @param string $css_string CSS style string.
     * @return string JavaScript object string.
     */
    private function convert_style_to_js_object( $css_string ) {
        // Parse CSS declarations.
        $declarations = array_filter( array_map( 'trim', explode( ';', $css_string ) ) );
        $style_props = array();
        foreach ( $declarations as $declaration ) {
            // Split property:value.
            $parts = array_map( 'trim', explode( ':', $declaration, 2 ) );
            if ( count( $parts ) !== 2 ) {
                continue;
            }
            list( $property, $value ) = $parts;
            // Convert kebab-case to camelCase (e.g., background-color -> backgroundColor).
            $camel_case_property = preg_replace_callback( '/-([a-z])/', function ( $matches ) {
                return strtoupper( $matches[1] );
            }, $property );
            // Handle placeholders in value.
            if ( preg_match( '/^\\{\\{([\\w\\.\\?]+)\\}\\}$/', $value, $match ) ) {
                // Entire value is a placeholder.
                $js_path = $this->convert_to_js_optional_chaining( $match[1] );
                $style_props[] = "{$camel_case_property}: {$js_path}";
            } elseif ( preg_match_all( '/\\{\\{([\\w\\.\\?]+)\\}\\}/', $value, $matches ) ) {
                // Value contains placeholders - use string concatenation.
                $js_value = $value;
                foreach ( $matches[1] as $attr_name ) {
                    $js_path = $this->convert_to_js_optional_chaining( $attr_name );
                    $js_value = str_replace( '{{' . $attr_name . '}}', '\' + ' . $js_path . ' + \'', $js_value );
                }
                // Clean up concatenation.
                $js_value = preg_replace( "/^'' \\+ /", '', $js_value );
                $js_value = preg_replace( "/ \\+ ''\$/", '', $js_value );
                $style_props[] = "{$camel_case_property}: '" . $js_value . "'";
            } else {
                // Plain value.
                $style_props[] = "{$camel_case_property}: '" . esc_js( $value ) . "'";
            }
        }
        return '{ ' . implode( ', ', $style_props ) . ' }';
    }

    /**
     * Fill template with replacements.
     *
     * @param string $template Template content.
     * @param array  $replacements Array of search => replace pairs.
     * @return string Filled template.
     */
    public function fill_template( $template, $replacements ) {
        // Debug: Log template processing
        Debug_Logger::log( 'WPBS fill_template - Input template length: ' . strlen( $template ) );
        Debug_Logger::log( 'WPBS fill_template - Input template newlines: ' . substr_count( $template, "\n" ) );
        $result = str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
        Debug_Logger::log( 'WPBS fill_template - Output template length: ' . strlen( $result ) );
        Debug_Logger::log( 'WPBS fill_template - Output template newlines: ' . substr_count( $result, "\n" ) );
        return $result;
    }

    /**
     * Create block directory structure.
     *
     * @param string $block_dir Block directory.
     * @param array  $schema Block schema.
     * @return bool Success status.
     */
    public function create_block_structure( $block_dir, $schema ) {
        // Check if directory exists and overwrite is false.
        if ( file_exists( $block_dir ) && empty( $schema['output']['overwrite'] ) ) {
            return false;
        }
        // Create directory.
        return wp_mkdir_p( $block_dir );
    }

    /**
     * Get default output path.
     *
     * @return string Default output path.
     */
    private function get_default_output_path() {
        return \trailingslashit( wpbs_get_output_directory() );
    }

    /**
     * Write content to file.
     *
     * @param string $file_path File path.
     * @param string $content File content.
     * @return bool Success status.
     */
    private function write_file( $file_path, $content ) {
        // Ensure directory exists.
        $dir = dirname( $file_path );
        if ( !file_exists( $dir ) ) {
            wp_mkdir_p( $dir );
        }
        $fs = Filesystem_Helper::instance();
        return $fs->write_file( $file_path, $content );
    }

    /**
     * Calculate checksums for generated files.
     *
     * @param string $block_dir Block directory.
     * @param array  $files_generated List of generated file names.
     * @return array Checksums array keyed by filename.
     */
    private function calculate_file_checksums( $block_dir, $files_generated ) {
        $sync_manager = Sync_Manager::instance();
        $checksums = array();
        foreach ( $files_generated as $file_name ) {
            $file_path = trailingslashit( $block_dir ) . $file_name;
            if ( file_exists( $file_path ) ) {
                $checksums[$file_name] = $sync_manager->calculate_checksum( $file_path );
            }
        }
        return $checksums;
    }

    /**
     * Generate template preview without writing to file.
     *
     * @param array $schema Block schema.
     * @return string|false Generated template or false on failure.
     * @throws \InvalidArgumentException If schema is invalid or missing required fields.
     * @throws \Exception If template generation fails.
     */
    public function generate_template_preview( $schema ) {
        // Validate schema structure.
        if ( empty( $schema ) || !is_array( $schema ) ) {
            throw new \InvalidArgumentException(esc_html__( 'Invalid schema: Schema must be a non-empty array.', 'wpbits-block-studio' ));
        }
        // Validate required block configuration.
        if ( empty( $schema['block'] ) || !is_array( $schema['block'] ) ) {
            throw new \InvalidArgumentException(esc_html__( 'Invalid schema: Block configuration is required.', 'wpbits-block-studio' ));
        }
        // Validate required block fields.
        $required_fields = array('namespace', 'slug', 'title');
        foreach ( $required_fields as $field ) {
            if ( !isset( $schema['block'][$field] ) || '' === $schema['block'][$field] ) {
                throw new \InvalidArgumentException(sprintf( 
                    /* translators: %1$s: field name */
                    esc_html__( 'Invalid schema: Block %1$s is required.', 'wpbits-block-studio' ),
                    esc_html( $field )
                 ));
            }
        }
        // Validate isDynamic field.
        if ( !isset( $schema['block']['isDynamic'] ) ) {
            throw new \InvalidArgumentException(esc_html__( 'Invalid schema: Block isDynamic property is required.', 'wpbits-block-studio' ));
        }
        // Validate attributes if present.
        if ( isset( $schema['attributes'] ) && !is_array( $schema['attributes'] ) ) {
            throw new \InvalidArgumentException(esc_html__( 'Invalid schema: Attributes must be an array.', 'wpbits-block-studio' ));
        }
        $is_dynamic = (bool) $schema['block']['isDynamic'];
        try {
            if ( $is_dynamic ) {
                return $this->generate_dynamic_template_preview( $schema );
            } else {
                // Static blocks now use the same unified Twig template as dynamic blocks
                // The Twig template will be converted to JavaScript at build time
                return $this->generate_dynamic_template_preview( $schema );
            }
        } catch ( \Exception $e ) {
            throw $e;
        }
    }

    /**
     * Generate dynamic block template preview.
     *
     * @param array $schema Block schema.
     * @return string|false Generated PHP template or false on failure.
     * @throws \Exception If template generation fails.
     */
    private function generate_dynamic_template_preview( $schema ) {
        try {
            // Always generate fresh Twig template from the bundled template file - ignore any saved template.
            // The "Auto Generate Template" button should always create a new template.
            $template = $this->template_manager->get_template( 'template.twig' );
            // Validate template was loaded.
            if ( empty( $template ) ) {
                throw new \Exception(__( 'Failed to load Twig template file.', 'wpbits-block-studio' ));
            }
            $attributes = $schema['attributes'] ?? array();
            $inner_blocks_config = array();
            $has_inner_blocks = false;
            // Generate Twig attribute examples based on actual attributes.
            $attribute_examples = $this->generate_twig_attribute_examples( $attributes );
            // Build replacements.
            $replacements = array(
                '{{BLOCK_NAMESPACE}}'    => $schema['block']['namespace'] ?? 'custom',
                '{{BLOCK_SLUG}}'         => $schema['block']['slug'] ?? 'block',
                '{{ATTRIBUTE_EXAMPLES}}' => $attribute_examples,
            );
            $final_template = $this->fill_template( $template, $replacements );
            // Debug: Log template generation
            Debug_Logger::log( 'WPBS generate_dynamic_template_preview - Final template length: ' . strlen( $final_template ) );
            Debug_Logger::log( 'WPBS generate_dynamic_template_preview - Final template newlines: ' . substr_count( $final_template, "\n" ) );
            Debug_Logger::log( 'WPBS generate_dynamic_template_preview - Final template tabs: ' . substr_count( $final_template, "\t" ) );
            Debug_Logger::log( 'WPBS generate_dynamic_template_preview - Attribute examples: ' . $attribute_examples );
            // Validate final template.
            if ( empty( $final_template ) ) {
                throw new \Exception(__( 'Template generation produced empty result.', 'wpbits-block-studio' ));
            }
            return $final_template;
        } catch ( \Exception $e ) {
            return false;
        }
    }

    /**
     * Generate static block template preview.
     *
     * @param array $schema Block schema.
     * @return string|false Generated HTML template or false on failure.
     * @throws \Exception If template generation fails.
     */
    private function generate_static_template_preview( $schema ) {
        try {
            $attributes = $schema['attributes'] ?? array();
            $has_inner_blocks = false;
            // Validate namespace and slug.
            if ( empty( $schema['block']['namespace'] ) || empty( $schema['block']['slug'] ) ) {
                throw new \Exception(__( 'Block namespace and slug are required.', 'wpbits-block-studio' ));
            }
            $namespace = $schema['block']['namespace'];
            $slug = $schema['block']['slug'];
            $html = '<div class="wp-block-' . esc_attr( $namespace ) . '-' . esc_attr( $slug ) . '">' . "\n";
            // Generate placeholder code for each attribute.
            foreach ( $attributes as $key => $attr ) {
                $control_type = $attr['control'] ?? 'text';
                $label = $attr['label'] ?? ucfirst( $key );
                $html .= "\t<!-- {$label} -->\n";
                switch ( $control_type ) {
                    case 'toggle':
                        $html .= "\t{{#if {$key}}}\n";
                        $html .= "\t\t<div class=\"{$key}-enabled\">\n";
                        $html .= "\t\t\t<!-- Content when {$key} is enabled -->\n";
                        $html .= "\t\t</div>\n";
                        $html .= "\t{{/if}}\n\n";
                        break;
                    case 'image':
                        $html .= "\t{{#if {$key}Url}}\n";
                        $html .= "\t\t<img src=\"{{{$key}Url}}\" alt=\"{{{$key}Alt}}\" />\n";
                        $html .= "\t{{/if}}\n\n";
                        break;
                    case 'color':
                        $html .= "\t<div style=\"color: {{{$key}}}\">\n";
                        $html .= "\t\t<!-- Content with {$key} color -->\n";
                        $html .= "\t\tContent styled with {{{$key}}}\n";
                        $html .= "\t</div>\n\n";
                        break;
                    case 'textarea':
                        $html .= "\t<div class=\"{$key}\">\n";
                        $html .= "\t\t{{{$key}}}\n";
                        $html .= "\t</div>\n\n";
                        break;
                    case 'number':
                    case 'range':
                    case 'radio':
                    case 'select':
                        $html .= "\t<div class=\"{$key}\">\n";
                        $html .= "\t\t{{{$key}}}\n";
                        $html .= "\t</div>\n\n";
                        break;
                    case 'combobox':
                    case 'checkbox':
                    case 'multi-select':
                        $html .= "\t<ul class=\"{$key}\">\n";
                        $html .= "\t{{#each {$key}}}\n";
                        $html .= "\t\t<li class=\"{$key}-item\">{{this}}</li>\n";
                        $html .= "\t{{/each}}\n";
                        $html .= "\t</ul>\n\n";
                        break;
                    case 'date-picker':
                    case 'datetime-picker':
                    case 'time-picker':
                        $html .= "\t<div class=\"{$key}\">\n";
                        $html .= "\t\t<!-- Format date/time as needed: {{{$key}}} -->\n";
                        $html .= "\t\t{{{$key}}}\n";
                        $html .= "\t</div>\n\n";
                        break;
                    case 'unit':
                        $html .= "\t<div class=\"{$key}\">\n";
                        $html .= "\t\t<!-- Unit value {$key} unit value. -->\n";
                        $html .= "\t\t<p>Unit value: <code>{{{$key}}}</code> </p>\n";
                        $html .= "\t</div>\n\n";
                        break;
                    case 'link':
                        $html .= "\t<!-- Link: {$label}. -->\n";
                        $html .= "\t{{#if {$key}.url}}\n";
                        $html .= "\t\t<a href=\"{{{$key}.url}}\"\n";
                        $html .= "\t\t   {{#if {$key}.title}}title=\"{{{$key}.title}}\"{{/if}}\n";
                        $html .= "\t\t   {{#if {$key}.opensInNewTab}}target=\"_blank\" rel=\"noopener noreferrer\"{{/if}}>\n";
                        $html .= "\t\t\t{$label}\n";
                        $html .= "\t\t</a>\n";
                        $html .= "\t{{/if}}\n\n";
                        break;
                    case 'text':
                    default:
                        $html .= "\t<p>{{{$key}}}</p>\n\n";
                        break;
                }
            }
            $html .= '</div>';
            // Validate generated HTML.
            if ( empty( $html ) ) {
                throw new \Exception(__( 'Template generation produced empty result.', 'wpbits-block-studio' ));
            }
            // Success.
            return $html;
        } catch ( \Exception $e ) {
            return false;
        }
    }

    /**
     * Convert JavaScript date format to PHP date format.
     *
     * @param string $js_format JavaScript format string (e.g., 'MM/DD/YYYY').
     * @return string PHP date format string (e.g., 'm/d/Y').
     */
    private function convert_js_format_to_php( $js_format ) {
        // Mapping of JavaScript format tokens to PHP format tokens.
        $format_map = array(
            'YYYY' => 'Y',
            'MM'   => 'm',
            'DD'   => 'd',
            'HH'   => 'H',
            'mm'   => 'i',
            'ss'   => 's',
            'h'    => 'g',
            'A'    => 'A',
            'MMMM' => 'F',
        );
        $php_format = $js_format;
        // Replace JavaScript tokens with PHP tokens.
        // Process longer tokens first to avoid conflicts (YYYY before MM, etc.).
        $tokens = array(
            'YYYY',
            'MMMM',
            'MM',
            'DD',
            'HH',
            'mm',
            'ss',
            'h',
            'A'
        );
        foreach ( $tokens as $js_token ) {
            if ( isset( $format_map[$js_token] ) ) {
                $php_format = str_replace( $js_token, $format_map[$js_token], $php_format );
            }
        }
        return $php_format;
    }

    /**
     * Validate unified Twig template system integration.
     *
     * Checks if all required components are available and properly integrated.
     *
     * @return array Validation results with status and details.
     */
    public function validate_twig_integration() {
        $validation_results = array(
            'overall_status' => 'success',
            'components'     => array(),
            'errors'         => array(),
            'warnings'       => array(),
        );
        // Check core Twig converter classes
        $required_classes = array(
            'Twig_To_JS_Converter'      => 'WPBitsBlockStudio\\Twig_To_JS_Converter',
            'JavaScript_Code_Generator' => 'WPBitsBlockStudio\\JavaScript_Code_Generator',
            'Twig_Template_Parser'      => 'WPBitsBlockStudio\\Twig_Template_Parser',
        );
        foreach ( $required_classes as $component => $class_name ) {
            // Force autoloader to attempt loading the class
            if ( class_exists( $class_name, true ) ) {
                $validation_results['components'][$component] = array(
                    'status' => 'available',
                    'class'  => $class_name,
                );
            } else {
                $validation_results['components'][$component] = array(
                    'status' => 'missing',
                    'class'  => $class_name,
                );
                $validation_results['errors'][] = "Required class {$class_name} not found";
                $validation_results['overall_status'] = 'error';
            }
        }
        // Check template text files.
        $template_files = array(
            'template.twig.txt' => WPBS_PLUGIN_DIR . 'templates/block-stubs/template.twig.txt',
        );
        foreach ( $template_files as $template_name => $template_path ) {
            if ( file_exists( $template_path ) ) {
                $validation_results['components'][$template_name] = array(
                    'status' => 'available',
                    'path'   => $template_path,
                );
            } else {
                $validation_results['components'][$template_name] = array(
                    'status' => 'missing',
                    'path'   => $template_path,
                );
                $validation_results['warnings'][] = "Template file {$template_name} not found at {$template_path}";
            }
        }
        // Check if Twig rendering engine is available for dynamic blocks
        if ( class_exists( 'WPBitsBlockStudio\\Twig_Render_Engine' ) ) {
            $validation_results['components']['Twig_Render_Engine'] = array(
                'status' => 'available',
                'class'  => 'WPBitsBlockStudio\\Twig_Render_Engine',
            );
        } else {
            $validation_results['warnings'][] = 'Twig_Render_Engine not available - dynamic block Twig rendering may not work';
        }
        return $validation_results;
    }

    /**
     * Get unified Twig template system status.
     *
     * Provides a comprehensive status report of the unified Twig template system.
     *
     * @return array Status report with integration details.
     */
    public function get_twig_system_status() {
        $validation = $this->validate_twig_integration();
        $status = array(
            'system_ready' => $validation['overall_status'] === 'success',
            'validation'   => $validation,
            'features'     => array(
                'static_block_twig'  => class_exists( 'WPBitsBlockStudio\\Twig_To_JS_Converter' ),
                'dynamic_block_twig' => class_exists( 'WPBitsBlockStudio\\Twig_Render_Engine' ),
                'unified_templates'  => true,
            ),
            'statistics'   => $this->get_twig_usage_statistics(),
        );
        return $status;
    }

    /**
     * Get Twig template usage statistics.
     *
     * Returns statistics about block template usage. All blocks are now
     * treated as Twig blocks since legacy template support has been removed.
     *
     * @return array {
     *     Usage statistics.
     *
     *     @type int $total_blocks Total number of blocks.
     *     @type int $twig_blocks  Number of blocks using Twig templates.
     * }
     */
    private function get_twig_usage_statistics() {
        $stats = array(
            'total_blocks' => 0,
            'twig_blocks'  => 0,
        );
        // Get all block schemas
        $block_manager = Block_Manager::instance();
        $schemas = $block_manager->get_all_block_schemas();
        $stats['total_blocks'] = count( $schemas );
        $stats['twig_blocks'] = $stats['total_blocks'];
        return $stats;
    }

    /**
     * Ensure proper error handling and fallback mechanisms.
     *
     * Validates that all error handling paths are properly configured.
     *
     * @param array  $schema Block schema.
     * @param string $block_dir Block directory.
     * @return array Error handling validation results.
     */
    private function validate_error_handling( $schema, $block_dir ) {
        $validation = array(
            'fallback_ready'  => true,
            'error_paths'     => array(),
            'recommendations' => array(),
        );
        // Check if Twig converter classes are available
        $required_classes = array('WPBitsBlockStudio\\Twig_To_JS_Converter', 'WPBitsBlockStudio\\JavaScript_Code_Generator', 'WPBitsBlockStudio\\Twig_Template_Parser');
        foreach ( $required_classes as $class_name ) {
            if ( !class_exists( $class_name ) ) {
                $validation['fallback_ready'] = false;
                $validation['error_paths'][] = "Required class {$class_name} not available";
            }
        }
        return $validation;
    }

    /**
     * Generate comprehensive system test for unified Twig templates.
     *
     * Creates a test block to validate the entire unified Twig template system.
     *
     * @return array Test results.
     */
    public function run_integration_test() {
        $test_results = array(
            'overall_status' => 'success',
            'tests'          => array(),
            'errors'         => array(),
            'performance'    => array(),
        );
        // Test 1: System validation
        $validation_start = microtime( true );
        $validation = $this->validate_twig_integration();
        $validation_time = microtime( true ) - $validation_start;
        $test_results['tests']['system_validation'] = array(
            'status'   => $validation['overall_status'],
            'duration' => $validation_time,
            'details'  => $validation,
        );
        if ( $validation['overall_status'] !== 'success' ) {
            $test_results['overall_status'] = 'error';
            $test_results['errors'] = array_merge( $test_results['errors'], $validation['errors'] );
        }
        // Test 2: Template conversion test (if system is ready)
        if ( $validation['overall_status'] === 'success' ) {
            $conversion_test = $this->test_template_conversion();
            $test_results['tests']['template_conversion'] = $conversion_test;
            if ( $conversion_test['status'] !== 'success' ) {
                $test_results['overall_status'] = 'error';
                $test_results['errors'][] = 'Template conversion test failed: ' . $conversion_test['error'];
            }
        }
        // Performance summary
        $test_results['performance']['total_duration'] = array_sum( array_column( $test_results['tests'], 'duration' ) );
        return $test_results;
    }

    /**
     * Test template conversion functionality.
     *
     * @return array Test results.
     */
    private function test_template_conversion() {
        $test_start = microtime( true );
        try {
            // Create a simple test template
            $test_template = '<div class="test-block">{{ title|esc_html }}</div>';
            $test_attributes = array(
                'title' => array(
                    'type'    => 'string',
                    'control' => 'text',
                    'label'   => 'Title',
                    'default' => 'Test Title',
                ),
            );
            // Test conversion
            $twig_converter = Twig_To_JS_Converter::instance();
            $result = $twig_converter->convert_template( $test_template, $test_attributes );
            $test_duration = microtime( true ) - $test_start;
            if ( $result['success'] ) {
                return array(
                    'status'   => 'success',
                    'duration' => $test_duration,
                    'details'  => array(
                        'template_length'   => strlen( $test_template ),
                        'javascript_length' => strlen( $result['javascript'] ),
                        'conversion_ratio'  => strlen( $result['javascript'] ) / strlen( $test_template ),
                    ),
                );
            } else {
                return array(
                    'status'   => 'error',
                    'duration' => $test_duration,
                    'error'    => $result['error'] ?? 'Unknown conversion error',
                );
            }
        } catch ( \Exception $e ) {
            return array(
                'status'   => 'error',
                'duration' => microtime( true ) - $test_start,
                'error'    => $e->getMessage(),
            );
        }
    }

    /**
     * Fix JavaScript syntax issues that may occur from template processing.
     *
     * @param string $content JavaScript content.
     * @return string Fixed JavaScript content.
     */
    private function fix_javascript_syntax_issues( $content ) {
        // Check if the problematic pattern exists at all
        $has_problematic_pattern = strpos( $content, '})(attributes),el(\'div\', { className: \'wp-block-' ) !== false;
        // Fix the most critical issue: edit function duplication pattern
        // Use a line-by-line approach since regex is having trouble with the complex multiline pattern
        $lines = explode( "\n", $content );
        $fixed_lines = array();
        $i = 0;
        $fixes_applied = 0;
        while ( $i < count( $lines ) ) {
            $line = $lines[$i];
            // Look for the problematic pattern: })(attributes),el('div', { className: 'wp-block-...
            if ( strpos( $line, '})(attributes),el(\'div\', { className: \'wp-block-' ) !== false ) {
                // Found the start of the problematic section
                // Replace the problematic part and skip the duplicate content
                $fixed_line = preg_replace( '/,el\\(\'div\',\\s*\\{\\s*className:\\s*\'wp-block-[^\']+\'\\s*\\},.*$/', '', $line );
                $fixed_lines[] = $fixed_line;
                ++$fixes_applied;
                // Skip the next line(s) that contain the duplicate content
                ++$i;
                while ( $i < count( $lines ) ) {
                    $next_line = $lines[$i];
                    // Look for the end of the duplicate section
                    if ( strpos( $next_line, '})(attributes)' ) !== false && strpos( $next_line, ')' ) !== false && strpos( $next_line, 'function(attributes)' ) !== false ) {
                        // Skip this line (it's the duplicate content) and the closing parenthesis
                        ++$i;
                        if ( $i < count( $lines ) && trim( $lines[$i] ) === ')' ) {
                            ++$i;
                            // Skip the closing parenthesis line too
                        }
                        break;
                    }
                    ++$i;
                }
            } else {
                // Normal line, keep it
                $fixed_lines[] = $line;
                ++$i;
            }
        }
        $content = implode( "\n", $fixed_lines );
        // If no line-by-line fixes were applied but we know the pattern exists, try a different approach
        if ( $fixes_applied === 0 && $has_problematic_pattern ) {
            // Try multiple regex patterns
            $patterns = array('/\\}\\)\\(attributes\\),el\\(\'div\',\\s*\\{\\s*className:\\s*\'wp-block-[^\']+\'\\s*\\},\\s*\\(function\\(attributes\\)[^}]*\\}\\)\\(attributes\\)\\s*\\)/s', '/\\}\\)\\(attributes\\),el\\(\'div\',\\s*\\{\\s*className:\\s*\'wp-block-[^\']+\'\\s*\\},.*?\\}\\)\\(attributes\\)\\s*\\)/s');
            foreach ( $patterns as $pattern ) {
                if ( preg_match( $pattern, $content ) ) {
                    $content = preg_replace( $pattern, '})(attributes)', $content );
                    ++$fixes_applied;
                    break;
                }
            }
        }
        // Fix the save function duplication pattern: })(attributes)(function(attributes)...})(attributes)
        if ( strpos( $content, '})(attributes)(function(attributes)' ) !== false ) {
            $content = preg_replace( '/\\}\\)\\(attributes\\)\\(function\\(attributes\\)\\s*\\{.*?\\}\\)\\(attributes\\)/s', '})(attributes)', $content );
        }
        // Fix missing commas after function calls
        $content = preg_replace( '/\\}\\)\\(attributes\\)(\\s*)el\\(/', '})(attributes),$1el(', $content );
        // Fix missing commas after closing parentheses and brackets
        $content = preg_replace( '/\\}\\)\\)(\\s*)el\\(/', '})),$1el(', $content );
        $content = preg_replace( '/\\}\\)\\)(\\s*)\\)(\\s*),/', '}))$1),$2', $content );
        // Fix missing commas in control panels
        $content = preg_replace( '/\\}\\)\\)(\\s*)\\)(\\s*),/', '}))$1),$2', $content );
        // Fix trailing commas before closing parentheses
        $content = preg_replace( '/,(\\s*)\\)(\\s*);/', '$1)$2;', $content );
        return $content;
    }

}
