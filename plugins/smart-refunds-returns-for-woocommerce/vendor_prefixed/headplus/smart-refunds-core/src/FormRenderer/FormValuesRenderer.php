<?php

namespace SrwVendor\Core\FormRenderer;

use SrwVendor\Persistence\Adapter\WordPress\WordpressOptionsContainer;
use WC_Order;
use SrwVendor\Core\Settings\Tabs\RefundOrderTab;
class FormValuesRenderer
{
    const FIELD_DATA_KEY = 'wpsp_srw_request_data';
    const FIELD_UPLOAD_KEY = 'wpsp_srw_request_file';
    /**
     * @param WC_Order $order
     *
     * @return string
     */
    public function output(WC_Order $order): string
    {
        $settings = new WordpressOptionsContainer(RefundOrderTab::SETTING_PREFIX);
        $fields = $settings->get_fallback('form_builder', []);
        $form_data = $order->get_meta(self::FIELD_DATA_KEY);
        $output = '';
        if (is_array($fields) && !empty($fields)) {
            foreach ($fields as $name => $field) {
                if ($field['type'] === 'upload') {
                    $output = $this->output_upload_field($field, $name, $form_data, $output);
                }
                if (isset($form_data[$name])) {
                    $value = is_array($form_data[$name]) ? implode(', ', array_map('esc_html', $form_data[$name])) : esc_html($form_data[$name]);
                    $output .= '<p><strong>' . esc_html($field['label']) . '</strong>: ' . $value . '</p>';
                }
            }
        }
        return $output;
    }
    /**
     * Only the uploaded files, rendered read-only.
     *
     * Used on the order screen, where the rest of the answers are shown as
     * editable inputs but files cannot be re-sent through the AJAX save.
     */
    public function output_uploads(WC_Order $order): string
    {
        $settings = new WordpressOptionsContainer(RefundOrderTab::SETTING_PREFIX);
        $fields = $settings->get_fallback('form_builder', []);
        $form_data = $order->get_meta(self::FIELD_DATA_KEY);
        $output = '';
        if (!is_array($fields) || empty($fields) || !is_array($form_data)) {
            return '';
        }
        foreach ($fields as $name => $field) {
            if (isset($field['type']) && 'upload' === $field['type']) {
                $output = $this->output_upload_field($field, $name, $form_data, $output);
            }
        }
        return $output;
    }
    private function output_upload_field(array $field, string $name, array $form_data, string $output)
    {
        if (isset($form_data['attachments'][$name]['file'])) {
            $file_name = basename($form_data['attachments'][$name]['file']);
            $file_url = $form_data['attachments'][$name]['url'];
            return $output . '<p><strong>' . esc_html($field['label']) . '</strong>: <a href="' . esc_url($file_url) . '" target="_blank">' . esc_html($file_name) . '</a></p>';
        }
        if (!isset($form_data['attachments'][$name][0]['file'])) {
            return $output;
        }
        $output .= '<p><strong>' . esc_html($field['label']) . '</strong> : <ul>';
        foreach ($form_data['attachments'][$name] as $file) {
            $file_name = basename($file['file']);
            $file_url = $file['url'];
            $output .= '<li><a href="' . esc_url($file_url) . '" target="_blank">' . esc_html($file_name) . '</a></li>';
        }
        $output .= '</ul></p>';
        return $output;
    }
}
