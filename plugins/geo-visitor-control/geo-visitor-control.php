<?php
/*
Plugin Name: GEO Website Protection & Access Control
Description: Visitor access control by countries, IPs and bots. Ban a bad user from accessing your WordPress website or admin area.
Version: 1.1
Author: fredptraa
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Include data class
require_once dirname(__FILE__) . '/classes/data.php';

// Register uninstall hook
register_uninstall_hook(__FILE__, 'GVCPLG_GeoVisitorControl::uninstall');

class GVCPLG_GeoVisitorControl {
    public static $PLG_VER = '1.1';
    private $db_file;
    private $options;
    private $customization;
    private $log_dir;

    public function __construct() {
        $this->options = get_option('geo_visitor_control_settings', [
            'blocked_countries' => [],
            'allowed_bots' => [],
            'allowed_ips' => '',
            'banned_ips' => ''
        ]);

        // Default customization settings
        $this->customization = get_option('geo_visitor_control_customization', [
            'block_message_1' => 'Access is not allowed from your IP or your country.',
            'block_message_2' => "If you think it's a mistake, please contact with the websmater of the website.",
            'block_message_3' => 'Session details:',
            'logo_url' => plugins_url('img/logo.svg', __FILE__),
            'logo_size' => '400', // Default logo size in pixels
            'text_color' => '#000000',
            'highlight_color' => '#ff0000',
            'background_color' => '#ffffff',
            'custom_css' => "body {\n    font-family: Arial, sans-serif;\n    text-align: center;\n    margin: 0;\n    padding: 0;\n    display: flex;\n    justify-content: center;\n    align-items: center;\n    height: 100vh;\n}\n.container {\n    max-width: 600px;\n    margin: 0 auto;\n    padding: 30px;\n}\nh1 {\n    font-size: 24px;\n    margin-bottom: 20px;\n}\np {\n    font-size: 16px;\n    line-height: 1.5;\n    margin-bottom: 20px;\n}\n.logo {\n    margin-bottom: 30px;\n}\n.logo img {\n    max-width: 200px;\n    height: auto;\n}\n.details {\n    font-size: 16px;\n    margin-top: 30px;\n}\n.details p {\n    margin: 5px 0;\n}\n.footer {\n    margin-top: 50px;\n    font-size: 14px;\n}\n.footer a {\n    color: #0073aa;\n    text-decoration: none;\n}\n.footer a:hover {\n    text-decoration: underline;\n}"
        ]);

        // Define log directory
        $this->log_dir = WP_CONTENT_DIR . '/geo-visitor-control/';
        if (!file_exists($this->log_dir)) {
            wp_mkdir_p($this->log_dir);
        }

        // Register hooks
        add_action('init', [$this, 'check_visitor_access']);
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_styles']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'handle_redirect']);
        add_action('admin_notices', [$this, 'show_admin_notice']);
        add_action('admin_post_gvc_preview_block_page', [$this, 'preview_block_page']);
        // Redirect to plugin page after activation
        add_action('activated_plugin', [$this, 'redirect_after_activation']);
    }

    // Redirect to plugin page after activation
    public function redirect_after_activation($plugin) {
        if ($plugin === plugin_basename(__FILE__) && !isset($_GET['activate-multi'])) {
            wp_safe_redirect(admin_url('admin.php?page=geo-visitor-control'));
            exit;
        }
    }
    public static function uninstall() {
        // Delete options from the database
        delete_option('geo_visitor_control_settings');
        delete_option('geo_visitor_control_customization');
        delete_transient('geo_visitor_control_notice');

        // Delete log directory and its contents
        $log_dir = WP_CONTENT_DIR . '/geo-visitor-control/';
        if (file_exists($log_dir)) {
            self::delete_directory($log_dir);
        }
    }

    private static function delete_directory($dir) {
        if (!file_exists($dir)) {
            return;
        }

        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    if (is_dir($dir . '/' . $object)) {
                        self::delete_directory($dir . '/' . $object);
                    } else {
                        unlink($dir . '/' . $object);
                    }
                }
            }
            rmdir($dir);
        }
    }

    public function register_settings() {
        // Register main settings
        register_setting('geo_visitor_control_group', 'geo_visitor_control_settings', [
            'sanitize_callback' => [$this, 'sanitize_settings']
        ]);

        // Register customization settings
        register_setting('geo_visitor_control_group', 'geo_visitor_control_customization', [
            'sanitize_callback' => [$this, 'sanitize_customization_settings']
        ]);
    }

    public function add_admin_menu() {
        add_menu_page(
            'GEO Visitor Control',
            'GEO Visitor Control',
            'manage_options',
            'geo-visitor-control',
            [$this, 'admin_page'],
            'dashicons-admin-site-alt3'
        );
    }

    public function enqueue_admin_styles($hook) {
        if ($hook !== 'toplevel_page_geo-visitor-control') {
            return;
        }
        wp_enqueue_style(
            'geo-visitor-control-admin',
            plugin_dir_url(__FILE__) . 'assets/geo-visitor-control.css',
            [],
            self::$PLG_VER
        );
        // Enqueue media uploader for logo selection
        wp_enqueue_media();
        wp_enqueue_script('geo-visitor-control-admin', plugin_dir_url(__FILE__) . 'assets/geo-visitor-control.js', ['jquery'], self::$PLG_VER, true);
    }

    public function sanitize_settings($input) {
        $sanitized = [];

        $sanitized['blocked_countries'] = isset($input['blocked_countries']) ?
            array_map('sanitize_text_field', (array)$input['blocked_countries']) : [];

        $sanitized['allowed_bots'] = isset($input['allowed_bots']) ?
            array_map('sanitize_text_field', (array)$input['allowed_bots']) : [];

        $sanitized['allowed_ips'] = $this->sanitize_ip_list($input['allowed_ips'] ?? '');
        $sanitized['banned_ips'] = $this->sanitize_ip_list($input['banned_ips'] ?? '');

        set_transient('geo_visitor_control_notice', 'Settings saved and applied to the site successfully!', 30);

        return $sanitized;
    }

    public function sanitize_customization_settings($input) {
        $sanitized = [];

        $sanitized['block_message_1'] = isset($input['block_message_1']) ? sanitize_text_field($input['block_message_1']) : 'Access is not allowed from your IP or your country.';
        $sanitized['block_message_2'] = isset($input['block_message_2']) ? sanitize_text_field($input['block_message_2']) : "If you think it's a mistake, please contact with the websmater of the website.";
        $sanitized['block_message_3'] = isset($input['block_message_3']) ? sanitize_text_field($input['block_message_3']) : 'Session details:';
        $sanitized['logo_url'] = isset($input['logo_url']) ? esc_url_raw($input['logo_url']) : plugins_url('img/logo.svg', __FILE__);
        $sanitized['logo_size'] = isset($input['logo_size']) ? absint($input['logo_size']) : 400; // Sanitize logo size as integer
        $sanitized['text_color'] = isset($input['text_color']) ? sanitize_hex_color($input['text_color']) : '#000000';
        $sanitized['highlight_color'] = isset($input['highlight_color']) ? sanitize_hex_color($input['highlight_color']) : '#ff0000';
        $sanitized['background_color'] = isset($input['background_color']) ? sanitize_hex_color($input['background_color']) : '#ffffff';
        $sanitized['custom_css'] = isset($input['custom_css']) ? wp_strip_all_tags($input['custom_css']) : $this->customization['custom_css'];

        return $sanitized;
    }

    private function sanitize_ip_list($ips) {
        $ips = sanitize_textarea_field($ips);
        $lines = explode("\n", $ips);
        $valid_ips = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            if (filter_var($line, FILTER_VALIDATE_IP) || $this->is_valid_subnet($line)) {
                $valid_ips[] = $line;
            }
        }

        return implode("\n", $valid_ips);
    }

    private function is_valid_subnet($subnet) {
        return preg_match('/^(\d{1,3}\.){3}\d{1,3}\/\d{1,2}$/', $subnet);
    }

    private function get_visitor_ip() {
        $ip = '';

        if (!empty($_SERVER['HTTP_CLIENT_IP']) && filter_var(wp_unslash($_SERVER['HTTP_CLIENT_IP']), FILTER_VALIDATE_IP)) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CLIENT_IP']));
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip_list = explode(',', wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
            foreach ($ip_list as $potential_ip) {
                $potential_ip = trim($potential_ip);
                if (filter_var($potential_ip, FILTER_VALIDATE_IP)) {
                    $ip = sanitize_text_field($potential_ip);
                    break;
                }
            }
        } elseif (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']), FILTER_VALIDATE_IP)) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']));
        } elseif (!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var(wp_unslash($_SERVER['HTTP_X_REAL_IP']), FILTER_VALIDATE_IP)) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_REAL_IP']));
        } elseif (!empty($_SERVER['REMOTE_ADDR']) && filter_var(wp_unslash($_SERVER['REMOTE_ADDR']), FILTER_VALIDATE_IP)) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        }

        if (empty($ip)) {
            $ip = '0.0.0.0';
        }

        return $ip;
    }

    public function check_visitor_access() {
        if (is_admin() || current_user_can('administrator')) {
            return;
        }

        $ip = $this->get_visitor_ip();
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

        if ($this->is_ip_in_list($ip, $this->options['allowed_ips'])) {
            return;
        }

        if ($this->is_ip_in_list($ip, $this->options['banned_ips'])) {
            $this->log_blocked_session($ip, $this->get_country_from_ip($ip));
            $this->show_block_page();
        }

        if ($this->is_allowed_bot($user_agent)) {
            return;
        }

        $country = $this->get_country_from_ip($ip);
        if (in_array($country, $this->options['blocked_countries'])) {
            $this->log_blocked_session($ip, $country);
            $this->show_block_page();
        }
    }

    private function log_blocked_session($ip, $country) {
        $current_time = current_time('mysql');
        $current_month = date('Y-m', strtotime($current_time));
        $log_file = $this->log_dir . $current_month . '.log';

        $country_name = $this->get_country_name($country);
        $url = isset($_SERVER['REQUEST_URI']) ? esc_url_raw($_SERVER['REQUEST_URI']) : 'N/A';
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : 'N/A';
        $referer = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw($_SERVER['HTTP_REFERER']) : 'N/A';

        $log_entry = sprintf(
            "[%s] IP: %s | Country: %s | URL: %s | User Agent: %s | Referer: %s\n",
            $current_time,
            $ip,
            $country_name,
            $url,
            $user_agent,
            $referer
        );

        // Append to the log file
        file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
    }

    private function is_ip_in_list($ip, $list) {
        $lines = explode("\n", $list);
        foreach ($lines as $entry) {
            $entry = trim($entry);
            if (empty($entry)) continue;

            if (strpos($entry, '/') !== false) {
                if ($this->ip_in_subnet($ip, $entry)) {
                    return true;
                }
            } elseif ($ip === $entry) {
                return true;
            }
        }
        return false;
    }

    private function ip_in_subnet($ip, $subnet) {
        list($network, $mask) = explode('/', $subnet);
        $ip_binary = ip2long($ip);
        $network_binary = ip2long($network);
        $mask_binary = ~((1 << (32 - $mask)) - 1);

        return ($ip_binary & $mask_binary) === ($network_binary & $mask_binary);
    }

    private function is_allowed_bot($user_agent) {
        foreach ($this->options['allowed_bots'] as $bot) {
            if (stripos($user_agent, $bot) !== false) {
                return true;
            }
        }
        return false;
    }

    private function get_country_from_ip($ip) {
        $geo_class_file = dirname(__FILE__) . '/classes/geo.php';
        if (!file_exists($geo_class_file)) {
            return '';
        }

        require_once($geo_class_file);

        $geo = new GEO_PLG_MaxMind;

        $country = $geo->getCountryByIP($ip);

        if ($country === false) return '';

        return $country;
    }

    private function show_block_page() {
        $ip = $this->get_visitor_ip();
        $country = $this->get_country_from_ip($ip);
        $country_name = $this->get_country_name($country);

        http_response_code(403);
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Access Denied</title>
            <style>
                <?php echo wp_strip_all_tags($this->customization['custom_css']); ?>
                .logo img {
                    max-width: <?php echo esc_attr($this->customization['logo_size']); ?>px;
                }
                h1 {
                    color: <?php echo esc_attr($this->customization['highlight_color']); ?>;
                }
                body {
                    background: <?php echo esc_attr($this->customization['background_color']); ?>;
                    color: <?php echo esc_attr($this->customization['text_color']); ?>;
                }
            </style>
        </head>
        <body>
        <div class="container">
            <div class="logo">
                <img src="<?php echo esc_url($this->customization['logo_url']); ?>" alt="SiteGuard Logo">
            </div>
            <h1><?php echo esc_html($this->customization['block_message_1']); ?></h1>
            <p><?php echo esc_html($this->customization['block_message_2']); ?></p>
            <div class="details">
                <p><strong><?php echo esc_html($this->customization['block_message_3']); ?></strong></p>
                <p>IP: <?php echo esc_html($ip); ?></p>
                <p>Country: <?php echo esc_html($country_name); ?></p>
            </div>
            <div class="footer">
                <p>Powered by <a href="https://wordpress.org/plugins/geo-visitor-control/" target="_blank">GEO Visitor Control</a></p>
            </div>
        </div>
        </body>
        </html>
        <?php
        exit;
    }

    public function preview_block_page() {
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to access this page');
        }

        $ip = '192.168.1.1'; // Mock IP for preview
        $country_name = 'Example Country'; // Mock country for preview

        // Get the latest customization settings from the POST data if available
        $customization = $this->customization;
        if (isset($_POST['geo_visitor_control_customization'])) {
            $customization = $this->sanitize_customization_settings($_POST['geo_visitor_control_customization']);
        }

        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Block Page Preview</title>
            <style>
                <?php echo wp_strip_all_tags($customization['custom_css']); ?>
                .logo img {
                    max-width: <?php echo esc_attr($customization['logo_size']); ?>px;
                }
                h1 {
                    color: <?php echo esc_attr($customization['highlight_color']); ?>;
                }
                body {
                    background: <?php echo esc_attr($customization['background_color']); ?>;
                    color: <?php echo esc_attr($customization['text_color']); ?>;
                }
            </style>
        </head>
        <body>
        <div class="container">
            <div class="logo">
                <img src="<?php echo esc_url($customization['logo_url']); ?>" alt="SiteGuard Logo">
            </div>
            <h1><?php echo esc_html($customization['block_message_1']); ?></h1>
            <p><?php echo esc_html($customization['block_message_2']); ?></p>
            <div class="details">
                <p><strong><?php echo esc_html($customization['block_message_3']); ?></strong></p>
                <p>IP: <?php echo esc_html($ip); ?></p>
                <p>Country: <?php echo esc_html($country_name); ?></p>
            </div>
            <div class="footer">
                <p>Powered by <a href="https://wordpress.org/plugins/geo-visitor-control/" target="_blank">GEO Visitor Control</a></p>
            </div>
        </div>
        </body>
        </html>
        <?php
        exit;
    }

    private function get_country_name($country_code) {
        $geo_class_file = dirname(__FILE__) . '/classes/geo.php';
        if (!file_exists($geo_class_file)) {
            return $country_code;
        }

        require_once($geo_class_file);

        $geo = new GEO_PLG_MaxMind;
        $country_name = $geo->getNameByCountryCode($country_code);

        return $country_name ?: $country_code;
    }

    public function show_admin_notice() {
        if ($message = get_transient('geo_visitor_control_notice')) {
            ?>
            <div class="notice notice-success is-dismissible">
                <p><?php echo esc_html($message); ?></p>
            </div>
            <?php
            delete_transient('geo_visitor_control_notice');
        }
    }

    public function handle_redirect() {
        if (isset($_GET['page']) && $_GET['page'] === 'geo-visitor-control' && isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true') {
            if (isset($_POST['active_tab'])) {
                wp_safe_redirect(add_query_arg('active_tab', sanitize_text_field(wp_unslash($_POST['active_tab'])), admin_url('admin.php?page=geo-visitor-control')));
                exit;
            }
        }
    }

    public function admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to access this page');
        }

        $active_tab = isset($_GET['active_tab']) ? sanitize_text_field(wp_unslash($_GET['active_tab'])) : 'blocked-countries';
        ?>
        <div class="wrap geo-visitor-control">
            <h1>GEO Visitor Control</h1>

            <div class="tab-container">
                <div class="tab-buttons">
                    <button class="tab-button <?php echo esc_attr($active_tab === 'blocked-countries' ? 'active' : ''); ?>" data-tab="blocked-countries">Blocked Countries</button>
                    <button class="tab-button <?php echo esc_attr($active_tab === 'allowed-bots' ? 'active' : ''); ?>" data-tab="allowed-bots">Allowed Bots</button>
                    <button class="tab-button <?php echo esc_attr($active_tab === 'ip-control' ? 'active' : ''); ?>" data-tab="ip-control">Allowed/Banned IPs</button>
                    <button class="tab-button <?php echo esc_attr($active_tab === 'customization' ? 'active' : ''); ?>" data-tab="customization">Customization</button>
                    <button class="tab-button <?php echo esc_attr($active_tab === 'support' ? 'active' : ''); ?>" data-tab="support">Support</button>
                </div>

                <form method="post" action="options.php" id="geo-visitor-control-form">
                    <?php settings_fields('geo_visitor_control_group'); ?>

                    <div class="tab-content <?php echo esc_attr($active_tab === 'blocked-countries' ? 'active' : ''); ?>" id="blocked-countries">
                        <h2>Blocked Countries</h2>
                        <p class="description">Select countries from which access will be blocked</p>
                        <div class="checkbox-columns">
                            <?php $this->render_country_checkboxes(); ?>
                        </div>
                    </div>

                    <div class="tab-content <?php echo esc_attr($active_tab === 'allowed-bots' ? 'active' : ''); ?>" id="allowed-bots">
                        <h2>Allowed Bots</h2>
                        <p class="description">Select bots that will always be allowed access</p>
                        <div class="checkbox-columns">
                            <?php $this->render_bot_checkboxes(); ?>
                        </div>
                    </div>

                    <div class="tab-content <?php echo esc_attr($active_tab === 'ip-control' ? 'active' : ''); ?>" id="ip-control">
                        <h2>Allowed/Banned IPs</h2>
                        <p class="description">Manage access by IP addresses</p>

                        <div class="ip-field">
                            <label>Allowed IPs<br>
                                <small>Allowed IP addresses (one per line, subnets allowed, e.g., 192.168.1.0/24)</small>
                            </label>
                            <textarea name="geo_visitor_control_settings[allowed_ips]" rows="5"><?php echo esc_textarea($this->options['allowed_ips']); ?></textarea>
                        </div>

                        <div class="ip-field">
                            <label>Banned IPs<br>
                                <small>Banned IP addresses (one per line, subnets allowed)</small>
                            </label>
                            <textarea name="geo_visitor_control_settings[banned_ips]" rows="5"><?php echo esc_textarea($this->options['banned_ips']); ?></textarea>
                        </div>
                    </div>

                    <div class="tab-content <?php echo esc_attr($active_tab === 'customization' ? 'active' : ''); ?>" id="customization">
                        <h2>Block Page Customization</h2>
                        <p class="description">Customize the appearance and content of the block page shown to restricted visitors.</p>

                        <h3>Text Settings</h3>
                        <div class="customization-field">
                            <label>Block Message 1<br>
                                <small>The main message displayed on the block page.</small>
                            </label>
                            <input type="text" name="geo_visitor_control_customization[block_message_1]" value="<?php echo esc_attr($this->customization['block_message_1']); ?>" class="regular-text">
                        </div>

                        <div class="customization-field">
                            <label>Block Message 2<br>
                                <small>Additional message with instructions.</small>
                            </label>
                            <input type="text" name="geo_visitor_control_customization[block_message_2]" value="<?php echo esc_attr($this->customization['block_message_2']); ?>" class="regular-text">
                        </div>

                        <div class="customization-field">
                            <label>Block Message 3<br>
                                <small>Label for session details section.</small>
                            </label>
                            <input type="text" name="geo_visitor_control_customization[block_message_3]" value="<?php echo esc_attr($this->customization['block_message_3']); ?>" class="regular-text">
                        </div>

                        <h3>Logo Settings</h3>
                        <div class="customization-field">
                            <label>Logo<br>
                                <small>Upload or select a logo for the block page.</small>
                            </label>
                            <input type="text" name="geo_visitor_control_customization[logo_url]" id="logo_url" value="<?php echo esc_url($this->customization['logo_url']); ?>" class="regular-text">
                            <input type="button" id="upload_logo_button" class="button" value="Choose Logo">
                        </div>

                        <div class="customization-field">
                            <label>Logo Size (px)<br>
                                <small>Specify the maximum width of the logo in pixels.</small>
                            </label>
                            <input type="number" name="geo_visitor_control_customization[logo_size]" value="<?php echo esc_attr($this->customization['logo_size']); ?>" class="regular-text" min="50" max="1000">
                        </div>

                        <h3>Style Settings</h3>
                        <div class="customization-field">
                            <label>Text Color<br>
                                <small>Choose the color for the text.</small>
                            </label>
                            <input type="text" name="geo_visitor_control_customization[text_color]" value="<?php echo esc_attr($this->customization['text_color']); ?>" class="color-field">
                        </div>

                        <div class="customization-field">
                            <label>Highlight Color<br>
                                <small>Choose the color for the main message.</small>
                            </label>
                            <input type="text" name="geo_visitor_control_customization[highlight_color]" value="<?php echo esc_attr($this->customization['highlight_color']); ?>" class="color-field">
                        </div>

                        <div class="customization-field">
                            <label>Background Color<br>
                                <small>Choose the background color for the page.</small>
                            </label>
                            <input type="text" name="geo_visitor_control_customization[background_color]" value="<?php echo esc_attr($this->customization['background_color']); ?>" class="color-field">
                        </div>

                        <h3>Advanced Style Settings</h3>
                        <div class="customization-field">
                            <label>Custom CSS<br>
                                <small>Add custom CSS to override the default styles of the block page.</small>
                            </label>
                            <textarea name="geo_visitor_control_customization[custom_css]" rows="10" class="large-text"><?php echo esc_textarea($this->customization['custom_css']); ?></textarea>
                        </div>

                        <p>
                            <button type="button" id="preview_block_page" class="button button-secondary">Preview Block Page</button>
                            <button type="button" id="reset_to_default" class="button button-secondary">Reset to Default</button>
                        </p>
                    </div>

                    <div class="tab-content <?php echo esc_attr($active_tab === 'support' ? 'active' : ''); ?>" id="support">
                        <h2>Support & Resources</h2>
                        <p>Welcome to the Support tab for GEO Visitor Control! Here you can find resources and assistance for using the plugin effectively.</p>

                        <h3>Contact Support</h3>
                        <script>
                            function OpenChat()
                            {
                                var session = "<?php echo md5(time().'-'.rand(1, 10000).'-'.$_SERVER["REMOTE_ADDR"]); ?>";
                                var screen_size = window.screen.availWidth + "x" + window.screen.availHeight;
                                var mydate = new Date();
                                var h = ("0" + mydate.getHours()).slice(-2);
                                var m = ("0" + mydate.getMinutes()).slice(-2);

                                var url = "https://livechat.<?php echo str_replace("a", "", "camaspalugahuab"); ?>.com/chat.php?session="+session+"&s="+screen_size;

                                var chat_h = window.screen.height - 150;
                                if (chat_h > 730) chat_h = 730;

                                var chat_w = window.screen.width;
                                if (chat_w > 575) chat_w = 575;

                                window.open (url, "PlugHub Support","menubar=1,location=no,toolbar=no,scrollbars=0,resizable=1,left=50,top=50,width="+chat_w+",height="+chat_h);
                            }
                        </script>

                        <p>
                            <a href="javascript:;" onclick="OpenChat();">
                                <img width="150" src="<?php echo plugins_url('img/', __FILE__); ?>livechat.svg" />
                            </a>
                        </p>

                        <p>If you encounter any issues or have questions, feel free to reach out to our support team:</p>

                        <h3>Troubleshooting Tips</h3>
                        <p>Here are some common issues and solutions:</p>
                        <ul>
                            <li><strong>IP not detected correctly:</strong> If your site uses a reverse proxy or CDN, ensure the correct headers (e.g., <code>HTTP_X_FORWARDED_FOR</code>) are configured.</li>
                            <li><strong>Settings not saving:</strong> Check for JavaScript errors in your browser's console and ensure there are no conflicts with other plugins.</li>
                        </ul>
                    </div>

                    <input type="hidden" name="active_tab" id="active_tab" value="<?php echo esc_attr($active_tab); ?>">
                    <?php submit_button('Save Settings'); ?>
                </form>
            </div>
        </div>

        <script>
            document.querySelectorAll('.tab-button').forEach(button => {
                button.addEventListener('click', () => {
                    document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
                    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));

                    button.classList.add('active');
                    document.getElementById(button.dataset.tab).classList.add('active');

                    document.getElementById('active_tab').value = button.dataset.tab;
                });
            });

            document.getElementById('geo-visitor-control-form').addEventListener('submit', function(event) {
                try {
                    const activeTab = document.querySelector('.tab-button.active').dataset.tab;
                    if (activeTab) {
                        document.getElementById('active_tab').value = activeTab;
                    }
                } catch (error) {
                    console.error('Error updating active tab:', error);
                }
            });

            // Preview block page
            document.getElementById('preview_block_page').addEventListener('click', function() {
                // Create a form to submit the current settings for preview
                var form = document.createElement('form');
                form.method = 'POST';
                form.action = '<?php echo esc_url(admin_url('admin-post.php')); ?>';
                form.target = '_blank';

                // Add action field
                var actionField = document.createElement('input');
                actionField.type = 'hidden';
                actionField.name = 'action';
                actionField.value = 'gvc_preview_block_page';
                form.appendChild(actionField);

                // Add current customization settings
                var customizationData = document.createElement('input');
                customizationData.type = 'hidden';
                customizationData.name = 'geo_visitor_control_customization';
                customizationData.value = JSON.stringify({
                    block_message_1: document.querySelector('input[name="geo_visitor_control_customization[block_message_1]"]').value,
                    block_message_2: document.querySelector('input[name="geo_visitor_control_customization[block_message_2]"]').value,
                    block_message_3: document.querySelector('input[name="geo_visitor_control_customization[block_message_3]"]').value,
                    logo_url: document.querySelector('input[name="geo_visitor_control_customization[logo_url]"]').value,
                    logo_size: document.querySelector('input[name="geo_visitor_control_customization[logo_size]"]').value,
                    text_color: document.querySelector('input[name="geo_visitor_control_customization[text_color]"]').value,
                    highlight_color: document.querySelector('input[name="geo_visitor_control_customization[highlight_color]"]').value,
                    background_color: document.querySelector('input[name="geo_visitor_control_customization[background_color]"]').value,
                    custom_css: document.querySelector('textarea[name="geo_visitor_control_customization[custom_css]"]').value
                });
                form.appendChild(customizationData);

                document.body.appendChild(form);
                form.submit();
                document.body.removeChild(form);
            });

            // Reset to default settings with confirmation
            document.getElementById('reset_to_default').addEventListener('click', function() {
                if (confirm('Are you sure you want to reset all settings to their default values? This action cannot be undone.')) {
                    // Reset all fields to their default values
                    document.querySelector('input[name="geo_visitor_control_customization[block_message_1]"]').value = 'Access is not allowed from your IP or your country.';
                    document.querySelector('input[name="geo_visitor_control_customization[block_message_2]"]').value = "If you think it's a mistake, please contact with the websmater of the website.";
                    document.querySelector('input[name="geo_visitor_control_customization[block_message_3]"]').value = 'Session details:';
                    document.querySelector('input[name="geo_visitor_control_customization[logo_url]"]').value = '<?php echo esc_url(plugins_url('img/logo.svg', __FILE__)); ?>';
                    document.querySelector('input[name="geo_visitor_control_customization[logo_size]"]').value = '400';
                    document.querySelector('input[name="geo_visitor_control_customization[text_color]"]').value = '#000000';
                    document.querySelector('input[name="geo_visitor_control_customization[highlight_color]"]').value = '#ff0000';
                    document.querySelector('input[name="geo_visitor_control_customization[background_color]"]').value = '#ffffff';
                    document.querySelector('textarea[name="geo_visitor_control_customization[custom_css]"]').value = `body {\n    font-family: Arial, sans-serif;\n    text-align: center;\n    margin: 0;\n    padding: 0;\n    display: flex;\n    justify-content: center;\n    align-items: center;\n    height: 100vh;\n}\n.container {\n    max-width: 600px;\n    margin: 0 auto;\n    padding: 30px;\n}\nh1 {\n    font-size: 24px;\n    margin-bottom: 20px;\n}\np {\n    font-size: 16px;\n    line-height: 1.5;\n    margin-bottom: 20px;\n}\n.logo {\n    margin-bottom: 30px;\n}\n.logo img {\n    max-width: 200px;\n    height: auto;\n}\n.details {\n    font-size: 16px;\n    margin-top: 30px;\n}\n.details p {\n    margin: 5px 0;\n}\n.footer {\n    margin-top: 50px;\n    font-size: 14px;\n}\n.footer a {\n    color: #0073aa;\n    text-decoration: none;\n}\n.footer a:hover {\n    text-decoration: underline;\n}`;

                    // Reset color pickers
                    document.querySelectorAll('.color-field').forEach(function(field) {
                        const colorPicker = jQuery(field).wpColorPicker();
                        colorPicker.wpColorPicker('color', field.value);
                    });
                }
            });
        </script>
        <?php
    }

    private function render_country_checkboxes() {
        $countries = GVCPLG_Data::get_countries();

        foreach ($countries as $code => $name) {
            $checked = in_array($code, $this->options['blocked_countries']) ? 'checked' : '';
            echo '<div class="checkbox-item"><label><input type="checkbox" name="geo_visitor_control_settings[blocked_countries][]" value="' . esc_attr($code) . '" ' . esc_attr($checked) . '> ' . esc_html($name) . '</label></div>';
        }
    }

    private function render_bot_checkboxes() {
        $bots = GVCPLG_Data::get_bots();

        foreach ($bots as $id => $name) {
            $checked = in_array($id, $this->options['allowed_bots']) ? 'checked' : '';
            echo '<div class="checkbox-item"><label><input type="checkbox" name="geo_visitor_control_settings[allowed_bots][]" value="' . esc_attr($id) . '" ' . esc_attr($checked) . '> ' . esc_html($name) . '</label></div>';
        }
    }
}

new GVCPLG_GeoVisitorControl();