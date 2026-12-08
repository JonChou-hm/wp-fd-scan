<?php

namespace RelayWp\Affiliate\App\Notifications\Emails;

defined('ABSPATH') or exit;

use RelayWp\Affiliate\App\Helpers\WC;
use WC_Email;


//require_once plugin_dir_path(RWPA_PLUGIN_FILE) . 'includes/emails/class-wc-email.php';

class AffiliateApprovedEmail extends WC_Email
{
	public $email_data = [];
    public function __construct()
    {
        // Email slug we can use to filter other data.
        $this->id = 'rwpa_affiliate_approved_email';
        $this->title = __('Affiliate Application Approved Email', 'relay-affiliate-marketing');
        $this->description = __('An email sent to the affiliate when approving', 'relay-affiliate-marketing');
        $this->heading = __("[{site_title}] Welcome to our Affiliate Program - You're In!", 'relay-affiliate-marketing');

        $this->subject = __("[{site_title}] Welcome to our Affiliate Program - You're In!", 'relay-affiliate-marketing');
	    $this->placeholders   = apply_filters( $this->id . '_short_codes_list', [
		    '{{affiliate_name}}'           => 'joe s',
		    '{{email}}'                    => 'joe@gmail.com',
		    '{{affiliate_dashboard}}'      => WC::getAffilateEndPoint(),
		    '{{store_name}}'               => WC::getStoreName(),
	    ] );
        // Template paths.
        $this->template_html = 'affiliate-approved.php';

        $this->customer_email = true;

        $this->template_plain = 'plain/affiliate-approved.php';
        parent::__construct();

        $this->template_base = RWPA_PLUGIN_PATH . 'resources/emails/';

        // Action to which we hook onto to send the email.
    }

    public function trigger($data)
    {
		$this->email_data = $data;
        $email = $data['email'];
	    $this->recipient    = $email;
	    $this->placeholders['{{affiliate_name}}']        = $data['first_name']." ".$data['last_name'];
	    $this->placeholders['{{email}}']                 = $data['email'];
	    $this->placeholders['{{affiliate_dashboard}}']   = WC::getAffilateEndPoint();
	    $this->placeholders['{{store_name}}']            = WC::getStoreName();
	    $this->placeholders = apply_filters('rwpa_affiliate_approved_email_short_codes', $this->placeholders);
	    $html = $this->get_content();
	    foreach ( $this->placeholders as $short_code => $short_code_value ) {
		    $html = str_replace( $short_code, $short_code_value, $html );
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
