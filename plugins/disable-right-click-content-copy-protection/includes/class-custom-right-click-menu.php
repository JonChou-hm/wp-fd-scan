<?php
/**
 * Custom Right-Click Menu Class
 *
 * @package Disable_Right_Click_Content_Copy_Protection
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Custom Right-Click Menu Class
 */
class DRCCP_Custom_Menu {

    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_init', array($this, 'register_settings'));
        add_action('wp_enqueue_scripts', array($this, 'drccp_enqueue_frontend_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'drccp_enqueue_admin_scripts'));
        
        // AJAX handlers
        add_action('wp_ajax_drccp_save_custom_menu_items', array($this, 'drccp_save_custom_menu_items'));
        add_action('wp_ajax_drccp_delete_custom_menu_item', array($this, 'drccp_delete_custom_menu_item'));
    }

    /**
     * Register settings
     */
    public function register_settings() {
        register_setting(
            'drccp_custom_menu_group',
            'drccp_custom_menu_settings',
            array($this, 'drccp_sanitize_custom_menu_settings')
        );
    }

    /**
     * Sanitize custom menu settings
     */
    public function drccp_sanitize_custom_menu_settings($input) {
        $sanitized = array();

        // Handle checkbox - when checked, value will be "1", when unchecked, value will be "0" from hidden field
        $sanitized['enable_custom_menu'] = isset($input['enable_custom_menu']) && $input['enable_custom_menu'] === '1' ? '1' : '0';
        $sanitized['menu_bg_color'] = isset($input['menu_bg_color']) ? sanitize_hex_color($input['menu_bg_color']) : '#282828';
        $sanitized['menu_text_color'] = isset($input['menu_text_color']) ? sanitize_hex_color($input['menu_text_color']) : '#ababab';
        $sanitized['menu_hover_bg_color'] = isset($input['menu_hover_bg_color']) ? sanitize_hex_color($input['menu_hover_bg_color']) : '#3e3e3e';
        
        // Sanitize menu items
        if (isset($input['menu_items']) && is_array($input['menu_items'])) {
            $sanitized['menu_items'] = array();
            foreach ($input['menu_items'] as $item) {
                if (!empty($item['text'])) {
                    $sanitized_item = array();
                    $sanitized_item['text'] = sanitize_text_field($item['text']);
                    $sanitized_item['url'] = !empty($item['url']) ? esc_url_raw($item['url']) : '';
                    $sanitized_item['target'] = isset($item['target']) && $item['target'] === '_blank' ? '_blank' : '_self';
                    $sanitized['menu_items'][] = $sanitized_item;
                }
            }
        } else {
            $sanitized['menu_items'] = array();
        }

        return $sanitized;
    }

    /**
     * Get default settings
     */
    public function drccp_get_default_settings() {
        return array(
            'enable_custom_menu' => '0',
            'menu_bg_color' => '#282828',
            'menu_text_color' => '#ababab',
            'menu_hover_bg_color' => '#3e3e3e',
            'menu_items' => array(
                array(
                    'text' => 'Home',
                    'url' => home_url(),
                    'target' => '_self'
                ),
                array(
                    'text' => 'Contact Us',
                    'url' => home_url('/contact'),
                    'target' => '_self'
                )
            )
        );
    }

    /**
     * Display settings page
     */
    public function drccp_display_settings_page() {
        $settings = get_option('drccp_custom_menu_settings', $this->drccp_get_default_settings());
        
        // Handle form submission
        if ( isset( $_POST['submit_custom_menu'] ) && isset( $_POST['custom_menu_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['custom_menu_nonce'] ) ), 'drccp_save_custom_menu_settings' ) ) {
            // Unslash only — drccp_sanitize_custom_menu_settings handles field-specific sanitization.
            $input_data = array();
            if ( isset( $_POST['drccp_custom_menu_settings'] ) && is_array( $_POST['drccp_custom_menu_settings'] ) ) {
                $input_data = wp_unslash( $_POST['drccp_custom_menu_settings'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field-by-field in drccp_sanitize_custom_menu_settings()
            }

            $updated_settings = $this->drccp_sanitize_custom_menu_settings( $input_data );
            update_option('drccp_custom_menu_settings', $updated_settings);
            $settings = $updated_settings;
            ?>
            <div class="notice notice-success is-dismissible">
                <p><?php esc_html_e('Custom menu settings saved successfully!', 'disable-right-click-content-copy-protection'); ?></p>
            </div>
            <?php
        }
        ?>

        <form method="post" class="disable-right-click-content-copy-protection-form drccp-custom-menu-form">
            <?php wp_nonce_field('drccp_save_custom_menu_settings', 'custom_menu_nonce'); ?>

            <h2><?php esc_html_e('Custom Right-Click Menu Settings', 'disable-right-click-content-copy-protection'); ?></h2>

            <table class="form-table">
                <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e('Enable Custom Menu', 'disable-right-click-content-copy-protection'); ?></th>
                        <td>
                            <!-- Hidden field to ensure toggle state is always captured -->
                            <input type="hidden" name="drccp_custom_menu_settings[enable_custom_menu]" value="0">
                            <label class="disable-right-click-content-copy-protection-switch">
                                <input type="checkbox" name="drccp_custom_menu_settings[enable_custom_menu]" value="1" <?php checked(isset($settings['enable_custom_menu']) ? $settings['enable_custom_menu'] : '0', '1'); ?>>
                                <span class="disable-right-click-content-copy-protection-slider"></span>
                            </label>
                            <p class="description"><?php esc_html_e('Enable custom right-click menu instead of completely blocking right-click.', 'disable-right-click-content-copy-protection'); ?></p>
                        </td>
                    </tr>

                    <tr class="drccp-custom-menu-dependent">
                        <th scope="row"><?php esc_html_e('Menu Background Color', 'disable-right-click-content-copy-protection'); ?></th>
                        <td>
                            <input type="color" name="drccp_custom_menu_settings[menu_bg_color]" value="<?php echo esc_attr(isset($settings['menu_bg_color']) ? $settings['menu_bg_color'] : '#282828'); ?>" class="drccp-color-picker custom-menu-bg-color">
                            <p class="description"><?php esc_html_e('Choose the background color for the custom menu.', 'disable-right-click-content-copy-protection'); ?></p>
                        </td>
                    </tr>

                    <tr class="drccp-custom-menu-dependent">
                        <th scope="row"><?php esc_html_e('Menu Text Color', 'disable-right-click-content-copy-protection'); ?></th>
                        <td>
                            <input type="color" name="drccp_custom_menu_settings[menu_text_color]" value="<?php echo esc_attr(isset($settings['menu_text_color']) ? $settings['menu_text_color'] : '#ababab'); ?>" class="drccp-color-picker custom-menu-text-color">
                            <p class="description"><?php esc_html_e('Choose the text color for the custom menu.', 'disable-right-click-content-copy-protection'); ?></p>
                        </td>
                    </tr>

                    <tr class="drccp-custom-menu-dependent">
                        <th scope="row"><?php esc_html_e('Menu Hover Color', 'disable-right-click-content-copy-protection'); ?></th>
                        <td>
                            <input type="color" name="drccp_custom_menu_settings[menu_hover_bg_color]" value="<?php echo esc_attr(isset($settings['menu_hover_bg_color']) ? $settings['menu_hover_bg_color'] : '#3e3e3e'); ?>" class="drccp-color-picker custom-menu-hover-color">
                            <p class="description"><?php esc_html_e('Choose the hover background color for menu items.', 'disable-right-click-content-copy-protection'); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h3 class="drccp-custom-menu-dependent"><?php esc_html_e('Menu Items', 'disable-right-click-content-copy-protection'); ?></h3>
            <p class="description drccp-custom-menu-dependent"><?php esc_html_e('Add custom menu items that will appear in the right-click menu.', 'disable-right-click-content-copy-protection'); ?></p>

            <div id="drccp-menu-items" class="drccp-custom-menu-dependent">
                <?php if (!empty($settings['menu_items'])) : ?>
                    <?php foreach ($settings['menu_items'] as $index => $item) : ?>
                        <div class="drccp-menu-item" data-index="<?php echo esc_attr($index); ?>">
                            <div class="menu-item-controls">
                                <label><?php esc_html_e('Text:', 'disable-right-click-content-copy-protection'); ?></label>
                                <input type="text" name="drccp_custom_menu_settings[menu_items][<?php echo esc_attr($index); ?>][text]" value="<?php echo esc_attr(isset($item['text']) ? $item['text'] : ''); ?>" placeholder="Menu item text" required>

                                <label><?php esc_html_e('URL:', 'disable-right-click-content-copy-protection'); ?></label>
                                <input type="url" name="drccp_custom_menu_settings[menu_items][<?php echo esc_attr($index); ?>][url]" value="<?php echo esc_attr(isset($item['url']) ? $item['url'] : ''); ?>" placeholder="https://example.com">

                                <label><?php esc_html_e('Target:', 'disable-right-click-content-copy-protection'); ?></label>
                                <select name="drccp_custom_menu_settings[menu_items][<?php echo esc_attr($index); ?>][target]">
                                    <option value="_self" <?php selected(isset($item['target']) ? $item['target'] : '_self', '_self'); ?>><?php esc_html_e('Same Window', 'disable-right-click-content-copy-protection'); ?></option>
                                    <option value="_blank" <?php selected(isset($item['target']) ? $item['target'] : '_self', '_blank'); ?>><?php esc_html_e('New Window', 'disable-right-click-content-copy-protection'); ?></option>
                                </select>

                                <button type="button" class="button button-secondary remove-menu-item"><?php esc_html_e('Remove', 'disable-right-click-content-copy-protection'); ?></button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <button type="button" id="add-menu-item" class="button button-secondary drccp-custom-menu-dependent"><?php esc_html_e('Add Menu Item', 'disable-right-click-content-copy-protection'); ?></button>

            <?php submit_button(esc_html__('Save Custom Menu Settings', 'disable-right-click-content-copy-protection'), 'primary', 'submit_custom_menu'); ?>
        </form>

        <div class="disable-right-click-content-copy-protection-info-box">
            <h3><?php esc_html_e('Menu Preview', 'disable-right-click-content-copy-protection'); ?></h3>
            <div id="custom-menu-preview" class="drccp-custom-menu-preview-container"
                 style="background-color: <?php echo esc_attr(isset($settings['menu_bg_color']) ? $settings['menu_bg_color'] : '#282828'); ?>; color: <?php echo esc_attr(isset($settings['menu_text_color']) ? $settings['menu_text_color'] : '#ababab'); ?>;">
                <?php if (!empty($settings['menu_items'])) : ?>
                    <?php foreach ($settings['menu_items'] as $index => $item) : ?>
                        <?php if (!empty($item['text'])) : ?>
                            <div class="custom-menu-item-preview"
                                 style="padding: 10px 15px; cursor: pointer; border-bottom: <?php echo esc_attr( $index < count( $settings['menu_items'] ) - 1 ? '1px solid rgba(255, 255, 255, 0.1)' : 'none' ); ?>;"
                                 onmouseover="this.style.backgroundColor='<?php echo esc_attr( isset( $settings['menu_hover_bg_color'] ) ? $settings['menu_hover_bg_color'] : '#3e3e3e' ); ?>'"
                                 onmouseout="this.style.backgroundColor='transparent'">
                                <?php echo esc_html( $item['text'] ); ?><?php echo isset( $item['target'] ) && '_blank' === $item['target'] ? ' ↗' : ''; ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php else : ?>
                    <div style="padding: 12px 15px; text-align: center; color: #999;">
                        <?php esc_html_e('No menu items added', 'disable-right-click-content-copy-protection'); ?>
                    </div>
                <?php endif; ?>
            </div>

            <h3 style="margin-top: 20px;"><?php esc_html_e('About Custom Menu', 'disable-right-click-content-copy-protection'); ?></h3>
            <ul>
                <li><?php esc_html_e('✓ Replaces the browser right-click menu', 'disable-right-click-content-copy-protection'); ?></li>
                <li><?php esc_html_e('✓ Fully customisable colours and items', 'disable-right-click-content-copy-protection'); ?></li>
                <li><?php esc_html_e('✓ Open links in the same or a new window', 'disable-right-click-content-copy-protection'); ?></li>
                <li><?php esc_html_e('✓ Respects role and IP exemptions', 'disable-right-click-content-copy-protection'); ?></li>
                <li><?php esc_html_e('✓ Preview updates live as you make changes', 'disable-right-click-content-copy-protection'); ?></li>
            </ul>
        </div>
        <?php
    }

    /**
     * Enqueue admin scripts
     */
    public function drccp_enqueue_admin_scripts($hook) {
        if ($hook !== 'settings_page_drccp-settings') {
            return;
        }

        wp_enqueue_script(
            'drccp-custom-menu-admin',
            DRCCP_PLUGIN_URL . 'assets/js/custom-menu-admin.js',
            array('jquery'),
            DRCCP_VERSION,
            true
        );

        wp_localize_script('drccp-custom-menu-admin', 'drccpCustomMenuAdmin', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('drccp_custom_menu_admin_nonce')
        ));
    }

    /**
     * Enqueue frontend scripts
     */
    public function drccp_enqueue_frontend_scripts() {
        $main_options = get_option('drccp_settings');
        $custom_menu_options = get_option('drccp_custom_menu_settings', $this->drccp_get_default_settings());

        // Check if main plugin is enabled
        if (!isset($main_options['plugin_enabled']) || $main_options['plugin_enabled'] !== '1') {
            return;
        }

        // Check if custom menu is enabled
        if (!isset($custom_menu_options['enable_custom_menu']) || $custom_menu_options['enable_custom_menu'] !== '1') {
            return;
        }

        // Check if current post type should be protected
        if (!$this->drccp_should_protect_current_page($main_options)) {
            return;
        }

        wp_enqueue_script(
            'drccp-custom-menu',
            DRCCP_PLUGIN_URL . 'assets/js/custom-menu-frontend.js',
            array('jquery'),
            DRCCP_VERSION,
            true
        );

        wp_localize_script('drccp-custom-menu', 'drccpCustomMenuSettings', array(
            'menuBgColor' => $custom_menu_options['menu_bg_color'],
            'menuTextColor' => $custom_menu_options['menu_text_color'],
            'menuHoverBgColor' => $custom_menu_options['menu_hover_bg_color'],
            'menuItems' => $custom_menu_options['menu_items']
        ));

        wp_enqueue_style(
            'drccp-custom-menu',
            DRCCP_PLUGIN_URL . 'assets/css/custom-menu-frontend.css',
            array(),
            DRCCP_VERSION
        );
    }

    /**
     * Check if current page should be protected
     */
    private function drccp_should_protect_current_page( $options ) {
        $post_id = get_the_ID();

        // Respect the per-post meta-box override before checking global settings.
        if ( $post_id && class_exists( 'DRCCP_Meta_Box' ) ) {
            $override = get_post_meta( $post_id, DRCCP_Meta_Box::META_KEY, true );
            if ( 'enabled' === $override ) {
                return true;
            }
            if ( 'disabled' === $override ) {
                return false;
            }
        }

        if ( ! isset( $options['content_types'] ) || empty( $options['content_types'] ) ) {
            return false;
        }

        // Whole site protection — apply everywhere
        if ( in_array( 'whole_site', $options['content_types'], true ) ) {
            return true;
        }

        $current_post_type = get_post_type();

        if ( ! $current_post_type ) {
            return false;
        }

        return in_array( $current_post_type, $options['content_types'], true );
    }

    /**
     * AJAX handler to save custom menu items
     */
    public function drccp_save_custom_menu_items() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'drccp_custom_menu_admin_nonce' ) ) {
            wp_send_json_error( 'Security check failed.' );
            wp_die();
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Insufficient permissions.' );
            wp_die();
        }

        // Unslash only — sanitization is done field-by-field below.
        $raw_items = isset( $_POST['menu_items'] ) && is_array( $_POST['menu_items'] )
            ? wp_unslash( $_POST['menu_items'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-field in the loop below
            : array();

        $sanitized_items = array();

        foreach ( $raw_items as $item ) {
            if ( ! empty( $item['text'] ) ) {
                $sanitized_items[] = array(
                    'text'   => sanitize_text_field( $item['text'] ),
                    'url'    => ! empty( $item['url'] ) ? esc_url_raw( $item['url'] ) : '',
                    'target' => ( isset( $item['target'] ) && '_blank' === $item['target'] ) ? '_blank' : '_self',
                );
            }
        }

        $settings = get_option('drccp_custom_menu_settings', $this->drccp_get_default_settings());
        $settings['menu_items'] = $sanitized_items;
        update_option('drccp_custom_menu_settings', $settings);

        wp_send_json_success(array('message' => 'Menu items saved successfully'));
    }

    /**
     * AJAX handler to delete custom menu item
     */
    public function drccp_delete_custom_menu_item() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'drccp_custom_menu_admin_nonce' ) ) {
            wp_send_json_error( 'Security check failed.' );
            wp_die();
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Insufficient permissions.' );
            wp_die();
        }

        $item_index = 0;
        if (isset($_POST['item_index'])) {
            $item_index = intval(wp_unslash($_POST['item_index']));
        }
        
        $settings = get_option('drccp_custom_menu_settings', $this->drccp_get_default_settings());
        
        if (isset($settings['menu_items'][$item_index])) {
            unset($settings['menu_items'][$item_index]);
            $settings['menu_items'] = array_values($settings['menu_items']); // Re-index array
            update_option('drccp_custom_menu_settings', $settings);
        }

        wp_send_json_success(array('message' => 'Menu item deleted successfully'));
    }
}