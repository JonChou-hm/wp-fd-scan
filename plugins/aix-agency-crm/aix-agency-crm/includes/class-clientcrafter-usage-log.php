<?php
/**
 * Local Copilot usage log for billing disputes.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Append-only log of AI Copilot runs (success and failure).
 *
 * Credits are recorded as 1 only when the hosted API returns success.
 * Failed / timed-out / quota errors record credits = 0.
 */
class ClientCrafter_Usage_Log {

    public const MAX_ROWS = 500;

    /**
     * @param string $action     Copilot action slug.
     * @param string $status     success|error|timeout|quota|rate_limited|other.
     * @param int    $credits    Credits consumed (0 on failure).
     * @param string $error_code Optional API/WP_Error code.
     * @param string $message    Short message.
     */
    public static function record( $action, $status, $credits = 0, $error_code = '', $message = '' ) {
        global $wpdb;

        $table = ClientCrafter_Db::table( 'usage_log' );
        $wpdb->insert(
            $table,
            array(
                'action'     => sanitize_key( (string) $action ),
                'status'     => sanitize_key( (string) $status ),
                'credits'    => max( 0, (int) $credits ),
                'error_code' => sanitize_key( (string) $error_code ),
                'message'    => sanitize_text_field( self::truncate( (string) $message, 250 ) ),
                'created_at' => ClientCrafter_Db::now(),
            ),
            array( '%s', '%s', '%d', '%s', '%s', '%s' )
        );

        self::trim();
    }

    /**
     * @param array<string, mixed> $args page, per_page.
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list_entries( array $args = array() ) {
        global $wpdb;

        $table    = ClientCrafter_Db::table( 'usage_log' );
        $page     = max( 1, (int) ( $args['page'] ?? 1 ) );
        $per_page = min( 100, max( 1, (int) ( $args['per_page'] ?? 50 ) ) );
        $offset   = ( $page - 1 ) * $per_page;

        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i", $table ) );
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d",
                $table,
                $per_page,
                $offset
            )
        );

        $items = array();
        foreach ( (array) $rows as $row ) {
            $items[] = array(
                'id'         => (int) $row->id,
                'action'     => (string) $row->action,
                'status'     => (string) $row->status,
                'credits'    => (int) $row->credits,
                'error_code' => (string) $row->error_code,
                'message'    => (string) $row->message,
                'created_at' => (string) $row->created_at,
            );
        }

        return array(
            'items' => $items,
            'total' => $total,
        );
    }

    /**
     * Keep the newest MAX_ROWS rows.
     */
    private static function trim() {
        global $wpdb;

        $table = ClientCrafter_Db::table( 'usage_log' );
        $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i", $table ) );
        if ( $count <= self::MAX_ROWS ) {
            return;
        }
        $keep_from = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d",
                $table,
                self::MAX_ROWS - 1
            )
        );
        if ( $keep_from > 0 ) {
            $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id < %d", $table, $keep_from ) );
        }
    }

    /**
     * Map a WP_Error / HTTP failure into a log status slug.
     *
     * @param string $code Error code.
     * @return string
     */
    public static function status_for_error( $code ) {
        $code = (string) $code;
        if ( 'timeout' === $code ) {
            return 'timeout';
        }
        if ( 'quota_exceeded' === $code ) {
            return 'quota';
        }
        if ( 'rate_limited' === $code ) {
            return 'rate_limited';
        }
        return 'error';
    }

    /**
     * @param string $text Input.
     * @param int    $max  Max length.
     * @return string
     */
    private static function truncate( $text, $max ) {
        if ( strlen( $text ) <= $max ) {
            return $text;
        }
        return substr( $text, 0, $max );
    }
}
