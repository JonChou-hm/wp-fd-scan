<?php
/**
 * WordPress privacy exporters and erasers for AIX Agency CRM data.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Export and erase personal data stored in AIX Agency CRM tables.
 *
 * Wired into Tools → Export/Erase Personal Data via email lookup.
 */
class ClientCrafter_Privacy {

    public const EXPORTER_PEOPLE    = 'clientcrafter-people';
    public const EXPORTER_COMPANIES = 'clientcrafter-companies';
    public const ERASER_PEOPLE      = 'clientcrafter-people';
    public const ERASER_COMPANIES   = 'clientcrafter-companies';

    /**
     * Register privacy exporters.
     *
     * @param array<string, array<string, mixed>> $exporters Existing exporters.
     * @return array<string, array<string, mixed>>
     */
    public static function register_exporters( $exporters ) {
        if ( ! is_array( $exporters ) ) {
            $exporters = array();
        }

        $exporters[ self::EXPORTER_PEOPLE ] = array(
            'exporter_friendly_name' => __( 'AIX Agency CRM People', 'aix-agency-crm' ),
            'callback'           => array( __CLASS__, 'export_people' ),
        );

        $exporters[ self::EXPORTER_COMPANIES ] = array(
            'exporter_friendly_name' => __( 'AIX Agency CRM Companies', 'aix-agency-crm' ),
            'callback'           => array( __CLASS__, 'export_companies' ),
        );

        return $exporters;
    }

    /**
     * Register privacy erasers.
     *
     * @param array<string, array<string, mixed>> $erasers Existing erasers.
     * @return array<string, array<string, mixed>>
     */
    public static function register_erasers( $erasers ) {
        if ( ! is_array( $erasers ) ) {
            $erasers = array();
        }

        $erasers[ self::ERASER_PEOPLE ] = array(
            'exporter_friendly_name' => __( 'AIX Agency CRM People', 'aix-agency-crm' ),
            'callback'           => array( __CLASS__, 'erase_people' ),
        );

        $erasers[ self::ERASER_COMPANIES ] = array(
            'exporter_friendly_name' => __( 'AIX Agency CRM Companies', 'aix-agency-crm' ),
            'callback'           => array( __CLASS__, 'erase_companies' ),
        );

        return $erasers;
    }

