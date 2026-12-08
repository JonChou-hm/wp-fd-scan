<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class MCP_Server {

    private static $api_key_option = 'sentient_ai_mcp_api_key';

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
        add_action('admin_menu', [__CLASS__, 'add_settings_section'], 20);
    }

    public static function register_routes() {
        register_rest_route('sentientai-mcp', '/v1', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_request'],
            'permission_callback' => '__return_true',
            'args'                => [
                'jsonrpc' => ['required' => true, 'type' => 'string'],
                'method'  => ['required' => true, 'type' => 'string'],
                'id'      => ['required' => false],
                'params'  => ['required' => false, 'type' => 'object'],
            ],
        ]);

        // SSE endpoint for streaming (MCP transport)
        register_rest_route('sentientai-mcp', '/v1/sse', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_sse'],
            'permission_callback' => '__return_true',
        ]);
    }

    private static function verify_api_key($request, $params = []) {
        $api_key = get_option(self::$api_key_option, '');
        if (empty($api_key)) {
            return new \WP_Error('mcp_no_key', 'MCP server has no API key configured. Please generate one in Settings.', ['status' => 403]);
        }
        $auth_header = $request->get_header('Authorization');
        $provided_key = '';
        if ($auth_header && preg_match('/Bearer\s+(.+)/i', $auth_header, $m)) {
            $provided_key = trim($m[1]);
        }
        if (empty($provided_key) || !hash_equals($api_key, $provided_key)) {
            return new \WP_Error('mcp_invalid_key', 'Invalid or missing API key.', ['status' => 401]);
        }
        return true;
    }

    private static function get_allowed_origin() {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if (empty($origin)) {
            return '';
        }
        $site_url = parse_url(home_url(), PHP_URL_HOST);
        $origin_host = parse_url($origin, PHP_URL_HOST);
        if ($origin_host === $site_url) {
            return $origin;
        }
        return '';
    }

    public static function handle_sse($request) {
        if (!get_option('sentient_ai_mcp_enabled', false)) {
            wp_send_json_error(['error' => 'MCP server is disabled'], 403);
        }

        $auth_check = self::verify_api_key($request);
        if (is_wp_error($auth_check)) {
            wp_send_json_error(['error' => $auth_check->get_error_message()], $auth_check->get_error_data('status'));
        }

        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }

        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
        $allowed_origin = self::get_allowed_origin();
        if ($allowed_origin) {
            header('Access-Control-Allow-Origin: ' . $allowed_origin);
            header('Access-Control-Allow-Headers: Authorization, Content-Type');
        }

        $endpoint = rest_url('sentientai-mcp/v1');
        echo "data: " . wp_json_encode(['endpoint' => $endpoint]) . "\n\n";
        if (function_exists('ob_end_flush')) {
            @ob_end_flush();
        }
        flush();

        $start = time();
        $timeout = 300; // 5 minutes max
        while ((time() - $start) < $timeout) {
            if (connection_aborted()) break;
            sleep(30);
            echo ": keepalive\n\n";
            flush();
        }
    }

    public static function handle_request($request) {
        // CORS headers for MCP clients
        $allowed_origin = self::get_allowed_origin();
        if ($allowed_origin) {
            header('Access-Control-Allow-Origin: ' . $allowed_origin);
            header('Access-Control-Allow-Headers: Authorization, Content-Type');
            header('Access-Control-Allow-Methods: POST, OPTIONS');
        }

        if (!get_option('sentient_ai_mcp_enabled', false)) {
            return self::jsonrpc_error(null, -32000, 'MCP server is disabled');
        }

        // Rate limiting: 60 requests per minute per IP (atomic increment)
        global $wpdb;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $rate_key = 'mcp_rate_' . md5($ip);
        $option_key = '_transient_' . $rate_key;

        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s AND option_value < %d",
            $option_key, 60
        ));
        $request_count = (int) get_transient($rate_key);

        if ($request_count === 0) {
            set_transient($rate_key, 1, 60);
        } elseif ($request_count >= 60) {
            return self::jsonrpc_error(null, -32003, 'Rate limit exceeded. Try again later.');
        }

        $jsonrpc = $request->get_param('jsonrpc');
        $method  = $request->get_param('method');
        $id      = $request->get_param('id');
        $params  = $request->get_param('params') ?? [];

        if ($jsonrpc !== '2.0') {
            return self::jsonrpc_error($id, -32600, 'Invalid JSON-RPC version');
        }

        // Authenticate via API key (Authorization header only)
        $auth_check = self::verify_api_key($request, $params);
        if (is_wp_error($auth_check)) {
            return self::jsonrpc_error($id, -32001, $auth_check->get_error_message());
        }

        switch ($method) {
            case 'initialize':
                return self::handle_initialize($id, $params);
            case 'tools/list':
                return self::handle_tools_list($id);
            case 'tools/call':
                return self::handle_tools_call($id, $params);
            case 'resources/list':
                return self::handle_resources_list($id);
            case 'resources/read':
                return self::handle_resources_read($id, $params);
            case 'prompts/list':
                return self::handle_prompts_list($id);
            case 'prompts/get':
                return self::handle_prompts_get($id, $params);
            case 'ping':
                return self::jsonrpc_success($id, new \stdClass());
            default:
                return self::jsonrpc_error($id, -32601, 'Method not found: ' . $method);
        }
    }

    private static function handle_initialize($id, $params) {
        return self::jsonrpc_success($id, [
            'protocolVersion' => '2024-11-05',
            'capabilities'    => [
                'tools'     => ['listChanged' => true],
                'resources' => ['subscribe' => true, 'listChanged' => true],
                'prompts'   => ['listChanged' => true],
            ],
            'serverInfo'      => [
                'name'    => 'sentient-ai',
                'version' => defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '1.0.0',
            ],
        ]);
    }

    private static function handle_tools_list($id) {
        $tools = [
            [
                'name'        => 'sentientai_chat',
                'description' => 'Send a message to the Sentient AI chatbot and get a response. Works like the website chatbot but programmatically.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'message'    => ['type' => 'string', 'description' => 'The user message to send to the chatbot'],
                        'session_id' => ['type' => 'string', 'description' => 'Optional session ID to maintain conversation context'],
                        'page_url'   => ['type' => 'string', 'description' => 'Optional page URL for content-aware responses'],
                    ],
                    'required' => ['message'],
                ],
            ],
            [
                'name'        => 'sentientai_search_faq',
                'description' => 'Search the FAQ database for matching questions and answers.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Search query to find matching FAQs'],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name'        => 'sentientai_list_faqs',
                'description' => 'List all FAQ entries in the database.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'description' => 'Maximum number of FAQs to return (default 50)'],
                    ],
                ],
            ],
            [
                'name'        => 'sentientai_create_faq',
                'description' => 'Create a new FAQ entry in the database.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'title'    => ['type' => 'string', 'description' => 'FAQ question/title'],
                        'content'  => ['type' => 'string', 'description' => 'FAQ answer/content'],
                        'keywords' => ['type' => 'string', 'description' => 'Comma-separated keywords for matching'],
                    ],
                    'required' => ['title', 'content'],
                ],
            ],
            [
                'name'        => 'sentientai_get_contacts',
                'description' => 'Retrieve contacts collected via the Pre-Chat Form.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'description' => 'Maximum contacts to return (default 50)'],
                    ],
                ],
            ],
            [
                'name'        => 'sentientai_get_stats',
                'description' => 'Get chatbot usage statistics including query count, top queries, and confidence scores.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'days' => ['type' => 'integer', 'description' => 'Number of days to look back (default 30)'],
                    ],
                ],
            ],
            [
                'name'        => 'sentientai_get_low_confidence',
                'description' => 'Get queries where the AI had low confidence — useful for improving FAQs.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'description' => 'Maximum results (default 20)'],
                    ],
                ],
            ],
            [
                'name'        => 'sentientai_manage_wp',
                'description' => 'Execute WordPress management commands (Autopilot). Admin only. Commands: create_post, list_posts, list_pages, list_plugins, activate_plugin, deactivate_plugin, create_page, get_site_info.',
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => [
                        'command' => ['type' => 'string', 'description' => 'The WordPress command to execute'],
                        'args'    => ['type' => 'object', 'description' => 'Arguments for the command'],
                    ],
                    'required' => ['command'],
                ],
            ],
        ];

        return self::jsonrpc_success($id, ['tools' => $tools]);
    }

    private static function handle_tools_call($id, $params) {
        $tool_name = $params['name'] ?? '';
        $arguments = $params['arguments'] ?? [];

        switch ($tool_name) {
            case 'sentientai_chat':
                return self::tool_chat($id, $arguments);
            case 'sentientai_search_faq':
                return self::tool_search_faq($id, $arguments);
            case 'sentientai_list_faqs':
                return self::tool_list_faqs($id, $arguments);
            case 'sentientai_create_faq':
                return self::tool_create_faq($id, $arguments);
            case 'sentientai_get_contacts':
                return self::tool_get_contacts($id, $arguments);
            case 'sentientai_get_stats':
                return self::tool_get_stats($id, $arguments);
            case 'sentientai_get_low_confidence':
                return self::tool_get_low_confidence($id, $arguments);
            case 'sentientai_manage_wp':
                return self::tool_manage_wp($id, $arguments);
            default:
                return self::jsonrpc_error($id, -32602, 'Unknown tool: ' . $tool_name);
        }
    }

    private static function tool_chat($id, $args) {
        $message   = sanitize_text_field($args['message'] ?? '');
        $session_id = sanitize_text_field($args['session_id'] ?? 'mcp_' . md5(wp_generate_password(16)));
        $page_url  = esc_url_raw($args['page_url'] ?? '');

        if (empty($message)) {
            return self::jsonrpc_error($id, -32602, 'Message is required');
        }

        $context_size = intval(get_option('sentient_ai_context_size', 5));
        $history = Conversation_Handler::get_history_for_ai($session_id, $context_size);
        foreach ($history as &$msg) {
            $sanitized = Prompt_Sanitizer::sanitize($msg['content']);
            $msg['content'] = $sanitized['clean'];
        }
        unset($msg);

        // Content-aware context from page_url
        $page_context = '';
        if (!empty($page_url) && get_option('sentient_ai_content_aware_enabled', false)) {
            $post_id = url_to_postid($page_url);
            if ($post_id) {
                $post = get_post($post_id);
                if ($post && $post->post_status === 'publish') {
                    $content = wp_strip_all_tags($post->post_content);
                    $excerpt = !empty($post->post_excerpt) ? $post->post_excerpt : wp_trim_words($content, 100);
                    $page_context = sprintf(
                        "\n\n[Page Context]\nTitle: %s\nURL: %s\nContent: %s\n[/Page Context]",
                        $post->post_title, $page_url, $excerpt
                    );
                }
            }
        }

        // Try FAQ match first
        $faq_response = self::match_faq($message);
        if ($faq_response) {
            $content = wp_strip_all_tags($faq_response['content']);
            Conversation_Handler::save_message($session_id, 'user', $message);
            Conversation_Handler::save_message($session_id, 'assistant', $content);

            return self::jsonrpc_success($id, [
                'reply'      => $content,
                'session_id' => $session_id,
                'source'     => 'faq',
                'faq_title'  => $faq_response['title'],
            ]);
        }

        // Try AI
        $provider = get_option('sentient_ai_ai_provider', 'openai');
        $api_key_map = [
            'openai'     => 'sentient_ai_assistant_api_key',
            'claude'     => 'sentient_ai_claude_api_key',
            'gemini'     => 'sentient_ai_gemini_api_key',
            'openrouter' => 'sentient_ai_openrouter_api_key',
            'huggingface'=> 'sentient_ai_huggingface_api_key',
        ];
        $has_key = !empty(get_option($api_key_map[$provider] ?? ''));

        if ($has_key) {
            $sentiment = Sentiment_Analyzer::analyze($message);
            $query_with_context = $page_context ? $message . $page_context : $message;
            $ai_result = self::get_ai_response($query_with_context, $history, $sentiment);
            $response = $ai_result['response'] ?? '';

            if ($response) {
                Conversation_Handler::save_message($session_id, 'user', $message);
                Conversation_Handler::save_message($session_id, 'assistant', $response);

                return self::jsonrpc_success($id, [
                    'reply'      => $response,
                    'session_id' => $session_id,
                    'source'     => 'ai',
                ]);
            }
        }

        // No FAQ match, no AI — friendly fallback
        return self::jsonrpc_success($id, [
            'reply'      => "I'm currently unable to process this request. Please try again later or contact our support team.",
            'session_id' => $session_id,
            'source'     => 'fallback',
        ]);
    }

    private static function tool_search_faq($id, $args) {
        $query = sanitize_text_field($args['query'] ?? '');
        if (empty($query)) {
            return self::jsonrpc_error($id, -32602, 'Query is required');
        }

        $faqs = get_posts([
            'post_type'      => 'sentient_ai_faq',
            'posts_per_page' => 20,
            'post_status'    => 'publish',
            's'              => $query,
        ]);

        $results = [];
        foreach ($faqs as $faq) {
            $keywords = get_post_meta($faq->ID, '_sentient_ai_faq_keywords', true);
            $results[] = [
                'id'       => $faq->ID,
                'title'    => $faq->post_title,
                'content'  => wp_strip_all_tags($faq->post_content),
                'keywords' => $keywords,
            ];
        }

        return self::jsonrpc_success($id, ['faqs' => $results, 'count' => count($results)]);
    }

    private static function tool_list_faqs($id, $args) {
        $limit = intval($args['limit'] ?? 50);
        $faqs = get_posts([
            'post_type'      => 'sentient_ai_faq',
            'posts_per_page' => $limit,
            'post_status'    => 'publish',
        ]);

        $results = [];
        foreach ($faqs as $faq) {
            $results[] = [
                'id'      => $faq->ID,
                'title'   => $faq->post_title,
                'content' => wp_strip_all_tags($faq->post_content),
            ];
        }

        return self::jsonrpc_success($id, ['faqs' => $results, 'count' => count($results)]);
    }

    private static function tool_create_faq($id, $args) {
        $title    = sanitize_text_field($args['title'] ?? '');
        $content  = sanitize_textarea_field($args['content'] ?? '');
        $keywords = sanitize_text_field($args['keywords'] ?? '');

        if (empty($title) || empty($content)) {
            return self::jsonrpc_error($id, -32602, 'Title and content are required');
        }

        $post_id = wp_insert_post([
            'post_type'    => 'sentient_ai_faq',
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => 'publish',
        ]);

        if (is_wp_error($post_id)) {
            return self::jsonrpc_error($id, -32603, 'Failed to create FAQ: ' . $post_id->get_error_message());
        }

        if ($keywords) {
            update_post_meta($post_id, '_sentient_ai_faq_keywords', $keywords);
        }

        return self::jsonrpc_success($id, [
            'id'      => $post_id,
            'title'   => $title,
            'message' => 'FAQ created successfully',
        ]);
    }

    private static function tool_get_contacts($id, $args) {
        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            return self::jsonrpc_error($id, -32001, 'Admin access required to retrieve contacts.');
        }
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_contacts';
        $limit = intval($args['limit'] ?? 50);

        $contacts = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$table} ORDER BY last_seen DESC LIMIT %d", $limit)
        );

        return self::jsonrpc_success($id, ['contacts' => $contacts ?: [], 'count' => count($contacts)]);
    }

    private static function tool_get_stats($id, $args) {
        global $wpdb;
        $days = intval($args['days'] ?? 30);
        $log_table = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$log_table} WHERE created_at >= %s", $date
        ));

        $avg_confidence = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(confidence) FROM {$log_table} WHERE created_at >= %s AND confidence > 0", $date
        ));

        $top_queries = $wpdb->get_results($wpdb->prepare(
            "SELECT query_text, COUNT(*) as cnt FROM {$log_table} WHERE created_at >= %s GROUP BY query_text ORDER BY cnt DESC LIMIT 10",
            $date
        ));

        return self::jsonrpc_success($id, [
            'total_queries'    => intval($total),
            'avg_confidence'   => $avg_confidence ? round(floatval($avg_confidence), 1) : 0,
            'top_queries'      => $top_queries ?: [],
            'period_days'      => $days,
        ]);
    }

    private static function tool_get_low_confidence($id, $args) {
        global $wpdb;
        $limit = intval($args['limit'] ?? 20);
        $log_table = $wpdb->prefix . 'sentient_ai_logs';

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT query_text, response_text, confidence, created_at FROM {$log_table} WHERE confidence > 0 AND confidence < 50 ORDER BY confidence ASC LIMIT %d",
            $limit
        ));

        return self::jsonrpc_success($id, ['queries' => $results ?: [], 'count' => count($results)]);
    }

    private static function tool_manage_wp($id, $args) {
        $command = sanitize_text_field($args['command'] ?? '');
        $cmd_args = $args['args'] ?? [];

        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            return self::jsonrpc_error($id, -32001, 'Admin access required for WordPress management commands');
        }

        if (empty($command)) {
            return self::jsonrpc_error($id, -32602, 'Command is required');
        }

        $allowed_commands = ['create_post', 'list_posts', 'list_pages', 'list_plugins', 'activate_plugin', 'deactivate_plugin', 'create_page', 'get_site_info'];
        if (!in_array($command, $allowed_commands, true)) {
            return self::jsonrpc_error($id, -32602, 'Unknown command: ' . $command . '. Allowed: ' . implode(', ', $allowed_commands));
        }

        $result = Autopilot_Agent::execute_action($command, wp_json_encode($cmd_args));

        return self::jsonrpc_success($id, [
            'content' => [
                ['type' => 'text', 'text' => $result['message'] ?? 'Command executed'],
            ],
            'command' => $command,
            'success' => $result['success'] ?? true,
        ]);
    }

    private static function handle_resources_list($id) {
        $resources = [
            [
                'uri'         => 'sentientai://faqs',
                'name'        => 'FAQ Database',
                'description' => 'All FAQ entries in the Sentient AI knowledge base',
                'mimeType'    => 'application/json',
            ],
            [
                'uri'         => 'sentientai://stats',
                'name'        => 'Usage Statistics',
                'description' => 'Chatbot usage statistics and analytics',
                'mimeType'    => 'application/json',
            ],
            [
                'uri'         => 'sentientai://contacts',
                'name'        => 'Collected Contacts',
                'description' => 'Visitor contacts collected via the Pre-Chat Form',
                'mimeType'    => 'application/json',
            ],
        ];

        return self::jsonrpc_success($id, ['resources' => $resources]);
    }

    private static function handle_resources_read($id, $params) {
        $uri = $params['uri'] ?? '';

        switch ($uri) {
            case 'sentientai://faqs':
                $faqs = get_posts(['post_type' => 'sentient_ai_faq', 'posts_per_page' => 100, 'post_status' => 'publish']);
                $data = array_map(function ($f) {
                    return ['id' => $f->ID, 'title' => $f->post_title, 'content' => wp_strip_all_tags($f->post_content)];
                }, $faqs);
                return self::jsonrpc_success($id, ['contents' => [['uri' => $uri, 'mimeType' => 'application/json', 'text' => wp_json_encode($data)]]]);

            case 'sentientai://stats':
                global $wpdb;
                $total = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sentient_ai_logs");
                return self::jsonrpc_success($id, ['contents' => [['uri' => $uri, 'mimeType' => 'application/json', 'text' => wp_json_encode(['total_queries' => intval($total)])]]]);

            case 'sentientai://contacts':
                global $wpdb;
                $contacts = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}sentient_ai_contacts ORDER BY last_seen DESC LIMIT 100");
                return self::jsonrpc_success($id, ['contents' => [['uri' => $uri, 'mimeType' => 'application/json', 'text' => wp_json_encode($contacts ?: [])]]]);

            default:
                return self::jsonrpc_error($id, -32602, 'Unknown resource: ' . $uri);
        }
    }

    private static function handle_prompts_list($id) {
        $prompts = [
            [
                'name'        => 'sentientai_site_overview',
                'description' => 'Get an overview of the WordPress site including content, plugins, and chatbot status',
            ],
            [
                'name'        => 'sentientai_faq_improvement',
                'description' => 'Analyze low-confidence queries and suggest FAQ improvements',
            ],
        ];

        return self::jsonrpc_success($id, ['prompts' => $prompts]);
    }

    private static function handle_prompts_get($id, $params) {
        $name = $params['name'] ?? '';

        switch ($name) {
            case 'sentientai_site_overview':
                $site_name = get_bloginfo('name');
                $site_url  = home_url();
                $post_count = wp_count_posts()->publish;
                $faq_count = wp_count_posts('sentient_ai_faq')->publish ?? 0;
                $enabled = get_option('sentient_ai_assistant_enabled', false);
                $provider = get_option('sentient_ai_ai_provider', 'openai');

                $prompt = "Site: {$site_name} ({$site_url})\n";
                $prompt .= "Published posts: {$post_count}\n";
                $prompt .= "FAQ entries: {$faq_count}\n";
                $prompt .= "Chatbot enabled: " . ($enabled ? 'Yes' : 'No') . "\n";
                $prompt .= "AI Provider: {$provider}\n";
                $prompt .= "\nProvide a summary of this WordPress site's configuration and content.";

                return self::jsonrpc_success($id, [
                    'description' => 'Site overview',
                    'messages'    => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $prompt]]],
                ]);

            case 'sentientai_faq_improvement':
                global $wpdb;
                $low = $wpdb->get_results(
                    "SELECT query_text, confidence FROM {$wpdb->prefix}sentient_ai_logs WHERE confidence > 0 AND confidence < 50 ORDER BY confidence ASC LIMIT 10"
                );
                $list = '';
                foreach ($low as $row) {
                    $list .= "- \"{$row->query_text}\" (confidence: {$row->confidence}%)\n";
                }
                $prompt = "These queries had low confidence. Suggest new FAQ entries to answer them:\n\n{$list}";

                return self::jsonrpc_success($id, [
                    'description' => 'FAQ improvement suggestions',
                    'messages'    => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $prompt]]],
                ]);

            default:
                return self::jsonrpc_error($id, -32602, 'Unknown prompt: ' . $name);
        }
    }

    // Helpers

    private static function match_faq($query) {
        $faqs = get_posts([
            'post_type'      => 'sentient_ai_faq',
            'posts_per_page' => 50,
            'post_status'    => 'publish',
        ]);

        foreach ($faqs as $faq) {
            $keywords = get_post_meta($faq->ID, '_sentient_ai_faq_keywords', true);
            if (!$keywords) continue;
            $keyword_array = array_map('trim', explode(',', $keywords));
            foreach ($keyword_array as $keyword) {
                if (empty($keyword)) continue;
                $pattern = '/\b' . preg_quote($keyword, '/') . '\b/i';
                if (preg_match($pattern, $query)) {
                    return ['content' => wp_strip_all_tags($faq->post_content), 'id' => $faq->ID, 'title' => $faq->post_title];
                }
            }
        }
        return false;
    }

    private static function get_ai_response($query, $history = [], $sentiment = []) {
        $provider = get_option('sentient_ai_ai_provider', 'openai');
        $custom_prompt = get_option('sentient_ai_custom_system_prompt', '');
        $base_prompt = !empty($custom_prompt) ? $custom_prompt : Empathy_Prompter::get_default_base_prompt();
        $system_prompt = Empathy_Prompter::get_system_prompt($sentiment['emotion'] ?? 'neutral', $base_prompt, $sentiment['confidence'] ?? 0);
        $response = false;

        switch ($provider) {
            case 'claude':
                if (get_option('sentient_ai_claude_api_key')) {
                    $response = Claude_Client::get_response($query, $history, $system_prompt);
                }
                break;
            case 'gemini':
                if (get_option('sentient_ai_gemini_api_key')) {
                    $response = Gemini_Client::get_response($query, $history, $system_prompt);
                }
                break;
            case 'openrouter':
                if (get_option('sentient_ai_openrouter_api_key')) {
                    $response = OpenRouter_Client::get_response($query, $history, $system_prompt);
                }
                break;
            case 'huggingface':
                if (get_option('sentient_ai_huggingface_api_key')) {
                    $response = HuggingFace_Client::get_response($query, $history, $system_prompt);
                }
                break;
            case 'openai':
            default:
                if (get_option('sentient_ai_assistant_api_key')) {
                    $assistant_id = get_option('sentient_ai_openai_assistant_id');
                    $response = OpenAI_Client::get_response($query, $assistant_id, $history, $system_prompt);
                }
                break;
        }

        if (is_array($response) && !empty($response['error'])) {
            $error_message = $response['message'] ?? 'Unknown error';
            Logger::debug_log("[sentientai] API error ({$provider}): " . $error_message);

            $error_data = [
                'provider'  => $provider,
                'model'     => get_option("sentient_ai_{$provider}_model", ''),
                'error'     => $error_message,
                'status'    => $response['status'] ?? 0,
                'timestamp' => current_time('mysql'),
            ];

            set_transient('sentient_ai_last_api_error', $error_data, 7 * DAY_IN_SECONDS);

            if (!get_transient('sentient_ai_error_email_sent')) {
                set_transient('sentient_ai_error_email_sent', true, 7 * DAY_IN_SECONDS);

                $admin_email = get_option('admin_email');
                $site_name   = get_bloginfo('name');
                $model       = $error_data['model'] ?: 'N/A';
                $status_code = isset($error_data['status']) ? $error_data['status'] : 0;
                $subject     = "[Sentient AI] API Error — {$provider} ({$status_code})";

                $body  = "AI Provider Error Report\n";
                $body .= "========================\n\n";
                $body .= "Site:       {$site_name}\n";
                $body .= "Provider:   {$provider}\n";
                $body .= "Model:      {$model}\n";
                $body .= "Error:      {$error_message}\n";
                $body .= "HTTP Status: {$status_code}\n";
                $body .= "Time:       " . $error_data['timestamp'] . "\n\n";
                $body .= "Please check your API key and billing for the {$provider} provider.\n";
                $body .= "Settings: " . admin_url('admin.php?page=sentientai-settings&tab=providers');

                wp_mail($admin_email, $subject, $body);
            }

            $contact_link = get_option('sentient_ai_whatsapp_number')
                ? 'https://wa.me/' . preg_replace('/[^0-9]/', '', get_option('sentient_ai_whatsapp_number'))
                : '';
            $msg = esc_html__("I'm currently unable to process this request. Please try again later or contact our support team.", 'sentient-ai');
            if ($contact_link) {
                $msg .= ' <a href="' . esc_url($contact_link) . '" target="_blank" rel="noopener noreferrer" style="color:#6366f1;font-weight:600;text-decoration:underline;">' . esc_html__('Contact us on WhatsApp', 'sentient-ai') . '</a>';
            }
            return [
                'response' => $msg,
                'sources'  => [],
            ];
        }

        if (!$response) {
            Logger::debug_log('[sentientai] No valid AI response received.');
            $api_key_map = [
                'openai'     => 'sentient_ai_assistant_api_key',
                'claude'     => 'sentient_ai_claude_api_key',
                'gemini'     => 'sentient_ai_gemini_api_key',
                'openrouter' => 'sentient_ai_openrouter_api_key',
                'huggingface'=> 'sentient_ai_huggingface_api_key',
            ];
            $has_key = !empty(get_option($api_key_map[$provider] ?? ''));
            if (!$has_key) {
                $contact_link = get_option('sentient_ai_whatsapp_number')
                    ? 'https://wa.me/' . preg_replace('/[^0-9]/', '', get_option('sentient_ai_whatsapp_number'))
                    : '';
                $msg = esc_html__("I'm currently unable to process this request. Please try again later or contact our support team.", 'sentient-ai');
                if ($contact_link) {
                    $msg .= ' <a href="' . esc_url($contact_link) . '" target="_blank" rel="noopener noreferrer" style="color:#6366f1;font-weight:600;text-decoration:underline;">' . esc_html__('Contact us on WhatsApp', 'sentient-ai') . '</a>';
                }
                return [
                    'response' => $msg,
                    'sources'  => [],
                ];
            }
            return [
                'response' => esc_html__('Sorry, our assistant is temporarily unavailable. Please try again later.', 'sentient-ai'),
                'sources'  => [],
            ];
        }

        return ['response' => $response, 'sources' => []];
    }

    private static function generate_api_key() {
        return 'sai_' . bin2hex(random_bytes(32));
    }

    public static function add_settings_section() {
        // Menu registration now handled by Admin_UI grouped pages
    }

    public static function render_settings_page() {
        if (isset($_POST['sentient_ai_mcp_regenerate_key']) && check_admin_referer('sentientai_mcp')) {
            update_option(self::$api_key_option, self::generate_api_key());
        }
        if (isset($_POST['sentient_ai_mcp_save']) && check_admin_referer('sentientai_mcp')) {
            update_option('sentient_ai_mcp_enabled', intval($_POST['sentient_ai_mcp_enabled'] ?? 0));
        }

        $enabled = get_option('sentient_ai_mcp_enabled', false);
        $api_key = get_option(self::$api_key_option, '');
        $endpoint = rest_url('sentientai-mcp/v1');
        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                        <?php esc_html_e('MCP Server', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Connect AI agents (Claude, Cursor, etc.) to your WordPress site via Model Context Protocol', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Server Configuration', 'sentient-ai'); ?></h2>
                        <p><?php esc_html_e('Enable the MCP server and configure authentication', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <form method="post">
                        <?php wp_nonce_field('sentientai_mcp'); ?>
                        <div class="sai-field">
                            <div class="sai-toggle-row">
                                <label class="sai-toggle"><input type="hidden" name="sentient_ai_mcp_enabled" value="0" /><input type="checkbox" name="sentient_ai_mcp_enabled" value="1" <?php checked(1, $enabled); ?> /><span></span></label>
                                <div class="sai-toggle-text"><strong><?php esc_html_e('Enable MCP Server', 'sentient-ai'); ?></strong><span><?php esc_html_e('Expose Sentient AI capabilities via the Model Context Protocol', 'sentient-ai'); ?></span></div>
                            </div>
                        </div>
                        <div class="sai-field">
                            <label class="sai-label"><?php esc_html_e('Endpoint URL', 'sentient-ai'); ?></label>
                            <input type="text" class="sai-input" value="<?php echo esc_attr($endpoint); ?>" readonly style="background:#f8fafc;" />
                            <p class="sai-desc"><?php esc_html_e('Use this URL in your MCP client configuration.', 'sentient-ai'); ?></p>
                        </div>
                        <div class="sai-field">
                            <label class="sai-label"><?php esc_html_e('API Key', 'sentient-ai'); ?></label>
                            <div style="display:flex;gap:10px;align-items:center;">
                                <input type="text" class="sai-input" value="<?php echo esc_attr($api_key); ?>" readonly style="background:#f8fafc;flex:1;font-family:monospace;" />
                                <button type="submit" name="sentient_ai_mcp_regenerate_key" value="1" class="sai-submit-btn" style="padding:10px 16px;font-size:13px;white-space:nowrap;" onclick="return confirm('<?php esc_attr_e('Generate a new key? The old key will stop working immediately.', 'sentient-ai'); ?>');"><?php esc_html_e('Regenerate Key', 'sentient-ai'); ?></button>
                            </div>
                            <p class="sai-desc"><?php esc_html_e('Required for authentication. Send as Bearer token in Authorization header.', 'sentient-ai'); ?></p>
                        </div>
                        <button type="submit" name="sentient_ai_mcp_save" value="1" class="sai-submit-btn" style="margin-top:16px;">
                            <?php esc_html_e('Save Settings', 'sentient-ai'); ?>
                        </button>
                    </form>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Available Tools', 'sentient-ai'); ?></h2>
                        <p><?php esc_html_e('What AI agents can do when connected to your site', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <table style="width:100%;border-collapse:collapse;font-size:14px;">
                        <tr style="background:#f8fafc;"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb;">sentientai_chat</td><td style="padding:10px 14px;border:1px solid #e5e7eb;"><?php esc_html_e('Send a message to the chatbot and get a response', 'sentient-ai'); ?></td></tr>
                        <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb;">sentientai_search_faq</td><td style="padding:10px 14px;border:1px solid #e5e7eb;"><?php esc_html_e('Search the FAQ database', 'sentient-ai'); ?></td></tr>
                        <tr style="background:#f8fafc;"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb;">sentientai_list_faqs</td><td style="padding:10px 14px;border:1px solid #e5e7eb;"><?php esc_html_e('List all FAQ entries', 'sentient-ai'); ?></td></tr>
                        <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb;">sentientai_create_faq</td><td style="padding:10px 14px;border:1px solid #e5e7eb;"><?php esc_html_e('Create a new FAQ entry', 'sentient-ai'); ?></td></tr>
                        <tr style="background:#f8fafc;"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb;">sentientai_get_contacts</td><td style="padding:10px 14px;border:1px solid #e5e7eb;"><?php esc_html_e('Retrieve pre-chat form contacts', 'sentient-ai'); ?></td></tr>
                        <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb;">sentientai_get_stats</td><td style="padding:10px 14px;border:1px solid #e5e7eb;"><?php esc_html_e('Get usage statistics', 'sentient-ai'); ?></td></tr>
                        <tr style="background:#f8fafc;"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb;">sentientai_get_low_confidence</td><td style="padding:10px 14px;border:1px solid #e5e7eb;"><?php esc_html_e('Get low-confidence queries for FAQ improvement', 'sentient-ai'); ?></td></tr>
                        <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb;">sentientai_manage_wp</td><td style="padding:10px 14px;border:1px solid #e5e7eb;"><?php esc_html_e('Execute WordPress management commands (admin only)', 'sentient-ai'); ?></td></tr>
                    </table>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Client Configuration Examples', 'sentient-ai'); ?></h2>
                        <p><?php esc_html_e('Add these to your MCP client config (e.g. Claude Desktop, Cursor)', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <h3 style="margin:0 0 8px;font-size:14px;color:#374151;">Claude Desktop (claude_desktop_config.json)</h3>
                    <pre style="background:#1e293b;color:#e2e8f0;padding:16px;border-radius:8px;font-size:13px;overflow-x:auto;margin-bottom:20px;"><?php echo esc_html(wp_json_encode([
                        'mcpServers' => [
                            'sentient-ai' => [
                                'url'  => $endpoint,
                                'headers' => [
                                    'Authorization' => 'Bearer ' . ($api_key ?: 'YOUR_API_KEY'),
                                ],
                            ],
                        ],
                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>

                    <h3 style="margin:0 0 8px;font-size:14px;color:#374151;">Cursor (.cursor/mcp.json)</h3>
                    <pre style="background:#1e293b;color:#e2e8f0;padding:16px;border-radius:8px;font-size:13px;overflow-x:auto;"><?php echo esc_html(wp_json_encode([
                        'mcpServers' => [
                            'sentient-ai' => [
                                'url'  => $endpoint,
                                'headers' => [
                                    'Authorization' => 'Bearer ' . ($api_key ?: 'YOUR_API_KEY'),
                                ],
                            ],
                        ],
                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
                </div>
            </div>
        </div>
        <?php
    }

    private static function jsonrpc_success($id, $result) {
        return new \WP_REST_Response([
            'jsonrpc' => '2.0',
            'id'      => $id,
            'result'  => $result,
        ], 200);
    }

    private static function jsonrpc_error($id, $code, $message) {
        return new \WP_REST_Response([
            'jsonrpc' => '2.0',
            'id'      => $id,
            'error'   => ['code' => $code, 'message' => $message],
        ], 200);
    }
}
