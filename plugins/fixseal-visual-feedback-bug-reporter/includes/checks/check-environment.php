<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Check_Environment {

    public $id = 'environment';

    public function run() {
        $issues = [];
        $score  = 100;

        // PHP version
        $php = phpversion();
        if ( version_compare( $php, '7.4', '<' ) ) {
            $issues[] = 'PHP ' . $php . ' is end-of-life and has known security vulnerabilities — upgrade immediately.';
            $score   -= 40;
        } elseif ( version_compare( $php, '8.0', '<' ) ) {
            $issues[] = 'PHP ' . $php . ' will reach end-of-life soon — upgrading to PHP 8.1+ is recommended.';
            $score   -= 20;
        }

        // WP_DEBUG in production
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            $issues[] = 'WP_DEBUG is ON — PHP error messages may be visible to your site visitors.';
            $score   -= 15;
        }

        // PHP memory limit
        $memory = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
        if ( $memory > 0 && $memory < 128 * MB_IN_BYTES ) {
            $issues[] = 'PHP memory limit (' . ini_get( 'memory_limit' ) . ') is below the recommended 128 MB — plugins may crash under load.';
            $score   -= 15;
        }

        // File editor accessible
        if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
            $issues[] = 'DISALLOW_FILE_EDIT is not set — the Theme/Plugin code editor in wp-admin is accessible, which is a security risk.';
            $score   -= 10;
        }

        $score  = max( 0, $score );
        $status = $score === 100 ? 'ok' : ( $score >= 60 ? 'warning' : 'critical' );
        $msg    = empty( $issues )
            ? 'PHP ' . $php . ' · Server environment looks healthy.'
            : $issues[0];

        return [
            'check'    => $this->id,
            'status'   => $status,
            'score'    => $score,
            'message'  => $msg,
            'detail'   => [ 'php_version' => $php, 'issues' => $issues ],
            'fixed_at' => null,
        ];
    }
}