    /**
     * Export people (and related notes/tasks/deals) matching an email.
     *
     * @param string $email Requested email.
     * @param int    $page  1-based page (unused; dataset is small per email).
     * @return array{data: array<int, array<string, mixed>>, done: bool}
     */
    public static function export_people( $email, $page = 1 ) {
        unset( $page );
        $email = self::normalize_email( $email );
        if ( '' === $email ) {
            return array(
                'data' => array(),
                'done' => true,
            );
        }

        $people = self::people_for_email( $email );
        $data   = array();

        foreach ( $people as $person ) {
            $person_id = (int) $person['id'];
            $data[]    = array(
                'group_id'          => self::EXPORTER_PEOPLE,
                'group_label'       => __( 'AIX Agency CRM People', 'aix-agency-crm' ),
                'group_description' => __( 'Contact records stored by the AIX Agency CRM plugin.', 'aix-agency-crm' ),
                'item_id'           => 'clientcrafter-person-' . $person_id,
                'data'              => self::person_export_fields( $person ),
            );

            foreach ( self::notes_for_entity( 'person', $person_id ) as $note ) {
                $data[] = array(
                    'group_id'    => self::EXPORTER_PEOPLE,
                    'group_label' => __( 'AIX Agency CRM People', 'aix-agency-crm' ),
                    'item_id'     => 'clientcrafter-person-note-' . (int) $note['id'],
                    'data'        => array(
                        array(
                            'name'  => __( 'Note', 'aix-agency-crm' ),
                            'value' => (string) ( $note['body'] ?? '' ),
                        ),
                        array(
                            'name'  => __( 'Created', 'aix-agency-crm' ),
                            'value' => (string) ( $note['created_at'] ?? '' ),
                        ),
                    ),
                );
            }

            foreach ( self::tasks_for_person( $person_id ) as $task ) {
                $data[] = array(
                    'group_id'    => self::EXPORTER_PEOPLE,
                    'group_label' => __( 'AIX Agency CRM People', 'aix-agency-crm' ),
                    'item_id'     => 'clientcrafter-person-task-' . (int) $task['id'],
                    'data'        => array(
                        array(
                            'name'  => __( 'Task', 'aix-agency-crm' ),
                            'value' => (string) ( $task['title'] ?? '' ),
                        ),
                        array(
                            'name'  => __( 'Details', 'aix-agency-crm' ),
                            'value' => (string) ( $task['body'] ?? '' ),
                        ),
                        array(
                            'name'  => __( 'Status', 'aix-agency-crm' ),
                            'value' => (string) ( $task['status'] ?? '' ),
                        ),
                    ),
                );
            }

            foreach ( self::deals_for_person( $person_id ) as $deal ) {
                $data[] = array(
                    'group_id'    => self::EXPORTER_PEOPLE,
                    'group_label' => __( 'AIX Agency CRM People', 'aix-agency-crm' ),
                    'item_id'     => 'clientcrafter-person-deal-' . (int) $deal['id'],
                    'data'        => array(
                        array(
                            'name'  => __( 'Deal', 'aix-agency-crm' ),
                            'value' => (string) ( $deal['title'] ?? '' ),
                        ),
                        array(
                            'name'  => __( 'Amount', 'aix-agency-crm' ),
                            'value' => (string) ( $deal['amount'] ?? '' ) . ' ' . (string) ( $deal['currency'] ?? '' ),
                        ),
                        array(
                            'name'  => __( 'Status', 'aix-agency-crm' ),
                            'value' => (string) ( $deal['status'] ?? '' ),
                        ),
                    ),
                );
            }
        }

        return array(
            'data' => $data,
            'done' => true,
        );
    }

    /**
     * Export companies linked to people with the given email.
     *
     * @param string $email Requested email.
     * @param int    $page  Unused.
     * @return array{data: array<int, array<string, mixed>>, done: bool}
     */
    public static function export_companies( $email, $page = 1 ) {
        unset( $page );
        $email = self::normalize_email( $email );
        if ( '' === $email ) {
            return array(
                'data' => array(),
                'done' => true,
            );
        }

        $companies = self::companies_for_email( $email );
        $data      = array();

        foreach ( $companies as $company ) {
            $company_id = (int) $company['id'];
            $data[]     = array(
                'group_id'          => self::EXPORTER_COMPANIES,
                'group_label'       => __( 'AIX Agency CRM Companies', 'aix-agency-crm' ),
                'group_description' => __( 'Company records linked to this person in AIX Agency CRM.', 'aix-agency-crm' ),
                'item_id'           => 'clientcrafter-company-' . $company_id,
                'data'              => self::company_export_fields( $company ),
            );

            foreach ( self::notes_for_entity( 'company', $company_id ) as $note ) {
                $data[] = array(
                    'group_id'    => self::EXPORTER_COMPANIES,
                    'group_label' => __( 'AIX Agency CRM Companies', 'aix-agency-crm' ),
                    'item_id'     => 'clientcrafter-company-note-' . (int) $note['id'],
                    'data'        => array(
                        array(
                            'name'  => __( 'Note', 'aix-agency-crm' ),
                            'value' => (string) ( $note['body'] ?? '' ),
                        ),
                    ),
                );
            }
        }

        return array(
            'data' => $data,
            'done' => true,
        );
    }

