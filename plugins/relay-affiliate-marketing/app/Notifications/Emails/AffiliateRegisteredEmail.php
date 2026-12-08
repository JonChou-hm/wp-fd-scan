<?php

namespace RelayWp\Affiliate\App\Notifications\Emails;

defined('ABSPATH') or exit;

use RelayWp\Affiliate\App\Helpers\WC;
use RelayWp\Affiliate\App\Services\Settings;
use WC_Email;


class AffiliateRegisteredEmail extends WC_Email
{
	public $email_data = [];
    public function __construct()
    {
        // Email slug we can use to filter other data.
        $this->id = 'rwpa_affiliate_registered_email';
        $this->title = __('New Affiliate Registration Email', 'relay-affiliate-marketing');
        $this->description = __('An email sent to the store owner when they register.', 'relay-affiliate-marketing');
        // For admin area to let the user know we are sending this email to customers.
        $this->customer_email = false;
        $email = Settings::get('general_settings.contact_information.merchant_email');
        $this->recipient =  $email ?  $email : get_bloginfo('admin_email');
	    $this->placeholders   = apply_filters( $this->id . '_short_codes_list', [
		    '{{affiliate_name}}'           => 'joe s',
		    '{{affiliate_email}}'          => 'joe@gmail.com',
		    '{{affiliate_dashboard}}'      => WC::getAffilateEndPoint(),
		    '{{store_name}}'               => WC::getStoreName(),
	    ] );
        $this->heading = __("[{site_title}] New Affiliate Application Received", 'relay-affiliate-marketing');

        $this->subject = __("[{site_title}] New Affiliate Application Received", 'relay-affiliate-marketing');

        // Template paths.
        $this->template_html = 'affiliate-registered-email.php';

        $this->template_plain = 'plain/affiliate-registered-email.php';
        parent::__construct();

        $this->template_base = RWPA_PLUGIN_PATH . 'resources/emails/';
    }

    public function trigger($data)
    {
		$this->email_data = $data;
        $email = Settings::get('general_settings.contact_information.merchant_email');

        if (empty($email)) {
            $email  = get_bloginfo('admin_email');
        }
		$this->placeholders['{{affiliate_name}}']        = $data['first_name']." ".$data['last_name'];
	    $this->placeholders['{{affiliate_email}}']       = $data['email'];
	    $this->placeholders['{{affiliate_dashboard}}']   = WC::getAffilateEndPoint();
	    $this->placeholders['{{store_name}}']            = WC::getStoreName();
	    $this->placeholders = apply_filters('rwpa_affiliate_register_email_short_codes', $this->placeholders);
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
