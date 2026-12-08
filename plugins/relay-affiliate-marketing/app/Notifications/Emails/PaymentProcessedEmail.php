<?php

namespace RelayWp\Affiliate\App\Notifications\Emails;

use RelayWp\Affiliate\App\Helpers\WC;
use WC_Email;

defined('ABSPATH') or exit;

class PaymentProcessedEmail extends WC_Email
{

    public $email_relay_data = [];
	Public $email_data = [];

    public function __construct()
    {
        // Email slug we can use to filter other data.
        $this->id = 'rwpa_affiliate_payment_processed_email';
        $this->title = __('Payment Processed Email', 'relay-affiliate-marketing');
        $this->description = __('An Email sent when the affiliate payment is processed', 'relay-affiliate-marketing');
        // For admin area to let the user know we are sending this email to customers.
        $this->customer_email = true;

        $this->heading = __("[{site_title}]  We've processed your affiliate payout", 'relay-affiliate-marketing');

        $this->subject = __("[{site_title}]  We've processed your affiliate payout", 'relay-affiliate-marketing');
	    $this->placeholders   = apply_filters( $this->id . '_short_codes_list', [
		    '{{affiliate_name}}' => "joe",
		    '{{email}}' => 'joe@example.com',
		    '{{payout_amount}}' => '10 $',
		    '{{payment_source}}' => 'payment',
		    '{{coupon_code}}' => 'example',
		    '{{payout_date}}' => '0000-00-00',
		    '{{payout_affiliate_notes}}' => 'example note',
		    '{{affiliate_dashboard}}' => WC::getAffilateEndPoint(),
		    '{{store_name}}' => WC::getStoreName(),
	    ] );
        // Template paths.
        $this->template_html = 'affiliate-payment-processed.php';

        $this->template_plain = 'plain/affiliate-payment-processed.php';
        parent::__construct();

        $this->template_base = RWPA_PLUGIN_PATH . 'resources/emails/';

        // Action to which we hook onto to send the email.
    }

    public function trigger($data)
    {
		$this->email_data = $data;
        $email = $data['email'];

        $this->email_relay_data = $data;
	    $this->placeholders['{{affiliate_name}}']           = "{$data['first_name']} {$data['last_name']}";
	    $this->placeholders['{{email}}']                   = $data['email'];
	    $this->placeholders['{{payout_amount}}']           = $data['amount'] . ' ' . $data['currency'];
	    $this->placeholders['{{payment_source}}']          = $data['payment_source'];
	    $this->placeholders['{{coupon_code}}']             = $data['coupon_code'] ?? '';
	    $this->placeholders['{{payout_date}}']             = $data['payout_date'];
	    $this->placeholders['{{payout_affiliate_notes}}']  = $data['payout_affiliate_notes'];
	    $this->placeholders['{{affiliate_dashboard}}']     = WC::getAffilateEndPoint();
	    $this->placeholders['{{store_name}}']              = WC::getStoreName();
	    $this->placeholders = apply_filters('rwpa_affiliate_rejected_email_short_codes',  $this->placeholders);
	    $html = $this->get_content();
	    foreach ( $this->placeholders as $short_code => $short_code_value) {
            $html = str_replace($short_code, $short_code_value, $html);
        }

        $this->send($email, $this->get_subject(), $html, $this->get_headers(), $this->get_attachments());
    }

    public function get_content_html()
    {

        error_log(print_r($this->email_relay_data, true));
        return $this->format_string(wc_get_template_html($this->template_html, array(
            'order' => $this->object,
            'email_heading' => $this->get_heading(),
            'sent_to_admin' => false,
            'plain_text' => false,
            'email' => $this,
            'email_relay_data' => $this->email_relay_data,
            'data' => $this->email_data
        ), '', $this->template_base));
    }

    public function get_content_plain()
    {
        error_log(print_r($this->email_relay_data, true));
        $html = $this->format_string(wc_get_template_html($this->template_plain, array(
            'order' => $this->object,
            'email_heading' => $this->get_heading(),
            'sent_to_admin' => false,
            'plain_text' => true,
            'email' => $this,
            'email_relay_data' => $this->email_relay_data,
            'data' => $this->email_data
        ), '', $this->template_base));


        return $html;
    }
}
