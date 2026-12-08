<?php
/** Consent log module: the Consent log tab under Settings > Consent, the CSV export and the table's setup. Loaded only in the dashboard. */

namespace Hiperlink\Consent\Log;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/store.php';

/** The form sends keep and ip; the table version (db) is set by install() and kept otherwise. */
function sanitize( $input ) {
    $input = is_array( $input ) ? $input : array();
    return array(
        'keep' => isset( $input['keep'] ) ? max( 30, min( 3650, (int) $input['keep'] ) ) : 395,
        'ip'   => empty( $input['ip'] ) ? 0 : 1,
        'db'   => isset( $input['db'] ) ? (int) $input['db'] : settings()['db'],
    );
}

function register_settings() {
    register_setting( 'hiperlink_consent_log', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\Consent\Log\sanitize', 'default' => array() ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/** The table and the daily cleanup, while the module is on. */
function setup() {
    install();
    if ( ! wp_next_scheduled( PURGE_HOOK ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', PURGE_HOOK );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\setup' );

/** A sentence for the privacy policy guide (Settings > Privacy). */
function privacy_text() {
    if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
        wp_add_privacy_policy_content(
            __( 'Hiperlink Consent: consent log', 'hiperlink-consent' ),
            '<p>' . esc_html__( 'When you make a choice in our cookie banner, we keep a record of it to show that you gave or refused consent: a random consent ID (also kept in the cookie hiperlink_consent_id in your browser), the time, your choice for each category, the version of the banner and the page language. The consent ID is shown when you open the cookie settings again. Records are deleted after the time set by the site owner.', 'hiperlink-consent' ) . '</p>'
        );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\privacy_text' );

/** Download CSV: every row, oldest first, read in parts of 1000 so a large log does not need much memory. */
function handle_export() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-consent' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'hiperlink_consent_log_export' );
    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );
    print_csv();
    exit;
}
add_action( 'admin_post_hiperlink_consent_log_export', __NAMESPACE__ . '\handle_export' );

/**
 * The CSV itself, written to the response body as a file download, not HTML: every line comes from csv_line(), which
 * quotes the fields and puts an apostrophe before a cell that a spreadsheet would read as a formula.
 */
function print_csv() {
    $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the response body, not a file.
    fwrite( $out, csv_line( csv_columns() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
    global $wpdb;
    $table = table();
    $last  = 0;
    do {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the module's own table, built from $wpdb->prefix.
        $rows = DB_VERSION === settings()['db'] ? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 1000", $last ), ARRAY_A ) : array();
        foreach ( (array) $rows as $row ) {
            $last = (int) $row['id'];
            fwrite( $out, csv_line( array( $row['id'], $row['created'], $row['consent_id'], $row['rev'], $row['analytics'], $row['marketing'], $row['cats'], $row['version'], $row['lang'], $row['ip'] ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        }
    } while ( is_array( $rows ) && 1000 === count( $rows ) );
    fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
}

function yes_no( $value ) {
    return $value ? __( 'Allowed', 'hiperlink-consent' ) : __( 'Refused', 'hiperlink-consent' );
}

function render_rows( $rows ) {
    echo '<table class="widefat striped"><thead><tr>';
    foreach ( array( __( 'Time', 'hiperlink-consent' ), __( 'Consent ID', 'hiperlink-consent' ), __( 'Analytics', 'hiperlink-consent' ), __( 'Marketing', 'hiperlink-consent' ), __( 'Banner version', 'hiperlink-consent' ), __( 'Language', 'hiperlink-consent' ), __( 'IP address (shortened)', 'hiperlink-consent' ) ) as $head ) {
        echo '<th scope="col">' . esc_html( $head ) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ( $rows as $row ) {
        $cats = explode( ' ', (string) $row['cats'] );
        echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['created'] . ' UTC' ) ) ) . '</td>';
        echo '<td><a href="' . esc_url( add_query_arg( 'consent_id', $row['consent_id'], \Hiperlink\Consent\tab_url( 'log' ) ) ) . '"><code>' . esc_html( $row['consent_id'] ) . '</code></a></td>';
        foreach ( array( 'analytics', 'marketing' ) as $cat ) {
            echo '<td>' . esc_html( in_array( $cat, $cats, true ) ? yes_no( (int) $row[ $cat ] ) : __( 'Not asked', 'hiperlink-consent' ) ) . '</td>';
        }
        echo '<td><code>' . esc_html( $row['version'] ) . '</code> (' . esc_html( (string) $row['rev'] ) . ')</td><td>' . esc_html( $row['lang'] ) . '</td><td>' . esc_html( $row['ip'] ) . '</td></tr>';
    }
    echo '</tbody></table>';
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $s = settings();
    echo '<p>' . esc_html__( 'Each choice made in the banner is kept here with a random consent ID. The visitor sees that ID when they open the cookie settings again, so a question about their consent can be answered from this log. Nothing that names the visitor is kept, and the IP address only when you turn it on, shortened.', 'hiperlink-consent' ) . '</p>';
    if ( ! \Hiperlink\Consent\module_enabled( 'banner' ) ) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The Banner module is off, so no choices are made and nothing is logged.', 'hiperlink-consent' ) . '</p></div>';
    } elseif ( \Hiperlink\Consent\google_cmp() ) {
        echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Google\'s consent message asks your visitors, so this log stays empty: their answers are kept by Google\'s message in their own browser.', 'hiperlink-consent' ) . '</p></div>';
    }
    if ( DB_VERSION !== $s['db'] ) {
        echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The log table could not be created, so nothing is logged. Check that the database user may create tables.', 'hiperlink-consent' ) . '</p></div>';
    }
    list( $total, $oldest, $day ) = summary();
    /* translators: 1: number of choices, 2: number of choices in the last 24 hours */
    echo '<p>' . esc_html( sprintf( __( 'Choices in the log: %1$s, in the last 24 hours: %2$s.', 'hiperlink-consent' ), number_format_i18n( $total ), number_format_i18n( $day ) ) );
    if ( '' !== $oldest ) {
        /* translators: %s: date */
        echo ' ' . esc_html( sprintf( __( 'Oldest: %s.', 'hiperlink-consent' ), wp_date( get_option( 'date_format' ), (int) strtotime( $oldest . ' UTC' ) ) ) );
    }
    echo '</p>';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a search that only reads.
    $find = isset( $_GET['consent_id'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['consent_id'] ) ) ) : '';
    echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '"><p><input type="hidden" name="page" value="' . esc_attr( \Hiperlink\Consent\PAGE ) . '"><input type="hidden" name="tab" value="log">';
    echo '<label for="hiperlink-consent-find">' . esc_html__( 'Find a consent ID', 'hiperlink-consent' ) . '</label> <input type="search" class="regular-text code" id="hiperlink-consent-find" name="consent_id" value="' . esc_attr( $find ) . '" maxlength="32" pattern="[0-9a-fA-F]{32}"> ';
    echo '<button type="submit" class="button">' . esc_html__( 'Find', 'hiperlink-consent' ) . '</button></p></form>';
    if ( '' !== $find ) {
        $found = preg_match( '/^[0-9a-f]{32}$/', $find ) ? rows( $find, 200 ) : array();
        if ( $found ) {
            echo '<h2>' . esc_html__( 'Choices with this consent ID', 'hiperlink-consent' ) . '</h2>';
            render_rows( $found );
        } else {
            echo '<p>' . esc_html__( 'No choice with this consent ID is in the log.', 'hiperlink-consent' ) . '</p>';
        }
    }
    $latest = rows( '', 20 );
    if ( $latest ) {
        echo '<h2>' . esc_html__( 'Latest choices', 'hiperlink-consent' ) . '</h2>';
        render_rows( $latest );
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>';
        wp_nonce_field( 'hiperlink_consent_log_export' );
        echo '<input type="hidden" name="action" value="hiperlink_consent_log_export"><button type="submit" class="button">' . esc_html__( 'Download the log (CSV)', 'hiperlink-consent' ) . '</button></p></form>';
    }
    render_versions();
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_consent_log' );
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="hiperlink-consent-keep">' . esc_html__( 'Keep choices for', 'hiperlink-consent' ) . '</label></th><td><input type="number" class="small-text" id="hiperlink-consent-keep" name="' . esc_attr( OPTION ) . '[keep]" min="30" max="3650" value="' . esc_attr( (string) $s['keep'] ) . '" aria-describedby="hiperlink-consent-keep-desc"> ' . esc_html__( 'days', 'hiperlink-consent' );
    echo '<p class="description" id="hiperlink-consent-keep-desc">' . esc_html__( 'At least as long as a choice is valid (the cookie lifetime on the Banner tab), and longer if you may need to show it later. Older choices are deleted once a day.', 'hiperlink-consent' ) . '</p></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'IP address', 'hiperlink-consent' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( OPTION ) . '[ip]" value="1"' . checked( $s['ip'], 1, false ) . ' aria-describedby="hiperlink-consent-ip-desc"> ' . esc_html__( 'Keep a shortened IP address with each choice', 'hiperlink-consent' ) . '</label>';
    echo '<p class="description" id="hiperlink-consent-ip-desc">' . esc_html__( 'The last part is removed (203.0.113.0), so it shows the network, not the visitor. Behind a proxy or Cloudflare it is the proxy\'s address unless your server passes on the visitor\'s.', 'hiperlink-consent' ) . '</p></td></tr>';
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-consent' ) );
    echo '</form>';
}

/** What the visitor was asked in each banner version: the owner's own texts (none means the default texts of that plugin version). */
function render_versions() {
    $versions = get_option( VERSIONS_OPTION, array() );
    if ( ! is_array( $versions ) || ! $versions ) {
        return;
    }
    echo '<h2>' . esc_html__( 'Banner versions', 'hiperlink-consent' ) . '</h2><table class="widefat striped"><thead><tr>';
    foreach ( array( __( 'Banner version', 'hiperlink-consent' ), __( 'First choice', 'hiperlink-consent' ), __( 'Plugin version', 'hiperlink-consent' ), __( 'Revision', 'hiperlink-consent' ), __( 'Categories offered', 'hiperlink-consent' ), __( 'Your own texts', 'hiperlink-consent' ) ) as $head ) {
        echo '<th scope="col">' . esc_html( $head ) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ( array_reverse( $versions, true ) as $key => $v ) {
        echo '<tr><td><code>' . esc_html( (string) $key ) . '</code></td><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $v['time'] ?? 0 ) ) ) . '</td>';
        echo '<td>' . esc_html( (string) ( $v['plugin'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $v['rev'] ?? '' ) ) . '</td><td>' . esc_html( implode( ', ', (array) ( $v['cats'] ?? array() ) ) ) . '</td><td>';
        $texts = array_filter( (array) ( $v['texts'] ?? array() ), static function ( $t ) {
            return is_string( $t ) && '' !== trim( $t );
        } );
        if ( ! $texts ) {
            echo esc_html__( 'None: the default texts of that plugin version', 'hiperlink-consent' );
        } else {
            echo '<details><summary>' . esc_html__( 'Show', 'hiperlink-consent' ) . '</summary><dl>';
            foreach ( $texts as $name => $text ) {
                echo '<dt><code>' . esc_html( (string) $name ) . '</code></dt><dd>' . esc_html( $text ) . '</dd>';
            }
            echo '</dl></details>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\Consent\register_tab( 'log', __( 'Consent log', 'hiperlink-consent' ), __NAMESPACE__ . '\render_tab' );
} );
