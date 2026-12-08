<?php

namespace DaftPlug\Rankify\Features\Notifications;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Builds and sends Crownify's mail.
 *
 * Email clients are twenty years behind browsers, so the markup here is tables
 * and inline styles rather than anything the admin CSS would recognise. It is
 * deliberately plain: a readable heading, a few rows of numbers and one link
 * back into the site. Nothing here needs to be beautiful, and a layout that
 * survives Outlook is worth more than one that does not.
 */
class Mailer
{
  /**
   * Who gets the mail.
   *
   * Falls back to the site admin rather than silently sending nowhere when the
   * field is empty, which is the state every site starts in.
   */
  public static function recipient()
  {
    $configured = trim((string) Utils::getSetting('emailNotificationsRecipient'));

    if ('' !== $configured && is_email($configured)) {
      return $configured;
    }

    return get_option('admin_email');
  }

  /**
   * @param string $subject  Plain text, already translated.
   * @param string $heading  Shown at the top of the body.
   * @param string $intro    One sentence under the heading.
   * @param array  $rows     [['label' => string, 'value' => string, 'tone' => 'good'|'warn'|'bad'|''], …]
   * @param array  $action   ['label' => string, 'url' => string] or []
   * @param string $footnote Optional small print under the button.
   */
  public static function send($subject, $heading, $intro, array $rows = [], array $action = [], $footnote = '')
  {
    $to = self::recipient();

    if (!is_email($to)) {
      return false;
    }

    $headers = ['Content-Type: text/html; charset=UTF-8'];

    return wp_mail($to, $subject, self::body($heading, $intro, $rows, $action, $footnote), $headers);
  }

  protected static function body($heading, $intro, array $rows, array $action, $footnote)
  {
    $siteName = get_bloginfo('name');
    $siteUrl = home_url('/');

    $html = '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f6f7f7;">';
    $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f7f7;padding:24px 12px;">';
    $html .= '<tr><td align="center">';
    $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">';

    $html .= '<tr><td style="padding:24px 24px 8px;">';
    $html .= '<div style="font-size:12px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#6b7280;">Crownify</div>';
    $html .= '<h1 style="margin:6px 0 0;font-size:20px;line-height:1.3;color:#111827;">' . esc_html($heading) . '</h1>';

    if ('' !== $intro) {
      $html .= '<p style="margin:8px 0 0;font-size:14px;line-height:1.6;color:#4b5563;">' . wp_kses($intro, ['strong' => [], 'em' => []]) . '</p>';
    }

    $html .= '</td></tr>';

    if (!empty($rows)) {
      $html .= '<tr><td style="padding:16px 24px 0;">';
      $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">';

      foreach ($rows as $row) {
        $tone = isset($row['tone']) ? $row['tone'] : '';
        $color = 'bad' === $tone ? '#b91c1c' : ('warn' === $tone ? '#b45309' : ('good' === $tone ? '#047857' : '#111827'));

        $html .= '<tr>';
        $html .= '<td style="padding:10px 0;border-top:1px solid #f3f4f6;font-size:14px;color:#4b5563;">' . esc_html($row['label']) . '</td>';
        $html .= '<td align="right" style="padding:10px 0;border-top:1px solid #f3f4f6;font-size:14px;font-weight:600;color:' . esc_attr($color) . ';">' . esc_html($row['value']) . '</td>';
        $html .= '</tr>';
      }

      $html .= '</table></td></tr>';
    }

    if (!empty($action['url']) && !empty($action['label'])) {
      $html .= '<tr><td style="padding:20px 24px 4px;">';
      $html .= '<a href="' . esc_url($action['url']) . '" style="display:inline-block;background:#2563eb;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 18px;border-radius:8px;">' . esc_html($action['label']) . '</a>';
      $html .= '</td></tr>';
    }

    if ('' !== $footnote) {
      $html .= '<tr><td style="padding:12px 24px 0;font-size:12px;line-height:1.6;color:#6b7280;">' . wp_kses($footnote, ['strong' => [], 'em' => []]) . '</td></tr>';
    }

    $html .= '<tr><td style="padding:20px 24px 24px;font-size:12px;line-height:1.6;color:#9ca3af;border-top:1px solid #f3f4f6;">';
    $html .= sprintf(
      /* translators: 1: site name, 2: link to the notification settings screen. */
      esc_html__('Sent by Crownify for %1$s. Change what gets sent, or stop these emails, in %2$s.', 'crownify'),
      '<a href="' . esc_url($siteUrl) . '" style="color:#6b7280;">' . esc_html($siteName) . '</a>',
      '<a href="' . esc_url(admin_url('admin.php?page=rankify-settings#/notifications/')) . '" style="color:#6b7280;">' . esc_html__('Crownify → Settings → Notifications', 'crownify') . '</a>',
    );
    $html .= '</td></tr>';

    $html .= '</table></td></tr></table></body></html>';

    return $html;
  }
}
