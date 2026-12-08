<?php
/**
 * Consent log module: the table (creating it, adding a row, cleanup, reading and export) and the REST route. Loaded by
 * module.php for the REST request that logs a choice and the daily cleanup, and by admin.php.
 */

namespace Hiperlink\Consent\Log;

defined( 'ABSPATH' ) || exit;

const VERSIONS_OPTION = 'hiperlink_consent_log_versions';
const PER_MINUTE      = 300;
const MAX_VERSIONS    = 100;

function table() {
    global $wpdb;
    return $wpdb->prefix . 'hiperlink_consent_log';
}

/** Creates or updates the table once per version (called in the dashboard while the module is on). */
function install() {
    if ( DB_VERSION === settings()['db'] ) {
        return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta(
        'CREATE TABLE ' . table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created datetime NOT NULL,
  consent_id char(32) NOT NULL DEFAULT '',
  rev int(10) unsigned NOT NULL DEFAULT 1,
  analytics tinyint(1) unsigned NOT NULL DEFAULT 0,
  marketing tinyint(1) unsigned NOT NULL DEFAULT 0,
  cats varchar(40) NOT NULL DEFAULT '',
  version char(10) NOT NULL DEFAULT '',
  lang varchar(20) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY consent_id (consent_id),
  KEY created (created)
) " . $wpdb->get_charset_collate() . ';'
    );
    // The version is written only once the table is there, so a failed dbDelta() is tried again and shown on the tab.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks that the module's own table exists.
    if ( table() !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( table() ) ) ) ) {
        return;
    }
    $saved       = get_option( OPTION, array() );
    $saved       = is_array( $saved ) ? $saved : array();
    $saved['db'] = DB_VERSION;
    update_option( OPTION, $saved );
}

/** IPv4 without its last part (203.0.113.0), IPv6 with only its first three groups (2001:db8:85a3::); '' when it is not an IP. */
function short_ip( $ip ) {
    $packed = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid address only means no address.
    if ( false === $packed ) {
        return '';
    }
    $keep = 4 === strlen( $packed ) ? 3 : 6;
    return (string) inet_ntop( substr( $packed, 0, $keep ) . str_repeat( "\0", strlen( $packed ) - $keep ) );
}

/**
 * The banner version a choice was made in: the plugin version, revision, categories and the owner's own texts. Each
 * version is kept once (option hiperlink_consent_log_versions, not autoloaded, the newest 100), so a row can show what
 * the visitor was asked.
 */
function version_key() {
    $s = \Hiperlink\Consent\banner_settings();
    return substr( hash( 'sha256', (string) wp_json_encode( array( \Hiperlink\Consent\VERSION, $s['rev'], $s['cats'], $s['texts'] ) ) ), 0, 10 );
}

function remember_version( $key, $now ) {
    $versions = get_option( VERSIONS_OPTION, array() );
    $versions = is_array( $versions ) ? $versions : array();
    if ( isset( $versions[ $key ] ) ) {
        return;
    }
    $s                = \Hiperlink\Consent\banner_settings();
    $versions[ $key ] = array(
        'time'   => (int) $now,
        'plugin' => \Hiperlink\Consent\VERSION,
        'rev'    => $s['rev'],
        'cats'   => $s['cats'],
        'texts'  => array_filter( $s['texts'], 'is_string' ),
    );
    $versions = array_slice( $versions, -MAX_VERSIONS, null, true );
    if ( null === get_option( VERSIONS_OPTION, null ) ) {
        add_option( VERSIONS_OPTION, $versions, '', false );
    } else {
        update_option( VERSIONS_OPTION, $versions, false );
    }
}

/** A row from what log.js sent, or null when it is not a valid choice. Categories the banner does not offer are never 1. */
function row_from( $params, $now, $ip = '' ) {
    $id = isset( $params['id'] ) ? (string) $params['id'] : '';
    if ( ! preg_match( '/^[0-9a-f]{32}$/', $id ) ) {
        return null;
    }
    $bits = array();
    foreach ( array( 'analytics', 'marketing' ) as $cat ) {
        $value = isset( $params[ $cat ] ) ? (string) $params[ $cat ] : '';
        if ( '0' !== $value && '1' !== $value ) {
            return null;
        }
        $bits[ $cat ] = '1' === $value && in_array( $cat, \Hiperlink\Consent\categories(), true ) ? 1 : 0;
    }
    $lang = isset( $params['lang'] ) ? (string) $params['lang'] : '';
    return array(
        'created'    => gmdate( 'Y-m-d H:i:s', (int) $now ),
        'consent_id' => $id,
        'rev'        => max( 1, min( 4294967295, isset( $params['rev'] ) ? (int) $params['rev'] : 1 ) ),
        'analytics'  => $bits['analytics'],
        'marketing'  => $bits['marketing'],
        'cats'       => implode( ' ', \Hiperlink\Consent\categories() ),
        'version'    => version_key(),
        'lang'       => preg_match( '/^[A-Za-z]{2,3}(-[A-Za-z0-9]{1,8}){0,2}$/', $lang ) ? substr( $lang, 0, 20 ) : '',
        'ip'         => settings()['ip'] ? short_ip( $ip ) : '',
    );
}

