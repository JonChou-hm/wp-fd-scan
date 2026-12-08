<?php

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
class EmailRefundCompleted extends AbstractRefundEmail
{
    const ID = 'wpsp_srw_email_refund_completed';
    public function __construct()
    {
        $this->title = esc_html__('[Smart Refunds] Return completed', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Sent when the shop has settled the refund and closed the return.', 'smart-refunds-returns-for-woocommerce');
        parent::__construct();
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] Return completed for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('Return completed for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        return wpautop(wp_kses(__("Hello {customer_name},\n\nYour return for order <strong>#{order_number}</strong> is completed and the refund has been settled.\n\n{refund_note}\n\nIf you have any questions about this return, reply to this email or contact us at {shop_email}.\n\nKind regards", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
