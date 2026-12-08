<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * WordPress-native attendee table for the Core Attendees & Check-in page.
 */
final class EVQRA_Attendee_Checkin_List_Table extends WP_List_Table {
    private $where;
    private $where_args;

    public function __construct($where, $where_args) {
        $this->where = $where;
        $this->where_args = $where_args;
        parent::__construct([
            'singular' => 'evqra_attendee',
            'plural' => 'evqra_attendees',
            'ajax' => false,
        ]);
    }

    public function get_columns() {
        return [
            'attendee' => __('Attendee', 'eventqora'),
            'email' => __('Email', 'eventqora'),
            'ticket' => __('Ticket', 'eventqora'),
            'event' => __('Event', 'eventqora'),
            'booking' => __('Booking', 'eventqora'),
            'status' => __('Booking status', 'eventqora'),
            'checkin' => __('Check-in', 'eventqora'),
            'actions' => __('Actions', 'eventqora'),
        ];
    }

    protected function get_primary_column_name() {
        return 'attendee';
    }

    protected function get_sortable_columns() {
        return [
            'attendee' => ['name', false],
            'email' => ['email', false],
            'ticket' => ['ticket', false],
            'event' => ['event', false],
            'booking' => ['booking', false],
            'checkin' => ['checkin', false],
        ];
    }

    public function prepare_items() {
        global $wpdb;

        $columns = $this->get_columns();
        $hidden = [];
        $sortable = $this->get_sortable_columns();
        $this->_column_headers = [$columns, $hidden, $sortable, $this->get_primary_column_name()];

        $orderby_map = [
            'name' => 'a.name',
            'email' => 'a.email',
            'ticket' => 'a.ticket_name',
            'event' => 'a.event_id',
            'booking' => 'a.booking_id',
            'checkin' => 'a.checked_in_at',
        ];
        $orderby = sanitize_key(wp_unslash($_GET['orderby'] ?? ''));
        if (!isset($orderby_map[$orderby])) {
            $orderby = 'name';
        }
        $order = strtoupper(sanitize_key(wp_unslash($_GET['order'] ?? 'ASC')));
        if (!in_array($order, ['ASC', 'DESC'], true)) {
            $order = 'ASC';
        }

        $per_page = 50;
        $current_page = max(1, $this->get_pagenum());
        $table = EVQRA_Attendee_Manager::table();
        $count_sql = 'SELECT COUNT(*) FROM %i AS a WHERE ' . $this->where;
        $count_args = array_merge([$table], $this->where_args);
        $total_items = (int) $wpdb->get_var($wpdb->prepare($count_sql, $count_args));
        $total_pages = max(1, (int) ceil($total_items / $per_page));
        $current_page = min($current_page, $total_pages);
        $offset = ($current_page - 1) * $per_page;

        $sql = 'SELECT a.* FROM %i AS a WHERE ' . $this->where .
            ' ORDER BY ' . $orderby_map[$orderby] . ' ' . $order . ', a.id DESC LIMIT %d OFFSET %d';
        $query_args = array_merge([$table], $this->where_args, [$per_page, $offset]);
        $this->items = $wpdb->get_results($wpdb->prepare($sql, $query_args));

        $this->set_pagination_args([
            'total_items' => $total_items,
            'per_page' => $per_page,
            'total_pages' => $total_pages,
        ]);
    }

    public function no_items() {
        echo '<div class="evqra-attendee-empty"><strong>' .
            esc_html__('No attendees found', 'eventqora') .
            '</strong><span>' .
            esc_html__('Try changing the search or filters, or create a confirmed booking with attendee information.', 'eventqora') .
            '</span></div>';
    }

    protected function column_attendee($item) {
        return '<strong>' . esc_html($item->name) . '</strong><small class="evqra-attendee-subline">ID #' .
            esc_html((int) $item->id) . '</small>';
    }

    protected function column_email($item) {
        return esc_html($item->email);
    }

    protected function column_ticket($item) {
        return esc_html($item->ticket_name ?: ($item->ticket_key ?: '—'));
    }

    protected function column_event($item) {
        $event_id = (int) $item->event_id;
        $title = $event_id ? get_the_title($event_id) : '';
        $link = $event_id ? get_edit_post_link($event_id) : '';
        $label = $title ?: __('Event removed', 'eventqora');
        return ($link ? '<a href="' . esc_url($link) . '">' . esc_html($label) . '</a>' : esc_html($label)) .
            '<small class="evqra-attendee-subline">#' . esc_html($event_id) . '</small>';
    }

