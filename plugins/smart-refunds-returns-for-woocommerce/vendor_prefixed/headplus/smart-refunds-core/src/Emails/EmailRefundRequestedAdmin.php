<?php

namespace SrwVendor\Core\Emails;

use SrwVendor\Core\Helpers\EmailHelper;
class EmailRefundRequestedAdmin extends AbstractRefundEmail
{
    const ID = 'wpsp_srw_email_refund_admin_requested';
    public function __construct()
    {
        $this->id = self::ID;
        $this->title = esc_html__('[Smart Refunds] New return declaration (admin)', 'smart-refunds-returns-for-woocommerce');
        $this->description = esc_html__('Notifies the shop when a customer submits a return declaration.', 'smart-refunds-returns-for-woocommerce');
        $this->init_form_fields();
        $this->init_settings();
        parent::__construct();
        $this->customer_email = \false;
        $this->enabled = 'yes';
        $this->recipient = $this->get_option('recipient', get_option('admin_email'));
    }
    public function init_form_fields()
    {
        parent::init_form_fields();
        $recipient_field = ['title' => esc_html__('Recipient(s)', 'smart-refunds-returns-for-woocommerce'), 'type' => 'text', 'desc_tip' => esc_html__('Enter one or more recipient addresses, separated by commas. Defaults to the administrator email address.', 'smart-refunds-returns-for-woocommerce'), 'placeholder' => '', 'description' => '', 'default' => get_option('admin_email')];
        $this->form_fields = array_merge(array_slice($this->form_fields, 0, 1, \true), ['recipient' => $recipient_field], array_slice($this->form_fields, 1, null, \true));
    }
    public function get_default_subject()
    {
        return esc_html__('[{shop_title}] New return declaration for order #{order_number}', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_heading()
    {
        return esc_html__('A new return declaration has been submitted', 'smart-refunds-returns-for-woocommerce');
    }
    public function get_default_additional_content()
    {
        return wpautop(wp_kses(__("Hello,\n\n<strong>{customer_name}</strong> submitted a return declaration for order <strong>#{order_number}</strong> on {refund_request_date}.\n\n<a href=\"{admin_order_url}\" target=\"_blank\">Open the order</a>\n<a href=\"{admin_refunds_url}\" target=\"_blank\">Open the list of return declarations</a>", 'smart-refunds-returns-for-woocommerce'), EmailHelper::allowed_tags()));
    }
}
