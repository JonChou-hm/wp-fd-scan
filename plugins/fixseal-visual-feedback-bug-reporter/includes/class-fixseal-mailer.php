<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * FixSeal_Mailer — routes plugin emails through the configured mail method
 * and maintains a delivery log for diagnostics.
 *
 * Core methods:
 *  wp_mail  — WordPress default (uses whatever transport is configured on the server)
 *  smtp     — Custom SMTP reconfigured via phpmailer_init hook
 *
 * Paid add-ons can register extra delivery methods with the fixseal_mail_methods
 * filter and send through them with the fixseal_mailer_send filter.
 */
class FixSeal_Mailer {

    const LOG_OPTION  = 'fixseal_mail_log';
    const LOG_MAX     = 30;   // Keep the last 30 entries

    // ─── Public send API ──────────────────────────────────────────────────────

    /**
     * Send an HTML email using the method configured in plugin settings.
     *
     * @param string $to       Recipient address.
     * @param string $subject  Email subject.
     * @param string $html     Full HTML body.
     * @param string $reply_to Optional reply-to address.
     * @param string $cc       Optional CC address (e.g. "Name <email>").
     * @return bool|WP_Error   true on success, WP_Error on failure.
     */
    public static function send( $to, $subject, $html, $reply_to = '', $cc = '' ) {
        $opts = get_option( 'fixseal_settings', [] );

        $configured = $opts['mail_method'] ?? 'wp_mail';
        $methods    = apply_filters( 'fixseal_mail_methods', [
            'wp_mail' => 'WordPress default (wp_mail)',
            'smtp'    => 'Custom SMTP',
        ] );
        $method     = array_key_exists( $configured, $methods ) ? $configured : 'wp_mail';

        $filtered_result = apply_filters( 'fixseal_mailer_send', null, $method, $to, $subject, $html, $reply_to, $opts, $cc );
        if ( null !== $filtered_result ) {
            $result = $filtered_result;
        } else {
            $result = self::send_via_wp_mail( $to, $subject, $html, $reply_to, $opts, $method, $cc );
        }

        // Log the result
        $ok  = ( true === $result );
        $err = is_wp_error( $result ) ? $result->get_error_message() : ( $ok ? '' : 'wp_mail() returned false — check server mail config or switch to SMTP/API delivery' );
        self::log( $method, $to, $subject, $ok, $err );

        return $result;
    }

    // ─── wp_mail / SMTP ───────────────────────────────────────────────────────

    private static function send_via_wp_mail( $to, $subject, $html, $reply_to, $opts, $method, $cc = '' ) {
        // Capture wp_mail failures via action hook
        $captured_error = null;
        $fail_listener  = function ( $mail_error ) use ( &$captured_error ) {
            $msg = '';
            if ( $mail_error instanceof WP_Error ) {
                foreach ( $mail_error->get_error_messages() as $m ) {
                    $msg .= $m . ' ';
                }
            } elseif ( isset( $mail_error['phpmailer_exception_code'] ) ) {
                $msg = 'PHPMailer error ' . $mail_error['phpmailer_exception_code'];
            }
            $captured_error = trim( $msg ) ?: 'Unknown wp_mail failure';
        };
        add_action( 'wp_mail_failed', $fail_listener );

        // For 'smtp', configure PHPMailer for this send only
        if ( 'smtp' === $method ) {
            add_action( 'phpmailer_init', [ __CLASS__, 'configure_phpmailer' ] );
        }

        $from_name  = ! empty( $opts['sender_name'] )  ? $opts['sender_name']
                    : ( ! empty( $opts['developer_name'] ) ? $opts['developer_name'] : get_bloginfo( 'name' ) );
        $from_email = ! empty( $opts['sender_email'] ) ? $opts['sender_email']
                    : ( ! empty( $opts['notification_email'] ) ? $opts['notification_email'] : get_option( 'admin_email' ) );

        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $from_name . ' <' . $from_email . '>',
        ];
        if ( $reply_to ) {
            $headers[] = 'Reply-To: ' . $reply_to;
        }
        if ( $cc ) {
            $headers[] = 'Cc: ' . $cc;
        }

        $sent = wp_mail( $to, $subject, $html, $headers );

        if ( 'smtp' === $method ) {
            remove_action( 'phpmailer_init', [ __CLASS__, 'configure_phpmailer' ] );
        }
        remove_action( 'wp_mail_failed', $fail_listener );

        if ( ! $sent ) {
            $msg = $captured_error ?: 'wp_mail() returned false — server may not have a working mail transport';
            return new WP_Error( 'wp_mail_failed', $msg );
        }