    protected function column_booking($item) {
        $booking_id = (int) $item->booking_id;
        $link = get_edit_post_link($booking_id);
        return $link
            ? '<a href="' . esc_url($link) . '">#' . esc_html($booking_id) . '</a>'
            : '#' . esc_html($booking_id);
    }

    protected function column_status($item) {
        $status = sanitize_key(get_post_meta((int) $item->booking_id, '_evqra_booking_status', true));
        $label = $status ? ucwords(str_replace('_', ' ', $status)) : __('Unknown', 'eventqora');
        return '<span class="evqra-attendee-status">' . esc_html($label) . '</span>';
    }

    protected function column_checkin($item) {
        $checked_in = !empty($item->checked_in_at);
        $time = $checked_in
            ? get_date_from_gmt($item->checked_in_at, get_option('date_format') . ' ' . get_option('time_format'))
            : '';
        $html = '<span data-attendee-status class="' . ($checked_in ? 'is-checked-in' : 'is-pending') . '">' .
            esc_html($checked_in ? __('Checked in', 'eventqora') : __('Not checked in', 'eventqora')) . '</span>';
        if ($time) {
            $html .= '<small class="evqra-attendee-subline">' . esc_html($time) . '</small>';
        }
        return $html;
    }

    protected function column_actions($item) {
        $checked_in = !empty($item->checked_in_at);
        $booking_status = sanitize_key(get_post_meta((int) $item->booking_id, '_evqra_booking_status', true));
        $can_checkin = $booking_status === 'confirmed';
        $disabled = !$checked_in && !$can_checkin;
        $html = '<button type="button" class="button button-small evqra-attendee-action' .
            ($checked_in ? ' is-checked-in' : '') . '" data-operation="' . esc_attr($checked_in ? 'undo' : 'checkin') .
            '" data-attendee-id="' . esc_attr((int) $item->id) . '" ' . disabled($disabled, true, false) . '>' .
            esc_html($checked_in ? __('Undo', 'eventqora') : __('Check in', 'eventqora')) . '</button>';
        if ($disabled) {
            $html .= '<small class="evqra-attendee-subline">' .
                esc_html__('Booking must be confirmed before check-in.', 'eventqora') . '</small>';
        }
        return $html;
    }

    public function single_row($item) {
        echo '<tr data-attendee-id="' . esc_attr((int) $item->id) . '">';
        foreach ($this->get_columns() as $column_name => $column_label) {
            echo '<td class="' . esc_attr('column-' . $column_name) . '">';
            $method = 'column_' . $column_name;
            if (method_exists($this, $method)) {
                echo $this->{$method}($item);
            } else {
                echo $this->column_default($item, $column_name);
            }
            echo '</td>';
        }
        echo '</tr>';
    }

    protected function column_default($item, $column_name) {
        return '';
    }
}

/**
 * Core attendee and check-in admin workspace.
 */
final class EVQRA_Attendee_Checkin_Page {
    private const PAGE_SLUG = 'evqra_attendees_checkin';

