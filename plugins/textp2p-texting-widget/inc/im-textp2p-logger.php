<?php
/**
 * TextP2P activity log file
 *
 * Writes one row per event (nonce problems, captcha result, API call, final
 * result, browser-side errors) into {prefix}textp2p_logs so any failed
 * submission can be traced later. Logging is controlled from
 * Settings > TextP2P > Logs and is OFF unless enabled there.
 *
 * Privacy: message text, names, captcha tokens and API keys are never stored.
 * Phone numbers and e-mail addresses are masked.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'IM_TEXTP2P_LOG_DB_VERSION', '1' );
define( 'IM_TEXTP2P_LOG_CRON', 'imtextp2p_purge_logs' );
define( 'IM_TEXTP2P_LOG_MAX_ROWS', 20000 ); // hard cap, oldest rows are trimmed

/* ------------------------------------------------------------------ */
/* Table / cron setup                                                  */
/* ------------------------------------------------------------------ */

function imTextP2PLogTable() {
    global $wpdb;
    return $wpdb->prefix . 'textp2p_logs';
}

function imTextP2PLogInstall() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table   = imTextP2PLogTable();
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$table} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        created_at DATETIME NOT NULL,
        request_id VARCHAR(16) NOT NULL DEFAULT '',
        event VARCHAR(40) NOT NULL DEFAULT '',
        status VARCHAR(10) NOT NULL DEFAULT 'info',
        message VARCHAR(255) NOT NULL DEFAULT '',
        ip VARCHAR(45) NOT NULL DEFAULT '',
        user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        context LONGTEXT NULL,
        PRIMARY KEY  (id),
        KEY created_at (created_at),
        KEY status (status),
        KEY event (event),
        KEY request_id (request_id)
    ) {$charset};";

    dbDelta( $sql );
    update_option( 'imtextp2p_log_db_version', IM_TEXTP2P_LOG_DB_VERSION );
}

/* Create the table on activation AND when the plugin is upgraded by file replace. */
add_action( 'admin_init', 'imTextP2PLogMaybeInstall' );
function imTextP2PLogMaybeInstall() {
    if ( get_option( 'imtextp2p_log_db_version' ) !== IM_TEXTP2P_LOG_DB_VERSION ) {
        imTextP2PLogInstall();
    }
    if ( ! wp_next_scheduled( IM_TEXTP2P_LOG_CRON ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', IM_TEXTP2P_LOG_CRON );
    }
}

add_action( IM_TEXTP2P_LOG_CRON, 'imTextP2PLogPurge' );
function imTextP2PLogPurge() {
    global $wpdb;
    $table = imTextP2PLogTable();
    $days  = imTextP2PLogRetentionDays();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$table} WHERE created_at < %s",
        gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS )
    ) );

    // Hard row cap.
    $count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
    if ( $count > IM_TEXTP2P_LOG_MAX_ROWS ) {
        $cut = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d",
            IM_TEXTP2P_LOG_MAX_ROWS
        ) );
        if ( $cut ) {
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", $cut ) );
        }
    }
}

/* ------------------------------------------------------------------ */
/* Settings helpers                                                    */
/* ------------------------------------------------------------------ */

function imTextP2PLogEnabled( $verbose = false ) {
    $options = get_option( 'imtextp2p_options' );
    if ( empty( $options['im_logging'] ) || $options['im_logging'] !== 'on' ) {
        return false;
    }
    if ( $verbose ) {
        return ! empty( $options['im_logging_verbose'] ) && $options['im_logging_verbose'] === 'on';
    }
    return true;
}

function imTextP2PLogRetentionDays() {
    $options = get_option( 'imtextp2p_options' );
    $days    = isset( $options['im_log_retention_days'] ) ? (int) $options['im_log_retention_days'] : 30;
    return max( 1, min( 365, $days ) );
}

/* ------------------------------------------------------------------ */
/* Writing                                                             */
/* ------------------------------------------------------------------ */

