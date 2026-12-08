<?php
/**
 * Plugin Name: MKE Admin Menu Cleaner for Clients
 * Plugin URI: https://mobile.mkettingtonbooks.com/admin-menu-cleaner/
 * Description: Simplify the WordPress admin menu for clients and staff using registered WordPress roles.
 * Version: 1.0.26
 * Author: MKE
 * Author URI: https://mobile.mkettingtonbooks.com/mkettingtonbooks-wordpress-plugins/
 * License: GPLv2 or later
 * Text Domain: mkettingtonbooks-admin-menu-cleaner-for-clients
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) { exit; }

final class AMCFC_Admin_Menu_Cleaner_For_Clients {
    const VERSION = '1.0.26';
    const OPTION_KEY = 'amcfc_settings';
    const MENU_SLUG = 'mkettingtonbooks-admin-menu-cleaner-for-clients';
    const PRO_PAGE_SLUG = 'mkettingtonbooks-admin-menu-cleaner-pro';
    const ALL_PLUGINS_PAGE_SLUG = 'mkettingtonbooks-all-mke-plugins';
    const ALL_MKE_PLUGINS_URL = 'https://mobile.mkettingtonbooks.com/mkettingtonbooks-wordpress-plugins/';

    private static $instance = null;
    private $settings = array();

    public static function instance() {
        if (self::$instance === null) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        $this->settings = $this->get_settings();
        add_action('admin_menu', array($this, 'register_settings_page'), 20);
        add_action('admin_menu', array($this, 'apply_menu_rules'), 9999);
        add_action('admin_enqueue_scripts', array($this, 'admin_assets'));
        add_action('admin_init', array($this, 'handle_post_actions'));
        
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'plugin_action_links'));
    }

    public static function activate() {
        if (!get_option(self::OPTION_KEY)) { add_option(self::OPTION_KEY, self::default_settings()); }
    }

    public static function default_settings() {
        return array(
            'enabled' => 1,
            'safe_mode' => 1,
            'role_rules' => array(),
            
            'last_updated' => current_time('mysql'),
        );
    }

    private function get_allowed_roles_for_rules() {
        global $wp_roles;
        if (!isset($wp_roles)) { $wp_roles = new WP_Roles(); }
        $roles = is_array($wp_roles->roles) ? $wp_roles->roles : array();
        ksort($roles);
        return $roles;
    }

    private function get_protected_menu_slugs() {
        return array('plugins.php', self::MENU_SLUG, self::PRO_PAGE_SLUG, self::ALL_PLUGINS_PAGE_SLUG, 'amcfc-admin-menu-cleaner');
    }

    private function filter_protected_menu_slugs($slugs) {
        $slugs = array_values(array_unique(array_filter(array_map('sanitize_text_field', (array)$slugs))));
        return array_values(array_diff($slugs, $this->get_protected_menu_slugs()));
    }

    private function clean_role_rules($raw_rules) {
        $allowed = array_keys($this->get_allowed_roles_for_rules());
        $rules = array();
        if (is_array($raw_rules)) {
            foreach ($raw_rules as $role => $slugs) {
                $role_key = sanitize_key($role);
                if (!in_array($role_key, $allowed, true)) { continue; }
                $rules[$role_key] = $this->filter_protected_menu_slugs(array_map('wp_unslash', (array)$slugs));
            }
        }
        return $rules;
    }

    private function get_settings() {
        $settings = get_option(self::OPTION_KEY, array());
        if (!is_array($settings)) { $settings = array(); }
        $settings = wp_parse_args($settings, self::default_settings());
        $settings['role_rules'] = $this->clean_role_rules(isset($settings['role_rules']) ? $settings['role_rules'] : array());
        return $settings;
    }

    private function update_settings($settings) {
        $settings['last_updated'] = current_time('mysql');
        update_option(self::OPTION_KEY, $settings, false);
        $this->settings = $settings;
    }

    public function plugin_action_links($links) {
        if (current_user_can('manage_options')) {
            $url = admin_url('admin.php?page=' . self::MENU_SLUG);
            $plugin_site_url = self::ALL_MKE_PLUGINS_URL;
            $links[] = '<a href="' . esc_url($plugin_site_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Visit MKE Plugins', 'mkettingtonbooks-admin-menu-cleaner-for-clients') . '</a>';
            array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'mkettingtonbooks-admin-menu-cleaner-for-clients') . '</a>');
        }
        return $links;
    }

    public function register_settings_page() {
        add_menu_page(esc_html__('MKE Admin Menu Cleaner', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), esc_html__('MK Admin Cleaner', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), 'manage_options', self::MENU_SLUG, array($this, 'render_settings_page'), 'dashicons-admin-generic', 58);
        remove_submenu_page(self::MENU_SLUG, self::MENU_SLUG);
        add_submenu_page(self::MENU_SLUG, esc_html__('MKE Admin Menu Cleaner Settings', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), esc_html__('Settings', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), 'manage_options', self::MENU_SLUG, array($this, 'render_settings_page'));
        add_submenu_page(self::MENU_SLUG, esc_html__('PRO Menu Cleaner Version', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), esc_html__('PRO Menu Cleaner Version', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), 'manage_options', self::PRO_PAGE_SLUG, array($this, 'render_pro_page'));
        add_submenu_page(self::MENU_SLUG, esc_html__('All MKE Plugins', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), esc_html__('All MKE Plugins', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), 'manage_options', self::ALL_PLUGINS_PAGE_SLUG, array($this, 'render_all_mke_plugins_page'));
    }

    public function admin_assets($hook) {
        if ($hook !== 'toplevel_page_' . self::MENU_SLUG && strpos($hook, self::PRO_PAGE_SLUG) === false && strpos($hook, self::ALL_PLUGINS_PAGE_SLUG) === false) { return; }
        wp_register_style('amcfc-admin', false, array(), self::VERSION);
        wp_enqueue_style('amcfc-admin');
        wp_add_inline_style('amcfc-admin', $this->admin_css());
        wp_register_script('amcfc-admin', false, array('jquery'), self::VERSION, true);
        wp_enqueue_script('amcfc-admin');
        wp_add_inline_script('amcfc-admin', $this->admin_js());
    }

    private function admin_css() {
        return '.amcfc-wrap{max-width:1180px}.amcfc-hero{background:#fff;border:1px solid #dcdcde;border-left:5px solid #2271b1;padding:18px 22px;margin:18px 0;border-radius:8px}.amcfc-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(320px,1fr);gap:18px}.amcfc-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;margin-bottom:16px;overflow:hidden}.amcfc-card summary{cursor:pointer;font-weight:700;padding:14px 16px;background:#f6f7f7}.amcfc-card[open] summary{border-bottom:1px solid #dcdcde}.amcfc-card-body{padding:16px}.amcfc-help{background:#f0f6fc;border:1px solid #c5d9ed;border-radius:6px;padding:12px;margin:0 0 16px;color:#1d2327}.amcfc-row{display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap}.amcfc-field{margin-bottom:14px}.amcfc-field label{font-weight:600;display:block;margin-bottom:5px}.amcfc-field textarea{width:100%;max-width:720px}.amcfc-menu-list{columns:2;column-gap:28px}.amcfc-role-manager{border:1px solid #dcdcde;border-radius:8px;padding:14px;background:#fbfbfc}.amcfc-role-selector{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 0 14px}.amcfc-role-selector label{font-weight:700}.amcfc-role-select{min-width:260px}.amcfc-role-panel{display:none;background:#fff;border:1px solid #e5e5e5;border-radius:8px;padding:14px;margin-top:10px}.amcfc-role-panel.is-active{display:block}.amcfc-panel-title{font-size:16px;font-weight:700;margin:0 0 8px;color:#1d2327}.amcfc-menu-item{break-inside:avoid;padding:7px 0;border-bottom:1px solid #f0f0f1}.amcfc-muted{color:#646970}.amcfc-small{font-size:12px}.amcfc-table{width:100%;border-collapse:collapse}.amcfc-table th,.amcfc-table td{border-bottom:1px solid #eee;padding:8px;text-align:left}.amcfc-warning{background:#fff8e5;border:1px solid #f0c36d;border-radius:6px;padding:12px}.amcfc-success{background:#edfaef;border:1px solid #9fd5a8;border-radius:6px;padding:10px;margin:12px 0}@media(max-width:900px){.amcfc-grid{grid-template-columns:1fr}.amcfc-menu-list{columns:1}}';
    }

    private function admin_js() {
        return 'jQuery(function($){function saveOpen(){var open=[];$(".amcfc-card").each(function(i){if(this.open){open.push(i);}});localStorage.setItem("amcfc_open_cards",JSON.stringify(open));}var saved=[];try{saved=JSON.parse(localStorage.getItem("amcfc_open_cards")||"[]");}catch(e){}if(saved.length){$(".amcfc-card").each(function(i){this.open=saved.indexOf(i)!==-1;});}$(".amcfc-card").on("toggle",saveOpen);function showRolePanel(scope){var selected=$(scope).find(".amcfc-role-select").val();$(scope).find(".amcfc-role-panel").removeClass("is-active").hide();if(selected){$("#"+selected).addClass("is-active").show();}}$(".amcfc-role-manager").each(function(){showRolePanel(this);});$(".amcfc-role-select").on("change",function(){showRolePanel($(this).closest(".amcfc-role-manager"));});$(".amcfc-check-all").on("click",function(e){e.preventDefault();$(this).closest(".amcfc-role-panel,.amcfc-card-body").find("input[type=checkbox].amcfc-menu-checkbox").prop("checked",true);});$(".amcfc-clear-all").on("click",function(e){e.preventDefault();$(this).closest(".amcfc-role-panel,.amcfc-card-body").find("input[type=checkbox].amcfc-menu-checkbox").prop("checked",false);});});';
    }

    public function handle_post_actions() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $action = $this->get_post_text('amcfc_action');
        if ($action === '') {
            return;
        }

        check_admin_referer('amcfc_save_settings', 'amcfc_nonce');
        $action = sanitize_key($action);
        $settings = $this->get_settings();

        if ($action === 'save') {
            $settings['enabled'] = $this->post_key_exists('enabled') ? 1 : 0;
            $settings['safe_mode'] = $this->post_key_exists('safe_mode') ? 1 : 0;
            $settings['role_rules'] = $this->clean_role_rules($this->get_post_array('role_rules'));

            $this->update_settings($settings);
            wp_safe_redirect($this->get_admin_page_url(array('amcfc_saved' => '1')));
            exit;
        }

        if ($action === 'reset') {
            $this->update_settings(self::default_settings());
            wp_safe_redirect($this->get_admin_page_url(array('amcfc_reset' => '1')));
            exit;
        }
    }

    private function get_post_text($key) {
        if (!isset($_POST[$key])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the caller before values are used.
            return '';
        }
        return sanitize_text_field(wp_unslash($_POST[$key])); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the caller before values are used.
    }

    private function get_post_array($key) {
        if (!isset($_POST[$key]) || !is_array($_POST[$key])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the caller before values are used.
            return array();
        }
        return map_deep(wp_unslash($_POST[$key]), 'sanitize_text_field'); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the caller before values are used.
    }

    private function post_key_exists($key) {
        return isset($_POST[$key]); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checkbox presence only; nonce is verified by handle_post_actions().
    }

    private function get_current_menu_items() {
        global $menu;
        $items = array();
        if (!is_array($menu)) { return $items; }
        foreach ($menu as $m) {
            if (empty($m[2])) { continue; }
            $slug = (string)$m[2];
            if (in_array($slug, $this->get_protected_menu_slugs(), true)) { continue; }
            $label = isset($m[0]) ? wp_strip_all_tags(preg_replace('/<span.*$/', '', (string)$m[0])) : $slug;
            if ($label === '') { $label = $slug; }
            $items[$slug] = array('slug' => $slug, 'label' => $label);
        }
        ksort($items);
        return $items;
    }

    private function current_user_hidden_slugs() {
        if (empty($this->settings['enabled'])) { return array(); }
        $user = wp_get_current_user();
        if (!$user || empty($user->ID)) { return array(); }
        $hidden = array();
        $allowed_roles = array_keys($this->get_allowed_roles_for_rules());
        $role_rules = isset($this->settings['role_rules']) && is_array($this->settings['role_rules']) ? $this->settings['role_rules'] : array();
        foreach ((array)$user->roles as $role) {
            if (!in_array($role, $allowed_roles, true)) { continue; }
            if (!empty($role_rules[$role]) && is_array($role_rules[$role])) { $hidden = array_merge($hidden, $role_rules[$role]); }
        }
        
        $hidden = $this->filter_protected_menu_slugs($hidden);
        if (!empty($this->settings['safe_mode']) && current_user_can('manage_options')) {
            $protected = array('users.php', 'options-general.php', 'tools.php');
            $hidden = array_values(array_diff($hidden, $protected));
        }
        return $hidden;
    }

    public function apply_menu_rules() {
        $hidden = $this->current_user_hidden_slugs();
        foreach ($hidden as $slug) { if (!in_array($slug, $this->get_protected_menu_slugs(), true)) { remove_menu_page($slug); } }
    }



    private function get_notice_flag($key) {
        $flag = $this->get_query_text($key);
        $notice_nonce = $this->get_query_text('amcfc_notice_nonce');

        if ($flag === '' || $notice_nonce === '') {
            return false;
        }

        if (!wp_verify_nonce($notice_nonce, 'amcfc_admin_notice')) {
            return false;
        }

        return true;
    }

    private function get_query_text($key) {
        if (!isset($_GET[$key])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified in get_notice_flag().
            return '';
        }
        return sanitize_text_field(wp_unslash($_GET[$key])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified in get_notice_flag().
    }

    private function get_admin_page_url($args = array()) {
        $base_args = array('page' => self::MENU_SLUG);
        $args = array_merge($base_args, $args);
        if (isset($args['amcfc_saved']) || isset($args['amcfc_reset'])) {
            $args['amcfc_notice_nonce'] = wp_create_nonce('amcfc_admin_notice');
        }
        return add_query_arg($args, admin_url('admin.php'));
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) { return; }
        $this->settings = $this->get_settings();
        $roles = $this->get_allowed_roles_for_rules();
        $items = $this->get_current_menu_items();
        
        ?>
        <div class="wrap amcfc-wrap">
            <div class="amcfc-hero">
                <h1><?php esc_html_e('MKE Admin Menu Cleaner for Clients', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></h1>
                <p><?php esc_html_e('Simplify the WordPress dashboard by hiding menus that clients and staff do not need to see for registered WordPress roles.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></p>
                <p class="amcfc-muted"><strong><?php esc_html_e('Version:', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></strong> <?php echo esc_html(self::VERSION); ?> &nbsp; <strong><?php esc_html_e('Last updated:', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></strong> <?php echo esc_html($this->settings['last_updated']); ?></p>
            </div>
            <?php if ($this->get_notice_flag('amcfc_saved')) : ?><div class="amcfc-success"><?php esc_html_e('Settings saved.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></div><?php endif; ?>
            <?php if ($this->get_notice_flag('amcfc_reset')) : ?><div class="amcfc-success"><?php esc_html_e('Settings reset.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></div><?php endif; ?>
            <form method="post">
                <?php wp_nonce_field('amcfc_save_settings', 'amcfc_nonce'); ?>
                <input type="hidden" name="amcfc_action" value="save" />
                <div class="amcfc-grid">
                    <div>
                        <details class="amcfc-card">
                            <summary><?php esc_html_e('General Settings', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></summary>
                            <div class="amcfc-card-body">
                                <div class="amcfc-help"><?php esc_html_e('Turn menu cleaning on or off. Safe Mode is recommended while testing because it helps prevent administrators from hiding critical management screens from themselves.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></div>
                                <p><label><input type="checkbox" name="enabled" value="1" <?php checked($this->settings['enabled'], 1); ?> /> <?php esc_html_e('Enable admin menu cleaning', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></label></p>
                                <p><label><input type="checkbox" name="safe_mode" value="1" <?php checked($this->settings['safe_mode'], 1); ?> /> <?php esc_html_e('Safe Mode: do not hide critical admin tools from administrators', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></label></p>
                            </div>
                        </details>

                        <details class="amcfc-card">
                            <summary><?php esc_html_e('WordPress Roles', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></summary>
                            <div class="amcfc-card-body">
                                <div class="amcfc-help"><?php esc_html_e('Use this section to hide selected admin menu items for registered WordPress roles on this site, including default WordPress roles and roles added by plugins or themes. Choose one role from the dropdown, then check the menu items to hide for that role. Safety protection: the MKE Admin Menu Cleaner menu and the WordPress Plugins listing cannot be hidden and are not shown as choices.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></div>
                                <div class="amcfc-role-manager">
                                    <div class="amcfc-role-selector">
                                        <label for="amcfc_role_select"><?php esc_html_e('Choose role to edit:', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></label>
                                        <select id="amcfc_role_select" class="amcfc-role-select">
                                            <?php foreach ($roles as $role_key => $role) : $panel_id = 'amcfc-role-panel-' . sanitize_html_class($role_key); ?>
                                                <option value="<?php echo esc_attr($panel_id); ?>"><?php echo esc_html(translate_user_role($role['name'])); ?> (<?php echo esc_html($role_key); ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                        <span class="amcfc-small amcfc-muted"><?php esc_html_e('Only one role is shown at a time to keep the screen easier to use.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></span>
                                    </div>
                                    <?php foreach ($roles as $role_key => $role) :
                                        $panel_id = 'amcfc-role-panel-' . sanitize_html_class($role_key);
                                        $hidden_for_role = isset($this->settings['role_rules'][$role_key]) ? (array)$this->settings['role_rules'][$role_key] : array();
                                    ?>
                                        <div class="amcfc-role-panel" id="<?php echo esc_attr($panel_id); ?>">
                                            <div class="amcfc-panel-title">
                                                <?php
                                                /* translators: %s: WordPress user role name. */
                                                printf(esc_html__('Hidden menus for %s', 'mkettingtonbooks-admin-menu-cleaner-for-clients'), esc_html(translate_user_role($role['name'])));
                                                ?>
                                            </div>
                                            <p class="amcfc-small amcfc-muted"><?php esc_html_e('Checked items are hidden for users with this role after you save.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></p>
                                            <div class="amcfc-row">
                                                <p><a href="#" class="button amcfc-check-all"><?php esc_html_e('Hide all listed menus', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></a></p>
                                                <p><a href="#" class="button amcfc-clear-all"><?php esc_html_e('Clear selections', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></a></p>
                                                
                                            </div>
                                            <?php $this->render_menu_checkboxes('role_rules[' . esc_attr($role_key) . '][]', $items, $hidden_for_role); ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </details>
                    </div>
                    <div>
                        <details class="amcfc-card">
                            <summary><?php esc_html_e('Help: How to Use This Plugin', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></summary>
                            <div class="amcfc-card-body">
                                <div class="amcfc-help"><?php esc_html_e('This plugin does not delete capabilities or content. It simplifies the admin menu so clients do not see screens they do not need.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></div>
                                <ol><li><?php esc_html_e('Leave Safe Mode enabled while testing.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li><li><?php esc_html_e('Open WordPress Roles.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li><li><?php esc_html_e('Choose the WordPress role you want to simplify.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li><li><?php esc_html_e('Check the menu items you want hidden.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li><li><?php esc_html_e('Save changes, then test with a non-administrator account.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li></ol>
                                <div class="amcfc-warning"><strong><?php esc_html_e('Important:', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></strong> <?php esc_html_e('Hiding a menu item is not the same as changing permissions. Keep WordPress roles and capabilities set correctly for security. The Admin Menu Cleaner menu and the WordPress Plugins listing are always protected so you cannot hide the plugin controls or the plugin listing.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></div>
                            </div>
                        </details>
                        <details class="amcfc-card"><summary><?php esc_html_e('Reset', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></summary><div class="amcfc-card-body"><button type="submit" name="amcfc_action" value="reset" class="button" onclick="return confirm('<?php echo esc_js(__('Reset all MKE Admin Menu Cleaner settings?', 'mkettingtonbooks-admin-menu-cleaner-for-clients')); ?>');"><?php esc_html_e('Reset All Settings', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></button></div></details>
                    </div>
                </div>
                <p class="submit"><button type="submit" class="button button-primary button-large"><?php esc_html_e('Save Admin Menu Rules', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></button></p>
            </form>
        </div>
        <?php
    }

    public function render_pro_page() {
        if (!current_user_can('manage_options')) { return; }
        $plugin_site_url = 'https://mobile.mkettingtonbooks.com/admin-menu-cleaner/';
        $all_plugins_url = self::ALL_MKE_PLUGINS_URL;
        ?>
        <div class="wrap amcfc-wrap">
            <div class="amcfc-hero">
                <h1><?php esc_html_e('PRO Menu Cleaner Version', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></h1>
                <p><?php esc_html_e('The WordPress.org version is fully functional for registered WordPress role-based admin menu cleanup. A separate PRO version is available outside WordPress.org for site owners and agencies that want additional workflow tools.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></p>
            </div>
            <div class="amcfc-grid">
                <div>
                    <details class="amcfc-card" open>
                        <summary><?php esc_html_e('Additional PRO Version Features', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></summary>
                        <div class="amcfc-card-body">
                            <div class="amcfc-help"><?php esc_html_e('These are separate-version features. They are not disabled controls in this WordPress.org plugin.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></div>
                            <ul class="ul-disc">
                                <li><?php esc_html_e('Individual user menu rules for special client or staff accounts.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li>
                                <li><?php esc_html_e('Import and export settings for moving menu rules between sites.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li>
                                <li><?php esc_html_e('Reusable agency presets for common client dashboard setups.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li>
                                <li><?php esc_html_e('Additional dashboard cleanup options for client-focused WordPress installs.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li>
                                <li><?php esc_html_e('Priority support and updates from MKE.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></li>
                            </ul>
                            <p class="amcfc-row">
                                <a class="button button-primary" href="<?php echo esc_url($plugin_site_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View the PRO Version', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></a>
                                <a class="button" href="<?php echo esc_url($all_plugins_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View All MKE Plugins', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></a>
                            </p>
                        </div>
                    </details>
                </div>
                <div>
                    <details class="amcfc-card" open>
                        <summary><?php esc_html_e('Current WordPress.org Version', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></summary>
                        <div class="amcfc-card-body">
                            <p><?php esc_html_e('This installed WordPress.org plugin includes role-based menu cleaning for registered WordPress roles available on this site, including default WordPress roles and roles added by plugins or themes. There are no license checks, trial limits, or disabled built-in controls in this version.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></p>
                            <p><a class="button" href="<?php echo esc_url($this->get_admin_page_url()); ?>"><?php esc_html_e('Return to Menu Cleaner Settings', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></a></p>
                        </div>
                    </details>
                </div>
            </div>
        </div>
        <?php
    }


    public function render_all_mke_plugins_page() {
        if (!current_user_can('manage_options')) { return; }
        $all_plugins_url = self::ALL_MKE_PLUGINS_URL;
        ?>
        <div class="wrap amcfc-wrap">
            <div class="amcfc-hero">
                <h1><?php esc_html_e('All MKE Plugins', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></h1>
                <p><?php esc_html_e('Visit the MKE WordPress plugins page to see additional plugins, updates, and related tools from MKE.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></p>
            </div>
            <div class="amcfc-grid">
                <div>
                    <details class="amcfc-card" open>
                        <summary><?php esc_html_e('MKE WordPress Plugins', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></summary>
                        <div class="amcfc-card-body">
                            <div class="amcfc-help"><?php esc_html_e('This link opens the MKE WordPress plugins listing in a new browser tab.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></div>
                            <p><a class="button button-primary button-large" href="<?php echo esc_url($all_plugins_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open All MKE Plugins', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></a></p>
                            <p class="amcfc-small amcfc-muted"><?php echo esc_html($all_plugins_url); ?></p>
                        </div>
                    </details>
                </div>
                <div>
                    <details class="amcfc-card" open>
                        <summary><?php esc_html_e('Menu Cleaner Settings', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></summary>
                        <div class="amcfc-card-body">
                            <p><?php esc_html_e('Return to the main settings screen to manage role-based admin menu cleanup for this site.', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></p>
                            <p><a class="button" href="<?php echo esc_url($this->get_admin_page_url()); ?>"><?php esc_html_e('Return to Menu Cleaner Settings', 'mkettingtonbooks-admin-menu-cleaner-for-clients'); ?></a></p>
                        </div>
                    </details>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_menu_checkboxes($field_name, $items, $selected) {
        if (empty($items)) { echo '<p>' . esc_html__('No admin menu items were detected. Reload this page after other plugins have finished loading.', 'mkettingtonbooks-admin-menu-cleaner-for-clients') . '</p>'; return; }
        echo '<div class="amcfc-menu-list">';
        foreach ($items as $slug => $item) {
            if (in_array($slug, $this->get_protected_menu_slugs(), true)) { continue; }
            echo '<div class="amcfc-menu-item"><label><input class="amcfc-menu-checkbox" type="checkbox" name="' . esc_attr($field_name) . '" value="' . esc_attr($slug) . '" ' . checked(in_array($slug, (array)$selected, true), true, false) . ' /> ' . esc_html($item['label']) . '</label><br><span class="amcfc-small amcfc-muted">' . esc_html($slug) . '</span></div>';
        }
        echo '</div>';
    }
}

register_activation_hook(__FILE__, array('AMCFC_Admin_Menu_Cleaner_For_Clients', 'activate'));
AMCFC_Admin_Menu_Cleaner_For_Clients::instance();
