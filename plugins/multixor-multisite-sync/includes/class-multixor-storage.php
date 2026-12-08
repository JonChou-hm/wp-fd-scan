<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Dedicated network-level storage for jobs, manifests and logs.
 *
 * Direct database access is intentional because these records live in
 * plugin-owned custom tables. SQL identifiers/values remain prepared or are
 * passed through wpdb CRUD methods.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
class Multixor_Storage {
    const DB_VERSION = '1.1.0';
    const DB_OPTION  = 'multixor_db_version';

    public static function jobs_table() {
        global $wpdb;
        return $wpdb->base_prefix . 'multixor_jobs';
    }

    public static function manifest_table() {
        global $wpdb;
        return $wpdb->base_prefix . 'multixor_manifest';
    }

    public static function logs_table() {
        global $wpdb;
        return $wpdb->base_prefix . 'multixor_logs';
    }

    public static function install() {
        if ( ! is_multisite() ) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $jobs = self::jobs_table();
        $manifest = self::manifest_table();
        $logs = self::logs_table();

        dbDelta( "CREATE TABLE {$jobs} (
            job_id varchar(64) NOT NULL,
            job_type varchar(24) NOT NULL,
            status varchar(24) NOT NULL DEFAULT 'queued',
            source_blog bigint(20) unsigned NOT NULL DEFAULT 0,
            destination_summary text NULL,
            created_gmt datetime NOT NULL,
            updated_gmt datetime NOT NULL,
            payload longtext NOT NULL,
            PRIMARY KEY  (job_id),
            KEY job_type_status (job_type,status),
            KEY updated_gmt (updated_gmt)
        ) {$charset};" );

        dbDelta( "CREATE TABLE {$manifest} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_id varchar(64) NOT NULL,
            item_kind varchar(24) NOT NULL,
            position bigint(20) unsigned NOT NULL DEFAULT 0,
            object_type varchar(191) NOT NULL DEFAULT '',
            object_id bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY job_kind_position (job_id,item_kind,position),
            KEY job_kind (job_id,item_kind),
            KEY object_lookup (job_id,item_kind,object_id)
        ) {$charset};" );

        dbDelta( "CREATE TABLE {$logs} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            time_gmt datetime NOT NULL,
            type varchar(64) NOT NULL DEFAULT 'sync',
            batch_id varchar(64) NOT NULL DEFAULT '',
            source_blog bigint(20) unsigned NOT NULL DEFAULT 0,
            source_post bigint(20) unsigned NOT NULL DEFAULT 0,
            payload longtext NOT NULL,
            PRIMARY KEY  (id),
            KEY time_gmt (time_gmt),
            KEY batch_id (batch_id),
            KEY type (type)
        ) {$charset};" );

        update_site_option( self::DB_OPTION, self::DB_VERSION );

        // Non-destructive v0.x migration. Legacy options are retained for rollback compatibility.
        self::migrate_legacy_option_jobs( 'multixor_background_jobs', 'sync' );
        self::migrate_legacy_option_jobs( 'multixor_full_site_jobs', 'full' );
        self::migrate_legacy_logs( 'multixor_copy_log' );
    }

    public static function maybe_install() {
        if ( get_site_option( self::DB_OPTION ) !== self::DB_VERSION ) self::install();
    }

    public static function save_job( $type, array $job ) {
        global $wpdb;
        $id = sanitize_text_field( (string) ( $job['id'] ?? '' ) );
        if ( '' === $id ) return false;

        $created = self::valid_mysql_gmt( $job['created'] ?? '' );
        $updated = self::valid_mysql_gmt( $job['updated'] ?? '' );
        $dest = array();
        if ( isset( $job['destinations'] ) ) $dest = array_map( 'absint', (array) $job['destinations'] );
        if ( ! empty( $job['destination_blog'] ) ) $dest[] = absint( $job['destination_blog'] );

        $data = array(
            'job_id'              => $id,
            'job_type'            => sanitize_key( $type ),
            'status'              => sanitize_key( (string) ( $job['status'] ?? 'queued' ) ),
            'source_blog'         => absint( $job['source_blog'] ?? 0 ),
            'destination_summary' => wp_json_encode( array_values( array_unique( array_filter( $dest ) ) ) ),
            'created_gmt'         => $created,
            'updated_gmt'         => $updated,
            'payload'             => maybe_serialize( $job ),
        );
        return false !== $wpdb->replace( self::jobs_table(), $data, array( '%s','%s','%s','%d','%s','%s','%s','%s' ) );
    }

