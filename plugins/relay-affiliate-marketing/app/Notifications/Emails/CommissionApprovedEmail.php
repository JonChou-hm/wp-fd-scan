<?php

namespace RelayWp\Affiliate\App\Notifications\Emails;

defined('ABSPATH') or exit;

use RelayWp\Affiliate\App\Helpers\Functions;
use RelayWp\Affiliate\App\Helpers\WC;
use WC_Email;

class CommissionApprovedEmail extends WC_Email
{

    public $commission_type = 'commission';
	public $email_data = [];

    public function __construct()
    {
        $this->id = 'rwpa_affiliate_commission_approved_email';
        $this->title = __('Commission Approved Email', 'relay-affiliate-marketing');
        $this->description = __('An Email sent when the affiliate commission is approved', 'relay-affiliate-marketing');
        // For admin area to let the user know we are sending this email to customers.
        $this->customer_email = true;

        $this->heading = __("[{site_title}] Congratulations - You've Earned a Commission!", 'relay-affiliate-marketing');

        $this->subject = __("[{site_title}] Congratulations - You've Earned a Commission!", 'relay-affiliate-marketing');
	    $this->placeholders   = apply_filters( $this->id . '_short_codes_list', [
		    '{{affiliate_name}}' => "joe",
		    '{{email}}' => 'joe@example.com',
		    '{{commission_amount}}' => '20.00 $',
		    '{{commission_order_id}}' => '23',
		    '{{sale_date}}' => '0000-00-00',
		    '{{commission_type}}' =>  'commission',
		    '{{woo_order_id}}' => '122',
		    '{{affiliate_dashboard}}' => WC::getAffilateEndPoint(),
		    '{{store_name}}' => WC::getStoreName(),
	    ] );
        // Template paths.
        $this->template_html = 'affiliate-commission-approved.php';

        $this->template_plain = 'plain/affiliate-commission-approved.php';
        parent::__construct();

        $this->template_base = RWPA_PLUGIN_PATH . 'resources/emails/';

        // Action to which we hook onto to send the email.
    }

    public function trigger($data)
    {
        $email = $data['email'];
		$this->email_data = $data;
        $this->commission_type = $data['commission_type'] ?? 'commission';

	    $this->placeholders['{{affiliate_name}}']       = "{$data['affiliate_name']}";
	    $this->placeholders['{{email}}']               = $data['email'];
	    $this->placeholders['{{commission_amount}}']   = $data['commission_amount'] . ' ' . $data['commission_currency'];
	    $this->placeholders['{{commission_order_id}}'] = $data['commission_order_id'];
	    $this->placeholders['{{sale_date}}']           = $data['sale_date'];
	    $this->placeholders['{{commission_type}}']     = $data['commission_type'] ?? 'commission';
	    $this->placeholders['{{woo_order_id}}']        = $data['relay_wp_order']->woo_order_id;
	    $this->placeholders['{{affiliate_dashboard}}'] = WC::getAffilateEndPoint();
	    $this->placeholders['{{store_name}}']          = WC::getStoreName();
	    $this->placeholders = apply_filters('rwpa_affiliate_commission_approved_email_short_codes', $this->placeholders);
	    $html = $this->get_content();
        foreach ($this->placeholders as $short_code => $short_code_value) {
            $html = str_replace($short_code, $short_code_value, $html);
        }

        $this->send($email, $this->get_subject(), $html, $this->get_headers(), $this->get_attachments());
    }

    public function get_content_html()
    {
        error_log('printing commission type');
        error_log($this->commission_type);

        return $this->format_string(wc_get_template_html($this->template_html, array(
            'order' => $this->object,
            'email_heading' => $this->get_heading(),
            'sent_to_admin' => false,
            'plain_text' => false,
            'email' => $this,
            'commission_type' => $this->commission_type,
            'data' => $this->email_data
        ), '', $this->template_base));
    }

    public function get_content_plain()
    {
        error_log('printing commission type');
        error_log($this->commission_type);
        $html = $this->format_string(wc_get_template_html($this->template_plain, array(
            'order' => $this->object,
            'email_heading' => $this->get_heading(),
            'sent_to_admin' => false,
            'plain_text' => true,
            'email' => $this,
            'commission_type' => $this->commission_type,
            'data' => $this->email_data
        ), '', $this->template_base));


        return $html;
    }
}
