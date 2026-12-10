<?php

class LSD_Notifications_Logs extends LSD_Base
{
    const SLUG = 'listdom-notification-logs';

    public function init(): void
    {
        add_action('admin_menu', [$this, 'menu'], 20);
        add_filter('lsd_post_type_header_menus', [$this, 'header'], 10, 2);
        add_filter('submenu_file', [$this, 'selection']);
        add_filter('parent_file', [$this, 'parent']);
    }

    public static function install(): void
    {
        global $wpdb;
        $collation = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$wpdb->prefix}lsd_notification_logs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            notification_id bigint(20) unsigned NOT NULL DEFAULT 0,
            event varchar(191) NOT NULL DEFAULT '',
            subject text NOT NULL,
            recipients text NOT NULL,
            outcome varchar(20) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at,id)
        ) $collation;");
    }

    public static function add(int $id, string $event, string $subject, array $recipients, $sent): void
    {
        global $wpdb;

        // Store send metadata only; message bodies may contain private links or tokens.
        $wpdb->insert($wpdb->prefix . 'lsd_notification_logs', [
            'notification_id' => $id,
            'event' => $event,
            'subject' => $subject,
            'recipients' => wp_json_encode($recipients),
            'outcome' => $sent ? 'sent' : 'failed',
            'created_at' => current_time('mysql', true),
        ], ['%d', '%s', '%s', '%s', '%s', '%s']);
    }

    public function menu(): void
    {
        add_submenu_page('edit.php?post_type=' . self::PTYPE_NOTIFICATION, esc_html__('Notification Logs', 'listdom'), esc_html__('Logs', 'listdom'), 'manage_options', self::SLUG, [$this, 'output']);
    }

    public static function tabs(bool $logs = false): array
    {
        return [
            [
                'title' => esc_html__('Notifications', 'listdom'),
                'url' => admin_url('edit.php?post_type=' . self::PTYPE_NOTIFICATION),
                'selected' => !$logs,
            ],
            [
                'title' => esc_html__('Logs', 'listdom'),
                'url' => admin_url('admin.php?page=' . self::SLUG),
                'selected' => $logs,
            ],
        ];
    }

    public function header(array $menus, $screen): array
    {
        if (($screen->post_type ?? '') !== self::PTYPE_NOTIFICATION || !current_user_can('manage_options')) return $menus;
        return array_merge(self::tabs(), $menus);
    }

    public function selection($submenu)
    {
        if (isset($_GET['page']) && $_GET['page'] === self::SLUG) return 'edit.php?post_type=' . self::PTYPE_NOTIFICATION;
        return $submenu;
    }

    public function parent($parent)
    {
        if (($_GET['page'] ?? '') !== self::SLUG) return $parent;

        // WordPress rechecks the submenu after this filter, when the page callback is already resolved.
        remove_submenu_page('edit.php?post_type=' . self::PTYPE_NOTIFICATION, self::SLUG);

        return 'listdom';
    }

    public function output(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to view notification logs.', 'listdom'));

        // Paginate the history in send order, including sends within the same second.
        global $wpdb;
        $table = $wpdb->prefix . 'lsd_notification_logs';
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table");
        $pages = max(1, (int) ceil($total / 20));
        $page = min($pages, max(1, isset($_GET['paged']) ? absint($_GET['paged']) : 1));
        $logs = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", 20, ($page - 1) * 20));

        include $this->include_html_file('menus/notifications/logs.php', ['return_path' => true]);
    }
}