    public static function get_job( $type, $id ) {
        global $wpdb;
        $id = sanitize_text_field( (string) $id );
        if ( '' === $id ) return null;
        $payload = $wpdb->get_var( $wpdb->prepare(
            'SELECT payload FROM %i WHERE job_id = %s AND job_type = %s LIMIT 1',
            self::jobs_table(), $id, sanitize_key( $type )
        ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( null === $payload ) return null;
        $job = maybe_unserialize( $payload );
        return is_array( $job ) ? $job : null;
    }

    public static function recent_jobs( $type, $limit = 10, $status = '' ) {
        global $wpdb;
        $limit = max( 1, min( 200, absint( $limit ) ) );
        $type = sanitize_key( $type );
        if ( $status ) {
            $rows = $wpdb->get_col( $wpdb->prepare(
                'SELECT payload FROM %i WHERE job_type = %s AND status = %s ORDER BY created_gmt DESC LIMIT %d',
                self::jobs_table(), $type, sanitize_key( $status ), $limit
            ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        } else {
            $rows = $wpdb->get_col( $wpdb->prepare(
                'SELECT payload FROM %i WHERE job_type = %s ORDER BY created_gmt DESC LIMIT %d',
                self::jobs_table(), $type, $limit
            ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }
        $out = array();
        foreach ( (array) $rows as $payload ) {
            $job = maybe_unserialize( $payload );
            if ( is_array( $job ) ) $out[] = $job;
        }
        return $out;
    }

    public static function delete_job( $type, $id ) {
        global $wpdb;
        $id = sanitize_text_field( (string) $id );
        $wpdb->delete( self::jobs_table(), array( 'job_id'=>$id, 'job_type'=>sanitize_key($type) ), array('%s','%s') );
        $wpdb->delete( self::manifest_table(), array( 'job_id'=>$id ), array('%s') );
    }

    public static function purge_finished( $days = 30 ) {
        global $wpdb;
        $days = max( 1, absint( $days ) );
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * $days );
        $ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT job_id FROM %i WHERE status IN ('completed','cancelled','failed') AND updated_gmt < %s",
            self::jobs_table(), $cutoff
        ) );
        foreach ( (array) $ids as $id ) self::delete_manifest( $id );
        return (int) $wpdb->query( $wpdb->prepare(
            "DELETE FROM %i WHERE status IN ('completed','cancelled','failed') AND updated_gmt < %s",
            self::jobs_table(), $cutoff
        ) );
    }

    public static function clear_manifest( $job_id ) {
        self::delete_manifest( $job_id );
    }

    public static function delete_manifest( $job_id ) {
        global $wpdb;
        return $wpdb->delete( self::manifest_table(), array( 'job_id'=>sanitize_text_field((string)$job_id) ), array('%s') );
    }

    public static function add_manifest_items( $job_id, $kind, array $items, $start_position = 0 ) {
        global $wpdb;
        $table = self::manifest_table();
        $job_id = sanitize_text_field( (string) $job_id );
        $kind = sanitize_key( $kind );
        $pos = absint( $start_position );

        // Store manifest rows through the wpdb CRUD API so values are formatted safely.
        foreach ( $items as $item ) {
            $object_type = sanitize_key( (string) ( $item['object_type'] ?? $item['taxonomy'] ?? $item['post_type'] ?? '' ) );
            $object_id   = absint( $item['object_id'] ?? $item['id'] ?? 0 );
            if ( ! $object_id ) {
                continue;
            }

            $wpdb->replace(
                $table,
                array(
                    'job_id'      => $job_id,
                    'item_kind'   => $kind,
                    'position'    => $pos,
                    'object_type' => $object_type,
                    'object_id'   => $object_id,
                ),
                array( '%s', '%s', '%d', '%s', '%d' )
            ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $pos++;
        }
        return $pos;
    }

    public static function manifest_count( $job_id, $kind ) {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE job_id = %s AND item_kind = %s',
            self::manifest_table(), sanitize_text_field((string)$job_id), sanitize_key($kind)
        ) );
    }

    public static function manifest_slice( $job_id, $kind, $offset, $limit ) {
        global $wpdb;
        $limit = max( 1, min( 1000, absint( $limit ) ) );
        $offset = max( 0, absint( $offset ) );
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT object_type, object_id FROM %i WHERE job_id = %s AND item_kind = %s ORDER BY position ASC LIMIT %d OFFSET %d',
            self::manifest_table(), sanitize_text_field((string)$job_id), sanitize_key($kind), $limit, $offset
        ), ARRAY_A );
        $out = array();
        foreach ( (array) $rows as $row ) {
            $out[] = array( 'type'=>(string)$row['object_type'], 'id'=>(int)$row['object_id'] );
        }
        return $out;
    }

