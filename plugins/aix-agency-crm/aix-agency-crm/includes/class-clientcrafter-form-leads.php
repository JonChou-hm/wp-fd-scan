<?php
/**
 * Form-to-lead engine: mapping, dedupe, submission log, retry.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Turns mapped form payloads into person (+ optional company/deal).
 */
class ClientCrafter_Form_Leads {

    /** CRM targets that adapters may map onto. */
    public const TARGET_FIELDS = array(
        'email',
        'first_name',
        'last_name',
        'phone',
        'title',
        'company',
        'company_domain',
        'deal_title',
        'deal_amount',
        'note',
    );

    /**
     * @param string $adapter Adapter slug.
     * @param string $form_id External form ID.
     * @return array<string, mixed>|null
     */
    public static function get_mapping_for_form( $adapter, $form_id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'form_mappings' );
        $row   = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE adapter = %s AND form_id = %s LIMIT 1",
                $table,
                sanitize_key( (string) $adapter ),
                sanitize_text_field( (string) $form_id )
            )
        );
        return self::format_mapping( $row );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_mappings() {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'form_mappings' );
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY adapter ASC, form_label ASC, id ASC", $table ) );
        $out   = array();
        foreach ( (array) $rows as $row ) {
            $formatted = self::format_mapping( $row );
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
    public static function get_mapping( $id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'form_mappings' );
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $table, (int) $id ) );
        return self::format_mapping( $row );
    }

    /**
     * @param array<string, mixed> $input Mapping payload.
     * @return array<string, mixed>|WP_Error
     */
    public static function save_mapping( array $input ) {
        global $wpdb;

        $adapter = sanitize_key( (string) ( $input['adapter'] ?? '' ) );
        $form_id = sanitize_text_field( (string) ( $input['form_id'] ?? '' ) );
        if ( '' === $adapter || '' === $form_id ) {
            return new WP_Error( 'invalid_mapping', __( 'adapter and form_id are required.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        $field_map = self::sanitize_field_map( $input['field_map'] ?? array() );
        if ( is_wp_error( $field_map ) ) {
            return $field_map;
        }

        $now  = ClientCrafter_Db::now();
        $data = array(
            'adapter'        => $adapter,
            'form_id'        => $form_id,
            'form_label'     => sanitize_text_field( (string) ( $input['form_label'] ?? $form_id ) ),
            'enabled'        => empty( $input['enabled'] ) ? 0 : 1,
            'field_map'      => wp_json_encode( $field_map ),
            'create_company' => empty( $input['create_company'] ) ? 0 : 1,
            'create_deal'    => empty( $input['create_deal'] ) ? 0 : 1,
            // Default reuse when omitted (Phase 2 product decision).
            'deal_reuse'     => array_key_exists( 'deal_reuse', $input ) ? ( empty( $input['deal_reuse'] ) ? 0 : 1 ) : 1,
            'pipeline_id'    => isset( $input['pipeline_id'] ) && $input['pipeline_id'] ? (int) $input['pipeline_id'] : null,
            'stage_id'       => isset( $input['stage_id'] ) && $input['stage_id'] ? (int) $input['stage_id'] : null,
            'owner_id'       => isset( $input['owner_id'] ) ? (int) $input['owner_id'] : 0,
            'dedupe_by'      => 'email',
            'updated_at'     => $now,
        );

        $existing = self::get_mapping_for_form( $adapter, $form_id );
        $table    = ClientCrafter_Db::table( 'form_mappings' );

        if ( $existing ) {
            $wpdb->update(
                $table,
                $data,
                array( 'id' => (int) $existing['id'] ),
                array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s' ),
                array( '%d' )
            );
            return self::get_mapping( (int) $existing['id'] );
        }

        $data['created_at'] = $now;
        $ok                 = $wpdb->insert(
            $table,
            $data,
            array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
        );
        if ( false === $ok ) {
            return new WP_Error( 'db_error', __( 'Could not save form mapping.', 'aix-agency-crm' ), array( 'status' => 500 ) );
        }
        return self::get_mapping( (int) $wpdb->insert_id );
    }

    /**
     * @param int $id Mapping ID.
     * @return true|WP_Error
     */
    public static function delete_mapping( $id ) {
        global $wpdb;
        if ( ! self::get_mapping( $id ) ) {
            return new WP_Error( 'not_found', __( 'Form mapping not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        $wpdb->delete( ClientCrafter_Db::table( 'form_mappings' ), array( 'id' => (int) $id ), array( '%d' ) );
        return true;
    }

    /**
     * Apply a field map to a flat submission array (form_field_id => value).
     *
     * @param array<string, mixed> $submission Flat submitted values.
     * @param array<string, string> $field_map CRM target => form field id.
     * @return array<string, mixed>
     */
    public static function apply_field_map( array $submission, array $field_map ) {
        $lead   = array(
            'email'          => '',
            'first_name'     => '',
            'last_name'      => '',
            'phone'          => '',
            'title'          => '',
            'company'        => '',
            'company_domain' => '',
            'deal_title'     => '',
            'deal_amount'    => 0,
            'note'           => '',
            'custom'         => array(),
        );

        foreach ( $field_map as $target => $source ) {
            $target = (string) $target;
            $source = (string) $source;
            if ( '' === $source || ! array_key_exists( $source, $submission ) ) {
                continue;
            }
            $raw = $submission[ $source ];
            if ( str_starts_with( $target, 'custom:' ) ) {
                $key = sanitize_key( substr( $target, 7 ) );
                if ( '' !== $key ) {
                    $lead['custom'][ $key ] = is_array( $raw ) ? $raw : sanitize_text_field( (string) $raw );
                }
                continue;
            }
            if ( ! in_array( $target, self::TARGET_FIELDS, true ) ) {
                continue;
            }
            if ( 'deal_amount' === $target ) {
                $lead['deal_amount'] = is_numeric( $raw ) ? (float) $raw : 0;
            } elseif ( 'note' === $target ) {
                $lead['note'] = wp_kses_post( (string) $raw );
            } elseif ( 'email' === $target ) {
                $email         = sanitize_email( (string) $raw );
                $lead['email'] = is_string( $email ) ? $email : '';
            } else {
                $lead[ $target ] = sanitize_text_field( (string) $raw );
            }
        }

        return $lead;
    }

    /**
     * Process a submission for an adapter/form (creates log row).
     *
     * @param string               $adapter     Adapter slug.
     * @param string               $form_id     Form ID.
     * @param array<string, mixed> $submission  Flat field values.
     * @param array<string, mixed> $context     Optional metadata.
     * @return array<string, mixed>
     */
    public static function process_submission( $adapter, $form_id, array $submission, array $context = array() ) {
        $mapping = self::get_mapping_for_form( $adapter, $form_id );
        if ( ! $mapping || empty( $mapping['enabled'] ) ) {
            return array(
                'ok'      => false,
                'skipped' => true,
                'reason'  => 'disabled',
            );
        }

        $log_id = self::insert_submission_log(
            array(
                'mapping_id' => (int) $mapping['id'],
                'adapter'    => $adapter,
                'form_id'    => $form_id,
                'status'     => 'pending',
                'payload'    => array(
                    'submission' => $submission,
                    'context'    => $context,
                ),
            )
        );

        return self::run_submission( $log_id, $mapping );
    }

    /**
     * Retry a failed/pending submission by log ID.
     *
     * @param int  $log_id         Submission log ID.
     * @param bool $enforce_access Apply the per-record view check to every record the retry would touch (REST retries by a signed-in user).
     * @return array<string, mixed>|WP_Error
     */
    public static function retry_submission( $log_id, $enforce_access = false ) {
        $log = self::get_submission( $log_id );
        if ( ! $log ) {
            return new WP_Error( 'not_found', __( 'Submission not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        if ( $enforce_access && ! self::can_access_submission( $log ) ) {
            return self::forbidden_error();
        }
        if ( 'success' === ( $log['status'] ?? '' ) ) {            return array(
                'ok'         => true,
                'log_id'     => (int) $log_id,
                'person_id'  => (int) ( $log['person_id'] ?? 0 ),
                'company_id' => (int) ( $log['company_id'] ?? 0 ),
                'deal_id'    => (int) ( $log['deal_id'] ?? 0 ),
                'created'    => false,
                'updated'    => false,
            );
        }
        $mapping = ! empty( $log['mapping_id'] ) ? self::get_mapping( (int) $log['mapping_id'] ) : null;
        if ( ! $mapping ) {
            $mapping = self::get_mapping_for_form( $log['adapter'], $log['form_id'] );
        }
        if ( ! $mapping ) {
            return new WP_Error( 'no_mapping', __( 'No mapping found for this submission.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        return self::run_submission( (int) $log_id, $mapping, $enforce_access );
    }

    /**
     * @return WP_Error
     */
    private static function forbidden_error() {
        return new WP_Error( 'rest_forbidden', __( 'You are not allowed to view this record.', 'aix-agency-crm' ), array( 'status' => rest_authorization_required_code() ) );
    }

    /**
     * Records a submission log row points at.
     *
     * @param array<string, mixed> $log Formatted submission.
     * @return array<int, array{0: string, 1: int}>
     */
    private static function submission_refs( array $log ) {
        $refs = array();
        foreach ( array(
            'person_id'  => 'people',
            'company_id' => 'companies',
            'deal_id'    => 'deals',
        ) as $column => $table ) {
            if ( ! empty( $log[ $column ] ) ) {
                $refs[] = array( $table, (int) $log[ $column ] );
            }
        }
        return $refs;
    }

    /**
     * @param array<string, mixed> $log Formatted submission.
     * @return bool
     */
    private static function can_access_submission( array $log ) {
        return ClientCrafter_Access::can_view_refs( self::submission_refs( $log ) );
    }

    /**
     * Check the per-record view permission for every existing record a lead
     * would update or reuse, before anything is written.
     *
     * @param array<string, mixed> $lead    Mapped lead.
     * @param array<string, mixed> $mapping Mapping config.
     * @return WP_Error|null Error when a matched record is not viewable.
     */
    private static function check_lead_access( array $lead, array $mapping ) {
        global $wpdb;

        $email = isset( $lead['email'] ) ? strtolower( trim( (string) $lead['email'] ) ) : '';
        if ( ! empty( $mapping['create_company'] ) && '' !== trim( (string) ( $lead['company'] ?? '' ) ) ) {
            $company_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id FROM %i WHERE name = %s LIMIT 1',
                    ClientCrafter_Db::table( 'companies' ),
                    $lead['company']
                )
            );
            if ( $company_id > 0 && ! ClientCrafter_Access::can_view_ref( 'companies', $company_id ) ) {
                return self::forbidden_error();
            }
        }
        if ( '' === $email ) {
            return null;
        }
        $person_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id FROM %i WHERE email = %s LIMIT 1',
                ClientCrafter_Db::table( 'people' ),
                $email
            )
        );
        if ( $person_id <= 0 ) {
            return null;
        }
        if ( ! ClientCrafter_Access::can_view_ref( 'people', $person_id ) ) {
            return self::forbidden_error();
        }
        $reuse = ! array_key_exists( 'deal_reuse', $mapping ) || ! empty( $mapping['deal_reuse'] );
        if ( ! empty( $mapping['create_deal'] ) && $reuse && self::resolve_stage( $mapping ) ) {
            $deal_id = self::find_open_deal_for_form( $person_id, $mapping );
            if ( $deal_id > 0 && ! ClientCrafter_Access::can_view_ref( 'deals', $deal_id ) ) {
                return self::forbidden_error();
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $args List filters.
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list_submissions( array $args = array() ) {
        global $wpdb;
        $table    = ClientCrafter_Db::table( 'form_submissions' );
        $page     = max( 1, (int) ( $args['page'] ?? 1 ) );
        $per_page = min( 100, max( 1, (int) ( $args['per_page'] ?? 25 ) ) );
        $offset   = ( $page - 1 ) * $per_page;
        $status   = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';

        // An empty status means "any status".
        $enforce = ! empty( $args['enforce_access'] ) && ClientCrafter_Access::is_restricted_mode();
        if ( $enforce ) {
            // Submissions point at the records they created or updated; hide the
            // ones whose records the user may not view, and count only the rest.
            $found = ClientCrafter_Access::scan(
                static function ( $limit, $cursor ) use ( $wpdb, $table, $status ) {
                    return $wpdb->get_results(
                        $wpdb->prepare(
                            'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) ORDER BY id DESC LIMIT %d OFFSET %d',
                            $table,
                            $status,
                            $status,
                            $limit,
                            $cursor
                        )
                    );
                },
                static function ( $row ) {
                    $log = self::format_submission( $row );
                    return $log && self::can_access_submission( $log );
                },
                $offset,
                $per_page
            );
            $rows  = $found['rows'];
            $total = $found['total'];
        } else {
            $total = (int) $wpdb->get_var(
                $wpdb->prepare( 'SELECT COUNT(1) FROM %i WHERE ( %s = \'\' OR status = %s )', $table, $status, $status )
            );
            $rows  = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) ORDER BY id DESC LIMIT %d OFFSET %d',
                    $table,
                    $status,
                    $status,
                    $per_page,
                    $offset
                )
            );
        }

        $items = array();
        foreach ( (array) $rows as $row ) {
            $formatted = self::format_submission( $row );
            if ( $formatted ) {
                $items[] = $formatted;
            }
        }

        return array(
            'items' => $items,
            'total' => $total,
        );
    }

    /**
     * Core create/update logic used by process and retry (testable without WP hooks).
     *
     * @param array<string, mixed> $lead           Mapped lead.
     * @param array<string, mixed> $mapping        Mapping config.
     * @param bool                 $enforce_access Check the per-record view permission of every matched record first. Visitor form submissions have no signed-in user and leave this off.
     * @return array{company_id: int, person_id: int, deal_id: int, created: bool, updated: bool}|WP_Error
     */
    public static function upsert_lead( array $lead, array $mapping, $enforce_access = false ) {
        global $wpdb;

        $email = isset( $lead['email'] ) ? strtolower( trim( (string) $lead['email'] ) ) : '';
        if ( '' === $email && '' === trim( (string) ( $lead['first_name'] ?? '' ) ) && '' === trim( (string) ( $lead['company'] ?? '' ) ) ) {
            return new WP_Error( 'empty_lead', __( 'Submission has no email, name, or company.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        if ( $enforce_access ) {
            $denied = self::check_lead_access( $lead, $mapping );
            if ( $denied ) {
                return $denied;
            }
        }

        $now        = ClientCrafter_Db::now();
        $company_id = 0;
        $created    = false;
        $updated    = false;

        if ( ! empty( $mapping['create_company'] ) && '' !== trim( (string) ( $lead['company'] ?? '' ) ) ) {
            $companies  = ClientCrafter_Db::table( 'companies' );
            $company_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE name = %s LIMIT 1",
                    $companies,
                    $lead['company']
                )
            );
            if ( $company_id <= 0 ) {
                $meta = array( 'source' => 'form:' . ( $mapping['adapter'] ?? 'unknown' ) );
                $wpdb->insert(
                    $companies,
                    array(
                        'name'       => $lead['company'],
                        'domain'     => (string) ( $lead['company_domain'] ?? '' ),
                        'status'     => 'prospect',
                        'metadata'   => wp_json_encode( $meta ),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ),
                    array( '%s', '%s', '%s', '%s', '%s', '%s' )
                );
                $company_id = (int) $wpdb->insert_id;
                $created    = true;
                if ( $company_id > 0 ) {
                    do_action( 'clientcrafter_record_created', 'companies', array( 'id' => $company_id, 'name' => $lead['company'] ) );
                }
            }
        }

        $people    = ClientCrafter_Db::table( 'people' );
        $person_id = 0;
        if ( '' !== $email ) {
            $person_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE email = %s LIMIT 1",
                    $people,
                    $email
                )
            );
        }

        $person_meta = array( 'source' => 'form:' . ( $mapping['adapter'] ?? 'unknown' ) );
        if ( ! empty( $lead['custom'] ) && is_array( $lead['custom'] ) && class_exists( 'ClientCrafter_Custom_Fields' ) ) {
            $merged_meta = ClientCrafter_Custom_Fields::merge_values_into_metadata( $person_meta, $lead['custom'], 'person' );
            if ( ! is_wp_error( $merged_meta ) ) {
                $person_meta = $merged_meta;
            }
        }
        $existing_meta = '';
        if ( $person_id > 0 ) {
            $existing_meta = $wpdb->get_var( $wpdb->prepare( "SELECT metadata FROM %i WHERE id = %d", $people, $person_id ) );
        }
        $person_metadata = ClientCrafter_Db::merge_metadata( $existing_meta, $person_meta );

        if ( $person_id > 0 ) {
            $row = array(
                'updated_at' => $now,
                'metadata'   => $person_metadata,
            );
            $formats = array( '%s', '%s' );
            foreach ( array( 'first_name', 'last_name', 'phone', 'title' ) as $col ) {
                if ( ! empty( $lead[ $col ] ) ) {
                    $row[ $col ] = $lead[ $col ];
                    $formats[]   = '%s';
                }
            }
            if ( $company_id > 0 ) {
                $row['company_id'] = $company_id;
                $formats[]         = '%d';
            }
            $wpdb->update( $people, $row, array( 'id' => $person_id ), $formats, array( '%d' ) );
            $updated = true;
        } else {
            $person_row = array(
                'first_name' => '' !== trim( (string) ( $lead['first_name'] ?? '' ) ) ? $lead['first_name'] : ( '' !== $email ? $email : __( 'Unknown', 'aix-agency-crm' ) ),
                'last_name'  => (string) ( $lead['last_name'] ?? '' ),
                'email'      => $email,
                'phone'      => (string) ( $lead['phone'] ?? '' ),
                'title'      => (string) ( $lead['title'] ?? '' ),
                'metadata'   => $person_metadata,
                'created_at' => $now,
                'updated_at' => $now,
            );
            $formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );
            if ( $company_id > 0 ) {
                $person_row = array( 'company_id' => $company_id ) + $person_row;
                $formats    = array_merge( array( '%d' ), $formats );
            }
            $wpdb->insert( $people, $person_row, $formats );
            $person_id = (int) $wpdb->insert_id;
            $created   = true;
            if ( $person_id > 0 ) {
                do_action( 'clientcrafter_record_created', 'people', array( 'id' => $person_id, 'email' => $email ) );
            }
        }

        $deal_id = 0;
        if ( ! empty( $mapping['create_deal'] ) && $person_id > 0 ) {
            $stage = self::resolve_stage( $mapping );
            if ( $stage ) {
                $reuse = ! array_key_exists( 'deal_reuse', $mapping ) || ! empty( $mapping['deal_reuse'] );
                if ( $reuse ) {
                    $deal_id = self::find_open_deal_for_form( $person_id, $mapping );
                }
                if ( $deal_id <= 0 ) {
                    $who = trim( (string) ( $lead['first_name'] ?? '' ) . ' ' . (string) ( $lead['last_name'] ?? '' ) );
                    if ( '' === $who ) {
                        $who = '' !== $email ? $email : (string) ( $lead['company'] ?? '' );
                    }
                    $title = trim( (string) ( $lead['deal_title'] ?? '' ) );
                    if ( '' === $title ) {
                        $title = sprintf(
                            /* translators: %s: person or company label */
                            __( 'Form lead — %s', 'aix-agency-crm' ),
                            $who
                        );
                    }
                    $deal_row = array(
                        'pipeline_id' => (int) $stage['pipeline_id'],
                        'stage_id'    => (int) $stage['id'],
                        'person_id'   => $person_id,
                        'title'       => $title,
                        'amount'      => (float) ( $lead['deal_amount'] ?? 0 ),
                        'currency'    => 'USD',
                        'status'      => 'open',
                        'position'    => 0,
                        'metadata'    => wp_json_encode(
                            array(
                                'source'      => 'form:' . ( $mapping['adapter'] ?? 'unknown' ),
                                'form_id'     => (string) ( $mapping['form_id'] ?? '' ),
                                'mapping_id'  => (int) ( $mapping['id'] ?? 0 ),
                            )
                        ),
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    );
                    $deal_formats = array( '%d', '%d', '%d', '%s', '%f', '%s', '%s', '%d', '%s', '%s', '%s' );
                    if ( $company_id > 0 ) {
                        $deal_row     = array(
                            'pipeline_id' => $deal_row['pipeline_id'],
                            'stage_id'    => $deal_row['stage_id'],
                            'company_id'  => $company_id,
                            'person_id'   => $person_id,
                        ) + $deal_row;
                        $deal_formats = array( '%d', '%d', '%d', '%d', '%s', '%f', '%s', '%s', '%d', '%s', '%s', '%s' );
                    }
                    $wpdb->insert( ClientCrafter_Db::table( 'deals' ), $deal_row, $deal_formats );
                    $deal_id = (int) $wpdb->insert_id;
                    if ( $deal_id > 0 ) {
                        $created = true;
                        do_action( 'clientcrafter_record_created', 'deals', array( 'id' => $deal_id ) );
                    }
                } else {
                    $updated = true;
                }
            }
        }

        $note = trim( (string) ( $lead['note'] ?? '' ) );
        if ( '' !== $note && $person_id > 0 ) {
            $wpdb->insert(
                ClientCrafter_Db::table( 'notes' ),
                array(
                    'entity_type' => 'person',
                    'entity_id'   => $person_id,
                    'body'        => $note,
                    'author_id'   => (int) ( $mapping['owner_id'] ?? 0 ),
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ),
                array( '%s', '%d', '%s', '%d', '%s', '%s' )
            );
        }

        return array(
            'company_id' => $company_id,
            'person_id'  => $person_id,
            'deal_id'    => $deal_id,
            'created'    => $created,
            'updated'    => $updated,
        );
    }

    /**
     * @param int                  $log_id         Log ID.
     * @param array<string, mixed> $mapping        Mapping.
     * @param bool                 $enforce_access Apply the per-record view check.
     * @return array<string, mixed>|WP_Error
     */
    private static function run_submission( $log_id, array $mapping, $enforce_access = false ) {
        global $wpdb;

        $log = self::get_submission( $log_id );
        if ( ! $log ) {
            return array(
                'ok'    => false,
                'error' => 'missing_log',
            );
        }

        $payload     = is_array( $log['payload'] ) ? $log['payload'] : array();
        $submission  = isset( $payload['submission'] ) && is_array( $payload['submission'] ) ? $payload['submission'] : array();
        $field_map   = isset( $mapping['field_map'] ) && is_array( $mapping['field_map'] ) ? $mapping['field_map'] : array();
        $lead        = self::apply_field_map( $submission, $field_map );
        $attempts    = (int) ( $log['attempts'] ?? 0 ) + 1;

        $result = self::upsert_lead( $lead, $mapping, $enforce_access );
        $table  = ClientCrafter_Db::table( 'form_submissions' );

        if ( is_wp_error( $result ) && 'rest_forbidden' === $result->get_error_code() ) {
            // Denied before any write: leave the log row untouched.
            return $result;
        }
        if ( is_wp_error( $result ) ) {
            $wpdb->update(
                $table,
                array(
                    'status'        => 'failed',
                    'error_message' => $result->get_error_message(),
                    'attempts'      => $attempts,
                    'processed_at'  => ClientCrafter_Db::now(),
                ),
                array( 'id' => (int) $log_id ),
                array( '%s', '%s', '%d', '%s' ),
                array( '%d' )
            );
            return array(
                'ok'      => false,
                'log_id'  => (int) $log_id,
                'error'   => $result->get_error_message(),
                'attempts'=> $attempts,
            );
        }

        $wpdb->update(
            $table,
            array(
                'status'        => 'success',
                'error_message' => '',
                'person_id'     => (int) $result['person_id'],
                'company_id'    => (int) $result['company_id'] ?: null,
                'deal_id'       => (int) $result['deal_id'] ?: null,
                'attempts'      => $attempts,
                'processed_at'  => ClientCrafter_Db::now(),
            ),
            array( 'id' => (int) $log_id ),
            array( '%s', '%s', '%d', '%d', '%d', '%d', '%s' ),
            array( '%d' )
        );

        do_action( 'clientcrafter_form_submission', $mapping['adapter'], $result );

        return array_merge(
            array(
                'ok'     => true,
                'log_id' => (int) $log_id,
            ),
            $result
        );
    }

    /**
     * @param array<string, mixed> $row Log insert.
     * @return int
     */
    private static function insert_submission_log( array $row ) {
        global $wpdb;
        $wpdb->insert(
            ClientCrafter_Db::table( 'form_submissions' ),
            array(
                'mapping_id' => isset( $row['mapping_id'] ) ? (int) $row['mapping_id'] : null,
                'adapter'    => sanitize_key( (string) ( $row['adapter'] ?? '' ) ),
                'form_id'    => sanitize_text_field( (string) ( $row['form_id'] ?? '' ) ),
                'status'     => sanitize_key( (string) ( $row['status'] ?? 'pending' ) ),
                'payload'    => wp_json_encode( $row['payload'] ?? array() ),
                'attempts'   => 0,
                'created_at' => ClientCrafter_Db::now(),
            ),
            array( '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
        );
        return (int) $wpdb->insert_id;
    }

    /**
     * @param int $id Log ID.
     * @return array<string, mixed>|null
     */
    public static function get_submission( $id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'form_submissions' );
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $table, (int) $id ) );
        return self::format_submission( $row );
    }

    /**
     * @param array<string, mixed> $mapping Mapping.
     * @return array{id: int, pipeline_id: int}|null
     */
    private static function resolve_stage( array $mapping ) {
        global $wpdb;

        $stage_id    = isset( $mapping['stage_id'] ) ? (int) $mapping['stage_id'] : 0;
        $pipeline_id = isset( $mapping['pipeline_id'] ) ? (int) $mapping['pipeline_id'] : 0;
        $stages      = ClientCrafter_Db::table( 'stages' );

        if ( $stage_id > 0 ) {
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT id, pipeline_id FROM %i WHERE id = %d", $stages, $stage_id ) );
            if ( $row ) {
                return array(
                    'id'          => (int) $row->id,
                    'pipeline_id' => (int) $row->pipeline_id,
                );
            }
        }

        if ( $pipeline_id <= 0 ) {
            $pipelines   = ClientCrafter_Db::table( 'pipelines' );
            $pipeline_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i ORDER BY is_default DESC, id ASC LIMIT 1", $pipelines ) );
        }
        if ( $pipeline_id <= 0 ) {
            return null;
        }

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, pipeline_id FROM %i WHERE pipeline_id = %d ORDER BY position ASC, id ASC LIMIT 1",
                $stages,
                $pipeline_id
            )
        );
        if ( ! $row ) {
            return null;
        }
        return array(
            'id'          => (int) $row->id,
            'pipeline_id' => (int) $row->pipeline_id,
        );
    }

    /**
     * @param mixed $map Raw field map.
     * @return array<string, string>|WP_Error
     */
    private static function sanitize_field_map( $map ) {
        if ( ! is_array( $map ) ) {
            return array();
        }
        $out = array();
        foreach ( $map as $target => $source ) {
            $target = (string) $target;
            $source = sanitize_text_field( (string) $source );
            if ( '' === $source ) {
                continue;
            }
            if ( str_starts_with( $target, 'custom:' ) ) {
                $key = sanitize_key( substr( $target, 7 ) );
                if ( '' !== $key ) {
                    $out[ 'custom:' . $key ] = $source;
                }
                continue;
            }
            $target = sanitize_key( $target );
            if ( in_array( $target, self::TARGET_FIELDS, true ) ) {
                $out[ $target ] = $source;
            }
        }
        return $out;
    }

    /**
     * Find an open deal for this person that originated from the same form mapping.
     *
     * Prefers metadata.mapping_id / form_id match; falls back to person + open status
     * when the deal was created before Phase 2 metadata.
     *
     * @param int                  $person_id Person ID.
     * @param array<string, mixed> $mapping   Form mapping.
     * @return int Deal ID or 0.
     */
    public static function find_open_deal_for_form( $person_id, array $mapping ) {
        global $wpdb;

        $person_id = (int) $person_id;
        if ( $person_id <= 0 ) {
            return 0;
        }

        $deals      = ClientCrafter_Db::table( 'deals' );
        $mapping_id = (int) ( $mapping['id'] ?? 0 );
        $form_id    = (string) ( $mapping['form_id'] ?? '' );
        $adapter    = (string) ( $mapping['adapter'] ?? '' );
        $source     = 'form:' . $adapter;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, metadata FROM %i WHERE person_id = %d AND status = %s ORDER BY id DESC LIMIT 25",
                $deals,
                $person_id,
                'open'
            )
        );

        $fallback = 0;
        foreach ( (array) $rows as $row ) {
            $meta = ClientCrafter_Db::decode_metadata( $row->metadata ?? '' );
            $mid  = isset( $meta['mapping_id'] ) ? (int) $meta['mapping_id'] : 0;
            $fid  = isset( $meta['form_id'] ) ? (string) $meta['form_id'] : '';
            $src  = isset( $meta['source'] ) ? (string) $meta['source'] : '';
            if ( $mapping_id > 0 && $mid === $mapping_id ) {
                return (int) $row->id;
            }
            if ( '' !== $form_id && $fid === $form_id && ( '' === $src || $src === $source ) ) {
                return (int) $row->id;
            }
            if ( $fallback <= 0 && ( '' === $src || str_starts_with( $src, 'form:' ) ) ) {
                $fallback = (int) $row->id;
            }
        }

        return $fallback;
    }

    /**
     * Delete form submission log rows older than the retention setting.
     *
     * @return int Number of rows deleted.
     */
    public static function prune_old_submissions() {
        global $wpdb;

        $days = ClientCrafter_Settings::submission_retention_days();
        if ( $days <= 0 ) {
            return 0;
        }

        $table  = ClientCrafter_Db::table( 'form_submissions' );
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
        $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s", $table, $cutoff ) );
        return false === $deleted ? 0 : (int) $deleted;
    }

    /**
     * Pure helper for tests: whether a mapping should reuse an open deal.
     *
     * @param array<string, mixed> $mapping Mapping row/array.
     * @return bool
     */
    public static function should_reuse_deal( array $mapping ) {
        if ( ! array_key_exists( 'deal_reuse', $mapping ) ) {
            return true;
        }
        return ! empty( $mapping['deal_reuse'] );
    }

    /**
     * @param object|null $row DB row.
     * @return array<string, mixed>|null
     */
    private static function format_mapping( $row ) {
        if ( ! is_object( $row ) ) {
            return null;
        }
        return array(
            'id'             => (int) $row->id,
            'adapter'        => (string) $row->adapter,
            'form_id'        => (string) $row->form_id,
            'form_label'     => (string) $row->form_label,
            'enabled'        => (int) $row->enabled === 1,
            'field_map'      => ClientCrafter_Db::decode_metadata( $row->field_map ?? '' ),
            'create_company' => (int) $row->create_company === 1,
            'create_deal'    => (int) $row->create_deal === 1,
            'deal_reuse'     => ! isset( $row->deal_reuse ) || (int) $row->deal_reuse === 1,
            'pipeline_id'    => null === $row->pipeline_id ? null : (int) $row->pipeline_id,
            'stage_id'       => null === $row->stage_id ? null : (int) $row->stage_id,
            'owner_id'       => (int) $row->owner_id,
            'dedupe_by'      => (string) $row->dedupe_by,
            'created_at'     => (string) $row->created_at,
            'updated_at'     => (string) $row->updated_at,
        );
    }

    /**
     * @param object|null $row DB row.
     * @return array<string, mixed>|null
     */
    private static function format_submission( $row ) {
        if ( ! is_object( $row ) ) {
            return null;
        }
        return array(
            'id'            => (int) $row->id,
            'mapping_id'    => null === $row->mapping_id ? null : (int) $row->mapping_id,
            'adapter'       => (string) $row->adapter,
            'form_id'       => (string) $row->form_id,
            'status'        => (string) $row->status,
            'payload'       => ClientCrafter_Db::decode_metadata( $row->payload ?? '' ),
            'error_message' => (string) ( $row->error_message ?? '' ),
            'person_id'     => null === $row->person_id ? null : (int) $row->person_id,
            'company_id'    => null === $row->company_id ? null : (int) $row->company_id,
            'deal_id'       => null === $row->deal_id ? null : (int) $row->deal_id,
            'attempts'      => (int) $row->attempts,
            'created_at'    => (string) $row->created_at,
            'processed_at'  => $row->processed_at ? (string) $row->processed_at : null,
        );
    }
}
