<?php

namespace PISOL\AAOT\ADMIN;

class Menu {

    public $plugin_name;
    public $menu;
    public $version;

    protected static $instance = null;

    public static function get_instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    function __construct() {
        $this->plugin_name = 'auto-assign-order-tags-for-woocommerce';
        $this->version = PISOL_AAOT_VERSION;

        add_filter('woocommerce_settings_tabs_array', [$this, 'add_custom_woocommerce_tab'], 50);
        add_action('woocommerce_sections_pisol_aaot_order_tag', [$this, 'output_section_tabs']);
        add_action('woocommerce_settings_pisol_aaot_order_tag', [$this, 'render_custom_tab_settings']);
        add_action('woocommerce_update_options_pisol_aaot_order_tag', [$this, 'save_custom_tab_settings']);

        add_action('woocommerce_admin_field_checkbox_10', [$this, 'render_checkbox_10']);
        add_filter('woocommerce_admin_settings_sanitize_option', [$this, 'save_checkbox_10'], 10, 3);
    }

    function add_custom_woocommerce_tab($tabs) {
        $tabs['pisol_aaot_order_tag'] = __('Order tag', 'auto-assign-order-tags-for-woocommerce');
        return $tabs;
    }

    function render_custom_tab_settings() {
        woocommerce_admin_fields($this->get_settings_for_section());
    }

    function save_custom_tab_settings() {
        woocommerce_update_options($this->get_settings_for_section());
    }

    function output_section_tabs() {
        global $current_section;
        $sections = [
            ''               => __('Basic settings', 'auto-assign-order-tags-for-woocommerce'),
            'product_tag'  => __('Product tag', 'auto-assign-order-tags-for-woocommerce'),
        ];

        echo '<ul class="subsubsub">';
        foreach ($sections as $id => $label) {
            printf(
                '<li><a href="%s" class="%s">%s</a>%s</li>',
                esc_url(admin_url("admin.php?page=wc-settings&tab=pisol_aaot_order_tag&section=$id")),
                $current_section === $id ? 'current' : '',
                esc_html($label),
                end($sections) === $label ? '' : ' | '
            );
        }
        echo '</ul><br class="clear" />';
    }

    function get_settings_for_section() {

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce settings pages already nonce-protected.
        $current_section = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : '';

        if ($current_section == 'product_tag') return $this->product_tag();

        return $this->telegram_setting();
    }

    function render_checkbox_10($field) {
        $option_value = get_option($field['id'], isset($field['default']) ? $field['default'] : '0');
        $checked = $option_value === '1' ? 'checked' : '';

        echo '<tr valign="top">';
        echo '<th scope="row" class="titledesc">';
        if (!empty($field['title'])) {
            echo '<label for="' . esc_attr($field['id']) . '">' . esc_html($field['title']) . '</label>';
        }
        echo '</th><td class="forminp forminp-checkbox">';
        echo '<label>';
        echo '<input name="' . esc_attr($field['id']) . '" id="' . esc_attr($field['id']) . '" type="checkbox" value="1" ' . esc_attr($checked) . ' />';
        echo isset($field['desc']) ? ' ' . wp_kses_post($field['desc']) : '';
        echo '</label>';
        echo '</td></tr>';
    }

    function save_checkbox_10($value, $option, $raw_value) {
        if ($option['type'] === 'checkbox_10') {
            return empty( $raw_value ) ? '0' : '1';
        }

        return $value;
    }

    function telegram_setting() {
        return array(
            array(
                'title' => __('Telegram Settings', 'auto-assign-order-tags-for-woocommerce'),
                'type'  => 'title',
                'id'    => 'pisol_aaot_telegram_settings',
                'desc'  => __('Configure telegram bot so tag alert can be send using that bot', 'auto-assign-order-tags-for-woocommerce'),

            ),

            array(
                'name'     => __('Telegram bot token', 'auto-assign-order-tags-for-woocommerce'),
                'id'       => 'pisol_aaot_telegram_bot_token',
                'type'     => 'text',
                'desc'     => __("Telegram bot token", 'auto-assign-order-tags-for-woocommerce'),
                'default'  => '',
                'desc_tip' => false,
            ),

            array(
                'name'     => __('Telegram Channel or Group IDs', 'auto-assign-order-tags-for-woocommerce'),
                'id'       => 'pisol_aaot_telegram_channel_id',
                'type'     => 'text',
                'desc'     => __("Add the channel ID where the bot can send messages. Make sure the bot is added as a user to the group, or as an admin if it is a channel.", 'auto-assign-order-tags-for-woocommerce'),
                'default'  => '',
                'desc_tip' => false,
            ),

            array(
                'type' => 'sectionend',
                'id'   => 'pisol_aaot_telegram_settings',
            ),


            array(
                'type'  => 'title',
                'title' => __('Uninstall Cleanup Settings', 'auto-assign-order-tags-for-woocommerce'),
                'desc'  => __('Control what happens to plugin data when the plugin is deleted.', 'auto-assign-order-tags-for-woocommerce'),
                'id'    => 'pisol_aaot_uninstall_cleanup_title',
            ),


            array(
                'title'    => __('Delete data on uninstall?', 'auto-assign-order-tags-for-woocommerce'),
                'desc'     => __('Enable this to remove all plugin data when the plugin is deleted. Use only when permanently removing the plugin.', 'auto-assign-order-tags-for-woocommerce'),
                'id'       => 'pisol_aaot_delete_data_on_uninstall',
                'type'     => 'checkbox',
                'default'  => 'no',
            ),

            array(
                'type' => 'sectionend',
                'id'   => 'pisol_aaot_uninstall_cleanup_title',
            ),


        );
    }

    function product_tag() {
        return array(
            array(
                'type'  => 'title',
                'id'    => 'color_setting_title',
                'name'  => __('Product tag', 'auto-assign-order-tags-for-woocommerce'),
                'class' => 'bg-dark2 text-light',
                'desc_tip' => false,
                'desc' => '', // optional description
            ),
            array(
                'title'    => __('Product tag in email', 'auto-assign-order-tags-for-woocommerce'),
                'desc'     => __('Product tag will be shown below each product in the order email', 'auto-assign-order-tags-for-woocommerce'),
                'id'       => 'pisol_aaot_product_tag_in_email',
                'type'     => 'checkbox_10',
                'default'  => '0',
                'value'    => '1',
                'desc_tip' => false,
            ),
            array(
                'title'    => __('Product tag in success page', 'auto-assign-order-tags-for-woocommerce'),
                'desc'     => __('Product tag will be shown below each product in the order success page', 'auto-assign-order-tags-for-woocommerce'),
                'id'       => 'pisol_aaot_product_tag_in_success',
                'type'     => 'checkbox_10',
                'default'  => '0',
                'value'    => '1',
                'desc_tip' => false,
            ),
            array(
                'type' => 'sectionend',
                'id'   => 'color_setting_title',
            ),
        );
    }
}