    public function __construct() {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_menu', [$this, 'remove_legacy_menu'], 999);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_post_evqra_attendee_checkin_action', [$this, 'handle_checkin_action']);
    }

    public function register_menu() {
        add_submenu_page(
            'edit.php?post_type=evqra_event',
            __('Attendees & Check-in', 'eventqora'),
            __('Attendees & Check-in', 'eventqora'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render_page']
        );
    }

    /**
     * Remove the legacy attendee-list submenu while keeping the unified check-in page.
     *
     * The legacy page used the evqra_attendees slug. Its underlying attendee
     * manager and data APIs remain available; only the duplicate navigation
     * entry is removed.
     *
     * @return void
     */
    public function remove_legacy_menu() {
        remove_submenu_page('edit.php?post_type=evqra_event', 'evqra_attendees');
    }

    public function enqueue_assets($hook) {
        if ($hook !== 'evqra_event_page_' . self::PAGE_SLUG) {
            return;
        }
        wp_enqueue_style(
            'evqra-attendees-checkin',
            EVQRA_PLUGIN_URL . 'assets/css/admin-attendees-checkin.css',
            [],
            EVQRA_PLUGIN_VERSION
        );
        wp_enqueue_script('evqra-attendee-checkin', EVQRA_PLUGIN_URL . 'assets/js/admin-attendees-checkin.js', ['jquery', 'wp-i18n'], EVQRA_PLUGIN_VERSION, true);
        wp_set_script_translations('evqra-attendee-checkin', 'eventqora');
        wp_localize_script('evqra-attendee-checkin', 'evqraAttendeeCheckin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('evqra_booking_details_nonce'),
            'checkinAction' => 'evqra_attendee_checkin_individual',
            'undoAction' => 'evqra_attendee_undo_checkin_individual',
            'strings' => [
                'checkIn' => __('Check in', 'eventqora'),
                'undo' => __('Undo check-in', 'eventqora'),
                'checkedIn' => __('Checked in', 'eventqora'),
                'notCheckedIn' => __('Not checked in', 'eventqora'),
                'requestFailed' => __('Unable to update check-in. Please try again.', 'eventqora'),
            ],
        ]);
    }

    private function get_filters() {
        $search = sanitize_text_field(wp_unslash($_GET['attendee_search'] ?? ''));
        $event_id = absint(wp_unslash($_GET['attendee_event'] ?? 0));
        $status = sanitize_key(wp_unslash($_GET['attendee_status'] ?? 'all'));
        if (!in_array($status, ['all', 'checked_in', 'not_checked_in'], true)) {
            $status = 'all';
        }
        return ['search' => $search, 'event_id' => $event_id, 'status' => $status];
    }

    private function build_where($filters, &$args) {
        global $wpdb;
        $where = ["a.status = 'active'"];
        $args = [];
        if ($filters['search'] !== '') {
            $like = '%' . $wpdb->esc_like($filters['search']) . '%';
            $where[] = '(a.name LIKE %s OR a.email LIKE %s OR a.ticket_name LIKE %s OR CAST(a.id AS CHAR) LIKE %s OR CAST(a.booking_id AS CHAR) LIKE %s OR CAST(a.event_id AS CHAR) LIKE %s)';
            array_push($args, $like, $like, $like, $like, $like, $like);
        }
        if ($filters['event_id']) {
            $where[] = 'a.event_id = %d';
            $args[] = $filters['event_id'];
        }
        if ($filters['status'] === 'checked_in') {
            $where[] = 'a.checked_in_at IS NOT NULL';
        } elseif ($filters['status'] === 'not_checked_in') {
            $where[] = 'a.checked_in_at IS NULL';
        }
        return implode(' AND ', $where);
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view attendees.', 'eventqora'), '', ['response' => 403]);
        }
        if (!class_exists('EVQRA_Attendee_Manager')) {
            echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__('Attendee manager is unavailable.', 'eventqora') . '</p></div></div>';
            return;
        }
        if (!EVQRA_Attendee_Manager::verify_schema()) {
            EVQRA_Attendee_Manager::install();
        }
        if (!EVQRA_Attendee_Manager::verify_schema()) {
            echo '<div class="wrap"><div class="notice notice-error"><p>' .
                esc_html__('The attendee database is not available. Please check the WordPress database permissions and try again.', 'eventqora') .
                '</p></div></div>';
            return;
        }

        global $wpdb;
        $filters = $this->get_filters();
        $args = [];
        $where = $this->build_where($filters, $args);
        $table = EVQRA_Attendee_Manager::table();

        $all_total = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE status = %s', $table, 'active')
        );
        $checked_total = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE status = %s AND checked_in_at IS NOT NULL',
                $table,
                'active'
            )
        );
        $pending_total = max(0, $all_total - $checked_total);

        $events = get_posts([
            'post_type' => 'evqra_event',
            'post_status' => ['publish', 'draft', 'private', 'future'],
            'posts_per_page' => 200,
            'orderby' => 'title',
            'order' => 'ASC',
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);

        $list_table = new EVQRA_Attendee_Checkin_List_Table($where, $args);
        $list_table->prepare_items();

        echo '<div class="wrap evqra-attendees-checkin-page">';
        $notice = sanitize_key(wp_unslash($_GET['attendee_notice'] ?? ''));
        if ($notice === 'updated') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Attendee check-in status updated.', 'eventqora') . '</p></div>';
        } elseif ($notice === 'error' || $notice === 'invalid') {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('The check-in action could not be completed. Please review the attendee and booking status, then try again.', 'eventqora') . '</p></div>';
        }
        echo '<div class="evqra-attendees-hero"><div><span class="evqra-attendees-eyebrow">' . esc_html__('EventQora Core', 'eventqora') . '</span><h1>' . esc_html__('Attendees & Check-in', 'eventqora') . '</h1><p>' . esc_html__('Review attendees across bookings, check their ticket and booking details, and manage check-in status from one place.', 'eventqora') . '</p></div><div class="evqra-attendees-mark" aria-hidden="true">◎</div></div>';
        echo '<div class="evqra-attendees-help"><strong>' . esc_html__('How attendee check-in works', 'eventqora') . '</strong><p>' . esc_html__('Each row represents one attendee attached to a booking. Only attendees with confirmed bookings can be checked in. You can undo a check-in if it was recorded by mistake.', 'eventqora') . '</p></div>';
        echo '<div class="evqra-attendee-stats"><div><span>' . esc_html__('Total attendees', 'eventqora') . '</span><strong>' . esc_html(number_format_i18n($all_total)) . '</strong></div><div><span>' . esc_html__('Checked in', 'eventqora') . '</span><strong>' . esc_html(number_format_i18n($checked_total)) . '</strong></div><div><span>' . esc_html__('Not checked in', 'eventqora') . '</span><strong>' . esc_html(number_format_i18n($pending_total)) . '</strong></div></div>';

        echo '<div class="evqra-attendee-toolbar"><form method="get">';
        $orderby = sanitize_key(wp_unslash($_GET['orderby'] ?? 'name'));
        $order = strtoupper(sanitize_key(wp_unslash($_GET['order'] ?? 'ASC')));
        if (!in_array($orderby, ['name', 'email', 'ticket', 'event', 'booking', 'checkin'], true)) $orderby = 'name';
        if (!in_array($order, ['ASC', 'DESC'], true)) $order = 'ASC';
        echo '<input type="hidden" name="post_type" value="evqra_event"><input type="hidden" name="page" value="' . esc_attr(self::PAGE_SLUG) . '"><input type="hidden" name="orderby" value="' . esc_attr($orderby) . '"><input type="hidden" name="order" value="' . esc_attr($order) . '">';
        echo '<input type="search" name="attendee_search" value="' . esc_attr($filters['search']) . '" placeholder="' . esc_attr__('Search name, email, ticket, booking or event…', 'eventqora') . '">';
        echo '<select name="attendee_event" aria-label="' . esc_attr__('Filter by event', 'eventqora') . '"><option value="0">' . esc_html__('All events', 'eventqora') . '</option>';
        foreach ($events as $event_id) {
            echo '<option value="' . esc_attr($event_id) . '" ' . selected($filters['event_id'], $event_id, false) . '>' . esc_html(get_the_title($event_id)) . '</option>';
        }
        echo '</select><select name="attendee_status" aria-label="' . esc_attr__('Filter by check-in status', 'eventqora') . '">';
        foreach (['all' => __('All check-in statuses', 'eventqora'), 'checked_in' => __('Checked in', 'eventqora'), 'not_checked_in' => __('Not checked in', 'eventqora')] as $value => $label) {
            echo '<option value="' . esc_attr($value) . '" ' . selected($filters['status'], $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select><button type="submit" class="button button-primary">' . esc_html__('Search', 'eventqora') . '</button>';
        if ($filters['search'] !== '' || $filters['event_id'] || $filters['status'] !== 'all') {
            echo '<a class="button" href="' . esc_url(admin_url('edit.php?post_type=evqra_event&page=' . self::PAGE_SLUG)) . '">' . esc_html__('Clear', 'eventqora') . '</a>';
        }
        echo '</form></div>';

        echo '<div class="evqra-attendee-table-wrap">';
        $list_table->display();
        echo '</div></div>';
    }

    public function handle_checkin_action() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to update attendee check-in.', 'eventqora'), '', ['response' => 403]);
        }
        check_admin_referer('evqra_attendee_checkin_action');
        $attendee_id = absint($_POST['attendee_id'] ?? $_GET['attendee_id'] ?? 0);
        $operation = sanitize_key(wp_unslash($_POST['operation'] ?? $_GET['operation'] ?? ''));
        if (!$attendee_id || !in_array($operation, ['checkin', 'undo'], true) || !class_exists('EVQRA_Attendee_Manager')) {
            wp_safe_redirect(add_query_arg('attendee_notice', 'invalid', admin_url('edit.php?post_type=evqra_event&page=' . self::PAGE_SLUG)));
            exit;
        }
        $result = $operation === 'undo'
            ? EVQRA_Attendee_Manager::undo_check_in($attendee_id)
            : EVQRA_Attendee_Manager::check_in($attendee_id, get_current_user_id());
        $url = admin_url('edit.php?post_type=evqra_event&page=' . self::PAGE_SLUG);
        if (is_wp_error($result)) {
            $url = add_query_arg('attendee_notice', 'error', $url);
        } else {
            $url = add_query_arg('attendee_notice', 'updated', $url);
        }
        wp_safe_redirect($url);
        exit;
    }
}
