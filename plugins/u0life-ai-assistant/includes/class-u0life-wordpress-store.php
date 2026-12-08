<?php

if (!defined('ABSPATH')) {
    exit;
}

final class U0life_WordPress_Store
{
    const COMPONENT_NAME = 'u0life AI Assistant';
    const CMS_TYPE = 'wordpress';
    const DEFAULT_API_BASE_URL = 'https://u0life.com';
    const OPTION_KEY = 'u0life_wordpress_store_settings';
    const REST_NAMESPACE = 'u0life/v1';

    private static $instance;
    private $settings = array();

    public static function instance()
    {
        if (!self::$instance) self::$instance = new self();
        return self::$instance;
    }

    public static function activate()
    {
        $current = get_option(self::OPTION_KEY, array());
        update_option(self::OPTION_KEY, array_merge(self::default_settings(), is_array($current) ? $current : array()), false);
        self::ensure_workspace();
    }

    private static function default_settings()
    {
        return array(
            'installation_token' => '',
            'installation_identifier' => '',
            'component_id' => '',
            'operation_token' => self::generate_token('u0op'),
            'emergency_token' => self::generate_token('u0em'),
            'allow_writes' => true,
            'max_upload_bytes' => 10485760,
        );
    }

    private static function generate_token($prefix)
    {
        try {
            return $prefix . '_' . bin2hex(random_bytes(32));
        } catch (Exception $e) {
            return $prefix . '_' . wp_generate_password(64, false, false);
        }
    }