        return true;
    }

    /**
     * Hooked to phpmailer_init — applies SMTP settings when method = 'smtp'.
     *
     * @param PHPMailer $phpmailer Passed by reference.
     */
    public static function configure_phpmailer( $phpmailer ) {
        $opts = get_option( 'fixseal_settings', [] );
        if ( ( $opts['mail_method'] ?? '' ) !== 'smtp' ) {
            return;
        }

        $host       = trim( $opts['smtp_host']       ?? '' );
        $port       = (int) ( $opts['smtp_port']     ?? 587 );
        $encryption = $opts['smtp_encryption']       ?? 'tls';
        $user       = trim( $opts['smtp_user']       ?? '' );
        $pass       = $opts['smtp_pass']             ?? '';

        if ( ! $host ) {
            return; // Nothing configured yet — let it fall through to default
        }

        $phpmailer->isSMTP();
        $phpmailer->Host       = $host;
        $phpmailer->Port       = $port ?: 587;
        $phpmailer->SMTPAuth   = ! empty( $user );
        $phpmailer->Username   = $user;
        $phpmailer->Password   = $pass;

        if ( '' === $encryption ) {
            $phpmailer->SMTPSecure  = '';
            $phpmailer->SMTPAutoTLS = false;
        } else {
            $phpmailer->SMTPSecure = $encryption; // 'tls' or 'ssl'
        }

        $from_email = $user ?: ( $opts['notification_email'] ?? get_option( 'admin_email' ) );
        $from_name  = $opts['developer_name'] ?? get_bloginfo( 'name' );
        $phpmailer->setFrom( $from_email, $from_name, false );
    }

    // ─── Test-send helper ─────────────────────────────────────────────────────

    public static function send_test( $to ) {
        $opts   = get_option( 'fixseal_settings', [] );
        $method = $opts['mail_method'] ?? 'wp_mail';

        $subject = '[FixSeal] Test email — delivery confirmed';
        $html    = '<div style="font-family:system-ui,sans-serif;max-width:520px;margin:40px auto;padding:28px;border:1px solid #e5e7eb;border-radius:10px">'
                 . '<div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">'
                 . '<span style="font-size:22px;line-height:1;margin-right:8px">🦭</span>'
                 . '<strong style="font-size:16px">FixSeal Email Test</strong></div>'
                 . '<p style="color:#374151;font-size:14px;line-height:1.6;margin:0 0 12px">'
                 . 'Your email settings are working correctly. Fix request notifications will be delivered to this address.</p>'
                 . '<table style="font-size:12px;color:#6b7280;border-collapse:collapse;width:100%;margin-top:8px">'
                 . '<tr><td style="padding:4px 0;width:120px;font-weight:600">Method</td><td>' . esc_html( strtoupper( $method ) ) . '</td></tr>'
                 . '<tr><td style="padding:4px 0;font-weight:600">Site</td><td>' . esc_html( get_bloginfo( 'name' ) ) . ' — ' . esc_html( get_site_url() ) . '</td></tr>'
                 . '<tr><td style="padding:4px 0;font-weight:600">Time</td><td>' . esc_html( current_time( 'Y-m-d H:i:s' ) ) . '</td></tr>'
                 . '</table>'
                 . '<hr style="border:none;border-top:1px solid #e5e7eb;margin:20px 0">'
                 . '<p style="color:#9ca3af;font-size:11px;margin:0">Sent via FixSeal plugin from <a href="' . esc_url( get_site_url() ) . '" style="color:#9ca3af">' . esc_html( get_site_url() ) . '</a></p>'
                 . '</div>';

        return self::send( $to, $subject, $html );
    }

    // ─── Delivery log ─────────────────────────────────────────────────────────

    private static function log( $method, $to, $subject, $ok, $error = '' ) {
        $log   = get_option( self::LOG_OPTION, [] );
        $log[] = [
            'time'    => current_time( 'c' ),
            'method'  => $method,
            'to'      => $to,
            'subject' => mb_substr( $subject, 0, 80 ),
            'ok'      => $ok,
            'error'   => $error,
        ];

        // Keep only the most recent entries
        if ( count( $log ) > self::LOG_MAX ) {
            $log = array_slice( $log, -self::LOG_MAX );
        }

        update_option( self::LOG_OPTION, $log, false );
    }

    public static function get_log() {
        return array_reverse( get_option( self::LOG_OPTION, [] ) );
    }

    public static function clear_log() {
        delete_option( self::LOG_OPTION );
    }
}
