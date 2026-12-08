<?php
/**
 * Custom field definitions and value helpers.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Custom fields for companies, people, and deals.
 *
 * Definitions live in cc_custom_fields. Values are stored under
 * metadata['_cc_fields'] on the entity row.
 */
class ClientCrafter_Custom_Fields {

    public const META_KEY = '_cc_fields';

    /** @var string[] */
    public const OBJECT_TYPES = array( 'company', 'person', 'deal' );

    /** @var string[] */
    public const FIELD_TYPES = array(
        'text',
        'number',
        'date',
        'select',
        'multi_select',
        'url',
        'email',
        'checkbox',
    );

    /**
     * Map REST/UI plural object slugs to singular object_type.
     *
     * @param string $slug companies|people|deals|company|person|deal.
     * @return string|null
     */
    public static function normalize_object_type( $slug ) {
        $slug = sanitize_key( (string) $slug );
        $map  = array(
            'companies' => 'company',
            'company'   => 'company',
            'people'    => 'person',
            'person'    => 'person',
            'deals'     => 'deal',
            'deal'      => 'deal',
        );
        return $map[ $slug ] ?? null;
    }

    /**
     * @param string $object_type Optional filter.
     * @return array<int, array<string, mixed>>
     */
    public static function list_definitions( $object_type = '' ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'custom_fields' );
        $type  = self::normalize_object_type( $object_type );
        if ( $type ) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM %i WHERE object_type = %s ORDER BY position ASC, id ASC",
                    $table,
                    $type
                )
            );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY object_type ASC, position ASC, id ASC", $table ) );
        }

        $out = array();
        foreach ( (array) $rows as $row ) {
            $formatted = self::format_definition( $row );
            if ( $formatted ) {
                $out[] = $formatted;
            }
        }
        return $out;
    }

    /**
     * @param int $id Field ID.
     * @return array<string, mixed>|null
     */
    public static function get_definition( $id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'custom_fields' );
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $table, (int) $id ) );
        return self::format_definition( $row );
    }

    /**
     * @param array<string, mixed> $input Field payload.
     * @return array<string, mixed>|WP_Error
     */
    public static function create_definition( array $input ) {
        global $wpdb;

        $sanitized = self::sanitize_definition_input( $input );
        if ( is_wp_error( $sanitized ) ) {
            return $sanitized;
        }

        $now = ClientCrafter_Db::now();
        $ok  = $wpdb->insert(
            ClientCrafter_Db::table( 'custom_fields' ),
            array(
                'object_type'   => $sanitized['object_type'],
                'field_key'     => $sanitized['field_key'],
                'label'         => $sanitized['label'],
                'field_type'    => $sanitized['field_type'],
                'options'       => wp_json_encode( $sanitized['options'] ),
                'required'      => $sanitized['required'] ? 1 : 0,
                'position'      => $sanitized['position'],
                'show_in_table' => $sanitized['show_in_table'] ? 1 : 0,
                'show_on_card'  => $sanitized['show_on_card'] ? 1 : 0,
                'created_at'    => $now,
                'updated_at'    => $now,
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' )
        );

        if ( false === $ok ) {
            return new WP_Error( 'db_error', __( 'Could not create custom field.', 'aix-agency-crm' ), array( 'status' => 500 ) );
        }

        return self::get_definition( (int) $wpdb->insert_id );
    }

    /**
     * @param int                  $id    Field ID.
     * @param array<string, mixed> $input Partial update.
     * @return array<string, mixed>|WP_Error
     */
    public static function update_definition( $id, array $input ) {
        global $wpdb;

        $existing = self::get_definition( $id );
        if ( ! $existing ) {
            return new WP_Error( 'not_found', __( 'Custom field not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }

        $merged = array_merge( $existing, $input );
        $merged['object_type'] = $existing['object_type'];
        $merged['field_key']   = $existing['field_key'];
        $sanitized             = self::sanitize_definition_input( $merged, true );
        if ( is_wp_error( $sanitized ) ) {
            return $sanitized;
        }

        $wpdb->update(
            ClientCrafter_Db::table( 'custom_fields' ),
            array(
                'label'         => $sanitized['label'],
                'field_type'    => $sanitized['field_type'],
                'options'       => wp_json_encode( $sanitized['options'] ),
                'required'      => $sanitized['required'] ? 1 : 0,
                'position'      => $sanitized['position'],
                'show_in_table' => $sanitized['show_in_table'] ? 1 : 0,
                'show_on_card'  => $sanitized['show_on_card'] ? 1 : 0,
                'updated_at'    => ClientCrafter_Db::now(),
            ),
            array( 'id' => (int) $id ),
            array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s' ),
            array( '%d' )
        );

        return self::get_definition( (int) $id );
    }

    /**
     * @param int $id Field ID.
     * @return true|WP_Error
     */
    public static function delete_definition( $id ) {
        global $wpdb;
        $existing = self::get_definition( $id );
        if ( ! $existing ) {
            return new WP_Error( 'not_found', __( 'Custom field not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        $wpdb->delete( ClientCrafter_Db::table( 'custom_fields' ), array( 'id' => (int) $id ), array( '%d' ) );
        return true;
    }

    /**
     * Extract custom field values from entity metadata.
     *
     * @param array<string, mixed>|null $metadata Decoded metadata.
     * @return array<string, mixed>
     */
    public static function values_from_metadata( $metadata ) {
        if ( ! is_array( $metadata ) ) {
            return array();
        }
        $values = $metadata[ self::META_KEY ] ?? array();
        return is_array( $values ) ? $values : array();
    }

    /**
     * Merge custom field values into metadata array.
     *
     * @param array<string, mixed> $metadata Existing metadata.
     * @param array<string, mixed> $values   Field key => value.
     * @param string               $object_type company|person|deal.
     * @return array<string, mixed>|WP_Error
     */
    public static function merge_values_into_metadata( array $metadata, array $values, $object_type ) {
        $type = self::normalize_object_type( $object_type );
        if ( ! $type ) {
            return new WP_Error( 'invalid_object', __( 'Invalid object type for custom fields.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $defs     = self::list_definitions( $type );
        $by_key   = array();
        foreach ( $defs as $def ) {
            $by_key[ $def['field_key'] ] = $def;
        }

        $current = self::values_from_metadata( $metadata );
        foreach ( $values as $key => $raw ) {
            $key = sanitize_key( (string) $key );
            if ( ! isset( $by_key[ $key ] ) ) {
                continue;
            }
            $sanitized = self::sanitize_value( $raw, $by_key[ $key ] );
            if ( is_wp_error( $sanitized ) ) {
                return $sanitized;
            }
            if ( null === $sanitized ) {
                unset( $current[ $key ] );
            } else {
                $current[ $key ] = $sanitized;
            }
        }

        foreach ( $by_key as $key => $def ) {
            if ( ! empty( $def['required'] ) && ( ! array_key_exists( $key, $current ) || '' === $current[ $key ] || array() === $current[ $key ] ) ) {
                return new WP_Error(
                    'required_custom_field',
                    sprintf(
                        /* translators: %s: field label */
                        __( 'Custom field “%s” is required.', 'aix-agency-crm' ),
                        $def['label']
                    ),
                    array( 'status' => 400 )
                );
            }
        }

        $metadata[ self::META_KEY ] = $current;
        return $metadata;
    }

    /**
     * Flatten custom values for CSV export headers.
     *
     * @param string               $object_type Object type.
     * @param array<string, mixed> $metadata    Metadata.
     * @return array<string, string>
     */
    public static function flatten_for_export( $object_type, array $metadata ) {
        $values = self::values_from_metadata( $metadata );
        $out    = array();
        foreach ( self::list_definitions( $object_type ) as $def ) {
            $key = $def['field_key'];
            $val = $values[ $key ] ?? '';
            if ( is_array( $val ) ) {
                $val = implode( '|', array_map( 'strval', $val ) );
            } elseif ( is_bool( $val ) ) {
                $val = $val ? '1' : '0';
            }
            $out[ 'cf_' . $key ] = (string) $val;
        }
        return $out;
    }

    /**
     * Privacy export rows for custom field values.
     *
     * @param array<string, mixed> $metadata Metadata.
     * @param string               $object_type Object type.
     * @return array<int, array{name: string, value: string}>
     */
    public static function privacy_export_rows( array $metadata, $object_type ) {
        $values = self::values_from_metadata( $metadata );
        if ( ! $values ) {
            return array();
        }
        $defs = self::list_definitions( $object_type );
        $rows = array();
        foreach ( $defs as $def ) {
            $key = $def['field_key'];
            if ( ! array_key_exists( $key, $values ) ) {
                continue;
            }
            $val = $values[ $key ];
            if ( is_array( $val ) ) {
                $val = implode( ', ', array_map( 'strval', $val ) );
            } elseif ( is_bool( $val ) ) {
                $val = $val ? '1' : '0';
            }
            $rows[] = array(
                'name'  => $def['label'],
                'value' => (string) $val,
            );
        }
        return $rows;
    }

    /**
     * @param mixed                $raw Raw value.
     * @param array<string, mixed> $def Field definition.
     * @return mixed|WP_Error|null Null clears the value.
     */
    public static function sanitize_value( $raw, array $def ) {
        $type = (string) ( $def['field_type'] ?? 'text' );

        if ( null === $raw || ( is_string( $raw ) && '' === trim( $raw ) ) ) {
            return null;
        }

        switch ( $type ) {
            case 'number':
                if ( ! is_numeric( $raw ) ) {
                    return new WP_Error( 'invalid_number', __( 'Custom field must be a number.', 'aix-agency-crm' ), array( 'status' => 400 ) );
                }
                return 0 + $raw;

            case 'date':
                $date = sanitize_text_field( (string) $raw );
                if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
                    return new WP_Error( 'invalid_date', __( 'Custom field date must be YYYY-MM-DD.', 'aix-agency-crm' ), array( 'status' => 400 ) );
                }
                return $date;

            case 'url':
                $url = esc_url_raw( (string) $raw );
                return is_string( $url ) ? $url : '';

            case 'email':
                $email = sanitize_email( (string) $raw );
                return is_string( $email ) ? $email : '';

            case 'checkbox':
                return ClientCrafter_Settings::is_truthy( $raw ) || true === $raw || 'true' === $raw || 'yes' === strtolower( (string) $raw );

            case 'select':
                $opt = sanitize_text_field( (string) $raw );
                $allowed = array_map( 'strval', $def['options'] ?? array() );
                if ( $allowed && ! in_array( $opt, $allowed, true ) ) {
                    return new WP_Error( 'invalid_option', __( 'Custom field value is not an allowed option.', 'aix-agency-crm' ), array( 'status' => 400 ) );
                }
                return $opt;

            case 'multi_select':
                $items = is_array( $raw ) ? $raw : preg_split( '/\s*[|,]\s*/', (string) $raw );
                if ( ! is_array( $items ) ) {
                    $items = array();
                }
                $allowed = array_map( 'strval', $def['options'] ?? array() );
                $clean   = array();
                foreach ( $items as $item ) {
                    $item = sanitize_text_field( (string) $item );
                    if ( '' === $item ) {
                        continue;
                    }
                    if ( $allowed && ! in_array( $item, $allowed, true ) ) {
                        return new WP_Error( 'invalid_option', __( 'Custom field value is not an allowed option.', 'aix-agency-crm' ), array( 'status' => 400 ) );
                    }
                    $clean[] = $item;
                }
                return array_values( array_unique( $clean ) );

            case 'text':
            default:
                return sanitize_text_field( (string) $raw );
        }
    }

    /**
     * @param array<string, mixed> $input  Raw input.
     * @param bool                 $update Whether this is an update (key immutable).
     * @return array<string, mixed>|WP_Error
     */
    private static function sanitize_definition_input( array $input, $update = false ) {
        $object_type = self::normalize_object_type( $input['object_type'] ?? '' );
        if ( ! $object_type ) {
            return new WP_Error( 'invalid_object', __( 'object_type must be company, person, or deal.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $label = isset( $input['label'] ) ? sanitize_text_field( (string) $input['label'] ) : '';
        if ( '' === $label ) {
            return new WP_Error( 'invalid_label', __( 'Field label is required.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $field_type = sanitize_key( (string) ( $input['field_type'] ?? 'text' ) );
        if ( ! in_array( $field_type, self::FIELD_TYPES, true ) ) {
            return new WP_Error( 'invalid_type', __( 'Unsupported custom field type.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $field_key = isset( $input['field_key'] ) ? sanitize_key( (string) $input['field_key'] ) : '';
        if ( '' === $field_key ) {
            $field_key = sanitize_key( $label );
        }
        $field_key = substr( preg_replace( '/[^a-z0-9_]/', '_', $field_key ) ?? '', 0, 64 );
        if ( '' === $field_key ) {
            return new WP_Error( 'invalid_key', __( 'Field key is invalid.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $options = array();
        if ( in_array( $field_type, array( 'select', 'multi_select' ), true ) ) {
            $raw_opts = $input['options'] ?? array();
            if ( is_string( $raw_opts ) ) {
                $raw_opts = preg_split( '/\r\n|\r|\n|,/', $raw_opts );
            }
            if ( ! is_array( $raw_opts ) ) {
                $raw_opts = array();
            }
            foreach ( $raw_opts as $opt ) {
                $opt = sanitize_text_field( (string) $opt );
                if ( '' !== $opt ) {
                    $options[] = $opt;
                }
            }
            $options = array_values( array_unique( $options ) );
            if ( ! $options ) {
                return new WP_Error( 'invalid_options', __( 'Select fields need at least one option.', 'aix-agency-crm' ), array( 'status' => 400 ) );
            }
        }

        return array(
            'object_type'   => $object_type,
            'field_key'     => $field_key,
            'label'         => $label,
            'field_type'    => $field_type,
            'options'       => $options,
            'required'      => ! empty( $input['required'] ),
            'position'      => isset( $input['position'] ) ? (int) $input['position'] : 0,
            'show_in_table' => ! empty( $input['show_in_table'] ),
            'show_on_card'  => ! empty( $input['show_on_card'] ),
            '_update'       => (bool) $update,
        );
    }

    /**
     * @param object|null $row DB row.
     * @return array<string, mixed>|null
     */
    private static function format_definition( $row ) {
        if ( ! is_object( $row ) ) {
            return null;
        }
        $options = ClientCrafter_Db::decode_metadata( $row->options ?? '' );
        if ( ! is_array( $options ) ) {
            $options = array();
        }
        // Options may be a plain list stored as JSON array.
        if ( isset( $options[0] ) || array() === $options ) {
            $list = array_values( array_map( 'strval', $options ) );
        } else {
            $list = array_values( array_map( 'strval', $options ) );
        }

        return array(
            'id'            => (int) $row->id,
            'object_type'   => (string) $row->object_type,
            'field_key'     => (string) $row->field_key,
            'label'         => (string) $row->label,
            'field_type'    => (string) $row->field_type,
            'options'       => $list,
            'required'      => (int) $row->required === 1,
            'position'      => (int) $row->position,
            'show_in_table' => (int) $row->show_in_table === 1,
            'show_on_card'  => (int) $row->show_on_card === 1,
            'created_at'    => (string) $row->created_at,
            'updated_at'    => (string) $row->updated_at,
        );
    }
}
