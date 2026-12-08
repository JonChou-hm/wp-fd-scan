<?php
/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
class EmailRefundAwaitingReturn extends AbstractRefundEmail
{
    const ID = 'wpsp_srw_email_refund_awaiting_return';
    public function __construct()
    {
        $this->title = esc_html__('[Smart Refunds] Awaiting the returned items', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Sent once the collection or drop-off is arranged and the shop is waiting for the parcel.', 'smart-refunds-returns-for-woocommerce');
        parent::__construct();
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] Awaiting the items from order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('Awaiting the items from order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        return wpautop(wp_kses(__("Hello {customer_name},\n\nWe are now waiting for the items from order <strong>#{order_number}</strong> to reach us.\n\n{refund_note}\n\n{return_instructions}\n\nAs soon as they arrive we will check them and take the next step.\n\nKind regards", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
