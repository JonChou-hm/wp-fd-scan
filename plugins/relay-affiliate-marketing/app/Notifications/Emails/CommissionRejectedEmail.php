<?php

namespace RelayWp\Affiliate\App\Notifications\Emails;

defined('ABSPATH') or exit;

use RelayWp\Affiliate\App\Helpers\WC;
use WC_Email;


class CommissionRejectedEmail extends WC_Email
{

	public $email_data = [];
    public function __construct()
    {
        $storeName = WC::getStoreName();
        // Email slug we can use to filter other data.
        $this->id = 'rwpa_affiliate_commission_rejected_email';
        $this->title = __('Commission Rejected Email', 'relay-affiliate-marketing');
        $this->description = __('An Email sent when the affiliate commission is approved', 'relay-affiliate-marketing');
        // For admin area to let the user know we are sending this email to customers.
        $this->customer_email = true;
        $this->heading = __("[{site_title}] Commission Rejected Email", 'relay-affiliate-marketing');
        $this->subject = __("[{site_title}] Commission Rejected Email", 'relay-affiliate-marketing');
	    $this->placeholders   = apply_filters( $this->id . '_short_codes_list', [
		    '{{affiliate_name}}' => "joe",
		    '{{email}}' => 'joe@example.com',
		    '{{commission_amount}}' => '10.00 $',
		    '{{commission_order_id}}' => '23',
		    '{{woo_order_id}}' => '34',
		    '{{affiliate_dashboard}}' => WC::getAffilateEndPoint(),
		    '{{store_name}}' => WC::getStoreName(),
	    ] );
        // Template paths.
        $this->template_html = 'affiliate-commission-rejected.php';

        $this->template_plain = 'plain/affiliate-commission-rejected.php';
        parent::__construct();

        $this->template_base = RWPA_PLUGIN_PATH . 'resources/emails/';

        // Action to which we hook onto to send the email.
    }

    public function trigger($data)
    {
		$this->email_data = $data;
        $email = $data['email'];
	    $this->placeholders['{{affiliate_name}}']       = "{$data['affiliate_name']}";
	    $this->placeholders['{{email}}']               = $data['email'];
	    $this->placeholders['{{commission_amount}}']   = $data['commission_amount'] . ' ' . $data['commission_currency'];
	    $this->placeholders['{{commission_order_id}}'] = $data['commission_order_id'];
	    $this->placeholders['{{woo_order_id}}']        = $data['relay_wp_order']->woo_order_id;
	    $this->placeholders['{{affiliate_dashboard}}'] = WC::getAffilateEndPoint();
	    $this->placeholders['{{store_name}}']          = WC::getStoreName();
	    $html = $this->get_content();
	    $this->placeholders = apply_filters('rwpa_affiliate_commission_rejected_email_short_codes',  $this->placeholders);

        foreach ( $this->placeholders as $short_code => $short_code_value) {
            $html = str_replace($short_code, $short_code_value, $html);
        }

        $this->send($email, $this->get_subject(), $html, $this->get_headers(), $this->get_attachments());
    }

    public function get_content_html()
    {
        return $this->format_string(wc_get_template_html($this->template_html, array(
            'order' => $this->object,
            'email_heading' => $this->get_heading(),
            'sent_to_admin' => false,
            'plain_text' => false,
            'email' => $this,
            'data' => $this->email_data
        ), '', $this->template_base));
    }

    public function get_content_plain()
    {
        $html = $this->format_string(wc_get_template_html($this->template_plain, array(
            'order' => $this->object,
            'email_heading' => $this->get_heading(),
            'sent_to_admin' => false,
            'plain_text' => true,
            'email' => $this,
	        'data' => $this->email_data
        ), '', $this->template_base));


        return $html;
    }
}