/** One id per PHP request so all events of a single submit can be grouped. */
function imTextP2PLogRequestId() {
    static $id = null;
    if ( $id === null ) {
        $id = substr( md5( uniqid( '', true ) ), 0, 10 );
    }
    return $id;
}

function imTextP2PLogClientIp() {
    return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
}

function imTextP2PLogMaskPhone( $phone ) {
    $digits = preg_replace( '/\D+/', '', (string) $phone );
    if ( $digits === '' ) {
        return '';
    }
    return str_repeat( '*', max( 0, strlen( $digits ) - 4 ) ) . substr( $digits, -4 );
}

function imTextP2PLogMaskEmail( $email ) {
    $email = (string) $email;
    if ( $email === '' || strpos( $email, '@' ) === false ) {
        return '';
    }
    list( $local, $domain ) = explode( '@', $email, 2 );
    return substr( $local, 0, 1 ) . '***@' . $domain;
}

/** Request details useful when diagnosing cache / nonce problems. */
function imTextP2PLogRequestContext() {
    $ref = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
    $ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
    return array(
        'page'      => substr( $ref, 0, 255 ),
        'ua'        => substr( $ua, 0, 200 ),
        'logged_in' => is_user_logged_in(),
    );
}

/**
 * Write a log row.
 *
 * @param string $event   Short machine name, e.g. 'nonce_invalid'.
 * @param string $status  'info' | 'success' | 'warning' | 'error'.
 * @param string $message Human readable summary (max 255 chars).
 * @param array  $context Extra data (stored as JSON). Never pass secrets.
 * @param bool   $verbose true = only written when "verbose" logging is on.
 */
function imTextP2PLog( $event, $status = 'info', $message = '', $context = array(), $verbose = false ) {
    if ( ! imTextP2PLogEnabled( $verbose ) ) {
        return false;
    }
    global $wpdb;

    // Defensive: never store anything that looks like a secret.
    foreach ( array( 'secret', 'AUTH_SECRET', 'AUTH_USERNAME', 'token', 'password' ) as $bad ) {
        unset( $context[ $bad ] );
    }
    $json = $context ? wp_json_encode( $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : null;
    if ( is_string( $json ) && strlen( $json ) > 5000 ) {
        $json = substr( $json, 0, 5000 );
    }

    // Never let logging break a form submission.
    $suppress = $wpdb->suppress_errors( true );
    $ok = $wpdb->insert(
        imTextP2PLogTable(),
        array(
            'created_at' => gmdate( 'Y-m-d H:i:s' ),
            'request_id' => imTextP2PLogRequestId(),
            'event'      => substr( sanitize_key( $event ), 0, 40 ),
            'status'     => in_array( $status, array( 'info', 'success', 'warning', 'error' ), true ) ? $status : 'info',
            'message'    => substr( sanitize_text_field( $message ), 0, 255 ),
            'ip'         => substr( imTextP2PLogClientIp(), 0, 45 ),
            'user_id'    => get_current_user_id(),
            'context'    => $json,
        ),
        array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
    );
    $wpdb->suppress_errors( $suppress );
    return (bool) $ok;
}

/* ------------------------------------------------------------------ */
/* Browser-side error reports (front end -> log)                       */
/* ------------------------------------------------------------------ */

add_action( 'wp_ajax_im_textp2p_log_client', 'imTextP2PLogClientEvent' );
add_action( 'wp_ajax_nopriv_im_textp2p_log_client', 'imTextP2PLogClientEvent' );
function imTextP2PLogClientEvent() {
    nocache_headers();

    if ( ! imTextP2PLogEnabled() ) {
        wp_send_json_success();
    }

    // Public endpoint: whitelist events + rate limit to stop log flooding.
    $allowed = array( 'nonce_fetch_failed', 'submit_ajax_error', 'submit_bad_response' );
    $event   = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( $_POST['event'] ) ) : '';
    if ( ! in_array( $event, $allowed, true ) ) {
        wp_send_json_error( null, 400 );
    }

    $key   = 'imtextp2p_logrl_' . md5( imTextP2PLogClientIp() );
    $count = (int) get_transient( $key );
    if ( $count >= 10 ) {
        wp_send_json_success();
    }
    set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

    $ctx = imTextP2PLogRequestContext();
    $ctx['http_status'] = isset( $_POST['http_status'] ) ? (int) $_POST['http_status'] : 0;
    $ctx['text_status'] = isset( $_POST['text_status'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['text_status'] ) ), 0, 40 ) : '';
    $ctx['response']    = isset( $_POST['response'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['response'] ) ), 0, 200 ) : '';
    $ctx['source']      = 'browser';

    imTextP2PLog( $event, 'error', 'Browser reported: ' . $event, $ctx );
    wp_send_json_success();
}

