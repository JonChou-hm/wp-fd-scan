<?php

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
class EmailRefundCancelled extends AbstractRefundEmail
{
    const ID = 'wpsp_srw_email_refund_cancelled';
    public function __construct()
    {
        $this->title = esc_html__('[Smart Refunds] Declaration cancelled', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Confirms to the customer that their return declaration was cancelled, and that they may declare again.', 'smart-refunds-returns-for-woocommerce');
        parent::__construct();
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] Your return declaration for order #{order_number} was cancelled', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('Return declaration cancelled for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        // Confirms the cancellation on a durable medium and repeats the original
        // submission date, so the customer keeps a record of both events.
        return wpautop(wp_kses(__("Hello {customer_name},\n\nYour return declaration for order <strong>#{order_number}</strong>, submitted on <strong>{refund_request_date}</strong>, <strong>has been cancelled at your request</strong>.\n\nNothing else is expected from you and the order stays as it was.\n\nIf this was a mistake, or if you change your mind while you are still within the withdrawal period, you can make a new declaration for the same order.\n\nKind regards", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
