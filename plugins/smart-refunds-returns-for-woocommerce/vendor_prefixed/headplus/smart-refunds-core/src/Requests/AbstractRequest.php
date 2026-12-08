<?php

namespace SrwVendor\Core\Requests;

use Exception;
use WC_Order;
use SrwVendor\Persistence\PersistentContainer;
use SrwVendor\Core\Helpers\Statuses;
use SrwVendor\Core\Helpers\FormBuilder;
use SrwVendor\Core\Integration\OrderNote;
use SrwVendor\Core\Emails\AbstractRefundEmail;
use SrwVendor\Core\Settings\Tabs\RefundOrderTab;
use SrwVendor\Persistence\Adapter\WordPress\WordpressOptionsContainer;
use function WC;
abstract class AbstractRequest implements Request
{
    /**
     * @var PersistentContainer
     */
    protected $settings;
    public function __construct(PersistentContainer $settings)
    {
        $this->settings = $settings;
    }
    /**
     * @param WC_Order $order
     * @param array    $post_data
     *
     * @return void
     * @throws Exception
     */
    public function do_action(WC_Order $order, array $post_data): bool
    {
        $note = trim($post_data['note']);
        $status = trim($post_data['status']);
        $this->store_request_data($order, $post_data);
        $order->update_meta_data('wpsp_srw_request_status', $status);
        $order->update_meta_data('wpsp_srw_request_note', $note);
        $order->save();
        if (!empty($note)) {
            $order_note = new OrderNote();
            $order_note->add_refund_note($order, $note);
            $order_note->add_refund_note($order, sprintf(esc_html__('Refund status: %s', 'smart-refunds-returns-for-woocommerce'), Statuses::get_status_label($status)));
        }
        // Staff can silence the notification per status change, e.g. when a
        // correction is being saved or the customer was already phoned. An
        // absent key means "send", so the customer-facing flow is unaffected.
        $notify = !isset($post_data['send_email']) || filter_var($post_data['send_email'], \FILTER_VALIDATE_BOOLEAN);
        if ($notify) {
            $this->send_email($order, $status);
        } elseif (in_array($status, Statuses::get_notifying_statuses(), \true)) {
            // Only worth recording when an e-mail would actually have gone out;
            // saying "not notified" on a silent status would be misleading.
            (new OrderNote())->add_refund_note($order, esc_html__('The customer was not notified about this change.', 'smart-refunds-returns-for-woocommerce'));
        }
        return \true;
    }
    /**
     * Persist item quantities and refund-form answers edited by staff on the
     * order screen, so a request can be recorded or corrected from the admin -
     * for example when the customer phoned instead of using the form.
     *
     * Only keys that are actually submitted are touched, so changing a status
     * without editing anything leaves the stored request untouched.
     *
     * @param array<string,mixed> $post_data
     */
    protected function store_request_data(WC_Order $order, array $post_data): void
    {
        $items = $post_data['items'] ?? [];
        $fields = $post_data['fields'] ?? [];
        if (empty($items) && empty($fields)) {
            return;
        }
        $data = $order->get_meta('wpsp_srw_request_data');
        $data = is_array($data) ? $data : [];
        if (!empty($items)) {
            $clean = [];
            foreach ((array) $items as $item_id => $item) {
                $qty = isset($item['qty']) ? (int) $item['qty'] : 0;
                if ($qty > 0) {
                    $clean[(int) $item_id] = ['qty' => $qty];
                }
            }
            $data['items'] = $clean;
        }
        // Only accept keys that are actually configured in the refund form, and
        // keep them EXACTLY as configured. sanitize_key() must not be used here:
        // it lowercases, so a field named "Reason" would be stored as "reason"
        // and the form - which reads back the configured name - would show it as
        // empty, making the edit look like it was never saved.
        $allowed = $this->get_configured_field_names();
        foreach ((array) $fields as $key => $value) {
            if (!in_array($key, $allowed, \true)) {
                continue;
            }
            $data[$key] = is_array($value) ? array_map('sanitize_text_field', $value) : sanitize_textarea_field($value);
        }
        $order->update_meta_data('wpsp_srw_request_data', $data);
        if (empty($order->get_meta('wpsp_srw_request_date'))) {
            $order->update_meta_data('wpsp_srw_request_date', time());
        }
    }
    /**
     * Names of the fields configured in the refund form, exactly as stored.
     *
     * Read from the very same option the renderer uses, so a saved answer is
     * guaranteed to be found again when the form is rendered back.
     *
     * @return string[]
     */
    protected function get_configured_field_names(): array
    {
        $settings = new WordpressOptionsContainer(RefundOrderTab::SETTING_PREFIX);
        $fields = $settings->get_fallback('form_builder', []);
        if (!is_array($fields)) {
            return [];
        }
        return array_map('strval', array_keys(FormBuilder::get_supported_fields($fields)));
    }
    /**
     * @throws Exception
     */
    public function send_email(WC_Order $order, string $status)
    {
        $mailer = WC()->mailer();
        $emails = $mailer->get_emails();
        $email_class = 'wpsp_srw_email_refund_' . $status;
        $class = $emails[$email_class] ?? null;
        if ($class instanceof AbstractRefundEmail) {
            $class->trigger($order);
        }
        /**
         * Send to admin, when an admin-facing e-mail exists for this status.
         * Looked up by convention rather than hardcoded per status, so adding
         * one is a matter of registering the class.
         */
        $admin_class = $emails['wpsp_srw_email_refund_admin_' . $status] ?? null;
        if ($admin_class instanceof AbstractRefundEmail) {
            $admin_class->trigger($order);
        }
    }
}
