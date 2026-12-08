<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Check_Speed {

    public $id = 'speed';

    public function run() {
        $url   = get_home_url();
        $start = microtime( true );

        $response = wp_remote_get( $url, [
            'timeout'     => 15,
            'redirection' => 3,
            'sslverify'   => false,
            'user-agent'  => 'FixSeal-Monitor/1.0',
        ] );

        $ttfb = (int) round( ( microtime( true ) - $start ) * 1000 );

        if ( is_wp_error( $response ) ) {
            return [
                'check'    => $this->id,
                'status'   => 'critical',
                'score'    => 0,
                'message'  => 'Homepage timed out or is unreachable',
                'detail'   => [ 'error' => $response->get_error_message() ],
                'fixed_at' => null,
            ];
        }

        // Maintain rolling history (7 readings)
        $history  = get_option( 'fixseal_speed_history', [] );
        $baseline = get_option( 'fixseal_speed_baseline', 0 );

        if ( ! $baseline ) {
            $baseline = $ttfb;
            update_option( 'fixseal_speed_baseline', $baseline, false );
        }

        $history[] = [ 'ttfb' => $ttfb, 'ts' => time() ];
        if ( count( $history ) > 7 ) {
            array_shift( $history );
        }
        update_option( 'fixseal_speed_history', $history, false );

        $ratio = $baseline > 0 ? ( $ttfb / $baseline ) : 1;

        if ( $ttfb > 10000 ) {
            $status = 'critical'; $score = 0;
            $msg    = "Homepage timed out ({$ttfb}ms)";
        } elseif ( $ratio > 2.0 ) {
            $status = 'critical'; $score = 20;
            $msg    = "Homepage loading very slowly ({$ttfb}ms vs baseline {$baseline}ms)";
        } elseif ( $ratio > 1.3 ) {
            $status = 'warning'; $score = 60;
            $msg    = "Homepage slower than usual ({$ttfb}ms vs baseline {$baseline}ms)";
        } else {
            $status = 'ok'; $score = 100;
            $msg    = "Homepage loading normally ({$ttfb}ms)";
        }

        return [
            'check'    => $this->id,
            'status'   => $status,
            'score'    => $score,
            'message'  => $msg,
            'detail'   => [ 'ttfb_ms' => $ttfb, 'baseline_ms' => $baseline, 'ratio' => round( $ratio, 2 ) ],
            'fixed_at' => null,
        ];
    }
}
