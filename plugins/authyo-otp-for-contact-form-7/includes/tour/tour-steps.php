<?php
/**
 * Tour Step Definitions
 *
 * Each step is a simple associative array with:
 *   target   - CSS selector for the element to highlight (empty string = centered modal)
 *   tab      - Which admin tab to switch to before showing the step (empty = no switch)
 *   title    - Step heading
 *   content  - Step body text (HTML allowed)
 *   position - Tooltip placement relative to target: top | bottom | left | right
 *
 * @package Authyo_OTP_CF7
 * @since   1.0.29
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the ordered list of tour steps.
 *
 * Kept in its own file so step text can be edited without touching engine code.
 *
 * @return array[]
 */
function authyo_cf7_get_tour_steps(): array {

	return [

		// --- Step 0: Welcome --------------------------------------------------
		[
			'target'   => '',
			'tab'      => '',
			'title'    => __( 'Welcome to Authyo OTP!', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'This quick tour will walk you through every section of the plugin so you can get started in minutes. You can skip at any time and restart the tour later.', 'authyo-otp-for-contact-form-7' ),
			'position' => '',
		],

		// --- Step 1: Navigation tabs ------------------------------------------
		[
			'target'   => '.nav-tab-wrapper',
			'tab'      => '',
			'title'    => __( 'Navigation Tabs', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'The plugin settings are organized into tabs. Click any tab to jump to that section. We will walk through each one now.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'bottom',
		],

		// --- Step 2: API Credentials ------------------------------------------
		[
			'target'   => '#general .authyo-settings-card:first-child',
			'tab'      => 'general',
			'title'    => __( 'API Credentials', 'authyo-otp-for-contact-form-7' ),
			'content'  => sprintf(
				/* translators: %s: URL to Authyo registration page */
				__( 'Enter your <strong>App ID</strong>, <strong>Client ID</strong>, and <strong>Client Secret</strong> from your Authyo dashboard. These connect your site to the Authyo OTP service.<br><br>Don\'t have an account yet? <a href="%s" target="_blank" rel="noopener" style="color:#2271b1;font-weight:600;">Register for free at Authyo</a>', 'authyo-otp-for-contact-form-7' ),
				esc_url( 'https://app.authyo.io/account/welcome?utm_source=plugin-authyo-otp-for-contact-form-7' )
			),
			'position' => 'bottom',
		],

		// --- Step 3: Enable OTP Channels --------------------------------------
		[
			'target'   => '.authyo-methods-grid > .authyo-settings-card:nth-child(1)',
			'tab'      => 'methods',
			'title'    => __( 'OTP Channels', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Choose which delivery methods to enable: <strong>Email</strong> (always on), <strong>SMS</strong>, <strong>WhatsApp</strong>, or <strong>Voice Call</strong>. Enable only the channels you need.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'bottom',
		],

		// --- Step 4: Phone OTP Settings ---------------------------------------
		[
			'target'   => '.authyo-methods-grid > .authyo-settings-card:nth-child(2)',
			'tab'      => 'methods',
			'title'    => __( 'Phone OTP Settings', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Set the <strong>primary phone method</strong> (SMS, WhatsApp, or Voice) and configure the fallback timer. You can also let visitors choose their preferred method.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'bottom',
		],

		// --- Step 5: OTP Defaults ---------------------------------------------
		[
			'target'   => '.authyo-methods-grid > .authyo-settings-card:nth-child(3)',
			'tab'      => 'methods',
			'title'    => __( 'OTP Defaults', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Configure the OTP <strong>length</strong> (4-8 digits), <strong>expiry time</strong>, <strong>resend cooldown</strong>, and <strong>maximum resends</strong>. These apply to all forms.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'top',
		],

		// --- Step 6: Country Selector -----------------------------------------
		[
			'target'   => '.authyo-methods-grid > .authyo-settings-card:nth-child(5)',
			'tab'      => 'methods',
			'title'    => __( 'Country Selector', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Control which countries appear in the phone number dropdown. Show <strong>all countries</strong> or select only the ones relevant to your audience.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'top',
		],

		// --- Step 7: Form Integration -----------------------------------------
		[
			'target'   => '#forms table.widefat',
			'tab'      => 'forms',
			'title'    => __( 'Enable OTP for Forms', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Check <strong>Enable OTP</strong> for each Contact Form 7 form you want to protect. You can also enable <strong>Google Sheets integration</strong> and set a <strong>redirect URL</strong> per form.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'top',
		],

		// --- Step 8: Shortcode examples (THE KEY STEP) -----------------------
		[
			'target'   => '#howto .authyo-shortcode-grid',
			'tab'      => 'howto',
			'title'    => __( 'Add Shortcodes to Your CF7 Forms', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( '<strong>This is the most important step!</strong> Open your Contact Form 7 form editor and add these shortcodes next to your fields:<br><br><code>[email* your-email] [authyo_email]</code> — for Email OTP<br><code>[tel* your-phone] [authyo_phone]</code> — for Phone OTP<br><br>Without these shortcodes, OTP verification will not appear on your form. You can copy the examples shown here.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'top',
		],

		// --- Step 9: Google Sheets --------------------------------------------
		[
			'target'   => '#google_sheets .authyo-settings-card:first-child',
			'tab'      => 'google_sheets',
			'title'    => __( 'Google Sheets Integration', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Optionally sync form submissions to Google Sheets. Enable the toggle, paste your Google Apps Script Web App URL, and map your form fields. See the <strong>GS Setup Guide</strong> tab for detailed instructions.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'bottom',
		],

		// --- Step 10: Leads Management ----------------------------------------
		[
			'target'   => '#leads .authyo-settings-card',
			'tab'      => 'leads',
			'title'    => __( 'Leads Management', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Every verified form submission is stored here as a lead. You can view the verification status, channel used, and all submitted data. Leads can be deleted individually.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'bottom',
		],

		// --- Step 11: WhatsApp Notify -----------------------------------------
		[
			'target'   => '#whatsapp_notify .authyo-settings-card:first-child',
			'tab'      => 'whatsapp_notify',
			'title'    => __( 'WhatsApp Notify', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Get an instant <strong>WhatsApp notification</strong> on your phone every time a visitor submits a verified form.<br><br>Enable the module, enter your <strong>WhatsApp number</strong> (with country code), then turn on notifications per form in the table below.<br><br>All submitted field values are sent automatically — long messages are trimmed to keep delivery reliable.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'bottom',
		],

		// --- Step 12: How to Use ----------------------------------------------
		[
			'target'   => '.nav-tab[href="#howto"]',
			'tab'      => '',
			'title'    => __( 'How to Use Tab', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'Need help later? The <strong>How to Use</strong> tab has step-by-step setup instructions, shortcode examples, and a video tutorial. You can refer to it anytime.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'bottom',
		],

		// --- Step 13: Support -------------------------------------------------
		[
			'target'   => '#support .authyo-support-container',
			'tab'      => 'support',
			'title'    => __( 'Need Help? Contact Us!', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'If you need any assistance, the <strong>Support</strong> tab lets you email us directly or send a help request. We are here to help you get the most out of the plugin.', 'authyo-otp-for-contact-form-7' ),
			'position' => 'bottom',
		],

		// --- Step 14: Finish --------------------------------------------------
		[
			'target'   => '',
			'tab'      => '',
			'title'    => __( 'You\'re All Set!', 'authyo-otp-for-contact-form-7' ),
			'content'  => __( 'That covers all the main features. Start by entering your API credentials in the General tab, enable your preferred channels, and add shortcodes to your forms.<br><br>You can restart this tour anytime using the <strong>Take a Tour</strong> button at the top of this page.', 'authyo-otp-for-contact-form-7' ),
			'position' => '',
		],

	];
}
