<?php

/**
 * File Parser Class
 *
 * Parses block files and converts them to database schema format.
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
 * File Parser class.
 */
class File_Parser {
    use Traits\Singleton;
    /**
     * Initialize the class.
     */
    protected function init() {
        // Hook into WordPress init if needed.
    }

    /**
     * Parse block directory and extract schema.
     *
     * @param string $block_dir Block directory path.
     * @return array Parsed schema or error.
     */
    public function parse_block_directory( $block_dir, $block_id = null ) {
        // Validate directory exists.
        if ( !is_dir( $block_dir ) ) {
            return array(
                'success' => false,
                'message' => __( 'Block directory does not exist.', 'wpbits-block-studio' ),
            );
        }
        // Check if block.json exists.
        $fs = Filesystem_Helper::instance();
        $block_json_path = trailingslashit( $block_dir ) . 'block.json';
        if ( !$fs->exists( $block_json_path ) ) {
            return array(
                'success' => false,
                'message' => __( 'block.json file not found in directory.', 'wpbits-block-studio' ),
            );
        }
        // Parse block.json.
        $block_json_result = $this->parse_block_json( $block_json_path );
        if ( !$block_json_result['success'] ) {
            return $block_json_result;
        }
        $block_json = $block_json_result['data'];
        // Validate block.json structure.
        $validation_result = $this->validate_block_json( $block_json, $block_id );
        if ( !$validation_result['success'] ) {
            return $validation_result;
        }
        // Convert block.json to database schema format.
        $schema = $this->convert_to_schema( $block_json, $block_dir );
        // Track which files were read.
        $files_read = array('block.json');
        $is_dynamic = $schema['block']['isDynamic'] ?? false;
        if ( $fs->exists( trailingslashit( $block_dir ) . 'icon.svg' ) ) {
            $files_read[] = 'icon.svg';
        }
        return array(
            'success'    => true,
            'data'       => $schema,
            'files_read' => $files_read,
        );
    }

    /**
     * Parse block.json file.
     *
     * @param string $file_path Path to block.json.
     * @return array Parsed block.json data.
     */
    private function parse_block_json( $file_path ) {
        // Read file content.
        $content = $this->read_file( $file_path );
        if ( false === $content ) {
            return array(
                'success' => false,
                'message' => __( 'Failed to read block.json file.', 'wpbits-block-studio' ),
            );
        }
        // Find the start of the actual JSON object/array (skip comments/whitespace/BOMs).
        $obj_pos = strpos( $content, '{' );
        $arr_pos = strpos( $content, '[' );
        if ( false !== $obj_pos || false !== $arr_pos ) {
            $start_pos = ( false !== $obj_pos && (false === $arr_pos || $obj_pos < $arr_pos) ? $obj_pos : $arr_pos );
            $content = substr( $content, $start_pos );
        }
        // Parse JSON.
        $data = json_decode( $content, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return array(
                'success' => false,
                'message' => sprintf( 
                    /* translators: "block.json" is a WordPress block metadata file name and should not be translated. %1$s: JSON error message */
                    __( 'Invalid JSON in block.json: %1$s', 'wpbits-block-studio' ),
                    json_last_error_msg()
                 ),
            );
        }
        return array(
            'success' => true,
            'data'    => $data,
        );
    }

