<?php

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
class EmailRefundRefused extends AbstractRefundEmail
{
    const ID = 'wpsp_srw_email_refund_refused';
    public function __construct()
    {
        $this->title = esc_html__('[Smart Refunds] Return declaration not approved', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Sent when the shop cannot accept the return declaration.', 'smart-refunds-returns-for-woocommerce');
        parent::__construct();
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] Return declaration for order #{order_number} was not approved', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('Return declaration for order #{order_number} was not approved', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        return wpautop(wp_kses(__("Hello {customer_name},\n\nAfter reviewing it we are sorry to tell you that your return declaration for order <strong>#{order_number}</strong> <strong>has not been approved</strong>.\n\n{refund_note}\n\nIf you would like further clarification, please get in touch with us.\n\n{refund_info_page}\n\nKind regards", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
