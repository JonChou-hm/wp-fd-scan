<?php
if (!defined('ABSPATH')) exit;

class DFUXWHLA_Admin {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_menu', [__CLASS__, 'fix_menu_items'], 999);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets']);

        add_action('admin_post_dfuxwhla_save_settings', [__CLASS__, 'save_settings']);
        add_action('admin_post_dfuxwhla_save_admin_menu_rules', [__CLASS__, 'save_admin_menu_rules']);
    }

    public static function enqueue_admin_assets($hook) {
        // Always enqueue admin CSS for icon styling (needed on all admin pages)
        wp_enqueue_style(
            'dfuxwhla-admin',
            DFUXWHLA_URL . 'assets/admin.css',
            ['wp-admin', 'common', 'forms'], // Dependencies to ensure it loads after WordPress core styles
            DFUXWHLA_Suite::VERSION,
            'all'
        );
        
        // Only add page-specific inline styles on our admin pages
        if (strpos($hook, 'dfuxwhla-') === false && $hook !== 'toplevel_page_dfuxwhla-suite') {
            return;
        }
        
        // Add inline styles with high specificity to override WordPress 6.9
        $inline_css = '
            /* Override WordPress 6.9 conflicts */
            body.dfuxwhla-admin-wrap .dfuxwhla-admin-wrap,
            #wpbody-content .dfuxwhla-admin-wrap {
                position: relative;
                z-index: 1;
            }
            body .dfuxwhla-card {
                position: relative;
                z-index: 1;
            }
            body .dfuxwhla-form-table,
            body .dfuxwhla-table {
                position: relative;
                z-index: 1;
            }
            /* Hide digital fields by default - only show when digital product is selected */
            /* Use maximum specificity to override WordPress admin styles */
            body.wp-admin #wpbody-content .dfuxwhla-form-table #digital-fields,
            body.wp-admin .dfuxwhla-form-table #digital-fields,
            body #wpbody-content .dfuxwhla-form-table #digital-fields,
            body .dfuxwhla-form-table #digital-fields,
            body #digital-fields {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
                overflow: hidden !important;
            }
            body.wp-admin #wpbody-content .dfuxwhla-form-table #digital-fields.dfuxwhla-show,
            body.wp-admin .dfuxwhla-form-table #digital-fields.dfuxwhla-show,
            body #wpbody-content .dfuxwhla-form-table #digital-fields.dfuxwhla-show,
            body .dfuxwhla-form-table #digital-fields.dfuxwhla-show,
            body #digital-fields.dfuxwhla-show {
                display: table-row !important;
                visibility: visible !important;
                height: auto !important;
                overflow: visible !important;
            }
        ';
        wp_add_inline_style('dfuxwhla-admin', $inline_css);
    }

    public static function menu() {
        // Get settings to check module visibility
        $s = DFUXWHLA_Helpers::get_settings();
        
        // Use WordPress Dashicon for menu icon (prevents overlap issues)
        // dashicons-admin-users is appropriate for login/authentication/white label plugin
        $icon_url = 'dashicons-admin-users';
        
        // Main DFUX White Label Lite menu (Top Level) - shows General Settings
        add_menu_page('DFUX White Label Lite', 'DFUX White Label Lite', 'manage_options', 'dfuxwhla-suite', [__CLASS__, 'page_settings'], $icon_url, 58);
        
        // Explicitly add the first submenu item to avoid conflicts
        add_submenu_page('dfuxwhla-suite', 'General Settings', 'General Settings', 'manage_options', 'dfuxwhla-suite', [__CLASS__, 'page_settings']);
        
        // Diagnostics page is Pro feature (available in separate Pro plugin)
    }

    public static function fix_menu_items() {
        global $submenu;
        // Ensure the first submenu item is properly named (in case WordPress duplicates it)
        if (isset($submenu['dfuxwhla-suite'])) {
            foreach ($submenu['dfuxwhla-suite'] as $key => $item) {
                if ($item[2] === 'dfuxwhla-suite' && $item[0] !== 'General Settings') {
                    $submenu['dfuxwhla-suite'][$key][0] = 'General Settings';
                    break;
                }
            }
        }
    }

    /**
     * Display admin notice messages based on URL parameters
     * Checks for: settings-updated, success, error, deleted, created, updated
     */
    public static function display_admin_notices() {
        $message = '';
        $type = 'success';

        // Check for settings-updated (WordPress standard)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        if (isset($_GET['settings-updated'])) {
            $message = 'Settings saved successfully.';
        }
        // Check for success parameter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        elseif (isset($_GET['success'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- GET request, read-only; sanitized below
            $success_param = wp_unslash($_GET['success']);
            $message = sanitize_text_field(urldecode($success_param));
            if (empty($message)) {
                $message = 'Operation completed successfully.';
            }
        }
        // Check for error parameter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        elseif (isset($_GET['error'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- GET request, read-only; sanitized below
            $error_param = wp_unslash($_GET['error']);
            $message = sanitize_text_field(urldecode($error_param));
            $type = 'error';
            if (empty($message)) {
                $message = 'An error occurred.';
            }
        }
        // Check for deleted parameter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        elseif (isset($_GET['deleted'])) {
            $message = 'Item deleted successfully.';
        }
        // Check for created parameter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        elseif (isset($_GET['created'])) {
            $message = 'Item created successfully.';
        }
        // Check for updated parameter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        elseif (isset($_GET['updated'])) {
            $message = 'Item updated successfully.';
        }

        if ($message) {
            echo '<div class="notice notice-' . esc_attr($type) . ' is-dismissible"><p>' . esc_html($message) . '</p></div>';
        }
    }

    public static function page_settings() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'dfux-white-label-lite'));
        }
        $s = DFUXWHLA_Helpers::get_settings();
        
        // Get active tab
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general';
        ?>
        <div class="wrap dfuxwhla-admin-wrap">
            <div class="dfuxwhla-admin-header">
                <h1>DFUX White Label Lite - Settings</h1>
                <p>Custom login/logout, redirects, dashboard replacement, admin bar, and automations.</p>
            </div>

            <?php self::display_admin_notices(); ?>

            <!-- Tab Navigation -->
            <nav class="dfuxwhla-tab-nav">
                <a href="<?php echo esc_url(admin_url('admin.php?page=dfuxwhla-suite&tab=general')); ?>" 
                   class="dfuxwhla-tab <?php echo $active_tab === 'general' ? 'dfuxwhla-tab-active' : ''; ?>">
                    General Settings
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=dfuxwhla-suite&tab=admin-menu')); ?>" 
                   class="dfuxwhla-tab <?php echo $active_tab === 'admin-menu' ? 'dfuxwhla-tab-active' : ''; ?>">
                    Admin Menu Rules
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=dfuxwhla-suite&tab=dashboards')); ?>" 
                   class="dfuxwhla-tab <?php echo $active_tab === 'dashboards' ? 'dfuxwhla-tab-active' : ''; ?>">
                    Dashboards Setting
                </a>
            </nav>

            <?php if ($active_tab === 'general'): ?>
            <div class="dfuxwhla-card">
                <div class="dfuxwhla-card-header">
                    <h2>General Settings</h2>
                </div>
                <div class="dfuxwhla-card-body">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php DFUXWHLA_Helpers::nonce_field('dfuxwhla_save_settings'); ?>
                    <input type="hidden" name="action" value="dfuxwhla_save_settings">

                    <table class="form-table dfuxwhla-form-table" role="presentation">
                    <tr>
                        <th scope="row">Custom Login Page</th>
                        <td>
                            <?php
                            wp_dropdown_pages([
                                'name' => 'login_page_id',
                                'selected' => (int)$s['login_page_id'],
                                'show_option_none' => '-- Select a page --',
                            ]);
                            ?>
                            <p class="description">Create a page and place <code>[dfuxwhla_login_form]</code> on it.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Force replace wp-login.php (GET only)</th>
                        <td>
                            <label><input type="checkbox" name="force_custom_login_for_wp_login_get" value="1" <?php checked(!empty($s['force_custom_login_for_wp_login_get'])); ?>> Enable</label>
                            <p class="description">Redirects wp-login.php GET requests to your custom login page. Never redirects POST to avoid breaking authentication.</p>
                        </td>
                    </tr>
                </table>
                    <div class="submit">
                        <?php submit_button('Save Settings', 'primary', 'submit', false, ['class' => 'dfuxwhla-btn dfuxwhla-btn-primary']); ?>
                    </div>
                </form>
                </div>
            </div>

            <div class="dfuxwhla-card">
                <div class="dfuxwhla-card-header">
                    <h2>Available Shortcodes</h2>
                    <p>Complete list of all available shortcodes for use in your pages and posts.</p>
                </div>
                <div class="dfuxwhla-card-body">
                    <table class="dfuxwhla-table" style="margin-top: 0;">
                        <thead>
                            <tr>
                                <th style="width: 200px;">Shortcode</th>
                                <th>Description</th>
                                <th>Usage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><code>[dfuxwhla_login_form]</code></td>
                                <td>Displays a login form with tabs for login, registration, and password reset.</td>
                                <td>Place on your login page. Supports <code>redirect_to</code> parameter via URL query string.</td>
                            </tr>
                            <tr>
                                <td><code>[dfuxwhla_register_form]</code></td>
                                <td>Displays the login form with registration tab active (same as <code>[dfuxwhla_login_form]</code>).</td>
                                <td>Use if you want to show registration by default. Registration is now integrated into the main login form.</td>
                            </tr>
                            <tr>
                                <td><code>[dfuxwhla_logout_link]</code></td>
                                <td>Displays a logout link/button.</td>
                                <td>Use anywhere on your site. Optional: <code>redirect_to</code> attribute for custom redirect URL.</td>
                            </tr>
                            <tr>
                                <td><code>[dfuxwhla_user_dashboard]</code></td>
                                <td>Displays a customizable user dashboard with user information and account details.</td>
                                <td>Place on the pages you assign to roles in Dashboards settings. Shows user info and account details.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>


            <?php elseif ($active_tab === 'admin-menu'): ?>
            <?php
            // Admin Menu Rules Tab Content
            $rules = DFUXWHLA_Admin_Menu::get_rules();
            $all_roles = wp_roles()->roles;
            // Remove demo system roles
            unset($all_roles['demo_sys_demo_admin']);
            $common_pages = [
                'index.php' => 'Dashboard',
                'edit.php' => 'Posts',
                'upload.php' => 'Media',
                'edit.php?post_type=page' => 'Pages',
                'users.php' => 'Users',
                'tools.php' => 'Tools',
                'options-general.php' => 'Settings',
            ];
            ?>
            <div class="dfuxwhla-card">
                <div class="dfuxwhla-card-header">
                    <h2>wp-admin menu Visibility Rules</h2>
                    <p>Hide wp-admin menu pages by role (admins are never restricted).</p>
                </div>
                <div class="dfuxwhla-card-body">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php DFUXWHLA_Helpers::nonce_field('dfuxwhla_save_admin_menu_rules'); ?>
                    <input type="hidden" name="action" value="dfuxwhla_save_admin_menu_rules">
                    <table class="dfuxwhla-table">
                    <thead><tr><th style="width: 200px;">Role</th><th>Hide Menu Items</th></tr></thead>
                    <tbody>
                    <?php foreach ($all_roles as $key=>$r):
                        $hide = $rules[$key]['hide'] ?? [];
                        if (!is_array($hide)) $hide = [];
                    ?>
                        <tr>
                            <td style="width: 200px; vertical-align: top; padding-top: 15px;"><strong><?php echo esc_html($r['name']); ?></strong><br><code style="font-size: 11px;"><?php echo esc_html($key); ?></code></td>
                            <td>
                                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px 20px; padding: 5px 0;">
                                    <?php foreach ($common_pages as $slug=>$label): ?>
                                        <label class="dfuxwhla-inline-checkbox" style="margin: 0; display: flex; align-items: center;">
                                            <input type="checkbox" name="rules[<?php echo esc_attr($key); ?>][hide][]" value="<?php echo esc_attr($slug); ?>" <?php checked(in_array($slug, $hide, true)); ?> style="margin-right: 6px;">
                                            <span><?php echo esc_html($label); ?></span>
                                    </label>
                                <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="submit">
                    <?php submit_button('Save Rules', 'primary', 'submit', false, ['class' => 'dfuxwhla-btn dfuxwhla-btn-primary']); ?>
                </div>
            </form>
                </div>
            </div>
            <?php elseif ($active_tab === 'dashboards'): ?>
            <?php
            // Dashboards Setting Tab Content
            $map = $s['dashboard_role_page_ids'] ?? [];
            if (!is_array($map)) $map = [];
            $all_roles = wp_roles()->roles;
            // Remove demo system roles
            unset($all_roles['demo_sys_demo_admin']);
            ?>
            <div class="dfuxwhla-card">
                <div class="dfuxwhla-card-header">
                    <h2>Role Dashboard Mappings</h2>
                    <p>When non-admins access wp-admin, they will be redirected to their role dashboard page. <strong>Note:</strong> Make sure the selected pages contain the <code>[dfuxwhla_user_dashboard]</code> shortcode.</p>
                </div>
                <div class="dfuxwhla-card-body">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php DFUXWHLA_Helpers::nonce_field('dfuxwhla_save_settings'); ?>
                <input type="hidden" name="action" value="dfuxwhla_save_settings">
                <input type="hidden" name="dfuxwhla_partial" value="dashboards">

                <table class="dfuxwhla-table">
                    <thead><tr><th>Role</th><th>Dashboard Page</th></tr></thead>
                    <tbody>
                    <?php
                    foreach ($all_roles as $key=>$r):
                    ?>
                        <tr>
                            <td>
                                <?php echo esc_html($r['name']); ?> <code><?php echo esc_html($key); ?></code>
                            </td>
                            <td>
                                <?php
                                wp_dropdown_pages([
                                    'name' => 'dashboard_role_page_ids['.esc_attr($key).']',
                                    'selected' => (int)($map[$key] ?? 0),
                                    'show_option_none' => '-- none --'
                                ]);
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                    <div class="submit">
                        <?php submit_button('Save Dashboards', 'primary', 'submit', false, ['class' => 'dfuxwhla-btn dfuxwhla-btn-primary']); ?>
                    </div>
                </form>
                </div>
            </div>
            <?php endif; ?>

            <!-- Support Section -->
            <div class="dfuxwhla-card">
                <div class="dfuxwhla-card-header">
                    <h2>Support & Contact</h2>
                    <p>Need help or have questions about the plugin?</p>
                </div>
                <div class="dfuxwhla-card-body">
                    <p>If you encounter any issues or have questions about plugin functionality, please contact us:</p>
                    <ul style="list-style: disc; margin-left: 20px; margin-top: 10px;">
                        <li><strong>Support Forum:</strong> <a href="https://wordpress.org/support/plugin/dfux-white-label-lite/" target="_blank">WordPress.org Support Forum</a></li>
                        <li><strong>Website:</strong> <a href="https://petafusion.com/" target="_blank">https://petafusion.com/</a></li>
                    </ul>
                    <p style="margin-top: 15px;"><strong>Before reporting an issue, please:</strong></p>
                    <ul style="list-style: disc; margin-left: 20px; margin-top: 10px;">
                        <li>Check the <a href="https://wordpress.org/plugins/dfux-white-label-lite/#description" target="_blank">plugin documentation</a></li>
                        <li>Review the <a href="https://wordpress.org/support/plugin/dfux-white-label-lite/" target="_blank">support forum</a> for similar issues</li>
                        <li>Ensure your WordPress, PHP, and plugin versions are up to date</li>
                        <li>Deactivate other plugins temporarily to check for conflicts</li>
                    </ul>
                </div>
            </div>
        </div>
        <?php
    }

    public static function page_dashboards() {
        // Redirect to General Settings with dashboards tab
        wp_safe_redirect(admin_url('admin.php?page=dfuxwhla-suite&tab=dashboards'));
        exit;
    }



    public static function page_admin_menu_rules() {
        // Redirect to General Settings with admin-menu tab
        wp_safe_redirect(admin_url('admin.php?page=dfuxwhla-suite&tab=admin-menu'));
        exit;
    }















    // Diagnostics page removed - available in Pro plugin only

    public static function save_settings() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'dfux-white-label-lite'));
        }
        check_admin_referer('dfuxwhla_save_settings');

        $s = DFUXWHLA_Helpers::get_settings();
        $partial = sanitize_key($_POST['dfuxwhla_partial'] ?? '');

        $fields = [
            'login_page_id' => 'int',
            'force_custom_login_for_wp_login_get' => 'bool',
            'hide_admin_bar_for_roles' => 'csv_roles',
        ];

        foreach ($fields as $k=>$type) {
            // For bool fields, always process (they may not be in POST if unchecked)
            // For other fields, skip only if the field truly doesn't exist in the form submission
            // Note: Empty strings are still submitted, so we need to check isset() not empty()
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- isset() check only, value sanitized below
            if ($type !== 'bool' && !isset($_POST[$k])) {
                continue; // Field doesn't exist in form submission - skip it
            }

            if ($type === 'bool') {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- isset() check only, value is 1 or 0
                $s[$k] = isset($_POST[$k]) ? 1 : 0;
            } elseif ($type === 'int') {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Casting to int sanitizes the value
                $post_value = wp_unslash($_POST[$k] ?? 0);
                $s[$k] = (int)$post_value;
            } elseif ($type === 'email') {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized below
                $s[$k] = sanitize_email(wp_unslash($_POST[$k] ?? ''));
            } elseif ($type === 'url') {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized below
                $s[$k] = esc_url_raw(wp_unslash($_POST[$k] ?? ''));
            } elseif ($type === 'textarea') {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized below
                $s[$k] = wp_kses_post(wp_unslash($_POST[$k] ?? ''));
            } elseif ($type === 'csv_roles') {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized below
                $val = sanitize_text_field(wp_unslash($_POST[$k] ?? ''));
                $s[$k] = array_filter(array_map('sanitize_key', array_map('trim', explode(',', $val))));
            } else {
                // For regular text fields, save the value (even if empty - allows clearing the field)
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized below
                $s[$k] = sanitize_text_field(wp_unslash($_POST[$k] ?? ''));
            }
        }

        if ($partial === 'dashboards') {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized in loop below
            $dashboard_post_data = isset($_POST['dashboard_role_page_ids']) && is_array($_POST['dashboard_role_page_ids']) ? wp_unslash($_POST['dashboard_role_page_ids']) : [];
            $map = [];
            $dashboard_data = $dashboard_post_data;
            foreach ((array)$dashboard_data as $role=>$pid) {
                $role = sanitize_key($role);
                $pid = absint($pid);
                // Only store non-zero page IDs (skip "-- none --" selections)
                if ($pid > 0) {
                    $map[$role] = $pid;
                }
            }
            $s['dashboard_role_page_ids'] = $map;
        }

        DFUXWHLA_Helpers::update_settings($s);
        
        // Redirect to appropriate page based on partial
        if ($partial === 'dashboards') {
            wp_safe_redirect(admin_url('admin.php?page=dfuxwhla-suite&tab=dashboards&settings-updated=1'));
        } elseif ($partial === 'admin-menu' || $partial === 'admin-menu-other') {
            wp_safe_redirect(admin_url('admin.php?page=dfuxwhla-suite&tab=admin-menu&settings-updated=1'));
        } else {
            // Always redirect to the settings page with success parameter
            wp_safe_redirect(admin_url('admin.php?page=dfuxwhla-suite&settings-updated=1'));
        }
        exit;
    }

    public static function save_admin_menu_rules() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'dfux-white-label-lite'));
        }
        check_admin_referer('dfuxwhla_save_admin_menu_rules');

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized in loop below
        $rules_post_data = isset($_POST['rules']) && is_array($_POST['rules']) ? wp_unslash($_POST['rules']) : [];
        $rules = $rules_post_data;
        $clean = [];
        
        foreach ($rules as $role=>$r) {
            $role = sanitize_key($role);
            $hide = isset($r['hide']) ? array_map('sanitize_text_field', (array)$r['hide']) : [];
            $clean[$role] = ['hide' => array_values(array_unique($hide))];
        }
        update_option(DFUXWHLA_Suite::OPT_ADMIN_MENU_RULES, $clean, false);
        // Clear cached settings to apply new admin menu rules immediately
        DFUXWHLA_Helpers::clear_settings_cache();
        wp_safe_redirect(admin_url('admin.php?page=dfuxwhla-suite&tab=admin-menu&updated=1'));
        exit;
    }





















    // Export/Import settings removed - available in Pro plugin only

}
