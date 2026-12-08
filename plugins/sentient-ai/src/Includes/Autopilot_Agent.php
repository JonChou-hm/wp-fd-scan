<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Autopilot_Agent {

    /**
     * Intent patterns for classification
     */
    private static $intents = [
        'check_updates' => [
            'patterns' => ['update', 'updates', 'plugin update', 'theme update', 'outdated', 'new version'],
            'action' => 'check_updates',
            'description' => 'Check for plugin and theme updates',
        ],
        'find_broken_images' => [
            'patterns' => ['broken image', 'missing image', 'broken img', 'image not found', 'image error'],
            'action' => 'find_broken_images',
            'description' => 'Find posts with broken images',
        ],
        'list_posts' => [
            'patterns' => ['list post', 'list page', 'show post', 'show page', 'find post', 'find page', 'search post', 'search page'],
            'action' => 'list_posts',
            'description' => 'List or search posts/pages',
        ],
        'create_post' => [
            'patterns' => ['create post', 'create page', 'new post', 'new page', 'write post', 'write page', 'draft post', 'draft page', 'create a', 'write a'],
            'action' => 'create_post',
            'description' => 'Create a new post or page (draft)',
            'requires_approval' => true,
        ],
        'check_security' => [
            'patterns' => ['security', 'vulnerability', 'vulnerable', 'security check', 'scan security', 'security scan'],
            'action' => 'check_security',
            'description' => 'Check for security vulnerabilities',
        ],
        'clear_cache' => [
            'patterns' => ['clear cache', 'purge cache', 'flush cache', 'reset cache'],
            'action' => 'clear_cache',
            'description' => 'Clear site transients and cache',
            'requires_approval' => true,
        ],
        'get_stats' => [
            'patterns' => ['site stats', 'statistics', 'how many post', 'how many page', 'site info', 'site overview'],
            'action' => 'get_stats',
            'description' => 'Get site statistics',
        ],
        'check_health' => [
            'patterns' => ['site health', 'health check', 'system status', 'php version', 'wordpress version', 'check health', 'site info'],
            'action' => 'check_health',
            'description' => 'Check site health and system info',
        ],
        'manage_faqs' => [
            'patterns' => ['list faq', 'show faq', 'how many faq', 'faq count', 'faq status'],
            'action' => 'manage_faqs',
            'description' => 'View FAQ statistics',
        ],
        'check_logs' => [
            'patterns' => ['show log', 'view log', 'query log', 'chat log', 'recent query', 'recent queries', 'show queries'],
            'action' => 'check_logs',
            'description' => 'View recent chat logs',
        ],
        'generate_schema' => [
            'patterns' => ['generate schema', 'add schema', 'create schema', 'schema markup', 'schema for', 'add structured data'],
            'action' => 'generate_schema',
            'description' => 'Generate schema markup for a post',
            'requires_approval' => true,
        ],
        'list_schema' => [
            'patterns' => ['schema status', 'schema list', 'show schema', 'which posts have schema', 'schema overview'],
            'action' => 'list_schema_status',
            'description' => 'View schema status across posts',
        ],
        'validate_schema' => [
            'patterns' => ['validate schema', 'check schema', 'schema valid', 'schema errors', 'verify schema'],
            'action' => 'validate_schema',
            'description' => 'Validate schema markup for a post',
        ],
    ];

    /**
     * Classify user intent from query
     *
     * @param string $query
     * @return array|null ['intent' => string, 'action' => string, 'confidence' => float]
     */
    public static function classify_intent($query) {
        if (!\get_option('sentient_ai_autopilot_enabled', true)) {
            return null;
        }

        $query_lower = strtolower($query);
        $best_match = null;
        $best_score = 0;

        // Direct action-name match (e.g. "list_posts", "create_post", "check_updates")
        foreach (self::$intents as $intent => $config) {
            if ($query_lower === $config['action'] || $query_lower === $intent) {
                return [
                    'intent'      => $intent,
                    'action'      => $config['action'],
                    'description' => $config['description'],
                    'confidence'  => 1.0,
                    'requires_approval' => $config['requires_approval'] ?? false,
                ];
            }
        }

        foreach (self::$intents as $intent => $config) {
            $score = 0;
            foreach ($config['patterns'] as $pattern) {
                if (strpos($query_lower, $pattern) !== false) {
                    $score += strlen($pattern);
                }
            }

            if ($score > $best_score) {
                $best_score = $score;
                $best_match = [
                    'intent'      => $intent,
                    'action'      => $config['action'],
                    'description' => $config['description'],
                    'confidence'  => min(1.0, $score / 10),
                    'requires_approval' => $config['requires_approval'] ?? false,
                ];
            }
        }

        if ($best_match && $best_match['confidence'] >= 0.3) {
            return $best_match;
        }

        return null;
    }

    /**
     * Execute an autopilot action
     *
     * @param string $action
     * @param string $query Original query for context
     * @return array ['success' => bool, 'message' => string, 'data' => mixed]
     */
    public static function execute_action($action, $query = '') {
        // Check permissions
        if (!\current_user_can('manage_options')) {
            return [
                'success' => false,
                'message' => \esc_html__('You need administrator permissions to use Autopilot actions.', 'sentient-ai'),
            ];
        }

        // Check if action requires approval
        $intent = self::get_intent_config($action);
        if ($intent && !empty($intent['requires_approval'])) {
            $approval_key = 'sentient_ai_autopilot_approval_' . md5($action . $query);
            if (!\get_transient($approval_key)) {
                return [
                    'success'       => true,
                    'message'       => \esc_html__('This action requires approval. Please confirm.', 'sentient-ai'),
                    'needs_approval' => true,
                    'action'        => $action,
                    'query'         => $query,
                ];
            }
            \delete_transient($approval_key);
        }

        // Log the action
        self::log_action($action, $query);

        // Execute the action
        switch ($action) {
            case 'check_updates':
                return WP_Actions::check_updates();
            case 'find_broken_images':
                return WP_Actions::find_broken_images();
            case 'list_posts':
                return WP_Actions::list_posts($query);
            case 'create_post':
                return WP_Actions::create_post($query);
            case 'check_security':
                return WP_Actions::check_security();
            case 'clear_cache':
                return WP_Actions::clear_cache();
            case 'get_stats':
                return WP_Actions::get_stats();
            case 'check_health':
                return WP_Actions::check_health();
            case 'manage_faqs':
                return WP_Actions::manage_faqs();
            case 'check_logs':
                return WP_Actions::check_logs();
            case 'generate_schema':
                return WP_Actions::generate_schema($query);
            case 'list_schema_status':
                return WP_Actions::list_schema_status();
            case 'validate_schema':
                return WP_Actions::validate_schema($query);
            default:
                return [
                    'success' => false,
                    'message' => \esc_html__('Unknown action.', 'sentient-ai'),
                ];
        }
    }

    /**
     * Approve an action
     *
     * @param string $action
     * @param string $query
     * @return void
     */
    public static function approve_action($action, $query = '') {
        $approval_key = 'sentient_ai_autopilot_approval_' . md5($action . $query);
        \set_transient($approval_key, 1, 300); // 5 minutes to execute
    }

    /**
     * Get intent configuration
     *
     * @param string $action
     * @return array|null
     */
    private static function get_intent_config($action) {
        foreach (self::$intents as $intent => $config) {
            if ($config['action'] === $action) {
                return $config;
            }
        }
        return null;
    }

    /**
     * Log an autopilot action
     *
     * @param string $action
     * @param string $query
     */
    private static function log_action($action, $query) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_autopilot_log';

        // Create table if not exists
        self::ensure_log_table();

        $wpdb->insert(
            $table_name,
            [
                'action'     => sanitize_text_field($action),
                'query'      => wp_strip_all_tags($query),
                'user_id'    => \get_current_user_id(),
                'created_at' => \current_time('mysql'),
            ],
            ['%s', '%s', '%d', '%s']
        );
    }

    /**
     * Ensure autopilot log table exists
     */
    public static function ensure_log_table() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_autopilot_log';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            action VARCHAR(50) NOT NULL,
            query TEXT NOT NULL,
            user_id BIGINT(20) UNSIGNED DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_action (action),
            KEY idx_created (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Get autopilot activity log
     *
     * @param int $limit
     * @return array
     */
    public static function get_activity_log($limit = 20) {
        global $wpdb;

        self::ensure_log_table();

        $table_name = $wpdb->prefix . 'sentient_ai_autopilot_log';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT l.*, u.display_name as user_name
                 FROM {$table_name} l
                 LEFT JOIN {$wpdb->users} u ON l.user_id = u.ID
                 ORDER BY l.created_at DESC
                 LIMIT %d",
                $limit
            )
        ) ?: [];
    }

    /**
     * Get autopilot statistics
     *
     * @return array
     */
    public static function get_stats() {
        global $wpdb;

        self::ensure_log_table();

        $table_name = $wpdb->prefix . 'sentient_ai_autopilot_log';

        $total = $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");

        $by_action = $wpdb->get_results(
            "SELECT action, COUNT(*) as count FROM {$table_name} GROUP BY action ORDER BY count DESC"
        );

        $today = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_name} WHERE created_at >= %s",
                \current_time('Y-m-d', true)
            )
        );

        return [
            'total_actions' => intval($total),
            'today_actions' => intval($today),
            'by_action'     => $by_action ?: [],
        ];
    }

    /**
     * Get available actions for admin display
     *
     * @return array
     */
    public static function get_available_actions() {
        $actions = [];
        foreach (self::$intents as $intent => $config) {
            $actions[] = [
                'intent'      => $intent,
                'action'      => $config['action'],
                'description' => $config['description'],
                'requires_approval' => $config['requires_approval'] ?? false,
            ];
        }
        return $actions;
    }
}
