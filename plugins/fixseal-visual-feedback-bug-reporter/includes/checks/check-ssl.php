<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Check_SSL {

    public $id = 'ssl';

    public function run() {
        $site_url = get_site_url();

        if ( strpos( $site_url, 'https://' ) !== 0 ) {
            return $this->result( 'critical', 0, 'Site is not using HTTPS — visitors see a security warning', [] );
        }

        $domain = wp_parse_url( $site_url, PHP_URL_HOST );

        try {
            $ctx = stream_context_create( [
                'ssl' => [
                    'capture_peer_cert' => true,
                    'verify_peer'       => true,
                    'verify_peer_name'  => true,
                    'SNI_enabled'       => true,
                ],
            ] );

            $fp = @stream_socket_client( "ssl://{$domain}:443", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx );

            if ( ! $fp ) {
                return $this->result( 'critical', 0, 'SSL certificate is invalid or cannot be verified', [ 'error' => $errstr ] );
            }

            $params    = stream_context_get_params( $fp );
            $cert_raw  = $params['options']['ssl']['peer_certificate'] ?? null;
            fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

            if ( ! $cert_raw ) {
                return $this->result( 'critical', 0, 'Could not read SSL certificate details', [] );
            }

            $cert      = openssl_x509_parse( $cert_raw );
            $expires   = $cert['validTo_time_t'] ?? 0;
            $days_left = $expires ? (int) ( ( $expires - time() ) / DAY_IN_SECONDS ) : 0;

            update_option( 'fixseal_ssl_expiry', [ 'days' => $days_left, 'date' => gmdate( 'Y-m-d', $expires ), 'ts' => time() ], false );

            if ( $days_left < 7 ) {
                return $this->result( 'critical', 10, "SSL certificate expires in {$days_left} days — renew immediately", [ 'expires_days' => $days_left ] );
            } elseif ( $days_left < 30 ) {
                return $this->result( 'warning', 60, "SSL certificate expires in {$days_left} days — renew soon", [ 'expires_days' => $days_left ] );
            }

            return $this->result( 'ok', 100, "SSL valid, expires in {$days_left} days", [ 'expires_days' => $days_left, 'expires_date' => gmdate( 'Y-m-d', $expires ) ] );

        } catch ( Exception $e ) {
            return $this->result( 'critical', 0, 'SSL check failed: ' . $e->getMessage(), [] );
        }
    }

    private function result( $status, $score, $message, $detail ) {
        return [
            'check'    => $this->id,
            'status'   => $status,
            'score'    => $score,
            'message'  => $message,
            'detail'   => $detail,
            'fixed_at' => null,
        ];
    }
}