    public static function add_log( array $entry ) {
        global $wpdb;
        $entry=wp_parse_args($entry,array('time'=>current_time('mysql',true),'type'=>'sync','batch_id'=>wp_generate_uuid4(),'source_blog'=>0,'source_post'=>0,'results'=>array()));
        $wpdb->insert(self::logs_table(),array(
            'time_gmt'=>self::valid_mysql_gmt($entry['time']),
            'type'=>sanitize_key((string)$entry['type']),
            'batch_id'=>sanitize_text_field((string)$entry['batch_id']),
            'source_blog'=>absint($entry['source_blog']),
            'source_post'=>absint($entry['source_post']),
            'payload'=>maybe_serialize($entry),
        ),array('%s','%s','%s','%d','%d','%s'));
        // Bounded retention without loading logs into memory.
        $wpdb->query( $wpdb->prepare(
            'DELETE FROM %i WHERE id NOT IN (SELECT id FROM (SELECT id FROM %i ORDER BY id DESC LIMIT %d) keep_ids)',
            self::logs_table(), self::logs_table(), 1000
        ) );
        return $entry['batch_id'];
    }

    public static function logs( $limit=500 ) {
        global $wpdb;
        $limit=max(1,min(1000,absint($limit)));
        $rows=$wpdb->get_col($wpdb->prepare('SELECT payload FROM %i ORDER BY id DESC LIMIT %d',self::logs_table(),$limit));
        $out=array();
        foreach((array)$rows as $payload){$entry=maybe_unserialize($payload);if(is_array($entry))$out[]=$entry;}
        return $out;
    }

    public static function clear_logs() {
        global $wpdb;
        return $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::logs_table() ) );
    }

    public static function migrate_legacy_logs( $option ) {
        global $wpdb;
        $count=(int)$wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::logs_table() ) );
        if($count)return;
        $legacy=get_site_option($option,array());
        if(!is_array($legacy))return;
        foreach(array_reverse($legacy) as $entry) if(is_array($entry)) self::add_log($entry);
    }

    public static function migrate_legacy_option_jobs( $option, $type ) {
        $legacy = get_site_option( $option, array() );
        if ( ! is_array( $legacy ) || ! $legacy ) return;
        foreach ( $legacy as $job ) {
            if ( is_array($job) && !empty($job['id']) && !self::get_job($type,$job['id']) ) self::save_job($type,$job);
        }
    }

    private static function valid_mysql_gmt( $value ) {
        $value = sanitize_text_field( (string) $value );
        if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ) return $value;
        return current_time( 'mysql', true );
    }

    public static function uninstall_all() {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::logs_table() ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::manifest_table() ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::jobs_table() ) );
        delete_site_option( self::DB_OPTION );
    }
}