/**
 * Adds a choice. Anyone can send one, so at most PER_MINUTE rows are taken per minute for the whole site (filter
 * hiperlink_consent_log_per_minute), and the same ID twice within 5 seconds (a double click) is one row. Returns
 * 'saved', 'same' or 'limit'.
 */
function add_row( $row, $now ) {
    global $wpdb;
    $table = table();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the module's own table, built from $wpdb->prefix; a count, never cached.
    $recent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created >= %s", gmdate( 'Y-m-d H:i:s', (int) $now - MINUTE_IN_SECONDS ) ) );
    if ( $recent >= max( 1, (int) apply_filters( 'hiperlink_consent_log_per_minute', PER_MINUTE ) ) ) {
        return 'limit';
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the module's own table, built from $wpdb->prefix.
    $same = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE consent_id = %s AND analytics = %d AND marketing = %d AND created >= %s", $row['consent_id'], $row['analytics'], $row['marketing'], gmdate( 'Y-m-d H:i:s', (int) $now - 5 ) ) );
    if ( $same > 0 ) {
        return 'same';
    }
    remember_version( $row['version'], $now );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the module's own table.
    $wpdb->insert( $table, $row, array( '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s' ) );
    return 'saved';
}

/** POST /wp-json/hiperlink-consent/v1/log with id, analytics, marketing, rev and lang, sent by log.js after a choice. */
function rest_log( $request ) {
    $now = time();
    // REMOTE_ADDR only: a forwarded address can be made up by anyone. Behind a proxy it is the proxy's address.
    $ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
    $row = row_from( $request->get_params(), $now, $ip );
    if ( null === $row ) {
        return new \WP_REST_Response( null, 400 );
    }
    return new \WP_REST_Response( null, 'limit' === add_row( $row, $now ) ? 429 : 204 );
}

function register_route() {
    list( $namespace, $route ) = route();
    register_rest_route(
        $namespace,
        '/' . $route,
        array(
            'show_in_index' => ! \Hiperlink\Consent\quiet(),
            array(
                'methods'             => 'POST',
                'callback'            => __NAMESPACE__ . '\rest_log',
                // Anonymous visitors log their own banner choice, so no login or capability can apply. It is write-only
                // (an empty 204), row_from() accepts only a 32-hex ID, 0/1 per category, a number and a language tag,
                // and add_row() takes at most PER_MINUTE rows per minute for the whole site.
                // wporg-ok: rest-public visitor-facing, write-only, strictly validated and rate-limited; a nonce would expire in cached pages.
                'permission_callback' => '__return_true',
            ),
        )
    );
}

/** Daily: rows older than the kept days go, at most 10000 at a time. */
function purge( $now = null ) {
    if ( DB_VERSION !== settings()['db'] ) {
        return;
    }
    global $wpdb;
    $table  = table();
    $before = gmdate( 'Y-m-d H:i:s', ( null === $now ? time() : (int) $now ) - settings()['keep'] * DAY_IN_SECONDS );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the module's own table, built from $wpdb->prefix.
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s LIMIT 10000", $before ) );
}

/** Rows, newest first: all, or those of one consent ID. */
function rows( $consent_id = '', $limit = 20, $offset = 0 ) {
    if ( DB_VERSION !== settings()['db'] ) {
        return array();
    }
    global $wpdb;
    $table = table();
    if ( '' !== $consent_id ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the module's own table, built from $wpdb->prefix.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE consent_id = %s ORDER BY id DESC LIMIT %d OFFSET %d", $consent_id, $limit, $offset ), ARRAY_A );
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the module's own table, built from $wpdb->prefix.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
    }
    return is_array( $rows ) ? $rows : array();
}

/** Number of rows, the oldest time and the rows of the last day: array( total, oldest (UTC) or '', last day ). */
function summary( $now = null ) {
    if ( DB_VERSION !== settings()['db'] ) {
        return array( 0, '', 0 );
    }
    global $wpdb;
    $table = table();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the module's own table, built from $wpdb->prefix.
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, MIN(created) AS oldest, SUM(created >= %s) AS day FROM {$table}", gmdate( 'Y-m-d H:i:s', ( null === $now ? time() : (int) $now ) - DAY_IN_SECONDS ) ), ARRAY_A );
    return is_array( $row ) ? array( (int) $row['total'], (string) $row['oldest'], (int) $row['day'] ) : array( 0, '', 0 );
}

/** One CSV line; a value that a spreadsheet would run as a formula gets a leading apostrophe. */
function csv_line( $values ) {
    $out = array();
    foreach ( $values as $value ) {
        $value = (string) $value;
        if ( '' !== $value && false !== strpos( '=+-@', $value[0] ) ) {
            $value = "'" . $value;
        }
        $out[] = preg_match( '/[",\r\n]/', $value ) ? '"' . str_replace( '"', '""', $value ) . '"' : $value;
    }
    return implode( ',', $out ) . "\r\n";
}

function csv_columns() {
    return array( 'id', 'created_utc', 'consent_id', 'revision', 'analytics', 'marketing', 'categories_offered', 'banner_version', 'language', 'ip' );
}
