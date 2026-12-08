<?php

/**
 * JSON Handler Class
 *
 * Handles JSON schema validation, parsing, and storage.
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
 * JSON Handler class.
 */
class JSON_Handler {
    use Traits\Singleton;
    /**
     * Initialize the class.
     */
    protected function init() {
        // Hook into WordPress init if needed.
    }

    /**
     * Validate block schema.
     *
     * @param array $schema Block schema array.
     * @return array Validation result with success status and errors.
     */
    public function validate_schema( $schema ) {
        $errors = array();
        // Validate block section.
        if ( empty( $schema['block'] ) ) {
            $errors['block'] = __( 'Block configuration is required.', 'wpbits-block-studio' );
        } else {
            // Validate required block fields.
            if ( empty( $schema['block']['namespace'] ) ) {
                $errors['namespace'] = __( 'Block namespace is required.', 'wpbits-block-studio' );
            }
            if ( !empty( $schema['block']['namespace'] ) && !$this->validate_namespace( $schema['block']['namespace'] ) ) {
                $errors['namespace'] = __( 'Block namespace must contain only lowercase letters and hyphens.', 'wpbits-block-studio' );
            }
            if ( empty( $schema['block']['slug'] ) ) {
                $errors['slug'] = __( 'Block slug is required.', 'wpbits-block-studio' );
            } elseif ( !$this->validate_slug( $schema['block']['slug'] ) ) {
                $errors['slug'] = __( 'Block slug must contain only lowercase letters and hyphens.', 'wpbits-block-studio' );
            }
            // Check for duplicate namespace/slug combination.
            if ( !empty( $schema['block']['slug'] ) ) {
                $exclude_id = $schema['id'] ?? null;
                $duplicate_check = $this->check_duplicate_slug( $schema['block']['slug'], $exclude_id );
                if ( $duplicate_check['is_duplicate'] ) {
                    $existing = $duplicate_check['existing_block'];
                    $errors['slug_duplicate'] = sprintf(
                        /* translators: 1: slug, 2: existing block title, 3: existing namespace */
                        __( 'A block with slug "%1$s" already exists: "%2$s" (namespace: %3$s). Please use a different slug.', 'wpbits-block-studio' ),
                        $existing['slug'],
                        $existing['title'],
                        $existing['namespace']
                    );
                }
            }
            if ( empty( $schema['block']['title'] ) ) {
                $errors['title'] = __( 'Block title is required.', 'wpbits-block-studio' );
            }
            // Validate category.
            if ( !empty( $schema['block']['category'] ) ) {
                $valid_categories = array(
                    'text',
                    'media',
                    'design',
                    'widgets',
                    'theme',
                    'embed'
                );
                if ( !in_array( $schema['block']['category'], $valid_categories, true ) ) {
                    $errors['category'] = sprintf( 
                        /* translators: %1$s: comma-separated list of valid categories */
                        __( 'Block category must be one of: %1$s', 'wpbits-block-studio' ),
                        implode( ', ', $valid_categories )
                     );
                }
            }
        }
        // Validate attributes if present.
        if ( !empty( $schema['attributes'] ) && is_array( $schema['attributes'] ) ) {
            foreach ( $schema['attributes'] as $key => $attr ) {
                if ( !$this->validate_attribute_key( $key ) ) {
                    $errors["attribute_{$key}"] = sprintf( 
                        /* translators: %1$s: attribute key */
                        __( 'Attribute key "%1$s" is invalid. Use only lowercase letters, numbers, and underscores.', 'wpbits-block-studio' ),
                        $key
                     );
                }
                if ( empty( $attr['type'] ) ) {
                    $errors["attribute_{$key}_type"] = sprintf( 
                        /* translators: %1$s: attribute name */
                        __( 'Attribute "%1$s" must have a type.', 'wpbits-block-studio' ),
                        $key
                     );
                } elseif ( !$this->validate_attribute_type( $attr['type'] ) ) {
                    $errors["attribute_{$key}_type"] = sprintf( 
                        /* translators: %1$s: attribute key */
                        __( 'Attribute "%1$s" has an invalid type.', 'wpbits-block-studio' ),
                        $key
                     );
                }
                $control_type = $attr['control'] ?? 'text';
                if ( !$this->is_supported_control_type( $control_type ) ) {
                    $errors["attribute_{$key}_control"] = sprintf( 
                        /* translators: %1$s: attribute key */
                        __( 'Attribute "%1$s" uses an unsupported control type.', 'wpbits-block-studio' ),
                        $key
                     );
                }
                // Validate group property if present.
                if ( !empty( $attr['group'] ) ) {
                    if ( !$this->validate_group_name( $attr['group'] ) ) {
                        $errors["attribute_{$key}_group"] = sprintf( 
                            /* translators: %1$s: attribute key */
                            __( 'Attribute "%1$s" has an invalid group name. Use only alphanumeric characters, spaces, and hyphens (max 50 characters).', 'wpbits-block-studio' ),
                            $key
                         );
                    }
                }
                // Validate textarea editor property if present.
                if ( !empty( $attr['control'] ) && 'textarea' === $attr['control'] ) {
                    if ( isset( $attr['editor'] ) ) {
                        $valid_editors = array('default', 'tinymce');
                        if ( !in_array( $attr['editor'], $valid_editors, true ) ) {
                            $errors["attribute_{$key}_editor"] = sprintf( 
                                /* translators: 1: invalid editor value, 2: attribute key */
                                __( "Invalid editor value '%1\$s' for textarea control '%2\$s'. Must be 'default' or 'tinymce'.", 'wpbits-block-studio' ),
                                $attr['editor'],
                                $key
                             );
                        }
                    }
                }
            }
        }
        // Validate style settings if present.
        if ( !empty( $schema['style'] ) && is_array( $schema['style'] ) ) {
            if ( !empty( $schema['style']['defaultBackground'] ) && !$this->validate_color( $schema['style']['defaultBackground'] ) ) {
                $errors['style_background'] = __( 'Invalid background color format.', 'wpbits-block-studio' );
            }
            if ( !empty( $schema['style']['defaultTextColor'] ) && !$this->validate_color( $schema['style']['defaultTextColor'] ) ) {
                $errors['style_text_color'] = __( 'Invalid text color format.', 'wpbits-block-studio' );
            }
        }
        // Validate block supports configuration if present.
        if ( !empty( $schema['block']['supports'] ) && is_array( $schema['block']['supports'] ) ) {
            $supports_errors = $this->validate_block_supports( $schema['block']['supports'] );
            if ( !empty( $supports_errors ) ) {
                $errors = array_merge( $errors, $supports_errors );
            }
        }
        // Validate template metadata if present.
        if ( isset( $schema['templateMetadata'] ) ) {
            if ( !is_array( $schema['templateMetadata'] ) ) {
                $errors['templateMetadata'] = __( 'Template metadata must be an object.', 'wpbits-block-studio' );
            } else {
                // Validate version format if present.
                if ( isset( $schema['templateMetadata']['version'] ) && !preg_match( '/^\\d+\\.\\d+\\.\\d+$/', $schema['templateMetadata']['version'] ) ) {
                    $errors['templateMetadata_version'] = __( 'Template version must follow semantic versioning format (e.g., 1.0.0).', 'wpbits-block-studio' );
                }
            }
        }
        // Validate template size if present (max 100KB).
        if ( isset( $schema['template'] ) && is_string( $schema['template'] ) ) {
            $template_size = strlen( $schema['template'] );
            $max_size = 100 * 1024;
            // 100KB.
            if ( $template_size > $max_size ) {
                $errors['template_size'] = sprintf( 
                    /* translators: 1: current size in KB, 2: maximum size in KB */
                    __( 'Template size (%1$s KB) exceeds maximum allowed size of %2$s KB.', 'wpbits-block-studio' ),
                    number_format( $template_size / 1024, 2 ),
                    number_format( $max_size / 1024, 0 )
                 );
            }
        }
        return array(
            'success' => empty( $errors ),
            'errors'  => $errors,
        );
    }

