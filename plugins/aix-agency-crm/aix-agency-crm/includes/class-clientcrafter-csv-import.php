<?php
/**
 * CSV import for companies, people, and deals.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Upload → map → dry-run → batched import with error report.
 */
class ClientCrafter_Csv_Import {

    public const BATCH_SIZE = 50;

    /** @var array<string, string[]> */
    private const BASE_COLUMNS = array(
        'company' => array( 'name', 'domain', 'industry', 'status' ),
        'person'  => array( 'first_name', 'last_name', 'email', 'phone', 'title', 'company_name', 'company_id' ),
        'deal'    => array( 'title', 'amount', 'currency', 'status', 'pipeline_id', 'stage_id', 'stage_name', 'company_name', 'company_id', 'person_email', 'person_id' ),
    );

    /**
     * Parse CSV text into headers + rows.
     *
     * @param string $csv Raw CSV.
     * @return array{headers: string[], rows: array<int, array<string, string>>}|WP_Error
     */
    public static function parse( $csv ) {
        if ( ! is_string( $csv ) || '' === trim( $csv ) ) {
            return new WP_Error( 'empty_csv', __( 'CSV content is empty.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        // Strip UTF-8 BOM.
        if ( str_starts_with( $csv, "\xEF\xBB\xBF" ) ) {
            $csv = substr( $csv, 3 );
        }

        $lines = preg_split( '/\r\n|\r|\n/', $csv );
        if ( ! is_array( $lines ) || count( $lines ) < 2 ) {
            return new WP_Error( 'invalid_csv', __( 'CSV needs a header row and at least one data row.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $header_line = array_shift( $lines );
        $headers     = str_getcsv( (string) $header_line, ',', '"', '\\' );
        if ( ! is_array( $headers ) || count( $headers ) < 1 ) {
            return new WP_Error( 'invalid_csv', __( 'Could not read CSV headers.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $headers = array_map(
            static function ( $h ) {
                return trim( (string) $h );
            },
            $headers
        );

        $rows = array();
        $n    = 0;
        foreach ( $lines as $line ) {
            ++$n;
            if ( '' === trim( (string) $line ) ) {
                continue;
            }
            $cols = str_getcsv( (string) $line, ',', '"', '\\' );
            if ( ! is_array( $cols ) ) {
                continue;
            }
            $assoc = array();
            foreach ( $headers as $i => $header ) {
                $assoc[ $header ] = isset( $cols[ $i ] ) ? trim( (string) $cols[ $i ] ) : '';
            }
            $assoc['_row'] = $n + 1; // 1-based including header.
            $rows[]        = $assoc;
        }

        if ( ! $rows ) {
            return new WP_Error( 'invalid_csv', __( 'CSV has no data rows.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        return array(
            'headers' => $headers,
            'rows'    => $rows,
        );
    }

    /**
     * Dry-run validation.
     *
     * @param string               $object_type company|person|deal.
     * @param string               $csv         CSV text.
     * @param array<string, string> $column_map CRM field => CSV header.
     * @param array<string, mixed> $dedupe      Dedupe rules.
     * @return array<string, mixed>|WP_Error
     */
    public static function dry_run( $object_type, $csv, array $column_map, array $dedupe = array() ) {
        $type = ClientCrafter_Custom_Fields::normalize_object_type( $object_type );
        if ( ! $type || ! isset( self::BASE_COLUMNS[ $type ] ) ) {
            return new WP_Error( 'invalid_object', __( 'Import object_type must be company, person, or deal.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $parsed = self::parse( $csv );
        if ( is_wp_error( $parsed ) ) {
            return $parsed;
        }

        $map = self::sanitize_column_map( $type, $column_map );
        if ( is_wp_error( $map ) ) {
            return $map;
        }

        $errors  = array();
        $preview = array();
        $valid   = 0;

        foreach ( $parsed['rows'] as $row ) {
            $mapped = self::map_row( $type, $row, $map );
            $row_errors = self::validate_mapped_row( $type, $mapped );
            if ( $row_errors ) {
                $errors[] = array(
                    'row'    => (int) $row['_row'],
                    'errors' => $row_errors,
                    'data'   => $mapped,
                );
            } else {
                ++$valid;
                if ( count( $preview ) < 10 ) {
                    $preview[] = $mapped;
                }
            }
        }

        return array(
            'object_type'   => $type,
            'headers'       => $parsed['headers'],
            'total_rows'    => count( $parsed['rows'] ),
            'valid_rows'    => $valid,
            'invalid_rows'  => count( $errors ),
            'preview'       => $preview,
            'errors'        => $errors,
            'column_map'    => $map,
            'dedupe_rules'  => self::sanitize_dedupe( $type, $dedupe ),
            'error_report'  => self::build_error_csv( $errors ),
        );
    }

    /**
     * Import a batch of rows.
     *
     * @param string                $object_type Object type.
     * @param string                $csv         Full CSV text.
     * @param array<string, string> $column_map  Column map.
     * @param array<string, mixed>  $dedupe      Dedupe rules.
     * @param int                   $offset      0-based row offset among data rows.
     * @param int                   $limit       Batch size.
     * @return array<string, mixed>|WP_Error
     */
    public static function import_batch( $object_type, $csv, array $column_map, array $dedupe = array(), $offset = 0, $limit = self::BATCH_SIZE ) {
        $type = ClientCrafter_Custom_Fields::normalize_object_type( $object_type );
        if ( ! $type || ! isset( self::BASE_COLUMNS[ $type ] ) ) {
            return new WP_Error( 'invalid_object', __( 'Import object_type must be company, person, or deal.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $parsed = self::parse( $csv );
        if ( is_wp_error( $parsed ) ) {
            return $parsed;
        }

        $map = self::sanitize_column_map( $type, $column_map );
        if ( is_wp_error( $map ) ) {
            return $map;
        }

        $dedupe   = self::sanitize_dedupe( $type, $dedupe );
        $offset   = max( 0, (int) $offset );
        $limit    = min( 200, max( 1, (int) $limit ) );
        $slice    = array_slice( $parsed['rows'], $offset, $limit );
        $created  = 0;
        $updated  = 0;
        $skipped  = 0;
        $failed   = array();
        $restricted_rows = array();

        foreach ( $slice as $row ) {
            $mapped     = self::map_row( $type, $row, $map );
            $row_errors = self::validate_mapped_row( $type, $mapped );
            if ( $row_errors ) {
                $failed[] = array(
                    'row'    => (int) $row['_row'],
                    'errors' => $row_errors,
                );
                continue;
            }

            $result = self::upsert_row( $type, $mapped, $dedupe );
            if ( is_wp_error( $result ) ) {
                $failed[] = array(
                    'row'    => (int) $row['_row'],
                    'errors' => array( $result->get_error_message() ),
                );
                continue;
            }
            if ( 'created' === $result['action'] ) {
                ++$created;
            } elseif ( 'updated' === $result['action'] ) {
                ++$updated;
            } elseif ( 'restricted' === $result['action'] ) {
                $restricted_rows[] = (int) $row['_row'];
            } else {
                ++$skipped;
            }
        }

        $next = $offset + count( $slice );
        return array(
            'object_type'  => $type,
            'offset'       => $offset,
            'processed'    => count( $slice ),
            'next_offset'  => $next,
            'done'         => $next >= count( $parsed['rows'] ),
            'total_rows'   => count( $parsed['rows'] ),
            'created'      => $created,
            'updated'      => $updated,
            'skipped'      => $skipped,
            'restricted'   => count( $restricted_rows ),
            'restricted_rows' => $restricted_rows,
            'failed'       => $failed,
            'error_report' => self::build_error_csv( $failed ),
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_saved_mappings() {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'import_mappings' );
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY name ASC, id ASC", $table ) );
        $out   = array();
        foreach ( (array) $rows as $row ) {
            $formatted = self::format_saved_mapping( $row );
            if ( $formatted ) {
                $out[] = $formatted;
            }
        }
        return $out;
    }

    /**
     * @param int $id Mapping ID.
     * @return array<string, mixed>|null
     */
    public static function get_saved_mapping( $id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'import_mappings' );
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $table, (int) $id ) );
        return self::format_saved_mapping( $row );
    }

    /**
     * @param array<string, mixed> $input Payload.
     * @return array<string, mixed>|WP_Error
     */
    public static function save_mapping( array $input ) {
        global $wpdb;

        $name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
        $type = ClientCrafter_Custom_Fields::normalize_object_type( $input['object_type'] ?? '' );
        if ( '' === $name || ! $type ) {
            return new WP_Error( 'invalid_mapping', __( 'name and object_type are required.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $column_map = self::sanitize_column_map( $type, $input['column_map'] ?? array() );
        if ( is_wp_error( $column_map ) ) {
            return $column_map;
        }
        $dedupe = self::sanitize_dedupe( $type, $input['dedupe_rules'] ?? array() );
        $now    = ClientCrafter_Db::now();
        $id     = isset( $input['id'] ) ? (int) $input['id'] : 0;
        $table  = ClientCrafter_Db::table( 'import_mappings' );

        if ( $id > 0 && self::get_saved_mapping( $id ) ) {
            $wpdb->update(
                $table,
                array(
                    'name'         => $name,
                    'object_type'  => $type,
                    'column_map'   => wp_json_encode( $column_map ),
                    'dedupe_rules' => wp_json_encode( $dedupe ),
                    'updated_at'   => $now,
                ),
                array( 'id' => $id ),
                array( '%s', '%s', '%s', '%s', '%s' ),
                array( '%d' )
            );
            return self::get_saved_mapping( $id );
        }

        $wpdb->insert(
            $table,
            array(
                'name'         => $name,
                'object_type'  => $type,
                'column_map'   => wp_json_encode( $column_map ),
                'dedupe_rules' => wp_json_encode( $dedupe ),
                'created_at'   => $now,
                'updated_at'   => $now,
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%s' )
        );
        return self::get_saved_mapping( (int) $wpdb->insert_id );
    }

    /**
     * @param int $id Mapping ID.
     * @return true|WP_Error
     */
    public static function delete_saved_mapping( $id ) {
        global $wpdb;
        if ( ! self::get_saved_mapping( $id ) ) {
            return new WP_Error( 'not_found', __( 'Import mapping not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        $wpdb->delete( ClientCrafter_Db::table( 'import_mappings' ), array( 'id' => (int) $id ), array( '%d' ) );
        return true;
    }

    /**
     * Build CSV export string for current records including custom fields.
     *
     * @param string                    $object_type Object type.
     * @param array<int, array<string, mixed>> $rows Formatted entity rows.
     * @param bool                      $include_header Write the header row. False for later pages.
     * @return string
     */
    public static function export_csv( $object_type, array $rows, $include_header = true ) {
        $type = ClientCrafter_Custom_Fields::normalize_object_type( $object_type );
        if ( ! $type || ! isset( self::BASE_COLUMNS[ $type ] ) ) {
            return '';
        }

        $headers = self::BASE_COLUMNS[ $type ];
        $cf_defs = class_exists( 'ClientCrafter_Custom_Fields' ) ? ClientCrafter_Custom_Fields::list_definitions( $type ) : array();
        foreach ( $cf_defs as $def ) {
            $headers[] = 'cf_' . $def['field_key'];
        }

        $lines = array();
        if ( $include_header ) {
            $lines[] = self::csv_line( $headers );
        }
        foreach ( $rows as $row ) {
            $meta = isset( $row['metadata'] ) && is_array( $row['metadata'] ) ? $row['metadata'] : array();
            $flat = class_exists( 'ClientCrafter_Custom_Fields' )
                ? ClientCrafter_Custom_Fields::flatten_for_export( $type, $meta )
                : array();
            $vals = array();
            foreach ( $headers as $h ) {
                if ( str_starts_with( $h, 'cf_' ) ) {
                    $vals[] = $flat[ $h ] ?? '';
                } else {
                    $vals[] = isset( $row[ $h ] ) ? (string) $row[ $h ] : '';
                }
            }
            $lines[] = self::csv_line( $vals );
        }
        return implode( "\n", $lines );
    }

    /**
     * @param string               $type Object type.
     * @param array<string, mixed> $row  CSV associative row.
     * @param array<string, string> $map Column map.
     * @return array<string, mixed>
     */
    private static function map_row( $type, array $row, array $map ) {
        $out = array( '_row' => (int) ( $row['_row'] ?? 0 ) );
        foreach ( $map as $field => $header ) {
            $out[ $field ] = $row[ $header ] ?? '';
        }
        return $out;
    }

    /**
     * @param string               $type   Object type.
     * @param array<string, mixed> $mapped Mapped row.
     * @return string[]
     */
    public static function validate_mapped_row( $type, array $mapped ) {
        $errors = array();
        if ( 'company' === $type ) {
            if ( '' === trim( (string) ( $mapped['name'] ?? '' ) ) ) {
                $errors[] = __( 'Company name is required.', 'aix-agency-crm' );
            }
        } elseif ( 'person' === $type ) {
            if ( '' === trim( (string) ( $mapped['first_name'] ?? '' ) ) && '' === trim( (string) ( $mapped['email'] ?? '' ) ) ) {
                $errors[] = __( 'Person needs a first name or email.', 'aix-agency-crm' );
            }
            $email = trim( (string) ( $mapped['email'] ?? '' ) );
            if ( '' !== $email && ! is_email( $email ) ) {
                $errors[] = __( 'Invalid email.', 'aix-agency-crm' );
            }
        } elseif ( 'deal' === $type ) {
            if ( '' === trim( (string) ( $mapped['title'] ?? '' ) ) ) {
                $errors[] = __( 'Deal title is required.', 'aix-agency-crm' );
            }
        }

        foreach ( $mapped as $key => $value ) {
            if ( ! str_starts_with( (string) $key, 'cf_' ) || '' === trim( (string) $value ) ) {
                continue;
            }
            if ( ! class_exists( 'ClientCrafter_Custom_Fields' ) ) {
                continue;
            }
            $field_key = substr( (string) $key, 3 );
            foreach ( ClientCrafter_Custom_Fields::list_definitions( $type ) as $def ) {
                if ( $def['field_key'] !== $field_key ) {
                    continue;
                }
                $sanitized = ClientCrafter_Custom_Fields::sanitize_value( $value, $def );
                if ( is_wp_error( $sanitized ) ) {
                    $errors[] = $sanitized->get_error_message();
                }
            }
        }

        return $errors;
    }

    /**
     * @param string               $type   Object type.
     * @param array<string, mixed> $mapped Mapped values.
     * @param array<string, mixed> $dedupe Dedupe rules.
     * @return array{action: string, id: int}|WP_Error
     */
    private static function upsert_row( $type, array $mapped, array $dedupe ) {
        global $wpdb;

        $now  = ClientCrafter_Db::now();
        $meta = array( 'source' => 'csv_import' );
        $custom = array();
        foreach ( $mapped as $key => $value ) {
            if ( str_starts_with( (string) $key, 'cf_' ) ) {
                $custom[ substr( (string) $key, 3 ) ] = $value;
            }
        }
        if ( $custom && class_exists( 'ClientCrafter_Custom_Fields' ) ) {
            $merged = ClientCrafter_Custom_Fields::merge_values_into_metadata( $meta, $custom, $type );
            if ( ! is_wp_error( $merged ) ) {
                $meta = $merged;
            }
        }

        if ( 'company' === $type ) {
            $table = ClientCrafter_Db::table( 'companies' );
            $id    = 0;
            $mode  = $dedupe['on_match'] ?? 'update';
            $by    = $dedupe['match_on'] ?? 'name';
            if ( 'domain' === $by && '' !== trim( (string) ( $mapped['domain'] ?? '' ) ) ) {
                $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE domain = %s LIMIT 1", $table, $mapped['domain'] ) );
            } elseif ( '' !== trim( (string) ( $mapped['name'] ?? '' ) ) ) {
                $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE name = %s LIMIT 1", $table, $mapped['name'] ) );
            }
            if ( $id > 0 && ! ClientCrafter_Access::can_view_ref( 'companies', $id ) ) {
                return self::restricted_result();
            }
            if ( $id > 0 ) {
                if ( 'skip' === $mode ) {
                    return array( 'action' => 'skipped', 'id' => $id );
                }
                $wpdb->update(
                    $table,
                    array(
                        'name'       => sanitize_text_field( (string) $mapped['name'] ),
                        'domain'     => sanitize_text_field( (string) ( $mapped['domain'] ?? '' ) ),
                        'industry'   => sanitize_text_field( (string) ( $mapped['industry'] ?? '' ) ),
                        'status'     => sanitize_key( (string) ( $mapped['status'] ?? 'active' ) ),
                        'metadata'   => self::stored_metadata( $table, $id, $meta ),
                        'updated_at' => $now,
                    ),
                    array( 'id' => $id ),
                    array( '%s', '%s', '%s', '%s', '%s', '%s' ),
                    array( '%d' )
                );
                return array( 'action' => 'updated', 'id' => $id );
            }
            $wpdb->insert(
                $table,
                array(
                    'name'       => sanitize_text_field( (string) $mapped['name'] ),
                    'domain'     => sanitize_text_field( (string) ( $mapped['domain'] ?? '' ) ),
                    'industry'   => sanitize_text_field( (string) ( $mapped['industry'] ?? '' ) ),
                    'status'     => sanitize_key( (string) ( $mapped['status'] ?? 'active' ) ),
                    'metadata'   => self::stored_metadata( $table, $id, $meta ),
                    'created_at' => $now,
                    'updated_at' => $now,
                ),
                array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
            );
            return array( 'action' => 'created', 'id' => (int) $wpdb->insert_id );
        }

        if ( 'person' === $type ) {
            $table     = ClientCrafter_Db::table( 'people' );
            $email     = sanitize_email( (string) ( $mapped['email'] ?? '' ) );
            $company_id = isset( $mapped['company_id'] ) && is_numeric( $mapped['company_id'] ) ? (int) $mapped['company_id'] : 0;
            if ( $company_id <= 0 && '' !== trim( (string) ( $mapped['company_name'] ?? '' ) ) ) {
                $companies = ClientCrafter_Db::table( 'companies' );
                $company_id = (int) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id FROM %i WHERE name = %s LIMIT 1",
                        $companies,
                        $mapped['company_name']
                    )
                );
            }
            $id   = 0;
            $mode = $dedupe['on_match'] ?? 'update';
            if ( '' !== $email ) {
                $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE email = %s LIMIT 1", $table, $email ) );
            }
            if (
                ( $id > 0 && ! ClientCrafter_Access::can_view_ref( 'people', $id ) )
                || ( $company_id > 0 && ! ClientCrafter_Access::can_view_ref( 'companies', $company_id ) )
            ) {
                return self::restricted_result();
            }
            $row = array(
                'first_name' => sanitize_text_field( (string) ( $mapped['first_name'] ?? '' ) ),
                'last_name'  => sanitize_text_field( (string) ( $mapped['last_name'] ?? '' ) ),
                'email'      => is_string( $email ) ? $email : '',
                'phone'      => sanitize_text_field( (string) ( $mapped['phone'] ?? '' ) ),
                'title'      => sanitize_text_field( (string) ( $mapped['title'] ?? '' ) ),
                'metadata'   => self::stored_metadata( $table, $id, $meta ),
                'updated_at' => $now,
            );
            if ( $company_id > 0 ) {
                $row['company_id'] = $company_id;
            }
            if ( $id > 0 ) {
                if ( 'skip' === $mode ) {
                    return array( 'action' => 'skipped', 'id' => $id );
                }
                $formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' );
                if ( isset( $row['company_id'] ) ) {
                    $formats[] = '%d';
                }
                $wpdb->update( $table, $row, array( 'id' => $id ), $formats, array( '%d' ) );
                return array( 'action' => 'updated', 'id' => $id );
            }
            if ( '' === $row['first_name'] && '' !== $row['email'] ) {
                $row['first_name'] = $row['email'];
            }
            $row['created_at'] = $now;
            $formats           = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );
            if ( isset( $row['company_id'] ) ) {
                $formats = array_merge( array( '%d' ), $formats );
                $row     = array( 'company_id' => $row['company_id'] ) + $row;
            }
            $wpdb->insert( $table, $row, $formats );
            return array( 'action' => 'created', 'id' => (int) $wpdb->insert_id );
        }

        // Deal.
        $pipelines = ClientCrafter_Db::table( 'pipelines' );
        $stages    = ClientCrafter_Db::table( 'stages' );
        $deals     = ClientCrafter_Db::table( 'deals' );

        $pipeline_id = isset( $mapped['pipeline_id'] ) ? (int) $mapped['pipeline_id'] : 0;
        $stage_id    = isset( $mapped['stage_id'] ) ? (int) $mapped['stage_id'] : 0;
        if ( $stage_id <= 0 && '' !== trim( (string) ( $mapped['stage_name'] ?? '' ) ) ) {
            $stage_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE name = %s LIMIT 1",
                    $stages,
                    $mapped['stage_name']
                )
            );
        }
        if ( $pipeline_id <= 0 && $stage_id > 0 ) {
            $pipeline_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT pipeline_id FROM %i WHERE id = %d", $stages, $stage_id ) );
        }
        if ( $pipeline_id <= 0 ) {
            $pipeline_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i ORDER BY is_default DESC, id ASC LIMIT 1", $pipelines ) );
        }
        if ( $stage_id <= 0 && $pipeline_id > 0 ) {
            $stage_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE pipeline_id = %d ORDER BY position ASC LIMIT 1",
                    $stages,
                    $pipeline_id
                )
            );
        }
        if ( $pipeline_id <= 0 || $stage_id <= 0 ) {
            return new WP_Error( 'missing_stage', __( 'Deal needs a pipeline/stage.', 'aix-agency-crm' ) );
        }

        $company_id = isset( $mapped['company_id'] ) ? (int) $mapped['company_id'] : 0;
        if ( $company_id <= 0 && '' !== trim( (string) ( $mapped['company_name'] ?? '' ) ) ) {
            $companies  = ClientCrafter_Db::table( 'companies' );
            $company_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE name = %s LIMIT 1",
                    $companies,
                    $mapped['company_name']
                )
            );
        }
        $person_id = isset( $mapped['person_id'] ) ? (int) $mapped['person_id'] : 0;
        if ( $person_id <= 0 && '' !== trim( (string) ( $mapped['person_email'] ?? '' ) ) ) {
            $people    = ClientCrafter_Db::table( 'people' );
            $person_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE email = %s LIMIT 1",
                    $people,
                    sanitize_email( (string) $mapped['person_email'] )
                )
            );
        }

        // A deal may only be linked to a company or person the user can view.
        if (
            ( $company_id > 0 && ! ClientCrafter_Access::can_view_ref( 'companies', $company_id ) )
            || ( $person_id > 0 && ! ClientCrafter_Access::can_view_ref( 'people', $person_id ) )
        ) {
            return self::restricted_result();
        }

        $title  = sanitize_text_field( (string) $mapped['title'] );
        $mode   = $dedupe['on_match'] ?? 'create';
        $id     = 0;
        if ( 'update' === $mode || 'skip' === $mode ) {
            // Match on title plus the company, or the person when there is no company.
            // A zero filter value means "do not filter on this column".
            $by_company = $company_id > 0 ? $company_id : 0;
            $by_person  = $company_id > 0 ? 0 : max( 0, $person_id );
            $found      = $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT id FROM %i WHERE title = %s AND ( %d = 0 OR company_id = %d ) AND ( %d = 0 OR person_id = %d ) ORDER BY id ASC',
                    $deals,
                    $title,
                    $by_company,
                    $by_company,
                    $by_person,
                    $by_person
                )
            );
            $ids = array_map( 'intval', (array) $found );
            foreach ( $ids as $matched_id ) {
                if ( ! ClientCrafter_Access::can_view_ref( 'deals', $matched_id ) ) {
                    return self::restricted_result();
                }
            }
            if ( count( $ids ) > 1 ) {
                return new WP_Error(
                    'ambiguous_deal',
                    __( 'More than one deal matches this row, so it was skipped.', 'aix-agency-crm' )
                );
            }
            $id = $ids[0] ?? 0;
        }
        if ( $id > 0 && 'skip' === $mode ) {
            return array( 'action' => 'skipped', 'id' => $id );
        }

        $deal_row = array(
            'pipeline_id' => $pipeline_id,
            'stage_id'    => $stage_id,
            'title'       => $title,
            'amount'      => is_numeric( $mapped['amount'] ?? null ) ? (float) $mapped['amount'] : 0,
            'currency'    => strtoupper( substr( sanitize_text_field( (string) ( $mapped['currency'] ?? 'USD' ) ), 0, 3 ) ),
            'status'      => sanitize_key( (string) ( $mapped['status'] ?? 'open' ) ),
            'position'    => 0,
            'metadata'    => self::stored_metadata( $deals, $id, $meta ),
            'updated_at'  => $now,
        );
        if ( $company_id > 0 ) {
            $deal_row['company_id'] = $company_id;
        }
        if ( $person_id > 0 ) {
            $deal_row['person_id'] = $person_id;
        }

        if ( $id > 0 ) {
            $wpdb->update( $deals, $deal_row, array( 'id' => $id ) );
            return array( 'action' => 'updated', 'id' => $id );
        }

        $deal_row['created_at'] = $now;
        $wpdb->insert( $deals, $deal_row );
        return array( 'action' => 'created', 'id' => (int) $wpdb->insert_id );
    }

    /**
     * Result for a row that matches, or links to, a record the user may not view.
     * Such rows are skipped and reported, never updated.
     *
     * @return array{action: string, id: int}
     */
    private static function restricted_result() {
        return array( 'action' => 'restricted', 'id' => 0 );
    }

    /**
     * @param string               $type Object type.
     * @param array<string, mixed> $map  Raw map.
     * @return array<string, string>|WP_Error
     */
    private static function sanitize_column_map( $type, $map ) {
        if ( ! is_array( $map ) ) {
            return new WP_Error( 'invalid_map', __( 'column_map must be an object.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        $allowed = self::BASE_COLUMNS[ $type ];
        $out     = array();
        foreach ( $map as $field => $header ) {
            $field  = (string) $field;
            $header = trim( (string) $header );
            if ( '' === $header ) {
                continue;
            }
            if ( in_array( $field, $allowed, true ) || str_starts_with( $field, 'cf_' ) ) {
                $out[ $field ] = $header;
            }
        }
        if ( ! $out ) {
            return new WP_Error( 'invalid_map', __( 'column_map is empty.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        return $out;
    }

    /**
     * @param string               $type Object type.
     * @param array<string, mixed> $dedupe Raw rules.
     * @return array<string, string>
     */
    private static function sanitize_dedupe( $type, $dedupe ) {
        if ( ! is_array( $dedupe ) ) {
            $dedupe = array();
        }
        $on_match = sanitize_key( (string) ( $dedupe['on_match'] ?? 'update' ) );
        if ( ! in_array( $on_match, array( 'update', 'skip', 'create' ), true ) ) {
            $on_match = 'update';
        }
        $match_on = sanitize_key( (string) ( $dedupe['match_on'] ?? ( 'company' === $type ? 'name' : 'email' ) ) );
        return array(
            'on_match' => $on_match,
            'match_on' => $match_on,
        );
    }

    /**
     * @param array<int, array<string, mixed>> $errors Error rows.
     * @return string
     */
    private static function build_error_csv( array $errors ) {
        if ( ! $errors ) {
            return "row,errors\n";
        }
        $lines   = array();
        $lines[] = self::csv_line( array( 'row', 'errors' ) );
        foreach ( $errors as $err ) {
            $msg = isset( $err['errors'] ) && is_array( $err['errors'] ) ? implode( '; ', $err['errors'] ) : '';
            $lines[] = self::csv_line( array( (string) ( $err['row'] ?? '' ), $msg ) );
        }
        return implode( "\n", $lines );
    }

    /**
     * @param string               $table Table name.
     * @param int                  $id    Existing row, or 0 when inserting.
     * @param array<string, mixed> $meta  Incoming metadata.
     * @return string
     */
    private static function stored_metadata( $table, $id, array $meta ) {
        global $wpdb;
        $existing = '';
        if ( (int) $id > 0 ) {
            $existing = $wpdb->get_var( $wpdb->prepare( "SELECT metadata FROM %i WHERE id = %d", $table, (int) $id ) );
        }
        return ClientCrafter_Db::merge_metadata( $existing, $meta );
    }

    /**
     * @param string[] $cols Columns.
     * @return string
     */
    private static function csv_line( array $cols ) {
        $escaped = array();
        foreach ( $cols as $col ) {
            $col = (string) $col;
            if ( preg_match( '/^[\t\r=+@-]/', $col ) ) {
                $col = "'" . $col;
            }
            if ( str_contains( $col, '"' ) || str_contains( $col, ',' ) || str_contains( $col, "\n" ) ) {
                $col = '"' . str_replace( '"', '""', $col ) . '"';
            }
            $escaped[] = $col;
        }
        return implode( ',', $escaped );
    }

    /**
     * @param object|null $row DB row.
     * @return array<string, mixed>|null
     */
    private static function format_saved_mapping( $row ) {
        if ( ! is_object( $row ) ) {
            return null;
        }
        return array(
            'id'           => (int) $row->id,
            'name'         => (string) $row->name,
            'object_type'  => (string) $row->object_type,
            'column_map'   => ClientCrafter_Db::decode_metadata( $row->column_map ?? '' ),
            'dedupe_rules' => ClientCrafter_Db::decode_metadata( $row->dedupe_rules ?? '' ),
            'created_at'   => (string) $row->created_at,
            'updated_at'   => (string) $row->updated_at,
        );
    }
}