    /**
     * Read file content.
     *
     * @param string $file_path File path.
     * @return string|false File content or false on failure.
     */
    private function read_file( $file_path ) {
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $file_path ) ) {
            return false;
        }
        return $fs->read_file( $file_path );
    }

    /**
     * Validate block.json structure.
     *
     * @param array $block_json Parsed block.json data.
     * @return array Validation result.
     */
    private function validate_block_json( $block_json, $block_id = null ) {
        $errors = array();
        // Validate required WordPress block.json fields.
        if ( empty( $block_json['name'] ) ) {
            /* translators: "block.json" is a WordPress block metadata file name and should not be translated */
            $errors['name'] = __( 'Block name is required in block.json.', 'wpbits-block-studio' );
        } elseif ( !preg_match( '/^[a-z][a-z0-9-]*\\/[a-z][a-z0-9-]*$/', $block_json['name'] ) ) {
            $errors['name'] = __( 'Block name must follow the format "namespace/slug".', 'wpbits-block-studio' );
        }
        if ( empty( $block_json['title'] ) ) {
            /* translators: "block.json" is a WordPress block metadata file name and should not be translated */
            $errors['title'] = __( 'Block title is required in block.json.', 'wpbits-block-studio' );
        }
        // Validate wpbs namespace if present.
        $wpbs_namespace_data = $block_json['wpbs'] ?? $block_json['wpbs'] ?? null;
        if ( $wpbs_namespace_data ) {
            $wpbs_errors = $this->validate_wpbs_namespace( $wpbs_namespace_data );
            if ( !empty( $wpbs_errors ) ) {
                $errors = array_merge( $errors, $wpbs_errors );
            }
        }
        // Validate attributes if present.
        if ( isset( $block_json['attributes'] ) ) {
            $attr_errors = $this->validate_attributes( $block_json['attributes'] );
            if ( !empty( $attr_errors ) ) {
                $errors = array_merge( $errors, $attr_errors );
            }
        }
        // Use existing JSON_Handler for comprehensive validation.
        $json_handler = JSON_Handler::instance();
        // Convert block.json to schema format for validation.
        $temp_schema = $this->convert_block_json_to_temp_schema( $block_json );
        // Add block_id to temp_schema for duplicate check exclusion.
        if ( $block_id ) {
            $temp_schema['id'] = $block_id;
        }
        $validation = $json_handler->validate_schema( $temp_schema );
        if ( !$validation['success'] ) {
            $errors = array_merge( $errors, $validation['errors'] );
        }
        if ( !empty( $errors ) ) {
            return array(
                'success' => false,
                'message' => __( 'block.json validation failed.', 'wpbits-block-studio' ),
                'errors'  => $errors,
            );
        }
        return array(
            'success' => true,
        );
    }

    /**
     * Validate wpbs namespace structure.
     *
     * @param array $wpbs WPBitsBlockStudio namespace data.
     * @return array Array of validation errors.
     */
    private function validate_wpbs_namespace( $wpbs ) {
        $errors = array();
        // Validate isDynamic.
        if ( isset( $wpbs['isDynamic'] ) && !is_bool( $wpbs['isDynamic'] ) ) {
            $errors['wpbs_isDynamic'] = __( 'wpbs.isDynamic must be a boolean.', 'wpbits-block-studio' );
        }
        // Validate locationRules.
        if ( isset( $wpbs['locationRules'] ) ) {
            if ( !is_array( $wpbs['locationRules'] ) ) {
                $errors['wpbs_locationRules'] = __( 'wpbs.locationRules must be an object.', 'wpbits-block-studio' );
            } elseif ( isset( $wpbs['locationRules']['enabled'] ) && !is_bool( $wpbs['locationRules']['enabled'] ) ) {
                $errors['wpbs_locationRules_enabled'] = __( 'wpbs.locationRules.enabled must be a boolean.', 'wpbits-block-studio' );
            }
        }
        return $errors;
    }

    /**
     * Validate attributes structure.
     *
     * @param array $attributes Attributes data.
     * @return array Array of validation errors.
     */
    private function validate_attributes( $attributes ) {
        $errors = array();
        if ( !is_array( $attributes ) ) {
            $errors['attributes'] = __( 'Attributes must be an object.', 'wpbits-block-studio' );
            return $errors;
        }
        $valid_control_types = array(
            'text',
            'textarea',
            'number',
            'range',
            'select',
            'toggle',
            'color',
            'image',
            'checkbox',
            'combobox',
            'radio',
            'unit',
            'datetime-picker',
            'date-picker',
            'time-picker',
            'multi-select',
            'link'
        );
        foreach ( $attributes as $attr_name => $attr_config ) {
            if ( !is_array( $attr_config ) ) {
                $errors["attribute_{$attr_name}"] = sprintf( 
                    /* translators: %1$s: attribute name */
                    __( 'Attribute "%1$s" configuration must be an object.', 'wpbits-block-studio' ),
                    $attr_name
                 );
                continue;
            }
            // Validate type.
            if ( empty( $attr_config['type'] ) ) {
                $errors["attribute_{$attr_name}_type"] = sprintf( 
                    /* translators: %1$s: attribute name */
                    __( 'Attribute "%1$s" must have a type.', 'wpbits-block-studio' ),
                    $attr_name
                 );
            }
            // Validate wpbs control type if present.
            if ( isset( $attr_config['wpbs']['control'] ) ) {
                $control = $attr_config['wpbs']['control'];
                if ( !in_array( $control, $valid_control_types, true ) ) {
                    $errors["attribute_{$attr_name}_control"] = sprintf( 
                        /* translators: 1: attribute name, 2: control type */
                        __( 'Attribute "%1$s" has invalid control type "%2$s".', 'wpbits-block-studio' ),
                        $attr_name,
                        $control
                     );
                }
            }
            // Validate default value matches type.
            $default_validation = $this->validate_attribute_default_value( $attr_name, $attr_config );
            if ( !empty( $default_validation ) ) {
                $errors = array_merge( $errors, $default_validation );
            }
        }
        return $errors;
    }

    /**
     * Validate attribute default value matches declared type.
     *
     * @param string $attr_name Attribute name.
     * @param array  $attr_config Attribute configuration.
     * @return array Array of validation errors (empty if valid).
     */
    private function validate_attribute_default_value( $attr_name, $attr_config ) {
        $errors = array();
        // Skip if no default value is set.
        if ( !isset( $attr_config['default'] ) ) {
            return $errors;
        }
        $type = $attr_config['type'] ?? 'string';
        $default = $attr_config['default'];
        $control = $attr_config['wpbs']['control'] ?? null;
        // Type-specific validation.
        switch ( $type ) {
            case 'array':
                if ( !is_array( $default ) ) {
                    $control_hint = ( $control ? " (control: {$control})" : '' );
                    $errors["attribute_{$attr_name}_default"] = sprintf( 
                        /* translators: 1: attribute name, 2: control hint */
                        __( 'Attribute "%1$s"%2$s has type "array" but default value is not an array. Use [] for empty array.', 'wpbits-block-studio' ),
                        $attr_name,
                        $control_hint
                     );
                }
                break;
            case 'object':
                if ( !is_array( $default ) || !$this->is_associative_array( $default ) ) {
                    $errors["attribute_{$attr_name}_default"] = sprintf( 
                        /* translators: %1$s: attribute name */
                        __( 'Attribute "%1$s" has type "object" but default value is not an object. Use {} for empty object.', 'wpbits-block-studio' ),
                        $attr_name
                     );
                }
                break;
            case 'number':
            case 'integer':
                if ( !is_numeric( $default ) ) {
                    $errors["attribute_{$attr_name}_default"] = sprintf( 
                        /* translators: 1: attribute name, 2: type */
                        __( 'Attribute "%1$s" has type "%2$s" but default value is not numeric.', 'wpbits-block-studio' ),
                        $attr_name,
                        $type
                     );
                }
                break;
            case 'boolean':
                if ( !is_bool( $default ) ) {
                    $errors["attribute_{$attr_name}_default"] = sprintf( 
                        /* translators: %1$s: attribute name */
                        __( 'Attribute "%1$s" has type "boolean" but default value is not a boolean.', 'wpbits-block-studio' ),
                        $attr_name
                     );
                }
                break;
            case 'string':
                if ( !is_string( $default ) && !is_numeric( $default ) ) {
                    $errors["attribute_{$attr_name}_default"] = sprintf( 
                        /* translators: %1$s: attribute name */
                        __( 'Attribute "%1$s" has type "string" but default value is not a string.', 'wpbits-block-studio' ),
                        $attr_name
                     );
                }
                break;
        }
        // Control-specific validation.
        if ( 'checkbox' === $control || 'multi-select' === $control ) {
            if ( 'array' !== $type ) {
                $errors["attribute_{$attr_name}_type"] = sprintf(
                    /* translators: 1: attribute name, 2: control type, 3: current type */
                    __( 'Attribute "%1$s" uses "%2$s" control which requires type "array", but type is "%3$s".', 'wpbits-block-studio' ),
                    $attr_name,
                    $control,
                    $type
                );
            }
            if ( !is_array( $default ) ) {
                $errors["attribute_{$attr_name}_default"] = sprintf(
                    /* translators: 1: attribute name, 2: control type, 3: actual type */
                    __( 'Attribute "%1$s" uses "%2$s" control which requires an array default value, but got %3$s.', 'wpbits-block-studio' ),
                    $attr_name,
                    $control,
                    gettype( $default )
                );
            }
        }
        return $errors;
    }

    /**
     * Check if array is associative (object-like) vs indexed.
     *
     * @param mixed $arr Value to check.
     * @return bool True if associative array.
     */
    private function is_associative_array( $arr ) {
        if ( !is_array( $arr ) ) {
            return false;
        }
        if ( empty( $arr ) ) {
            return true;
            // Empty array can be object.
        }
        return array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
    }

    /**
     * Convert block.json to temporary schema format for validation.
     *
     * @param array $block_json Parsed block.json data.
     * @return array Temporary schema format.
     */
    private function convert_block_json_to_temp_schema( $block_json ) {
        // Extract namespace and slug from block name.
        $name_parts = explode( '/', $block_json['name'] );
        $namespace = $name_parts[0] ?? '';
        $slug = $name_parts[1] ?? '';
        $schema = array(
            'block'      => array(
                'namespace'   => $namespace,
                'slug'        => $slug,
                'title'       => $block_json['title'] ?? '',
                'description' => $block_json['description'] ?? '',
                'category'    => $block_json['category'] ?? 'widgets',
                'icon'        => $block_json['icon'] ?? 'block-default',
                'keywords'    => $block_json['keywords'] ?? array(),
                'isDynamic'   => $block_json['wpbs']['isDynamic'] ?? false,
                'supports'    => $block_json['supports'] ?? array(),
            ),
            'attributes' => $block_json['attributes'] ?? array(),
            'groups'     => array(),
        );
        // Add locationRules from wpbs namespace if present.
        if ( isset( $block_json['wpbs']['locationRules'] ) ) {
            $schema['locationRules'] = $block_json['wpbs']['locationRules'];
        }
        return $schema;
    }

    /**
     * Convert block.json to database schema format.
     *
     * @param array  $block_json Parsed block.json data.
     * @param string $block_dir Block directory path.
     * @return array Database schema.
     */
    private function convert_to_schema( $block_json, $block_dir ) {
        // Extract namespace and slug from block name.
        $name_parts = explode( '/', $block_json['name'] );
        $namespace = $name_parts[0] ?? '';
        $slug = $name_parts[1] ?? '';
        // Generate block ID.
        $block_id = $namespace . '_' . $slug . '_' . time();
        $block_auto_sync = $block_json['wpbs']['autoSync'] ?? false;
        // Build base schema.
        $schema = array(
            'id'       => $block_id,
            'block'    => array(
                'namespace'   => $namespace,
                'slug'        => $slug,
                'title'       => $block_json['title'] ?? '',
                'description' => $block_json['description'] ?? '',
                'category'    => $block_json['category'] ?? 'widgets',
                'icon'        => $block_json['icon'] ?? 'block-default',
                'keywords'    => $block_json['keywords'] ?? array(),
                'isDynamic'   => $block_json['wpbs']['isDynamic'] ?? false,
                'supports'    => $block_json['supports'] ?? array(),
            ),
            'autoSync' => apply_filters(
                'wpbs_final_auto_sync',
                true,
                $block_auto_sync,
                $block_json,
                $block_dir
            ),
        );
        // Add attributes - flatten wpbs namespace to attribute level.
        $schema['attributes'] = $this->flatten_attributes( $block_json['attributes'] ?? array() );
        // Add locationRules from wpbs namespace.
        $schema['locationRules'] = $block_json['wpbs']['locationRules'] ?? array(
            'enabled'          => false,
            'postTypes'        => array(),
            'excludePostTypes' => array(),
        );
        $schema['template'] = $this->read_template_file( $block_dir );
        // Add output settings.
        $schema['output'] = array(
            'path'          => '',
            'overwrite'     => false,
            'includeReadme' => true,
        );
        // Add timestamps.
        $schema['created_at'] = current_time( 'mysql' );
        $schema['updated_at'] = current_time( 'mysql' );
        // Initialize checksums (will be calculated after import).
        $schema['checksums'] = array();
        // Initialize sync metadata.
        $schema['sync_metadata'] = array(
            'last_generated'   => null,
            'last_checked'     => current_time( 'mysql' ),
            'last_imported'    => current_time( 'mysql' ),
            'last_auto_sync'   => null,
            'auto_sync_error'  => null,
            'generation_count' => 0,
        );
        return $schema;
    }

    /**
     * Flatten attributes by merging wpbs namespace to attribute level.
     *
     * Converts block.json format (with nested wpbs) to database format (flat).
     *
     * @param array $attributes Attributes from block.json.
     * @return array Flattened attributes for database.
     */
    private function flatten_attributes( $attributes ) {
        $flattened = array();
        if ( !is_array( $attributes ) ) {
            return $flattened;
        }
        foreach ( $attributes as $key => $attr ) {
            // Start with the base attribute (type, default).
            $flattened[$key] = array(
                'type'    => $attr['type'] ?? 'string',
                'default' => $attr['default'] ?? '',
            );
            // Merge custom properties from the root.
            // We exclude known standard WordPress keys and internal keys to avoid double merging.
            $exclude_keys = array('type', 'default', 'wpbs');
            foreach ( $attr as $attr_key => $attr_val ) {
                if ( !in_array( $attr_key, $exclude_keys, true ) ) {
                    $flattened[$key][$attr_key] = $attr_val;
                }
            }
            // Merge contents from wpbs namespace.
            if ( isset( $attr['wpbs'] ) && is_array( $attr['wpbs'] ) ) {
                $flattened[$key] = array_merge( $flattened[$key], $attr['wpbs'] );
            }
            // 3. Handle nested array attributes RECURSIVELY.
            if ( isset( $flattened[$key]['attributes'] ) && is_array( $flattened[$key]['attributes'] ) ) {
                $flattened[$key]['attributes'] = $this->flatten_attributes( $flattened[$key]['attributes'] );
            }
        }
        return $flattened;
    }

    /**
     * Read the managed Twig template file.
     *
     * @param string $block_dir Block directory path.
     * @return string Template content.
     */
    private function read_template_file( $block_dir ) {
        $block_dir = trailingslashit( $block_dir );
        // Check for unified Twig template (standard format for all blocks).
        $template_twig = $this->read_file( $block_dir . 'template.twig' );
        if ( false !== $template_twig ) {
            return $template_twig;
        }
        return '';
    }

}
