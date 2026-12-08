<?php

namespace SrwVendor\Core\Settings;

use SrwVendor\Forms\Resolver\DefaultFormFieldResolver;
use SrwVendor\PluginBuilder\Plugin\Hookable;
use SrwVendor\View\Renderer\SimplePhpRenderer;
use SrwVendor\View\Resolver\ChainResolver;
use SrwVendor\View\Resolver\DirResolver;
use SrwVendor\Core\Integration;
class SettingsForm implements Hookable
{
    /**
     * Constructor.
     */
    public function hooks()
    {
        add_filter('woocommerce_get_settings_pages', [$this, 'add_settings_page']);
        add_filter('woocommerce_admin_settings_sanitize_option_wpsp_srw_form_builder', [$this, 'undo_sanitize_html_values'], 10, 3);
    }
    public function undo_sanitize_html_values($value, $option, $raw_value)
    {
        if (!empty($value)) {
            foreach ($value as $field_id => $field) {
                if ($field['type'] === 'html') {
                    $value[$field_id]['html'] = $raw_value[$field_id]['html'];
                }
            }
        }
        return $value;
    }
    private function get_renderer(): SimplePhpRenderer
    {
        $resolver = new ChainResolver();
        $resolver->appendResolver(new DirResolver(Integration::get_template_path() . 'settings'));
        $resolver->appendResolver(new DefaultFormFieldResolver());
        return new SimplePhpRenderer($resolver);
    }
    public function add_settings_page($settings)
    {
        $renderer = $this->get_renderer();
        $settings[] = new SettingsIntegration($renderer);
        return $settings;
    }
}
