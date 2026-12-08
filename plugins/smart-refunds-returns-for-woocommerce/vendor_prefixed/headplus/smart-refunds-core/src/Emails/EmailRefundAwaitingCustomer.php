<?php
/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
class EmailRefundAwaitingCustomer extends AbstractRefundEmail
{
    const ID = 'wpsp_srw_email_refund_awaiting_customer';
    public function __construct()
    {
        $this->title = esc_html__('[Smart Refunds] Message to the customer', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Sends the note written on the order screen to the customer, when something has to be clarified before the return can go on.', 'smart-refunds-returns-for-woocommerce');
        parent::__construct();
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] A message about your return for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('A message about your return for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        // Deliberately built around {refund_note}: the whole point of this
        // e-mail is to carry whatever staff typed on the order screen. Wording
        // stays neutral - nothing here decides the outcome of the return.
        return wpautop(wp_kses(__("Hello {customer_name},\n\nRegarding your return declaration for order <strong>#{order_number}</strong>, submitted on <strong>{refund_request_date}</strong>, we need to clarify the following:\n\n{refund_note}\n\n<strong>Please reply to this email</strong> so we can carry on with your return.\n\nKind regards", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
