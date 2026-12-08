<?php
/**
 * Database tables and seeds.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * CRM schema via dbDelta.
 */
class ClientCrafter_Db {

    public const DB_VERSION = '3';

    /**
     * @return string
     */
    public static function prefix() {
        global $wpdb;
        return $wpdb->prefix . 'cc_';
    }

    /**
     * @param string $table Short name without prefix (e.g. companies).
     * @return string
     */
    public static function table( $table ) {
        global $wpdb;
        return self::prefix() . $table;
    }

    /**
     * Create or upgrade tables.
     */
    public static function install_tables() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $p       = self::prefix();

        $sql = array();

        $sql[] = "CREATE TABLE {$p}companies (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL DEFAULT '',
            domain varchar(255) NOT NULL DEFAULT '',
            industry varchar(100) NOT NULL DEFAULT '',
            status varchar(50) NOT NULL DEFAULT 'active',
            metadata longtext NULL,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY name (name(191)),
            KEY domain (domain(191)),
            KEY status (status),
            KEY updated_at (updated_at)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}people (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            company_id bigint(20) unsigned NULL,
            first_name varchar(120) NOT NULL DEFAULT '',
            last_name varchar(120) NOT NULL DEFAULT '',
            email varchar(191) NOT NULL DEFAULT '',
            phone varchar(50) NOT NULL DEFAULT '',
            title varchar(120) NOT NULL DEFAULT '',
            metadata longtext NULL,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY company_id (company_id),
            KEY email (email),
            KEY name_sort (last_name, first_name),
            KEY updated_at (updated_at)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}pipelines (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(191) NOT NULL DEFAULT '',
            slug varchar(191) NOT NULL DEFAULT '',
            is_default tinyint(1) NOT NULL DEFAULT 0,
            position int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY is_default (is_default)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}stages (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            pipeline_id bigint(20) unsigned NOT NULL,
            name varchar(191) NOT NULL DEFAULT '',
            slug varchar(191) NOT NULL DEFAULT '',
            position int(11) NOT NULL DEFAULT 0,
            color varchar(20) NOT NULL DEFAULT '',
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY pipeline_id (pipeline_id),
            KEY position (position)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}deals (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            pipeline_id bigint(20) unsigned NOT NULL,
            stage_id bigint(20) unsigned NOT NULL,
            company_id bigint(20) unsigned NULL,
            person_id bigint(20) unsigned NULL,
            title varchar(255) NOT NULL DEFAULT '',
            amount decimal(14,2) NOT NULL DEFAULT 0.00,
            currency char(3) NOT NULL DEFAULT 'USD',
            status varchar(50) NOT NULL DEFAULT 'open',
            position int(11) NOT NULL DEFAULT 0,
            closed_at datetime NULL,
            metadata longtext NULL,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY pipeline_id (pipeline_id),
            KEY stage_id (stage_id),
            KEY company_id (company_id),
            KEY person_id (person_id),
            KEY status (status),
            KEY position (position),
            KEY pipeline_status (pipeline_id, status),
            KEY stage_position (stage_id, position),
            KEY updated_at (updated_at),
            KEY title (title(191))
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}tasks (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            deal_id bigint(20) unsigned NULL,
            company_id bigint(20) unsigned NULL,
            person_id bigint(20) unsigned NULL,
            title varchar(255) NOT NULL DEFAULT '',
            body longtext NULL,
            due_at datetime NULL,
            status varchar(50) NOT NULL DEFAULT 'open',
            position int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY deal_id (deal_id),
            KEY status (status),
            KEY due_at (due_at)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}notes (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entity_type varchar(50) NOT NULL DEFAULT '',
            entity_id bigint(20) unsigned NOT NULL,
            body longtext NOT NULL,
            author_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY entity (entity_type, entity_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}activities (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entity_type varchar(50) NOT NULL DEFAULT '',
            entity_id bigint(20) unsigned NOT NULL,
            activity_type varchar(50) NOT NULL DEFAULT '',
            subject varchar(255) NOT NULL DEFAULT '',
            body longtext NULL,
            metadata longtext NULL,
            author_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY entity (entity_type, entity_id),
            KEY created_at (created_at)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}views (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(191) NOT NULL DEFAULT '',
            view_type varchar(50) NOT NULL DEFAULT 'table',
            filters longtext NULL,
            sort longtext NULL,
            is_shared tinyint(1) NOT NULL DEFAULT 0,
            author_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY view_type (view_type)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}custom_fields (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            object_type varchar(20) NOT NULL DEFAULT '',
            field_key varchar(64) NOT NULL DEFAULT '',
            label varchar(191) NOT NULL DEFAULT '',
            field_type varchar(32) NOT NULL DEFAULT 'text',
            options longtext NULL,
            required tinyint(1) NOT NULL DEFAULT 0,
            position int(11) NOT NULL DEFAULT 0,
            show_in_table tinyint(1) NOT NULL DEFAULT 0,
            show_on_card tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            UNIQUE KEY object_field (object_type, field_key),
            KEY object_type (object_type)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}form_mappings (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            adapter varchar(32) NOT NULL DEFAULT '',
            form_id varchar(64) NOT NULL DEFAULT '',
            form_label varchar(255) NOT NULL DEFAULT '',
            enabled tinyint(1) NOT NULL DEFAULT 0,
            field_map longtext NULL,
            create_company tinyint(1) NOT NULL DEFAULT 1,
            create_deal tinyint(1) NOT NULL DEFAULT 1,
            deal_reuse tinyint(1) NOT NULL DEFAULT 1,
            pipeline_id bigint(20) unsigned NULL,
            stage_id bigint(20) unsigned NULL,
            owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
            dedupe_by varchar(32) NOT NULL DEFAULT 'email',
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            UNIQUE KEY adapter_form (adapter, form_id),
            KEY enabled (enabled)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}form_submissions (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            mapping_id bigint(20) unsigned NULL,
            adapter varchar(32) NOT NULL DEFAULT '',
            form_id varchar(64) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'pending',
            payload longtext NULL,
            error_message text NULL,
            person_id bigint(20) unsigned NULL,
            company_id bigint(20) unsigned NULL,
            deal_id bigint(20) unsigned NULL,
            attempts int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            processed_at datetime NULL,
            PRIMARY KEY  (id),
            KEY mapping_id (mapping_id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}import_mappings (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(191) NOT NULL DEFAULT '',
            object_type varchar(20) NOT NULL DEFAULT '',
            column_map longtext NULL,
            dedupe_rules longtext NULL,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY object_type (object_type)
        ) $charset;";

        $sql[] = "CREATE TABLE {$p}usage_log (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            action varchar(64) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT '',
            credits int(11) NOT NULL DEFAULT 0,
            error_code varchar(64) NOT NULL DEFAULT '',
            message varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY status (status)
        ) $charset;";

        foreach ( $sql as $statement ) {
            dbDelta( $statement );
        }

        update_option( 'clientcrafter_db_version', self::DB_VERSION, false );
    }

    /**
     * Default sales pipeline with stages.
     */
    public static function seed_default_pipeline() {
        global $wpdb;

        $pipelines = self::table( 'pipelines' );

        $exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i", $pipelines ) );
        if ( $exists > 0 ) {
            return;
        }

        $now = current_time( 'mysql' );

        $wpdb->insert(
            $pipelines,
            array(
                'name'        => __( 'Sales', 'aix-agency-crm' ),
                'slug'        => 'sales',
                'is_default'  => 1,
                'position'    => 0,
                'created_at'  => $now,
                'updated_at'  => $now,
            ),
            array( '%s', '%s', '%d', '%d', '%s', '%s' )
        );

        $pipeline_id = (int) $wpdb->insert_id;
        if ( $pipeline_id <= 0 ) {
            return;
        }

        self::insert_default_stages( $pipeline_id );
    }

    /**
     * Default agency pipeline stages.
     *
     * @return array<int, array{name: string, slug: string, color: string}>
     */
    public static function default_stages() {
        return array(
            array(
                'name'  => __( 'Lead', 'aix-agency-crm' ),
                'slug'  => 'lead',
                'color' => '#0a6650',
            ),
            array(
                'name'  => __( 'Qualified', 'aix-agency-crm' ),
                'slug'  => 'qualified',
                'color' => '#1a9470',
            ),
            array(
                'name'  => __( 'Proposal', 'aix-agency-crm' ),
                'slug'  => 'proposal',
                'color' => '#2563eb',
            ),
            array(
                'name'  => __( 'Won', 'aix-agency-crm' ),
                'slug'  => 'won',
                'color' => '#059669',
            ),
            array(
                'name'  => __( 'Lost', 'aix-agency-crm' ),
                'slug'  => 'lost',
                'color' => '#64748b',
            ),
        );
    }

    /**
     * Insert the default stages when a pipeline has none.
     *
     * @param int $pipeline_id Pipeline ID.
     */
    public static function insert_default_stages( $pipeline_id ) {
        global $wpdb;

        $pipeline_id = (int) $pipeline_id;
        if ( $pipeline_id <= 0 ) {
            return;
        }

        $stages   = self::table( 'stages' );
        $existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i WHERE pipeline_id = %d", $stages, $pipeline_id ) );
        if ( $existing > 0 ) {
            return;
        }

        $now      = self::now();
        $position = 0;
        foreach ( self::default_stages() as $def ) {
            $wpdb->insert(
                $stages,
                array(
                    'pipeline_id' => $pipeline_id,
                    'name'        => $def['name'],
                    'slug'        => $def['slug'],
                    'position'    => $position,
                    'color'       => $def['color'],
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ),
                array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
            );
            ++$position;
        }
    }

    /**
     * Won-deal retainers, open pipeline, and stage totals.
     *
     * Won deal amounts are monthly retainers. Amounts stay split by currency.
     *
     * @param string $since         Optional MySQL datetime. Won deals closed at or after this are returned separately.
     * @param bool   $only_viewable Leave out deals the current user may not view (per-record filter). Off for background jobs that have no signed-in user.
     * @return array<string, mixed>
     */
    public static function revenue_snapshot( $since = '', $only_viewable = false ) {
        global $wpdb;

        $deals  = self::table( 'deals' );
        $stages = self::table( 'stages' );

        if ( $only_viewable && ClientCrafter_Access::is_restricted_mode() ) {
            return self::revenue_snapshot_from_rows( $since );
        }

        $totals = $wpdb->get_results( $wpdb->prepare( "SELECT status, currency, COUNT(*) AS deal_count, COALESCE(SUM(amount), 0) AS total FROM %i GROUP BY status, currency", $deals ) );

        $won_since = array();
        if ( is_string( $since ) && '' !== $since ) {
            $won_since = (array) $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT currency, COUNT(*) AS deal_count, COALESCE(SUM(amount), 0) AS total FROM %i WHERE status = %s AND closed_at >= %s GROUP BY currency",
                    $deals,
                    'won',
                    $since
                )
            );
        }

        $stage_rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT s.id, s.name, s.position, d.id AS deal_id, d.currency, d.status, d.amount FROM %i s LEFT JOIN %i d ON d.stage_id = s.id ORDER BY s.position ASC, s.id ASC',
                $stages,
                $deals
            )
        );

        return self::build_revenue_snapshot( (array) $totals, $won_since, (array) $stage_rows, $since );
    }

    /**
     * Revenue snapshot over only the deals the current user may view.
     *
     * @param string $since Optional MySQL datetime.
     * @return array<string, mixed>
     */
    private static function revenue_snapshot_from_rows( $since ) {
        global $wpdb;

        $deals = self::table( 'deals' );
        $found = ClientCrafter_Access::scan(
            static function ( $limit, $cursor ) use ( $wpdb, $deals ) {
                return $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT id, stage_id, status, currency, amount, closed_at FROM %i ORDER BY id ASC LIMIT %d OFFSET %d',
                        $deals,
                        $limit,
                        $cursor
                    )
                );
            },
            static function ( $row ) {
                return ClientCrafter_Access::can_view_ref( 'deals', (int) $row->id );
            },
            0,
            PHP_INT_MAX
        );

        $totals    = array();
        $won_since = array();
        $by_stage  = array();
        foreach ( $found['rows'] as $deal ) {
            $currency = self::currency_code( $deal->currency ?? '' );
            $key      = (string) $deal->status . '|' . $currency;
            if ( ! isset( $totals[ $key ] ) ) {
                $totals[ $key ] = (object) array(
                    'status'     => (string) $deal->status,
                    'currency'   => $currency,
                    'deal_count' => 0,
                    'total'      => 0.0,
                );
            }
            ++$totals[ $key ]->deal_count;
            $totals[ $key ]->total += (float) $deal->amount;

            if ( is_string( $since ) && '' !== $since && 'won' === (string) $deal->status && (string) $deal->closed_at >= $since ) {
                if ( ! isset( $won_since[ $currency ] ) ) {
                    $won_since[ $currency ] = (object) array(
                        'currency'   => $currency,
                        'deal_count' => 0,
                        'total'      => 0.0,
                    );
                }
                ++$won_since[ $currency ]->deal_count;
                $won_since[ $currency ]->total += (float) $deal->amount;
            }
            $by_stage[ (int) $deal->stage_id ][] = $deal;
        }

        $stage_rows = array();
        $stages     = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, position FROM %i ORDER BY position ASC, id ASC', self::table( 'stages' ) ) );
        foreach ( (array) $stages as $stage ) {
            $stage_deals = $by_stage[ (int) $stage->id ] ?? array();
            if ( ! $stage_deals ) {
                $stage_rows[] = (object) array(
                    'id'       => $stage->id,
                    'name'     => $stage->name,
                    'position' => $stage->position,
                    'deal_id'  => null,
                    'currency' => null,
                    'status'   => null,
                    'amount'   => null,
                );
                continue;
            }
            foreach ( $stage_deals as $deal ) {
                $stage_rows[] = (object) array(
                    'id'       => $stage->id,
                    'name'     => $stage->name,
                    'position' => $stage->position,
                    'deal_id'  => $deal->id,
                    'currency' => $deal->currency,
                    'status'   => $deal->status,
                    'amount'   => $deal->amount,
                );
            }
        }

        return self::build_revenue_snapshot( array_values( $totals ), array_values( $won_since ), $stage_rows, $since );
    }

    /**
     * Shape grouped deal rows into the revenue snapshot payload.
     *
     * @param array<int, object> $totals     status/currency groups: status, currency, deal_count, total.
     * @param array<int, object> $recent     won-since groups: currency, deal_count, total.
     * @param array<int, object> $stage_rows stage rows joined to deals.
     * @param string             $since      MySQL datetime echoed back.
     * @return array<string, mixed>
     */
    private static function build_revenue_snapshot( array $totals, array $recent, array $stage_rows, $since ) {
        $by_currency = array();
        foreach ( (array) $totals as $row ) {
            $currency = self::currency_code( $row->currency ?? '' );
            if ( ! isset( $by_currency[ $currency ] ) ) {
                $by_currency[ $currency ] = array(
                    'currency'      => $currency,
                    'mrr'           => 0.0,
                    'open_pipeline' => 0.0,
                    'won_count'     => 0,
                    'open_count'    => 0,
                    'lost_count'    => 0,
                );
            }
            $status = (string) $row->status;
            $count  = (int) $row->deal_count;
            $total  = (float) $row->total;
            if ( 'won' === $status ) {
                $by_currency[ $currency ]['mrr']       += $total;
                $by_currency[ $currency ]['won_count'] += $count;
            } elseif ( 'lost' === $status ) {
                $by_currency[ $currency ]['lost_count'] += $count;
            } else {
                $by_currency[ $currency ]['open_pipeline'] += $total;
                $by_currency[ $currency ]['open_count']    += $count;
            }
        }

        $won_since = array();
        foreach ( $recent as $row ) {
            $won_since[] = array(
                'currency' => self::currency_code( $row->currency ?? '' ),
                'amount'   => (float) $row->total,
                'count'    => (int) $row->deal_count,
            );
        }

        $stage_map  = array();
        foreach ( (array) $stage_rows as $row ) {
            $currency = self::currency_code( $row->currency ?? '' );
            $key      = (int) $row->id . ':' . $currency;
            if ( ! isset( $stage_map[ $key ] ) ) {
                $stage_map[ $key ] = array(
                    'id'          => (int) $row->id,
                    'name'        => (string) $row->name,
                    'position'    => (int) $row->position,
                    'currency'    => $currency,
                    'open_count'  => 0,
                    'open_amount' => 0.0,
                );
            }
            if ( ! empty( $row->deal_id ) && 'open' === (string) $row->status ) {
                ++$stage_map[ $key ]['open_count'];
                $stage_map[ $key ]['open_amount'] += (float) $row->amount;
            }
        }

        return array(
            'currencies' => array_values( $by_currency ),
            'stages'     => array_values( $stage_map ),
            'won_since'  => $won_since,
            'since'      => is_string( $since ) ? $since : '',
        );
    }

    /**
     * @param mixed $currency Raw currency code.
     * @return string
     */
    private static function currency_code( $currency ) {
        $code = strtoupper( substr( (string) $currency, 0, 3 ) );
        return '' === $code ? 'USD' : $code;
    }

    /**
     * Drop CRM tables on uninstall.
     */
    public static function drop_tables() {
        global $wpdb;

        $tables = array(
            'usage_log',
            'import_mappings',
            'form_submissions',
            'form_mappings',
            'custom_fields',
            'views',
            'activities',
            'notes',
            'tasks',
            'deals',
            'stages',
            'pipelines',
            'people',
            'companies',
        );

        foreach ( $tables as $table ) {
            $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $table ) ) );
        }

        delete_option( 'clientcrafter_db_version' );
    }

    /**
     * @return string MySQL datetime.
     */
    public static function now() {
        return current_time( 'mysql' );
    }

    /**
     * Decode JSON metadata column to array.
     *
     * @param string|null $raw Raw DB value.
     * @return array<string, mixed>
     */
    public static function decode_metadata( $raw ) {
        if ( ! is_string( $raw ) || '' === $raw ) {
            return array();
        }
        $decoded = json_decode( $raw, true );
        return is_array( $decoded ) ? $decoded : array();
    }

    /**
     * Overlay $incoming onto stored metadata. Nested keys (custom fields) merge.
     *
     * Called from form lead updates and CSV re-imports.
     *
     * @param mixed                $existing Raw column value.
     * @param array<string, mixed> $incoming New values.
     * @return string JSON.
     */
    public static function merge_metadata( $existing, array $incoming ) {
        $base = self::decode_metadata( is_string( $existing ) ? $existing : '' );
        $json = wp_json_encode( array_replace_recursive( $base, $incoming ) );
        return is_string( $json ) ? $json : '{}';
    }

    /**
     * @param array<string, mixed> $data Input with optional metadata array.
     * @return array<string, mixed>
     */
    public static function encode_row_metadata( array $data ) {
        if ( isset( $data['metadata'] ) && is_array( $data['metadata'] ) ) {
            $data['metadata'] = wp_json_encode( $data['metadata'] );
        }
        return $data;
    }

    /**
     * @param object|null $row DB row.
     * @return array<string, mixed>|null
     */
    public static function format_row( $row ) {
        if ( ! is_object( $row ) ) {
            return null;
        }
        $out = (array) $row;
        foreach ( array( 'id', 'company_id', 'person_id', 'pipeline_id', 'stage_id', 'deal_id', 'author_id', 'entity_id', 'position', 'is_default', 'is_shared' ) as $int_key ) {
            if ( array_key_exists( $int_key, $out ) ) {
                $out[ $int_key ] = null === $out[ $int_key ] ? null : (int) $out[ $int_key ];
            }
        }
        if ( isset( $out['metadata'] ) ) {
            $out['metadata'] = self::decode_metadata( $out['metadata'] );
            if (
                class_exists( 'ClientCrafter_Custom_Fields' )
                && is_array( $out['metadata'] )
            ) {
                $out['custom_fields'] = ClientCrafter_Custom_Fields::values_from_metadata( $out['metadata'] );
            }
        }
        if ( isset( $out['filters'] ) && is_string( $out['filters'] ) ) {
            $out['filters'] = self::decode_metadata( $out['filters'] );
        }
        if ( isset( $out['sort'] ) && is_string( $out['sort'] ) ) {
            $out['sort'] = self::decode_metadata( $out['sort'] );
        }
        if ( isset( $out['amount'] ) ) {
            $out['amount'] = (float) $out['amount'];
        }
        return $out;
    }
}