    private function __construct()
    {
        $stored = get_option(self::OPTION_KEY, array());
        $this->settings = array_merge(self::default_settings(), is_array($stored) ? $stored : array());
        add_action('rest_api_init', array($this, 'register_rest_routes'));
        add_action('admin_menu', array($this, 'register_admin_page'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('admin_post_u0life_wordpress_store_pair', array($this, 'handle_admin_pair'));
        add_filter('plugin_action_links_' . plugin_basename(U0LIFE_WP_STORE_FILE), array($this, 'plugin_action_links'));
    }

    private function save_settings()
    {
        update_option(self::OPTION_KEY, $this->settings, false);
    }

    public function register_admin_page()
    {
        add_options_page('u0life AI Assistant', 'u0life AI Assistant', 'manage_options', 'u0life-ai-assistant-store', array($this, 'render_admin_page'));
    }

    public function plugin_action_links($links)
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=u0life-ai-assistant-store')) . '">' . esc_html__('Settings') . '</a>');
        return $links;
    }

    public function enqueue_admin_assets($hook)
    {
        if ($hook !== 'settings_page_u0life-ai-assistant-store') return;
        wp_enqueue_style('u0life-ai-assistant-admin', plugins_url('assets/admin.css', U0LIFE_WP_STORE_FILE), array(), U0LIFE_WP_STORE_VERSION);
    }

    public function render_admin_page()
    {
        if (!current_user_can('manage_options')) return;
        $paired = $this->is_paired();
        $notice = sanitize_text_field(wp_unslash((string)($_GET['u0life_notice'] ?? '')));
        $error = sanitize_text_field(wp_unslash((string)($_GET['u0life_error'] ?? '')));
        ?>
        <div class="wrap u0life-admin">
            <header class="u0life-admin__header">
                <img class="u0life-admin__logo" src="<?php echo esc_url(plugins_url('assets/u0life-icon.svg', U0LIFE_WP_STORE_FILE)); ?>" alt="u0life">
                <div><h1>u0life AI Assistant</h1><p>WordPress <span class="u0life-admin__version">v<?php echo esc_html(U0LIFE_WP_STORE_VERSION); ?></span></p></div>
            </header>
            <?php if ($notice !== ''): ?><div class="notice notice-success"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
            <?php if ($error !== ''): ?><div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>
            <main class="u0life-admin__card">
                <?php if ($paired): ?>
                    <div class="u0life-admin__connected" role="status"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><div><strong>Подключено к u0life</strong><span><?php echo esc_html(home_url('/')); ?></span></div></div>
                    <p>Безопасная редакция работает только с разрешёнными записями, терминами, медиафайлами и настройками WordPress.</p>
                    <p><a class="u0life-admin__guide" href="https://u0life.com/integrations/cms/wordpress/" target="_blank" rel="noopener noreferrer">Инструкция по работе с плагином</a></p>
                    <p class="description">Для полного доступа к файлам, коду и базе используйте <a href="https://u0life.com/integrations/cms/wordpress-advanced/" target="_blank" rel="noopener noreferrer">u0life AI Assistant Advanced</a>.</p>
                    <details class="u0life-admin__reconnect"><summary>Переподключить</summary><?php $this->render_pairing_form(true); ?></details>
                <?php else: ?>
                    <h2>Подключить сайт</h2><p class="u0life-admin__lead">Вставьте код из проекта u0life.</p><?php $this->render_pairing_form(false); ?>
                <?php endif; ?>
            </main>
        </div>
        <?php
    }

    private function render_pairing_form($reconnect)
    {
        ?>
        <form class="u0life-admin__form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="u0life_wordpress_store_pair">
            <?php wp_nonce_field('u0life_wordpress_store_pair'); ?>
            <label for="u0life_store_pairing_code">Код подключения</label>
            <input id="u0life_store_pairing_code" name="pairing_code" type="text" required autocomplete="off" inputmode="text" placeholder="XXXX-XXXX" maxlength="16">
            <a class="u0life-admin__guide" href="https://u0life.com/integrations/cms/wordpress/" target="_blank" rel="noopener noreferrer">Как подключить компонент</a>
            <p class="description">Это безопасная и ограниченная версия для WordPress.org. <a href="https://u0life.com/integrations/cms/wordpress-advanced/" target="_blank" rel="noopener noreferrer">Полная версия WordPress</a> устанавливается отдельно.</p>
            <button type="submit" class="button button-primary button-hero"><?php echo esc_html($reconnect ? 'Переподключить' : 'Подключить'); ?></button>
        </form>
        <?php
    }

    public function handle_admin_pair()
    {
        if (!current_user_can('manage_options')) wp_die('Forbidden', '', array('response' => 403));
        check_admin_referer('u0life_wordpress_store_pair');
        $result = $this->pair(sanitize_text_field(wp_unslash((string)($_POST['pairing_code'] ?? ''))));
        $args = array('page' => 'u0life-ai-assistant-store');
        if (!empty($result['error'])) $args['u0life_error'] = $this->error_message($result);
        else $args['u0life_notice'] = 'Сайт подключён к u0life.';
        wp_safe_redirect(add_query_arg($args, admin_url('options-general.php')));
        exit;
    }

    private function error_message($result)
    {
        if (!is_array($result)) return 'Не удалось подключить сайт.';
        $message = trim((string)($result['message'] ?? ''));
        return $message !== '' ? $message : 'Не удалось подключить сайт. Создайте новый код в проекте u0life.';
    }

    public function register_rest_routes()
    {
        register_rest_route(self::REST_NAMESPACE, '/operations', array('methods' => WP_REST_Server::CREATABLE, 'callback' => array($this, 'rest_operation'), 'permission_callback' => array($this, 'authorize_operation_request')));
        register_rest_route(self::REST_NAMESPACE, '/upload', array('methods' => WP_REST_Server::CREATABLE, 'callback' => array($this, 'rest_upload'), 'permission_callback' => array($this, 'authorize_operation_request')));
        register_rest_route(self::REST_NAMESPACE, '/emergency', array('methods' => WP_REST_Server::CREATABLE, 'callback' => array($this, 'rest_emergency'), 'permission_callback' => array($this, 'authorize_emergency_request')));
    }

    public function authorize_operation_request($request)
    {
        return $this->check_bearer($request, false) ?: new WP_Error('u0life_unauthorized', 'Unauthorized', array('status' => 401));
    }

    public function authorize_emergency_request($request)
    {
        return $this->check_bearer($request, true) ?: new WP_Error('u0life_unauthorized', 'Unauthorized', array('status' => 401));
    }

    private function check_bearer($request, $allow_emergency)
    {
        $header = trim((string)$request->get_header('authorization'));
        if ($header === '') $header = trim((string)$request->get_header('x-u0life-authorization'));
        if (stripos($header, 'Bearer ') === 0) $header = trim(substr($header, 7));
        if ($header !== '' && hash_equals((string)$this->settings['operation_token'], $header)) return true;
        return $allow_emergency && $header !== '' && hash_equals((string)$this->settings['emergency_token'], $header);
    }

    public function rest_operation($request)
    {
        $body = $request->get_json_params();
        if (!is_array($body)) $body = array();
        $operation = sanitize_key((string)($body['operation'] ?? $request->get_param('operation')));
        $payload = isset($body['payload']) && is_array($body['payload']) ? $body['payload'] : $body;
        return rest_ensure_response($this->handle_operation($operation, $payload));
    }

    public function rest_upload($request)
    {
        $files = $request->get_file_params();
        $params = $request->get_params();
        return rest_ensure_response($this->store_upload((array)($files['file'] ?? array()), is_array($params) ? $params : array()));
    }

    public function rest_emergency($request)
    {
        $body = $request->get_json_params();
        $operation = sanitize_key((string)($body['operation'] ?? $request->get_param('operation')));
        if ($operation === 'health') return rest_ensure_response(array('operation' => 'health', 'status' => 'ok', 'health' => $this->safe_status()));
        if ($operation === 'disable_writes') {
            $this->settings['allow_writes'] = false;
            $this->save_settings();
            return rest_ensure_response(array('operation' => $operation, 'status' => 'ok', 'writes_enabled' => false));
        }
        if ($operation === 'clear_cache') return rest_ensure_response($this->clear_cache());
        return new WP_REST_Response(array(
            'operation' => $operation,
            'status' => 'failed',
            'error' => 'UnsupportedEmergencyOperation',
            'message' => 'This plugin does not support the requested emergency operation: ' . $operation . '.',
            'supported_operations' => array('health', 'disable_writes', 'clear_cache'),
            'component_version' => U0LIFE_WP_STORE_VERSION,
        ), 400);
    }

    private function handle_operation($operation, $payload)
    {
        switch ($operation) {
            case 'health': return array('operation' => $operation, 'status' => 'ok', 'health' => $this->safe_status());
            case 'capabilities': return array('operation' => $operation, 'status' => 'ok', 'capabilities' => $this->capabilities());
            case 'read_context': return array('operation' => $operation, 'status' => 'ok', 'context' => $this->read_context());
            case 'execute_actions': return $this->execute_action_plan((array)$payload);
            case 'cleanup_task_files': return $this->cleanup_task_files((array)$payload);
            case 'clear_cache': return $this->clear_cache();
            default:
                $capabilities = $this->capabilities();
                return array(
                    'operation' => $operation,
                    'status' => 'failed',
                    'error' => 'UnsupportedOperation',
                    'message' => 'This plugin does not support the requested operation: ' . $operation . '.',
                    'supported_operations' => array_values((array)$capabilities['operations']),
                    'component_version' => U0LIFE_WP_STORE_VERSION,
                );
        }
    }

    private function pair($pairing_code)
    {
        if (trim((string)$pairing_code) === '') return array('error' => 'PairingCodeMissing');
        $operationToken = self::generate_token('u0op');
        $response = $this->http_json(self::DEFAULT_API_BASE_URL . '/component-api/pair/', array(
            'pairing_code' => trim((string)$pairing_code),
            'component_name' => self::COMPONENT_NAME,
            'cms_type' => self::CMS_TYPE,
            'cms_version' => get_bloginfo('version'),
            'site_url' => home_url('/'),
            'operation_url' => $this->rest_url('operations'),
            'operation_token' => $operationToken,
            'upload_url' => $this->rest_url('upload'),
            'emergency_url' => $this->rest_url('emergency'),
            'capabilities' => $this->capabilities(),
        ));
        if (!empty($response['error'])) return $response;
        $data = isset($response['success']) && is_array($response['success']) ? $response['success'] : $response;
        if (empty($data['installation_token'])) return array('error' => 'PairResponseMissingInstallationToken');
        $oldWorkspace = self::workspace_paths()['base'];
        if (is_dir($oldWorkspace)) {
            $stats = array('files' => 0, 'bytes' => 0);
            $this->remove_directory($oldWorkspace, $stats);
        }
        $this->settings['operation_token'] = $operationToken;
        $this->settings['emergency_token'] = self::generate_token('u0em');
        $this->settings['installation_token'] = (string)$data['installation_token'];
        $this->settings['installation_identifier'] = (string)($data['installation_identifier'] ?? '');
        $this->settings['component_id'] = (string)($data['component_id'] ?? '');
        $this->save_settings();
        self::ensure_workspace();
        $this->heartbeat();
        $this->report_capabilities();
        return array('status' => 'paired', 'component_id' => $this->settings['component_id']);
    }

    private function heartbeat()
    {
        if (!$this->is_paired()) return array('error' => 'ComponentNotPaired');
        return $this->http_json(self::DEFAULT_API_BASE_URL . '/component-api/heartbeat/', array('health_status' => 'ok', 'cms_version' => get_bloginfo('version'), 'site_url' => home_url('/'), 'operation_url' => $this->rest_url('operations'), 'upload_url' => $this->rest_url('upload'), 'emergency_url' => $this->rest_url('emergency'), 'capabilities' => $this->capabilities()), $this->settings['installation_token']);
    }

    private function report_capabilities()
    {
        if (!$this->is_paired()) return array('error' => 'ComponentNotPaired');
        return $this->http_json(self::DEFAULT_API_BASE_URL . '/component-api/capabilities/', array('capabilities' => $this->capabilities()), $this->settings['installation_token']);
    }

    private function http_json($url, $payload, $token = '')
    {
        $headers = array('Content-Type' => 'application/json', 'Accept' => 'application/json');
        if ($token !== '') $headers['Authorization'] = 'Bearer ' . $token;
        $response = wp_remote_post($url, array('timeout' => 25, 'redirection' => 2, 'headers' => $headers, 'body' => wp_json_encode($payload)));
        if (is_wp_error($response)) return array('error' => 'HttpRequestFailed', 'message' => $response->get_error_message());
        $decoded = $this->decode_json_response_body((string)wp_remote_retrieve_body($response));
        return is_array($decoded) ? $decoded : array('error' => 'HttpResponseInvalid', 'http_status' => wp_remote_retrieve_response_code($response));
    }

    private function decode_json_response_body($body)
    {
        $decoded = json_decode(trim((string)$body), true);
        return is_array($decoded) ? $decoded : null;
    }

    private function execute_action_plan($payload)
    {
        $plan = is_array($payload['plan'] ?? null) ? (array)$payload['plan'] : $payload;
        $engine = $this->wordpress_action_engine();
        $result = $engine->execute_plan($plan, $payload);
        return array_merge(array('operation' => 'execute_actions'), $result);
    }

    private function wordpress_action_engine()
    {
        return new U0life_WordPress_Action_Engine(
            function ($action) {
                return $this->upload_scope((array)$action, false);
            },
            $this->writes_allowed()
        );
    }

    private function capabilities()
    {
        $actions = U0life_WordPress_Action_Engine::action_descriptions();
        return array(
            'operations' => array('health', 'capabilities', 'read_context', 'execute_actions', 'cleanup_task_files'),
            'component_kind' => 'wordpress_store_plugin',
            'component_slug' => 'wordpress',
            'component_version' => U0LIFE_WP_STORE_VERSION,
            'cms' => self::CMS_TYPE,
            'cms_key' => self::CMS_TYPE,
            'writes_enabled' => !empty($this->settings['allow_writes']),
            'write_state' => !empty($this->settings['allow_writes']) ? 'enabled' : 'disabled',
            'action_execution' => array('mode' => 'fixed_actions', 'operation' => 'execute_actions', 'max_actions' => U0life_WordPress_Action_Engine::MAX_ACTIONS),
            'action_types' => array_keys($actions),
            'action_descriptions' => $actions,
            'manager_methods' => array('read_context', 'upload_file', 'cleanup_task_files'),
            'action_scope' => 'wordpress_content_media_terms_and_safe_settings',
            'content_formats' => array('wordpress_blocks', 'html', 'text'),
            'allowed_settings' => U0life_WordPress_Action_Engine::allowed_setting_names(),
            'max_upload_bytes' => (int)$this->settings['max_upload_bytes'],
            'allowed_upload_extensions' => $this->allowed_extensions(),
        );
    }

    private function read_context()
    {
        $theme = wp_get_theme();
        $wpdb = $GLOBALS['wpdb'];
        $context = array(
            'component_name' => self::COMPONENT_NAME,
            'component_version' => U0LIFE_WP_STORE_VERSION,
            'component_kind' => 'wordpress_store_plugin',
            'component_slug' => 'wordpress',
            'site_url' => home_url('/'),
            'cms_type' => self::CMS_TYPE,
            'cms_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'database_type' => 'mysql',
            'database_version' => is_object($wpdb) ? $wpdb->db_version() : '',
            'site_name' => get_bloginfo('name'),
            'languages' => array_values(array_unique(array_filter(array(get_locale(), get_bloginfo('language'))))),
            'timezone' => function_exists('wp_timezone_string') ? wp_timezone_string() : '',
            'theme' => array('name' => $theme->get('Name'), 'version' => $theme->get('Version'), 'stylesheet' => $theme->get_stylesheet()),
            'installed_extensions' => $this->installed_extensions_context(),
            'post_types' => array_values((array)get_post_types(array('public' => true, 'show_ui' => true), 'names')),
            'taxonomies' => array_values((array)get_taxonomies(array('public' => true, 'show_ui' => true), 'names')),
            'allowed_settings' => U0life_WordPress_Action_Engine::allowed_setting_names(),
            'method_names' => array_keys($this->method_descriptions()),
            'method_descriptions' => $this->method_descriptions(),
            'capabilities' => $this->capabilities(),
        );
        $context['project_prompt'] = $this->project_prompt_from_context($context);
        return $context;
    }

    private function method_descriptions()
    {
        return array_merge(array(
            'read_context' => 'Return the compact project and component context. Used for the project prompt.',
            'upload_file' => 'Store a task attachment in the component task/run inbox.',
            'cleanup_task_files' => 'Delete temporary files belonging to one task and run.',
        ), U0life_WordPress_Action_Engine::action_descriptions());
    }

    private function installed_extensions_context()
    {
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        if (!function_exists('get_plugins')) return array();
        $active = array_flip((array)get_option('active_plugins', array()));
        $extensions = array();
        foreach ((array)get_plugins() as $file => $data) {
            $extensions[] = array(
                'name' => (string)($data['Name'] ?? $file),
                'version' => (string)($data['Version'] ?? ''),
                'active' => isset($active[$file]),
            );
            if (count($extensions) >= 50) break;
        }
        return $extensions;
    }

    private function project_prompt_from_context($context)
    {
        $extensions = array();
        foreach ((array)($context['installed_extensions'] ?? array()) as $extension) {
            if (empty($extension['active'])) continue;
            $label = trim((string)($extension['name'] ?? ''));
            $version = trim((string)($extension['version'] ?? ''));
            if ($label !== '') $extensions[] = $label . ($version !== '' ? ' ' . $version : '');
        }
        return implode("\n", array_filter(array(
            '# Project context',
            'Site: ' . (string)($context['site_url'] ?? ''),
            'Platform: ' . (string)($context['cms_type'] ?? '') . ' ' . (string)($context['cms_version'] ?? ''),
            'Runtime: PHP ' . (string)($context['php_version'] ?? ''),
            'Database: ' . (string)($context['database_type'] ?? '') . ' ' . (string)($context['database_version'] ?? ''),
            'Languages: ' . implode(', ', (array)($context['languages'] ?? array())),
            'Component: ' . (string)($context['component_name'] ?? '') . ' ' . (string)($context['component_version'] ?? ''),
            'Task scope: WordPress posts, pages, public custom post types, public terms, safe media attachments and allowlisted site settings.',
            'Task actions: ' . implode(', ', array_keys(U0life_WordPress_Action_Engine::action_descriptions())),
            $extensions ? 'Active extensions: ' . implode(', ', array_slice($extensions, 0, 30)) : '',
        )));
    }

    private function safe_status()
    {
        return array('component_name' => self::COMPONENT_NAME, 'component_version' => U0LIFE_WP_STORE_VERSION, 'cms_type' => self::CMS_TYPE, 'cms_version' => get_bloginfo('version'), 'site_url' => home_url('/'), 'paired' => $this->is_paired(), 'component_id' => (string)$this->settings['component_id'], 'operation_url' => $this->rest_url('operations'), 'upload_url' => $this->rest_url('upload'), 'allow_writes' => !empty($this->settings['allow_writes']), 'capabilities' => $this->capabilities());
    }

    private function writes_allowed()
    {
        return !empty($this->settings['allow_writes']);
    }

    private function store_upload($file, $context)
    {
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return array('status' => 'failed', 'error' => 'UploadMissing');
        if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > (int)$this->settings['max_upload_bytes']) return array('status' => 'failed', 'error' => 'UploadTooLarge');
        $name = sanitize_file_name((string)($file['name'] ?? 'upload.bin'));
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowed_extensions(), true)) return array('status' => 'failed', 'error' => 'UploadExtensionNotAllowed');
        $scope = $this->upload_scope($context, true);
        if (!empty($scope['error'])) return array('status' => 'failed', 'error' => $scope['error']);
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $upload = wp_handle_upload($file, array('test_form' => false, 'mimes' => $this->upload_mimes()));
        if (!empty($upload['error']) || empty($upload['file'])) return array('status' => 'failed', 'error' => 'UploadHandleFailed');
        $file_id = 'file_' . gmdate('YmdHis') . '_' . strtolower(wp_generate_password(8, false, false));
        $target = $scope['path'] . $file_id . '_' . $name;
        if (!@rename((string)$upload['file'], $target)) {
            wp_delete_file((string)$upload['file']);
            return array('status' => 'failed', 'error' => 'UploadMoveFailed');
        }
        $meta = array('file_id' => $file_id, 'original_name' => $name, 'stored_name' => basename($target), 'inbox_path' => $scope['path'], 'task_id' => $scope['task_id'], 'run_id' => $scope['run_id'], 'extension' => $ext, 'mime_type' => (string)($upload['type'] ?? ''), 'bytes' => filesize($target), 'sha256' => hash_file('sha256', $target), 'created_at' => gmdate('c'));
        return array('status' => 'stored', 'file' => $meta);
    }

    private function cleanup_task_files($payload)
    {
        $scope = $this->upload_scope($payload, false);
        if (!empty($scope['error'])) return array('operation' => 'cleanup_task_files', 'status' => 'failed', 'error' => $scope['error']);
        $stats = array('files' => 0, 'bytes' => 0);
        if (is_dir($scope['path'])) $this->remove_directory($scope['path'], $stats);
        return array('operation' => 'cleanup_task_files', 'status' => 'ok', 'deleted_files' => $stats['files'], 'deleted_bytes' => $stats['bytes']);
    }

    private function upload_scope($context, $create)
    {
        $task_id = (int)($context['task_id'] ?? 0);
        $run_id = (int)($context['run_id'] ?? 0);
        if ($task_id <= 0 || $run_id <= 0) return array('error' => 'TaskUploadScopeMissing');
        $path = self::workspace_paths()['inbox'] . 'task-' . $task_id . '/run-' . $run_id . '/';
        if ($create && !is_dir($path) && !wp_mkdir_p($path)) return array('error' => 'TaskUploadScopeCreateFailed');
        return array('task_id' => $task_id, 'run_id' => $run_id, 'path' => $path);
    }

    private function clear_cache()
    {
        if (function_exists('wp_cache_flush')) wp_cache_flush();
        return array('operation' => 'clear_cache', 'status' => 'ok');
    }

    private static function workspace_paths()
    {
        $settings = get_option(self::OPTION_KEY, array());
        $secret = is_array($settings) ? (string)($settings['operation_token'] ?? '') : '';
        if ($secret === '') $secret = wp_salt('auth');
        $namespace = substr(hash_hmac('sha256', home_url('/'), $secret), 0, 24);
        $base = trailingslashit(get_temp_dir()) . 'u0life-' . $namespace . '/';
        return array('base' => $base, 'inbox' => $base . 'inbox/');
    }

    private static function ensure_workspace()
    {
        foreach (self::workspace_paths() as $path) if (!is_dir($path)) wp_mkdir_p($path);
    }

    private function is_paired()
    {
        return trim((string)$this->settings['installation_token']) !== '';
    }

    private function rest_url($endpoint)
    {
        return rest_url(self::REST_NAMESPACE . '/' . ltrim($endpoint, '/'));
    }

    private function allowed_extensions()
    {
        $extensions = array();
        foreach (array_keys(U0life_WordPress_Action_Engine::safe_upload_mimes()) as $group) {
            foreach (explode('|', $group) as $extension) $extensions[] = $extension;
        }
        return array_values(array_unique($extensions));
    }

    private function upload_mimes()
    {
        return U0life_WordPress_Action_Engine::safe_upload_mimes();
    }

    private function remove_directory($directory, &$stats)
    {
        foreach (scandir($directory) ?: array() as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = trailingslashit($directory) . $item;
            if (is_dir($path) && !is_link($path)) $this->remove_directory($path, $stats);
            else {
                $size = is_file($path) ? (int)filesize($path) : 0;
                wp_delete_file($path);
                if (!is_file($path)) { $stats['files']++; $stats['bytes'] += $size; }
            }
        }
        @rmdir($directory);
    }
}
