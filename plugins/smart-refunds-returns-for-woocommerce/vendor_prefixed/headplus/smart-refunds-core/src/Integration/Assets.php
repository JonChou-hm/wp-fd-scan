<?php

namespace SrwVendor\Core\Integration;

use SrwVendor\PluginBuilder\Plugin\Hookable;
use SrwVendor\Core\Settings\Tabs\FormBuilderTab;
class Assets implements Hookable
{
    const SCRIPT_VERSION = 1;
    const SETTINGS_PAGE_ID = 'woocommerce_page_wc-settings';
    const SETTINGS_TAB_ID = 'smart_refunds';
    /**
     * @var string
     */
    private $scripts_version;
    /**
     * @var string
     */
    private $plugin_url;
    public function __construct(string $plugin_url)
    {
        $this->plugin_url = trailingslashit($plugin_url);
        $this->scripts_version = self::SCRIPT_VERSION . time();
    }
    /**
     * @return string
     */
    public function get_assets_css_url(): string
    {
        return $this->plugin_url . 'assets/css/';
    }
    public function get_assets_js_url(): string
    {
        return $this->plugin_url . 'assets/js/';
    }
    public function hooks(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'admin_enqueue_scripts'], 100);
        add_action('wp_enqueue_scripts', [$this, 'wp_enqueue_scripts'], 100);
    }
    /**
     * Admin enqueue scripts.
     *
     * @internal You should not use this directly from another application
     */
    public function admin_enqueue_scripts(): void
    {
        $screen = get_current_screen();
        if ($screen->id === self::SETTINGS_PAGE_ID && (isset($_GET['tab']) && $_GET['tab'] === self::SETTINGS_TAB_ID)) {
            wp_enqueue_style('srw-admin-style', $this->get_assets_css_url() . 'settings.css', [], $this->scripts_version);
            $srw_fb_i18n = ['label' => esc_html__('Label', 'smart-refunds-returns-for-woocommerce'), 'name' => esc_html__('Name', 'smart-refunds-returns-for-woocommerce'), 'enable' => esc_html__('Enable', 'smart-refunds-returns-for-woocommerce'), 'required' => esc_html__('Required', 'smart-refunds-returns-for-woocommerce'), 'options' => esc_html__('Options', 'smart-refunds-returns-for-woocommerce'), 'value' => esc_html__('Value', 'smart-refunds-returns-for-woocommerce'), 'remove' => esc_html__('Remove', 'smart-refunds-returns-for-woocommerce'), 'remove_confirm' => esc_html__('Remove item?', 'smart-refunds-returns-for-woocommerce'), 'remove_condition_confirm' => esc_html__('Remove condition?', 'smart-refunds-returns-for-woocommerce'), 'type_validation_msg' => esc_html__('Select a field type from the list!', 'smart-refunds-returns-for-woocommerce'), 'label_validation_msg' => esc_html__('Fill the Label field!', 'smart-refunds-returns-for-woocommerce'), 'name_validation_msg' => esc_html__('Fill the Name field!', 'smart-refunds-returns-for-woocommerce'), 'input_prefix' => sanitize_key(FormBuilderTab::SETTING_PREFIX . 'form_builder')];
            wp_enqueue_script('srw-admin', $this->get_assets_js_url() . 'settings.js', ['jquery'], $this->scripts_version, \true);
            wp_localize_script('srw-admin', 'srw_fb_i18n', $srw_fb_i18n);
            wp_enqueue_style('srw-modal', $this->get_assets_css_url() . 'modal.css', [], $this->scripts_version);
            wp_enqueue_script('srw-modal', $this->get_assets_js_url() . 'modal.js', ['jquery'], $this->scripts_version, \true);
        }
        $allowed_screens = ['shop_order', 'shop_subscription', 'woocommerce_page_wc-orders'];
        if (in_array($screen->id, $allowed_screens, \true)) {
            wp_enqueue_style('srw-meta-box', $this->get_assets_css_url() . 'meta-box.css', [], $this->scripts_version);
            wp_enqueue_script('srw-meta-box', $this->get_assets_js_url() . 'meta-box.js', ['jquery'], $this->scripts_version, \true);
            //phpcs:disable
            $srw_meta_box = ['redirect_url' => esc_url($_SERVER['REQUEST_URI']), 'decimal_point' => wc_get_price_decimal_separator(), 'thousand_point' => wc_get_price_thousand_separator(), 'no_email_for_status' => esc_html__('This status does not send an email.', 'smart-refunds-returns-for-woocommerce')];
            //phpcs:enable
            wp_localize_script('srw-meta-box', 'srw_meta_box', $srw_meta_box);
        }
    }
    public function wp_enqueue_scripts(): void
    {
        wp_enqueue_style('srw-front', $this->get_assets_css_url() . 'front.css', [], $this->scripts_version);
        wp_enqueue_script('srw-front', $this->get_assets_js_url() . 'front.js', [], $this->scripts_version, \true);
        $srw_front_i18n = ['qty_empty' => esc_html__('Select the amount of products to refund!', 'smart-refunds-returns-for-woocommerce'), 'required_field' => esc_html__('This field is required!', 'smart-refunds-returns-for-woocommerce'), 'files_limit' => esc_html__('You have exceeded the file limit. Upload files again', 'smart-refunds-returns-for-woocommerce'), 'decimal_point' => wc_get_price_decimal_separator(), 'thousand_point' => wc_get_price_thousand_separator()];
        wp_localize_script('srw-front', 'srw_front_i18n', $srw_front_i18n);
        wp_enqueue_style('srw-select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css', [], $this->scripts_version);
        wp_enqueue_script('srw-select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', [], $this->scripts_version, \true);
    }
}
