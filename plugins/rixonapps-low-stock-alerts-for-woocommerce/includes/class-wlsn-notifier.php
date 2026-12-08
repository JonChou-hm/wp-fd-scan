<?php
defined( 'ABSPATH' ) || exit;

class WLSN_Notifier {

    /**
     * Last mail-dispatch error available to authenticated admin AJAX requests.
     *
     * @var string
     */
    private static $last_error = '';

    /**
     * Send an immediate alert for a single stock change event.
     *
     * @param array<int, array<string, mixed>> $items Low-stock items.
     * @return bool
     */
    public static function send_instant_alert( array $items ) {
        if ( empty( $items ) ) {
            return false;
        }

        $sent = self::send_email( $items, 'instant' );
        self::send_slack( $items );

        return $sent;
    }

    /**
     * Send the daily digest.
     *
     * @param array<int, array<string, mixed>> $items Low-stock items.
     * @return bool
     */
    public static function send_digest( array $items ) {
        if ( empty( $items ) ) {
            return false;
        }

        $sent = self::send_email( $items, 'digest' );
        self::send_slack( $items );

        return $sent;
    }

    /**
     * Send a clear test email using the live recipient and delivery settings.
     *
     * @return bool
     */
    public static function send_test_email() {
        $fake = [
            [
                'id'        => 0,
                'name'      => __( 'Test Product (Blue / Large)', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                'sku'       => 'TEST-001',
                'stock'     => 2,
                'threshold' => 5,
                'level'     => 'critical',
                'edit_url'  => admin_url(),
            ],
            [
                'id'        => 0,
                'name'      => __( 'Another Test Product', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                'sku'       => 'TEST-002',
                'stock'     => 0,
                'threshold' => 5,
                'level'     => 'out',
                'edit_url'  => admin_url(),
            ],
        ];

        return self::send_email( $fake, 'digest' );
    }

    /**
     * Return the last mail-dispatch error.
     *
     * @return string
     */
    public static function get_last_error() {
        return self::$last_error;
    }

    /* ------------------------------------------------------------------ */
    /*  Email                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Send one alert email to each valid configured recipient.
     *
     * @param array<int, array<string, mixed>> $items Low-stock items.
     * @param string                            $type  Alert type.
     * @return bool
     */
    private static function send_email( array $items, $type ) {
        self::$last_error = '';

        $recipients = WLSN_Settings::get_recipients();
        if ( empty( $recipients ) ) {
            self::$last_error = __( 'No valid alert recipients are configured.', 'rixonapps-low-stock-alerts-for-woocommerce' );
            return false;
        }

        if ( WLSN_Email::is_custom_smtp_selected() && ! WLSN_Email::is_custom_smtp_ready() ) {
            self::$last_error = __( 'Custom SMTP is selected, but the SMTP host or port is missing. Complete Email Settings or switch to Website Mail.', 'rixonapps-low-stock-alerts-for-woocommerce' );
            return false;
        }

        $count   = count( $items );
        $subject = WLSN_Settings::get( 'email_subject', '[{site}] Low Stock Alert — {count} product(s) need attention' );
        $subject = str_replace(
            [ '{site}', '{count}' ],
            [ get_bloginfo( 'name' ), $count ],
            $subject
        );

        $body    = self::build_email_html( $items, $type );
        $headers = WLSN_Email::get_mail_headers();
        $sent    = true;

        // Send separately so recipient addresses are never exposed in To, Cc, or Bcc headers.
        foreach ( $recipients as $to ) {
            if ( ! self::dispatch_wp_mail( $to, $subject, $body, $headers ) ) {
                $sent = false;
            }
        }

        if ( ! $sent && '' === self::$last_error ) {
            self::$last_error = __( 'WordPress could not hand the email to the configured mail transport.', 'rixonapps-low-stock-alerts-for-woocommerce' );
        }

        return $sent;
    }

    /**
     * Send a notifier email while temporarily applying custom SMTP when chosen.
     *
     * @param string   $to      Recipient email.
     * @param string   $subject Subject line.
     * @param string   $body    HTML body.
     * @param string[] $headers Email headers.
     * @return bool
     */
    private static function dispatch_wp_mail( $to, $subject, $body, array $headers ) {
        $use_custom_smtp = WLSN_Email::is_custom_smtp_selected();

        if ( $use_custom_smtp ) {
            add_action( 'phpmailer_init', [ 'WLSN_Email', 'configure_phpmailer' ], 999 );
        }

        add_action( 'wp_mail_failed', [ __CLASS__, 'capture_mail_error' ] );
        $sent = wp_mail( $to, $subject, $body, $headers );
        remove_action( 'wp_mail_failed', [ __CLASS__, 'capture_mail_error' ] );

        if ( $use_custom_smtp ) {
            remove_action( 'phpmailer_init', [ 'WLSN_Email', 'configure_phpmailer' ], 999 );
        }

        return (bool) $sent;
    }

    /**
     * Capture WordPress/PHPMailer errors returned by wp_mail().
     *
     * @param WP_Error $wp_error Error object.
     * @return void
     */
    public static function capture_mail_error( $wp_error ) {
        if ( is_wp_error( $wp_error ) ) {
            self::$last_error = $wp_error->get_error_message();
        }
    }

    /**
     * Build the alert email HTML.
     *
     * @param array<int, array<string, mixed>> $items Low-stock items.
     * @param string                            $type  Alert type.
     * @return string
     */
    private static function build_email_html( array $items, $type ) {
        $site_name = esc_html( get_bloginfo( 'name' ) );
        $site_url  = esc_url( home_url() );
        $count     = count( $items );
        $title = 'digest' === $type
            ? sprintf(
                // translators: %d: Number of products that need attention.
                _n( 'Daily Digest: %d product needs attention', 'Daily Digest: %d products need attention', $count, 'rixonapps-low-stock-alerts-for-woocommerce' ),
                $count
            )
            : sprintf(
                // translators: %d: Number of products that need attention.
                _n( 'Stock Alert: %d product needs attention', 'Stock Alert: %d products need attention', $count, 'rixonapps-low-stock-alerts-for-woocommerce' ),
                $count
            );

        $level_labels = [
            'out'      => [ 'label' => '🔴 OUT OF STOCK', 'color' => '#dc3545' ],
            'critical' => [ 'label' => '🟠 CRITICAL',     'color' => '#fd7e14' ],
            'warning'  => [ 'label' => '🟡 LOW STOCK',    'color' => '#ffc107' ],
        ];

        $rows = '';
        foreach ( $items as $item ) {
            $level = isset( $item['level'] ) ? $item['level'] : 'warning';
            $lvl   = isset( $level_labels[ $level ] ) ? $level_labels[ $level ] : $level_labels['warning'];
            $rows .= '<tr style="border-bottom:1px solid #f0f0f0;">'
                . '<td style="padding:10px 8px;font-size:13px;">'
                .   '<a href="' . esc_url( $item['edit_url'] ) . '" style="color:#7f54b3;text-decoration:none;font-weight:600;">'
                .     esc_html( $item['name'] )
                .   '</a><br>'
                .   '<span style="color:#888;font-size:12px;">SKU: ' . esc_html( $item['sku'] ) . '</span>'
                . '</td>'
                . '<td style="padding:10px 8px;text-align:center;font-size:13px;font-weight:700;color:' . esc_attr( $lvl['color'] ) . ';">'
                .   esc_html( $item['stock'] )
                . '</td>'
                . '<td style="padding:10px 8px;text-align:center;font-size:12px;">'
                .   esc_html( $item['threshold'] )
                . '</td>'
                . '<td style="padding:10px 8px;text-align:center;">'
                .   '<span style="background:' . esc_attr( $lvl['color'] ) . ';color:#fff;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">'
                .     esc_html( $lvl['label'] )
                .   '</span>'
                . '</td>'
                . '<td style="padding:10px 8px;text-align:center;">'
                .   '<a href="' . esc_url( $item['edit_url'] ) . '" style="background:#7f54b3;color:#fff;padding:5px 12px;border-radius:4px;text-decoration:none;font-size:12px;">' . esc_html__( 'Edit', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</a>'
                . '</td>'
                . '</tr>';
        }

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;background:#f7f7f7;margin:0;padding:20px;">'
            . '<div style="max-width:680px;margin:0 auto;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);">'
            .   '<div style="background:#7f54b3;padding:24px 30px;">'
            .     '<h1 style="color:#fff;margin:0;font-size:20px;">' . esc_html( $title ) . '</h1>'
            .     '<p style="color:rgba(255,255,255,.8);margin:6px 0 0;font-size:13px;">' . $site_name . ' &mdash; <a href="' . $site_url . '" style="color:rgba(255,255,255,.9);">' . $site_url . '</a></p>'
            .   '</div>'
            .   '<div style="padding:24px 30px;">'
            .     '<table style="width:100%;border-collapse:collapse;">'
            .       '<thead><tr style="background:#f7f7f7;">'
            .         '<th style="padding:8px;text-align:left;font-size:12px;color:#555;font-weight:600;text-transform:uppercase;">' . esc_html__( 'Product', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</th>'
            .         '<th style="padding:8px;text-align:center;font-size:12px;color:#555;font-weight:600;text-transform:uppercase;">' . esc_html__( 'Stock', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</th>'
            .         '<th style="padding:8px;text-align:center;font-size:12px;color:#555;font-weight:600;text-transform:uppercase;">' . esc_html__( 'Threshold', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</th>'
            .         '<th style="padding:8px;text-align:center;font-size:12px;color:#555;font-weight:600;text-transform:uppercase;">' . esc_html__( 'Status', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</th>'
            .         '<th style="padding:8px;text-align:center;font-size:12px;color:#555;font-weight:600;text-transform:uppercase;">' . esc_html__( 'Action', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</th>'
            .       '</tr></thead>'
            .       '<tbody>' . $rows . '</tbody>'
            .     '</table>'
            .   '</div>'
            .   '<div style="padding:16px 30px;background:#f7f7f7;font-size:12px;color:#888;text-align:center;">'
            .     esc_html__( 'Sent by', 'rixonapps-low-stock-alerts-for-woocommerce' ) . ' <strong>RixonApps Low Stock Alerts for WooCommerce</strong> &mdash; '
            .     '<a href="' . esc_url( admin_url( 'admin.php?page=wlsn-settings' ) ) . '" style="color:#7f54b3;">' . esc_html__( 'Manage Settings', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</a>'
            .   '</div>'
            . '</div>'
            . '</body></html>';
    }

    /* ------------------------------------------------------------------ */
    /*  Slack                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Send the corresponding Slack/webhook notice where configured.
     *
     * @param array<int, array<string, mixed>> $items Low-stock items.
     * @return void
     */
    private static function send_slack( array $items ) {
        $webhook = WLSN_Settings::get( 'slack_webhook_url', '' );
        if ( empty( $webhook ) ) {
            return;
        }

        $site  = get_bloginfo( 'name' );
        $count = count( $items );
        $text  = "*[{$site}] Low Stock Alert — {$count} product(s) need attention*\n";

        $emoji = [ 'out' => ':red_circle:', 'critical' => ':large_orange_circle:', 'warning' => ':yellow_circle:' ];
        foreach ( $items as $item ) {
            $level = isset( $item['level'] ) ? $item['level'] : 'warning';
            $e     = isset( $emoji[ $level ] ) ? $emoji[ $level ] : ':yellow_circle:';
            $text .= $e . ' *' . $item['name'] . '* — Stock: `' . $item['stock'] . '` (threshold: ' . $item['threshold'] . ') <' . $item['edit_url'] . '|Edit>' . "\n";
        }

        wp_remote_post(
            $webhook,
            [
                'headers'     => [ 'Content-Type' => 'application/json' ],
                'body'        => wp_json_encode( [ 'text' => $text ] ),
                'timeout'     => 10,
                'data_format' => 'body',
            ]
        );
    }
}
