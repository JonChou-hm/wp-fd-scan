<?php
/**
 * Norvis Backup — Scheduler & Email Notifications.
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Norvis_Scheduler {

    public static function init() {
        add_action( 'norvis_scheduled_backup',  array( __CLASS__, 'run' ) );
        add_filter( 'cron_schedules',           array( __CLASS__, 'intervals' ) );
        add_action( 'wp_ajax_norvis_test_email', array( __CLASS__, 'ajax_test_email' ) );
    }

    // ── WP-Cron intervals ────────────────────────────────────────────────────

    public static function intervals( $schedules ) {
        $schedules['norvis_6h']      = array( 'interval' => 6  * HOUR_IN_SECONDS, 'display' => 'Every 6 hours' );
        $schedules['norvis_12h']     = array( 'interval' => 12 * HOUR_IN_SECONDS, 'display' => 'Every 12 hours' );
        $schedules['norvis_weekly']  = array( 'interval' => 7  * DAY_IN_SECONDS,  'display' => 'Weekly' );
        $schedules['norvis_monthly'] = array( 'interval' => 30 * DAY_IN_SECONDS,  'display' => 'Monthly' );
        return $schedules;
    }

    // ── Schedule management ───────────────────────────────────────────────────

    public static function schedule() {
        self::unschedule();
        if ( ! get_option( 'norvis_sched_enabled' ) ) return;

        $type = get_option( 'norvis_sched_type', 'daily' );
        $time = get_option( 'norvis_sched_time', '03:00' );
        $next = self::next_run( $type, $time );

        wp_schedule_event( $next, self::recurrence( $type ), 'norvis_scheduled_backup' );
        Norvis_Log::info( 'Cron scheduled: ' . self::recurrence( $type ) . ' next=' . gmdate( 'Y-m-d H:i:s', $next ) );
    }

    public static function unschedule() {
        $ts = wp_next_scheduled( 'norvis_scheduled_backup' );
        if ( $ts ) wp_unschedule_event( $ts, 'norvis_scheduled_backup' );
        wp_clear_scheduled_hook( 'norvis_scheduled_backup' );
    }

    // ── Run scheduled backup ─────────────────────────────────────────────────

    public static function run() {
        Norvis_Log::begin( 'SCHEDULED' );
        $what = get_option( 'norvis_sched_what', 'full' );
        $name = Norvis_Helpers::filename( $what, 'auto' );

        Norvis_Log::info( "Running scheduled backup: type={$what}" );

        $dest   = '';
        $result = null;

        if ( 'database' === $what ) {
            $dest   = NORVIS_BACKUP_DIR . $name . '.sql';
            $result = Norvis_DB::export( $dest );
        } elseif ( 'files' === $what ) {
            $dest   = NORVIS_BACKUP_DIR . $name . '.zip';
            $result = Norvis_Files::export( $dest, 'content' );
        } else {
            $dest   = NORVIS_BACKUP_DIR . $name . '.zip';
            $result = Norvis_Files::export_full( $dest, 'content', 'auto' );
        }

        $ok   = ! is_wp_error( $result );
        $size = ( $ok && file_exists( $dest ) ) ? filesize( $dest ) : 0;

        Norvis_Helpers::log(
            'scheduled',
            $ok ? 'success' : 'error',
            $ok ? basename( $dest ) : $result->get_error_message(),
            $size
        );
        Norvis_Log::end( 'SCHEDULED', $ok, $ok ? Norvis_Helpers::size_format( $size ) : $result->get_error_message() );

        // Fire action so add-ons can process the backup (Google Drive, Dropbox, etc.)
        do_action( 'norvis_backup_complete', $dest, $ok );

        // Send notification email
        // Send notification email
        if ( get_option( 'norvis_email_notify' ) ) {
            self::send_notification( $ok, $dest, $size, $ok ? null : $result->get_error_message() );
        }

        Norvis_Helpers::cleanup_old_backups();
    }

    // ── Email notification ────────────────────────────────────────────────────

    /**
     * Send backup result notification email.
     *
     * @param bool        $success   Whether backup succeeded.
     * @param string      $file      Path to backup file.
     * @param int         $size      File size in bytes.
     * @param string|null $error_msg Error message if failed.
     * @return bool Whether email was sent.
     */
    public static function send_notification( $success, $file, $size, $error_msg = null ) {
        $to = sanitize_email( get_option( 'norvis_notify_email', get_option( 'admin_email' ) ) );

        if ( ! is_email( $to ) ) {
            Norvis_Log::error( "Email notification: invalid recipient address: {$to}" );
            return false;
        }

        $site_name = get_bloginfo( 'name' );
        $site_url  = get_site_url();

        // Subject — no emojis, many mail servers reject them
        $subject = $success
            ? '[Norvis Backup] Backup completed successfully - ' . $site_name
            : '[Norvis Backup] Backup FAILED - ' . $site_name;

        // HTML body
        $body = self::build_email_html( $success, $file, $size, $error_msg, $site_name, $site_url );

        // Proper headers — critical for deliverability
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $site_name . ' <' . get_option( 'admin_email' ) . '>',
            'X-Mailer: Norvis Backup ' . NORVIS_VERSION,
        );

        $sent = wp_mail( $to, $subject, $body, $headers );

        if ( $sent ) {
            Norvis_Log::info( "Email notification sent to: {$to}" );
        } else {
            Norvis_Log::error( "wp_mail() failed. Recipient: {$to} | Check SMTP configuration." );
            // Store failure in options so the admin can see it
            update_option( 'norvis_last_email_error', array(
                'date' => gmdate( 'Y-m-d H:i:s' ),
                'to'   => $to,
                'note' => 'wp_mail() returned false. Your hosting may require SMTP. Install WP Mail SMTP plugin.',
            ), false );
        }

        return $sent;
    }

    /**
     * Build HTML email body.
     */
    private static function build_email_html( $success, $file, $size, $error_msg, $site_name, $site_url ) {
        $status_color = $success ? '#16a34a' : '#dc2626';
        $status_bg    = $success ? '#f0fdf4' : '#fef2f2';
        $status_text  = $success ? 'Backup completed successfully' : 'Backup failed';
        $icon         = $success ? '&#10003;' : '&#10007;';
        $filename     = $file ? basename( $file ) : 'N/A';
        $filesize     = $size ? Norvis_Helpers::size_format( $size ) : 'N/A';
        $date         = gmdate( 'Y-m-d H:i:s' ) . ' UTC';
        $admin_url    = esc_url( admin_url( 'admin.php?page=norvis-backup' ) );

        $detail_rows = '';
        if ( $success ) {
            $detail_rows .= self::email_row( 'File', esc_html( $filename ) );
            $detail_rows .= self::email_row( 'Size', esc_html( $filesize ) );
        } else {
            $detail_rows .= self::email_row( 'Error', '<span style="color:#dc2626">' . esc_html( $error_msg ) . '</span>' );
        }
        $detail_rows .= self::email_row( 'Date', esc_html( $date ) );
        $detail_rows .= self::email_row( 'Site', '<a href="' . esc_url( $site_url ) . '">' . esc_html( $site_url ) . '</a>' );

        return '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:32px 16px">
    <tr><td align="center">
      <table width="560" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.1)">

        <!-- Header -->
        <tr><td style="background:linear-gradient(135deg,#1e1b4b,#0f172a);padding:28px 32px">
          <table width="100%" cellpadding="0" cellspacing="0">
            <tr>
              <td style="color:#fff;font-size:18px;font-weight:700">Norvis Backup</td>
              <td align="right" style="color:#a5b4fc;font-size:13px">' . esc_html( $site_name ) . '</td>
            </tr>
          </table>
        </td></tr>

        <!-- Status banner -->
        <tr><td style="background:' . $status_bg . ';padding:20px 32px;border-bottom:2px solid ' . $status_color . '20">
          <table width="100%" cellpadding="0" cellspacing="0"><tr>
            <td style="width:40px">
              <div style="width:36px;height:36px;border-radius:50%;background:' . $status_color . ';text-align:center;line-height:36px;color:#fff;font-size:18px;font-weight:700">' . $icon . '</div>
            </td>
            <td style="padding-left:14px">
              <div style="font-size:17px;font-weight:700;color:' . $status_color . '">' . $status_text . '</div>
              <div style="font-size:13px;color:#64748b;margin-top:2px">Automatic scheduled backup</div>
            </td>
          </tr></table>
        </td></tr>

        <!-- Details -->
        <tr><td style="padding:24px 32px">
          <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0;border-radius:8px;overflow:hidden">
            ' . $detail_rows . '
          </table>
        </td></tr>

        <!-- CTA -->
        <tr><td style="padding:0 32px 28px" align="center">
          <a href="' . $admin_url . '" style="display:inline-block;background:#6366f1;color:#fff;text-decoration:none;padding:12px 28px;border-radius:7px;font-weight:600;font-size:14px">View Backups Dashboard</a>
        </td></tr>

        <!-- Footer -->
        <tr><td style="background:#f8fafc;padding:16px 32px;border-top:1px solid #e2e8f0;text-align:center">
          <p style="margin:0;font-size:12px;color:#94a3b8">Sent by <strong>Norvis Backup</strong> v' . esc_html( NORVIS_VERSION ) . ' &nbsp;·&nbsp; <a href="' . $admin_url . '" style="color:#6366f1">Manage notifications</a></p>
        </td></tr>

      </table>
    </td></tr>
  </table>
