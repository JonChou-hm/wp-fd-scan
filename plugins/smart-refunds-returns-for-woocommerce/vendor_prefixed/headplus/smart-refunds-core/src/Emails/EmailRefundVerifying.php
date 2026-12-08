<?php
/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
class EmailRefundVerifying extends AbstractRefundEmail
{
    public const ID = 'wpsp_srw_email_refund_verifying';
    public function __construct()
    {
        $this->title = esc_html__('[Smart Refunds] Returned items received', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Sent when the returned parcel has arrived and the items are being checked.', 'smart-refunds-returns-for-woocommerce');
        parent::__construct();
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] We received the items from order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('We received the items from order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        return wpautop(wp_kses(__("Hello {customer_name},\n\nThe items you returned for order <strong>#{order_number}</strong> have been received and are now being checked.\n\n{refund_note}\n\nWe will contact you as soon as the check is finished.\n\nKind regards", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
