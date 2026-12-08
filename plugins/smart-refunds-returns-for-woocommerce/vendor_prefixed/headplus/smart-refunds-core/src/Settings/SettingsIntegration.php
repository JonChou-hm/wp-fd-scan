<?php

namespace SrwVendor\Core\Settings;

use SrwVendor\View\Renderer\Renderer;
use WC_Settings_Page;
use SrwVendor\Core\Settings\Tabs;
class SettingsIntegration extends WC_Settings_Page
{
    const PLUGIN_PREFIX = 'smart_refunds';
    /**
     * @var Tabs\FormBuilderTab
     */
    protected $form_tab;
    /**
     * @var Tabs\RefundOrderTab
     */
    private $refund_tab;
    public function __construct(Renderer $renderer)
    {
        $this->id = self::PLUGIN_PREFIX;
        $this->label = esc_html__('Smart Refunds', 'smart-refunds-returns-for-woocommerce');
        /**
         * Must be initialized in the construct.
         */
        $this->refund_tab = new Tabs\RefundOrderTab($renderer);
        $this->form_tab = new Tabs\FormBuilderTab($renderer);
        add_action('woocommerce_settings_' . $this->id, [$this, 'output']);
        add_action('woocommerce_settings_save_' . $this->id, [$this, 'save']);
        parent::__construct();
    }
    /**
     * Get own sections.
     *
     * @return array
     */
    protected function get_own_sections(): array
    {
        return ['' => esc_html__('Order Refund', 'smart-refunds-returns-for-woocommerce'), 'form' => esc_html__('Refund Form', 'smart-refunds-returns-for-woocommerce')];
    }
    /**
     * Refund order settings.
     * This method is fire by hook.
     *
     * @return array
     */
    protected function get_settings_for_default_section(): array
    {
        return apply_filters('wpsp_srw/settings/tab/refund', $this->refund_tab->get_fields());
    }
    /**
     * Form settings.
     * This method is fire by hook.
     *
     * @return array
     */
    protected function get_settings_for_form_section(): array
    {
        return apply_filters('wpsp_srw/settings/tab/form', $this->form_tab->get_fields());
    }
}
