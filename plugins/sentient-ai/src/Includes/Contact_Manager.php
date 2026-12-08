<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Contact_Manager {

    public static function init() {
        add_action('init', [__CLASS__, 'ensure_table']);
        add_action('admin_menu', [__CLASS__, 'add_contacts_page'], 30);
    }

    public static function ensure_table() {
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_contacts';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$table}'") !== $table) {
            $charset = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE $table (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                session_id VARCHAR(64) NOT NULL,
                name VARCHAR(100) DEFAULT '',
                email VARCHAR(100) DEFAULT '',
                ip VARCHAR(45) DEFAULT '',
                query_count INT DEFAULT 0,
                last_seen DATETIME DEFAULT CURRENT_TIMESTAMP,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_session (session_id),
                KEY idx_email (email)
            ) $charset;";
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta($sql);
        }
    }

    public static function save_contact($session_id, $data = []) {
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_contacts';

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE session_id = %s", $session_id
        ));

        $fields = [
            'last_seen' => current_time('mysql'),
            'query_count' => $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}sentient_ai_logs WHERE session_id = %s", $session_id
            )) ?: 0,
        ];

        if (!empty($data['name'])) $fields['name'] = sanitize_text_field($data['name']);
        if (!empty($data['email'])) $fields['email'] = sanitize_email($data['email']);

        if ($existing) {
            $wpdb->update($table, $fields, ['session_id' => $session_id]);
        } else {
            $fields['session_id'] = $session_id;
            $fields['ip'] = filter_input(INPUT_SERVER, 'REMOTE_ADDR', FILTER_VALIDATE_IP) ?: '';
            $fields['created_at'] = current_time('mysql');
            $wpdb->insert($table, $fields);
        }
    }

    public static function add_contacts_page() {
        // Menu registration now handled by Admin_UI grouped pages
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_contacts';
        $contacts = $wpdb->get_results("SELECT * FROM $table ORDER BY last_seen DESC LIMIT 100");

        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                        <?php esc_html_e('Contacts', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Visitor contact information collected from the chatbot', 'sentient-ai'); ?></p>
                </div>
            </div>
            <div class="sai-card">
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Name', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Email', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('IP', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Queries', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Last Seen', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($contacts)): ?>
                            <tr><td colspan="5"><div class="sai-empty"><h3><?php esc_html_e('No contacts yet', 'sentient-ai'); ?></h3><p><?php esc_html_e('Contacts appear when visitors use the pre-chat form.', 'sentient-ai'); ?></p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($contacts as $c): ?>
                                <tr>
                                    <td><strong><?php echo esc_html($c->name ?: '-'); ?></strong></td>
                                    <td><?php echo esc_html($c->email ?: '-'); ?></td>
                                    <td><code><?php echo esc_html($c->ip ?: '-'); ?></code></td>
                                    <td><span class="sai-badge purple"><?php echo esc_html($c->query_count); ?></span></td>
                                    <td><?php echo esc_html(gmdate('M j, Y g:i A', strtotime($c->last_seen))); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
    }
}
