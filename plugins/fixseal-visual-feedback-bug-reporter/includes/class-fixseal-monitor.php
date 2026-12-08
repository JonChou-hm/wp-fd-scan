<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Monitor {

    // ─── Run all checks and send report ───────────────────────────────────────
    public function run_and_report() {
        $snapshot = $this->run_all_checks();

        // Persist snapshot for the admin dashboard
        update_option( 'fixseal_last_snapshot', $snapshot, false );
        update_option( 'fixseal_last_check_ts', time(), false );

        // Set alert flag for any critical check; clear it when the check resolves.
        $critical_check = null;
        foreach ( $snapshot['checks'] as $check ) {
            if ( $check['status'] === 'critical' ) {
                $critical_check = $check;
                break;
            }
        }

        if ( $critical_check ) {
            $this->maybe_set_alert( $critical_check );
        } else {
            // All checks passed — clear any stale pending alert so it stops showing.
            $existing = get_option( 'fixseal_pending_alert', [] );
            if ( ! empty( $existing ) && empty( $existing['shown'] ) ) {
                delete_option( 'fixseal_pending_alert' );
            }
        }

        $this->send_report( $snapshot );
    }

    // ─── Compile all check results ────────────────────────────────────────────
    public function run_all_checks() {
        $check_files = [
            'check-ssl',
            'check-forms',
            'check-php-errors',
            'check-404s',
            'check-updates',
            'check-speed',
            'check-elementor',
            'check-environment',
        ];

        foreach ( $check_files as $file ) {
            require_once FIXSEAL_PLUGIN_DIR . "includes/checks/{$file}.php";
        }

        $checks = [
            new FixSeal_Check_SSL(),
            new FixSeal_Check_Forms(),
            new FixSeal_Check_PHP_Errors(),
            new FixSeal_Check_404s(),
            new FixSeal_Check_Updates(),
            new FixSeal_Check_Speed(),
            new FixSeal_Check_Elementor(),
            new FixSeal_Check_Environment(),
        ];

        $results = [];
        foreach ( $checks as $check ) {
            try {
                $results[] = $check->run();
            } catch ( Exception $e ) {
                $results[] = [
                    'check'    => $check->id ?? 'unknown',
                    'status'   => 'error',
                    'score'    => 0,
                    'message'  => 'Check failed to run',
                    'detail'   => [],
                    'fixed_at' => null,
                ];
            }
        }

        return $this->compile_snapshot( $results );
    }

    // ─── Build the snapshot object ────────────────────────────────────────────
    private function compile_snapshot( array $results ) {
        $last        = get_option( 'fixseal_last_snapshot', [] );
        $last_checks = [];

        if ( ! empty( $last['checks'] ) ) {
            foreach ( $last['checks'] as $c ) {
                $last_checks[ $c['check'] ] = $c['status'];
            }
        }

        // Detect worsened checks since last run
        $changed = [];
        foreach ( $results as $r ) {
            $prev = $last_checks[ $r['check'] ] ?? null;
            if ( $prev && $this->severity_level( $r['status'] ) > $this->severity_level( $prev ) ) {
                $changed[] = $r['check'];
            }
        }

        return [
            'site_url'       => get_site_url(),
            'site_name'      => get_bloginfo( 'name' ),
            'timestamp'      => current_time( 'c' ),
            'overall_status' => $this->get_worst_status( $results ),
            'overall_score'  => $this->average_scores( $results ),
            'checks'         => $results,
            'changed'        => $changed,
            'wp_version'     => get_bloginfo( 'version' ),
            'php_version'    => PHP_VERSION,
            'active_theme'   => get_stylesheet(),
            'plugin_count'   => count( get_option( 'active_plugins', [] ) ),
        ];
    }

    private function get_worst_status( array $results ) {
        $worst = 'ok';
        foreach ( $results as $r ) {
            if ( $this->severity_level( $r['status'] ) > $this->severity_level( $worst ) ) {
                $worst = $r['status'];
            }
        }
        return $worst;
    }

    private function average_scores( array $results ) {
        $scores = array_filter( array_column( $results, 'score' ), 'is_numeric' );
        return empty( $scores ) ? 100 : (int) round( array_sum( $scores ) / count( $scores ) );
    }

    private function severity_level( $status ) {
        return [ 'ok' => 0, 'skip' => 0, 'error' => 1, 'warning' => 2, 'critical' => 3 ][ $status ] ?? 0;
    }

    // ─── Alert management ─────────────────────────────────────────────────────
    private function maybe_set_alert( array $check ) {
        $existing = get_option( 'fixseal_pending_alert', [] );

        // Don't overwrite an alert the user hasn't seen yet
        if ( ! empty( $existing ) && empty( $existing['shown'] ) ) {
            return;
        }

        $message = $this->fallback_message( $check );
        if ( class_exists( 'FixSeal_AI' ) ) {
            $ai = new FixSeal_AI();
            if ( $ai->is_available() ) {
                $message = $ai->translate_check( $check );
            }
        }

        update_option( 'fixseal_pending_alert', [
            'check'     => $check['check'],
            'message'   => $message ?: $check['message'],
            'severity'  => $check['status'],
            'timestamp' => current_time( 'c' ),
            'shown'     => false,
        ], false );
    }

    private function fallback_message( array $check ) {
        $map = [
            'ssl'        => [ 'critical' => 'Your SSL certificate has expired or is invalid — visitors see a security warning.' ],
            'forms'      => [ 'critical' => 'Your contact form appears to have stopped working — visitors cannot reach you.' ],
            'php_errors' => [ 'critical' => 'Your site is generating serious technical errors that may be affecting visitors.' ],
            '404s'       => [ 'critical' => 'Many pages on your site are broken — visitors are hitting dead ends.' ],
            'updates'    => [ 'critical' => 'Your site has many outdated components — this is a security risk.' ],
            'speed'      => [ 'critical' => 'Your site is loading very slowly — visitors may be leaving before it loads.' ],
            'elementor'  => [ 'critical' => 'Elementor page sections are not loading correctly on your site.' ],
        ];
        return $map[ $check['check'] ][ $check['status'] ] ?? $check['message'];
    }

    // ─── Notify add-ons when a health snapshot is ready ──────────────────────
    private function send_report( array $snapshot ) {
        $opts = get_option( 'fixseal_settings', [] );
        if ( empty( $opts['monitoring_opt_in'] ) || '1' !== $opts['monitoring_opt_in'] ) {
            return;
        }

        do_action( 'fixseal_monitor_snapshot_ready', $snapshot );
    }

    // ─── REST: GET /fixseal/v1/check-alerts ─────────────────────────────────
    public function rest_check_alerts() {
        $alert = get_option( 'fixseal_pending_alert', [] );

        if ( empty( $alert ) || ! empty( $alert['shown'] ) ) {
            return new WP_REST_Response( [ 'has_alert' => false ], 200 );
        }

        return new WP_REST_Response( [
            'has_alert' => true,
            'alert'     => [
                'check'     => $alert['check'],
                'message'   => $alert['message'],
                'severity'  => $alert['severity'],
                'timestamp' => $alert['timestamp'],
            ],
        ], 200 );
    }

    // ─── REST: POST /fixseal/v1/dismiss-alert ───────────────────────────────
    public function rest_dismiss_alert() {
        $alert = get_option( 'fixseal_pending_alert', [] );
        if ( ! empty( $alert ) ) {
            $alert['shown'] = true;
            update_option( 'fixseal_pending_alert', $alert, false );
        }
        return new WP_REST_Response( [ 'success' => true ], 200 );
    }
}
