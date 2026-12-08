<?php

namespace SrwVendor\Core\Integration;

use Exception;
use SrwVendor\Persistence\PersistentContainer;
use SrwVendor\PluginBuilder\Plugin\Hookable;
use SrwVendor\View\Renderer\Renderer;
use SrwVendor\Core\Helpers\FormBuilder;
use SrwVendor\Core\Helpers\Statuses;
use SrwVendor\Core\Requests\RequestsFactory;
use SrwVendor\Core\Settings\Tabs\FormBuilderTab;
class Ajax implements Hookable
{
    /**
     * @var PersistentContainer
     */
    private $settings;
    /**
     * @var Renderer
     */
    private $renderer;
    public function __construct(PersistentContainer $settings, Renderer $renderer)
    {
        $this->settings = $settings;
        $this->renderer = $renderer;
    }
    public function hooks()
    {
        add_action('wp_ajax_wpsp_srw_request', [$this, 'create_refund']);
        add_action('wp_ajax_srw_fb_insert_field', [$this, 'form_builder_insert_field']);
    }
    public function create_refund()
    {
        $post_data = wp_parse_args(
            //phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_unslash($_POST),
            ['order_ID' => 0, 'note' => '', 'status' => '', 'form' => '', 'items' => [], 'send_email' => '1']
        );
        $status = $post_data['status'];
        $order_ID = $post_data['order_ID'];
        if (!$order_ID || !current_user_can('edit_post', $order_ID)) {
            wp_send_json_error(['error_details' => esc_html__('You are not allowed to create refund!', 'smart-refunds-returns-for-woocommerce'), 'error_code' => 100]);
        }
        // Only a status this build actually offers may be set, so a tampered
        // request cannot push the return into a state nothing can handle.
        if ('' !== $status && !isset(Statuses::get_selectable_statuses()[$status])) {
            wp_send_json_error(['error_details' => esc_html__('Unknown refund status.', 'smart-refunds-returns-for-woocommerce'), 'error_code' => 101]);
        }
        parse_str($post_data['form'], $form);
        $form_data = $form['wpsp_srw_form'] ?? [];
        $post_data['items'] = $form_data['items'] ?? [];
        // Everything in the form payload that is not an item is an answer to a
        // refund-form field, edited by staff on the order screen.
        unset($form_data['items']);
        $post_data['fields'] = $form_data;
        if (!empty($status)) {
            try {
                $order = wc_get_order($order_ID);
                if (!$order) {
                    throw new Exception(esc_html__('Order missing!', 'smart-refunds-returns-for-woocommerce'));
                }
                // A completed/refused return is read-only: staff can still change
                // the status to reopen it, but the answers and quantities that
                // come with the form are ignored, so a stale form cannot
                // overwrite a settled case.
                if (Statuses::is_locked((string) $order->get_meta('wpsp_srw_request_status'))) {
                    $post_data['items'] = [];
                    $post_data['fields'] = [];
                }
                $request = (new RequestsFactory($this->settings))->get_request($status);
                $request->do_action($order, $post_data);
                wp_send_json_success(['order_id' => $post_data['order_ID'], 'status' => $post_data['status']]);
            } catch (Exception $e) {
                wp_send_json_error(['error_details' => $e->getMessage(), 'error_code' => $e->getCode()]);
            }
        }
    }
    /**
     * @return void
     */
    public function form_builder_insert_field(): void
    {
        //phpcs:ignore WordPress.Security.NonceVerification.Missing
        $post_data = wp_unslash($_POST);
        $data = FormBuilder::parse_field_args($post_data);
        $data['field_name'] = FormBuilderTab::SETTING_PREFIX . 'form_builder[' . $data['name'] . ']';
        $field = $this->renderer->render('settings/form-builder-field', $data);
        wp_send_json_success(['field' => $field]);
    }
}
