<?php

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
/**
 * Wording note: the customer makes a DECLARATION, never a "request". Under
 * Directive 2011/83/EU withdrawal is a unilateral right, not something the shop
 * grants, so "request" would misstate the customer's legal position.
 */
class EmailRefundRequested extends AbstractRefundEmail
{
    const ID = 'wpsp_srw_email_refund_requested';
    public function __construct()
    {
        $this->title = esc_html__('[Smart Refunds] Return declaration received', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Confirms to the customer that their return declaration has reached the shop.', 'smart-refunds-returns-for-woocommerce');
        parent::__construct();
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] Return declaration received for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('Your return declaration for order #{order_number} has been received', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        return wpautop(wp_kses(__("Hello {customer_name},\n\nWe confirm that we received your return declaration for order <strong>#{order_number}</strong> on <strong>{refund_request_date}</strong>.\n\nWe will look at it and write to you shortly with any instructions for sending back the items you selected.\n\nIf you wish to cancel this declaration, <a href='{refund_url}' target='_blank'>click here</a>.\n\nBelow are the items and charges you declared for return:\n\n{refund_order_table}\n\n{refund_info_page}\n\nKind regards", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
