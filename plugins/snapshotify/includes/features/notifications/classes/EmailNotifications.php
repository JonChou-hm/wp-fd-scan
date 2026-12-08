<?php

namespace DaftPlug\Snapshotify\Features\Notifications;

use DaftPlug\Snapshotify\Features\Backup\Backuper;
use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Emails the site administrator when a backup or restore finishes or fails.
 *
 * Listens to the lifecycle actions fired by Backup\Builder and Restore\Restorer
 * rather than polling the backups table, so a notification is sent exactly once,
 * at the moment the job settles, whether it ran from the admin screen, the
 * loopback runner, the cron watchdog, or a scheduled run with nobody logged in.
 *
 * Cancelled jobs are deliberately silent: the person who cancelled already knows.
 */
class EmailNotifications
{
  /**
   * Lifecycle action → the per-event setting that gates it. Adding an event
   * means adding a row here, a default in Admin\Settings, and a checkbox in
   * the settings view.
   */
  const EVENTS = [
    'snapshotify_backup_completed' => 'emailNotificationsBackupCompleted',
    'snapshotify_backup_failed' => 'emailNotificationsBackupFailed',
    'snapshotify_restore_completed' => 'emailNotificationsRestoreCompleted',
    'snapshotify_restore_failed' => 'emailNotificationsRestoreFailed',
  ];

  /**
   * Guards against a duplicate email if an event ever fires twice for the same
   * job (overlapping loopback + watchdog tick). Short enough that a genuine
   * second restore of the same backup later on still notifies.
   */
  const DEDUPE_SECONDS = 300;

  public function __construct()
  {
    foreach (array_keys(self::EVENTS) as $event) {
      add_action(
        $event,
        function ($backupId, $context = []) use ($event) {
          $this->handle($event, (int) $backupId, (array) $context);
        },
        10,
        2,
      );
    }
  }

  protected function handle($event, $backupId, array $context)
  {
    if (Utils::getSetting('emailNotifications') !== 'on') {
      return;
    }

    $setting = self::EVENTS[$event] ?? '';
    if (!$setting || Utils::getSetting($setting) !== 'on') {
      return;
    }

    $dedupeKey = 'snapshotify_notified_' . md5($event . '|' . $backupId);
    if (get_transient($dedupeKey)) {
      return;
    }
    set_transient($dedupeKey, 1, self::DEDUPE_SECONDS);

    $this->send($event, $backupId, $context);
  }

  /**
   * Where notifications go: the configured address, falling back to the site
   * admin whenever that field is empty or no longer a valid address.
   */
  protected function recipient()
  {
    $recipient = sanitize_email((string) Utils::getSetting('emailNotificationsRecipient'));

    if (!is_email($recipient)) {
      $recipient = sanitize_email((string) get_option('admin_email'));
    }

    return is_email($recipient) ? $recipient : '';
  }