/* ------------------------------------------------------------------ */
/* Admin: clear + CSV export                                           */
/* ------------------------------------------------------------------ */

add_action( 'admin_post_imtextp2p_clear_logs', 'imTextP2PLogClearAction' );
function imTextP2PLogClearAction() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Not allowed.', 'textp2p-texting-widget' ), '', 403 );
    }
    check_admin_referer( 'imtextp2p_clear_logs' );
    global $wpdb;
    $wpdb->query( 'TRUNCATE TABLE ' . imTextP2PLogTable() ); // phpcs:ignore
    wp_safe_redirect( admin_url( 'options-general.php?page=' . IM_TEXTP2P_ADMIN_SLUG . '&im_log_cleared=1#top#logs' ) );
    exit;
}

add_action( 'admin_post_imtextp2p_export_logs', 'imTextP2PLogExportAction' );
function imTextP2PLogExportAction() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Not allowed.', 'textp2p-texting-widget' ), '', 403 );
    }
    check_admin_referer( 'imtextp2p_export_logs' );
    global $wpdb;
    $rows = $wpdb->get_results( 'SELECT * FROM ' . imTextP2PLogTable() . ' ORDER BY id DESC', ARRAY_A ); // phpcs:ignore

    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="textp2p-logs-' . gmdate( 'Ymd-His' ) . '.csv"' );

    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, array( 'id', 'created_at_utc', 'request_id', 'event', 'status', 'message', 'ip', 'user_id', 'context' ) );
    foreach ( (array) $rows as $r ) {
        // Prefix cells starting with = + - @ to prevent CSV formula injection.
        foreach ( $r as $k => $v ) {
            if ( is_string( $v ) && $v !== '' && strpbrk( $v[0], '=+-@' ) !== false ) {
                $r[ $k ] = "'" . $v;
            }
        }
        fputcsv( $out, array( $r['id'], $r['created_at'], $r['request_id'], $r['event'], $r['status'], $r['message'], $r['ip'], $r['user_id'], $r['context'] ) );
    }
    fclose( $out );
    exit;
}

/* ------------------------------------------------------------------ */
/* Admin: query helper for the viewer                                  */
/* ------------------------------------------------------------------ */

function imTextP2PLogQuery( $status = '', $search = '', $paged = 1, $per_page = 25 ) {
    global $wpdb;
    $table = imTextP2PLogTable();
    $where = array( '1=1' );
    $args  = array();

    if ( in_array( $status, array( 'info', 'success', 'warning', 'error' ), true ) ) {
        $where[] = 'status = %s';
        $args[]  = $status;
    }
    if ( $search !== '' ) {
        $like    = '%' . $wpdb->esc_like( $search ) . '%';
        $where[] = '(event LIKE %s OR message LIKE %s OR request_id LIKE %s OR ip LIKE %s OR context LIKE %s)';
        array_push( $args, $like, $like, $like, $like, $like );
    }
    $where_sql = implode( ' AND ', $where );

    $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
    $total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) );

    $offset   = max( 0, ( $paged - 1 ) * $per_page );
    $sql      = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
    $rows     = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $per_page, $offset ) ) ) );

    return array( 'rows' => (array) $rows, 'total' => $total );
}
