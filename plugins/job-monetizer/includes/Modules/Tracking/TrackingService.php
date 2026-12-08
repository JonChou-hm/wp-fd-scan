<?php

namespace JobMonetizer\Modules\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TrackingService {

    public function init(): void {
        // No hooks needed — tracking is handled via AJAX (log_apply_click)
        // and direct URL redirects (get_apply_redirect_url).
    }

    private function get_user_ip(): string {
        $ip = '';

        if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $ips = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
            $ip  = trim( $ips[0] );
        } elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
        }

        return $ip;
    }

    /**
     * Log an apply click from the AJAX handler (direct params, no rate limiting skip).
     * Returns false if the request is rate-limited.
     */
    public function log_apply_click( string $job_id, string $job_title, string $click_type, string $location ): bool {
        global $wpdb;

        // Rate limiting: max 10 clicks per minute per IP.
        $ip       = $this->get_user_ip();
        $rate_key = 'jobmo_rate_' . md5( $ip );
        $clicks   = (int) get_transient( $rate_key );

        if ( $clicks >= 10 ) {
            return false;
        }

        set_transient( $rate_key, $clicks + 1, MINUTE_IN_SECONDS );

        $table_name = $wpdb->prefix . 'jobmo_tracking';

        $result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $table_name,
            [
                'job_id'     => $job_id,
                'job_title'  => $job_title,
                'click_type' => $click_type,
                'location'   => $location,
                'referrer'   => wp_get_referer() ?: '',
                'user_ip'    => $ip,
                'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
                'created_at' => current_time( 'mysql' ),
            ],
            [ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
        );

        return true;
    }

    /**
     * Build the full apply redirect URL for a job.
     *
     * Appends revenue-attribution query params to the job's raw apply URL
     * so that clicks from this site are credited to the publisher.
     *
     * @param array $job Normalized job array (must contain 'apply_url').
     * @return string Full URL with attribution params.
     */
    public static function get_apply_redirect_url( array $job ): string {
        $base_url = $job['apply_url'] ?? '';

        if ( empty( $base_url ) ) {
            return '#';
        }

        $domain = self::get_site_domain();

        return add_query_arg(
            [
                'clientId'   => '6973480d54ba3dc1224e0173',
                'clientName' => $domain,
                'domainName' => $domain,
                'source'     => 'artha-link',
            ],
            $base_url
        );
    }

    /**
     * Get the site domain without protocol, www, or trailing slash.
     */
    public static function get_site_domain(): string {
        $site_url = get_site_url();
        return (string) preg_replace( '/^https?:\/\/(www\.)?/i', '', rtrim( $site_url, '/' ) );
    }
}
