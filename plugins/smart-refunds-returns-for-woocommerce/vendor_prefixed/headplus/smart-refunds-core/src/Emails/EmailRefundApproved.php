<?php

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
class EmailRefundApproved extends AbstractRefundEmail
{
    const ID = 'wpsp_srw_email_refund_approved';
    public function __construct()
    {
        $this->title = esc_html__('[Smart Refunds] Return approved', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Tells the customer the return is approved and what they have to do next.', 'smart-refunds-returns-for-woocommerce');
        parent::__construct();
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] Return approved for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('Return approved for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        return wpautop(wp_kses(__("Hello {customer_name},\n\nYour return declaration for order <strong>#{order_number}</strong> <strong>has been approved</strong>.\n\n{refund_note}\n\n{return_instructions}\n\n<strong>Deadline:</strong> once a return is approved you have <strong>14 calendar days</strong> to send the items back to us.\n\n<strong>Please reply to this email as soon as possible</strong> so the collection or drop-off can be arranged within that period. If the 14 days pass without a reply or a tracking number from you, the return will be closed because the legal deadline will have expired.\n\nKind regards", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
