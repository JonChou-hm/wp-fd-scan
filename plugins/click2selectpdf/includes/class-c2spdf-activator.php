<?php

/**
 * Fired during plugin activation
 *
 * @link       https://jointmedia.de
 * @since      1.0.0
 *
 * @package    C2spdf
 * @subpackage C2spdf/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    C2spdf
 * @subpackage C2spdf/includes
 * @author     jointMedia Deutschland GmbH <felix.zimmermann@jointmedia.de>
 */
class C2spdf_Activator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function activate() {
		C2spdf_Mail_Model::create_table();
		$c2spdf_service_setting_mail = array(
			'c2spdf_confirm_email_subject'  => 'Please confirm that you will receive PDF files by e-mail',
			'c2spdf_confirm_email_body'     => "Hello,

												thank you for your interest in our service.
												
												You would like to have some PDF files emailed to you from our website.
												To confirm sending, please click on the following link:
												
												[link]
												
												If sending is an mistake or you didn\'t fill out the contact form, you don\'t have to react.
												
												With kind regards
												",
			'c2spdf_customer_email_subject' => 'Your PDF files from our website',
			'c2spdf_customer_email_body'    => 'Please find attached the PDF files.

												Have fun.
												',
			'c2spdf_admin_email_subject'    => 'A user has sent PDF files',
			'c2spdf_admin_email_body'       => '[firstname] [lastname]

												[email]
												
												[street]
												
												[pincode]
												
												[city]
												
												[country]',
		);
		update_option( 'c2spdf_service_setting_mail', $c2spdf_service_setting_mail );
	}

}
