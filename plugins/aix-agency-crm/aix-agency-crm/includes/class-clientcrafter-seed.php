<?php
/**
 * Sample agency dataset for demos.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Seeds realistic agency CRM records when tables are empty.
 */
class ClientCrafter_Seed {

    /**
     * @return array<string, int>|WP_Error
     */
    public static function seed_sample() {
        global $wpdb;

        $companies = ClientCrafter_Db::table( 'companies' );
        $count     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i", $companies ) );
        if ( $count > 0 ) {
            return new WP_Error(
                'not_empty',
                __( 'Sample data is only available on an empty CRM.', 'aix-agency-crm' ),
                array( 'status' => 409 )
            );
        }

        ClientCrafter_Db::seed_default_pipeline();
        $now = ClientCrafter_Db::now();

        $pipeline_id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare( 'SELECT id FROM %i ORDER BY is_default DESC, id ASC LIMIT 1', ClientCrafter_Db::table( 'pipelines' ) )
        );
        $stages      = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                'SELECT id, slug FROM %i WHERE pipeline_id = %d ORDER BY position ASC',
                ClientCrafter_Db::table( 'stages' ),
                $pipeline_id
            )
        );
        $stage_by_slug = array();
        foreach ( (array) $stages as $stage ) {
            $stage_by_slug[ $stage->slug ] = (int) $stage->id;
        }

        $company_rows = array(
            array( 'Northwind Studio', 'northwind.studio', 'Design Agency', 'active' ),
            array( 'Harbor & Co.', 'harborco.com', 'E-commerce', 'active' ),
            array( 'BrightWave Media', 'brightwave.io', 'Publishing', 'active' ),
            array( 'Pulse Digital', 'pulsedigital.com', 'SaaS', 'prospect' ),
        );

        $company_ids = array();
        foreach ( $company_rows as $row ) {
            $wpdb->insert(
                $companies,
                array(
                    'name'       => $row[0],
                    'domain'     => $row[1],
                    'industry'   => $row[2],
                    'status'     => $row[3],
                    'created_at' => $now,
                    'updated_at' => $now,
                ),
                array( '%s', '%s', '%s', '%s', '%s', '%s' )
            );
            $company_ids[] = (int) $wpdb->insert_id;
        }

        $people = ClientCrafter_Db::table( 'people' );
        $people_defs = array(
            array( 0, 'Sarah', 'Jenkins', 'sarah@northwind.studio', 'Account Director' ),
            array( 1, 'David', 'Chen', 'david@harborco.com', 'Marketing Lead' ),
            array( 2, 'Marcus', 'Miller', 'marcus@brightwave.io', 'Editor' ),
            array( 0, 'Priya', 'Shah', 'priya@pulsedigital.com', 'VP Growth' ),
            array( 1, 'Elena', 'Ruiz', 'elena@harborco.com', 'Founder' ),
        );
        $person_ids = array();
        foreach ( $people_defs as $def ) {
            $wpdb->insert(
                $people,
                array(
                    'company_id' => $company_ids[ $def[0] ],
                    'first_name' => $def[1],
                    'last_name'  => $def[2],
                    'email'      => $def[3],
                    'title'      => $def[4],
                    'created_at' => $now,
                    'updated_at' => $now,
                ),
                array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
            );
            $person_ids[] = (int) $wpdb->insert_id;
        }

        $deals = ClientCrafter_Db::table( 'deals' );
        $deal_defs = array(
            array( 'Annual retainer — Northwind', $company_ids[0], $person_ids[0], 'qualified', 2400, 'USD' ),
            array( 'Harbor site rebuild', $company_ids[1], $person_ids[1], 'proposal', 18500, 'USD' ),
            array( 'SEO sprint', $company_ids[2], $person_ids[2], 'lead', 4200, 'USD' ),
            array( 'Managed hosting', $company_ids[2], $person_ids[2], 'won', 950, 'USD' ),
            array( 'Pulse onboarding', $company_ids[3], $person_ids[3], 'lead', 12000, 'USD' ),
            array( 'Harbor CRO audit', $company_ids[1], $person_ids[4], 'proposal', 6800, 'USD' ),
        );
        $deal_ids = array();
        foreach ( $deal_defs as $i => $def ) {
            $stage_slug = $def[3];
            $stage_id   = isset( $stage_by_slug[ $stage_slug ] ) ? $stage_by_slug[ $stage_slug ] : (int) reset( $stage_by_slug );
            $wpdb->insert(
                $deals,
                array(
                    'pipeline_id' => $pipeline_id,
                    'stage_id'    => $stage_id,
                    'company_id'  => $def[1],
                    'person_id'   => $def[2],
                    'title'       => $def[0],
                    'amount'      => $def[4],
                    'currency'    => $def[5],
                    'status'      => 'won' === $stage_slug ? 'won' : 'open',
                    'position'    => $i,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ),
                array( '%d', '%d', '%d', '%d', '%s', '%f', '%s', '%s', '%d', '%s', '%s' )
            );
            $deal_ids[] = (int) $wpdb->insert_id;
        }

        $tasks = ClientCrafter_Db::table( 'tasks' );
        $task_defs = array(
            array( 'Send proposal PDF', $company_ids[1], 'open' ),
            array( 'Schedule discovery call', $company_ids[3], 'open' ),
            array( 'Review hosting SLA', $company_ids[2], 'done' ),
            array( 'Draft Q1 retainer scope', $company_ids[0], 'open' ),
            array( 'LinkedIn outreach batch', $company_ids[2], 'open' ),
        );
        $task_ids = array();
        foreach ( $task_defs as $def ) {
            $wpdb->insert(
                $tasks,
                array(
                    'company_id' => $def[1],
                    'title'      => $def[0],
                    'status'     => $def[2],
                    'created_at' => $now,
                    'updated_at' => $now,
                ),
                array( '%d', '%s', '%s', '%s', '%s' )
            );
            $task_ids[] = (int) $wpdb->insert_id;
        }

        $first_deal_id = $deal_ids[0] ?? 0;
        $notes = ClientCrafter_Db::table( 'notes' );
        $note_defs = array(
            array( 'company', $company_ids[1], 'Wants launch before Q2 trade show. Needs WooCommerce + Klaviyo hooks.' ),
            array( 'company', $company_ids[0], 'Prefers monthly retainer with 90-day cancellation window.' ),
            array( 'deal', $first_deal_id, 'Client asked for case studies in proposal.' ),
        );
        $note_ids = array();
        foreach ( $note_defs as $def ) {
            if ( (int) $def[1] <= 0 ) {
                continue;
            }
            $wpdb->insert(
                $notes,
                array(
                    'entity_type' => $def[0],
                    'entity_id'   => $def[1],
                    'body'        => $def[2],
                    'author_id'   => get_current_user_id(),
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ),
                array( '%s', '%d', '%s', '%d', '%s', '%s' )
            );
            $note_ids[] = (int) $wpdb->insert_id;
        }

        $marker = array(
            'companies' => $company_ids,
            'people'    => $person_ids,
            'deals'     => $deal_ids,
            'tasks'     => $task_ids,
            'notes'     => $note_ids,
        );
        update_option( ClientCrafter_Settings::SAMPLE_DATA_MARKER, $marker, false );

        return array(
            'companies' => count( $company_ids ),
            'people'    => count( $person_ids ),
            'deals'     => count( $deal_ids ),
            'tasks'     => count( $task_ids ),
            'notes'     => count( $note_ids ),
        );
    }

    /**
     * Remove sample records previously created by seed_sample (one-click).
     *
     * @return array{removed: array<string, int>, skipped: array<string, int>}|WP_Error
     */
    public static function remove_sample() {
        global $wpdb;

        $marker = get_option( ClientCrafter_Settings::SAMPLE_DATA_MARKER, null );
        if ( ! is_array( $marker ) ) {
            return new WP_Error(
                'no_sample',
                __( 'No sample data marker found to remove.', 'aix-agency-crm' ),
                array( 'status' => 404 )
            );
        }

        // Only rows the current user may access are deleted. Rows they cannot
        // access stay in the marker so someone who can see them can remove them later.
        $removed   = array();
        $skipped   = array();
        $remaining = array();
        foreach ( array( 'notes', 'tasks', 'deals', 'people', 'companies' ) as $table ) {
            $ids = isset( $marker[ $table ] ) && is_array( $marker[ $table ] ) ? $marker[ $table ] : array();
            $ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
            $removed[ $table ]   = 0;
            $skipped[ $table ]   = 0;
            $remaining[ $table ] = array();
            $full                = ClientCrafter_Db::table( $table );
            foreach ( $ids as $id ) {
                $row = ClientCrafter_Access::fetch_row( $table, $id );
                if ( ! is_array( $row ) ) {
                    continue; // Already gone.
                }
                if ( ! ClientCrafter_Access::can_access_row( $table, $row ) ) {
                    ++$skipped[ $table ];
                    $remaining[ $table ][] = $id;
                    continue;
                }
                $deleted = $wpdb->delete( $full, array( 'id' => $id ), array( '%d' ) );
                if ( $deleted ) {
                    $removed[ $table ] += (int) $deleted;
                }
            }
        }

        if ( array_sum( $skipped ) > 0 ) {
            update_option( ClientCrafter_Settings::SAMPLE_DATA_MARKER, array_merge( $marker, $remaining ), false );
        } else {
            delete_option( ClientCrafter_Settings::SAMPLE_DATA_MARKER );
        }
        return array(
            'removed' => $removed,
            'skipped' => $skipped,
        );
    }

    /**
     * Whether sample data can be removed in one click.
     *
     * @return bool
     */
    public static function has_sample_marker() {
        $marker = get_option( ClientCrafter_Settings::SAMPLE_DATA_MARKER, null );
        return is_array( $marker );
    }
}
