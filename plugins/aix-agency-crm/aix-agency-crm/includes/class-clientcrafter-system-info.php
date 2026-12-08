<?php
/**
 * Debug / system info for closed-beta support emails.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Collects non-secret environment details for support.
 */
class ClientCrafter_System_Info {

    /**
     * @return array<string, mixed>
     */
    public static function collect() {
        global $wpdb, $wp_version;

        $counts = array();
        foreach ( array( 'companies', 'people', 'deals', 'tasks', 'notes', 'form_submissions', 'usage_log' ) as $table ) {
            $full = ClientCrafter_Db::table( $table );
            $counts[ $table ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i", $full ) );
        }

        return array(
            'plugin_version'   => defined( 'CLIENTCRAFTER_VERSION' ) ? CLIENTCRAFTER_VERSION : '',
            'db_version'       => (string) get_option( ClientCrafter_Settings::DB_VERSION, '' ),
            'wordpress'        => is_string( $wp_version ?? null ) ? $wp_version : '',
            'php'              => PHP_VERSION,
            'mysql'            => isset( $wpdb->db_version ) ? (string) $wpdb->db_version() : '',
            'multisite'        => is_multisite() ? 'yes' : 'no',
            'connected'        => ClientCrafter_Cloud::is_connected() ? 'yes' : 'no',
            'api_base_url'     => ClientCrafter_Settings::api_base_url(),
            'woo_capture'      => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::WOO_CAPTURE, '0' ) ? 'yes' : 'no',
            'submission_retention' => ClientCrafter_Settings::submission_retention_days(),
            'delete_on_uninstall'  => ClientCrafter_Settings::should_delete_on_uninstall() ? 'yes' : 'no',
            'onboarding_done'  => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::ONBOARDING_DONE, '0' ) ? 'yes' : 'no',
            'record_counts'    => $counts,
            'active_theme'     => function_exists( 'wp_get_theme' ) ? (string) wp_get_theme()->get( 'Name' ) : '',
            'memory_limit'     => (string) ini_get( 'memory_limit' ),
            'timezone'         => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '',
            'generated_at'     => gmdate( 'c' ),
        );
    }

    /**
     * Plain-text block suitable for pasting into a support email.
     *
     * @return string
     */
    public static function as_text() {
        $info = self::collect();
        $lines = array( 'AIX Agency CRM system info', '-------------------------' );
        foreach ( $info as $key => $value ) {
            if ( is_array( $value ) ) {
                $lines[] = $key . ':';
                foreach ( $value as $k => $v ) {
                    $lines[] = '  ' . $k . ': ' . ( is_scalar( $v ) ? (string) $v : wp_json_encode( $v ) );
                }
                continue;
            }
            $lines[] = $key . ': ' . ( is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
        }
        return implode( "\n", $lines );
    }
}
