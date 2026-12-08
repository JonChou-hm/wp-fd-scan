<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Conversation_Handler {

    private static $sessions_option = 'sentient_ai_sessions';

    public static function init() {
        add_action('init', [__CLASS__, 'ensure_tables_exist']);
        add_action('wp_ajax_sentient_ai_get_history', [__CLASS__, 'ajax_get_history']);
        add_action('wp_ajax_sentient_ai_clear_conversation', [__CLASS__, 'ajax_clear_conversation']);
        add_action('wp_ajax_sentient_ai_init_session', [__CLASS__, 'ajax_init_session']);
    }

    public static function ensure_tables_exist() {
        $cache_key = 'sentient_ai_conversations_table_exists';
        if (!get_transient($cache_key)) {
            global $wpdb;

            $table_name = $wpdb->prefix . 'sentient_ai_conversations';
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
            if (!$table_exists) {
                self::create_table();
            }
            set_transient($cache_key, true, HOUR_IN_SECONDS);
        }

        self::ensure_language_column();
    }

    public static function create_table() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id VARCHAR(64) NOT NULL,
            user_id BIGINT(20) UNSIGNED DEFAULT 0,
            message TEXT NOT NULL,
            role VARCHAR(20) NOT NULL,
            language VARCHAR(10) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_session (session_id),
            KEY idx_user (user_id),
            KEY idx_created (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Add the `language` column to existing conversation tables.
     * Idempotent and cached so it only checks once per hour.
     */
    public static function ensure_language_column() {
        $cache_key = 'sentient_ai_conversations_lang_col';
        if (get_transient($cache_key)) {
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'sentient_ai_conversations';

        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
        if (!$table_exists) {
            return;
        }

        $column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_name} LIKE %s", 'language'));
        if (!$column) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN language VARCHAR(10) DEFAULT '' AFTER role");
        }

        set_transient($cache_key, true, HOUR_IN_SECONDS);
    }

    public static function save_message($session_id, $role, $message, $user_id = 0, $language = '') {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';

        $wpdb->insert(
            $table_name,
            [
                'session_id' => sanitize_text_field($session_id),
                'user_id'    => intval($user_id),
                'role'       => in_array($role, ['user', 'assistant'], true) ? $role : 'user',
                'message'    => wp_kses_post($message),
                'language'   => sanitize_text_field($language),
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%d', '%s', '%s', '%s', '%s']
        );
    }

    public static function get_history($session_id, $limit = 10) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';
        $limit = max(1, intval($limit));

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT role, message, created_at FROM {$table_name} WHERE session_id = %s ORDER BY id ASC LIMIT %d",
                sanitize_text_field($session_id),
                $limit
            )
        );

        return $results ?: [];
    }

    public static function get_history_for_ai($session_id, $limit = 5) {
        $history = self::get_history($session_id, $limit);
        $formatted = [];

        foreach ($history as $row) {
            $formatted[] = [
                'role'    => $row->role === 'assistant' ? 'assistant' : 'user',
                'content' => $row->message,
            ];
        }

        return $formatted;
    }

    /**
     * Get the dominant language for a session (most-used non-empty language).
     *
     * @param string $session_id Session ID.
     * @return string Language code or '' if none recorded.
     */
    public static function get_session_language($session_id) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';

        $lang = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT language FROM {$table_name} WHERE session_id = %s AND language != '' GROUP BY language ORDER BY COUNT(*) DESC LIMIT 1",
                sanitize_text_field($session_id)
            )
        );

        return $lang ? sanitize_text_field($lang) : '';
    }

    public static function clear_conversation($session_id) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';

        $wpdb->delete(
            $table_name,
            ['session_id' => sanitize_text_field($session_id)],
            ['%s']
        );

        self::destroy_session($session_id);
    }

    public static function register_session($session_id) {
        $sessions = get_option(self::$sessions_option, []);
        $secret = bin2hex(random_bytes(32));
        $sessions[$session_id] = [
            'secret'    => $secret,
            'created'   => time(),
            'last_used' => time(),
        ];
        // Prune sessions older than 24 hours
        $cutoff = time() - DAY_IN_SECONDS;
        foreach ($sessions as $sid => $data) {
            if ($data['last_used'] < $cutoff) {
                unset($sessions[$sid]);
            }
        }
        update_option(self::$sessions_option, $sessions, false);
        return $secret;
    }

    public static function verify_session($session_id, $client_secret) {
        $sessions = get_option(self::$sessions_option, []);
        if (empty($sessions[$session_id])) {
            return false;
        }
        $stored = $sessions[$session_id];
        if (!hash_equals($stored['secret'], $client_secret)) {
            return false;
        }
        // Update last_used timestamp
        $sessions[$session_id]['last_used'] = time();
        update_option(self::$sessions_option, $sessions, false);
        return true;
    }

    public static function destroy_session($session_id) {
        $sessions = get_option(self::$sessions_option, []);
        if (isset($sessions[$session_id])) {
            unset($sessions[$session_id]);
            update_option(self::$sessions_option, $sessions, false);
        }
    }

    public static function ajax_init_session() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(\wp_unslash($_POST['nonce'])), 'sentient_ai_query_nonce')) {
            wp_send_json_error('Security check failed.');
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(\wp_unslash($_POST['session_id'])) : '';
        if (empty($session_id) || !preg_match('/^sess_[a-f0-9_]+$/', $session_id)) {
            wp_send_json_error('Invalid session ID format.');
        }

        $secret = self::register_session($session_id);
        wp_send_json_success(['session_secret' => $secret]);
    }

    public static function delete_old_conversations($days = 90) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table_name} WHERE created_at < %s",
                $date
            )
        );
    }

    public static function get_conversations($per_page = 20, $paged = 1, $search = '', $language = '') {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';
        $offset = (max(1, $paged) - 1) * $per_page;
        $language = sanitize_text_field($language);

        if ($search) {
            $like = '%' . $wpdb->esc_like($search) . '%';
            if ('' !== $language) {
                $results = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT session_id, user_id, MAX(language) as language, MIN(created_at) as started, MAX(created_at) as last_active, COUNT(*) as message_count
                         FROM {$table_name}
                         WHERE (session_id LIKE %s OR message LIKE %s) AND session_id IN (SELECT session_id FROM {$table_name} WHERE language = %s)
                         GROUP BY session_id, user_id
                         ORDER BY last_active DESC
                         LIMIT %d OFFSET %d",
                        $like, $like, $language, $per_page, $offset
                    )
                );
                $total = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(DISTINCT session_id) FROM {$table_name} WHERE (session_id LIKE %s OR message LIKE %s) AND session_id IN (SELECT session_id FROM {$table_name} WHERE language = %s)",
                        $like, $like, $language
                    )
                );
            } else {
                $results = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT session_id, user_id, MAX(language) as language, MIN(created_at) as started, MAX(created_at) as last_active, COUNT(*) as message_count
                         FROM {$table_name}
                         WHERE session_id LIKE %s OR message LIKE %s
                         GROUP BY session_id, user_id
                         ORDER BY last_active DESC
                         LIMIT %d OFFSET %d",
                        $like, $like, $per_page, $offset
                    )
                );
                $total = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(DISTINCT session_id) FROM {$table_name} WHERE session_id LIKE %s OR message LIKE %s",
                        $like, $like
                    )
                );
            }
        } else {
            if ('' !== $language) {
                $results = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT session_id, user_id, MAX(language) as language, MIN(created_at) as started, MAX(created_at) as last_active, COUNT(*) as message_count
                         FROM {$table_name}
                         WHERE session_id IN (SELECT session_id FROM {$table_name} WHERE language = %s)
                         GROUP BY session_id, user_id
                         ORDER BY last_active DESC
                         LIMIT %d OFFSET %d",
                        $language, $per_page, $offset
                    )
                );
                $total = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(DISTINCT session_id) FROM {$table_name} WHERE session_id IN (SELECT session_id FROM {$table_name} WHERE language = %s)",
                        $language
                    )
                );
            } else {
                $results = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT session_id, user_id, MAX(language) as language, MIN(created_at) as started, MAX(created_at) as last_active, COUNT(*) as message_count
                         FROM {$table_name}
                         GROUP BY session_id, user_id
                         ORDER BY last_active DESC
                         LIMIT %d OFFSET %d",
                        $per_page, $offset
                    )
                );
                $total = $wpdb->get_var("SELECT COUNT(DISTINCT session_id) FROM {$table_name}");
            }
        }

        return [
            'conversations' => $results ?: [],
            'total'         => (int) $total,
            'total_pages'   => ceil((int) $total / $per_page),
        ];
    }

    public static function get_conversation_messages($session_id) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT role, message, language, created_at FROM {$table_name} WHERE session_id = %s ORDER BY id ASC",
                sanitize_text_field($session_id)
            )
        ) ?: [];
    }

    public static function ajax_get_history() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(\wp_unslash($_POST['nonce'])), 'sentient_ai_query_nonce')) {
            wp_send_json_error('Security check failed.');
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(\wp_unslash($_POST['session_id'])) : '';
        if (empty($session_id)) {
            wp_send_json_success([]);
        }

        $session_secret = isset($_POST['session_secret']) ? sanitize_text_field(\wp_unslash($_POST['session_secret'])) : '';
        if (!self::verify_session($session_id, $session_secret)) {
            wp_send_json_error('Session verification failed.');
        }

        $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 50;
        $limit = min($limit, 100);
        $history = self::get_history($session_id, $limit);

        $formatted = [];
        foreach ($history as $row) {
            $formatted[] = [
                'sender' => $row->role === 'assistant' ? 'bot' : 'user',
                'text'   => esc_html($row->message),
            ];
        }

        wp_send_json_success($formatted);
    }

    public static function ajax_clear_conversation() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(\wp_unslash($_POST['nonce'])), 'sentient_ai_query_nonce')) {
            wp_send_json_error('Security check failed.');
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(\wp_unslash($_POST['session_id'])) : '';

        $session_secret = isset($_POST['session_secret']) ? sanitize_text_field(\wp_unslash($_POST['session_secret'])) : '';
        if (empty($session_id) || !self::verify_session($session_id, $session_secret)) {
            wp_send_json_error('Session verification failed.');
        }

        if (!empty($session_id)) {
            self::clear_conversation($session_id);
        }

        wp_send_json_success();
    }
}
