<?php
if (!defined('ABSPATH')) exit;

class DFUXWHLA_Logging {
    private static function table($name) {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    public static function auth_log($action, $user_id=0, $context=[]) : void {
        global $wpdb;
        $t = self::table(DFUXWHLA_Suite::TABLE_AUTH_LOGS);
        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom logging table requires direct insert
        $wpdb->insert($t, [
            'action' => sanitize_key($action),
            'user_id' => (int)$user_id,
            'ip' => $remote_addr,
            'user_agent' => substr($user_agent, 0, 255),
            'context' => maybe_serialize(is_array($context) ? $context : []),
            'created_at' => DFUXWHLA_Helpers::now_mysql(),
        ]);
    }
}