</body>
</html>';
    }

    /**
     * Build a table row for the email details section.
     */
    private static function email_row( $label, $value ) {
        static $norvis_bg = true;
        $bg         = $norvis_bg ? '#f8fafc' : '#fff';
        $norvis_bg  = ! $norvis_bg;
        return '<tr style="background:' . $bg . '">
            <td style="padding:10px 16px;font-size:13px;color:#64748b;font-weight:600;width:100px;border-bottom:1px solid #e2e8f0">' . $label . '</td>
            <td style="padding:10px 16px;font-size:13px;color:#1e293b;border-bottom:1px solid #e2e8f0">' . $value . '</td>
        </tr>';
    }

    // ── AJAX: Test email ─────────────────────────────────────────────────────

    /**
     * Send a test email to verify configuration.
     */
    public static function ajax_test_email() {
        if ( ! check_ajax_referer( 'norvis_nonce', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Access denied.' ), 403 );
        }

        $to = sanitize_email( wp_unslash( $_POST['email'] ?? get_option( 'admin_email' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above

        if ( ! is_email( $to ) ) {
            wp_send_json_error( array( 'message' => 'Invalid email address.' ) );
        }

        // Clear any previous error
        delete_option( 'norvis_last_email_error' );

        $sent = self::send_notification( true, 'norvis-test-backup-' . gmdate( 'Ymd' ) . '.zip', 1024 * 1024 * 5, null );

        if ( $sent ) {
            Norvis_Log::info( "Test email sent successfully to: {$to}" );
            wp_send_json_success( array( 'message' => "Test email sent to {$to}. Check your inbox (and spam folder)." ) );
        } else {
            $last_error = get_option( 'norvis_last_email_error', array() );
            $note       = isset( $last_error['note'] ) ? $last_error['note'] : 'wp_mail() returned false.';
            Norvis_Log::error( "Test email failed to: {$to}" );
            wp_send_json_error( array(
                'message' => "Email failed. {$note}",
                'tip'     => 'Install the free "WP Mail SMTP" plugin to configure proper SMTP delivery.',
            ) );
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public static function next_run_label() {
        $ts = wp_next_scheduled( 'norvis_scheduled_backup' );
        return $ts ? date_i18n( 'd/m/Y H:i', $ts ) : 'Not scheduled';
    }

    private static function next_run( $type, $time ) {
        list( $h, $m ) = explode( ':', $time );
        $now  = current_time( 'timestamp' );
        $next = mktime( (int) $h, (int) $m, 0, (int) gmdate( 'n', $now ), (int) gmdate( 'j', $now ), (int) gmdate( 'Y', $now ) );
        $rec  = self::recurrence( $type );
        $intervals = array(
            'hourly'        => HOUR_IN_SECONDS,
            'norvis_6h'     => 6  * HOUR_IN_SECONDS,
            'norvis_12h'    => 12 * HOUR_IN_SECONDS,
            'daily'         => DAY_IN_SECONDS,
            'norvis_weekly' => 7  * DAY_IN_SECONDS,
            'norvis_monthly'=> 30 * DAY_IN_SECONDS,
        );
        if ( $next <= $now ) {
            $next += isset( $intervals[ $rec ] ) ? $intervals[ $rec ] : DAY_IN_SECONDS;
        }
        return $next;
    }

    private static function recurrence( $type ) {
        $map = array(
            'hourly'    => 'hourly',
            'every_6h'  => 'norvis_6h',
            'every_12h' => 'norvis_12h',
            'daily'     => 'daily',
            'weekly'    => 'norvis_weekly',
            'monthly'   => 'norvis_monthly',
        );
        return isset( $map[ $type ] ) ? $map[ $type ] : 'daily';
    }
}