    /**
     * Erase people matching an email and unlink related CRM rows.
     *
     * @param string $email Requested email.
     * @param int    $page  Unused.
     * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
     */
    public static function erase_people( $email, $page = 1 ) {
        unset( $page );
        $email = self::normalize_email( $email );
        if ( '' === $email ) {
            return self::eraser_response( false, false, array() );
        }

        $people      = self::people_for_email( $email );
        $company_ids = array();
        $removed     = false;
        $retained    = false;
        $messages    = array();

        foreach ( $people as $person ) {
            if ( ! empty( $person['company_id'] ) ) {
                $company_ids[] = (int) $person['company_id'];
            }
            $person_id = (int) $person['id'];
            self::delete_notes_for_entity( 'person', $person_id );
            self::delete_activities_for_entity( 'person', $person_id );
            self::delete_tasks_for_person( $person_id );
            self::unlink_deals_for_person( $person_id );
            self::delete_form_submissions_for_person( $person_id, $email );
            self::delete_person( $person_id );
            $removed    = true;
            $messages[] = sprintf(
                /* translators: %d: person ID */
                __( 'Removed AIX Agency CRM person #%d and related notes/tasks.', 'aix-agency-crm' ),
                $person_id
            );
        }

        // Also catch sole-trader companies matched by person name/email (not only company_id).
        foreach ( $people as $person ) {
            foreach ( self::sole_trader_company_ids_for_person( $person, $email ) as $sole_id ) {
                $company_ids[] = $sole_id;
            }
        }

        // Remove orphan companies that no longer have contacts (before the companies eraser runs).
        foreach ( array_unique( $company_ids ) as $company_id ) {
            if ( self::count_people_for_company( $company_id ) > 0 ) {
                $retained   = true;
                $messages[] = sprintf(
                    /* translators: %d: company ID */
                    __( 'Retained AIX Agency CRM company #%d because other contacts remain.', 'aix-agency-crm' ),
                    $company_id
                );
                continue;
            }
            self::delete_notes_for_entity( 'company', $company_id );
            self::delete_activities_for_entity( 'company', $company_id );
            self::unlink_company_from_deals_and_tasks( $company_id );
            self::delete_company( $company_id );
            $removed    = true;
            $messages[] = sprintf(
                /* translators: %d: company ID */
                __( 'Removed orphan AIX Agency CRM company #%d.', 'aix-agency-crm' ),
                $company_id
            );
        }

        return self::eraser_response( $removed, $retained, $messages );
    }

    /**
     * Erase companies whose domain matches the email host (non-consumer domains).
     *
     * Linked-company cleanup runs in erase_people first so orphan companies are
     * removed even when this eraser runs after people are gone.
     *
     * @param string $email Requested email.
     * @param int    $page  Unused.
     * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
     */
    public static function erase_companies( $email, $page = 1 ) {
        unset( $page );
        $email = self::normalize_email( $email );
        if ( '' === $email ) {
            return self::eraser_response( false, false, array() );
        }

        $company_ids = self::company_ids_by_email_domain( $email );
        $removed     = false;
        $retained    = false;
        $messages    = array();

        foreach ( $company_ids as $company_id ) {
            if ( self::count_people_for_company( $company_id ) > 0 ) {
                $retained   = true;
                $messages[] = sprintf(
                    /* translators: %d: company ID */
                    __( 'Retained AIX Agency CRM company #%d because other contacts remain.', 'aix-agency-crm' ),
                    $company_id
                );
                continue;
            }

            self::delete_notes_for_entity( 'company', $company_id );
            self::delete_activities_for_entity( 'company', $company_id );
            self::unlink_company_from_deals_and_tasks( $company_id );
            self::delete_company( $company_id );
            $removed    = true;
            $messages[] = sprintf(
                /* translators: %d: company ID */
                __( 'Removed AIX Agency CRM company #%d (domain matched email host).', 'aix-agency-crm' ),
                $company_id
            );
        }

        return self::eraser_response( $removed, $retained, $messages );
    }

    /**
     * @param string $email Raw email.
     * @return string
     */
    private static function normalize_email( $email ) {
        $email = is_string( $email ) ? trim( $email ) : '';
        if ( '' === $email ) {
            return '';
        }
        $sanitized = sanitize_email( $email );
        return is_string( $sanitized ) ? strtolower( $sanitized ) : '';
    }

