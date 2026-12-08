<?php

namespace RelayWp\Affiliate\App\Notifications\Emails;

defined('ABSPATH') or exit;

use RelayWp\Affiliate\App\Helpers\WC;
use RelayWp\Affiliate\App\Services\Settings;
use WC_Email;

class AffiliateSaleMadeEmail extends WC_Email
{
	public $email_data = [] ;
    public function __construct()
    {
        $storeName = WC::getStoreName();
        // Email slug we can use to filter other data.
        $this->id = 'rwpa_affiliate_sale_made_email';
        $this->title = __('Affiliate Sale Email', 'relay-affiliate-marketing');
        $this->description = __('An email sent to the Store Owner', 'relay-affiliate-marketing');
        // For admin area to let the user know we are sending this email to customers.
        $this->heading = __('Affiliate Sale Made Email', 'relay-affiliate-marketing');
        // translators: placeholder is {blogname}, a variable that will be substituted when email is sent out
        $this->subject = __("[{site_title}] Congratulations - An Affiliate Sale Has Been Made!", 'relay-affiliate-marketing');

        $this->customer_email = true;
	    $this->placeholders   = apply_filters( $this->id . '_short_codes_list', [
		    '{{affiliate_name}}' => "joe",
		    '{{email}}' => 'joe@example.com',
		    '{{customer_email}}' => 'joe@example.com',
		    '{{customer_name}}' => 'Joe Simpson',
		    '{{order_id}}' => '123',
		    '{{order_amount}}' => '10.00',
		    '{{order_created_at}}' => '0000-00-00 00:00:00',
		    '{{affiliate_dashboard}}' => WC::getAffilateEndPoint(),
		    '{{store_name}}' => WC::getStoreName(),
	    ] );
        $email = Settings::get('general_settings.contact_information.merchant_email');

        $this->recipient =  $email ?  $email : get_bloginfo('admin_email');
        // Template paths.
        $this->template_html = 'affiliate-sale-made.php';

        $this->template_plain = 'plain/affiliate-sale-made.php';
        parent::__construct();

        $this->template_base = RWPA_PLUGIN_PATH . 'resources/emails/';
        // Action to which we hook onto to send the email.
    }

    public function trigger($data, $order_id)
    {
		$this->email_data = $data;
        $email = Settings::get('general_settings.contact_information.merchant_email');
        if (empty($email)) {
            $email  = get_bloginfo('admin_email');
        }
	    $this->placeholders['{{affiliate_name}}']       = "{$data['first_name']} {$data['last_name']}";
	    $this->placeholders['{{email}}']               = $data['email'];
	    $this->placeholders['{{customer_email}}']      = $data['customer_email'];
	    $this->placeholders['{{customer_name}}']       = $data['customer_name'];
	    $this->placeholders['{{order_id}}']            = $order_id;
	    $this->placeholders['{{order_amount}}']        = $data['order_amount'];
	    $this->placeholders['{{order_created_at}}']    = $data['order_created_at'];
	    $this->placeholders['{{affiliate_dashboard}}'] = WC::getAffilateEndPoint();
	    $this->placeholders['{{store_name}}']          = WC::getStoreName();
	    $this->placeholders = apply_filters('rwpa_affiliate_sale_made_email_short_codes',  $this->placeholders);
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