  protected function send($event, $backupId, array $context)
  {
    $recipient = $this->recipient();
    if ($recipient === '') {
      return;
    }

    $siteName = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $row = $this->getBackupRow($backupId);
    $backupName = $context['name'] ?? ($row->name ?? '');
    $failed = substr($event, -7) === '_failed';
    $isRestore = strpos($event, '_restore_') !== false;
    $backupsUrl = admin_url('admin.php?page=snapshotify-backups');

    if ($event === 'snapshotify_backup_completed') {
      // translators: %s: site name.
      $subject = sprintf(__('✅ Backup completed on %s', 'snapshotify'), $siteName);
      $title = esc_html__('Your backup is ready ✅', 'snapshotify');
      $outro = esc_html__('The archive is stored and ready to restore whenever you need it. Keep at least one recent backup off-site so a server-level failure cannot take your only copy with it.', 'snapshotify');
    } elseif ($event === 'snapshotify_backup_failed') {
      // translators: %s: site name.
      $subject = sprintf(__('⚠️ Backup failed on %s', 'snapshotify'), $siteName);
      $title = esc_html__('Your backup did not finish ⚠️', 'snapshotify');
      $outro = esc_html__('No usable archive was created, so your most recent restore point is still the previous backup. Open Snapshotify to review the job logs and run the backup again.', 'snapshotify');
    } elseif ($event === 'snapshotify_restore_completed') {
      // translators: %s: site name.
      $subject = sprintf(__('✅ Restore completed on %s', 'snapshotify'), $siteName);
      $title = esc_html__('Your site has been restored ✅', 'snapshotify');
      $outro = esc_html__('The site is back online with the contents of this backup. Visit a few pages and log in again if your session was reset during the restore.', 'snapshotify');
    } else {
      // translators: %s: site name.
      $subject = sprintf(__('🚨 Restore failed on %s', 'snapshotify'), $siteName);
      $title = esc_html__('Your restore did not finish 🚨', 'snapshotify');
      $outro = esc_html__('The site may be in a partially restored state and needs a look right away. Open Snapshotify to review the job logs, then retry the restore from the same backup.', 'snapshotify');
    }

    $introText = sprintf(
      // translators: %1$s: site name, %2$s: date and time of the event.
      $isRestore ? __('Snapshotify finished a restore on <strong>%1$s</strong> at <strong>%2$s</strong>.', 'snapshotify') : __('Snapshotify finished a backup job on <strong>%1$s</strong> at <strong>%2$s</strong>.', 'snapshotify'),
      esc_html($siteName),
      esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'))),
    );
    $introText = wp_kses_post($introText);

    $footerText = sprintf(
      // translators: %s: Snapshotify settings URL.
      __('This email was sent by the <strong>Snapshotify</strong> plugin, developed by <a href="https://daftplug.com/">DaftPlug</a>.<br> To stop receiving these emails, disable Email Notifications in your <a href="%s">Snapshotify settings</a>.', 'snapshotify'),
      // Straight to the tab holding the toggle the sentence names, now that
      // Settings is split into General, Storage and Notifications.
      esc_url(admin_url('admin.php?page=snapshotify-settings#notifications')),
    );
    $footerText = wp_kses_post($footerText);

    $body = strtr($this->getTemplate(), [
      '{{logo_url}}' => esc_url(plugins_url('assets/media/icons/logo.png', SNAPSHOTIFY_FILE)),
      '{{logo_alt}}' => esc_attr__('Snapshotify Logo', 'snapshotify'),
      '{{accent_color}}' => $failed ? '#dc2626' : '#059669',
      '{{status_label}}' => $failed ? esc_html__('Failed', 'snapshotify') : esc_html__('Completed', 'snapshotify'),
      '{{title}}' => $title,
      '{{intro_text}}' => $introText,
      '{{details_rows}}' => $this->buildDetailRows($event, $context, $row, $backupName),
      '{{outro_text}}' => $outro,
      '{{button_url}}' => esc_url($backupsUrl),
      '{{button_text}}' => esc_html__('Open Snapshotify', 'snapshotify'),
      '{{footer_text}}' => $footerText,
    ]);

    // From the site/admin rather than the recipient, to keep SPF happy.
    $headers = ['Content-Type: text/html; charset=UTF-8', 'From: ' . $siteName . ' <' . get_option('admin_email') . '>'];

    $recipient = apply_filters('snapshotify_email_notifications_recipient', $recipient, $event, $backupId, $context);
    $subject = apply_filters('snapshotify_email_notifications_subject', $subject, $event, $backupId, $context);
    $body = apply_filters('snapshotify_email_notifications_body', $body, $event, $backupId, $context);
    $headers = apply_filters('snapshotify_email_notifications_headers', $headers, $event, $backupId, $context);

    wp_mail($recipient, $subject, $body, $headers);
  }

