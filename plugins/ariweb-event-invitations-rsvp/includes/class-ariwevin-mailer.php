<?php

if (! defined('ABSPATH')) {
    exit;
}

class ARIWEVIN_Mailer
{
    public static function send_admin_notification($response, $event, $invite = null, $mode = 'created')
    {
        $emails = ARIWEVIN_Utils::clean_emails($event['notification_emails'] ?? '');
        if (empty($emails)) {
            return true;
        }

        $settings = ARIWEVIN_Utils::get_settings();
        if ('updated' === $mode) {
            /* translators: %s: event name. */
            $subject = sprintf(__('Confirmación actualizada para %s', 'ariweb-event-invitations-rsvp'), $event['name'] ?? '');
        } else {
            /* translators: %s: event name. */
            $subject = sprintf(__('Nueva confirmación para %s', 'ariweb-event-invitations-rsvp'), $event['name'] ?? '');
        }

        $body = self::build_admin_email($response, $event, $invite, $mode);

        return self::send($emails, $subject, $body, $settings);
    }

    protected static function build_admin_email($response, $event, $invite, $mode)
    {
        $attendance_label = 'yes' === ($response['attendance_status'] ?? '')
            ? __('Sí asistirá', 'ariweb-event-invitations-rsvp')
            : __('No asistirá', 'ariweb-event-invitations-rsvp');

        $rows = [
            __('Tipo de movimiento', 'ariweb-event-invitations-rsvp') => 'updated' === $mode ? __('Actualización', 'ariweb-event-invitations-rsvp') : __('Nueva confirmación', 'ariweb-event-invitations-rsvp'),
            __('Evento', 'ariweb-event-invitations-rsvp')             => esc_html($event['name'] ?? ''),
            __('Nombre', 'ariweb-event-invitations-rsvp')             => esc_html($response['name'] ?? ''),
            __('Asistencia', 'ariweb-event-invitations-rsvp')         => esc_html($attendance_label),
            __('Número de asistentes', 'ariweb-event-invitations-rsvp') => esc_html((string) ($response['guest_count'] ?? '')),
            __('Teléfono', 'ariweb-event-invitations-rsvp')           => esc_html($response['phone'] ?? '—'),
            __('Mensaje', 'ariweb-event-invitations-rsvp')             => nl2br(esc_html($response['guest_message'] ?? '—')),
            __('Código de invitación', 'ariweb-event-invitations-rsvp') => esc_html($response['invite_code'] ?? '—'),
            __('Tipo de invitación', 'ariweb-event-invitations-rsvp') => esc_html($invite ? (ARIWEVIN_Utils::distribution_modes()[ARIWEVIN_Utils::sanitize_distribution_mode($invite['distribution_mode'] ?? 'individual')] ?? '—') : '—'),
            __('Fecha', 'ariweb-event-invitations-rsvp')              => esc_html(wp_date('Y-m-d H:i:s')),
        ];

        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.6;color:#1f2937">';
        $html .= '<h2 style="margin:0 0 16px;color:#111827">' . esc_html__('Confirmación recibida', 'ariweb-event-invitations-rsvp') . '</h2>';
        $html .= '<table style="border-collapse:collapse;width:100%;max-width:680px;background:#fff;border:1px solid #e5e7eb">';

        foreach ($rows as $label => $value) {
            $html .= '<tr>';
            $html .= '<th style="text-align:left;padding:10px 12px;border-bottom:1px solid #e5e7eb;background:#f9fafb;width:220px">' . esc_html($label) . '</th>';
            $html .= '<td style="padding:10px 12px;border-bottom:1px solid #e5e7eb">' . $value . '</td>';
            $html .= '</tr>';
        }

        if (! empty($response['attendee_details']) && is_array($response['attendee_details'])) {
            $items = [];
            foreach ($response['attendee_details'] as $item) {
                $name = trim((string) ($item['name'] ?? ''));
                if ('' === $name) {
                    $name = __('Acompañante sin nombre', 'ariweb-event-invitations-rsvp');
                }
                $items[] = (! empty($item['attending']) ? '✓ ' : '✕ ') . $name;
            }
            if (! empty($items)) {
                $html .= '<tr><th style="text-align:left;padding:10px 12px;border-bottom:1px solid #e5e7eb;background:#f9fafb;width:220px">' . esc_html__('Personas', 'ariweb-event-invitations-rsvp') . '</th><td style="padding:10px 12px;border-bottom:1px solid #e5e7eb">' . nl2br(esc_html(implode("\n", $items))) . '</td></tr>';
            }
        }

        if ($invite) {
            $html .= '<tr><th style="text-align:left;padding:10px 12px;border-bottom:1px solid #e5e7eb;background:#f9fafb;width:220px">' . esc_html__('Ver invitación', 'ariweb-event-invitations-rsvp') . '</th><td style="padding:10px 12px;border-bottom:1px solid #e5e7eb"><a href="' . esc_url(ARIWEVIN_Utils::get_confirm_url($event, $invite)) . '">' . esc_html__('Abrir enlace', 'ariweb-event-invitations-rsvp') . '</a></td></tr>';
        }

        $html .= '</table>';
        $html .= '</div>';

        return $html;
    }

    protected static function send($to, $subject, $body, $settings)
    {
        $from_name  = sanitize_text_field($settings['email_from_name'] ?? get_bloginfo('name'));
        $from_email = sanitize_email($settings['email_from_address'] ?? get_option('admin_email'));

        $content_type_cb = static function () {
            return 'text/html';
        };
        $from_cb = static function () use ($from_email) {
            return $from_email;
        };
        $from_name_cb = static function () use ($from_name) {
            return $from_name;
        };

        add_filter('wp_mail_content_type', $content_type_cb);
        add_filter('wp_mail_from', $from_cb);
        add_filter('wp_mail_from_name', $from_name_cb);

        $result = wp_mail($to, $subject, $body);

        remove_filter('wp_mail_content_type', $content_type_cb);
        remove_filter('wp_mail_from', $from_cb);
        remove_filter('wp_mail_from_name', $from_name_cb);

        return $result;
    }
}
