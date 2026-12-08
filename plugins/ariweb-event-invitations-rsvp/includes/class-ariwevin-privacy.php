<?php

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- This plugin owns and manages its custom RSVP tables.

class ARIWEVIN_Privacy
{
    public function hooks()
    {
        add_action('admin_init', [$this, 'register_privacy_content']);
        add_filter('wp_privacy_personal_data_exporters', [$this, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'register_eraser']);
    }

    public function register_privacy_content()
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content  = '<p>' . esc_html__('ARIWEB Event Invitations & RSVP almacena información relacionada con confirmaciones de asistencia a eventos, como nombre, teléfono, estado de asistencia, número de asistentes, personas asignadas/checklist de asistencia, dirección IP, navegador, fecha de respuesta y, opcionalmente, invitados con correo electrónico.', 'ariweb-event-invitations-rsvp') . '</p>';
        $content .= '<p>' . esc_html__('Si se configura Google reCAPTCHA v3, el formulario envía datos técnicos a Google para validar intentos automatizados. Revisa también la política de privacidad y términos de Google.', 'ariweb-event-invitations-rsvp') . '</p>';
        $content .= '<p>' . esc_html__('El plugin también puede almacenar PDFs de invitaciones y registros internos de administración del evento.', 'ariweb-event-invitations-rsvp') . '</p>';

        wp_add_privacy_policy_content(__('ARIWEB Event Invitations & RSVP', 'ariweb-event-invitations-rsvp'), wp_kses_post($content));
    }

    public function register_exporter($exporters)
    {
        $exporters['ariweb-event-invitations-rsvp-guests'] = [
            'exporter_friendly_name' => __('ARIWEB Event Invitations & RSVP - Invitados', 'ariweb-event-invitations-rsvp'),
            'callback'               => [$this, 'export_guest_data'],
        ];

        return $exporters;
    }

    public function register_eraser($erasers)
    {
        $erasers['ariweb-event-invitations-rsvp-guests'] = [
            'eraser_friendly_name' => __('ARIWEB Event Invitations & RSVP - Invitados', 'ariweb-event-invitations-rsvp'),
            'callback'             => [$this, 'erase_guest_data'],
        ];

        return $erasers;
    }

    public function export_guest_data($email_address, $page = 1)
    {
        global $wpdb;

        $page = max(1, (int) $page);
        $limit = 200;
        $offset = ($page - 1) * $limit;
        $items = [];

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT g.*, e.name AS event_name FROM %i g LEFT JOIN %i e ON e.id = g.event_id WHERE g.email = %s ORDER BY g.id ASC LIMIT %d OFFSET %d',
            ARIWEVIN_DB::guests_table(),
            ARIWEVIN_DB::events_table(),
            sanitize_email($email_address),
            $limit,
            $offset
        ), ARRAY_A);

        foreach ($rows as $row) {
            $items[] = [
                'group_id'    => 'ariweb-event-invitations-rsvp',
                'group_label' => __('ARIWEB Event Invitations & RSVP', 'ariweb-event-invitations-rsvp'),
                'item_id'     => 'guest-' . (int) $row['id'],
                'data'        => [
                    ['name' => __('Evento', 'ariweb-event-invitations-rsvp'), 'value' => $row['event_name'] ?? ''],
                    ['name' => __('Nombre', 'ariweb-event-invitations-rsvp'), 'value' => $row['name'] ?? ''],
                    ['name' => __('Correo', 'ariweb-event-invitations-rsvp'), 'value' => $row['email'] ?? ''],
                    ['name' => __('Teléfono', 'ariweb-event-invitations-rsvp'), 'value' => $row['phone'] ?? ''],
                    ['name' => __('Estado de envío', 'ariweb-event-invitations-rsvp'), 'value' => ! empty($row['invitation_sent']) ? __('Enviada', 'ariweb-event-invitations-rsvp') : __('Pendiente', 'ariweb-event-invitations-rsvp')],
                    ['name' => __('Estado de respuesta', 'ariweb-event-invitations-rsvp'), 'value' => $row['response_status'] ?? ''],
                    ['name' => __('Notas', 'ariweb-event-invitations-rsvp'), 'value' => $row['notes'] ?? ''],
                    ['name' => __('Creado', 'ariweb-event-invitations-rsvp'), 'value' => $row['created_at'] ?? ''],
                ],
            ];
        }

        return [
            'data' => $items,
            'done' => count($rows) < $limit,
        ];
    }

    public function erase_guest_data($email_address, $page = 1)
    {
        global $wpdb;

        $updated = 0;
        $guest_rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, invite_id FROM %i WHERE email = %s LIMIT 200',
            ARIWEVIN_DB::guests_table(),
            sanitize_email($email_address)
        ), ARRAY_A);

        $guest_ids = [];
        $invite_ids = [];
        foreach ($guest_rows as $row) {
            $guest_ids[] = (int) $row['id'];
            if (! empty($row['invite_id'])) {
                $invite_ids[] = (int) $row['invite_id'];
            }
        }
        $guest_ids = array_values(array_unique(array_filter($guest_ids)));
        $invite_ids = array_values(array_unique(array_filter($invite_ids)));

        foreach ($guest_rows as $row) {
            $result = $wpdb->update(ARIWEVIN_DB::guests_table(), [
                'name'       => __('Dato borrado', 'ariweb-event-invitations-rsvp'),
                'email'      => null,
                'phone'      => null,
                'notes'      => null,
                'updated_at' => ARIWEVIN_Utils::now_mysql(),
            ], ['id' => (int) $row['id']]);

            if (false !== $result) {
                $updated++;
            }
        }

        if ($guest_ids || $invite_ids) {
            $guest_ids_csv = implode(',', array_map('absint', $guest_ids));
            $invite_ids_csv = implode(',', array_map('absint', $invite_ids));
            $result = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE %i
                     SET name = %s, phone = NULL, phone_hash = NULL, ip_address = NULL, user_agent = NULL, attendee_details = NULL, updated_at = %s
                     WHERE (%s <> '' AND FIND_IN_SET(CAST(guest_id AS CHAR), %s) > 0)
                        OR (%s <> '' AND FIND_IN_SET(CAST(invite_id AS CHAR), %s) > 0)",
                    ARIWEVIN_DB::responses_table(),
                    __('Dato borrado', 'ariweb-event-invitations-rsvp'),
                    ARIWEVIN_Utils::now_mysql(),
                    $guest_ids_csv,
                    $guest_ids_csv,
                    $invite_ids_csv,
                    $invite_ids_csv
                )
            );
            if (false !== $result) {
                $updated += (int) $result;
            }
        }

        return [
            'items_removed'  => $updated > 0,
            'items_retained' => false,
            'messages'       => [],
            'done'           => true,
        ];
    }
}