  /**
   * The backup row, when it still exists. Failed backups keep their row (with
   * the error), so this is only null for rows removed between the event and
   * the send — the email then falls back to whatever the context carries.
   *
   * @return object|null
   */
  protected function getBackupRow($backupId)
  {
    global $wpdb;
    $table = Backuper::tableName();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the plugin's custom backup row to describe the job in the email.
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, (int) $backupId));

    return $row ?: null;
  }

  /**
   * Build the <tr> rows of the details table. Every value is escaped here
   * because the result is dropped into the template as raw markup.
   */
  protected function buildDetailRows($event, array $context, $row, $backupName)
  {
    $isRestore = strpos($event, '_restore_') !== false;
    $details = [];

    if ($backupName !== '') {
      $details[$isRestore ? __('Restored from', 'snapshotify') : __('Backup', 'snapshotify')] = $backupName;
    }

    if ($row && !$isRestore) {
      $details[__('Type', 'snapshotify')] = Utils::getKindLabel($row->kind ?? Backuper::KIND_MANUAL);
      $details[__('Storage', 'snapshotify')] = Utils::getLocationLabel($context['location'] ?? ($row->location ?? 'local'));

      if ((int) $row->size > 0) {
        $details[__('Size', 'snapshotify')] = size_format((int) $row->size, 2);
      }
    }

    if (isset($context['files_archived']) && (int) $context['files_archived'] > 0) {
      $details[__('Files archived', 'snapshotify')] = number_format_i18n((int) $context['files_archived']);
    }

    if (isset($context['duration'])) {
      $details[__('Duration', 'snapshotify')] = $this->formatDuration((int) $context['duration']);
    }

    if (!empty($context['error'])) {
      $details[__('Error', 'snapshotify')] = $context['error'];
    }

    $rows = '';
    foreach ($details as $label => $value) {
      $rows .=
        '<tr>' .
        '<td style="padding:6px 0;font-size:13px;color:#6b7280;width:40%;vertical-align:top;">' .
        esc_html($label) .
        '</td>' .
        '<td style="padding:6px 0;font-size:13px;color:#111827;font-weight:600;vertical-align:top;">' .
        esc_html((string) $value) .
        '</td>' .
        '</tr>';
    }

    return $rows;
  }

  protected function formatDuration($seconds)
  {
    if ($seconds < 60) {
      // translators: %d: number of seconds.
      return sprintf(_n('%d second', '%d seconds', $seconds, 'snapshotify'), $seconds);
    }

    $minutes = (int) floor($seconds / 60);
    $rest = $seconds % 60;

    if ($rest === 0) {
      // translators: %d: number of minutes.
      return sprintf(_n('%d minute', '%d minutes', $minutes, 'snapshotify'), $minutes);
    }

    return sprintf(
      // translators: %1$s: minutes part (e.g. "2 minutes"), %2$s: seconds part (e.g. "15 seconds").
      __('%1$s %2$s', 'snapshotify'),
      // translators: %d: number of minutes.
      sprintf(_n('%d minute', '%d minutes', $minutes, 'snapshotify'), $minutes),
      // translators: %d: number of seconds.
      sprintf(_n('%d second', '%d seconds', $rest, 'snapshotify'), $rest),
    );
  }

  /**
   * HTML email template with {{placeholder}} tokens (avoids sprintf clashing
   * with the % characters in inline styles).
   *
   * @return string
   */
  protected function getTemplate()
  {
    return '
      <!doctype html>
      <html>
        <head>
        <meta name="viewport" content="width=device-width">
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; background-color: #f9fafb; margin: 0; padding: 0;">
          <table role="presentation" width="100%" bgcolor="#f9fafb">
            <tr>
            <td>&nbsp;</td>
            <td width="700" style="padding:40px 0;">
              <table role="presentation" width="100%">
              <tr>
                <td align="center"><img src="{{logo_url}}" height="60" alt="{{logo_alt}}" style="border:none;max-width:100%;"></td>
              </tr>
              </table>
              <table role="presentation" width="100%" style="margin-top: 15px; background-color: #ffffff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
              <tr>
                <td style="padding:20px;">
                <table role="presentation" width="100%">
                  <tr>
                  <td>
                    <span style="display:inline-block;margin:0 0 10px 0;padding:3px 10px;border-radius:999px;background:{{accent_color}};color:#ffffff;font-family:sans-serif;font-size:11px;font-weight:bold;text-transform:uppercase;letter-spacing:.04em;">{{status_label}}</span>
                    <h3 style="font-family:sans-serif;font-size:17px;font-weight:bold;margin:0 0 10px 0;">{{title}}</h3>
                    <div style="margin:0;font-size: 14px;line-height: 20px;color: #333;">{{intro_text}}</div>
                    <table role="presentation" width="100%" style="margin: 18px 0;background: #f9fafb;border-radius: 8px;">
                      <tr>
                        <td style="padding: 14px 16px;">
                          <table role="presentation" width="100%">{{details_rows}}</table>
                        </td>
                      </tr>
                    </table>
                    <div style="margin:0;font-size: 14px;line-height: 20px;color: #333;">{{outro_text}}</div>
                    <table role="presentation" style="margin: 18px auto 4px;">
                      <tr>
                        <td align="center" bgcolor="#2563eb" style="border-radius: 8px;">
                          <a href="{{button_url}}" target="_blank" style="display:inline-block;padding:10px 22px;font-family:sans-serif;font-size:14px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;">{{button_text}}</a>
                        </td>
                      </tr>
                    </table>
                  </td>
                  </tr>
                </table>
                </td>
              </tr>
              </table>
              <table role="presentation" width="100%" style="margin-top: 25px;text-align:center;width:100%;">
              <tr>
                <td align="center" style="color:#99a1af;font-size:12px;line-height: 16px;">{{footer_text}}</td>
              </tr>
              </table>
            </td>
            <td>&nbsp;</td>
            </tr>
          </table>
        </body>
      </html>
    ';
  }
}