    /**
     * @param string $email Normalized email.
     * @return array<int, array<string, mixed>>
     */
    private static function people_for_email( $email ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'people' );
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE LOWER(email) = %s ORDER BY id ASC",
                $table,
                $email
            )
        );

        $out = array();
        foreach ( (array) $rows as $row ) {
            $formatted = ClientCrafter_Db::format_row( $row );
            if ( $formatted ) {
                $out[] = $formatted;
            }
        }
        return $out;
    }

    /**
     * @param string $email Normalized email.
     * @return array<int, array<string, mixed>>
     */
    private static function companies_for_email( $email ) {
        $ids = self::company_ids_for_email_context( $email );
        $out = array();
        foreach ( $ids as $id ) {
            $company = self::fetch_company( $id );
            if ( $company ) {
                $out[] = $company;
            }
        }
        return $out;
    }

    /**
     * Company IDs linked to people with this email, or whose domain matches the email host.
     *
     * @param string $email Normalized email.
     * @return int[]
     */
    private static function company_ids_for_email_context( $email ) {
        $ids = array();

        foreach ( self::people_for_email( $email ) as $person ) {
            if ( ! empty( $person['company_id'] ) ) {
                $ids[] = (int) $person['company_id'];
            }
            foreach ( self::sole_trader_company_ids_for_person( $person, $email ) as $sole_id ) {
                $ids[] = $sole_id;
            }
        }

        foreach ( self::company_ids_by_email_domain( $email ) as $id ) {
            $ids[] = $id;
        }

        $ids = array_values( array_unique( array_filter( $ids ) ) );
        sort( $ids );
        return $ids;
    }

    /**
     * Sole-trader / personal companies: name equals the person's full name or email,
     * or domain equals the email (mis-entered as a domain).
     *
     * @param array<string, mixed> $person Person row.
     * @param string               $email  Normalized email.
     * @return int[]
     */
    private static function sole_trader_company_ids_for_person( array $person, $email ) {
        global $wpdb;
        if ( ! class_exists( 'ClientCrafter_Db' ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            return array();
        }

        $full_name = strtolower(
            trim( (string) ( $person['first_name'] ?? '' ) . ' ' . (string) ( $person['last_name'] ?? '' ) )
        );
        $candidates = array_filter(
            array_unique(
                array(
                    $full_name,
                    strtolower( (string) $email ),
                )
            )
        );
        if ( ! $candidates ) {
            return array();
        }

        $companies = ClientCrafter_Db::table( 'companies' );
        $ids       = array();
        foreach ( $candidates as $needle ) {
            if ( '' === $needle ) {
                continue;
            }
            $found = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE LOWER(TRIM(name)) = %s OR LOWER(TRIM(domain)) = %s",
                    $companies,
                    $needle,
                    $needle
                )
            );
            foreach ( (array) $found as $id ) {
                $ids[] = (int) $id;
            }
        }
        return $ids;
    }

    /**
     * @param string $email Normalized email.
     * @return int[]
     */
    private static function company_ids_by_email_domain( $email ) {
        global $wpdb;

        $host = '';
        if ( false !== strpos( $email, '@' ) ) {
            $host = strtolower( substr( $email, strpos( $email, '@' ) + 1 ) );
        }

        $consumer_hosts = array( 'gmail.com', 'googlemail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com', 'aol.com', 'me.com', 'msn.com', 'proton.me', 'protonmail.com' );
        if ( '' === $host || in_array( $host, $consumer_hosts, true ) ) {
            return array();
        }

        $companies  = ClientCrafter_Db::table( 'companies' );
        $domain_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT id FROM %i WHERE LOWER(domain) = %s OR LOWER(domain) = %s",
                $companies,
                $host,
                'www.' . $host
            )
        );

        $ids = array();
        foreach ( (array) $domain_ids as $id ) {
            $ids[] = (int) $id;
        }
        return $ids;
    }

    /**
     * @param int $id Company ID.
     * @return array<string, mixed>|null
     */
    private static function fetch_company( $id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'companies' );
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $table, $id ) );
        return ClientCrafter_Db::format_row( $row );
    }

    /**
     * @param array<string, mixed> $person Person row.
     * @return array<int, array{name: string, value: string}>
     */
    private static function person_export_fields( array $person ) {
        $name = trim( (string) ( $person['first_name'] ?? '' ) . ' ' . (string) ( $person['last_name'] ?? '' ) );
        $rows = array(
            array(
                'name'  => __( 'Name', 'aix-agency-crm' ),
                'value' => $name,
            ),
            array(
                'name'  => __( 'Email', 'aix-agency-crm' ),
                'value' => (string) ( $person['email'] ?? '' ),
            ),
            array(
                'name'  => __( 'Phone', 'aix-agency-crm' ),
                'value' => (string) ( $person['phone'] ?? '' ),
            ),
            array(
                'name'  => __( 'Job title', 'aix-agency-crm' ),
                'value' => (string) ( $person['title'] ?? '' ),
            ),
            array(
                'name'  => __( 'Company ID', 'aix-agency-crm' ),
                'value' => isset( $person['company_id'] ) ? (string) (int) $person['company_id'] : '',
            ),
            array(
                'name'  => __( 'Created', 'aix-agency-crm' ),
                'value' => (string) ( $person['created_at'] ?? '' ),
            ),
        );
        $meta = isset( $person['metadata'] ) && is_array( $person['metadata'] )
            ? $person['metadata']
            : ClientCrafter_Db::decode_metadata( $person['metadata'] ?? '' );
        if ( class_exists( 'ClientCrafter_Custom_Fields' ) ) {
            $rows = array_merge( $rows, ClientCrafter_Custom_Fields::privacy_export_rows( $meta, 'person' ) );
        }
        return $rows;
    }

    /**
     * @param array<string, mixed> $company Company row.
     * @return array<int, array{name: string, value: string}>
     */
    private static function company_export_fields( array $company ) {
        $rows = array(
            array(
                'name'  => __( 'Company name', 'aix-agency-crm' ),
                'value' => (string) ( $company['name'] ?? '' ),
            ),
            array(
                'name'  => __( 'Domain', 'aix-agency-crm' ),
                'value' => (string) ( $company['domain'] ?? '' ),
            ),
            array(
                'name'  => __( 'Industry', 'aix-agency-crm' ),
                'value' => (string) ( $company['industry'] ?? '' ),
            ),
            array(
                'name'  => __( 'Status', 'aix-agency-crm' ),
                'value' => (string) ( $company['status'] ?? '' ),
            ),
            array(
                'name'  => __( 'Created', 'aix-agency-crm' ),
                'value' => (string) ( $company['created_at'] ?? '' ),
            ),
        );
        $meta = isset( $company['metadata'] ) && is_array( $company['metadata'] )
            ? $company['metadata']
            : ClientCrafter_Db::decode_metadata( $company['metadata'] ?? '' );
        if ( class_exists( 'ClientCrafter_Custom_Fields' ) ) {
            $rows = array_merge( $rows, ClientCrafter_Custom_Fields::privacy_export_rows( $meta, 'company' ) );
        }
        return $rows;
    }

    /**
     * @param string $entity_type Entity type.
     * @param int    $entity_id   Entity ID.
     * @return array<int, array<string, mixed>>
     */
    private static function notes_for_entity( $entity_type, $entity_id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'notes' );
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE entity_type = %s AND entity_id = %d ORDER BY id ASC",
                $table,
                $entity_type,
                $entity_id
            )
        );
        $out = array();
        foreach ( (array) $rows as $row ) {
            $formatted = ClientCrafter_Db::format_row( $row );
            if ( $formatted ) {
                $out[] = $formatted;
            }
        }
        return $out;
    }

    /**
     * @param int $person_id Person ID.
     * @return array<int, array<string, mixed>>
     */
    private static function tasks_for_person( $person_id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'tasks' );
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE person_id = %d ORDER BY id ASC",
                $table,
                $person_id
            )
        );
        $out = array();
        foreach ( (array) $rows as $row ) {
            $formatted = ClientCrafter_Db::format_row( $row );
            if ( $formatted ) {
                $out[] = $formatted;
            }
        }
        return $out;
    }

    /**
     * @param int $person_id Person ID.
     * @return array<int, array<string, mixed>>
     */
    private static function deals_for_person( $person_id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'deals' );
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE person_id = %d ORDER BY id ASC",
                $table,
                $person_id
            )
        );
        $out = array();
        foreach ( (array) $rows as $row ) {
            $formatted = ClientCrafter_Db::format_row( $row );
            if ( $formatted ) {
                $out[] = $formatted;
            }
        }
        return $out;
    }

    /**
     * @param string $entity_type Entity type.
     * @param int    $entity_id   Entity ID.
     */
    private static function delete_notes_for_entity( $entity_type, $entity_id ) {
        global $wpdb;
        $wpdb->delete(
            ClientCrafter_Db::table( 'notes' ),
            array(
                'entity_type' => $entity_type,
                'entity_id'   => $entity_id,
            ),
            array( '%s', '%d' )
        );
    }

    /**
     * @param string $entity_type Entity type.
     * @param int    $entity_id   Entity ID.
     */
    private static function delete_activities_for_entity( $entity_type, $entity_id ) {
        global $wpdb;
        $wpdb->delete(
            ClientCrafter_Db::table( 'activities' ),
            array(
                'entity_type' => $entity_type,
                'entity_id'   => $entity_id,
            ),
            array( '%s', '%d' )
        );
    }

    /**
     * @param int $person_id Person ID.
     */
    private static function delete_tasks_for_person( $person_id ) {
        global $wpdb;
        $wpdb->delete(
            ClientCrafter_Db::table( 'tasks' ),
            array( 'person_id' => $person_id ),
            array( '%d' )
        );
    }

    /**
     * @param int $person_id Person ID.
     */
    private static function unlink_deals_for_person( $person_id ) {
        global $wpdb;
        $wpdb->update(
            ClientCrafter_Db::table( 'deals' ),
            array( 'person_id' => null ),
            array( 'person_id' => $person_id ),
            array( '%d' ),
            array( '%d' )
        );
    }

    /**
     * Remove form submission logs tied to a person or containing their email.
     *
     * @param int    $person_id Person ID.
     * @param string $email     Normalized email.
     */
    private static function delete_form_submissions_for_person( $person_id, $email ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'form_submissions' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( $exists !== $table ) {
            return;
        }
        $wpdb->delete( $table, array( 'person_id' => $person_id ), array( '%d' ) );
        if ( '' !== $email ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM %i WHERE payload LIKE %s",
                    $table,
                    '%' . $wpdb->esc_like( $email ) . '%'
                )
            );
        }
    }

    /**
     * @param int $person_id Person ID.
     */
    private static function delete_person( $person_id ) {
        global $wpdb;
        $wpdb->delete(
            ClientCrafter_Db::table( 'people' ),
            array( 'id' => $person_id ),
            array( '%d' )
        );
    }

    /**
     * @param int $company_id Company ID.
     * @return int
     */
    private static function count_people_for_company( $company_id ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'people' );
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(1) FROM %i WHERE company_id = %d",
                $table,
                $company_id
            )
        );
    }

    /**
     * @param int $company_id Company ID.
     */
    private static function unlink_company_from_deals_and_tasks( $company_id ) {
        global $wpdb;
        $wpdb->update(
            ClientCrafter_Db::table( 'deals' ),
            array( 'company_id' => null ),
            array( 'company_id' => $company_id ),
            array( '%d' ),
            array( '%d' )
        );
        $wpdb->update(
            ClientCrafter_Db::table( 'tasks' ),
            array( 'company_id' => null ),
            array( 'company_id' => $company_id ),
            array( '%d' ),
            array( '%d' )
        );
    }

    /**
     * @param int $company_id Company ID.
     */
    private static function delete_company( $company_id ) {
        global $wpdb;
        $wpdb->delete(
            ClientCrafter_Db::table( 'companies' ),
            array( 'id' => $company_id ),
            array( '%d' )
        );
    }

    /**
     * @param bool     $removed  Whether items were removed.
     * @param bool     $retained Whether items were retained.
     * @param string[] $messages Human messages.
     * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
     */
    private static function eraser_response( $removed, $retained, array $messages ) {
        return array(
            'items_removed'  => (bool) $removed,
            'items_retained' => (bool) $retained,
            'messages'       => $messages,
            'done'           => true,
        );
    }
}
