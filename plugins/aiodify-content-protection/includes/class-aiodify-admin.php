<?php
/**
 * Admin handler class for Aiodify Content Protection.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Aiodify_Admin {

    /**
     * Option key name in wp_options.
     */
    const OPTION_KEY = 'aiodify_cp_settings';

    /**
     * Constructor.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'wp_ajax_aiodify_save_settings', array( $this, 'ajax_save_settings' ) );
        add_action( 'wp_ajax_aiodify_reset_settings', array( $this, 'ajax_reset_settings' ) );
    }

    /**
     * Register top-level admin menu and page.
     */
    public function register_admin_menu() {
        add_menu_page(
            __( 'Aiodify Content Guard', 'aiodify-content-protection' ),
            __( 'Content Guard', 'aiodify-content-protection' ),
            'manage_options',
            'aiodify-content-protection',
            array( $this, 'render_admin_page' ),
            'dashicons-shield-alt',
            81
        );
    }

    /**
     * Register settings in WordPress settings API.
     */
    public function register_settings() {
        register_setting(
            'aiodify_cp_settings_group',
            self::OPTION_KEY,
            array( $this, 'sanitize_settings' )
        );
    }

    /**
     * Enqueue Admin scripts and styles strictly on the plugin settings screen.
     *
     * @param string $hook The current admin page hook.
     */
    public function enqueue_admin_assets( $hook ) {
        if ( $hook !== 'toplevel_page_aiodify-content-protection' ) {
            return;
        }

        // Admin CSS
        wp_enqueue_style(
            'aiodify-admin-style',
            AIODIFY_CP_PLUGIN_URL . 'assets/css/aiodify-admin.css',
            array(),
            AIODIFY_CP_VERSION
        );

        // Toast styles for live preview in admin
        wp_enqueue_style(
            'aiodify-protection-style',
            AIODIFY_CP_PLUGIN_URL . 'assets/css/aiodify-protection.css',
            array(),
            AIODIFY_CP_VERSION
        );

        // Admin JS
        wp_enqueue_script(
            'aiodify-admin-script',
            AIODIFY_CP_PLUGIN_URL . 'assets/js/aiodify-admin.js',
            array( 'jquery' ),
            AIODIFY_CP_VERSION,
            true
        );

        // Localize for AJAX
        wp_localize_script(
            'aiodify-admin-script',
            'aiodifyAdminData',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'aiodify_admin_nonce' ),
                'strings' => array(
                    'saved'       => __( 'Settings saved successfully!', 'aiodify-content-protection' ),
                    'resetDone'   => __( 'Defaults restored successfully!', 'aiodify-content-protection' ),
                    'resetPrompt' => __( 'Are you sure you want to reset all settings to their default values?', 'aiodify-content-protection' ),
                    'error'       => __( 'An error occurred. Please try again.', 'aiodify-content-protection' ),
                ),
            )
        );
    }

    /**
     * Sanitize settings fields.
     *
     * @param array $input Raw form data.
     * @return array Sanitized options.
     */
    public function sanitize_settings( $input ) {
        $clean    = array();
        $defaults = Aiodify_Content_Protection::get_default_options();

        $boolean_keys = array(
            'enable_protection',
            'disable_right_click',
            'disable_text_selection',
            'disable_copy_cut_paste',
            'disable_drag_drop',
            'disable_image_drag',
            'disable_ctrl_a',
            'disable_ctrl_c',
            'disable_ctrl_x',
            'disable_ctrl_v',
            'disable_ctrl_s',
            'disable_ctrl_p',
            'disable_ctrl_u',
            'disable_ctrl_f',
            'disable_devtools_f12',
            'disable_print_screen',
            'exclude_admin',
            'exclude_logged_in',
            'enable_warning_toast',
            'toast_sound',
        );

        foreach ( $boolean_keys as $key ) {
            $clean[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
        }

        // Text & Select fields
        $clean['warning_message'] = ! empty( $input['warning_message'] ) ? sanitize_text_field( wp_unslash( $input['warning_message'] ) ) : $defaults['warning_message'];

        $valid_themes         = array( 'dark_glass', 'neon_indigo', 'clean_light', 'amber_alert' );
        $clean['toast_theme'] = ( isset( $input['toast_theme'] ) && in_array( $input['toast_theme'], $valid_themes, true ) ) ? sanitize_key( $input['toast_theme'] ) : 'dark_glass';

        $valid_positions         = array( 'top_center', 'top_right', 'bottom_center', 'bottom_right' );
        $clean['toast_position'] = ( isset( $input['toast_position'] ) && in_array( $input['toast_position'], $valid_positions, true ) ) ? sanitize_key( $input['toast_position'] ) : 'top_center';

        $clean['toast_duration'] = isset( $input['toast_duration'] ) ? absint( $input['toast_duration'] ) : 3000;
        if ( $clean['toast_duration'] < 1000 ) {
            $clean['toast_duration'] = 1000;
        }
        if ( $clean['toast_duration'] > 10000 ) {
            $clean['toast_duration'] = 10000;
        }

        return $clean;
    }

    /**
     * AJAX Save Settings Handler.
     */
    public function ajax_save_settings() {
        check_ajax_referer( 'aiodify_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized access.', 'aiodify-content-protection' ) ) );
        }

        $posted_data = isset( $_POST['settings'] ) ? (array) wp_unslash( $_POST['settings'] ) : array();
        $sanitized   = $this->sanitize_settings( $posted_data );

        update_option( self::OPTION_KEY, $sanitized );

        wp_send_json_success(
            array(
                'message'  => __( 'Settings updated successfully!', 'aiodify-content-protection' ),
                'settings' => $sanitized,
            )
        );
    }

    /**
     * AJAX Reset to Default Settings Handler.
     */
    public function ajax_reset_settings() {
        check_ajax_referer( 'aiodify_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized access.', 'aiodify-content-protection' ) ) );
        }

        $defaults = Aiodify_Content_Protection::get_default_options();
        update_option( self::OPTION_KEY, $defaults );

        wp_send_json_success(
            array(
                'message'  => __( 'Settings reset to defaults successfully!', 'aiodify-content-protection' ),
                'settings' => $defaults,
            )
        );
    }

    /**
     * Render the admin settings view.
     */
    public function render_admin_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $options = wp_parse_args( get_option( self::OPTION_KEY, array() ), Aiodify_Content_Protection::get_default_options() );
        ?>
        <div class="aiodify-wrap">
            <!-- Header Bar -->
            <header class="aiodify-header">
                <div class="aiodify-brand">
                    <div class="aiodify-logo-badge">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M12 2L3 6.5V11.5C3 16.5 6.8 21.2 12 22C17.2 21.2 21 16.5 21 11.5V6.5L12 2Z" fill="url(#aiodify-grad)" stroke="#818cf8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9 12L11 14L15 10" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <defs>
                                <linearGradient id="aiodify-grad" x1="3" y1="2" x2="21" y2="22" gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#4f46e5"/>
                                    <stop offset="1" stop-color="#7c3aed"/>
                                </linearGradient>
                            </defs>
                        </svg>
                    </div>
                    <div class="aiodify-title-block">
                        <h1>Aiodify Content Guard <span class="aiodify-ver">v<?php echo esc_html( AIODIFY_CP_VERSION ); ?></span></h1>
                        <p class="aiodify-subtitle"><?php esc_html_e( 'Enterprise Copy Protection & Anti-Theft Shield by', 'aiodify-content-protection' ); ?> <a href="<?php echo esc_url( 'https://aiodify.com/' ); ?>" target="_blank" rel="noopener noreferrer">AIodify</a></p>
                    </div>
                </div>

                <div class="aiodify-header-actions">
                    <button type="button" id="aiodify-btn-reset" class="aiodify-btn aiodify-btn-ghost">
                        <span class="dashicons dashicons-image-rotate"></span> <?php esc_html_e( 'Reset Defaults', 'aiodify-content-protection' ); ?>
                    </button>
                    <button type="button" id="aiodify-btn-save" class="aiodify-btn aiodify-btn-primary">
                        <span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save Changes', 'aiodify-content-protection' ); ?>
                    </button>
                </div>
            </header>

            <form id="aiodify-settings-form" method="post">
                <?php wp_nonce_field( 'aiodify_admin_nonce', 'aiodify_nonce' ); ?>

                <div class="aiodify-layout">
                    <!-- Navigation Tabs Sidebar -->
                    <aside class="aiodify-sidebar">
                        <nav class="aiodify-nav">
                            <button type="button" class="aiodify-nav-item active" data-tab="tab-general">
                                <span class="dashicons dashicons-shield"></span>
                                <span><?php esc_html_e( 'Content Protection', 'aiodify-content-protection' ); ?></span>
                            </button>
                            <button type="button" class="aiodify-nav-item" data-tab="tab-shortcuts">
                                <span class="dashicons dashicons-keyboard"></span>
                                <span><?php esc_html_e( 'Keyboard & DevTools', 'aiodify-content-protection' ); ?></span>
                            </button>
                            <button type="button" class="aiodify-nav-item" data-tab="tab-warnings">
                                <span class="dashicons dashicons-warning"></span>
                                <span><?php esc_html_e( 'Warning Toast & Alert', 'aiodify-content-protection' ); ?></span>
                            </button>
                            <button type="button" class="aiodify-nav-item" data-tab="tab-exclusions">
                                <span class="dashicons dashicons-admin-users"></span>
                                <span><?php esc_html_e( 'User Exclusions', 'aiodify-content-protection' ); ?></span>
                            </button>
                            <button type="button" class="aiodify-nav-item" data-tab="tab-about">
                                <span class="dashicons dashicons-info"></span>
                                <span><?php esc_html_e( 'About & Help', 'aiodify-content-protection' ); ?></span>
                            </button>
                        </nav>

                        <!-- Quick Status Card -->
                        <div class="aiodify-status-card">
                            <div class="aiodify-status-pill">
                                <span class="aiodify-indicator <?php echo ! empty( $options['enable_protection'] ) ? 'active' : 'inactive'; ?>"></span>
                                <span class="aiodify-status-text"><?php echo ! empty( $options['enable_protection'] ) ? esc_html__( 'Protection Active', 'aiodify-content-protection' ) : esc_html__( 'Protection Paused', 'aiodify-content-protection' ); ?></span>
                            </div>
                            <p class="aiodify-status-desc"><?php esc_html_e( 'Real-time shield monitoring visitor interactions.', 'aiodify-content-protection' ); ?></p>
                            <div class="aiodify-brand-signature">
                                <span><?php esc_html_e( 'Powered by', 'aiodify-content-protection' ); ?></span> <strong>AIodify</strong>
                            </div>
                        </div>
                    </aside>

                    <!-- Main Panels Container -->
                    <main class="aiodify-main">

                        <!-- TAB 1: General Protection -->
                        <div id="tab-general" class="aiodify-tab-content active">
                            <div class="aiodify-card">
                                <div class="aiodify-card-header">
                                    <div class="aiodify-card-title">
                                        <h2><?php esc_html_e( 'Master & Core Protection', 'aiodify-content-protection' ); ?></h2>
                                        <p><?php esc_html_e( 'Control the essential protection shields on your WordPress website.', 'aiodify-content-protection' ); ?></p>
                                    </div>
                                    <div class="aiodify-master-switch">
                                        <label class="aiodify-switch">
                                            <input type="checkbox" name="enable_protection" id="enable_protection" value="1" <?php checked( 1, $options['enable_protection'] ); ?>>
                                            <span class="aiodify-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="aiodify-card-body">
                                    <!-- Setting Row -->
                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="disable_right_click"><?php esc_html_e( 'Disable Right-Click (Context Menu)', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Prevents visitors from opening the browser right-click menu to copy, inspect, or save media.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="disable_right_click" id="disable_right_click" value="1" <?php checked( 1, $options['disable_right_click'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Setting Row -->
                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="disable_text_selection"><?php esc_html_e( 'Disable Text Selection (Highlighting)', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Locks mouse dragging, double-clicking, and CSS selection across all paragraphs and content.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="disable_text_selection" id="disable_text_selection" value="1" <?php checked( 1, $options['disable_text_selection'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Setting Row -->
                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="disable_copy_cut_paste"><?php esc_html_e( 'Disable Copy / Cut / Paste Actions', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Intercepts and strips OS clipboard copy, cut, and paste events.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="disable_copy_cut_paste" id="disable_copy_cut_paste" value="1" <?php checked( 1, $options['disable_copy_cut_paste'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Setting Row -->
                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="disable_drag_drop"><?php esc_html_e( 'Disable Drag & Drop', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Blocks dragging any text, links, or media onto the desktop or external software.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="disable_drag_drop" id="disable_drag_drop" value="1" <?php checked( 1, $options['disable_drag_drop'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Setting Row -->
                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="disable_image_drag"><?php esc_html_e( 'Image Shield & Drag Protection', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Stops image saving, opening image in new tabs via drag, and protects graphic assets.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="disable_image_drag" id="disable_image_drag" value="1" <?php checked( 1, $options['disable_image_drag'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Setting Row -->
                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="disable_print_screen"><?php esc_html_e( 'Print & PrintScreen Protection', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Hides page content when printing (Ctrl+P / Cmd+P) or displaying blank print output.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="disable_print_screen" id="disable_print_screen" value="1" <?php checked( 1, $options['disable_print_screen'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <!-- TAB 2: Keyboard & DevTools -->
                        <div id="tab-shortcuts" class="aiodify-tab-content">
                            <div class="aiodify-card">
                                <div class="aiodify-card-header">
                                    <div class="aiodify-card-title">
                                        <h2><?php esc_html_e( 'Keyboard Shortcuts & DevTools Shield', 'aiodify-content-protection' ); ?></h2>
                                        <p><?php esc_html_e( 'Strictly prevent hotkeys and developer inspection tools on Windows, macOS & Linux.', 'aiodify-content-protection' ); ?></p>
                                    </div>
                                    <button type="button" class="aiodify-btn-link" id="aiodify-toggle-all-shortcuts">
                                        <?php esc_html_e( 'Toggle All', 'aiodify-content-protection' ); ?>
                                    </button>
                                </div>

                                <div class="aiodify-card-body">
                                    <div class="aiodify-grid-2">

                                        <!-- Shortcut Item -->
                                        <div class="aiodify-shortcut-item">
                                            <div class="aiodify-shortcut-meta">
                                                <div class="aiodify-badge-keys"><kbd>Ctrl</kbd>+<kbd>A</kbd> / <kbd>⌘</kbd>+<kbd>A</kbd></div>
                                                <label for="disable_ctrl_a"><?php esc_html_e( 'Select All Text', 'aiodify-content-protection' ); ?></label>
                                            </div>
                                            <label class="aiodify-switch">
                                                <input type="checkbox" class="shortcut-checkbox" name="disable_ctrl_a" id="disable_ctrl_a" value="1" <?php checked( 1, $options['disable_ctrl_a'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>

                                        <!-- Shortcut Item -->
                                        <div class="aiodify-shortcut-item">
                                            <div class="aiodify-shortcut-meta">
                                                <div class="aiodify-badge-keys"><kbd>Ctrl</kbd>+<kbd>C</kbd> / <kbd>⌘</kbd>+<kbd>C</kbd></div>
                                                <label for="disable_ctrl_c"><?php esc_html_e( 'Copy Clipboard', 'aiodify-content-protection' ); ?></label>
                                            </div>
                                            <label class="aiodify-switch">
                                                <input type="checkbox" class="shortcut-checkbox" name="disable_ctrl_c" id="disable_ctrl_c" value="1" <?php checked( 1, $options['disable_ctrl_c'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>

                                        <!-- Shortcut Item -->
                                        <div class="aiodify-shortcut-item">
                                            <div class="aiodify-shortcut-meta">
                                                <div class="aiodify-badge-keys"><kbd>Ctrl</kbd>+<kbd>X</kbd> / <kbd>⌘</kbd>+<kbd>X</kbd></div>
                                                <label for="disable_ctrl_x"><?php esc_html_e( 'Cut Content', 'aiodify-content-protection' ); ?></label>
                                            </div>
                                            <label class="aiodify-switch">
                                                <input type="checkbox" class="shortcut-checkbox" name="disable_ctrl_x" id="disable_ctrl_x" value="1" <?php checked( 1, $options['disable_ctrl_x'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>

                                        <!-- Shortcut Item -->
                                        <div class="aiodify-shortcut-item">
                                            <div class="aiodify-shortcut-meta">
                                                <div class="aiodify-badge-keys"><kbd>Ctrl</kbd>+<kbd>V</kbd> / <kbd>⌘</kbd>+<kbd>V</kbd></div>
                                                <label for="disable_ctrl_v"><?php esc_html_e( 'Paste Action', 'aiodify-content-protection' ); ?></label>
                                            </div>
                                            <label class="aiodify-switch">
                                                <input type="checkbox" class="shortcut-checkbox" name="disable_ctrl_v" id="disable_ctrl_v" value="1" <?php checked( 1, $options['disable_ctrl_v'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>

                                        <!-- Shortcut Item -->
                                        <div class="aiodify-shortcut-item">
                                            <div class="aiodify-shortcut-meta">
                                                <div class="aiodify-badge-keys"><kbd>Ctrl</kbd>+<kbd>S</kbd> / <kbd>⌘</kbd>+<kbd>S</kbd></div>
                                                <label for="disable_ctrl_s"><?php esc_html_e( 'Save Page HTML', 'aiodify-content-protection' ); ?></label>
                                            </div>
                                            <label class="aiodify-switch">
                                                <input type="checkbox" class="shortcut-checkbox" name="disable_ctrl_s" id="disable_ctrl_s" value="1" <?php checked( 1, $options['disable_ctrl_s'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>

                                        <!-- Shortcut Item -->
                                        <div class="aiodify-shortcut-item">
                                            <div class="aiodify-shortcut-meta">
                                                <div class="aiodify-badge-keys"><kbd>Ctrl</kbd>+<kbd>P</kbd> / <kbd>⌘</kbd>+<kbd>P</kbd></div>
                                                <label for="disable_ctrl_p"><?php esc_html_e( 'Print Document', 'aiodify-content-protection' ); ?></label>
                                            </div>
                                            <label class="aiodify-switch">
                                                <input type="checkbox" class="shortcut-checkbox" name="disable_ctrl_p" id="disable_ctrl_p" value="1" <?php checked( 1, $options['disable_ctrl_p'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>

                                        <!-- Shortcut Item -->
                                        <div class="aiodify-shortcut-item">
                                            <div class="aiodify-shortcut-meta">
                                                <div class="aiodify-badge-keys"><kbd>Ctrl</kbd>+<kbd>U</kbd> / <kbd>⌘</kbd>+<kbd>U</kbd></div>
                                                <label for="disable_ctrl_u"><?php esc_html_e( 'View Page Source', 'aiodify-content-protection' ); ?></label>
                                            </div>
                                            <label class="aiodify-switch">
                                                <input type="checkbox" class="shortcut-checkbox" name="disable_ctrl_u" id="disable_ctrl_u" value="1" <?php checked( 1, $options['disable_ctrl_u'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>

                                        <!-- Shortcut Item -->
                                        <div class="aiodify-shortcut-item">
                                            <div class="aiodify-shortcut-meta">
                                                <div class="aiodify-badge-keys"><kbd>Ctrl</kbd>+<kbd>F</kbd> / <kbd>⌘</kbd>+<kbd>F</kbd></div>
                                                <label for="disable_ctrl_f"><?php esc_html_e( 'In-page Search Hotkey', 'aiodify-content-protection' ); ?></label>
                                            </div>
                                            <label class="aiodify-switch">
                                                <input type="checkbox" class="shortcut-checkbox" name="disable_ctrl_f" id="disable_ctrl_f" value="1" <?php checked( 1, $options['disable_ctrl_f'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>

                                    </div>

                                    <!-- DevTools Block -->
                                    <div class="aiodify-subheading">
                                        <h3><?php esc_html_e( 'Developer Tools & Inspector Shield', 'aiodify-content-protection' ); ?></h3>
                                    </div>

                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="disable_devtools_f12"><?php esc_html_e( 'Block F12 & DevTools Shortcuts', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Blocks F12, Ctrl+Shift+I (Inspect), Ctrl+Shift+J (Console), Ctrl+Shift+C (Elements), and Mac Cmd+Option+I/J/C.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="disable_devtools_f12" id="disable_devtools_f12" value="1" <?php checked( 1, $options['disable_devtools_f12'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <!-- TAB 3: Warning Toast & Alert -->
                        <div id="tab-warnings" class="aiodify-tab-content">
                            <div class="aiodify-card">
                                <div class="aiodify-card-header">
                                    <div class="aiodify-card-title">
                                        <h2><?php esc_html_e( 'Warning Message & Toast Notification', 'aiodify-content-protection' ); ?></h2>
                                        <p><?php esc_html_e( 'Display a sleek, customizable toast notification when unauthorized copy attempts are detected.', 'aiodify-content-protection' ); ?></p>
                                    </div>
                                    <div class="aiodify-master-switch">
                                        <label class="aiodify-switch">
                                            <input type="checkbox" name="enable_warning_toast" id="enable_warning_toast" value="1" <?php checked( 1, $options['enable_warning_toast'] ); ?>>
                                            <span class="aiodify-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="aiodify-card-body">
                                    
                                    <!-- Warning Message Field -->
                                    <div class="aiodify-form-group">
                                        <label for="warning_message" class="aiodify-label"><?php esc_html_e( 'Custom Warning Message Text', 'aiodify-content-protection' ); ?></label>
                                        <textarea name="warning_message" id="warning_message" rows="3" class="aiodify-textarea" placeholder="<?php esc_attr_e( 'Enter your custom warning message...', 'aiodify-content-protection' ); ?>"><?php echo esc_textarea( $options['warning_message'] ); ?></textarea>
                                        <small class="aiodify-help"><?php esc_html_e( 'This message will be shown in the notification toast whenever a user attempts to copy or right click.', 'aiodify-content-protection' ); ?></small>
                                    </div>

                                    <div class="aiodify-grid-2">
                                        <!-- Theme Choice -->
                                        <div class="aiodify-form-group">
                                            <label for="toast_theme" class="aiodify-label"><?php esc_html_e( 'Toast Visual Style / Theme', 'aiodify-content-protection' ); ?></label>
                                            <select name="toast_theme" id="toast_theme" class="aiodify-select">
                                                <option value="dark_glass" <?php selected( 'dark_glass', $options['toast_theme'] ); ?>><?php esc_html_e( '✨ Dark Glassmorphism (Modern)', 'aiodify-content-protection' ); ?></option>
                                                <option value="neon_indigo" <?php selected( 'neon_indigo', $options['toast_theme'] ); ?>><?php esc_html_e( '🟣 Neon Indigo (Aiodify Glow)', 'aiodify-content-protection' ); ?></option>
                                                <option value="clean_light" <?php selected( 'clean_light', $options['toast_theme'] ); ?>><?php esc_html_e( '⚪ Clean Minimal Light', 'aiodify-content-protection' ); ?></option>
                                                <option value="amber_alert" <?php selected( 'amber_alert', $options['toast_theme'] ); ?>><?php esc_html_e( '⚠️ Amber Warning Glow', 'aiodify-content-protection' ); ?></option>
                                            </select>
                                        </div>

                                        <!-- Position Choice -->
                                        <div class="aiodify-form-group">
                                            <label for="toast_position" class="aiodify-label"><?php esc_html_e( 'Toast Position', 'aiodify-content-protection' ); ?></label>
                                            <select name="toast_position" id="toast_position" class="aiodify-select">
                                                <option value="top_center" <?php selected( 'top_center', $options['toast_position'] ); ?>><?php esc_html_e( 'Top Center', 'aiodify-content-protection' ); ?></option>
                                                <option value="top_right" <?php selected( 'top_right', $options['toast_position'] ); ?>><?php esc_html_e( 'Top Right', 'aiodify-content-protection' ); ?></option>
                                                <option value="bottom_center" <?php selected( 'bottom_center', $options['toast_position'] ); ?>><?php esc_html_e( 'Bottom Center', 'aiodify-content-protection' ); ?></option>
                                                <option value="bottom_right" <?php selected( 'bottom_right', $options['toast_position'] ); ?>><?php esc_html_e( 'Bottom Right', 'aiodify-content-protection' ); ?></option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="aiodify-grid-2">
                                        <!-- Duration -->
                                        <div class="aiodify-form-group">
                                            <label for="toast_duration" class="aiodify-label"><?php esc_html_e( 'Toast Display Duration (ms)', 'aiodify-content-protection' ); ?></label>
                                            <input type="number" name="toast_duration" id="toast_duration" class="aiodify-input" min="1000" max="10000" step="500" value="<?php echo esc_attr( $options['toast_duration'] ); ?>">
                                            <small class="aiodify-help"><?php esc_html_e( 'Duration in milliseconds (e.g., 3000 = 3 seconds).', 'aiodify-content-protection' ); ?></small>
                                        </div>

                                        <!-- Audio Feedback -->
                                        <div class="aiodify-setting-row aiodify-no-border aiodify-audio-setting-row">
                                            <div class="aiodify-setting-info">
                                                <label for="toast_sound"><?php esc_html_e( 'Subtle Audio Click/Beep', 'aiodify-content-protection' ); ?></label>
                                                <p><?php esc_html_e( 'Synthesizes a short subtle warning tone via Web Audio API.', 'aiodify-content-protection' ); ?></p>
                                            </div>
                                            <div class="aiodify-setting-control">
                                                <label class="aiodify-switch">
                                                    <input type="checkbox" name="toast_sound" id="toast_sound" value="1" <?php checked( 1, $options['toast_sound'] ); ?>>
                                                    <span class="aiodify-slider"></span>
                                                </label>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Interactive Live Preview Box -->
                                    <div class="aiodify-preview-box">
                                        <div class="aiodify-preview-header">
                                            <span class="dashicons dashicons-visibility"></span>
                                            <strong><?php esc_html_e( 'Live Toast Preview & Test', 'aiodify-content-protection' ); ?></strong>
                                        </div>
                                        <p><?php esc_html_e( 'Click the button below to trigger and see exactly how your warning toast will appear on your live site.', 'aiodify-content-protection' ); ?></p>
                                        <button type="button" id="aiodify-btn-preview-toast" class="aiodify-btn aiodify-btn-accent">
                                            <span class="dashicons dashicons-bell"></span> <?php esc_html_e( 'Preview Toast Notification Now', 'aiodify-content-protection' ); ?>
                                        </button>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <!-- TAB 4: User Exclusions -->
                        <div id="tab-exclusions" class="aiodify-tab-content">
                            <div class="aiodify-card">
                                <div class="aiodify-card-header">
                                    <div class="aiodify-card-title">
                                        <h2><?php esc_html_e( 'Role-Based Exclusions', 'aiodify-content-protection' ); ?></h2>
                                        <p><?php esc_html_e( 'Allow trusted staff and administrators to edit, inspect, and copy content seamlessly.', 'aiodify-content-protection' ); ?></p>
                                    </div>
                                </div>

                                <div class="aiodify-card-body">
                                    <!-- Setting Row -->
                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="exclude_admin"><?php esc_html_e( 'Bypass Protection for Administrators', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Users with administrator capability can copy text, right-click, and use developer tools without restrictions.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="exclude_admin" id="exclude_admin" value="1" <?php checked( 1, $options['exclude_admin'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Setting Row -->
                                    <div class="aiodify-setting-row">
                                        <div class="aiodify-setting-info">
                                            <label for="exclude_logged_in"><?php esc_html_e( 'Bypass for All Logged-in Users', 'aiodify-content-protection' ); ?></label>
                                            <p><?php esc_html_e( 'Disables protection for all logged-in members, subscribers, and contributors.', 'aiodify-content-protection' ); ?></p>
                                        </div>
                                        <div class="aiodify-setting-control">
                                            <label class="aiodify-switch">
                                                <input type="checkbox" name="exclude_logged_in" id="exclude_logged_in" value="1" <?php checked( 1, $options['exclude_logged_in'] ); ?>>
                                                <span class="aiodify-slider"></span>
                                            </label>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <!-- TAB 5: About & Help -->
                        <div id="tab-about" class="aiodify-tab-content">
                            <div class="aiodify-card">
                                <div class="aiodify-card-header">
                                    <div class="aiodify-card-title">
                                        <h2><?php esc_html_e( 'About Aiodify Content Guard', 'aiodify-content-protection' ); ?></h2>
                                        <p><?php esc_html_e( 'Official security and copyright shield developed by AIodify.', 'aiodify-content-protection' ); ?></p>
                                    </div>
                                </div>

                                <div class="aiodify-card-body aiodify-about-body">
                                    <div class="aiodify-about-grid">
                                        <div class="aiodify-about-info">
                                            <h3><?php esc_html_e( 'Protect Your Intellectual Property', 'aiodify-content-protection' ); ?></h3>
                                            <p><?php esc_html_e( 'Aiodify Content Guard is engineered to prevent casual content scrapers, unauthorized text copying, image theft, and developer source code snooping on WordPress websites.', 'aiodify-content-protection' ); ?></p>
                                            
                                            <ul class="aiodify-feature-list">
                                                <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Multi-layer keyboard shortcut interceptor', 'aiodify-content-protection' ); ?></li>
                                                <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'CSS + JS text selection blocker', 'aiodify-content-protection' ); ?></li>
                                                <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Drag & drop media shielding', 'aiodify-content-protection' ); ?></li>
                                                <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Print preview blanking screen', 'aiodify-content-protection' ); ?></li>
                                                <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'High performance, zero bloat, <15KB footprint', 'aiodify-content-protection' ); ?></li>
                                            </ul>

                                            <div class="aiodify-about-actions">
                                                <a href="<?php echo esc_url( 'https://aiodify.com/plugins/' ); ?>" target="_blank" rel="noopener noreferrer" class="aiodify-btn aiodify-btn-primary">
                                                    <span class="dashicons dashicons-admin-site-alt3"></span> <?php esc_html_e( 'Visit AIodify Plugins', 'aiodify-content-protection' ); ?>
                                                </a>
                                            </div>
                                        </div>

                                        <div class="aiodify-about-meta-card">
                                            <div class="aiodify-meta-row">
                                                <strong><?php esc_html_e( 'Author:', 'aiodify-content-protection' ); ?></strong>
                                                <span>AIodify</span>
                                            </div>
                                            <div class="aiodify-meta-row">
                                                <strong><?php esc_html_e( 'Website:', 'aiodify-content-protection' ); ?></strong>
                                                <span><a href="<?php echo esc_url( 'https://aiodify.com/' ); ?>" target="_blank" rel="noopener noreferrer">aiodify.com</a></span>
                                            </div>
                                            <div class="aiodify-meta-row">
                                                <strong><?php esc_html_e( 'Plugin Page:', 'aiodify-content-protection' ); ?></strong>
                                                <span><a href="<?php echo esc_url( 'https://aiodify.com/plugins/' ); ?>" target="_blank" rel="noopener noreferrer">aiodify.com/plugins</a></span>
                                            </div>
                                            <div class="aiodify-meta-row">
                                                <strong><?php esc_html_e( 'Version:', 'aiodify-content-protection' ); ?></strong>
                                                <span><?php echo esc_html( AIODIFY_CP_VERSION ); ?> (Production Ready)</span>
                                            </div>
                                            <div class="aiodify-meta-row">
                                                <strong><?php esc_html_e( 'License:', 'aiodify-content-protection' ); ?></strong>
                                                <span>GPLv2 or later</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </main>
                </div>
            </form>
        </div>
        <?php
    }
}
