<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class System_Info {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_menu_page']);
    }

    public static function add_menu_page() {
        add_submenu_page(
            'sentientai-assistant-settings',
            __('System Info', 'sentient-ai'),
            __('System Info', 'sentient-ai'),
            'manage_options',
            'sentientai-system-info',
            [__CLASS__, 'render_page']
        );
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        $info = self::collect_info();
        ?>
        <div class="sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:8px"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        <?php esc_html_e('System Info', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Server and WordPress environment details for debugging.', 'sentient-ai'); ?></p>
                </div>
                <button type="button" class="sai-header-btn" id="sai-copy-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/></svg>
                    <span><?php esc_html_e('Copy to Clipboard', 'sentient-ai'); ?></span>
                </button>
                <script>
                document.getElementById('sai-copy-btn').addEventListener('click', function() {
                    var btn = this;
                    var textarea = document.getElementById('sai-sysinfo-text');
                    textarea.style.position = 'fixed';
                    textarea.style.left = '0';
                    textarea.style.top = '0';
                    textarea.style.opacity = '0';
                    textarea.select();
                    try {
                        document.execCommand('copy');
                        btn.querySelector('span').textContent = 'Copied!';
                        setTimeout(function() { btn.querySelector('span').textContent = <?php echo wp_json_encode(__('Copy to Clipboard', 'sentient-ai')); ?>; }, 2000);
                    } catch(e) {
                        btn.querySelector('span').textContent = 'Failed';
                        setTimeout(function() { btn.querySelector('span').textContent = <?php echo wp_json_encode(__('Copy to Clipboard', 'sentient-ai')); ?>; }, 2000);
                    }
                    textarea.style.position = 'absolute';
                    textarea.style.left = '-9999px';
                    textarea.style.opacity = '';
                });
                </script>
            </div>

            <textarea id="sai-sysinfo-text" style="position:absolute;left:-9999px;"><?php echo esc_textarea(self::format_text($info)); ?></textarea>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#6366f1"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 17.93c-3.95-.49-7-3.85-7-7.93 0-.62.08-1.21.21-1.79L9 15v1c0 1.1.9 2 2 2v1.93zm6.9-2.54c-.26-.81-1-1.39-1.9-1.39h-1v-3c0-.55-.45-1-1-1H8v-2h2c.55 0 1-.45 1-1V7h2c1.1 0 2-.9 2-2v-.41c2.93 1.19 5 4.06 5 7.41 0 2.08-.8 3.97-2.1 5.39z"/></svg>
                            <?php esc_html_e('WordPress Environment', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Core WordPress configuration and status.', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div class="sai-table-wrap">
                        <table class="sai-table">
                            <tbody>
                                <tr><td style="width:220px;font-weight:600;"><?php esc_html_e('WordPress Version', 'sentient-ai'); ?></td><td><?php echo esc_html($info['wp_version']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('WP_DEBUG', 'sentient-ai'); ?></td><td><?php echo wp_kses_post($info['wp_debug'] ? '<span class="sai-badge green">ON</span>' : '<span class="sai-badge gray">OFF</span>'); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('WP_MEMORY_LIMIT', 'sentient-ai'); ?></td><td><?php echo esc_html($info['wp_memory_limit']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('WP_MAX_MEMORY_LIMIT', 'sentient-ai'); ?></td><td><?php echo esc_html($info['wp_max_memory_limit']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Active Theme', 'sentient-ai'); ?></td><td><?php echo esc_html($info['active_theme']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Multisite', 'sentient-ai'); ?></td><td><?php echo wp_kses_post($info['multisite'] ? '<span class="sai-badge green">Yes</span>' : '<span class="sai-badge gray">No</span>'); ?></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#8b5cf6"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 17.93c-3.95-.49-7-3.85-7-7.93 0-.62.08-1.21.21-1.79L9 15v1c0 1.1.9 2 2 2v1.93zm6.9-2.54c-.26-.81-1-1.39-1.9-1.39h-1v-3c0-.55-.45-1-1-1H8v-2h2c.55 0 1-.45 1-1V7h2c1.1 0 2-.9 2-2v-.41c2.93 1.19 5 4.06 5 7.41 0 2.08-.8 3.97-2.1 5.39z"/></svg>
                            <?php esc_html_e('PHP Environment', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('PHP configuration and loaded extensions.', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div class="sai-table-wrap">
                        <table class="sai-table">
                            <tbody>
                                <tr><td style="width:220px;font-weight:600;"><?php esc_html_e('PHP Version', 'sentient-ai'); ?></td><td><?php echo esc_html($info['php_version']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Memory Limit', 'sentient-ai'); ?></td><td><?php echo esc_html($info['php_memory_limit']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Max Execution Time', 'sentient-ai'); ?></td><td><?php echo esc_html($info['php_max_execution_time'] . 's'); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Upload Max Filesize', 'sentient-ai'); ?></td><td><?php echo esc_html($info['php_upload_max_filesize']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Post Max Size', 'sentient-ai'); ?></td><td><?php echo esc_html($info['php_post_max_size']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Extensions', 'sentient-ai'); ?></td><td><div style="display:flex;flex-wrap:wrap;gap:6px;"><?php foreach ($info['php_extensions'] as $ext) : ?><span class="sai-badge blue"><?php echo esc_html($ext); ?></span><?php endforeach; ?></div></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#10b981"><path d="M2 20h20v-4H2v4zm2-3h2v2H4v-2zM2 4v4h20V4H2zm4 3H4V5h2v2zm-4 7h20v-4H2v4zm2-3h2v2H4v-2z"/></svg>
                            <?php esc_html_e('Server', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Web server and database information.', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div class="sai-table-wrap">
                        <table class="sai-table">
                            <tbody>
                                <tr><td style="width:220px;font-weight:600;"><?php esc_html_e('Software', 'sentient-ai'); ?></td><td><?php echo esc_html($info['server_software']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('OS', 'sentient-ai'); ?></td><td><?php echo esc_html($info['server_os']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('MySQL Version', 'sentient-ai'); ?></td><td><?php echo esc_html($info['mysql_version']); ?></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#f59e0b"><path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 00.12-.61l-1.92-3.32a.488.488 0 00-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 00-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.07.62-.07.94s.02.64.07.94l-2.03 1.58a.49.49 0 00-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6A3.6 3.6 0 0115.6 12 3.611 3.611 0 0112 15.6z"/></svg>
                            <?php esc_html_e('Sentient AI', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Plugin configuration and status.', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div class="sai-table-wrap">
                        <table class="sai-table">
                            <tbody>
                                <tr><td style="width:220px;font-weight:600;"><?php esc_html_e('Plugin Version', 'sentient-ai'); ?></td><td><?php echo esc_html($info['plugin_version']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Chatbot Enabled', 'sentient-ai'); ?></td><td><?php echo wp_kses_post($info['chatbot_enabled'] ? '<span class="sai-badge green">Yes</span>' : '<span class="sai-badge gray">No</span>'); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('AI Provider', 'sentient-ai'); ?></td><td><?php echo esc_html($info['ai_provider']); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('API Key Set', 'sentient-ai'); ?></td><td><?php echo wp_kses_post($info['api_key_set'] ? '<span class="sai-badge green">Yes</span>' : '<span class="sai-badge red">No</span>'); ?></td></tr>
                                <tr><td style="font-weight:600;"><?php esc_html_e('Privacy Mode', 'sentient-ai'); ?></td><td><?php echo wp_kses_post($info['privacy_mode'] ? '<span class="sai-badge green">Enabled</span>' : '<span class="sai-badge gray">Disabled</span>'); ?></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private static function collect_info() {
        global $wp_version;

        $provider = get_option('sentient_ai_ai_provider', 'openai');
        $api_key_map = [
            'openai'     => 'sentient_ai_assistant_api_key',
            'claude'     => 'sentient_ai_claude_api_key',
            'gemini'     => 'sentient_ai_gemini_api_key',
            'openrouter' => 'sentient_ai_openrouter_api_key',
            'huggingface'=> 'sentient_ai_huggingface_api_key',
        ];

        $theme = wp_get_theme();
        $extensions = [];
        foreach (['curl', 'json', 'mbstring', 'openssl', 'pdo', 'mysql', 'xml', 'gd', 'zip'] as $ext) {
            if (extension_loaded($ext)) {
                $extensions[] = $ext;
            }
        }

        return [
            'wp_version'             => $wp_version ?: 'Unknown',
            'wp_debug'               => defined('WP_DEBUG') && WP_DEBUG,
            'wp_memory_limit'        => defined('WP_MEMORY_LIMIT') ? WP_MEMORY_LIMIT : 'Not defined',
            'wp_max_memory_limit'    => defined('WP_MAX_MEMORY_LIMIT') ? WP_MAX_MEMORY_LIMIT : 'Not defined',
            'active_theme'           => $theme->get('Name') . ' ' . $theme->get('Version'),
            'multisite'              => is_multisite(),
            'php_version'            => phpversion(),
            'php_memory_limit'       => ini_get('memory_limit') ?: 'Not set',
            'php_max_execution_time' => ini_get('max_execution_time') ?: '0',
            'php_upload_max_filesize'=> ini_get('upload_max_filesize') ?: 'Not set',
            'php_post_max_size'      => ini_get('post_max_size') ?: 'Not set',
            'php_extensions'         => $extensions,
            'server_software'        => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'server_os'              => PHP_OS,
            'mysql_version'          => self::get_mysql_version(),
            'plugin_version'         => defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : 'Unknown',
            'chatbot_enabled'        => (bool) get_option('sentient_ai_assistant_enabled', 0),
            'ai_provider'            => ucfirst($provider),
            'api_key_set'            => !empty(get_option($api_key_map[$provider] ?? '')),
            'privacy_mode'           => (bool) get_option('sentient_ai_privacy_mode', 0),
        ];
    }

    private static function get_mysql_version() {
        global $wpdb;
        $version = $wpdb->get_var("SELECT VERSION()");
        return $version ?: 'Unknown';
    }

    private static function format_text($info) {
        $lines = [];
        $lines[] = '=== WordPress Environment ===';
        $lines[] = 'WordPress Version: ' . $info['wp_version'];
        $lines[] = 'WP_DEBUG: ' . ($info['wp_debug'] ? 'ON' : 'OFF');
        $lines[] = 'WP_MEMORY_LIMIT: ' . $info['wp_memory_limit'];
        $lines[] = 'WP_MAX_MEMORY_LIMIT: ' . $info['wp_max_memory_limit'];
        $lines[] = 'Active Theme: ' . $info['active_theme'];
        $lines[] = 'Multisite: ' . ($info['multisite'] ? 'Yes' : 'No');
        $lines[] = '';
        $lines[] = '=== PHP Environment ===';
        $lines[] = 'PHP Version: ' . $info['php_version'];
        $lines[] = 'Memory Limit: ' . $info['php_memory_limit'];
        $lines[] = 'Max Execution Time: ' . $info['php_max_execution_time'] . 's';
        $lines[] = 'Upload Max Filesize: ' . $info['php_upload_max_filesize'];
        $lines[] = 'Post Max Size: ' . $info['php_post_max_size'];
        $lines[] = 'Extensions: ' . implode(', ', $info['php_extensions']);
        $lines[] = '';
        $lines[] = '=== Server ===';
        $lines[] = 'Software: ' . $info['server_software'];
        $lines[] = 'OS: ' . $info['server_os'];
        $lines[] = 'MySQL Version: ' . $info['mysql_version'];
        $lines[] = '';
        $lines[] = '=== Sentient AI ===';
        $lines[] = 'Plugin Version: ' . $info['plugin_version'];
        $lines[] = 'Chatbot Enabled: ' . ($info['chatbot_enabled'] ? 'Yes' : 'No');
        $lines[] = 'AI Provider: ' . $info['ai_provider'];
        $lines[] = 'API Key Set: ' . ($info['api_key_set'] ? 'Yes' : 'No');
        $lines[] = 'Privacy Mode: ' . ($info['privacy_mode'] ? 'Yes' : 'No');
        return implode("\n", $lines);
    }
}