    /**
     * Parse JSON string to schema array.
     *
     * @param string $json_string JSON string.
     * @return array Parse result with success status and data.
     */
    public function parse_schema( $json_string ) {
        if ( empty( $json_string ) ) {
            return array(
                'success' => false,
                'message' => __( 'JSON string is empty.', 'wpbits-block-studio' ),
            );
        }
        $schema = json_decode( $json_string, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return array(
                'success' => false,
                'message' => sprintf( 
                    /* translators: %1$s: JSON error message */
                    __( 'JSON parsing error: %1$s', 'wpbits-block-studio' ),
                    json_last_error_msg()
                 ),
            );
        }
        // Validate the parsed schema.
        $validation = $this->validate_schema( $schema );
        if ( !$validation['success'] ) {
            return array(
                'success' => false,
                'message' => __( 'Schema validation failed.', 'wpbits-block-studio' ),
                'errors'  => $validation['errors'],
            );
        }
        return array(
            'success' => true,
            'data'    => $schema,
        );
    }

    /**
     * Save schema to JSON file.
     *
     * @param array  $schema Schema array.
     * @param string $filename Filename (without extension).
     * @return array Save result with success status and file path.
     */
    public function save_schema_file( $schema, $filename ) {
        // Validate schema first.
        $validation = $this->validate_schema( $schema );
        if ( !$validation['success'] ) {
            return array(
                'success' => false,
                'message' => __( 'Invalid schema. Cannot save.', 'wpbits-block-studio' ),
                'errors'  => $validation['errors'],
            );
        }
        // Get upload directory.
        $upload_dir = wp_upload_dir();
        $schema_dir = trailingslashit( $upload_dir['basedir'] ) . 'wpbits-block-studio/wpbs-schemas';
        // Create directory if it doesn't exist.
        if ( !file_exists( $schema_dir ) ) {
            wp_mkdir_p( $schema_dir );
        }
        // Sanitize filename.
        $filename = sanitize_file_name( $filename );
        $file_path = trailingslashit( $schema_dir ) . $filename . '.json';
        // Convert schema to JSON.
        $json = wp_json_encode( $schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        // Write file using WP_Filesystem.
        $fs = Filesystem_Helper::instance();
        $result = $fs->write_file( $file_path, $json );
        if ( false === $result ) {
            return array(
                'success' => false,
                'message' => __( 'Failed to write schema file.', 'wpbits-block-studio' ),
            );
        }
        return array(
            'success'   => true,
            'message'   => __( 'Schema file saved successfully.', 'wpbits-block-studio' ),
            'file_path' => $file_path,
        );
    }

    /**
     * Load schema from JSON file.
     *
     * @param string $filename Filename (with or without extension).
     * @return array Load result with success status and schema data.
     */
    public function load_schema_file( $filename ) {
        // Ensure .json extension.
        if ( substr( $filename, -5 ) !== '.json' ) {
            $filename .= '.json';
        }
        // Get upload directory.
        $upload_dir = wp_upload_dir();
        $file_path = trailingslashit( $upload_dir['basedir'] ) . 'wpbits-block-studio/wpbs-schemas/' . sanitize_file_name( $filename );
        // Check if file exists and read using WP_Filesystem.
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $file_path ) ) {
            return array(
                'success' => false,
                'message' => __( 'Schema file not found.', 'wpbits-block-studio' ),
            );
        }
        // Read file.
        $json = $fs->read_file( $file_path );
        if ( false === $json ) {
            return array(
                'success' => false,
                'message' => __( 'Failed to read schema file.', 'wpbits-block-studio' ),
            );
        }
        // Parse JSON.
        return $this->parse_schema( $json );
    }

    /**
     * Get schema validation errors.
     *
     * @param array $schema Schema array.
     * @return array Array of error messages.
     */
    public function get_schema_errors( $schema ) {
        $validation = $this->validate_schema( $schema );
        return $validation['errors'] ?? array();
    }

    /**
     * Validate namespace format.
     *
     * @param string $block_namespace Namespace to validate.
     * @return bool True if valid, false otherwise.
     */
    private function validate_namespace( $block_namespace ) {
        return (bool) preg_match( '/^[a-z][a-z0-9-]*$/', $block_namespace );
    }

    /**
     * Validate slug format.
     *
     * @param string $slug Slug to validate.
     * @return bool True if valid, false otherwise.
     */
    private function validate_slug( $slug ) {
        return (bool) preg_match( '/^[a-z][a-z0-9-]*$/', $slug );
    }

    /**
     * Validate attribute key format.
     *
     * @param string $key Attribute key to validate.
     * @return bool True if valid, false otherwise.
     */
    private function validate_attribute_key( $key ) {
        return (bool) preg_match( '/^[a-z][a-z0-9_]*$/i', $key );
    }

    /**
     * Validate attribute type.
     *
     * @param string $type Attribute type to validate.
     * @return bool True if valid, false otherwise.
     */
    private function validate_attribute_type( $type ) {
        $valid_types = array(
            'string',
            'number',
            'boolean',
            'array',
            'object',
            'null',
            'integer'
        );
        return in_array( $type, $valid_types, true );
    }

    /**
     * Check whether a control type is supported in the active edition.
     *
     * @param string $control_type Control type.
     * @return bool True if supported.
     */
    private function is_supported_control_type( $control_type ) {
        $control_types = array(
            'text',
            'textarea',
            'rich-text',
            'number',
            'range',
            'checkbox',
            'toggle',
            'select',
            'multi-select',
            'combobox',
            'radio',
            'color',
            'image',
            'date-picker',
            'datetime-picker',
            'time-picker',
            'link',
            'unit'
        );
        return in_array( $control_type, $control_types, true );
    }

    /**
     * Validate color format (hex or rgb/rgba).
     *
     * @param string $color Color value to validate.
     * @return bool True if valid, false otherwise.
     */
    private function validate_color( $color ) {
        // Hex color.
        if ( preg_match( '/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color ) ) {
            return true;
        }
        // RGB/RGBA color.
        if ( preg_match( '/^rgba?\\([\\d\\s,%.]+\\)$/', $color ) ) {
            return true;
        }
        return false;
    }

    /**
     * Validate group name format.
     *
     * @param string $group_name Group name to validate.
     * @return bool True if valid, false otherwise.
     */
    private function validate_group_name( $group_name ) {
        // Must be non-empty, alphanumeric with spaces and hyphens, max 50 characters.
        if ( empty( $group_name ) || strlen( $group_name ) > 50 ) {
            return false;
        }
        return (bool) preg_match( '/^[a-zA-Z0-9\\s\\-]+$/', $group_name );
    }

    /**
     * Validate block name format (namespace/slug).
     *
     * @param string $block_name Block name to validate.
     * @return bool True if valid, false otherwise.
     */
    private function validate_block_name( $block_name ) {
        if ( !is_string( $block_name ) || empty( $block_name ) ) {
            return false;
        }
        // Block name must follow the format: namespace/slug.
        // Both namespace and slug must contain only lowercase letters, numbers, and hyphens.
        return (bool) preg_match( '/^[a-z][a-z0-9-]*\\/[a-z][a-z0-9-]*$/', $block_name );
    }

    /**
     * Sanitize attribute key while preserving camelCase.
     *
     * Unlike sanitize_key(), this preserves camelCase formatting
     * for better JavaScript compatibility.
     *
     * @param string $key Attribute key to sanitize.
     * @return string Sanitized attribute key.
     */
    private function sanitize_attribute_key( $key ) {
        // Remove any characters that aren't alphanumeric
        $key = preg_replace( '/[^a-zA-Z0-9]/', '', $key );
        // Ensure it starts with a letter
        if ( !empty( $key ) && !preg_match( '/^[a-zA-Z]/', $key ) ) {
            $key = 'attr' . $key;
        }
        return $key;
    }

    /**
     * Check if a slug already exists.
     *
     * CRITICAL: Slugs must be unique across ALL blocks regardless of namespace
     * because the file system creates directories using only the slug
     * (e.g., generated-blocks/{slug}/). Different namespaces with the same slug
     * will overwrite each other's files.
     *
     * @param string      $slug      Block slug.
     * @param string|null $exclude_id Block ID to exclude from check (for updates).
     * @return array Result with 'is_duplicate' boolean and 'existing_block' data.
     */
    public function check_duplicate_slug( $slug, $exclude_id = null ) {
        // Normalize to lowercase for comparison.
        $slug_lower = strtolower( $slug );
        // Get all block schemas from Block_Manager.
        $block_manager = Block_Manager::instance();
        $all_schemas = $block_manager->get_all_block_schemas();
        // Search for matching slug (namespace is irrelevant for file system).
        foreach ( $all_schemas as $schema_id => $schema ) {
            // Skip the current block if updating.
            if ( $exclude_id && $schema_id === $exclude_id ) {
                continue;
            }
            // Check if slug matches (case-insensitive).
            if ( isset( $schema['block']['slug'] ) ) {
                $existing_slug = strtolower( $schema['block']['slug'] );
                if ( $existing_slug === $slug_lower ) {
                    return array(
                        'is_duplicate'   => true,
                        'existing_block' => array(
                            'id'        => $schema_id,
                            'title'     => $schema['block']['title'] ?? '',
                            'namespace' => $schema['block']['namespace'] ?? '',
                            'slug'      => $schema['block']['slug'],
                        ),
                    );
                }
            }
        }
        return array(
            'is_duplicate'   => false,
            'existing_block' => null,
        );
    }

    /**
     * Validate block supports configuration.
     *
     * @param array $supports Block supports configuration to validate.
     * @return array Array of validation errors.
     */
    private function validate_block_supports( $supports ) {
        $errors = array();
        // If supports is empty, it's valid.
        if ( empty( $supports ) ) {
            return $errors;
        }
        // Supports must be an array/object.
        if ( !is_array( $supports ) ) {
            $errors['supports'] = __( 'Block supports must be an object.', 'wpbits-block-studio' );
            return $errors;
        }
        // Validate align support.
        if ( isset( $supports['align'] ) ) {
            if ( !is_bool( $supports['align'] ) && !is_array( $supports['align'] ) ) {
                $errors['supports_align'] = __( 'Align support must be a boolean or an array of alignment values.', 'wpbits-block-studio' );
            } elseif ( is_array( $supports['align'] ) ) {
                $valid_alignments = array(
                    'left',
                    'center',
                    'right',
                    'wide',
                    'full'
                );
                foreach ( $supports['align'] as $alignment ) {
                    if ( !in_array( $alignment, $valid_alignments, true ) ) {
                        $errors['supports_align'] = sprintf( 
                            /* translators: 1: invalid alignment, 2: comma-separated list of valid alignments */
                            __( 'Invalid alignment value "%1$s". Valid values are: %2$s.', 'wpbits-block-studio' ),
                            $alignment,
                            implode( ', ', $valid_alignments )
                         );
                        break;
                    }
                }
            }
        }
        // Validate boolean supports.
        $boolean_supports = array(
            'alignWide',
            'alignContent',
            'customClassName',
            'anchor',
            'html',
            'multiple',
            'reusable',
            'inserter',
            'lock'
        );
        foreach ( $boolean_supports as $support ) {
            if ( isset( $supports[$support] ) && !is_bool( $supports[$support] ) ) {
                $errors["supports_{$support}"] = sprintf( 
                    /* translators: %1$s: support name */
                    __( 'Support "%1$s" must be a boolean value.', 'wpbits-block-studio' ),
                    $support
                 );
            }
        }
        // Validate color support.
        if ( isset( $supports['color'] ) ) {
            if ( !is_array( $supports['color'] ) ) {
                $errors['supports_color'] = __( 'Color support must be an object.', 'wpbits-block-studio' );
            } else {
                $valid_color_props = array(
                    'background',
                    'text',
                    'link',
                    'gradient',
                    'enableContrastChecker'
                );
                foreach ( $supports['color'] as $prop => $value ) {
                    if ( !in_array( $prop, $valid_color_props, true ) ) {
                        $errors["supports_color_{$prop}"] = sprintf( 
                            /* translators: 1: invalid property, 2: comma-separated list of valid properties */
                            __( 'Invalid color property "%1$s". Valid properties are: %2$s.', 'wpbits-block-studio' ),
                            $prop,
                            implode( ', ', $valid_color_props )
                         );
                    } elseif ( !is_bool( $value ) ) {
                        $errors["supports_color_{$prop}"] = sprintf( 
                            /* translators: %1$s: property name */
                            __( 'Color property "%1$s" must be a boolean value.', 'wpbits-block-studio' ),
                            $prop
                         );
                    }
                }
            }
        }
        // Validate typography support.
        if ( isset( $supports['typography'] ) ) {
            if ( !is_array( $supports['typography'] ) ) {
                $errors['supports_typography'] = __( 'Typography support must be an object.', 'wpbits-block-studio' );
            } else {
                $valid_typography_props = array(
                    'fontSize',
                    'lineHeight',
                    'fontFamily',
                    'fontStyle',
                    'fontWeight',
                    'letterSpacing',
                    'textDecoration',
                    'textTransform'
                );
                foreach ( $supports['typography'] as $prop => $value ) {
                    if ( !in_array( $prop, $valid_typography_props, true ) ) {
                        $errors["supports_typography_{$prop}"] = sprintf( 
                            /* translators: 1: invalid property, 2: comma-separated list of valid properties */
                            __( 'Invalid typography property "%1$s". Valid properties are: %2$s.', 'wpbits-block-studio' ),
                            $prop,
                            implode( ', ', $valid_typography_props )
                         );
                    } elseif ( !is_bool( $value ) ) {
                        $errors["supports_typography_{$prop}"] = sprintf( 
                            /* translators: %1$s: property name */
                            __( 'Typography property "%1$s" must be a boolean value.', 'wpbits-block-studio' ),
                            $prop
                         );
                    }
                }
            }
        }
        // Validate spacing support.
        if ( isset( $supports['spacing'] ) ) {
            if ( !is_array( $supports['spacing'] ) ) {
                $errors['supports_spacing'] = __( 'Spacing support must be an object.', 'wpbits-block-studio' );
            } else {
                $valid_spacing_props = array('margin', 'padding', 'blockGap');
                foreach ( $supports['spacing'] as $prop => $value ) {
                    if ( !in_array( $prop, $valid_spacing_props, true ) ) {
                        $errors["supports_spacing_{$prop}"] = sprintf( 
                            /* translators: 1: invalid property, 2: comma-separated list of valid properties */
                            __( 'Invalid spacing property "%1$s". Valid properties are: %2$s.', 'wpbits-block-studio' ),
                            $prop,
                            implode( ', ', $valid_spacing_props )
                         );
                    } elseif ( !is_bool( $value ) && !is_array( $value ) ) {
                        $errors["supports_spacing_{$prop}"] = sprintf( 
                            /* translators: %1$s: property name */
                            __( 'Spacing property "%1$s" must be a boolean or an array.', 'wpbits-block-studio' ),
                            $prop
                         );
                    } elseif ( is_array( $value ) ) {
                        $valid_directions = array(
                            'top',
                            'right',
                            'bottom',
                            'left',
                            'horizontal',
                            'vertical'
                        );
                        foreach ( $value as $direction ) {
                            if ( !in_array( $direction, $valid_directions, true ) ) {
                                $errors["supports_spacing_{$prop}"] = sprintf( 
                                    /* translators: 1: invalid direction, 2: comma-separated list of valid directions */
                                    __( 'Invalid spacing direction "%1$s". Valid values are: %2$s.', 'wpbits-block-studio' ),
                                    $direction,
                                    implode( ', ', $valid_directions )
                                 );
                                break;
                            }
                        }
                    }
                }
            }
        }
        // Validate dimensions support.
        if ( isset( $supports['dimensions'] ) ) {
            if ( !is_array( $supports['dimensions'] ) ) {
                $errors['supports_dimensions'] = __( 'Dimensions support must be an object.', 'wpbits-block-studio' );
            } else {
                $valid_dimension_props = array('minHeight');
                foreach ( $supports['dimensions'] as $prop => $value ) {
                    if ( !in_array( $prop, $valid_dimension_props, true ) ) {
                        $errors["supports_dimensions_{$prop}"] = sprintf( 
                            /* translators: 1: invalid property, 2: comma-separated list of valid properties */
                            __( 'Invalid dimensions property "%1$s". Valid properties are: %2$s.', 'wpbits-block-studio' ),
                            $prop,
                            implode( ', ', $valid_dimension_props )
                         );
                    } elseif ( !is_bool( $value ) ) {
                        $errors["supports_dimensions_{$prop}"] = sprintf( 
                            /* translators: %1$s: property name */
                            __( 'Dimensions property "%1$s" must be a boolean value.', 'wpbits-block-studio' ),
                            $prop
                         );
                    }
                }
            }
        }
        // Validate border support.
        if ( isset( $supports['border'] ) ) {
            if ( !is_array( $supports['border'] ) ) {
                $errors['supports_border'] = __( 'Border support must be an object.', 'wpbits-block-studio' );
            } else {
                $valid_border_props = array(
                    'color',
                    'radius',
                    'style',
                    'width'
                );
                foreach ( $supports['border'] as $prop => $value ) {
                    if ( !in_array( $prop, $valid_border_props, true ) ) {
                        $errors["supports_border_{$prop}"] = sprintf( 
                            /* translators: 1: invalid property, 2: comma-separated list of valid properties */
                            __( 'Invalid border property "%1$s". Valid properties are: %2$s.', 'wpbits-block-studio' ),
                            $prop,
                            implode( ', ', $valid_border_props )
                         );
                    } elseif ( !is_bool( $value ) ) {
                        $errors["supports_border_{$prop}"] = sprintf( 
                            /* translators: %1$s: property name */
                            __( 'Border property "%1$s" must be a boolean value.', 'wpbits-block-studio' ),
                            $prop
                         );
                    }
                }
            }
        }
        // Validate position support.
        if ( isset( $supports['position'] ) ) {
            if ( !is_array( $supports['position'] ) ) {
                $errors['supports_position'] = __( 'Position support must be an object.', 'wpbits-block-studio' );
            } else {
                $valid_position_props = array('sticky', 'fixed');
                foreach ( $supports['position'] as $prop => $value ) {
                    if ( !in_array( $prop, $valid_position_props, true ) ) {
                        $errors["supports_position_{$prop}"] = sprintf( 
                            /* translators: 1: invalid property, 2: comma-separated list of valid properties */
                            __( 'Invalid position property "%1$s". Valid properties are: %2$s.', 'wpbits-block-studio' ),
                            $prop,
                            implode( ', ', $valid_position_props )
                         );
                    } elseif ( !is_bool( $value ) ) {
                        $errors["supports_position_{$prop}"] = sprintf( 
                            /* translators: %1$s: property name */
                            __( 'Position property "%1$s" must be a boolean value.', 'wpbits-block-studio' ),
                            $prop
                         );
                    }
                }
            }
        }
        // Validate layout support.
        if ( isset( $supports['layout'] ) ) {
            if ( !is_array( $supports['layout'] ) ) {
                $errors['supports_layout'] = __( 'Layout support must be an object.', 'wpbits-block-studio' );
            } else {
                $valid_layout_props = array('allowSwitching', 'allowInheriting', 'default');
                foreach ( $supports['layout'] as $prop => $value ) {
                    if ( !in_array( $prop, $valid_layout_props, true ) ) {
                        $errors["supports_layout_{$prop}"] = sprintf( 
                            /* translators: 1: invalid property, 2: comma-separated list of valid properties */
                            __( 'Invalid layout property "%1$s". Valid properties are: %2$s.', 'wpbits-block-studio' ),
                            $prop,
                            implode( ', ', $valid_layout_props )
                         );
                    } elseif ( 'default' === $prop ) {
                        // default should be an object.
                        if ( !is_array( $value ) ) {
                            $errors['supports_layout_default'] = __( 'Layout default property must be an object.', 'wpbits-block-studio' );
                        }
                    } elseif ( !is_bool( $value ) ) {
                        $errors["supports_layout_{$prop}"] = sprintf( 
                            /* translators: %1$s: property name */
                            __( 'Layout property "%1$s" must be a boolean value.', 'wpbits-block-studio' ),
                            $prop
                         );
                    }
                }
            }
        }
        return $errors;
    }

    /**
     * Convert schema array to JSON string.
     *
     * @param array $schema Schema array.
     * @param bool  $pretty Whether to pretty print the JSON.
     * @return string JSON string.
     */
    public function schema_to_json( $schema, $pretty = true ) {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if ( $pretty ) {
            $flags |= JSON_PRETTY_PRINT;
        }
        return wp_json_encode( $schema, $flags );
    }

    /**
     * Sanitize schema data.
     *
     * @param array $schema Schema array.
     * @return array Sanitized schema.
     */
    public function sanitize_schema( $schema ) {
        $sanitized = array();
        // Sanitize block section.
        if ( !empty( $schema['block'] ) ) {
            $sanitized['block'] = array(
                'namespace'   => sanitize_key( $schema['block']['namespace'] ?? '' ),
                'slug'        => sanitize_key( $schema['block']['slug'] ?? '' ),
                'title'       => sanitize_text_field( $schema['block']['title'] ?? '' ),
                'description' => sanitize_textarea_field( $schema['block']['description'] ?? '' ),
                'category'    => sanitize_key( $schema['block']['category'] ?? 'widgets' ),
                'icon'        => sanitize_text_field( $schema['block']['icon'] ?? 'block-default' ),
                'keywords'    => array_map( 'sanitize_text_field', $schema['block']['keywords'] ?? array() ),
                'isDynamic'   => (bool) ($schema['block']['isDynamic'] ?? false),
                'supports'    => $schema['block']['supports'] ?? array(),
                'example'     => $schema['block']['example'] ?? array(),
            );
        }
        // Sanitize attributes.
        if ( !empty( $schema['attributes'] ) && is_array( $schema['attributes'] ) ) {
            $sanitized['attributes'] = array();
            foreach ( $schema['attributes'] as $key => $attr ) {
                $control_type = sanitize_text_field( $attr['control'] ?? 'text' );
                if ( !$this->is_supported_control_type( $control_type ) ) {
                    continue;
                }
                $sanitized['attributes'][$this->sanitize_attribute_key( $key )] = array(
                    'type'    => sanitize_text_field( $attr['type'] ?? 'string' ),
                    'label'   => sanitize_text_field( $attr['label'] ?? '' ),
                    'default' => $this->sanitize_default_value( $attr['default'] ?? '', $control_type ),
                    'control' => $control_type,
                );
                // Add optional fields if present.
                if ( isset( $attr['min'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['min'] = floatval( $attr['min'] );
                }
                if ( isset( $attr['max'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['max'] = floatval( $attr['max'] );
                }
                if ( isset( $attr['options'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['options'] = $attr['options'];
                }
                if ( isset( $attr['required'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['required'] = (bool) $attr['required'];
                }
                // Order property for attribute sorting.
                if ( isset( $attr['order'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['order'] = (int) $attr['order'];
                }
                // Range control specific fields.
                if ( isset( $attr['step'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['step'] = floatval( $attr['step'] );
                }
                if ( isset( $attr['withInputField'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['withInputField'] = (bool) $attr['withInputField'];
                }
                if ( isset( $attr['allowReset'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['allowReset'] = (bool) $attr['allowReset'];
                }
                if ( isset( $attr['resetFallbackValue'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['resetFallbackValue'] = floatval( $attr['resetFallbackValue'] );
                }
                if ( isset( $attr['marks'] ) && is_array( $attr['marks'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['marks'] = $attr['marks'];
                }
                if ( isset( $attr['help'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['help'] = sanitize_text_field( $attr['help'] );
                }
                // Image control specific fields.
                if ( isset( $attr['returnFormat'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['returnFormat'] = sanitize_text_field( $attr['returnFormat'] );
                }
                if ( isset( $attr['previewSize'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['previewSize'] = sanitize_text_field( $attr['previewSize'] );
                }
                if ( isset( $attr['library'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['library'] = sanitize_text_field( $attr['library'] );
                }
                if ( isset( $attr['minWidth'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['minWidth'] = sanitize_text_field( $attr['minWidth'] );
                }
                if ( isset( $attr['maxWidth'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['maxWidth'] = sanitize_text_field( $attr['maxWidth'] );
                }
                if ( isset( $attr['minHeight'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['minHeight'] = sanitize_text_field( $attr['minHeight'] );
                }
                if ( isset( $attr['maxHeight'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['maxHeight'] = sanitize_text_field( $attr['maxHeight'] );
                }
                if ( isset( $attr['minFilesize'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['minFilesize'] = sanitize_text_field( $attr['minFilesize'] );
                }
                if ( isset( $attr['maxFilesize'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['maxFilesize'] = sanitize_text_field( $attr['maxFilesize'] );
                }
                if ( isset( $attr['allowedTypes'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['allowedTypes'] = sanitize_text_field( $attr['allowedTypes'] );
                }
                // Date/time format fields.
                if ( isset( $attr['dateFormat'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['dateFormat'] = sanitize_text_field( $attr['dateFormat'] );
                }
                if ( isset( $attr['datetimeFormat'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['datetimeFormat'] = sanitize_text_field( $attr['datetimeFormat'] );
                }
                if ( isset( $attr['timeFormat'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['timeFormat'] = sanitize_text_field( $attr['timeFormat'] );
                }
                // Textarea control specific fields.
                if ( isset( $attr['editor'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['editor'] = sanitize_text_field( $attr['editor'] );
                }
                // Conditional visibility (showWhen).
                if ( isset( $attr['showWhen'] ) && is_array( $attr['showWhen'] ) ) {
                    $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['showWhen'] = array(
                        'logic'      => sanitize_text_field( $attr['showWhen']['logic'] ?? 'all' ),
                        'conditions' => array(),
                    );
                    if ( !empty( $attr['showWhen']['conditions'] ) && is_array( $attr['showWhen']['conditions'] ) ) {
                        foreach ( $attr['showWhen']['conditions'] as $condition ) {
                            if ( is_array( $condition ) ) {
                                $sanitized['attributes'][$this->sanitize_attribute_key( $key )]['showWhen']['conditions'][] = array(
                                    'attribute' => sanitize_text_field( $condition['attribute'] ?? '' ),
                                    'operator'  => sanitize_text_field( $condition['operator'] ?? 'equals' ),
                                    'value'     => sanitize_text_field( $condition['value'] ?? '' ),
                                );
                            }
                        }
                    }
                }
            }
        }
        // Sanitize style.
        if ( !empty( $schema['style'] ) && is_array( $schema['style'] ) ) {
            $sanitized['style'] = array(
                'defaultBackground' => sanitize_text_field( $schema['style']['defaultBackground'] ?? '' ),
                'defaultTextColor'  => sanitize_text_field( $schema['style']['defaultTextColor'] ?? '' ),
                'hasShadow'         => (bool) ($schema['style']['hasShadow'] ?? false),
                'borderRadius'      => sanitize_text_field( $schema['style']['borderRadius'] ?? '' ),
                'padding'           => sanitize_text_field( $schema['style']['padding'] ?? '' ),
            );
        }
        // Sanitize output.
        if ( !empty( $schema['output'] ) && is_array( $schema['output'] ) ) {
            $sanitized['output'] = array(
                'path'          => sanitize_text_field( $schema['output']['path'] ?? '' ),
                'overwrite'     => (bool) ($schema['output']['overwrite'] ?? false),
                'includeReadme' => (bool) ($schema['output']['includeReadme'] ?? true),
                'screenshot'    => (bool) ($schema['output']['screenshot'] ?? false),
            );
        }
        // Sanitize autoSync field (default to false for backward compatibility).
        $sanitized['autoSync'] = ( isset( $schema['autoSync'] ) ? (bool) $schema['autoSync'] : false );
        // Sanitize template metadata.
        if ( isset( $schema['templateMetadata'] ) && is_array( $schema['templateMetadata'] ) ) {
            $sanitized['templateMetadata'] = array(
                'lastModified' => ( isset( $schema['templateMetadata']['lastModified'] ) ? sanitize_text_field( $schema['templateMetadata']['lastModified'] ) : null ),
                'modifiedBy'   => ( isset( $schema['templateMetadata']['modifiedBy'] ) ? absint( $schema['templateMetadata']['modifiedBy'] ) : null ),
                'version'      => ( isset( $schema['templateMetadata']['version'] ) ? sanitize_text_field( $schema['templateMetadata']['version'] ) : '1.0.0' ),
            );
        } else {
            $sanitized['templateMetadata'] = array(
                'lastModified' => null,
                'modifiedBy'   => null,
                'version'      => '1.0.0',
            );
        }
        // Sanitize Location Rules configuration.
        if ( !empty( $schema['locationRules'] ) && is_array( $schema['locationRules'] ) ) {
            $sanitized['locationRules'] = array(
                'enabled'          => (bool) ($schema['locationRules']['enabled'] ?? false),
                'postTypes'        => array(),
                'excludePostTypes' => array(),
            );
            // Sanitize postTypes array.
            if ( !empty( $schema['locationRules']['postTypes'] ) && is_array( $schema['locationRules']['postTypes'] ) ) {
                $sanitized['locationRules']['postTypes'] = array_map( 'sanitize_key', $schema['locationRules']['postTypes'] );
            }
            // Sanitize excludePostTypes array.
            if ( !empty( $schema['locationRules']['excludePostTypes'] ) && is_array( $schema['locationRules']['excludePostTypes'] ) ) {
                $sanitized['locationRules']['excludePostTypes'] = array_map( 'sanitize_key', $schema['locationRules']['excludePostTypes'] );
            }
        }
        // Preserve ID and timestamps if they exist.
        if ( isset( $schema['id'] ) ) {
            $sanitized['id'] = sanitize_key( $schema['id'] );
        }
        if ( isset( $schema['created_at'] ) ) {
            $sanitized['created_at'] = sanitize_text_field( $schema['created_at'] );
        }
        if ( isset( $schema['updated_at'] ) ) {
            $sanitized['updated_at'] = sanitize_text_field( $schema['updated_at'] );
        }
        if ( isset( $sanitized['template'] ) ) {
            $sanitized['template'] = $this->sanitize_twig_template( $sanitized['template'] );
        }
        $sanitized['autoSync'] = true;
        return $sanitized;
    }

    /**
     * Sanitize Twig template to strip any PHP, script, or style tags.
     *
     * @param string $template Twig template content.
     * @return string Sanitized template content.
     */
    public function sanitize_twig_template( $template ) {
        if ( !is_string( $template ) ) {
            return '';
        }
        // Remove PHP tags and PHP code blocks.
        $template = preg_replace( '/<\\?(?:php|=)?[\\s\\S]*?\\?>/i', '', $template );
        $template = preg_replace( '/<\\?(?:php|=)?/i', '', $template );
        // Remove <script> tags and their contents.
        $template = preg_replace( '/<script\\b[^>]*>[\\s\\S]*?<\\/script>/i', '', $template );
        // Remove <style> tags and their contents.
        $template = preg_replace( '/<style\\b[^>]*>[\\s\\S]*?<\\/style>/i', '', $template );
        return $template;
    }

    /**
     * Sanitize default value based on control type.
     *
     * @param mixed  $value Default value to sanitize.
     * @param string $control_type Control type.
     * @return mixed Sanitized default value.
     */
    private function sanitize_default_value( $value, $control_type ) {
        switch ( $control_type ) {
            case 'link':
                // Validate that link value is an array, return default structure if not.
                if ( !is_array( $value ) ) {
                    return array(
                        'url'           => '',
                        'title'         => '',
                        'opensInNewTab' => false,
                    );
                }
                // Sanitize url property using sanitize_url().
                $sanitized_url = ( isset( $value['url'] ) ? sanitize_url( $value['url'] ) : '' );
                // Sanitize title property using sanitize_text_field().
                $sanitized_title = ( isset( $value['title'] ) ? sanitize_text_field( $value['title'] ) : '' );
                // Cast opensInNewTab to boolean.
                $opens_in_new_tab = ( isset( $value['opensInNewTab'] ) ? (bool) $value['opensInNewTab'] : false );
                // Return sanitized array with url, title, and opensInNewTab properties.
                return array(
                    'url'           => $sanitized_url,
                    'title'         => $sanitized_title,
                    'opensInNewTab' => $opens_in_new_tab,
                );
            case 'image':
                // Image control returns an object with id, url, alt, etc.
                if ( !is_array( $value ) ) {
                    return array();
                }
                return $value;
            case 'toggle':
                // Boolean controls.
                return (bool) $value;
            case 'checkbox':
            case 'multi-select':
                // Array controls - checkbox and multi-select store arrays of selected values.
                if ( !is_array( $value ) ) {
                    // If it's not an array, return empty array.
                    return array();
                }
                // Sanitize each value in the array.
                return array_map( 'sanitize_text_field', $value );
            case 'number':
            case 'range':
                // Numeric controls.
                return ( is_numeric( $value ) ? floatval( $value ) : 0 );
            case 'select':
            case 'radio':
            case 'combobox':
            case 'text':
            case 'textarea':
            case 'color':
            case 'date-picker':
            case 'datetime-picker':
            case 'time-picker':
            case 'unit':
            default:
                // Text-based controls.
                return ( is_string( $value ) ? sanitize_text_field( $value ) : '' );
        }
    }

}
