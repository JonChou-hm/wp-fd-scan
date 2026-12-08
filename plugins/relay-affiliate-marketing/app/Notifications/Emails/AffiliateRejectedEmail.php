<?php

namespace RelayWp\Affiliate\App\Notifications\Emails;

defined('ABSPATH') or exit;

use RelayWp\Affiliate\App\Helpers\WC;
use WC_Email;


//require_once plugin_dir_path(RWPA_PLUGIN_FILE) . 'includes/emails/class-wc-email.php';

class AffiliateRejectedEmail extends WC_Email
{
	Public $email_data = [];
    public function __construct()
    {
        $storeName = WC::getStoreName();
        // Email slug we can use to filter other data.
        $this->id = 'rwpa_affiliate_rejected_email';
        $this->title = __('Affiliate Rejected Email', 'relay-affiliate-marketing');
        $this->description = __('An email sent to the affiliate when an application is rejected', 'relay-affiliate-marketing');
        // For admin area to let the user know we are sending this email to customers.
        $this->customer_email = true;
        $this->heading = __('Affiliate Rejected Email', 'relay-affiliate-marketing');
        // translators: placeholder is {blogname}, a variable that will be substituted when email is sent out
        $this->subject = __("[{site_title}] Your Affiliate Application: Update", 'relay-affiliate-marketing');
	    $this->placeholders   = apply_filters( $this->id . '_short_codes_list', [
		    '{{affiliate_name}}' => "joe",
		    '{{email}}' => 'joe@example.com',
		    '{{referral_code}}' => '1243',
		    '{{referral_link}}' => 'http://example.com',
		    '{{affiliate_dashboard}}' => WC::getAffilateEndPoint(),
		    '{{store_name}}' => WC::getStoreName(),
	    ] );
        // Template paths.
        $this->template_html = 'affiliate-rejected.php';

        $this->template_plain = 'plain/affiliate-rejected.php';
        parent::__construct();

        $this->template_base = RWPA_PLUGIN_PATH . 'resources/emails/';

        // Action to which we hook onto to send the email.
    }

    public function trigger($data)
    {
		$this->email_data = $data;
        $email = $data['email'];
	    $this->placeholders['{{affiliate_name}}']      = "{$data['first_name']} {$data['last_name']}";
	    $this->placeholders['{{email}}']               = $data['email'];
	    $this->placeholders['{{referral_code}}']       = $data['referral_code'];
	    $this->placeholders['{{referral_link}}']       = $data['referral_link'];
	    $this->placeholders['{{affiliate_dashboard}}'] = WC::getAffilateEndPoint();
	    $this->placeholders['{{store_name}}']          = WC::getStoreName();
	    $this->placeholders = apply_filters('rwpa_affiliate_rejected_email_short_codes',  $this->placeholders);
	    $html = $this->get_content();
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
