<?php

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin stores RSVP data in its own custom database tables, so direct database access is required. Dynamic values are sanitized and prepared.
// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Admin requests are centralized in sanitized helpers. Mutating actions are checked with check_admin_referer() and current_user_can() in handle_actions().

class ARIWEVIN_Admin
{
    public function hooks()
    {
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'restrict_event_manager_area'], 1);
        add_action('admin_init', [$this, 'handle_actions']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function admin_menu()
    {
        $top_slug = 'ariwevin-responses';

        add_menu_page(
            __('RSVP Eventos', 'ariweb-event-invitations-rsvp'),
            __('RSVP Eventos', 'ariweb-event-invitations-rsvp'),
            'ariwevin_manage',
            $top_slug,
            [$this, 'render_responses_page'],
            'dashicons-calendar-alt',
            56
        );

        add_submenu_page($top_slug, __('Respuestas', 'ariweb-event-invitations-rsvp'), __('Respuestas', 'ariweb-event-invitations-rsvp'), 'ariwevin_manage', 'ariwevin-responses', [$this, 'render_responses_page']);
        add_submenu_page($top_slug, __('Eventos', 'ariweb-event-invitations-rsvp'), __('Eventos', 'ariweb-event-invitations-rsvp'), 'ariwevin_manage', 'ariwevin-events', [$this, 'render_events_page']);
        add_submenu_page($top_slug, __('Invitaciones', 'ariweb-event-invitations-rsvp'), __('Invitaciones', 'ariweb-event-invitations-rsvp'), 'ariwevin_manage', 'ariwevin-invites', [$this, 'render_invites_page']);
        add_submenu_page($top_slug, __('¿Dudas?', 'ariweb-event-invitations-rsvp'), __('¿Dudas?', 'ariweb-event-invitations-rsvp'), 'ariwevin_manage', 'ariwevin-help', [$this, 'render_help_page']);

        if (current_user_can('manage_options')) {
            add_submenu_page($top_slug, __('Usuarios de boda', 'ariweb-event-invitations-rsvp'), __('Usuarios de boda', 'ariweb-event-invitations-rsvp'), 'manage_options', 'ariwevin-event-users', [$this, 'render_event_users_page']);
            add_submenu_page($top_slug, __('Ajustes', 'ariweb-event-invitations-rsvp'), __('Ajustes', 'ariweb-event-invitations-rsvp'), 'manage_options', 'ariwevin-settings', [$this, 'render_settings_page']);
        }

        // Compatibilidad hacia atrás para URLs antiguas: /wp-admin/admin.php?page=ariwevin-dashboard.
        add_submenu_page(null, __('Resumen', 'ariweb-event-invitations-rsvp'), __('Resumen', 'ariweb-event-invitations-rsvp'), 'ariwevin_manage', 'ariwevin-dashboard', [$this, 'render_responses_page']);
    }

    public function enqueue_assets($hook)
    {
        if (false === strpos((string) $hook, 'ariwevin-')) {
            return;
        }

        wp_enqueue_style('ariwevin-admin', ARIWEVIN_PLUGIN_URL . 'assets/css/admin.css', [], ARIWEVIN_PLUGIN_VERSION);
        wp_enqueue_script('ariwevin-admin', ARIWEVIN_PLUGIN_URL . 'assets/js/admin.js', [], ARIWEVIN_PLUGIN_VERSION, true);
        wp_localize_script('ariwevin-admin', 'ARIWEVIN_ADMIN', [
            'strings' => [
                'copied' => __('Copiado', 'ariweb-event-invitations-rsvp'),
                'copyPrompt' => __('Copia este texto:', 'ariweb-event-invitations-rsvp'),
                'pdfSelected' => __('PDF seleccionado', 'ariweb-event-invitations-rsvp'),
                'pdfNotSelected' => __('Sin PDF seleccionado', 'ariweb-event-invitations-rsvp'),
                'specificPdfSelected' => __('PDF específico seleccionado:', 'ariweb-event-invitations-rsvp'),
                'pdfMarkedForRemoval' => __('PDF marcado para quitar', 'ariweb-event-invitations-rsvp'),
                'eventDefaultPdf' => __('PDF base del evento', 'ariweb-event-invitations-rsvp'),
                'eventWithoutDefaultPdf' => __('Este evento no tiene PDF base', 'ariweb-event-invitations-rsvp'),
                'currentInvitePdf' => __('PDF actual de la invitación', 'ariweb-event-invitations-rsvp'),
                'pdfFileFallback' => __('archivo PDF', 'ariweb-event-invitations-rsvp'),
                'noSpecificPdfSelected' => __('Ningún PDF específico seleccionado', 'ariweb-event-invitations-rsvp'),
            ],
        ]);
    }

    public function restrict_event_manager_area()
    {
        if (! is_admin() || ! current_user_can('ariwevin_manage') || current_user_can('manage_options')) {
            return;
        }

        if (wp_doing_ajax()) {
            return;
        }

        $page = $this->query_key('page');
        if ($page && 0 === strpos($page, 'ariwevin-')) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=ariwevin-events'));
        exit;
    }

    public function handle_actions()
    {
        if (! is_admin() || ! current_user_can('ariwevin_manage')) {
            return;
        }

        $action = '';
        if (isset($_POST['ariwevin_action'])) {
            $action = sanitize_key(wp_unslash($_POST['ariwevin_action']));
        } elseif (isset($_GET['ariwevin_action'])) {
            $action = sanitize_key(wp_unslash($_GET['ariwevin_action']));
        }

        if (! $action) {
            return;
        }

        $required_capability = $this->get_admin_action_capability($action);
        if (! $required_capability) {
            return;
        }

        if (! current_user_can($required_capability)) {
            wp_die(esc_html__('No tienes permisos para realizar esta acción.', 'ariweb-event-invitations-rsvp'));
        }

        check_admin_referer('ariwevin_' . $action);

        switch ($action) {
            case 'save_event':
                $this->save_event();
                break;
            case 'apply_event_pdf_to_invites':
                $this->apply_event_pdf_to_invites();
                break;
            case 'delete_event':
                $this->delete_event();
                break;
            case 'save_invite':
                $this->save_invite();
                break;
            case 'delete_invite':
                $this->delete_invite();
                break;
            case 'delete_invites_bulk':
                $this->delete_invites_bulk();
                break;
            case 'export_invites':
                $this->export_invites();
                break;
            case 'download_invites_example_csv':
                $this->download_invites_example_csv();
                break;
            case 'import_invites':
                $this->import_invites();
                break;
            case 'generate_invites':
                $this->generate_invites();
                break;
            case 'save_guest':
                $this->save_guest();
                break;
            case 'delete_guest':
                $this->delete_guest();
                break;
            case 'toggle_guest_sent':
                $this->toggle_guest_sent();
                break;
            case 'import_guests':
                $this->import_guests();
                break;
            case 'export_guests':
                $this->export_guests();
                break;
            case 'download_guests_example_csv':
                $this->download_guests_example_csv();
                break;
            case 'generate_guest_invites':
                $this->generate_guest_invites();
                break;
            case 'save_settings':
                if (! current_user_can('manage_options')) {
                    wp_die(esc_html__('No tienes permisos para cambiar estos ajustes.', 'ariweb-event-invitations-rsvp'));
                }
                $this->save_settings();
                break;
            case 'export_responses':
                $this->export_responses();
                break;
            case 'delete_response':
                $this->delete_response();
                break;
            case 'save_event_user':
                if (! current_user_can('manage_options')) {
                    wp_die(esc_html__('No tienes permisos para gestionar usuarios de boda.', 'ariweb-event-invitations-rsvp'));
                }
                $this->save_event_user();
                break;
            case 'revoke_event_user':
                if (! current_user_can('manage_options')) {
                    wp_die(esc_html__('No tienes permisos para gestionar usuarios de boda.', 'ariweb-event-invitations-rsvp'));
                }
                $this->revoke_event_user();
                break;
        }
    }

    protected function get_admin_action_capability($action)
    {
        $manage_options_actions = [
            'save_settings',
            'save_event_user',
            'revoke_event_user',
            'delete_event',
        ];

        $event_manager_actions = [
            'save_event',
            'apply_event_pdf_to_invites',
            'save_invite',
            'delete_invite',
            'delete_invites_bulk',
            'export_invites',
            'download_invites_example_csv',
            'import_invites',
            'generate_invites',
            'save_guest',
            'delete_guest',
            'toggle_guest_sent',
            'import_guests',
            'export_guests',
            'download_guests_example_csv',
            'generate_guest_invites',
            'export_responses',
            'delete_response',
        ];

        if (in_array($action, $manage_options_actions, true)) {
            return 'manage_options';
        }

        if (in_array($action, $event_manager_actions, true)) {
            return 'ariwevin_manage';
        }

        return '';
    }

    protected function query_text($key, $default = '')
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin query helper. Mutating requests are nonce-checked in handle_actions().
        if (! isset($_GET[$key])) {
            return $default;
        }

        return sanitize_text_field(wp_unslash($_GET[$key]));
    }

    protected function query_key($key, $default = '')
    {
        if (! isset($_GET[$key])) {
            return $default;
        }

        return sanitize_key(wp_unslash($_GET[$key]));
    }

    protected function query_absint($key, $default = 0)
    {
        if (! isset($_GET[$key])) {
            return absint($default);
        }

        return absint(wp_unslash($_GET[$key]));
    }

    protected function post_text($key, $default = '')
    {
        if (! isset($_POST[$key])) {
            return $default;
        }

        return sanitize_text_field(wp_unslash($_POST[$key]));
    }

    protected function post_textarea($key, $default = '')
    {
        if (! isset($_POST[$key])) {
            return $default;
        }

        return sanitize_textarea_field(wp_unslash($_POST[$key]));
    }

    protected function post_key($key, $default = '')
    {
        if (! isset($_POST[$key])) {
            return $default;
        }

        return sanitize_key(wp_unslash($_POST[$key]));
    }

    protected function post_absint($key, $default = 0)
    {
        if (! isset($_POST[$key])) {
            return absint($default);
        }

        return absint(wp_unslash($_POST[$key]));
    }

    protected function post_bool($key)
    {
        if (! isset($_POST[$key])) {
            return false;
        }

        $value = sanitize_text_field(wp_unslash($_POST[$key]));
        return '' !== $value && '0' !== $value;
    }

    protected function post_email($key, $default = '')
    {
        if (! isset($_POST[$key])) {
            return $default;
        }

        return sanitize_email(wp_unslash($_POST[$key]));
    }

    protected function post_array($key)
    {
        if (! isset($_POST[$key]) || ! is_array($_POST[$key])) {
            return [];
        }

        return map_deep(wp_unslash($_POST[$key]), 'sanitize_text_field');
    }

    public function render_dashboard_page()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para ver esta página.', 'ariweb-event-invitations-rsvp'));
        }

        global $wpdb;
        $events_table = ARIWEVIN_DB::events_table();
        $invites_table = ARIWEVIN_DB::invites_table();
        $guests_table = ARIWEVIN_DB::guests_table();
        $responses_table = ARIWEVIN_DB::responses_table();

        $events_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $events_table));
        $invites_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $invites_table));
        $guests_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $guests_table));
        $yes_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE attendance_status = %s', $responses_table, 'yes'));
        $attendees = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(guest_count), 0) FROM %i WHERE attendance_status = %s', $responses_table, 'yes'));

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT r.*, e.name AS event_name, i.distribution_mode
                 FROM %i r
                 LEFT JOIN %i e ON e.id = r.event_id
                 LEFT JOIN %i i ON i.event_id = r.event_id AND i.code = r.invite_code
                 ORDER BY r.created_at DESC
                 LIMIT 50',
                $responses_table,
                $events_table,
                $invites_table
            ),
            ARRAY_A
        );

        echo '<div class="wrap ariwevin-admin-wrap">';
        echo '<h1>' . esc_html__('Resumen', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="ariwevin-cards">';
        $this->stat_card(__('Eventos', 'ariweb-event-invitations-rsvp'), (string) $events_count);
        $this->stat_card(__('Enlaces creados', 'ariweb-event-invitations-rsvp'), (string) $invites_count);
        $this->stat_card(__('Invitados en lista', 'ariweb-event-invitations-rsvp'), (string) $guests_count);
        $this->stat_card(__('Confirmaciones con sí', 'ariweb-event-invitations-rsvp'), (string) $yes_count);
        $this->stat_card(__('Personas confirmadas', 'ariweb-event-invitations-rsvp'), (string) $attendees);
        echo '</div>';

        echo '<div class="ariwevin-panel">';
        echo '<h2>' . esc_html__('Respuestas recientes', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<table class="widefat fixed striped ariwevin-table"><thead><tr>';
        echo '<th>' . esc_html__('Evento', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Nombre', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Asistencia', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Asistentes', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Código', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Tipo de enlace', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Fecha', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        if ($rows) {
            foreach ($rows as $row) {
                echo '<tr>';
                echo '<td>' . esc_html($row['event_name'] ?? '—') . '</td>';
                echo '<td>' . esc_html($row['name']) . '</td>';
                $attendance_label = __('No', 'ariweb-event-invitations-rsvp');
                if ('yes' === ($row['attendance_status'] ?? '')) {
                    $attendance_label = __('Sí', 'ariweb-event-invitations-rsvp');
                } elseif ('pending' === ($row['attendance_status'] ?? '')) {
                    $attendance_label = __('No ha contestado', 'ariweb-event-invitations-rsvp');
                }
                echo '<td>' . esc_html($attendance_label) . '</td>';
                echo '<td>' . esc_html((string) $row['guest_count']) . '</td>';
                echo '<td><code>' . esc_html($row['invite_code'] ?: '—') . '</code></td>';
                echo '<td>' . esc_html(! empty($row['distribution_mode']) ? (ARIWEVIN_Utils::distribution_modes()[ARIWEVIN_Utils::sanitize_distribution_mode($row['distribution_mode'])] ?? '—') : '—') . '</td>';
                echo '<td>' . esc_html(ARIWEVIN_Utils::format_datetime_human($row['created_at'])) . '</td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="7">' . esc_html__('Aún no hay respuestas registradas.', 'ariweb-event-invitations-rsvp') . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }

    public function render_events_page()
    {
        $events = $this->get_accessible_events();
        if (empty($events)) {
            $this->render_empty_access_page(__('Aún no tienes eventos asignados.', 'ariweb-event-invitations-rsvp'));
            return;
        }

        $default_event = $events[0];
        $edit_id = $this->query_absint('edit');
        if (! current_user_can('manage_options') && ! $edit_id) {
            $edit_id = (int) $default_event['id'];
        }

        $event = [
            'id'                      => 0,
            'name'                    => '',
            'slug'                    => '',
            'public_url'              => '',
            'description'             => '',
            'event_date'              => '',
            'cutoff_datetime'         => '',
            'close_days_before'       => 7,
            'notification_emails'     => '',
            'default_max_guests'      => 1,
            'default_pdf_attachment_id' => 0,
            'require_invite_code'     => 1,
            'show_phone_field'        => 1,
            'show_message_field'      => 1,
            'is_active'               => 1,
            'success_message'         => __('¡Gracias! Tu confirmación fue registrada correctamente.', 'ariweb-event-invitations-rsvp'),
        ];

        if ($edit_id) {
            $loaded = $this->get_event($edit_id);
            if ($loaded) {
                $event = array_merge($event, $loaded);
            }
        } elseif (! current_user_can('manage_options')) {
            $event = array_merge($event, $default_event);
        }

        echo '<div class="wrap ariwevin-admin-wrap">';
        echo '<h1>' . esc_html__('Eventos', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        $this->render_admin_tip(__('Aquí se configura la base del evento', 'ariweb-event-invitations-rsvp'), __('Crea un evento por cada boda, despedida o celebración. Aquí defines la fecha, el PDF base, los correos que recibirán avisos y el nombre corto que usará el formulario.', 'ariweb-event-invitations-rsvp'));
        echo '<div class="ariwevin-grid">';

        echo '<div class="ariwevin-panel">';
        echo '<h2>' . esc_html($event['id'] ? __('Editar evento', 'ariweb-event-invitations-rsvp') : __('Nuevo evento', 'ariweb-event-invitations-rsvp')) . '</h2>';
        echo '<form method="post" enctype="multipart/form-data">';
        wp_nonce_field('ariwevin_save_event');
        echo '<input type="hidden" name="ariwevin_action" value="save_event">';
        echo '<input type="hidden" name="id" value="' . esc_attr((string) $event['id']) . '">';
        $this->field_text('name', __('Nombre del evento', 'ariweb-event-invitations-rsvp'), $event['name'], true);
        $this->field_text('slug', __('Nombre corto del evento', 'ariweb-event-invitations-rsvp'), $event['slug'], true, __('Es el identificador que usa el plugin para reconocer este evento en los enlaces y en el shortcode. Ejemplo: boda-paola-jahziel. Usa home solo si el formulario estará en la página principal.', 'ariweb-event-invitations-rsvp'));
        $this->field_text('public_url', __('URL donde está el formulario (opcional)', 'ariweb-event-invitations-rsvp'), $event['public_url'], false, __('Ejemplo: https://tusitio.com/ o una página específica. Si la dejas vacía, se usará la ruta del nombre corto.', 'ariweb-event-invitations-rsvp'));
        $this->render_event_shortcode_help($event);
        $this->field_textarea('description', __('Texto de apoyo (opcional)', 'ariweb-event-invitations-rsvp'), $event['description']);
        $this->field_datetime('event_date', __('Fecha y hora del evento', 'ariweb-event-invitations-rsvp'), ARIWEVIN_Utils::format_datetime_local($event['event_date']));
        $this->field_datetime('cutoff_datetime', __('Fecha límite manual (opcional)', 'ariweb-event-invitations-rsvp'), ARIWEVIN_Utils::format_datetime_local($event['cutoff_datetime']), __('Si la llenas, esta fecha tendrá prioridad.', 'ariweb-event-invitations-rsvp'));
        $this->field_number('close_days_before', __('Cerrar confirmaciones cuántos días antes', 'ariweb-event-invitations-rsvp'), (int) $event['close_days_before'], 0, 365);
        $this->field_text('notification_emails', __('Correos que recibirán la notificación', 'ariweb-event-invitations-rsvp'), $event['notification_emails'], false, __('Sepáralos con coma.', 'ariweb-event-invitations-rsvp'));
        $this->field_number('default_max_guests', __('Máximo por defecto si no usas código', 'ariweb-event-invitations-rsvp'), (int) $event['default_max_guests'], 1, 99);
        echo '<div class="ariwevin-pdf-info-block">';
        echo '<h3>' . esc_html__('PDF base del evento', 'ariweb-event-invitations-rsvp') . '</h3>';
        echo '<p class="description">' . esc_html__('Cuando agregues este PDF, el plugin integrará el enlace de confirmación dentro del documento para que el invitado pueda dar clic y abrir el formulario de confirmación.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<p><label for="default_event_pdf"><strong>' . esc_html__('Seleccionar PDF base del evento (opcional)', 'ariweb-event-invitations-rsvp') . '</strong></label><br>';
        echo '<input type="file" name="default_event_pdf" id="default_event_pdf" accept="application/pdf"></p>';
        if (! empty($event['default_pdf_attachment_id'])) {
            $pdf_url = wp_get_attachment_url((int) $event['default_pdf_attachment_id']);
            echo '<p class="description">' . esc_html__('PDF actual:', 'ariweb-event-invitations-rsvp') . ' <a href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener">' . esc_html(basename((string) $pdf_url)) . '</a></p>';
            $this->field_checkbox('remove_default_event_pdf', __('Quitar PDF base', 'ariweb-event-invitations-rsvp'), 0);
        }
        if (! empty($event['id'])) {
            $this->field_checkbox('apply_default_pdf_to_invites', __('Aplicar este PDF base a todas las invitaciones del evento', 'ariweb-event-invitations-rsvp'), 1);
            echo '<p class="description">' . esc_html__('Al guardar, todas las invitaciones de este evento usarán el PDF base actual. Las invitaciones con PDF específico serán convertidas al PDF base y los PDFs específicos que queden sin uso se limpiarán de forma segura.', 'ariweb-event-invitations-rsvp') . '</p>';
        }
        echo '</div>';
        $this->field_checkbox('require_invite_code', __('Pedir código o enlace especial para confirmar', 'ariweb-event-invitations-rsvp'), (int) $event['require_invite_code']);
        echo '<div class="ariwevin-form-options-block">';
        echo '<h3>' . esc_html__('Campos del formulario', 'ariweb-event-invitations-rsvp') . '</h3>';
        echo '<p class="description">' . esc_html__('Puedes mostrar u ocultar estos campos por evento. Por defecto ambos aparecen activos.', 'ariweb-event-invitations-rsvp') . '</p>';
        $this->field_checkbox('show_phone_field', __('Mostrar teléfono opcional en el formulario', 'ariweb-event-invitations-rsvp'), isset($event['show_phone_field']) ? (int) $event['show_phone_field'] : 1);
        $this->field_checkbox('show_message_field', __('Mostrar mensaje opcional en el formulario', 'ariweb-event-invitations-rsvp'), isset($event['show_message_field']) ? (int) $event['show_message_field'] : 1);
        echo '</div>';
        $this->field_checkbox('is_active', __('Evento activo', 'ariweb-event-invitations-rsvp'), (int) $event['is_active']);
        $this->field_textarea('success_message', __('Mensaje que verá la persona al enviar', 'ariweb-event-invitations-rsvp'), $event['success_message']);
        submit_button($event['id'] ? __('Guardar cambios', 'ariweb-event-invitations-rsvp') : __('Crear evento', 'ariweb-event-invitations-rsvp'));
        echo '</form>';
        echo '</div>';

        echo '<div class="ariwevin-panel">';
        echo '<h2>' . esc_html__('Eventos registrados', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<table class="widefat fixed striped ariwevin-table"><thead><tr>';
        echo '<th>' . esc_html__('Nombre', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Slug', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Fecha evento', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Cierre', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('PDF base', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Estado', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Acciones', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($events as $row) {
            $edit_url = admin_url('admin.php?page=ariwevin-events&edit=' . (int) $row['id']);
            $delete_url = wp_nonce_url(admin_url('admin.php?page=ariwevin-events&ariwevin_action=delete_event&id=' . (int) $row['id']), 'ariwevin_delete_event');
            echo '<tr>';
            echo '<td>' . esc_html($row['name']) . '</td>';
            echo '<td><code>' . esc_html($row['slug']) . '</code></td>';
            echo '<td>' . esc_html(ARIWEVIN_Utils::format_datetime_human($row['event_date'])) . '</td>';
            echo '<td>' . esc_html(ARIWEVIN_Utils::format_datetime_human($row['cutoff_datetime'])) . '</td>';
            echo '<td>' . (! empty($row['default_pdf_attachment_id']) ? esc_html__('Sí', 'ariweb-event-invitations-rsvp') : '—') . '</td>';
            echo '<td>' . (! empty($row['is_active']) ? esc_html__('Activo', 'ariweb-event-invitations-rsvp') : esc_html__('Inactivo', 'ariweb-event-invitations-rsvp')) . '</td>';
            echo '<td><a class="button button-small" href="' . esc_url($edit_url) . '">' . esc_html__('Editar', 'ariweb-event-invitations-rsvp') . '</a>';
            if (! empty($row['default_pdf_attachment_id'])) {
                $apply_pdf_url = wp_nonce_url(admin_url('admin.php?page=ariwevin-events&ariwevin_action=apply_event_pdf_to_invites&id=' . (int) $row['id']), 'ariwevin_apply_event_pdf_to_invites');
                echo ' <a class="button button-small" href="' . esc_url($apply_pdf_url) . '" onclick="return confirm(\'' . esc_js(__('Esto hará que todas las invitaciones de este evento usen el PDF base actual. Los PDFs específicos que queden sin uso se limpiarán de forma segura. ¿Continuar?', 'ariweb-event-invitations-rsvp')) . '\');">' . esc_html__('Aplicar PDF a invitaciones', 'ariweb-event-invitations-rsvp') . '</a>';
            }
            if (current_user_can('manage_options')) {
                echo ' <a class="button button-small button-link-delete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'' . esc_js(__('¿Eliminar este evento?', 'ariweb-event-invitations-rsvp')) . '\');">' . esc_html__('Eliminar', 'ariweb-event-invitations-rsvp') . '</a>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></div></div>';
    }

    private function pdf_preview_embed_url($url)
    {
        $url = trim((string) $url);
        if ('' === $url) {
            return '';
        }

        $fragment = 'toolbar=0&navpanes=0&scrollbar=0&view=FitH';
        return false === strpos($url, '#') ? $url . '#' . $fragment : $url . '&' . $fragment;
    }

    public function render_invites_page()
    {
        global $wpdb;

        $events = $this->get_accessible_events(['id', 'name', 'slug', 'public_url', 'default_pdf_attachment_id']);
        if (empty($events)) {
            $this->render_empty_access_page(__('Aún no tienes eventos asignados.', 'ariweb-event-invitations-rsvp'));
            return;
        }

        $allowed_event_ids = array_map('intval', wp_list_pluck($events, 'id'));
        $selected_event = isset($_GET['event_id']) ? $this->query_absint('event_id') : (int) $events[0]['id'];
        if (! in_array($selected_event, $allowed_event_ids, true)) {
            $selected_event = (int) $events[0]['id'];
        }

        $edit_id = $this->query_absint('edit');
        $invite = [
            'id'                => 0,
            'event_id'          => $selected_event,
            'code'              => '',
            'access_token'      => '',
            'link_style'        => 'short',
            'distribution_mode' => 'individual',
            'usage_mode'        => 'reusable',
            'form_language'     => 'auto',
            'label'             => '',
            'max_guests'        => 1,
            'show_assigned_guests' => 1,
            'pdf_source'        => 'event',
            'pdf_attachment_id' => 0,
            'notes'             => '',
            'is_active'         => 1,
        ];

        if ($edit_id) {
            $loaded = $wpdb->get_row($wpdb->prepare('SELECT id, event_id, code, access_token, link_style, distribution_mode, usage_mode, form_language, label, max_guests, show_assigned_guests, pdf_source, pdf_attachment_id, notes, is_active, created_at, updated_at FROM %i WHERE id = %d', ARIWEVIN_DB::invites_table(), $edit_id), ARRAY_A);
            if ($loaded && $this->current_user_can_access_event((int) $loaded['event_id'])) {
                $invite = array_merge($invite, $loaded);
                $selected_event = (int) $invite['event_id'];
            }
        }

        $invites = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT i.id, i.event_id, i.code, i.access_token, i.link_style, i.distribution_mode, i.usage_mode, i.form_language, i.label, i.max_guests, i.show_assigned_guests, i.pdf_source, i.pdf_attachment_id, i.notes, i.is_active, i.created_at, i.updated_at,
                        e.name AS event_name, e.slug AS event_slug, e.public_url AS public_url, e.default_pdf_attachment_id AS default_pdf_attachment_id,
                        (SELECT COUNT(*) FROM %i r WHERE r.invite_code = i.code AND r.event_id = i.event_id) AS responses_count,
                        (SELECT COUNT(*) FROM %i g WHERE g.invite_id = i.id) AS assigned_guests_count
                 FROM %i i
                 LEFT JOIN %i e ON e.id = i.event_id
                 WHERE i.event_id = %d
                 ORDER BY i.created_at DESC',
                ARIWEVIN_DB::responses_table(),
                ARIWEVIN_DB::guests_table(),
                ARIWEVIN_DB::invites_table(),
                ARIWEVIN_DB::events_table(),
                $selected_event
            ),
            ARRAY_A
        );
        $assigned_guests = $edit_id ? $this->get_invite_roster((int) $invite['id'], true) : [];
        if (! $edit_id && empty($invite['code'])) {
            $selected_event_data = null;
            foreach ($events as $event_item) {
                if ((int) $event_item['id'] === (int) $selected_event) {
                    $selected_event_data = $event_item;
                    break;
                }
            }
            $invite['code'] = $this->generate_unique_code($selected_event, $selected_event_data['slug'] ?? 'INV');
        }

        echo '<div class="wrap ariwevin-admin-wrap">';
        echo '<h1>' . esc_html__('Invitaciones', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        $this->render_admin_tip(__('Crea y comparte invitaciones desde aquí', 'ariweb-event-invitations-rsvp'), __('Elige el evento, define si la invitación será única o general, establece el máximo de personas y usa el botón Compartir de la tabla para copiar o enviar los enlaces.', 'ariweb-event-invitations-rsvp'));

        echo '<div class="ariwevin-inline-filter"><form method="get">';
        echo '<input type="hidden" name="page" value="ariwevin-invites">';
        echo '<select name="event_id">';
        foreach ($events as $event) {
            echo '<option value="' . esc_attr((string) $event['id']) . '" ' . selected((int) $selected_event, (int) $event['id'], false) . '>' . esc_html($event['name']) . '</option>';
        }
        echo '</select> ';
        submit_button(__('Ver evento', 'ariweb-event-invitations-rsvp'), 'secondary', '', false);
        echo '</form></div>';

        echo '<div class="ariwevin-grid">';
        echo '<div class="ariwevin-panel">';
        echo '<h2>' . esc_html($edit_id ? __('Editar invitación', 'ariweb-event-invitations-rsvp') : __('Nueva invitación', 'ariweb-event-invitations-rsvp')) . '</h2>';
        echo '<form method="post" enctype="multipart/form-data">';
        wp_nonce_field('ariwevin_save_invite');
        echo '<input type="hidden" name="ariwevin_action" value="save_invite">';
        echo '<input type="hidden" name="id" value="' . esc_attr((string) $invite['id']) . '">';
        echo '<p><label for="event_id"><strong>' . esc_html__('Evento', 'ariweb-event-invitations-rsvp') . '</strong></label><br><select name="event_id" id="event_id" required>';
        foreach ($events as $event) {
            $event_pdf_url = ! empty($event['default_pdf_attachment_id']) ? wp_get_attachment_url((int) $event['default_pdf_attachment_id']) : '';
            echo '<option value="' . esc_attr((string) $event['id']) . '" data-default-pdf-url="' . esc_attr((string) $event_pdf_url) . '" ' . selected((int) $invite['event_id'], (int) $event['id'], false) . '>' . esc_html($event['name']) . '</option>';
        }
        echo '</select></p>';
        $this->field_select('distribution_mode', __('Tipo de invitación', 'ariweb-event-invitations-rsvp'), ARIWEVIN_Utils::distribution_modes(), ARIWEVIN_Utils::sanitize_distribution_mode($invite['distribution_mode']));
        echo '<p class="description">' . esc_html__('Usa “enlace único” cuando la invitación pertenece a una familia o grupo específico. Usa “enlace general” cuando varias personas podrán usar el mismo enlace.', 'ariweb-event-invitations-rsvp') . '</p>';
        $this->field_text('code', __('Código', 'ariweb-event-invitations-rsvp'), $invite['code'], false, __('El sistema propone uno automáticamente, pero puedes modificarlo antes de guardar.', 'ariweb-event-invitations-rsvp'));
        $this->field_text('label', __('Nombre del invitado o grupo (opcional)', 'ariweb-event-invitations-rsvp'), $invite['label'], false, __('Ejemplo: Familia Ramírez, Mesa 4 o amigos del trabajo.', 'ariweb-event-invitations-rsvp'));
        $this->field_number('max_guests', __('Máximo de personas permitidas', 'ariweb-event-invitations-rsvp'), (int) $invite['max_guests'], 1, 99);
        echo '<div class="ariwevin-roster-visibility-option" data-ariwevin-roster-visibility-option>';
        $this->field_checkbox('show_assigned_guests', __('Mostrar los invitados permitidos en el formulario de confirmación', 'ariweb-event-invitations-rsvp'), isset($invite['show_assigned_guests']) ? (int) $invite['show_assigned_guests'] : 1);
        echo '<p class="description">' . esc_html__('Si está activado, el invitado verá una lista para marcar quiénes asistirán. Si lo desactivas, solo verá el número de asistentes.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '</div>';
        $this->render_invite_roster_fields($assigned_guests, (int) $invite['max_guests'], ARIWEVIN_Utils::sanitize_distribution_mode($invite['distribution_mode']));

        $selected_event_default_pdf_id = 0;
        foreach ($events as $event) {
            if ((int) $event['id'] === (int) $invite['event_id']) {
                $selected_event_default_pdf_id = ! empty($event['default_pdf_attachment_id']) ? (int) $event['default_pdf_attachment_id'] : 0;
                break;
            }
        }
        $pdf_source = ARIWEVIN_Utils::sanitize_pdf_source($invite['pdf_source'] ?? ($edit_id ? 'specific' : 'event'));
        $legacy_event_pdf_match = $selected_event_default_pdf_id && (int) ($invite['pdf_attachment_id'] ?? 0) === $selected_event_default_pdf_id;
        $use_event_default_pdf_checked = $selected_event_default_pdf_id && ((! $edit_id) || 'event' === $pdf_source || $legacy_event_pdf_match);
        $this->field_checkbox('use_event_default_pdf', __('Usar el PDF base del evento', 'ariweb-event-invitations-rsvp'), $use_event_default_pdf_checked ? 1 : 0);
        echo '<p class="description">' . esc_html__('Si esta opción está activa, se usará siempre el PDF base actual del evento. Si después cambias el PDF del evento, esta invitación usará automáticamente el nuevo PDF.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<div class="ariwevin-specific-pdf-field" data-ariwevin-specific-pdf-field ' . ($use_event_default_pdf_checked ? 'hidden' : '') . '>';
        echo '<p><strong>' . esc_html__('PDF específico para este enlace (opcional)', 'ariweb-event-invitations-rsvp') . '</strong></p>';
        echo '<div class="ariwevin-file-upload-control">';
        echo '<input class="ariwevin-file-input" type="file" name="invite_pdf" id="invite_pdf" accept="application/pdf">';
        echo '<label class="button" for="invite_pdf">' . esc_html__('Elegir PDF', 'ariweb-event-invitations-rsvp') . '</label>';
        echo '<span class="ariwevin-file-name" data-ariwevin-file-name>' . esc_html__('Ningún PDF específico seleccionado', 'ariweb-event-invitations-rsvp') . '</span>';
        echo '</div>';
        if ('specific' === $pdf_source && ! empty($invite['pdf_attachment_id'])) {
            $pdf_url = wp_get_attachment_url((int) $invite['pdf_attachment_id']);
            echo '<p class="description">' . esc_html__('PDF actual:', 'ariweb-event-invitations-rsvp') . ' <a href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener">' . esc_html(basename((string) $pdf_url)) . '</a></p>';
            $this->field_checkbox('remove_pdf', __('Quitar este PDF', 'ariweb-event-invitations-rsvp'), 0);
        }
        echo '</div>';
        $this->field_select('usage_mode', __('¿Se puede volver a llenar esta invitación?', 'ariweb-event-invitations-rsvp'), ARIWEVIN_Utils::invite_usage_modes(), ARIWEVIN_Utils::sanitize_usage_mode($invite['usage_mode']));
        echo '<p class="description">' . esc_html__('Si permites editar después, una nueva respuesta de la misma invitación reemplaza la respuesta anterior.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<details class="ariwevin-advanced-options">';
        echo '<summary>' . esc_html__('Opciones avanzadas', 'ariweb-event-invitations-rsvp') . '</summary>';
        echo '<div class="ariwevin-advanced-options-body">';
        $this->field_select('form_language', __('Idioma del formulario para esta invitación', 'ariweb-event-invitations-rsvp'), ARIWEVIN_Utils::language_options(true), $invite['form_language'] ?? 'auto');
        echo '<p class="description">' . esc_html__('Elige el idioma que verá el invitado cuando abra esta invitación. Si lo dejas predeterminado, usará el idioma global configurado en Ajustes.', 'ariweb-event-invitations-rsvp') . '</p>';
        $this->field_select('link_style', __('Formato del enlace para compartir', 'ariweb-event-invitations-rsvp'), ARIWEVIN_Utils::invite_link_styles(), ARIWEVIN_Utils::sanitize_link_style($invite['link_style'] ?? 'short', 'short'));
        echo '<p class="description">' . esc_html__('Corto: comparte solo el código visible en la URL y se ve más limpio. Seguro: agrega un token adicional para mayor protección.', 'ariweb-event-invitations-rsvp') . '</p>';
        $this->field_checkbox('is_active', __('Invitación activa', 'ariweb-event-invitations-rsvp'), (int) $invite['is_active']);
        $this->field_textarea('notes', __('Notas internas (opcional)', 'ariweb-event-invitations-rsvp'), $invite['notes']);
        echo '<p class="description">' . esc_html__('La versión protegida se genera automáticamente al crear la invitación y se conserva al editar para no romper enlaces ya compartidos.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '</div></details>';
        submit_button($edit_id ? __('Guardar cambios', 'ariweb-event-invitations-rsvp') : __('Guardar invitación', 'ariweb-event-invitations-rsvp'));
        echo '</form></div>';

        $selected_event_default_pdf_url = '';
        foreach ($events as $event) {
            if ((int) $event['id'] === (int) $invite['event_id']) {
                $selected_event_default_pdf_url = ! empty($event['default_pdf_attachment_id']) ? wp_get_attachment_url((int) $event['default_pdf_attachment_id']) : '';
                break;
            }
        }
        $current_pdf_is_event_default = ARIWEVIN_Utils::invite_uses_event_pdf($invite) || ($legacy_event_pdf_match && 'specific' === $pdf_source);
        $current_pdf_url = '';
        if ($current_pdf_is_event_default) {
            $current_pdf_url = $selected_event_default_pdf_url;
        } elseif ('specific' === $pdf_source && ! empty($invite['pdf_attachment_id'])) {
            $current_pdf_url = wp_get_attachment_url((int) $invite['pdf_attachment_id']);
        }
        $initial_preview_url = $use_event_default_pdf_checked ? $selected_event_default_pdf_url : $current_pdf_url;
        echo '<div class="ariwevin-panel ariwevin-pdf-preview-panel" data-ariwevin-pdf-preview-panel data-current-pdf-url="' . esc_attr((string) $current_pdf_url) . '" data-default-pdf-url="' . esc_attr((string) $selected_event_default_pdf_url) . '" data-current-pdf-is-event-default="' . esc_attr($current_pdf_is_event_default ? '1' : '0') . '">';
        echo '<div class="ariwevin-pdf-preview-header">';
        echo '<div>';
        echo '<h2>' . esc_html__('Previsualización del PDF', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<p class="description">' . esc_html__('Aquí verás el PDF que se compartirá con esta invitación. Al elegir el PDF base o subir un PDF específico, la vista se actualiza automáticamente.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '</div>';
        echo '<a class="button button-secondary ariwevin-pdf-preview-open" data-ariwevin-pdf-preview-open href="' . esc_url((string) $initial_preview_url) . '" target="_blank" rel="noopener" ' . ($initial_preview_url ? '' : 'hidden') . '>' . esc_html__('Abrir PDF', 'ariweb-event-invitations-rsvp') . '</a>';
        echo '</div>';
        echo '<div class="ariwevin-pdf-preview-box">';
        echo '<iframe data-ariwevin-pdf-preview-frame title="' . esc_attr__('Previsualización del PDF', 'ariweb-event-invitations-rsvp') . '" src="' . esc_url($this->pdf_preview_embed_url((string) $initial_preview_url)) . '" loading="lazy"></iframe>';
        echo '<div class="ariwevin-pdf-preview-empty" data-ariwevin-pdf-preview-empty ' . ($initial_preview_url ? 'hidden' : '') . '>' . esc_html__('Aún no hay un PDF seleccionado para previsualizar.', 'ariweb-event-invitations-rsvp') . '</div>';
        echo '</div>';
        echo '<p class="ariwevin-pdf-preview-source" data-ariwevin-pdf-preview-source>' . esc_html($initial_preview_url ? __('PDF seleccionado', 'ariweb-event-invitations-rsvp') : __('Sin PDF seleccionado', 'ariweb-event-invitations-rsvp')) . '</p>';
        echo '</div>';

        echo '<div id="ariwevin-invites-list" class="ariwevin-panel ariwevin-panel-full">';
        echo '<h2>' . esc_html__('Listado de invitaciones', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<form method="post">';
        wp_nonce_field('ariwevin_delete_invites_bulk');
        echo '<input type="hidden" name="ariwevin_action" value="delete_invites_bulk">';
        echo '<input type="hidden" name="event_id" value="' . esc_attr((string) $selected_event) . '">';
        echo '<p><button type="submit" class="button button-secondary" onclick="return confirm(\'' . esc_js(__('¿Eliminar las invitaciones seleccionadas?', 'ariweb-event-invitations-rsvp')) . '\');">' . esc_html__('Eliminar seleccionadas', 'ariweb-event-invitations-rsvp') . '</button></p>';
        echo '<table class="widefat fixed striped ariwevin-table ariwevin-invites-table"><thead><tr>';
        echo '<th style="width:36px"><input type="checkbox" onclick="document.querySelectorAll(\'.ariwevin-bulk-invite\').forEach(function(cb){cb.checked=this.checked;}.bind(this));"></th>';
        echo '<th>' . esc_html__('Código', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Invitado o grupo', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Uso del enlace', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Máximo', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Personas asignadas', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Respuestas', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Compartir invitación', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Estado', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Acciones', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        if ($invites) {
            foreach ($invites as $row) {
                $edit_url = admin_url('admin.php?page=ariwevin-invites&event_id=' . (int) $row['event_id'] . '&edit=' . (int) $row['id']);
                $delete_url = wp_nonce_url(admin_url('admin.php?page=ariwevin-invites&event_id=' . (int) $row['event_id'] . '&ariwevin_action=delete_invite&id=' . (int) $row['id']), 'ariwevin_delete_invite');
                $event_data = [
                    'name'       => $row['event_name'] ?? '',
                    'slug'       => $row['event_slug'] ?? '',
                    'public_url' => $row['public_url'] ?? '',
                    'default_pdf_attachment_id' => $row['default_pdf_attachment_id'] ?? 0,
                ];
                $selected_link_style = ARIWEVIN_Utils::sanitize_link_style($row['link_style'] ?? 'secure', 'secure');
                $general_form_url = ARIWEVIN_Utils::get_event_public_url($event_data);
                $confirm_url = ARIWEVIN_Utils::get_confirm_url($event_data, $row, $selected_link_style);
                $resolved_pdf_attachment_id = ARIWEVIN_Utils::resolve_invite_pdf_attachment_id($event_data, $row);
                $pdf_url = $resolved_pdf_attachment_id ? ARIWEVIN_Utils::get_secure_pdf_url($event_data, $row, false, $selected_link_style) : '';
                $download_pdf_url = $resolved_pdf_attachment_id ? ARIWEVIN_Utils::get_secure_pdf_url($event_data, $row, true, $selected_link_style) : '';
                $general_pdf_url = $resolved_pdf_attachment_id ? ARIWEVIN_Utils::get_general_pdf_url($event_data, $row, false, $selected_link_style) : '';
                $download_general_pdf_url = $resolved_pdf_attachment_id ? ARIWEVIN_Utils::get_general_pdf_url($event_data, $row, true, $selected_link_style) : '';
                $secure_page_url = ARIWEVIN_Utils::get_confirm_url($event_data, $row, 'secure');
                $secure_pdf_url = $resolved_pdf_attachment_id ? ARIWEVIN_Utils::get_secure_pdf_url($event_data, $row, false, 'secure') : '';
                echo '<tr>';
                echo '<td><input class="ariwevin-bulk-invite" type="checkbox" name="invite_ids[]" value="' . esc_attr((string) $row['id']) . '"></td>';
                echo '<td><code>' . esc_html($row['code']) . '</code></td>';
                $distribution_label = ARIWEVIN_Utils::distribution_modes()[ARIWEVIN_Utils::sanitize_distribution_mode($row['distribution_mode'] ?? 'shared')] ?? '—';
                $usage_label = ARIWEVIN_Utils::invite_usage_modes()[ARIWEVIN_Utils::sanitize_usage_mode($row['usage_mode'] ?? 'single')] ?? '—';
                $style_label = ARIWEVIN_Utils::invite_link_styles()[$selected_link_style] ?? $selected_link_style;
                echo '<td>' . esc_html($row['label'] ?: '—') . '</td>';
                /* translators: %s: invitation form language label, for example Spanish, English, or Default. */
                echo '<td><strong>' . esc_html($distribution_label) . '</strong><br><span class="description">' . esc_html($usage_label) . '</span><br><span class="description">' . esc_html(sprintf(__('Idioma: %s', 'ariweb-event-invitations-rsvp'), ARIWEVIN_Utils::language_label($row['form_language'] ?? 'auto'))) . '</span><br><span class="ariwevin-link-style-badge ariwevin-link-style-' . esc_attr($selected_link_style) . '">' . esc_html($style_label) . '</span></td>';
                echo '<td>' . esc_html((string) $row['max_guests']) . '</td>';
                echo '<td>' . ('shared' === ARIWEVIN_Utils::sanitize_distribution_mode($row['distribution_mode'] ?? 'individual') ? esc_html__('No aplica', 'ariweb-event-invitations-rsvp') : esc_html((string) ($row['assigned_guests_count'] ?? 0))) . '</td>';
                echo '<td>' . esc_html((string) $row['responses_count']) . '</td>';
                $share_modal_id = 'ariwevin-share-modal-' . (int) $row['id'];
                /* translators: %s: RSVP confirmation page URL. */
                $whatsapp_page_url = 'https://wa.me/?text=' . rawurlencode(sprintf(__('Te comparto la página para confirmar asistencia: %s', 'ariweb-event-invitations-rsvp'), $confirm_url));
                /* translators: 1: general RSVP page URL without invite parameters, 2: invite code. */
                $whatsapp_manual_url = 'https://wa.me/?text=' . rawurlencode(sprintf(__('Te comparto la página para confirmar asistencia: %1$s Código: %2$s', 'ariweb-event-invitations-rsvp'), $general_form_url, $row['code']));
                /* translators: %s: PDF invitation URL. */
                $whatsapp_pdf_url = $pdf_url ? ('https://wa.me/?text=' . rawurlencode(sprintf(__('Te comparto la invitación en PDF: %s', 'ariweb-event-invitations-rsvp'), $pdf_url))) : '';
                echo '<td><button type="button" class="button button-small button-primary ariwevin-share-open" data-ariwevin-share-target="' . esc_attr($share_modal_id) . '">' . esc_html__('Compartir', 'ariweb-event-invitations-rsvp') . '</button>';
                echo '<div class="ariwevin-share-modal" id="' . esc_attr($share_modal_id) . '" aria-hidden="true">';
                echo '<div class="ariwevin-share-dialog" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr($share_modal_id) . '-title">';
                echo '<button type="button" class="ariwevin-share-close" data-ariwevin-share-close aria-label="' . esc_attr__('Cerrar', 'ariweb-event-invitations-rsvp') . '">×</button>';
                echo '<h3 id="' . esc_attr($share_modal_id) . '-title">' . esc_html__('Compartir invitación', 'ariweb-event-invitations-rsvp') . '</h3>';
                echo '<p class="description">' . esc_html__('Elige qué quieres compartir. La página es para confirmar asistencia; el PDF es la invitación visual.', 'ariweb-event-invitations-rsvp') . '</p>';
                if ($pdf_url) {
                    echo '<div class="ariwevin-share-section"><h4>' . esc_html__('Invitación en PDF', 'ariweb-event-invitations-rsvp') . '</h4>';
                    echo '<p class="description">' . esc_html__('PDF con enlace directo para confirmar usando el código de esta invitación.', 'ariweb-event-invitations-rsvp') . '</p>';
                    echo '<div class="ariwevin-share-actions"><a class="button" href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener">' . esc_html__('Abrir PDF con código', 'ariweb-event-invitations-rsvp') . '</a>';
                    echo '<a class="button" href="' . esc_url($download_pdf_url) . '">' . esc_html__('Descargar PDF con código', 'ariweb-event-invitations-rsvp') . '</a>';
                    echo '<button type="button" class="button ariwevin-copy-link" data-ariwevin-copy="' . esc_attr($pdf_url) . '">' . esc_html__('Copiar enlace del PDF con código', 'ariweb-event-invitations-rsvp') . '</button>';
                    echo '<a class="button" href="' . esc_url($whatsapp_pdf_url) . '" target="_blank" rel="noopener">' . esc_html__('Enviar PDF por WhatsApp', 'ariweb-event-invitations-rsvp') . '</a></div></div>';
                    if ($general_pdf_url) {
                        echo '<div class="ariwevin-share-section"><h4>' . esc_html__('PDF general sin código', 'ariweb-event-invitations-rsvp') . '</h4>';
                        echo '<p class="description">' . esc_html__('Este PDF abre la URL general del formulario. No incluye código ni token dentro del enlace del PDF.', 'ariweb-event-invitations-rsvp') . '</p>';
                        echo '<div class="ariwevin-share-actions"><a class="button" href="' . esc_url($general_pdf_url) . '" target="_blank" rel="noopener">' . esc_html__('Abrir PDF general', 'ariweb-event-invitations-rsvp') . '</a>';
                        echo '<a class="button" href="' . esc_url($download_general_pdf_url) . '">' . esc_html__('Descargar PDF general', 'ariweb-event-invitations-rsvp') . '</a>';
                        echo '<button type="button" class="button ariwevin-copy-link" data-ariwevin-copy="' . esc_attr($general_pdf_url) . '">' . esc_html__('Copiar enlace del PDF general', 'ariweb-event-invitations-rsvp') . '</button></div></div>';
                    }
                }
                echo '<div class="ariwevin-share-section"><h4>' . esc_html__('Página para confirmar asistencia', 'ariweb-event-invitations-rsvp') . '</h4>';
                echo '<div class="ariwevin-share-actions"><a class="button" href="' . esc_url($confirm_url) . '" target="_blank" rel="noopener">' . esc_html__('Abrir página', 'ariweb-event-invitations-rsvp') . '</a>';
                echo '<button type="button" class="button ariwevin-copy-link" data-ariwevin-copy="' . esc_attr($confirm_url) . '">' . esc_html__('Copiar enlace', 'ariweb-event-invitations-rsvp') . '</button>';
                echo '<a class="button" href="' . esc_url($whatsapp_page_url) . '" target="_blank" rel="noopener">' . esc_html__('Enviar por WhatsApp', 'ariweb-event-invitations-rsvp') . '</a></div></div>';
                echo '<div class="ariwevin-share-section ariwevin-share-section-manual"><h4>' . esc_html__('Código y URL general', 'ariweb-event-invitations-rsvp') . '</h4>';
                echo '<p class="description">' . esc_html__('Comparte esta opción si quieres enviar la página sin tokens ni parámetros. El invitado podrá escribir el código manualmente en el formulario.', 'ariweb-event-invitations-rsvp') . '</p>';
                echo '<div class="ariwevin-share-copy-grid">';
                echo '<div class="ariwevin-share-copy-card"><span class="ariwevin-share-copy-label">' . esc_html__('Código de invitación', 'ariweb-event-invitations-rsvp') . '</span><code class="ariwevin-share-copy-value">' . esc_html($row['code']) . '</code><button type="button" class="button ariwevin-copy-link" data-ariwevin-copy="' . esc_attr($row['code']) . '">' . esc_html__('Copiar código', 'ariweb-event-invitations-rsvp') . '</button></div>';
                echo '<div class="ariwevin-share-copy-card"><span class="ariwevin-share-copy-label">' . esc_html__('URL general del formulario', 'ariweb-event-invitations-rsvp') . '</span><input class="widefat" type="text" value="' . esc_attr($general_form_url) . '" readonly><div class="ariwevin-share-actions"><a class="button" href="' . esc_url($general_form_url) . '" target="_blank" rel="noopener">' . esc_html__('Abrir URL general', 'ariweb-event-invitations-rsvp') . '</a><button type="button" class="button ariwevin-copy-link" data-ariwevin-copy="' . esc_attr($general_form_url) . '">' . esc_html__('Copiar URL general', 'ariweb-event-invitations-rsvp') . '</button><a class="button" href="' . esc_url($whatsapp_manual_url) . '" target="_blank" rel="noopener">' . esc_html__('Enviar URL + código por WhatsApp', 'ariweb-event-invitations-rsvp') . '</a></div></div>';
                echo '</div></div>';
                if ('short' === $selected_link_style) {
                    echo '<div class="ariwevin-share-section ariwevin-share-section-muted"><h4>' . esc_html__('Versión protegida opcional', 'ariweb-event-invitations-rsvp') . '</h4>';
                    echo '<p class="description">' . esc_html__('Úsala solo si necesitas compartir con protección adicional.', 'ariweb-event-invitations-rsvp') . '</p>';
                    echo '<div class="ariwevin-share-actions"><a class="button" href="' . esc_url($secure_page_url) . '" target="_blank" rel="noopener">' . esc_html__('Abrir página protegida', 'ariweb-event-invitations-rsvp') . '</a>';
                    echo '<button type="button" class="button ariwevin-copy-link" data-ariwevin-copy="' . esc_attr($secure_page_url) . '">' . esc_html__('Copiar página protegida', 'ariweb-event-invitations-rsvp') . '</button>';
                    if ($secure_pdf_url) {
                        echo '<button type="button" class="button ariwevin-copy-link" data-ariwevin-copy="' . esc_attr($secure_pdf_url) . '">' . esc_html__('Copiar PDF protegido', 'ariweb-event-invitations-rsvp') . '</button>';
                    }
                    echo '</div></div>';
                }
                echo '<div class="ariwevin-share-footer"><button type="button" class="button" data-ariwevin-share-close>' . esc_html__('Cerrar', 'ariweb-event-invitations-rsvp') . '</button></div>';
                echo '</div></div></td>';
                echo '<td>' . (! empty($row['is_active']) ? esc_html__('Activo', 'ariweb-event-invitations-rsvp') : esc_html__('Inactivo', 'ariweb-event-invitations-rsvp')) . '</td>';
                echo '<td><a class="button button-small" href="' . esc_url($edit_url) . '">' . esc_html__('Editar', 'ariweb-event-invitations-rsvp') . '</a> <a class="button button-small button-link-delete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'' . esc_js(__('¿Eliminar esta invitación?', 'ariweb-event-invitations-rsvp')) . '\');">' . esc_html__('Eliminar', 'ariweb-event-invitations-rsvp') . '</a></td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="10">' . esc_html__('Aún no hay invitaciones creadas para este evento.', 'ariweb-event-invitations-rsvp') . '</td></tr>';
        }
        echo '</tbody></table></form></div></div></div>';
    }

    public function render_guests_page()
    {
        $events = $this->get_accessible_events(['id', 'name']);
        if (empty($events)) {
            $this->render_empty_access_page(__('Aún no tienes eventos asignados.', 'ariweb-event-invitations-rsvp'));
            return;
        }

        $allowed_event_ids = array_map('intval', wp_list_pluck($events, 'id'));
        $selected_event = isset($_GET['event_id']) ? $this->query_absint('event_id') : (int) $events[0]['id'];
        if (! in_array($selected_event, $allowed_event_ids, true)) {
            $selected_event = (int) $events[0]['id'];
        }

        echo '<div class="wrap ariwevin-admin-wrap">';
        echo '<h1>' . esc_html__('Invitados', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="ariwevin-panel">';
        echo '<h2>' . esc_html__('Gestión simplificada', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<p>' . esc_html__('La captura de invitados ahora se administra desde “Invitaciones” para evitar duplicar formularios e importadores técnicos.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=ariwevin-invites&event_id=' . (int) $selected_event)) . '">' . esc_html__('Ir a Invitaciones', 'ariweb-event-invitations-rsvp') . '</a></p>';
        echo '</div></div>';
    }

    public function render_responses_page()
    {
        global $wpdb;

        $events = $this->get_accessible_events(['id', 'name']);
        if (empty($events)) {
            $this->render_empty_access_page(__('Aún no tienes eventos asignados.', 'ariweb-event-invitations-rsvp'));
            return;
        }

        $allowed_event_ids = array_map('intval', wp_list_pluck($events, 'id'));
        $has_event_filter = isset($_GET['event_id']);
        $stored_event_id = (int) get_user_meta(get_current_user_id(), 'ariwevin_last_responses_event_id', true);
        $event_id = $has_event_filter ? $this->query_absint('event_id') : $stored_event_id;
        if ($event_id && ! in_array($event_id, $allowed_event_ids, true)) {
            $event_id = 0;
        }
        if ($has_event_filter || $event_id) {
            update_user_meta(get_current_user_id(), 'ariwevin_last_responses_event_id', (int) $event_id);
        }
        $status = $this->query_key('status');
        $search = $this->query_text('s');
        $date_from = $this->sanitize_admin_date($this->query_text('date_from'));
        $date_to = $this->sanitize_admin_date($this->query_text('date_to'));
        $invite_type = $this->query_key('invite_type');

        if ('pending' === $status) {
            $rows = $this->get_pending_invite_rows($allowed_event_ids, $event_id, $invite_type, $search, $date_from, $date_to);
        } else {
            $response_status = in_array($status, ['yes', 'no'], true) ? $status : '';
            $distribution_mode = in_array($invite_type, ['individual', 'shared'], true) ? $invite_type : '';
            $search_like = $search ? '%' . $wpdb->esc_like($search) . '%' : '';
            $allowed_event_ids_csv = $this->event_ids_csv_for_sql($allowed_event_ids);

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT r.id, r.event_id, r.guest_id, r.invite_id, r.name, r.attendance_status, r.guest_count, r.attendee_details, r.phone, r.guest_message, r.invite_code, r.created_at, e.name AS event_name, g.name AS guest_name, i.distribution_mode
                    FROM %i r
                    LEFT JOIN %i e ON e.id = r.event_id
                    LEFT JOIN %i g ON g.id = r.guest_id
                    LEFT JOIN %i i ON i.event_id = r.event_id AND i.code = r.invite_code
                    WHERE FIND_IN_SET(CAST(r.event_id AS CHAR), %s) > 0
                      AND (%d = 0 OR r.event_id = %d)
                      AND (%s = '' OR r.attendance_status = %s)
                      AND (%s = '' OR i.distribution_mode = %s)
                      AND (%s = '' OR r.name LIKE %s OR r.phone LIKE %s OR r.guest_message LIKE %s OR r.invite_code LIKE %s OR g.name LIKE %s)
                      AND (%s = '' OR DATE(r.created_at) >= %s)
                      AND (%s = '' OR DATE(r.created_at) <= %s)
                    ORDER BY r.created_at DESC",
                    ARIWEVIN_DB::responses_table(),
                    ARIWEVIN_DB::events_table(),
                    ARIWEVIN_DB::guests_table(),
                    ARIWEVIN_DB::invites_table(),
                    $allowed_event_ids_csv,
                    $event_id,
                    $event_id,
                    $response_status,
                    $response_status,
                    $distribution_mode,
                    $distribution_mode,
                    $search,
                    $search_like,
                    $search_like,
                    $search_like,
                    $search_like,
                    $search_like,
                    $date_from,
                    $date_from,
                    $date_to,
                    $date_to
                ),
                ARRAY_A
            );
        }

        echo '<div class="wrap ariwevin-admin-wrap">';
        echo '<h1>' . esc_html__('Respuestas', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        $this->render_admin_tip(__('Consulta quién confirmó y quién falta', 'ariweb-event-invitations-rsvp'), __('Usa el filtro de evento para revisar una celebración específica. La opción “No ha contestado” muestra invitaciones activas que todavía no tienen respuesta.', 'ariweb-event-invitations-rsvp'));
        $this->render_responses_summary_cards($event_id ? [$event_id] : $allowed_event_ids);

        echo '<div class="ariwevin-panel">';
        echo '<form method="get" class="ariwevin-filter-grid">';
        $current_admin_page = $this->query_key('page', 'ariwevin-responses');
        echo '<input type="hidden" name="page" value="' . esc_attr($current_admin_page ?: 'ariwevin-responses') . '">';
        echo '<p><label><strong>' . esc_html__('Evento', 'ariweb-event-invitations-rsvp') . '</strong><br><select name="event_id"><option value="0">' . esc_html__('Todos los eventos', 'ariweb-event-invitations-rsvp') . '</option>';
        foreach ($events as $event) {
            echo '<option value="' . esc_attr((string) $event['id']) . '" ' . selected((int) $event_id, (int) $event['id'], false) . '>' . esc_html($event['name']) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><label><strong>' . esc_html__('Asistencia', 'ariweb-event-invitations-rsvp') . '</strong><br><select name="status">';
        echo '<option value="">' . esc_html__('Todas', 'ariweb-event-invitations-rsvp') . '</option>';
        echo '<option value="yes" ' . selected($status, 'yes', false) . '>' . esc_html__('Sí asistirá', 'ariweb-event-invitations-rsvp') . '</option>';
        echo '<option value="no" ' . selected($status, 'no', false) . '>' . esc_html__('No asistirá', 'ariweb-event-invitations-rsvp') . '</option>';
        echo '<option value="pending" ' . selected($status, 'pending', false) . '>' . esc_html__('No ha contestado', 'ariweb-event-invitations-rsvp') . '</option>';
        echo '</select></label></p>';
        echo '<p><label><strong>' . esc_html__('Tipo de enlace', 'ariweb-event-invitations-rsvp') . '</strong><br><select name="invite_type">';
        echo '<option value="">' . esc_html__('Todos', 'ariweb-event-invitations-rsvp') . '</option>';
        foreach (ARIWEVIN_Utils::distribution_modes() as $key => $label) {
            echo '<option value="' . esc_attr((string) $key) . '" ' . selected($invite_type, $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><label><strong>' . esc_html__('Buscar', 'ariweb-event-invitations-rsvp') . '</strong><br><input type="search" name="s" value="' . esc_attr($search) . '" placeholder="' . esc_attr__('Nombre, teléfono o código', 'ariweb-event-invitations-rsvp') . '"></label></p>';
        echo '<p><label><strong>' . esc_html__('Desde', 'ariweb-event-invitations-rsvp') . '</strong><br><input type="date" name="date_from" value="' . esc_attr($date_from) . '"></label></p>';
        echo '<p><label><strong>' . esc_html__('Hasta', 'ariweb-event-invitations-rsvp') . '</strong><br><input type="date" name="date_to" value="' . esc_attr($date_to) . '"></label></p>';
        echo '<p class="ariwevin-filter-actions">';
        submit_button(__('Aplicar filtros', 'ariweb-event-invitations-rsvp'), 'secondary', '', false);
        echo ' <a class="button" href="' . esc_url(admin_url('admin.php?page=ariwevin-responses')) . '">' . esc_html__('Limpiar', 'ariweb-event-invitations-rsvp') . '</a>';
        echo '</p>';
        echo '<p style="margin-top:10px;"><a class="button button-secondary" href="' . esc_url(wp_nonce_url(add_query_arg([
            'page'         => 'ariwevin-responses',
            'ariwevin_action'   => 'export_responses',
            'event_id'     => $event_id,
            'status'       => $status,
            's'            => $search,
            'date_from'    => $date_from,
            'date_to'      => $date_to,
            'invite_type'  => $invite_type,
        ], admin_url('admin.php')), 'ariwevin_export_responses')) . '">' . esc_html__('Exportar CSV', 'ariweb-event-invitations-rsvp') . '</a></p>';
        echo '</form></div>';

        echo '<div class="ariwevin-panel">';
        echo '<table class="widefat fixed striped ariwevin-table"><thead><tr>';
        echo '<th>' . esc_html__('Evento', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Nombre', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Invitado ligado', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Asistencia', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Asistentes', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Personas', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Teléfono', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Mensaje', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Código', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Tipo de enlace', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Fecha', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Acciones', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        if ($rows) {
            foreach ($rows as $row) {
                $delete_url = wp_nonce_url(admin_url('admin.php?page=ariwevin-responses&ariwevin_action=delete_response&id=' . (int) $row['id']), 'ariwevin_delete_response');
                echo '<tr>';
                echo '<td>' . esc_html($row['event_name'] ?? '—') . '</td>';
                echo '<td>' . esc_html($row['name']) . '</td>';
                echo '<td>' . esc_html($row['guest_name'] ?: '—') . '</td>';
                $attendance_label = __('No', 'ariweb-event-invitations-rsvp');
                if ('yes' === ($row['attendance_status'] ?? '')) {
                    $attendance_label = __('Sí', 'ariweb-event-invitations-rsvp');
                } elseif ('pending' === ($row['attendance_status'] ?? '')) {
                    $attendance_label = __('No ha contestado', 'ariweb-event-invitations-rsvp');
                }
                echo '<td>' . esc_html($attendance_label) . '</td>';
                echo '<td>' . esc_html((string) $row['guest_count']) . '</td>';
                echo '<td><span class="ariwevin-preline">' . esc_html($this->format_attendee_details($row['attendee_details'] ?? '')) . '</span></td>';
                echo '<td>' . esc_html($row['phone'] ?: '—') . '</td>';
                echo '<td><span class="ariwevin-preline">' . esc_html($row['guest_message'] ?: '—') . '</span></td>';
                echo '<td><code>' . esc_html($row['invite_code'] ?: '—') . '</code></td>';
                echo '<td>' . esc_html(! empty($row['distribution_mode']) ? (ARIWEVIN_Utils::distribution_modes()[ARIWEVIN_Utils::sanitize_distribution_mode($row['distribution_mode'])] ?? '—') : '—') . '</td>';
                echo '<td>' . esc_html(ARIWEVIN_Utils::format_datetime_human($row['created_at'])) . '</td>';
                if ('pending' === ($row['attendance_status'] ?? '') && ! empty($row['invite_id'])) {
                    $edit_invite_url = admin_url('admin.php?page=ariwevin-invites&event_id=' . (int) $row['event_id'] . '&edit=' . (int) $row['invite_id']);
                    echo '<td><a class="button button-small" href="' . esc_url($edit_invite_url) . '">' . esc_html__('Editar invitación', 'ariweb-event-invitations-rsvp') . '</a></td>';
                } else {
                    echo '<td><a class="button button-small button-link-delete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'' . esc_js(__('¿Eliminar esta respuesta?', 'ariweb-event-invitations-rsvp')) . '\');">' . esc_html__('Eliminar', 'ariweb-event-invitations-rsvp') . '</a></td>';
                }
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="12">' . esc_html__('Aún no hay respuestas registradas.', 'ariweb-event-invitations-rsvp') . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }


    public function render_help_page()
    {
        $events = $this->get_accessible_events(['id', 'name', 'slug', 'public_url']);

        echo '<div class="wrap ariwevin-admin-wrap">';
        echo '<h1>' . esc_html__('¿Dudas?', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        $this->render_admin_tip(__('Guía rápida del plugin', 'ariweb-event-invitations-rsvp'), __('Este apartado resume el flujo recomendado para crear un evento, colocar el formulario en una página, generar invitaciones y revisar respuestas sin entrar en detalles técnicos.', 'ariweb-event-invitations-rsvp'));

        echo '<div class="ariwevin-help-grid">';

        echo '<div class="ariwevin-panel ariwevin-help-card">';
        echo '<h2>' . esc_html__('1. Configura el evento', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<p>' . esc_html__('Entra a Eventos y crea la celebración. Ahí defines el nombre, fecha, cierre de confirmaciones, correos de aviso y el PDF base.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<p>' . esc_html__('El “Nombre corto del evento” sirve para que el plugin sepa a qué evento pertenece el formulario y para construir enlaces limpios.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '</div>';

        echo '<div class="ariwevin-panel ariwevin-help-card">';
        echo '<h2>' . esc_html__('2. Agrega el formulario a una página', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<p>' . esc_html__('Crea o edita una página de WordPress y pega uno de estos shortcodes donde quieras mostrar el formulario de confirmación:', 'ariweb-event-invitations-rsvp') . '</p>';
        $this->render_copy_code('[ariwevin_event_rsvp]', __('Formulario según el slug de la página', 'ariweb-event-invitations-rsvp'));
        $this->render_copy_code('[ariwevin_event_rsvp event="nombre-corto-del-evento"]', __('Formulario apuntando a un evento específico', 'ariweb-event-invitations-rsvp'));
        echo '<p class="description">' . esc_html__('Recomendado: usa event="..." para colocar el mismo formulario en varias páginas, páginas traducidas o landing pages con diferente slug.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '</div>';

        echo '<div class="ariwevin-panel ariwevin-help-card">';
        echo '<h2>' . esc_html__('3. Crea invitaciones', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<p>' . esc_html__('En Invitaciones eliges el evento, el tipo de invitación y el máximo de personas permitidas.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<ul class="ariwevin-help-list">';
        echo '<li><strong>' . esc_html__('Enlace único:', 'ariweb-event-invitations-rsvp') . '</strong> ' . esc_html__('ideal para una familia, pareja o grupo específico.', 'ariweb-event-invitations-rsvp') . '</li>';
        echo '<li><strong>' . esc_html__('Enlace general:', 'ariweb-event-invitations-rsvp') . '</strong> ' . esc_html__('sirve cuando muchas personas pueden usar el mismo enlace.', 'ariweb-event-invitations-rsvp') . '</li>';
        echo '<li><strong>' . esc_html__('Compartir:', 'ariweb-event-invitations-rsvp') . '</strong> ' . esc_html__('desde la tabla puedes abrir, copiar o enviar por WhatsApp la página de confirmación o el PDF.', 'ariweb-event-invitations-rsvp') . '</li>';
        echo '</ul>';
        echo '</div>';

        echo '<div class="ariwevin-panel ariwevin-help-card">';
        echo '<h2>' . esc_html__('4. Revisa respuestas', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<p>' . esc_html__('En Respuestas puedes filtrar por evento, por asistencia y por invitaciones que todavía no han contestado.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<p>' . esc_html__('El filtro de evento se recuerda para tu usuario, así cuando regreses al panel verás el último evento que estabas revisando.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '</div>';

        echo '<div class="ariwevin-panel ariwevin-help-card">';
        echo '<h2>' . esc_html__('5. Usuarios de boda', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<p>' . esc_html__('Esta sección permite crear usuarios con acceso limitado. Puedes asignarles solo ciertos eventos para que administren respuestas e invitaciones sin entrar a todo WordPress.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '</div>';

        echo '<div class="ariwevin-panel ariwevin-help-card">';
        echo '<h2>' . esc_html__('6. Ajustes', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<p>' . esc_html__('Aquí se configuran opciones generales: seguridad anti-spam, remitente de correos y si se eliminarán los datos al desinstalar.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<p class="description">' . esc_html__('Importante: no actives “Eliminar datos al desinstalar” si quieres conservar eventos, invitaciones y respuestas al quitar el plugin.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '</div>';

        echo '</div>';

        if ($events) {
            echo '<div class="ariwevin-panel ariwevin-panel-full ariwevin-help-shortcodes">';
            echo '<h2>' . esc_html__('Shortcodes de tus eventos', 'ariweb-event-invitations-rsvp') . '</h2>';
            echo '<p class="description">' . esc_html__('Copia el shortcode del evento y pégalo en cualquier página donde quieras mostrar el formulario, incluso en varias páginas si usas el atributo event.', 'ariweb-event-invitations-rsvp') . '</p>';
            echo '<table class="widefat fixed striped ariwevin-table"><thead><tr>';
            echo '<th>' . esc_html__('Evento', 'ariweb-event-invitations-rsvp') . '</th>';
            echo '<th>' . esc_html__('Nombre corto', 'ariweb-event-invitations-rsvp') . '</th>';
            echo '<th>' . esc_html__('Shortcode recomendado', 'ariweb-event-invitations-rsvp') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($events as $event) {
                $slug = sanitize_title($event['slug'] ?? '');
                $shortcode = $slug ? '[ariwevin_event_rsvp event="' . $slug . '"]' : '[ariwevin_event_rsvp]';
                echo '<tr>';
                echo '<td>' . esc_html($event['name'] ?? '—') . '</td>';
                echo '<td><code>' . esc_html($slug ?: '—') . '</code></td>';
                echo '<td>';
                $this->render_copy_code($shortcode, '');
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        }

        echo '</div>';
    }

    public function render_settings_page()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para ver esta página.', 'ariweb-event-invitations-rsvp'));
        }

        $settings = ARIWEVIN_Utils::get_settings();

        echo '<div class="wrap ariwevin-admin-wrap">';
        echo '<h1>' . esc_html__('Ajustes', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        $this->render_admin_tip(__('Ajustes generales del plugin', 'ariweb-event-invitations-rsvp'), __('Aquí se configuran datos globales como reCAPTCHA, remitente de correos y seguridad contra intentos repetidos. Si no usas reCAPTCHA, puedes dejar esas claves vacías.', 'ariweb-event-invitations-rsvp'));
        echo '<div class="ariwevin-grid"><div class="ariwevin-panel">';
        echo '<form method="post">';
        wp_nonce_field('ariwevin_save_settings');
        echo '<input type="hidden" name="ariwevin_action" value="save_settings">';
        echo '<h2>' . esc_html__('Idioma', 'ariweb-event-invitations-rsvp') . '</h2>';
        $language_options = ARIWEVIN_Utils::language_options(false);
        $this->field_select('form_language', __('Idioma predeterminado del formulario público', 'ariweb-event-invitations-rsvp'), $language_options, $settings['form_language'] ?? 'auto');
        echo '<p class="description">' . esc_html__('Elige el idioma global del formulario. Cada invitación también puede tener su propio idioma; si la invitación queda en predeterminado, usará este ajuste.', 'ariweb-event-invitations-rsvp') . '</p>';
        $this->field_select('admin_language', __('Idioma del administrador del plugin', 'ariweb-event-invitations-rsvp'), $language_options, $settings['admin_language'] ?? 'auto');
        echo '<p class="description">' . esc_html__('Controla el idioma de las pantallas internas del plugin en WordPress. En automático usa el idioma configurado en WordPress o el idioma activo del usuario.', 'ariweb-event-invitations-rsvp') . '</p>';
        echo '<hr>';
        echo '<h2>' . esc_html__('Seguridad y correos', 'ariweb-event-invitations-rsvp') . '</h2>';
        $this->field_text('recaptcha_site_key', __('Clave pública de reCAPTCHA', 'ariweb-event-invitations-rsvp'), $settings['recaptcha_site_key'] ?? '');
        $this->field_text('recaptcha_secret_key', __('Clave secreta de reCAPTCHA', 'ariweb-event-invitations-rsvp'), $settings['recaptcha_secret_key'] ?? '');
        $this->field_text('recaptcha_score_threshold', __('Nivel mínimo de seguridad de reCAPTCHA', 'ariweb-event-invitations-rsvp'), $settings['recaptcha_score_threshold'] ?? '0.5');
        $this->field_number('rate_limit_minutes', __('Minutos de espera entre intentos', 'ariweb-event-invitations-rsvp'), (int) ($settings['rate_limit_minutes'] ?? 30), 1, 1440);
        $this->field_text('honeypot_field_name', __('Nombre del campo oculto anti-spam', 'ariweb-event-invitations-rsvp'), $settings['honeypot_field_name'] ?? 'website_url_confirm');
        $this->field_checkbox('trust_proxy_headers', __('Confiar en IP real enviada por Cloudflare/proxy', 'ariweb-event-invitations-rsvp'), (int) ($settings['trust_proxy_headers'] ?? 0));
        echo '<p class="description">' . esc_html__('Actívalo solo si el sitio está detrás de Cloudflare o un proxy confiable. Si no estás seguro, déjalo desactivado.', 'ariweb-event-invitations-rsvp') . '</p>';
        $this->field_text('email_from_name', __('Nombre del remitente', 'ariweb-event-invitations-rsvp'), $settings['email_from_name'] ?? '');
        $this->field_text('email_from_address', __('Correo del remitente', 'ariweb-event-invitations-rsvp'), $settings['email_from_address'] ?? '');
        $this->field_checkbox('delete_data_on_uninstall', __('Eliminar tablas, opciones y metadatos del plugin al desinstalar', 'ariweb-event-invitations-rsvp'), (int) ($settings['delete_data_on_uninstall'] ?? 0));
        submit_button(__('Guardar ajustes', 'ariweb-event-invitations-rsvp'));
        echo '</form></div></div></div>';
    }

    public function render_event_users_page()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para ver esta página.', 'ariweb-event-invitations-rsvp'));
        }

        $events = $this->get_accessible_events(['id', 'name']);
        $edit_user_id = $this->query_absint('edit_user');
        $user_data = [
            'ID'              => 0,
            'user_login'      => '',
            'display_name'    => '',
            'user_email'      => '',
            'assigned_events' => [],
        ];

        if ($edit_user_id) {
            $user = get_user_by('id', $edit_user_id);
            if ($user && in_array('ariwevin_event_manager', (array) $user->roles, true)) {
                $user_data = [
                    'ID'              => (int) $user->ID,
                    'user_login'      => (string) $user->user_login,
                    'display_name'    => (string) $user->display_name,
                    'user_email'      => (string) $user->user_email,
                    'assigned_events' => ARIWEVIN_Utils::get_user_assigned_event_ids((int) $user->ID),
                ];
            }
        }

        $users = get_users([
            'role'    => 'ariwevin_event_manager',
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ]);

        echo '<div class="wrap ariwevin-admin-wrap">';
        echo '<h1>' . esc_html__('Usuarios de boda', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        $this->render_admin_tip(__('Accesos para administrar eventos', 'ariweb-event-invitations-rsvp'), __('Crea usuarios con acceso limitado para que puedan ver y administrar solo los eventos que les asignes, sin darles control completo del sitio.', 'ariweb-event-invitations-rsvp'));
        echo '<div class="ariwevin-grid">';

        echo '<div class="ariwevin-panel">';
        echo '<h2>' . esc_html($edit_user_id ? __('Editar usuario de boda', 'ariweb-event-invitations-rsvp') : __('Nuevo usuario de boda', 'ariweb-event-invitations-rsvp')) . '</h2>';
        echo '<form method="post">';
        wp_nonce_field('ariwevin_save_event_user');
        echo '<input type="hidden" name="ariwevin_action" value="save_event_user">';
        echo '<input type="hidden" name="user_id" value="' . esc_attr((string) $user_data['ID']) . '">';
        $this->field_text('event_user_display_name', __('Nombre para mostrar', 'ariweb-event-invitations-rsvp'), $user_data['display_name'], true);
        $this->field_text('event_user_email', __('Correo electrónico', 'ariweb-event-invitations-rsvp'), $user_data['user_email'], true);
        if (! $edit_user_id) {
            $this->field_text('event_user_login', __('Nombre de usuario', 'ariweb-event-invitations-rsvp'), $user_data['user_login'], true);
        } else {
            echo '<p><strong>' . esc_html__('Nombre de usuario', 'ariweb-event-invitations-rsvp') . ':</strong> <code>' . esc_html($user_data['user_login']) . '</code></p>';
        }
        echo '<p><label for="event_user_password"><strong>' . esc_html__('Contraseña', 'ariweb-event-invitations-rsvp') . '</strong></label><br>';
        echo '<input class="regular-text" type="password" name="event_user_password" id="event_user_password" ' . ($edit_user_id ? '' : 'required') . '></p>';
        echo '<p><label for="ariwevin_assigned_event_ids"><strong>' . esc_html__('Eventos asignados', 'ariweb-event-invitations-rsvp') . '</strong></label><br>';
        echo '<select id="ariwevin_assigned_event_ids" name="assigned_event_ids[]" multiple size="8" style="min-width:320px;max-width:100%;">';
        foreach ($events as $event) {
            echo '<option value="' . esc_attr((string) $event['id']) . '" ' . selected(in_array((int) $event['id'], array_map('intval', (array) $user_data['assigned_events']), true), true, false) . '>' . esc_html($event['name']) . '</option>';
        }
        echo '</select></p>';
        echo '<p class="description">' . esc_html__('Usa Ctrl o Cmd para seleccionar varios eventos.', 'ariweb-event-invitations-rsvp') . '</p>';
        submit_button($edit_user_id ? __('Guardar usuario', 'ariweb-event-invitations-rsvp') : __('Crear usuario', 'ariweb-event-invitations-rsvp'));
        echo '</form></div>';

        echo '<div class="ariwevin-panel">';
        echo '<h2>' . esc_html__('Usuarios con acceso', 'ariweb-event-invitations-rsvp') . '</h2>';
        echo '<table class="widefat fixed striped ariwevin-table"><thead><tr>';
        echo '<th>' . esc_html__('Usuario', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Correo', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Eventos asignados', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '<th>' . esc_html__('Acciones', 'ariweb-event-invitations-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        if ($users) {
            foreach ($users as $user) {
                $assigned_ids = ARIWEVIN_Utils::get_user_assigned_event_ids((int) $user->ID);
                $assigned_names = [];
                foreach ($events as $event) {
                    if (in_array((int) $event['id'], $assigned_ids, true)) {
                        $assigned_names[] = $event['name'];
                    }
                }
                $edit_url = admin_url('admin.php?page=ariwevin-event-users&edit_user=' . (int) $user->ID);
                $revoke_url = wp_nonce_url(admin_url('admin.php?page=ariwevin-event-users&ariwevin_action=revoke_event_user&user_id=' . (int) $user->ID), 'ariwevin_revoke_event_user');
                echo '<tr>';
                echo '<td>' . esc_html($user->display_name) . '<br><span class="description">' . esc_html($user->user_login) . '</span></td>';
                echo '<td>' . esc_html($user->user_email) . '</td>';
                echo '<td>' . esc_html($assigned_names ? implode(', ', $assigned_names) : __('Sin eventos asignados', 'ariweb-event-invitations-rsvp')) . '</td>';
                echo '<td><a class="button button-small" href="' . esc_url($edit_url) . '">' . esc_html__('Editar', 'ariweb-event-invitations-rsvp') . '</a> <a class="button button-small button-link-delete" href="' . esc_url($revoke_url) . '" onclick="return confirm(\'' . esc_js(__('¿Revocar el acceso de este usuario de boda?', 'ariweb-event-invitations-rsvp')) . '\');">' . esc_html__('Revocar acceso', 'ariweb-event-invitations-rsvp') . '</a></td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="4">' . esc_html__('Todavía no hay usuarios de boda configurados.', 'ariweb-event-invitations-rsvp') . '</td></tr>';
        }
        echo '</tbody></table></div></div></div>';
    }

    protected function save_event()
    {
        check_admin_referer('ariwevin_save_event');
        global $wpdb;

        $table = ARIWEVIN_DB::events_table();
        $id = $this->post_absint('id');

        if ($id && ! $this->current_user_can_access_event($id)) {
            $this->redirect_notice('ariwevin-events', 'error', __('No tienes permisos para editar ese evento.', 'ariweb-event-invitations-rsvp'));
        }
        if (! $id && ! current_user_can('manage_options')) {
            $this->redirect_notice('ariwevin-events', 'error', __('Solo un administrador puede crear eventos nuevos.', 'ariweb-event-invitations-rsvp'));
        }

        $name = $this->post_text('name');
        $slug = ARIWEVIN_Utils::normalize_slug($this->post_text('slug'));
        if (! $name || ! $slug) {
            $this->redirect_notice('ariwevin-events', 'error', __('El nombre y el slug son obligatorios.', 'ariweb-event-invitations-rsvp'));
        }

        $existing = $id ? $wpdb->get_row($wpdb->prepare('SELECT id, name, slug, public_url, description, event_date, cutoff_datetime, close_days_before, notification_emails, default_max_guests, default_pdf_attachment_id, require_invite_code, show_phone_field, show_message_field, is_active, success_message, assigned_user_ids, created_at, updated_at FROM %i WHERE id = %d', $table, $id), ARRAY_A) : null;
        $previous_pdf_attachment_id = ! empty($existing['default_pdf_attachment_id']) ? (int) $existing['default_pdf_attachment_id'] : 0;
        $pdf_attachment_id = $previous_pdf_attachment_id;
        $new_uploaded_event_pdf_id = 0;
        $pdf_changed = false;
        if ($this->post_bool('remove_default_event_pdf')) {
            $pdf_attachment_id = 0;
            $pdf_changed = (bool) $previous_pdf_attachment_id;
        }
        $upload_result = $this->handle_pdf_upload('default_event_pdf');
        if (is_wp_error($upload_result)) {
            $this->redirect_notice('ariwevin-events', 'error', $upload_result->get_error_message());
        }
        if ($upload_result) {
            $pdf_attachment_id = (int) $upload_result;
            $new_uploaded_event_pdf_id = $pdf_attachment_id;
            $pdf_changed = ($previous_pdf_attachment_id !== $pdf_attachment_id);
        }

        $data = [
            'name'                      => $name,
            'slug'                      => $slug,
            'public_url'                => ARIWEVIN_Utils::normalize_public_url($this->post_text('public_url')),
            'description'               => $this->post_textarea('description'),
            'event_date'                => $this->clean_datetime($this->post_text('event_date')),
            'cutoff_datetime'           => $this->clean_datetime($this->post_text('cutoff_datetime')),
            'close_days_before'         => max(0, $this->post_absint('close_days_before', 7)),
            'notification_emails'       => implode(', ', ARIWEVIN_Utils::clean_emails($this->post_textarea('notification_emails'))),
            'default_max_guests'        => max(1, $this->post_absint('default_max_guests', 1)),
            'default_pdf_attachment_id' => $pdf_attachment_id ?: null,
            'require_invite_code'       => $this->post_bool('require_invite_code') ? 1 : 0,
            'show_phone_field'          => $this->post_bool('show_phone_field') ? 1 : 0,
            'show_message_field'        => $this->post_bool('show_message_field') ? 1 : 0,
            'is_active'                 => $this->post_bool('is_active') ? 1 : 0,
            'success_message'           => $this->post_textarea('success_message'),
            'updated_at'                => ARIWEVIN_Utils::now_mysql(),
        ];

        if ($id) {
            $result = $wpdb->update($table, $data, ['id' => $id]);
            $message = __('Evento actualizado correctamente.', 'ariweb-event-invitations-rsvp');
        } else {
            $data['created_at'] = ARIWEVIN_Utils::now_mysql();
            $result = $wpdb->insert($table, $data);
            $message = __('Evento creado correctamente.', 'ariweb-event-invitations-rsvp');
        }

        if (false === $result) {
            $this->maybe_delete_unused_pdf_attachment($new_uploaded_event_pdf_id);
            $this->redirect_notice('ariwevin-events', 'error', __('No fue posible guardar el evento. Revisa si el slug ya existe.', 'ariweb-event-invitations-rsvp'));
        }

        $saved_event_id = $id ?: (int) $wpdb->insert_id;
        if ($saved_event_id && $pdf_attachment_id && $this->post_bool('apply_default_pdf_to_invites')) {
            $updated_invites = $this->force_event_pdf_for_invites($saved_event_id);
            if ($updated_invites > 0) {
                /* translators: 1: original save message, 2: number of invitations updated to use the event base PDF. */
                $message = sprintf(__('%1$s Invitaciones actualizadas con el PDF base: %2$d.', 'ariweb-event-invitations-rsvp'), $message, $updated_invites);
            }
        }

        if ($pdf_changed) {
            $this->maybe_delete_unused_pdf_attachment($previous_pdf_attachment_id);
            $this->clear_pdf_cache();
        }

        $this->redirect_notice('ariwevin-events', 'success', $message);
    }

    protected function apply_event_pdf_to_invites()
    {
        check_admin_referer('ariwevin_apply_event_pdf_to_invites');

        $event_id = $this->query_absint('id');
        $event = $this->get_event($event_id);
        if (! $event || empty($event['default_pdf_attachment_id'])) {
            $this->redirect_notice('ariwevin-events', 'error', __('Este evento no tiene un PDF base para aplicar.', 'ariweb-event-invitations-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-events', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        $updated = $this->force_event_pdf_for_invites($event_id);
        $this->clear_pdf_cache();

        $this->redirect_notice(
            'ariwevin-events&edit=' . $event_id,
            'success',
            sprintf(
                /* translators: %d: number of invitations updated to use the event base PDF. */
                __('PDF base aplicado correctamente. Invitaciones actualizadas: %d.', 'ariweb-event-invitations-rsvp'),
                $updated
            )
        );
    }

    protected function delete_event()
    {
        check_admin_referer('ariwevin_delete_event');
        if (! current_user_can('manage_options')) {
            $this->redirect_notice('ariwevin-events', 'error', __('Solo un administrador puede eliminar eventos.', 'ariweb-event-invitations-rsvp'));
        }

        global $wpdb;
        $id = $this->query_absint('id');
        if ($id) {
            $event = $this->get_event($id);
            $default_pdf_id = ! empty($event['default_pdf_attachment_id']) ? (int) $event['default_pdf_attachment_id'] : 0;
            $wpdb->delete(ARIWEVIN_DB::events_table(), ['id' => $id]);
            $this->maybe_delete_unused_pdf_attachment($default_pdf_id);
            $this->clear_pdf_cache();
        }
        $this->redirect_notice('ariwevin-events', 'success', __('Evento eliminado.', 'ariweb-event-invitations-rsvp'));
    }

    protected function save_invite()
    {
        check_admin_referer('ariwevin_save_invite');
        global $wpdb;

        $table = ARIWEVIN_DB::invites_table();
        $id = $this->post_absint('id');
        $event_id = $this->post_absint('event_id');
        $event = $this->get_event($event_id);
        if (! $event) {
            $this->redirect_notice('ariwevin-invites', 'error', __('Debes seleccionar un evento válido.', 'ariweb-event-invitations-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        $existing = $id ? $wpdb->get_row($wpdb->prepare('SELECT id, event_id, code, access_token, link_style, distribution_mode, usage_mode, form_language, label, max_guests, show_assigned_guests, pdf_source, pdf_attachment_id, notes, is_active, created_at, updated_at FROM %i WHERE id = %d', $table, $id), ARRAY_A) : null;
        $code = strtoupper($this->post_text('code'));
        if (! $code) {
            $code = $this->generate_unique_code($event_id, $event['slug'] ?? 'INV');
        }

        // Se conserva el token al editar para no romper enlaces seguros ya compartidos.
        $access_token = ! empty($existing['access_token']) ? (string) $existing['access_token'] : ARIWEVIN_Utils::generate_token(32);

        $existing_pdf_source = ARIWEVIN_Utils::sanitize_pdf_source($existing['pdf_source'] ?? 'specific');
        $previous_specific_pdf_attachment_id = ('specific' === $existing_pdf_source && ! empty($existing['pdf_attachment_id'])) ? (int) $existing['pdf_attachment_id'] : 0;
        $pdf_attachment_id = $previous_specific_pdf_attachment_id;
        $pdf_source = $pdf_attachment_id ? 'specific' : 'none';
        $event_default_pdf_id = ! empty($event['default_pdf_attachment_id']) ? (int) $event['default_pdf_attachment_id'] : 0;
        $new_uploaded_invite_pdf_id = 0;
        $use_event_default_pdf = $this->post_bool('use_event_default_pdf') && $event_default_pdf_id;

        if ($use_event_default_pdf) {
            $pdf_source = 'event';
            $pdf_attachment_id = 0;
        } else {
            if ($this->post_bool('remove_pdf')) {
                $pdf_source = 'none';
                $pdf_attachment_id = 0;
            }
            $upload_result = $this->handle_pdf_upload('invite_pdf');
            if (is_wp_error($upload_result)) {
                $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'error', $upload_result->get_error_message());
            }
            if ($upload_result) {
                $pdf_source = 'specific';
                $pdf_attachment_id = (int) $upload_result;
                $new_uploaded_invite_pdf_id = $pdf_attachment_id;
            }
        }

        $distribution_mode = ARIWEVIN_Utils::sanitize_distribution_mode($this->post_key('distribution_mode', 'individual'));

        $data = [
            'event_id'          => $event_id,
            'code'              => $code,
            'access_token'      => $access_token,
            'link_style'        => ARIWEVIN_Utils::sanitize_link_style($this->post_key('link_style', 'short'), 'short'),
            'distribution_mode' => $distribution_mode,
            'usage_mode'        => ARIWEVIN_Utils::sanitize_usage_mode($this->post_key('usage_mode', 'reusable')),
            'form_language'     => ARIWEVIN_Utils::sanitize_language_setting($this->post_text('form_language', 'auto')),
            'label'             => $this->post_text('label'),
            'max_guests'        => max(1, $this->post_absint('max_guests', 1)),
            'show_assigned_guests' => ('individual' === $distribution_mode && $this->post_bool('show_assigned_guests')) ? 1 : 0,
            'pdf_source'        => $pdf_source,
            'pdf_attachment_id' => $pdf_attachment_id ?: null,
            'notes'             => $this->post_textarea('notes'),
            'is_active'         => $this->post_bool('is_active') ? 1 : 0,
            'updated_at'        => ARIWEVIN_Utils::now_mysql(),
        ];

        if ($id) {
            $result = $wpdb->update($table, $data, ['id' => $id]);
            $message = __('Invitación actualizada correctamente.', 'ariweb-event-invitations-rsvp');
        } else {
            $data['created_at'] = ARIWEVIN_Utils::now_mysql();
            $result = $wpdb->insert($table, $data);
            $message = __('Invitación creada correctamente.', 'ariweb-event-invitations-rsvp');
        }

        if (false === $result) {
            $this->maybe_delete_unused_pdf_attachment($new_uploaded_invite_pdf_id);
            $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'error', __('No fue posible guardar la invitación. Revisa si el código ya existe dentro del mismo evento.', 'ariweb-event-invitations-rsvp'));
        }

        $saved_invite_id = $id ?: (int) $wpdb->insert_id;
        $this->sync_invite_roster($event_id, $saved_invite_id, (int) $data['max_guests'], $data['distribution_mode']);

        $new_specific_pdf_attachment_id = ('specific' === $data['pdf_source'] && ! empty($data['pdf_attachment_id'])) ? (int) $data['pdf_attachment_id'] : 0;
        if ($previous_specific_pdf_attachment_id && $previous_specific_pdf_attachment_id !== $new_specific_pdf_attachment_id) {
            $this->maybe_delete_unused_pdf_attachment($previous_specific_pdf_attachment_id);
        }
        if ($previous_specific_pdf_attachment_id !== $new_specific_pdf_attachment_id || 'event' === $data['pdf_source']) {
            $this->clear_pdf_cache();
        }

        $this->redirect_notice('ariwevin-invites&event_id=' . $event_id . '#ariwevin-invites-list', 'success', $message);
    }

    protected function delete_invite()
    {
        check_admin_referer('ariwevin_delete_invite');
        global $wpdb;
        $id = $this->query_absint('id');
        $event_id = $this->query_absint('event_id');
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }
        if ($id) {
            $invite = $wpdb->get_row($wpdb->prepare('SELECT pdf_source, pdf_attachment_id FROM %i WHERE id = %d', ARIWEVIN_DB::invites_table(), $id), ARRAY_A);
            $specific_pdf_id = (! empty($invite['pdf_attachment_id']) && 'specific' === ARIWEVIN_Utils::sanitize_pdf_source($invite['pdf_source'] ?? 'none')) ? (int) $invite['pdf_attachment_id'] : 0;
            $wpdb->delete(ARIWEVIN_DB::invites_table(), ['id' => $id]);
            $this->maybe_delete_unused_pdf_attachment($specific_pdf_id);
            $this->clear_pdf_cache();
        }
        $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'success', __('Enlace eliminado.', 'ariweb-event-invitations-rsvp'));
    }

    protected function delete_invites_bulk()
    {
        check_admin_referer('ariwevin_delete_invites_bulk');
        global $wpdb;

        $event_id = $this->post_absint('event_id');
        $ids = array_map('absint', $this->post_array('invite_ids'));
        $ids = array_values(array_filter($ids));

        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }
        if (! $ids) {
            $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'error', __('No seleccionaste ningún enlace para eliminar.', 'ariweb-event-invitations-rsvp'));
        }

        $specific_pdf_ids = [];
        foreach ($ids as $id) {
            $invite = $wpdb->get_row($wpdb->prepare('SELECT pdf_source, pdf_attachment_id FROM %i WHERE id = %d', ARIWEVIN_DB::invites_table(), (int) $id), ARRAY_A);
            if (! empty($invite['pdf_attachment_id']) && 'specific' === ARIWEVIN_Utils::sanitize_pdf_source($invite['pdf_source'] ?? 'none')) {
                $specific_pdf_ids[] = (int) $invite['pdf_attachment_id'];
            }
            $wpdb->delete(ARIWEVIN_DB::invites_table(), ['id' => (int) $id], ['%d']);
        }
        foreach (array_unique($specific_pdf_ids) as $specific_pdf_id) {
            $this->maybe_delete_unused_pdf_attachment((int) $specific_pdf_id);
        }
        if (! empty($specific_pdf_ids)) {
            $this->clear_pdf_cache();
        }

        $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'success', __('Los enlaces seleccionados fueron eliminados.', 'ariweb-event-invitations-rsvp'));
    }

    protected function force_event_pdf_for_invites($event_id)
    {
        global $wpdb;

        $event_id = absint($event_id);
        if (! $event_id) {
            return 0;
        }

        $specific_pdf_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT pdf_attachment_id FROM %i WHERE event_id = %d AND pdf_source = 'specific' AND pdf_attachment_id IS NOT NULL AND pdf_attachment_id > 0",
                ARIWEVIN_DB::invites_table(),
                $event_id
            )
        );

        $result = $wpdb->update(
            ARIWEVIN_DB::invites_table(),
            [
                'pdf_source'        => 'event',
                'pdf_attachment_id' => null,
                'updated_at'        => ARIWEVIN_Utils::now_mysql(),
            ],
            ['event_id' => $event_id]
        );

        foreach ((array) $specific_pdf_ids as $attachment_id) {
            $this->maybe_delete_unused_pdf_attachment((int) $attachment_id);
        }

        $this->clear_pdf_cache();

        return false === $result ? 0 : (int) $result;
    }

    protected function maybe_delete_unused_pdf_attachment($attachment_id)
    {
        global $wpdb;

        $attachment_id = absint($attachment_id);
        if (! $attachment_id) {
            return false;
        }

        $event_refs = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE default_pdf_attachment_id = %d', ARIWEVIN_DB::events_table(), $attachment_id));
        $invite_refs = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE pdf_attachment_id = %d', ARIWEVIN_DB::invites_table(), $attachment_id));
        if ($event_refs > 0 || $invite_refs > 0) {
            return false;
        }

        $file_path = get_attached_file($attachment_id);
        $mime_type = get_post_mime_type($attachment_id);
        $extension = $file_path ? strtolower(pathinfo((string) $file_path, PATHINFO_EXTENSION)) : '';
        if ('application/pdf' !== $mime_type && 'pdf' !== $extension) {
            return false;
        }

        /**
         * Filters whether an unused PDF attachment uploaded through the RSVP workflow can be deleted.
         *
         * @param bool $delete Whether to delete the unused PDF attachment.
         * @param int  $attachment_id Attachment ID.
         */
        $should_delete = apply_filters('ariwevin_delete_unused_pdf_attachment', true, $attachment_id);
        if (! $should_delete) {
            return false;
        }

        return (bool) wp_delete_attachment($attachment_id, true);
    }

    protected function clear_pdf_cache()
    {
        $upload_dir = wp_upload_dir();
        if (empty($upload_dir['basedir'])) {
            return;
        }

        $cache_dir = trailingslashit($upload_dir['basedir']) . 'ariwevin-pdf-cache/';
        if (! is_dir($cache_dir)) {
            return;
        }

        foreach ((array) glob($cache_dir . '*.pdf') as $file) {
            if (is_string($file) && is_file($file)) {
                wp_delete_file($file);
            }
        }
    }

    protected function import_invites()
    {
        check_admin_referer('ariwevin_import_invites');
        global $wpdb;

        $event_id = $this->post_absint('event_id');
        $event = $this->get_event($event_id);
        if (! $event) {
            $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'error', __('Selecciona un evento válido.', 'ariweb-event-invitations-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        $rows = $this->get_uploaded_csv_rows('csv_file');
        if (is_wp_error($rows)) {
            $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'error', $rows->get_error_message());
        }

        $processed = 0;
        foreach ($rows as $item) {
            $code = strtoupper(sanitize_text_field($item['code'] ?? ''));
            if (! $code) {
                $code = $this->generate_unique_code($event_id, $event['slug'] ?? 'INV');
            }

            $data = [
                'event_id'          => $event_id,
                'code'              => $code,
                'access_token'      => ARIWEVIN_Utils::generate_token(32),
                'link_style'        => ARIWEVIN_Utils::sanitize_link_style($item['link_style'] ?? 'short', 'short'),
                'distribution_mode' => ARIWEVIN_Utils::sanitize_distribution_mode($item['distribution_mode'] ?? 'individual'),
                'usage_mode'        => ARIWEVIN_Utils::sanitize_usage_mode($item['usage_mode'] ?? 'reusable'),
                'label'             => sanitize_text_field($item['label'] ?? ''),
                'max_guests'        => max(1, absint($item['max_guests'] ?? 1)),
                'notes'             => sanitize_textarea_field($item['notes'] ?? ''),
                'is_active'         => isset($item['is_active']) ? (int) ((string) $item['is_active'] !== '0') : 1,
                'updated_at'        => ARIWEVIN_Utils::now_mysql(),
            ];

            if ($this->post_bool('import_use_event_default_pdf') && ! empty($event['default_pdf_attachment_id'])) {
                $data['pdf_source'] = 'event';
                $data['pdf_attachment_id'] = null;
            } else {
                $data['pdf_source'] = 'none';
                $data['pdf_attachment_id'] = null;
            }

            $existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE event_id = %d AND code = %s', ARIWEVIN_DB::invites_table(), $event_id, $code));
            if ($existing) {
                $current = $wpdb->get_row($wpdb->prepare('SELECT access_token, pdf_source, pdf_attachment_id, link_style FROM %i WHERE id = %d', ARIWEVIN_DB::invites_table(), (int) $existing), ARRAY_A);
                $data['access_token'] = ! empty($current['access_token']) ? $current['access_token'] : $data['access_token'];
                if (empty($item['link_style']) && ! empty($current['link_style'])) {
                    $data['link_style'] = ARIWEVIN_Utils::sanitize_link_style($current['link_style'], 'secure');
                }
                if ('none' === $data['pdf_source'] && ! empty($current['pdf_source'])) {
                    $data['pdf_source'] = ARIWEVIN_Utils::sanitize_pdf_source($current['pdf_source']);
                    $data['pdf_attachment_id'] = ('specific' === $data['pdf_source'] && ! empty($current['pdf_attachment_id'])) ? (int) $current['pdf_attachment_id'] : null;
                }
                $wpdb->update(ARIWEVIN_DB::invites_table(), $data, ['id' => (int) $existing]);
            } else {
                $data['created_at'] = ARIWEVIN_Utils::now_mysql();
                $wpdb->insert(ARIWEVIN_DB::invites_table(), $data);
            }
            $processed++;
        }

        /* translators: %d: number of invite rows processed from the CSV import. */
        $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'success', sprintf(__('Importación completada. Registros procesados: %d', 'ariweb-event-invitations-rsvp'), $processed));
    }

    protected function generate_invites()
    {
        check_admin_referer('ariwevin_generate_invites');
        global $wpdb;

        $event_id = $this->post_absint('event_id');
        $event = $this->get_event($event_id);
        if (! $event) {
            $this->redirect_notice('ariwevin-invites', 'error', __('Debes seleccionar un evento válido.', 'ariweb-event-invitations-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        $quantity = max(1, min(500, $this->post_absint('batch_quantity', 1)));
        $max_guests = max(1, $this->post_absint('batch_max_guests', 1));
        $distribution_mode = ARIWEVIN_Utils::sanitize_distribution_mode($this->post_key('batch_distribution_mode', 'individual'));
        $usage_mode = ARIWEVIN_Utils::sanitize_usage_mode($this->post_key('batch_usage_mode', 'reusable'));
        $link_style = ARIWEVIN_Utils::sanitize_link_style($this->post_key('batch_link_style', 'short'), 'short');
        $prefix = $this->post_text('batch_prefix');
        if (! $prefix) {
            $prefix = (string) ($event['slug'] ?? 'INV');
        }

        $created = 0;
        for ($i = 1; $i <= $quantity; $i++) {
            $wpdb->insert(ARIWEVIN_DB::invites_table(), [
                'event_id'          => $event_id,
                'code'              => $this->generate_unique_code($event_id, $prefix),
                'access_token'      => ARIWEVIN_Utils::generate_token(32),
                'link_style'        => $link_style,
                'distribution_mode' => $distribution_mode,
                'usage_mode'        => $usage_mode,
                'label'             => sanitize_text_field($prefix . ' ' . $i),
                'max_guests'        => $max_guests,
                'pdf_source'        => ($this->post_bool('batch_use_event_default_pdf') && ! empty($event['default_pdf_attachment_id'])) ? 'event' : 'none',
                'pdf_attachment_id' => null,
                'notes'             => '',
                'is_active'         => 1,
                'created_at'        => ARIWEVIN_Utils::now_mysql(),
                'updated_at'        => ARIWEVIN_Utils::now_mysql(),
            ]);
            $created++;
        }

        /* translators: %d: number of invites generated automatically. */
        $this->redirect_notice('ariwevin-invites&event_id=' . $event_id, 'success', sprintf(__('Se generaron %d invitaciones automáticamente.', 'ariweb-event-invitations-rsvp'), $created));
    }

    protected function save_guest()
    {
        check_admin_referer('ariwevin_save_guest');
        global $wpdb;

        $table = ARIWEVIN_DB::guests_table();
        $id = $this->post_absint('id');
        $event_id = $this->post_absint('event_id');
        if ($event_id && ! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }
        $name = $this->post_text('guest_name');
        if (! $event_id || ! $name) {
            $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'error', __('El evento y el nombre del invitado son obligatorios.', 'ariweb-event-invitations-rsvp'));
        }

        $existing = $id ? $wpdb->get_row($wpdb->prepare('SELECT id, event_id, invite_id, is_invite_slot, slot_index, name, email, phone, invitation_sent, sent_at, response_status, responded_at, notes, created_at, updated_at FROM %i WHERE id = %d', $table, $id), ARRAY_A) : null;
        $sent = $this->post_bool('invitation_sent') ? 1 : 0;
        $sent_at = $sent ? (! empty($existing['sent_at']) ? $existing['sent_at'] : ARIWEVIN_Utils::now_mysql()) : null;

        $data = [
            'event_id'        => $event_id,
            'invite_id'       => max(0, $this->post_absint('invite_id')) ?: null,
            'name'            => $name,
            'email'           => $this->post_email('guest_email'),
            'phone'           => $this->post_text('guest_phone'),
            'invitation_sent' => $sent,
            'sent_at'         => $sent_at,
            'notes'           => $this->post_textarea('guest_notes'),
            'updated_at'      => ARIWEVIN_Utils::now_mysql(),
        ];

        if ($id) {
            $result = $wpdb->update($table, $data, ['id' => $id]);
            $message = __('Invitado actualizado correctamente.', 'ariweb-event-invitations-rsvp');
        } else {
            $data['created_at'] = ARIWEVIN_Utils::now_mysql();
            $result = $wpdb->insert($table, $data);
            $message = __('Invitado creado correctamente.', 'ariweb-event-invitations-rsvp');
        }

        if (false === $result) {
            $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'error', __('No fue posible guardar el invitado.', 'ariweb-event-invitations-rsvp'));
        }

        $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'success', $message);
    }

    protected function delete_guest()
    {
        check_admin_referer('ariwevin_delete_guest');
        global $wpdb;
        $id = $this->query_absint('id');
        $event_id = $this->query_absint('event_id');
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }
        if ($id) {
            $wpdb->delete(ARIWEVIN_DB::guests_table(), ['id' => $id]);
        }
        $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'success', __('Invitado eliminado.', 'ariweb-event-invitations-rsvp'));
    }

    protected function toggle_guest_sent()
    {
        check_admin_referer('ariwevin_toggle_guest_sent');
        global $wpdb;
        $id = $this->query_absint('id');
        $event_id = $this->query_absint('event_id');
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }
        if ($id) {
            $guest = $wpdb->get_row($wpdb->prepare('SELECT invitation_sent FROM %i WHERE id = %d', ARIWEVIN_DB::guests_table(), $id), ARRAY_A);
            if ($guest) {
                $new = empty($guest['invitation_sent']) ? 1 : 0;
                $wpdb->update(ARIWEVIN_DB::guests_table(), [
                    'invitation_sent' => $new,
                    'sent_at'         => $new ? ARIWEVIN_Utils::now_mysql() : null,
                    'updated_at'      => ARIWEVIN_Utils::now_mysql(),
                ], ['id' => $id]);
            }
        }
        $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'success', __('Estado de envío actualizado.', 'ariweb-event-invitations-rsvp'));
    }

    protected function import_guests()
    {
        check_admin_referer('ariwevin_import_guests');
        global $wpdb;

        $event_id = $this->post_absint('event_id');
        if (! $event_id) {
            $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'error', __('Selecciona un evento válido.', 'ariweb-event-invitations-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        $bulk_invite_id = max(0, $this->post_absint('bulk_invite_id'));
        $rows = $this->get_uploaded_csv_rows('csv_file');
        if (is_wp_error($rows)) {
            $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'error', $rows->get_error_message());
        }

        $processed = 0;
        foreach ($rows as $item) {
            $name = sanitize_text_field($item['name'] ?? $item['full_name'] ?? '');
            if (! $name) {
                continue;
            }

            $invite_id = $bulk_invite_id;
            if (! $invite_id && ! empty($item['invite_code'])) {
                $invite_id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE event_id = %d AND code = %s', ARIWEVIN_DB::invites_table(), $event_id, strtoupper(sanitize_text_field($item['invite_code']))));
            }

            $sent_status = isset($item['sent_status']) ? (int) ((string) $item['sent_status'] === '1' || strtolower((string) $item['sent_status']) === 'sent') : 0;
            $wpdb->insert(ARIWEVIN_DB::guests_table(), [
                'event_id'        => $event_id,
                'invite_id'       => $invite_id ?: null,
                'name'            => $name,
                'email'           => sanitize_email($item['email'] ?? ''),
                'phone'           => sanitize_text_field($item['phone'] ?? ''),
                'invitation_sent' => $sent_status,
                'sent_at'         => $sent_status ? ARIWEVIN_Utils::now_mysql() : null,
                'notes'           => sanitize_textarea_field($item['notes'] ?? ''),
                'created_at'      => ARIWEVIN_Utils::now_mysql(),
                'updated_at'      => ARIWEVIN_Utils::now_mysql(),
            ]);
            $processed++;
        }

        /* translators: %d: number of guest rows processed from the CSV import. */
        $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'success', sprintf(__('Importación completada. Invitados procesados: %d', 'ariweb-event-invitations-rsvp'), $processed));
    }

    protected function generate_guest_invites()
    {
        check_admin_referer('ariwevin_generate_guest_invites');
        global $wpdb;

        $event_id = $this->post_absint('event_id');
        $event = $this->get_event($event_id);
        if (! $event) {
            $this->redirect_notice('ariwevin-guests', 'error', __('Debes seleccionar un evento válido.', 'ariweb-event-invitations-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        $prefix = $this->post_text('guest_invite_prefix');
        if (! $prefix) {
            $prefix = (string) ($event['slug'] ?? 'INV');
        }
        $max_guests = max(1, $this->post_absint('guest_invite_max_guests', 1));
        $usage_mode = ARIWEVIN_Utils::sanitize_usage_mode($this->post_key('guest_invite_usage_mode', 'reusable'));
        $link_style = ARIWEVIN_Utils::sanitize_link_style($this->post_key('guest_invite_link_style', 'short'), 'short');

        $guests = $wpdb->get_results($wpdb->prepare('SELECT id, event_id, invite_id, is_invite_slot, slot_index, name, email, phone, invitation_sent, sent_at, response_status, responded_at, notes, created_at, updated_at FROM %i WHERE event_id = %d AND (invite_id IS NULL OR invite_id = 0)', ARIWEVIN_DB::guests_table(), $event_id), ARRAY_A);
        $created = 0;
        foreach ($guests as $guest) {
            $invite_data = [
                'event_id'          => $event_id,
                'code'              => $this->generate_unique_code($event_id, $prefix),
                'access_token'      => ARIWEVIN_Utils::generate_token(32),
                'link_style'        => $link_style,
                'distribution_mode' => 'individual',
                'usage_mode'        => $usage_mode,
                'label'             => sanitize_text_field($guest['name']),
                'max_guests'        => $max_guests,
                'pdf_source'        => ! empty($event['default_pdf_attachment_id']) ? 'event' : 'none',
                'pdf_attachment_id' => null,
                'notes'             => sanitize_textarea_field('Generada automáticamente para invitado #' . (int) $guest['id']),
                'is_active'         => 1,
                'created_at'        => ARIWEVIN_Utils::now_mysql(),
                'updated_at'        => ARIWEVIN_Utils::now_mysql(),
            ];

            $inserted = $wpdb->insert(ARIWEVIN_DB::invites_table(), $invite_data);
            if (false !== $inserted) {
                $invite_id = (int) $wpdb->insert_id;
                $wpdb->update(ARIWEVIN_DB::guests_table(), [
                    'invite_id'  => $invite_id,
                    'updated_at' => ARIWEVIN_Utils::now_mysql(),
                ], ['id' => (int) $guest['id']]);
                $created++;
            }
        }

        /* translators: %d: number of secure invite links generated for unassigned guests. */
        $this->redirect_notice('ariwevin-guests&event_id=' . $event_id, 'success', sprintf(__('Se generaron %d invitaciones seguras para invitados sin asignación.', 'ariweb-event-invitations-rsvp'), $created));
    }

    protected function save_settings()
    {
        check_admin_referer('ariwevin_save_settings');
        $settings = [
            'recaptcha_site_key'        => $this->post_text('recaptcha_site_key'),
            'recaptcha_secret_key'      => $this->post_text('recaptcha_secret_key'),
            'recaptcha_score_threshold' => $this->post_text('recaptcha_score_threshold', '0.5'),
            'rate_limit_minutes'        => max(1, $this->post_absint('rate_limit_minutes', 30)),
            'form_language'             => ARIWEVIN_Utils::sanitize_language_setting($this->post_text('form_language', 'auto')),
            'admin_language'            => ARIWEVIN_Utils::sanitize_language_setting($this->post_text('admin_language', 'auto')),
            'honeypot_field_name'       => $this->post_key('honeypot_field_name', 'website_url_confirm'),
            'trust_proxy_headers'       => $this->post_bool('trust_proxy_headers') ? '1' : '0',
            'email_from_name'           => $this->post_text('email_from_name'),
            'email_from_address'        => $this->post_email('email_from_address'),
            'delete_data_on_uninstall'  => $this->post_bool('delete_data_on_uninstall') ? '1' : '0',
        ];
        update_option('ariwevin_settings', $settings);
        ARIWEVIN_Utils::reload_plugin_textdomain($settings['admin_language']);
        $this->redirect_notice('ariwevin-settings', 'success', __('Ajustes guardados correctamente.', 'ariweb-event-invitations-rsvp'));
    }

    protected function sanitize_admin_date($value)
    {
        $value = sanitize_text_field(wp_unslash($value));
        if ('' === $value) {
            return '';
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        $parts = array_map('intval', explode('-', $value));
        if (3 !== count($parts) || ! checkdate($parts[1], $parts[2], $parts[0])) {
            return '';
        }

        return $value;
    }

    protected function event_ids_csv_for_sql($event_ids)
    {
        $event_ids = array_values(array_filter(array_map('absint', (array) $event_ids)));

        return implode(',', $event_ids);
    }

    protected function get_pending_invite_rows($allowed_event_ids, $event_id = 0, $invite_type = '', $search = '', $date_from = '', $date_to = '')
    {
        global $wpdb;

        $allowed_event_ids = array_values(array_filter(array_map('intval', (array) $allowed_event_ids)));
        if (empty($allowed_event_ids)) {
            return [];
        }

        $event_id = absint($event_id);
        $distribution_mode = in_array($invite_type, ['individual', 'shared'], true) ? $invite_type : '';
        $search_like = $search ? '%' . $wpdb->esc_like($search) . '%' : '';
        $date_from = $this->sanitize_admin_date($date_from);
        $date_to = $this->sanitize_admin_date($date_to);
        $allowed_event_ids_csv = $this->event_ids_csv_for_sql($allowed_event_ids);

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT NULL AS id, i.event_id, g.id AS guest_id, i.id AS invite_id, i.code AS invite_code,
                       CASE
                           WHEN g.name IS NOT NULL AND g.name <> '' THEN g.name
                           WHEN i.label IS NOT NULL AND i.label <> '' THEN i.label
                           ELSE CONCAT('Invitación ', i.code)
                       END AS name,
                       'pending' AS attendance_status, 0 AS guest_count, '' AS attendee_details,
                       COALESCE(g.phone, '') AS phone, '' AS guest_message, i.created_at, e.name AS event_name,
                       g.name AS guest_name, i.distribution_mode
                FROM %i i
                LEFT JOIN %i e ON e.id = i.event_id
                LEFT JOIN %i g ON g.invite_id = i.id AND g.is_invite_slot = 1
                LEFT JOIN %i r ON r.event_id = i.event_id AND (r.invite_id = i.id OR r.invite_code = i.code)
                WHERE FIND_IN_SET(CAST(i.event_id AS CHAR), %s) > 0
                  AND i.is_active = 1
                  AND r.id IS NULL
                  AND (%d = 0 OR i.event_id = %d)
                  AND (%s = '' OR i.distribution_mode = %s)
                  AND (%s = '' OR i.code LIKE %s OR i.label LIKE %s OR g.name LIKE %s OR g.email LIKE %s OR g.phone LIKE %s)
                  AND (%s = '' OR DATE(i.created_at) >= %s)
                  AND (%s = '' OR DATE(i.created_at) <= %s)
                ORDER BY i.created_at DESC, CASE WHEN g.slot_index IS NULL THEN 999 ELSE g.slot_index END ASC, g.id ASC",
                ARIWEVIN_DB::invites_table(),
                ARIWEVIN_DB::events_table(),
                ARIWEVIN_DB::guests_table(),
                ARIWEVIN_DB::responses_table(),
                $allowed_event_ids_csv,
                $event_id,
                $event_id,
                $distribution_mode,
                $distribution_mode,
                $search,
                $search_like,
                $search_like,
                $search_like,
                $search_like,
                $search_like,
                $search_like,
                $date_from,
                $date_from,
                $date_to,
                $date_to
            ),
            ARRAY_A
        );
    }

    protected function export_responses()
    {
        check_admin_referer('ariwevin_export_responses');
        global $wpdb;

        $search = $this->query_text('s');
        $event_id = $this->query_absint('event_id');
        $status = $this->query_key('status');
        $date_from = $this->sanitize_admin_date($this->query_text('date_from'));
        $date_to = $this->sanitize_admin_date($this->query_text('date_to'));
        $invite_type = $this->query_key('invite_type');

        $allowed_event_ids = $this->get_accessible_event_ids();
        if (empty($allowed_event_ids)) {
            wp_die(esc_html__('No tienes permisos para exportar datos de eventos.', 'ariweb-event-invitations-rsvp'));
        }
        if ($event_id && ! in_array($event_id, $allowed_event_ids, true)) {
            wp_die(esc_html__('No tienes permisos para exportar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        if ('pending' === $status) {
            $rows = $this->get_pending_invite_rows($allowed_event_ids, $event_id, $invite_type, $search, $date_from, $date_to);
            foreach ($rows as &$row) {
                $row['linked_guest'] = $row['guest_name'] ?? '';
                $row['attendee_list'] = '';
                $row['invite_type'] = ! empty($row['distribution_mode']) ? (ARIWEVIN_Utils::distribution_modes()[ARIWEVIN_Utils::sanitize_distribution_mode($row['distribution_mode'])] ?? '') : '';
            }
            unset($row);
            $this->stream_csv_download(
                'ariwevin-responses-pending-' . gmdate('Ymd-His') . '.csv',
                ['event_name', 'name', 'linked_guest', 'attendance_status', 'guest_count', 'attendee_list', 'phone', 'guest_message', 'invite_code', 'invite_type', 'created_at'],
                $rows
            );
        }

        $response_status = in_array($status, ['yes', 'no'], true) ? $status : '';
        $distribution_mode = in_array($invite_type, ['individual', 'shared'], true) ? $invite_type : '';
        $search_like = $search ? '%' . $wpdb->esc_like($search) . '%' : '';
        $allowed_event_ids_csv = $this->event_ids_csv_for_sql($allowed_event_ids);

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT e.name AS event_name, r.name, g.name AS linked_guest, r.attendance_status, r.guest_count, r.attendee_details, r.phone, r.guest_message, r.invite_code, i.distribution_mode, r.created_at
                FROM %i r
                LEFT JOIN %i e ON e.id = r.event_id
                LEFT JOIN %i g ON g.id = r.guest_id
                LEFT JOIN %i i ON i.event_id = r.event_id AND i.code = r.invite_code
                WHERE FIND_IN_SET(CAST(r.event_id AS CHAR), %s) > 0
                  AND (%d = 0 OR r.event_id = %d)
                  AND (%s = '' OR r.attendance_status = %s)
                  AND (%s = '' OR i.distribution_mode = %s)
                  AND (%s = '' OR r.name LIKE %s OR r.phone LIKE %s OR r.guest_message LIKE %s OR r.invite_code LIKE %s OR g.name LIKE %s)
                  AND (%s = '' OR DATE(r.created_at) >= %s)
                  AND (%s = '' OR DATE(r.created_at) <= %s)
                ORDER BY r.created_at DESC",
                ARIWEVIN_DB::responses_table(),
                ARIWEVIN_DB::events_table(),
                ARIWEVIN_DB::guests_table(),
                ARIWEVIN_DB::invites_table(),
                $allowed_event_ids_csv,
                $event_id,
                $event_id,
                $response_status,
                $response_status,
                $distribution_mode,
                $distribution_mode,
                $search,
                $search_like,
                $search_like,
                $search_like,
                $search_like,
                $search_like,
                $date_from,
                $date_from,
                $date_to,
                $date_to
            ),
            ARRAY_A
        );

        foreach ($rows as &$row) {
            $row['attendee_list'] = $this->format_attendee_details($row['attendee_details'] ?? '');
            $row['invite_type'] = ! empty($row['distribution_mode']) ? (ARIWEVIN_Utils::distribution_modes()[ARIWEVIN_Utils::sanitize_distribution_mode($row['distribution_mode'])] ?? '') : '';
        }
        unset($row);

        $this->stream_csv_download(
            'ariwevin-responses-' . gmdate('Ymd-His') . '.csv',
            ['event_name', 'name', 'linked_guest', 'attendance_status', 'guest_count', 'attendee_list', 'phone', 'guest_message', 'invite_code', 'invite_type', 'created_at'],
            $rows
        );
    }

    protected function delete_response()
    {
        check_admin_referer('ariwevin_delete_response');
        global $wpdb;
        $id = $this->query_absint('id');
        if ($id) {
            $response = $wpdb->get_row($wpdb->prepare('SELECT guest_id, event_id FROM %i WHERE id = %d', ARIWEVIN_DB::responses_table(), $id), ARRAY_A);
            if (! empty($response['event_id']) && ! $this->current_user_can_access_event((int) $response['event_id'])) {
                $this->redirect_notice('ariwevin-responses', 'error', __('No tienes permisos para eliminar esa respuesta.', 'ariweb-event-invitations-rsvp'));
            }
            if (! empty($response['guest_id'])) {
                $wpdb->update(ARIWEVIN_DB::guests_table(), [
                    'response_status' => null,
                    'responded_at'    => null,
                    'updated_at'      => ARIWEVIN_Utils::now_mysql(),
                ], ['id' => (int) $response['guest_id']]);
            }
            $wpdb->delete(ARIWEVIN_DB::responses_table(), ['id' => $id]);
        }
        $this->redirect_notice('ariwevin-responses', 'success', __('Respuesta eliminada.', 'ariweb-event-invitations-rsvp'));
    }

    protected function save_event_user()
    {
        check_admin_referer('ariwevin_save_event_user');

        $user_id = $this->post_absint('user_id');
        $display_name = $this->post_text('event_user_display_name');
        $user_email = $this->post_email('event_user_email');
        $password = $this->post_text('event_user_password');
        $assigned_events = ARIWEVIN_Utils::sanitize_event_ids($this->post_array('assigned_event_ids'));

        if (! $display_name || ! is_email($user_email)) {
            $this->redirect_notice('ariwevin-event-users', 'error', __('Debes capturar un nombre y un correo válido.', 'ariweb-event-invitations-rsvp'));
        }

        if ($user_id) {
            $update = [
                'ID'           => $user_id,
                'display_name' => $display_name,
                'user_email'   => $user_email,
            ];
            if ($password) {
                $update['user_pass'] = $password;
            }
            $result = wp_update_user($update);
            if (is_wp_error($result)) {
                $this->redirect_notice('ariwevin-event-users', 'error', $result->get_error_message());
            }
            $user = get_user_by('id', $user_id);
            if ($user) {
                $user->set_role('ariwevin_event_manager');
            }
            update_user_meta($user_id, 'ariwevin_assigned_event_ids', $assigned_events);
            $this->redirect_notice('ariwevin-event-users', 'success', __('Usuario de boda actualizado correctamente.', 'ariweb-event-invitations-rsvp'));
        }

        $user_login = sanitize_user($this->post_text('event_user_login'), true);
        if (! $user_login || ! $password) {
            $this->redirect_notice('ariwevin-event-users', 'error', __('Para crear el usuario necesitas nombre de usuario y contraseña.', 'ariweb-event-invitations-rsvp'));
        }
        if (username_exists($user_login) || email_exists($user_email)) {
            $this->redirect_notice('ariwevin-event-users', 'error', __('El nombre de usuario o correo ya existen.', 'ariweb-event-invitations-rsvp'));
        }

        $new_user_id = wp_insert_user([
            'user_login'   => $user_login,
            'display_name' => $display_name,
            'user_email'   => $user_email,
            'user_pass'    => $password,
            'role'         => 'ariwevin_event_manager',
        ]);

        if (is_wp_error($new_user_id)) {
            $this->redirect_notice('ariwevin-event-users', 'error', $new_user_id->get_error_message());
        }

        update_user_meta($new_user_id, 'ariwevin_assigned_event_ids', $assigned_events);
        $this->redirect_notice('ariwevin-event-users', 'success', __('Usuario de boda creado correctamente.', 'ariweb-event-invitations-rsvp'));
    }

    protected function revoke_event_user()
    {
        check_admin_referer('ariwevin_revoke_event_user');
        $user_id = $this->query_absint('user_id');
        $user = $user_id ? get_user_by('id', $user_id) : null;
        if ($user && in_array('ariwevin_event_manager', (array) $user->roles, true)) {
            delete_user_meta($user_id, 'ariwevin_assigned_event_ids');
            $user->set_role('subscriber');
        }
        $this->redirect_notice('ariwevin-event-users', 'success', __('Acceso revocado correctamente.', 'ariweb-event-invitations-rsvp'));
    }


    protected function export_invites()
    {
        check_admin_referer('ariwevin_export_invites');
        global $wpdb;

        $event_id = $this->query_absint('event_id');
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-invites', 'error', __('No tienes permisos para exportar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        $rows = $wpdb->get_results($wpdb->prepare('SELECT code, max_guests, label, distribution_mode, usage_mode, notes, is_active FROM %i WHERE event_id = %d ORDER BY created_at DESC', ARIWEVIN_DB::invites_table(), $event_id), ARRAY_A);
        $event = $this->get_event($event_id);
        $filename = 'invites-' . sanitize_title($event['slug'] ?? ('event-' . $event_id)) . '.csv';
        $this->stream_csv_download($filename, ['code', 'max_guests', 'label', 'distribution_mode', 'usage_mode', 'notes', 'is_active'], $rows);
    }

    protected function export_guests()
    {
        check_admin_referer('ariwevin_export_guests');
        global $wpdb;

        $event_id = $this->query_absint('event_id');
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('ariwevin-guests', 'error', __('No tienes permisos para exportar ese evento.', 'ariweb-event-invitations-rsvp'));
        }

        $rows = $wpdb->get_results($wpdb->prepare('SELECT g.name, g.email, g.phone, g.notes, i.code AS invite_code, g.invitation_sent AS sent_status FROM %i g LEFT JOIN %i i ON i.id = g.invite_id WHERE g.event_id = %d ORDER BY g.created_at DESC', ARIWEVIN_DB::guests_table(), ARIWEVIN_DB::invites_table(), $event_id), ARRAY_A);
        $event = $this->get_event($event_id);
        $filename = 'guests-' . sanitize_title($event['slug'] ?? ('event-' . $event_id)) . '.csv';
        $this->stream_csv_download($filename, ['name', 'email', 'phone', 'notes', 'invite_code', 'sent_status'], $rows);
    }

    protected function download_invites_example_csv()
    {
        check_admin_referer('ariwevin_download_invites_example_csv');
        $sample_rows = [
            ['code' => 'PAOLA-1A2B3C', 'max_guests' => 1, 'label' => 'Link compartido', 'distribution_mode' => 'shared', 'usage_mode' => 'reusable', 'notes' => 'Invitación rápida para varias personas', 'is_active' => 1],
            ['code' => 'PAOLA-7K8L9M', 'max_guests' => 2, 'label' => 'Familia Pérez', 'distribution_mode' => 'individual', 'usage_mode' => 'single', 'notes' => 'Invitación segura individual', 'is_active' => 1],
        ];
        $this->stream_csv_download('invites-example.csv', ['code', 'max_guests', 'label', 'distribution_mode', 'usage_mode', 'notes', 'is_active'], $sample_rows);
    }

    protected function download_guests_example_csv()
    {
        check_admin_referer('ariwevin_download_guests_example_csv');
        $sample_rows = [
            ['name' => 'Paola Gómez', 'email' => 'paola@example.com', 'phone' => '8112345678', 'notes' => 'Prima', 'invite_code' => 'PAOLA-1A2B3C', 'sent_status' => 1],
            ['name' => 'Ana López', 'email' => '', 'phone' => '8187654321', 'notes' => 'Amiga', 'invite_code' => '', 'sent_status' => 0],
        ];
        $this->stream_csv_download('guests-example.csv', ['name', 'email', 'phone', 'notes', 'invite_code', 'sent_status'], $sample_rows);
    }

    protected function get_uploaded_csv_rows($field_name)
    {
        $csv_path = $this->validate_uploaded_csv($field_name);
        if (is_wp_error($csv_path)) {
            return $csv_path;
        }

        global $wp_filesystem;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if (! WP_Filesystem() || ! $wp_filesystem || ! $wp_filesystem->exists($csv_path)) {
            return new WP_Error('ariwevin_invalid_csv', __('No se pudo leer el archivo CSV.', 'ariweb-event-invitations-rsvp'));
        }

        $contents = $wp_filesystem->get_contents($csv_path);
        if (false === $contents || '' === trim((string) $contents)) {
            return new WP_Error('ariwevin_invalid_csv', __('El CSV está vacío.', 'ariweb-event-invitations-rsvp'));
        }

        $lines = preg_split('/
|
|
/', trim((string) $contents));
        if (empty($lines)) {
            return new WP_Error('ariwevin_invalid_csv', __('El CSV está vacío.', 'ariweb-event-invitations-rsvp'));
        }

        $header = str_getcsv(array_shift($lines));
        if (empty($header)) {
            return new WP_Error('ariwevin_invalid_csv', __('No se pudo leer el encabezado del CSV.', 'ariweb-event-invitations-rsvp'));
        }

        $map = array_map('sanitize_key', $header);
        $rows = [];
        foreach ($lines as $line) {
            if ('' === trim($line)) {
                continue;
            }
            $row = str_getcsv($line);
            $rows[] = array_combine($map, array_pad($row, count($map), ''));
        }

        return $rows;
    }

    protected function stream_csv_download($filename, $headers, $rows)
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');

        $lines = [];
        $lines[] = $this->csv_line($headers);
        foreach ($rows as $row) {
            $line = [];
            foreach ($headers as $header_name) {
                $line[] = isset($row[$header_name]) ? (string) $row[$header_name] : '';
            }
            $lines[] = $this->csv_line($line);
        }

        echo implode("
", $lines); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download stream.
        exit;
    }

    protected function csv_line($values)
    {
        $escaped = array_map(static function ($value) {
            $value = (string) $value;
            $value = str_replace('"', '""', $value);
            return '"' . $value . '"';
        }, (array) $values);

        return implode(',', $escaped);
    }

    protected function handle_pdf_upload($field_name)
    {
        $field_name = sanitize_key($field_name);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Parent admin action has already passed nonce/capability checks.
        $uploaded_file = isset($_FILES[$field_name]) && is_array($_FILES[$field_name]) ? $_FILES[$field_name] : [];
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The original file name is user input and is unslashed before sanitizing.
        $file_name = isset($uploaded_file['name']) ? sanitize_file_name(wp_unslash((string) $uploaded_file['name'])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a server-generated temporary upload path. Do not wp_unslash or sanitize it because Windows/Laragon paths use backslashes and would become unreadable.
        $tmp_name = isset($uploaded_file['tmp_name']) ? (string) $uploaded_file['tmp_name'] : '';
        $error = isset($uploaded_file['error']) ? absint($uploaded_file['error']) : UPLOAD_ERR_NO_FILE;
        $size = isset($uploaded_file['size']) ? absint($uploaded_file['size']) : 0;

        if ('' === $file_name || '' === $tmp_name) {
            return 0;
        }

        if (UPLOAD_ERR_OK !== $error) {
            return new WP_Error('ariwevin_invalid_pdf_upload', $this->get_pdf_upload_error_message($error));
        }
        if (! is_uploaded_file($tmp_name) || ! is_readable($tmp_name)) {
            return new WP_Error('ariwevin_invalid_pdf_upload', __('No fue posible validar la carga temporal del PDF. Verifica que el archivo sea un PDF válido y que la carpeta temporal del servidor permita lecturas.', 'ariweb-event-invitations-rsvp'));
        }
        if ($size <= 0) {
            return new WP_Error('ariwevin_invalid_pdf_upload', __('El PDF parece estar vacío o la carga llegó incompleta. Intenta subirlo nuevamente.', 'ariweb-event-invitations-rsvp'));
        }
        if ($size > 10 * MB_IN_BYTES) {
            return new WP_Error('ariwevin_invalid_pdf_upload', __('El PDF supera el tamaño máximo permitido de 10 MB.', 'ariweb-event-invitations-rsvp'));
        }

        $extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        if ('pdf' !== $extension) {
            return new WP_Error('ariwevin_invalid_pdf', __('Solo se permiten archivos con extensión .pdf.', 'ariweb-event-invitations-rsvp'));
        }

        $header = $this->read_file_header($tmp_name, 2048);
        if ('' === $header || false === strpos($header, '%PDF-')) {
            return new WP_Error('ariwevin_invalid_pdf_header', __('No fue posible validar el PDF. Verifica que sea un archivo .pdf real, que no esté protegido o dañado y que no exceda el límite de carga del servidor.', 'ariweb-event-invitations-rsvp'));
        }

        $detected_mime = $this->detect_mime_type($tmp_name);
        $allowed_mimes = [
            'application/pdf',
            'application/x-pdf',
            'application/acrobat',
            'applications/vnd.pdf',
            'text/pdf',
            'text/x-pdf',
            'application/octet-stream',
            'binary/octet-stream',
            'application/download',
            'application/force-download',
        ];

        if ('' !== $detected_mime && ! in_array($detected_mime, $allowed_mimes, true)) {
            return new WP_Error(
                'ariwevin_invalid_pdf_mime',
                sprintf(
                    /* translators: %s: detected MIME type. */
                    __('El archivo tiene extensión .pdf, pero el servidor lo detectó como "%s". Verifica que sea un PDF real y vuelve a intentarlo.', 'ariweb-event-invitations-rsvp'),
                    $detected_mime
                )
            );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_id = media_handle_upload($field_name, 0, [], [
            'test_form' => false,
            'test_type' => false,
            'mimes'     => ['pdf' => 'application/pdf'],
        ]);
        if (is_wp_error($attachment_id)) {
            return new WP_Error(
                'ariwevin_pdf_media_upload_failed',
                sprintf(
                    /* translators: %s: WordPress media upload error message. */
                    __('El PDF fue validado, pero WordPress no pudo guardarlo en la biblioteca de medios. Detalle: %s', 'ariweb-event-invitations-rsvp'),
                    $attachment_id->get_error_message()
                )
            );
        }

        return (int) $attachment_id;
    }

    protected function get_pdf_upload_error_message($error_code)
    {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => __('El PDF excede el límite de carga configurado en el servidor.', 'ariweb-event-invitations-rsvp'),
            UPLOAD_ERR_FORM_SIZE  => __('El PDF excede el límite permitido por el formulario.', 'ariweb-event-invitations-rsvp'),
            UPLOAD_ERR_PARTIAL    => __('El PDF se subió de forma incompleta. Intenta cargarlo nuevamente.', 'ariweb-event-invitations-rsvp'),
            UPLOAD_ERR_NO_FILE    => __('No se recibió ningún PDF para subir.', 'ariweb-event-invitations-rsvp'),
            UPLOAD_ERR_NO_TMP_DIR => __('El servidor no tiene carpeta temporal disponible para recibir el PDF.', 'ariweb-event-invitations-rsvp'),
            UPLOAD_ERR_CANT_WRITE => __('El servidor no pudo escribir el PDF en disco.', 'ariweb-event-invitations-rsvp'),
            UPLOAD_ERR_EXTENSION  => __('Una extensión de PHP detuvo la carga del PDF.', 'ariweb-event-invitations-rsvp'),
        ];

        return $messages[$error_code] ?? __('No fue posible subir el PDF. Verifica que sea un archivo .pdf real y vuelve a intentarlo.', 'ariweb-event-invitations-rsvp');
    }

    protected function read_file_header($file_path, $length = 2048)
    {
        if (! is_string($file_path) || '' === $file_path || ! is_readable($file_path)) {
            return '';
        }

        $contents = file_get_contents($file_path, false, null, 0, max(1, (int) $length)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a validated temporary upload header only.

        return is_string($contents) ? $contents : '';
    }

    protected function detect_mime_type($file_path)
    {
        if (! is_string($file_path) || '' === $file_path || ! is_readable($file_path)) {
            return '';
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = finfo_file($finfo, $file_path);
                finfo_close($finfo);

                if (is_string($mime) && '' !== $mime) {
                    return strtolower($mime);
                }
            }
        }

        return '';
    }

    protected function validate_uploaded_csv($field_name)
    {
        $field_name = sanitize_key($field_name);
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- The upload array is normalized and validated below; parent admin action has already passed nonce/capability checks.
        $uploaded_file = isset($_FILES[$field_name]) && is_array($_FILES[$field_name]) ? wp_unslash($_FILES[$field_name]) : [];
        $file_name = isset($uploaded_file['name']) ? sanitize_file_name((string) $uploaded_file['name']) : '';
        $tmp_name = isset($uploaded_file['tmp_name']) ? sanitize_text_field((string) $uploaded_file['tmp_name']) : '';
        $error = isset($uploaded_file['error']) ? absint($uploaded_file['error']) : UPLOAD_ERR_NO_FILE;
        $size = isset($uploaded_file['size']) ? absint($uploaded_file['size']) : 0;

        if ('' === $file_name || '' === $tmp_name) {
            return new WP_Error('ariwevin_invalid_csv', __('Selecciona un archivo CSV válido.', 'ariweb-event-invitations-rsvp'));
        }
        if (UPLOAD_ERR_OK !== $error) {
            return new WP_Error('ariwevin_invalid_csv', __('No fue posible subir el archivo CSV.', 'ariweb-event-invitations-rsvp'));
        }
        if (! is_uploaded_file($tmp_name)) {
            return new WP_Error('ariwevin_invalid_csv', __('La carga del archivo CSV no es válida.', 'ariweb-event-invitations-rsvp'));
        }
        if ($size > 5 * MB_IN_BYTES) {
            return new WP_Error('ariwevin_invalid_csv', __('El CSV supera el tamaño máximo permitido de 5 MB.', 'ariweb-event-invitations-rsvp'));
        }

        $file_type = wp_check_filetype_and_ext($tmp_name, $file_name);
        if (! in_array($file_type['ext'] ?? '', ['csv', 'txt'], true)) {
            return new WP_Error('ariwevin_invalid_csv', __('Solo se permiten archivos CSV.', 'ariweb-event-invitations-rsvp'));
        }

        return $tmp_name;
    }

    protected function generate_unique_code($event_id, $prefix)
    {
        global $wpdb;
        $attempts = 0;
        do {
            $attempts++;
            $code = ARIWEVIN_Utils::generate_code($prefix, 6);
            $exists = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE event_id = %d AND code = %s',
                ARIWEVIN_DB::invites_table(),
                $event_id,
                $code
            ));
        } while ($exists > 0 && $attempts < 30);

        return $code;
    }

    protected function get_event($id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT id, name, slug, public_url, description, event_date, cutoff_datetime, close_days_before, notification_emails, default_max_guests, default_pdf_attachment_id, require_invite_code, show_phone_field, show_message_field, is_active, success_message, assigned_user_ids, created_at, updated_at FROM %i WHERE id = %d LIMIT 1', ARIWEVIN_DB::events_table(), $id), ARRAY_A);
    }

    protected function get_accessible_event_ids()
    {
        if (current_user_can('manage_options')) {
            global $wpdb;
            return array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM %i', ARIWEVIN_DB::events_table())));
        }

        return ARIWEVIN_Utils::get_user_assigned_event_ids();
    }

    protected function get_accessible_events($fields = ['*'])
    {
        global $wpdb;

        $rows = [];
        if (current_user_can('manage_options')) {
            $rows = $wpdb->get_results($wpdb->prepare('SELECT id, name, slug, public_url, description, event_date, cutoff_datetime, close_days_before, notification_emails, default_max_guests, default_pdf_attachment_id, require_invite_code, show_phone_field, show_message_field, is_active, success_message, assigned_user_ids, created_at, updated_at FROM %i ORDER BY name ASC', ARIWEVIN_DB::events_table()), ARRAY_A);
        } else {
            $ids = $this->get_accessible_event_ids();
            if (empty($ids)) {
                return [];
            }
            foreach ($ids as $id) {
                $row = $wpdb->get_row(
                    $wpdb->prepare(
                        'SELECT id, name, slug, public_url, description, event_date, cutoff_datetime, close_days_before, notification_emails, default_max_guests, default_pdf_attachment_id, require_invite_code, show_phone_field, show_message_field, is_active, success_message, assigned_user_ids, created_at, updated_at FROM %i WHERE id = %d LIMIT 1',
                        ARIWEVIN_DB::events_table(),
                        (int) $id
                    ),
                    ARRAY_A
                );
                if ($row) {
                    $rows[] = $row;
                }
            }
            usort($rows, static function ($a, $b) {
                return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
            });
        }

        if (! is_array($fields) || ['*'] === $fields) {
            return $rows;
        }

        $allowed_fields = array_flip(['id', 'name', 'slug', 'public_url', 'default_pdf_attachment_id', 'description', 'event_date', 'cutoff_datetime', 'close_days_before', 'notification_emails', 'default_max_guests', 'require_invite_code', 'show_phone_field', 'show_message_field', 'is_active', 'success_message', 'created_at', 'updated_at']);
        $fields = array_values(array_filter(array_map('sanitize_key', $fields), static function ($field) use ($allowed_fields) {
            return isset($allowed_fields[$field]);
        }));
        if (empty($fields)) {
            return $rows;
        }

        return array_map(static function ($row) use ($fields) {
            return array_intersect_key($row, array_flip($fields));
        }, $rows);
    }

    protected function current_user_can_access_event($event_id)
    {
        $event_id = (int) $event_id;
        if (! $event_id) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        return in_array($event_id, $this->get_accessible_event_ids(), true);
    }

    protected function render_empty_access_page($message)
    {
        echo '<div class="wrap ariwevin-admin-wrap"><h1>' . esc_html__('RSVP Eventos', 'ariweb-event-invitations-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="notice notice-info"><p>' . esc_html($message) . '</p></div></div>';
    }

    protected function redirect_notice($page, $type, $message)
    {
        $fragment = '';
        if (false !== strpos((string) $page, '#')) {
            [$page, $fragment] = explode('#', (string) $page, 2);
            $fragment = sanitize_title($fragment);
        }

        $url = admin_url('admin.php?page=' . $page . '&ariwevin_notice=' . rawurlencode($type) . '&ariwevin_message=' . rawurlencode($message));
        if ($fragment) {
            $url .= '#' . $fragment;
        }

        wp_safe_redirect($url);
        exit;
    }

    protected function maybe_render_notice()
    {
        if (! isset($_GET['ariwevin_notice'], $_GET['ariwevin_message']) || '' === $this->query_text('ariwevin_notice') || '' === $this->query_text('ariwevin_message')) {
            return;
        }

        $type = $this->query_key('ariwevin_notice');
        $class = 'notice-info';
        if ('success' === $type) {
            $class = 'notice-success';
        } elseif ('error' === $type) {
            $class = 'notice-error';
        }

        $message = $this->query_text('ariwevin_message');
        echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($message) . '</p></div>';
    }


    protected function render_admin_tip($title, $message)
    {
        echo '<div class="ariwevin-admin-tip">';
        echo '<strong>' . esc_html($title) . '</strong>';
        echo '<p>' . esc_html($message) . '</p>';
        echo '</div>';
    }

    protected function render_copy_code($code, $label = '')
    {
        echo '<div class="ariwevin-copy-code-row">';
        if ($label) {
            echo '<span class="ariwevin-copy-code-label">' . esc_html($label) . '</span>';
        }
        echo '<code>' . esc_html($code) . '</code>';
        echo '<button type="button" class="button button-small ariwevin-copy-link" data-ariwevin-copy="' . esc_attr($code) . '">' . esc_html__('Copiar', 'ariweb-event-invitations-rsvp') . '</button>';
        echo '</div>';
    }

    protected function render_event_shortcode_help($event)
    {
        $slug = sanitize_title($event['slug'] ?? '');

        echo '<div class="ariwevin-shortcode-info-block">';
        echo '<h3>' . esc_html__('Shortcode para la página', 'ariweb-event-invitations-rsvp') . '</h3>';
        if ($slug) {
            $shortcode = '[ariwevin_event_rsvp event="' . $slug . '"]';
            echo '<p class="description">' . esc_html__('Copia este shortcode y pégalo en la página de WordPress donde irá el formulario de confirmación.', 'ariweb-event-invitations-rsvp') . '</p>';
            $this->render_copy_code($shortcode, __('Recomendado', 'ariweb-event-invitations-rsvp'));
            echo '<p class="description">' . esc_html__('También puedes usar [ariwevin_event_rsvp] si el slug de la página coincide exactamente con el nombre corto del evento. Para varias páginas o páginas traducidas, conserva siempre el atributo event. El alias [ariweb_event_rsvp] también está disponible.', 'ariweb-event-invitations-rsvp') . '</p>';
        } else {
            echo '<p class="description">' . esc_html__('Guarda el evento con un nombre corto para que aquí aparezca el shortcode exacto que debes copiar.', 'ariweb-event-invitations-rsvp') . '</p>';
            $this->render_copy_code('[ariwevin_event_rsvp]', __('Shortcode general', 'ariweb-event-invitations-rsvp'));
        }
        echo '</div>';
    }

    protected function stat_card($label, $value)
    {
        echo '<div class="ariwevin-card"><div class="ariwevin-card-value">' . esc_html($value) . '</div><div class="ariwevin-card-label">' . esc_html($label) . '</div></div>';
    }

    protected function render_invite_roster_fields($assigned_guests, $max_guests, $distribution_mode = 'individual')
    {
        $max_guests = max(1, min(99, (int) $max_guests));
        $values = [];
        foreach ((array) $assigned_guests as $guest) {
            $slot = ! empty($guest['slot_index']) ? max(1, (int) $guest['slot_index']) : (count($values) + 1);
            if ($slot > 99) {
                continue;
            }
            $values[$slot] = (string) ($guest['name'] ?? '');
        }

        echo '<div class="ariwevin-invite-roster" data-ariwevin-invite-roster>';
        echo '<h3>' . esc_html__('Nombres de invitados permitidos (opcional)', 'ariweb-event-invitations-rsvp') . '</h3>';
        echo '<p class="description">' . esc_html__('Captura solo los nombres que ya conoces. Si dejas espacios vacíos, el invitado podrá escribir el nombre del acompañante al confirmar, pero seguirá contando dentro del máximo permitido.', 'ariweb-event-invitations-rsvp') . '</p>';

        for ($i = 1; $i <= 99; $i++) {
            $value = $values[$i] ?? '';
            echo '<div class="ariwevin-roster-row" data-ariwevin-roster-row="' . esc_attr((string) $i) . '">';
            echo '<p><label for="invite_guest_name_' . esc_attr((string) $i) . '"><strong>' . esc_html(sprintf(
                    /* translators: %d: assigned invite guest row number. */
                    __('Invitado %d', 'ariweb-event-invitations-rsvp'),
                    $i
                )) . '</strong></label><br>';
            echo '<input class="regular-text" type="text" id="invite_guest_name_' . esc_attr((string) $i) . '" name="invite_guest_names[]" maxlength="200" value="' . esc_attr($value) . '" placeholder="' . esc_attr__('Nombre y apellido (opcional)', 'ariweb-event-invitations-rsvp') . '"></p>';
            echo '</div>';
        }
        echo '</div>';
    }

    protected function get_invite_roster($invite_id, $slot_only = false)
    {
        global $wpdb;
        $invite_id = (int) $invite_id;
        if (! $invite_id) {
            return [];
        }

        if ($slot_only) {
            return $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, event_id, invite_id, is_invite_slot, slot_index, name, email, phone, invitation_sent, sent_at, response_status, responded_at, notes, created_at, updated_at FROM %i WHERE invite_id = %d AND is_invite_slot = 1 ORDER BY CASE WHEN slot_index IS NULL THEN 999 ELSE slot_index END ASC, id ASC',
                    ARIWEVIN_DB::guests_table(),
                    $invite_id
                ),
                ARRAY_A
            );
        }

        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, event_id, invite_id, is_invite_slot, slot_index, name, email, phone, invitation_sent, sent_at, response_status, responded_at, notes, created_at, updated_at FROM %i WHERE invite_id = %d ORDER BY CASE WHEN slot_index IS NULL THEN 999 ELSE slot_index END ASC, id ASC',
                ARIWEVIN_DB::guests_table(),
                $invite_id
            ),
            ARRAY_A
        );
    }

    protected function sync_invite_roster($event_id, $invite_id, $max_guests, $distribution_mode = 'individual')
    {
        global $wpdb;
        $event_id = (int) $event_id;
        $invite_id = (int) $invite_id;
        $max_guests = max(1, min(99, (int) $max_guests));
        $distribution_mode = ARIWEVIN_Utils::sanitize_distribution_mode($distribution_mode);
        if (! $event_id || ! $invite_id) {
            return;
        }

        // Los enlaces generales no necesitan lista de personas asignadas.
        // No borramos registros existentes para no afectar datos históricos; solo dejamos de sincronizar nuevos slots.
        if ('individual' !== $distribution_mode) {
            return;
        }

        $raw_names = $this->post_array('invite_guest_names');
        $current_rows = $wpdb->get_results(
            $wpdb->prepare('SELECT id, event_id, invite_id, is_invite_slot, slot_index, name, email, phone, invitation_sent, sent_at, response_status, responded_at, notes, created_at, updated_at FROM %i WHERE invite_id = %d AND is_invite_slot = 1', ARIWEVIN_DB::guests_table(), $invite_id),
            ARRAY_A
        );
        $current_by_slot = [];
        foreach ($current_rows as $row) {
            $slot = ! empty($row['slot_index']) ? (int) $row['slot_index'] : (count($current_by_slot) + 1);
            if ($slot > 0) {
                $current_by_slot[$slot] = $row;
            }
        }

        for ($slot = 1; $slot <= $max_guests; $slot++) {
            $name = sanitize_text_field($raw_names[$slot - 1] ?? '');
            $existing = $current_by_slot[$slot] ?? null;
            $has_slot_data = ('' !== $name);

            if (! $has_slot_data) {
                if ($existing && empty($existing['response_status'])) {
                    $wpdb->delete(ARIWEVIN_DB::guests_table(), ['id' => (int) $existing['id']]);
                }
                continue;
            }

            $data = [
                'event_id'        => $event_id,
                'invite_id'       => $invite_id,
                'is_invite_slot'  => 1,
                'slot_index'      => $slot,
                'name'            => $name,
                'notes'           => __('Asignado desde la invitación.', 'ariweb-event-invitations-rsvp'),
                'updated_at'      => ARIWEVIN_Utils::now_mysql(),
            ];

            if ($existing) {
                $wpdb->update(ARIWEVIN_DB::guests_table(), $data, ['id' => (int) $existing['id']]);
            } else {
                $data['email'] = '';
                $data['phone'] = '';
                $data['invitation_sent'] = 0;
                $data['created_at'] = ARIWEVIN_Utils::now_mysql();
                $wpdb->insert(ARIWEVIN_DB::guests_table(), $data);
            }
        }

        // Si se redujo el máximo, no tocamos respuestas. Solo limpiamos slots automáticos sobrantes sin uso.
        foreach ($current_by_slot as $slot => $row) {
            if ($slot <= $max_guests) {
                continue;
            }
            if (empty($row['response_status'])) {
                $wpdb->delete(ARIWEVIN_DB::guests_table(), ['id' => (int) $row['id']]);
            }
        }
    }

    protected function format_attendee_details($attendee_details)
    {
        $items = $this->decode_attendee_details($attendee_details);
        if (empty($items)) {
            return '—';
        }

        $parts = [];
        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ('' === $name) {
                $name = __('Acompañante sin nombre', 'ariweb-event-invitations-rsvp');
            }
            $parts[] = (! empty($item['attending']) ? '✓ ' : '✕ ') . $name;
        }

        return implode("\n", $parts);
    }

    protected function decode_attendee_details($attendee_details)
    {
        if (empty($attendee_details)) {
            return [];
        }
        $decoded = json_decode((string) $attendee_details, true);
        return is_array($decoded) ? $decoded : [];
    }

    protected function render_responses_summary_cards($event_ids)
    {
        global $wpdb;
        $event_ids = array_values(array_filter(array_map('intval', (array) $event_ids)));
        if (empty($event_ids)) {
            return;
        }

        $invites_count = 0;
        $guests_count = 0;
        $yes_count = 0;
        $no_count = 0;
        $attendees = 0;
        $pending_count = 0;

        foreach ($event_ids as $event_id) {
            $event_id = (int) $event_id;
            $invites_count += (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_id = %d', ARIWEVIN_DB::invites_table(), $event_id));
            $guests_count += (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_id = %d', ARIWEVIN_DB::guests_table(), $event_id));
            $yes_count += (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_id = %d AND attendance_status = %s', ARIWEVIN_DB::responses_table(), $event_id, 'yes'));
            $no_count += (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_id = %d AND attendance_status = %s', ARIWEVIN_DB::responses_table(), $event_id, 'no'));
            $attendees += (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(guest_count), 0) FROM %i WHERE event_id = %d AND attendance_status = %s', ARIWEVIN_DB::responses_table(), $event_id, 'yes'));
            $pending_count += (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i i LEFT JOIN %i r ON r.event_id = i.event_id AND (r.invite_id = i.id OR r.invite_code = i.code) WHERE i.event_id = %d AND i.is_active = 1 AND r.id IS NULL', ARIWEVIN_DB::invites_table(), ARIWEVIN_DB::responses_table(), $event_id));
        }

        echo '<div class="ariwevin-cards">';
        $this->stat_card(__('Enlaces creados', 'ariweb-event-invitations-rsvp'), (string) $invites_count);
        $this->stat_card(__('Invitados registrados', 'ariweb-event-invitations-rsvp'), (string) $guests_count);
        $this->stat_card(__('Confirmaciones sí', 'ariweb-event-invitations-rsvp'), (string) $yes_count);
        $this->stat_card(__('Asistentes confirmados', 'ariweb-event-invitations-rsvp'), (string) $attendees);
        $this->stat_card(__('Confirmaciones no', 'ariweb-event-invitations-rsvp'), (string) $no_count);
        $this->stat_card(__('Sin respuesta', 'ariweb-event-invitations-rsvp'), (string) $pending_count);
        echo '</div>';
    }

    protected function field_text($name, $label, $value, $required = false, $description = '')
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<input class="regular-text" type="text" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '" ' . ($required ? 'required' : '') . '></p>';
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    protected function field_textarea($name, $label, $value, $description = '')
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<textarea class="large-text" rows="4" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '">' . esc_textarea((string) $value) . '</textarea></p>';
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    protected function field_number($name, $label, $value, $min = 0, $max = 999)
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<input type="number" min="' . esc_attr((string) $min) . '" max="' . esc_attr((string) $max) . '" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '"></p>';
    }

    protected function field_datetime($name, $label, $value, $description = '')
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<input type="datetime-local" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '"></p>';
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    protected function field_checkbox($name, $label, $checked)
    {
        echo '<p><label><input type="checkbox" name="' . esc_attr($name) . '" value="1" ' . checked((int) $checked, 1, false) . '> ' . esc_html($label) . '</label></p>';
    }

    protected function field_select($name, $label, $options, $value)
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<select name="' . esc_attr($name) . '" id="' . esc_attr($name) . '">';
        foreach ((array) $options as $option_value => $option_label) {
            echo '<option value="' . esc_attr((string) $option_value) . '" ' . selected((string) $value, (string) $option_value, false) . '>' . esc_html((string) $option_label) . '</option>';
        }
        echo '</select></p>';
    }

    protected function clean_datetime($value)
    {
        $value = trim((string) $value);
        if (! $value) {
            return null;
        }
        try {
            $dt = new DateTime($value, ARIWEVIN_Utils::site_timezone());
            return $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return null;
        }
    }
}
