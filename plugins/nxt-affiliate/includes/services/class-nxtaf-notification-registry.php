<?php
/**
 * Notification event registry and default settings.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Notification_Registry
 */
class NXTAF_Notification_Registry {


	/**
	 * Get all registered notification definitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_definitions() {
		$placeholders = $this->get_email_placeholder_keys();

		return array(
			'application_submitted_admin'          => $this->build_email_definition(
				'application_submitted_admin',
				__( 'New Affiliate Application', 'nxt-affiliate' ),
				__( 'Send an email to the site admin when a new affiliate application is submitted.', 'nxt-affiliate' ),
				'application_submitted',
				'application',
				'site_admin',
				array( 'site_admin', 'site_admin_plus_custom', 'custom' ),
				__( '{site_name}: New affiliate application {application_number}', 'nxt-affiliate' ),
				__( 'New Affiliate Application', 'nxt-affiliate' ),
				__( '<p>Hello,</p><p>A new affiliate application has been submitted on <strong>{site_name}</strong>.</p><p><strong>Applicant Details</strong><br />Name: <strong>{applicant_name}</strong><br />Email: <strong>{applicant_email}</strong><br />Application Number: <strong>{application_number}</strong><br />Status: <strong>{application_status}</strong><br />Date: <strong>{date}</strong><br />Time: <strong>{time}</strong></p><p>Please review the application using the link below.</p><p><strong>{review_url}</strong></p>', 'nxt-affiliate' ),
				__( '<p><strong>Review Application</strong><br />{review_url}</p>', 'nxt-affiliate' ),
				$placeholders
			),
			'application_received_applicant'       => $this->build_email_definition(
				'application_received_applicant',
				__( 'Application Received', 'nxt-affiliate' ),
				__( 'Send an email confirmation to the applicant when their affiliate application is received.', 'nxt-affiliate' ),
				'application_submitted',
				'application',
				'application_email',
				array( 'application_email', 'custom' ),
				__( '{site_name}: We received your affiliate application {application_number}', 'nxt-affiliate' ),
				__( 'Application Received', 'nxt-affiliate' ),
				__( '<p>Hello <strong>{applicant_name}</strong>,</p><p>Thank you for applying to join the <strong>{site_name}</strong> affiliate program.</p><p>We have received your application successfully and our team will review it shortly.</p><p><strong>Application Details</strong><br />Application Number: <strong>{application_number}</strong><br />Status: <strong>{application_status}</strong><br />Date: <strong>{date}</strong><br />Time: <strong>{time}</strong></p><p>We will contact you once the review is complete.</p>', 'nxt-affiliate' ),
				__( '<p><strong>Log In</strong><br />{login_url}</p>', 'nxt-affiliate' ),
				$placeholders
			),
			'application_approved_applicant'       => $this->build_email_definition(
				'application_approved_applicant',
				__( 'Application Approved', 'nxt-affiliate' ),
				__( 'Send an email to the applicant when their affiliate application is approved.', 'nxt-affiliate' ),
				'application_approved',
				'application',
				'application_email',
				array( 'application_email', 'custom' ),
				__( '{site_name}: Your affiliate application has been approved', 'nxt-affiliate' ),
				__( 'Application Approved', 'nxt-affiliate' ),
				__( '<p>Hello <strong>{applicant_name}</strong>,</p><p>We are pleased to let you know that your affiliate application has been approved.</p><p><strong>Affiliate Details</strong><br />Application Number: <strong>{application_number}</strong><br />Affiliate ID: <strong>{affiliate_id}</strong><br />Affiliate Name: <strong>{affiliate_name}</strong><br />Affiliate Email: <strong>{affiliate_email}</strong><br />Referral Code: <strong>{referral_code}</strong><br />Portal URL: <strong>{affiliate_dashboard_url}</strong></p><p>You can now sign in to your affiliate dashboard and begin promoting your referral link.</p>', 'nxt-affiliate' ),
				__( '<p><strong>Open Dashboard</strong><br />{portal_url}</p>', 'nxt-affiliate' ),
				$placeholders
			),
			'application_rejected_applicant'       => $this->build_email_definition(
				'application_rejected_applicant',
				__( 'Application Rejected', 'nxt-affiliate' ),
				__( 'Send an email to the applicant when their affiliate application is rejected.', 'nxt-affiliate' ),
				'application_rejected',
				'application',
				'application_email',
				array( 'application_email', 'custom' ),
				__( '{site_name}: Your affiliate application update', 'nxt-affiliate' ),
				__( 'Application Update', 'nxt-affiliate' ),
				__( '<p>Hello <strong>{applicant_name}</strong>,</p><p>Thank you for your interest in the <strong>{site_name}</strong> affiliate program.</p><p>After reviewing your application, we are unable to approve it at this time.</p><p><strong>Application Details</strong><br />Application Number: <strong>{application_number}</strong><br />Status: <strong>{application_status}</strong><br />Reason: <strong>{reason}</strong><br />Notes: <strong>{notes}</strong></p><p>If anything changes in the future, you are welcome to apply again.</p>', 'nxt-affiliate' ),
				__( '<p><strong>Contact Us</strong><br />{admin_email}</p>', 'nxt-affiliate' ),
				$placeholders
			),
			'application_info_requested_applicant' => $this->build_email_definition(
				'application_info_requested_applicant',
				__( 'Additional Information Requested', 'nxt-affiliate' ),
				__( 'Send an email to the applicant when more application details are requested.', 'nxt-affiliate' ),
				'application_info_requested',
				'application',
				'application_email',
				array( 'application_email', 'custom' ),
				__( '{site_name}: Additional information is needed for your affiliate application', 'nxt-affiliate' ),
				__( 'Additional Information Needed', 'nxt-affiliate' ),
				__( '<p>Hello <strong>{applicant_name}</strong>,</p><p>We are currently reviewing your affiliate application and need a little more information before we can proceed.</p><p><strong>Application Details</strong><br />Application Number: <strong>{application_number}</strong><br />Status: <strong>{application_status}</strong><br />Reason: <strong>{reason}</strong><br />Notes: <strong>{notes}</strong><br />Review URL: <strong>{review_url}</strong></p><p>Please send the requested details at your earliest convenience so we can continue the review.</p>', 'nxt-affiliate' ),
				__( '<p><strong>Next Step</strong><br />{review_url}</p>', 'nxt-affiliate' ),
				$placeholders
			),
			'commission_approved_affiliate'        => $this->build_email_definition(
				'commission_approved_affiliate',
				__( 'Commission Approved', 'nxt-affiliate' ),
				__( 'Send an email to the affiliate when one of their commissions is approved.', 'nxt-affiliate' ),
				'commission_approved',
				'commission',
				'affiliate_email',
				array( 'affiliate_email', 'custom' ),
				__( '{site_name}: Your commission was approved', 'nxt-affiliate' ),
				__( 'Commission Approved', 'nxt-affiliate' ),
				__( '<p>Hello <strong>{affiliate_name}</strong>,</p><p>We are pleased to let you know that a commission has been approved for your affiliate account.</p><p><strong>Commission Details</strong><br />Commission Number: <strong>{commission_number}</strong><br />Amount: <strong>{commission_amount}</strong><br />Status: <strong>{commission_status}</strong><br />Referral ID: <strong>{referral_id}</strong><br />Referral Amount: <strong>{referral_amount}</strong><br />Order ID: <strong>{order_id}</strong><br />Order Number: <strong>{order_number}</strong><br />Order Total: <strong>{order_total}</strong></p><p>You can review the latest earnings from your affiliate dashboard at any time.</p>', 'nxt-affiliate' ),
				__( '<p><strong>View Dashboard</strong><br />{affiliate_dashboard_url}</p>', 'nxt-affiliate' ),
				$placeholders
			),
			'coupon_assigned_affiliate'            => $this->build_email_definition(
				'coupon_assigned_affiliate',
				__( 'Coupon Assigned', 'nxt-affiliate' ),
				__( 'Send an email to the affiliate when a coupon is assigned to them.', 'nxt-affiliate' ),
				'coupon_mapping_created',
				'coupon_mapping',
				'affiliate_email',
				array( 'affiliate_email', 'custom' ),
				__( '{site_name}: A coupon has been assigned to your affiliate account', 'nxt-affiliate' ),
				__( 'Coupon Assigned', 'nxt-affiliate' ),
				__( '<p>Hello <strong>{affiliate_name}</strong>,</p><p>A coupon has been assigned to your affiliate account and is ready to share with your audience.</p><p><strong>Coupon Details</strong><br />Coupon Code: <strong>{coupon_code}</strong><br />Discount Type: <strong>{coupon_discount_type}</strong><br />Discount Amount: <strong>{coupon_discount_amount}</strong><br />Expiry: <strong>{coupon_expiry}</strong><br />Referral Code: <strong>{referral_code}</strong></p><p>You can start promoting this coupon right away from your dashboard.</p>', 'nxt-affiliate' ),
				__( '<p><strong>View Coupons</strong><br />{affiliate_dashboard_url}</p>', 'nxt-affiliate' ),
				$placeholders
			),
			'payment_processing_affiliate'         => $this->build_email_definition(
				'payment_processing_affiliate',
				__( 'Payment Processing', 'nxt-affiliate' ),
				__( 'Send an email to the affiliate when a payout enters processing.', 'nxt-affiliate' ),
				'payment_processing',
				'payment',
				'affiliate_email',
				array( 'affiliate_email', 'custom' ),
				__( '{site_name}: Your payout is now processing', 'nxt-affiliate' ),
				__( 'Payment Processing', 'nxt-affiliate' ),
				__( '<p>Hello <strong>{affiliate_name}</strong>,</p><p>Your affiliate payout is now being processed.</p><p><strong>Payout Details</strong><br />Payment ID: <strong>{payment_id}</strong><br />Payout ID: <strong>{payout_id}</strong><br />Amount: <strong>{payment_amount}</strong><br />Status: <strong>{payment_status}</strong><br />Method: <strong>{payout_method}</strong></p><p>We will notify you again once the payout has been completed.</p>', 'nxt-affiliate' ),
				__( '<p><strong>View Payout Activity</strong><br />{affiliate_dashboard_url}</p>', 'nxt-affiliate' ),
				$placeholders
			),
			'payment_paid_affiliate'               => $this->build_email_definition(
				'payment_paid_affiliate',
				__( 'Payment Paid', 'nxt-affiliate' ),
				__( 'Send an email to the affiliate when a payout batch is marked paid.', 'nxt-affiliate' ),
				'payment_paid',
				'payment',
				'affiliate_email',
				array( 'affiliate_email', 'custom' ),
				__( '{site_name}: Your payout has been sent', 'nxt-affiliate' ),
				__( 'Payment Sent', 'nxt-affiliate' ),
				__( '<p>Hello <strong>{affiliate_name}</strong>,</p><p>Your affiliate payout has been marked as paid.</p><p><strong>Payout Details</strong><br />Payment ID: <strong>{payment_id}</strong><br />Payout ID: <strong>{payout_id}</strong><br />Amount: <strong>{payment_amount}</strong><br />Status: <strong>{payment_status}</strong><br />Method: <strong>{payout_method}</strong><br />Reference: <strong>{reference_number}</strong></p><p>Thank you for being a valued affiliate partner.</p>', 'nxt-affiliate' ),
				__( '<p><strong>View Payout History</strong><br />{affiliate_dashboard_url}</p>', 'nxt-affiliate' ),
				$placeholders
			),
		);
	}

	/**
	 * Get email notification definitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_email_event_definitions() {
		return $this->get_definitions();
	}

	/**
	 * Get one definition by key.
	 *
	 * @param  string $event_key Event key.
	 * @return array<string, mixed>|null
	 */
	public function get_definition( $event_key ) {
		$event_key   = sanitize_key( (string) $event_key );
		$definitions = $this->get_definitions();

		return isset( $definitions[ $event_key ] ) ? $definitions[ $event_key ] : null;
	}

	/**
	 * Get definitions mapped to a trigger event.
	 *
	 * @param  string $trigger_event Trigger event.
	 * @param  string $channel       Optional channel key.
	 * @return array<string, array<string, mixed>>
	 */
	public function get_definitions_by_trigger( $trigger_event, $channel = '' ) {
		$trigger_event = sanitize_key( (string) $trigger_event );
		$channel       = sanitize_key( (string) $channel );
		$matches       = array();

		foreach ( $this->get_definitions() as $event_key => $definition ) {
			$supported_channels = isset( $definition['channels'] ) && is_array( $definition['channels'] ) ? $definition['channels'] : array();

			if ( ( isset( $definition['trigger_event'] ) ? $definition['trigger_event'] : '' ) !== $trigger_event ) {
				continue;
			}

			if ( '' !== $channel && ! in_array( $channel, $supported_channels, true ) ) {
				continue;
			}

			$matches[ $event_key ] = $definition;
		}

		return $matches;
	}

	/**
	 * Get default global email settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_default_email_global_settings() {
		return array(
			'enabled'               => 1,
			'from_name'             => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'from_address'          => (string) get_option( 'admin_email', '' ),
			'reply_to_address'      => '',
			'content_type'          => 'text/html',
			'logo_url'              => $this->get_default_logo_url(),
			'logo_width'            => 50,
			'header_alignment'      => 'center',
			'font_family'           => 'helvetica',
			'footer_text'           => sprintf(
			/* translators: 1: site name, 2: site url */
				__( '%1$s | %2$s', 'nxt-affiliate' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				home_url( '/' )
			),
			'accent_color'          => '#2271b1',
			'background_color'      => '#f6f7f7',
			'body_background_color' => '#ffffff',
			'text_color'            => '#1d2327',
		);
	}

	/**
	 * Get default event settings for one email notification.
	 *
	 * @param  string $event_key Event key.
	 * @return array<string, mixed>
	 */
	public function get_default_email_event_settings( $event_key ) {
		$definition = $this->get_definition( $event_key );

		if ( empty( $definition ) ) {
			return array();
		}

		return array(
			'enabled'            => ! empty( $definition['default_enabled'] ) ? 1 : 0,
			'recipient_mode'     => isset( $definition['default_recipient_mode'] ) ? $definition['default_recipient_mode'] : 'custom',
			'custom_recipients'  => '',
			'subject_template'   => isset( $definition['default_subject'] ) ? $definition['default_subject'] : '',
			'heading_template'   => isset( $definition['default_heading'] ) ? $definition['default_heading'] : '',
			'body_template'      => isset( $definition['default_body'] ) ? $definition['default_body'] : '',
			'additional_content' => isset( $definition['default_additional'] ) ? $definition['default_additional'] : '',
		);
	}

	/**
	 * Merge Email defaults into the plugin settings array.
	 *
	 * @param  array $settings Settings array.
	 * @return array<string, mixed>
	 */
	public function merge_email_settings( $settings ) {
		$settings = is_array( $settings ) ? $settings : array();

		if ( ! isset( $settings['notifications'] ) || ! is_array( $settings['notifications'] ) ) {
			$settings['notifications'] = array();
		}

		if ( ! isset( $settings['notifications']['email'] ) || ! is_array( $settings['notifications']['email'] ) ) {
			$settings['notifications']['email'] = array();
		}

		$settings['notifications']['email'] = wp_parse_args(
			$settings['notifications']['email'],
			array(
				'global' => array(),
				'events' => array(),
			)
		);

		$settings['notifications']['email']['global'] = wp_parse_args(
			is_array( $settings['notifications']['email']['global'] ) ? $settings['notifications']['email']['global'] : array(),
			$this->get_default_email_global_settings()
		);

		$event_settings = is_array( $settings['notifications']['email']['events'] ) ? $settings['notifications']['email']['events'] : array();

		foreach ( $this->get_email_event_definitions() as $event_key => $definition ) {
			unset( $definition );
			$event_settings[ $event_key ] = wp_parse_args(
				isset( $event_settings[ $event_key ] ) && is_array( $event_settings[ $event_key ] ) ? $event_settings[ $event_key ] : array(),
				$this->get_default_email_event_settings( $event_key )
			);
		}

		$settings['notifications']['email']['events'] = $event_settings;

		return $settings;
	}

	/**
	 * Get the shared placeholder catalog.
	 *
	 * @return array<string, string>
	 */
	public function get_email_placeholder_catalog() {
		return array(
			'site_name'               => __( 'Site name', 'nxt-affiliate' ),
			'site_url'                => __( 'Site URL', 'nxt-affiliate' ),
			'affiliate_name'          => __( 'Affiliate full name', 'nxt-affiliate' ),
			'affiliate_email'         => __( 'Affiliate email', 'nxt-affiliate' ),
			'affiliate_id'            => __( 'Affiliate ID', 'nxt-affiliate' ),
			'affiliate_dashboard_url' => __( 'Affiliate dashboard URL', 'nxt-affiliate' ),
			'application_number'      => __( 'Application number', 'nxt-affiliate' ),
			'application_status'      => __( 'Application status', 'nxt-affiliate' ),
			'commission_amount'       => __( 'Commission amount', 'nxt-affiliate' ),
			'commission_status'       => __( 'Commission status', 'nxt-affiliate' ),
			'referral_id'             => __( 'Referral ID', 'nxt-affiliate' ),
			'referral_amount'         => __( 'Referral amount', 'nxt-affiliate' ),
			'order_id'                => __( 'Order ID', 'nxt-affiliate' ),
			'order_number'            => __( 'Order number', 'nxt-affiliate' ),
			'order_total'             => __( 'Order total', 'nxt-affiliate' ),
			'payment_id'              => __( 'Payment ID', 'nxt-affiliate' ),
			'payment_amount'          => __( 'Payment amount', 'nxt-affiliate' ),
			'payment_status'          => __( 'Payment status', 'nxt-affiliate' ),
			'payout_id'               => __( 'Payout ID', 'nxt-affiliate' ),
			'payout_amount'           => __( 'Payout amount', 'nxt-affiliate' ),
			'payout_method'           => __( 'Payout method', 'nxt-affiliate' ),
			'coupon_discount_type'    => __( 'Coupon discount type label', 'nxt-affiliate' ),
			'coupon_discount_amount'  => __( 'Coupon discount amount display', 'nxt-affiliate' ),
			'coupon_expiry'           => __( 'Coupon expiry display', 'nxt-affiliate' ),
			'date'                    => __( 'Current date', 'nxt-affiliate' ),
			'time'                    => __( 'Current time', 'nxt-affiliate' ),
			'admin_email'             => __( 'Admin email address', 'nxt-affiliate' ),
			'first_name'              => __( 'First name', 'nxt-affiliate' ),
			'last_name'               => __( 'Last name', 'nxt-affiliate' ),
			'username'                => __( 'Username', 'nxt-affiliate' ),
			'currency_symbol'         => __( 'Currency symbol', 'nxt-affiliate' ),
			'portal_url'              => __( 'Affiliate portal URL', 'nxt-affiliate' ),
			'login_url'               => __( 'Login URL', 'nxt-affiliate' ),
			'review_url'              => __( 'Review URL', 'nxt-affiliate' ),
			'reason'                  => __( 'Reason', 'nxt-affiliate' ),
			'notes'                   => __( 'Notes', 'nxt-affiliate' ),
			'cta_url'                 => __( 'Call-to-action URL', 'nxt-affiliate' ),
			'cta_label'               => __( 'Call-to-action label', 'nxt-affiliate' ),
			'affiliate_number'        => __( 'Affiliate number', 'nxt-affiliate' ),
			'applicant_name'          => __( 'Applicant name', 'nxt-affiliate' ),
			'applicant_email'         => __( 'Applicant email', 'nxt-affiliate' ),
			'referral_code'           => __( 'Referral code', 'nxt-affiliate' ),
			'commission_number'       => __( 'Commission number', 'nxt-affiliate' ),
			'coupon_code'             => __( 'Coupon code', 'nxt-affiliate' ),
			'payment_number'          => __( 'Payment number', 'nxt-affiliate' ),
			'payment_method'          => __( 'Payment method label', 'nxt-affiliate' ),
			'reference_number'        => __( 'Reference number', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get sample placeholder values for previews.
	 *
	 * @param  string $event_key Event key.
	 * @return array<string, string>
	 */
	public function get_sample_tokens( $event_key ) {
		$event_key = sanitize_key( (string) $event_key );
		$base      = array(
			'site_name'               => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'                => home_url( '/' ),
			'affiliate_name'          => 'John Doe',
			'affiliate_email'         => 'john@example.com',
			'affiliate_id'            => '123',
			'affiliate_dashboard_url' => home_url( '/affiliate-dashboard/' ),
			'application_number'      => 'APP-000123',
			'application_status'      => __( 'Pending', 'nxt-affiliate' ),
			'commission_amount'       => '150.00 USD',
			'commission_status'       => __( 'Approved', 'nxt-affiliate' ),
			'referral_id'             => 'REF-000321',
			'referral_amount'         => '150.00 USD',
			'order_id'                => '981',
			'order_number'            => '981',
			'order_total'             => '450.00 USD',
			'payment_id'              => '45',
			'payment_amount'          => '320.00 USD',
			'payment_status'          => __( 'Paid', 'nxt-affiliate' ),
			'payout_id'               => 'PAY-000045',
			'payout_amount'           => '320.00 USD',
			'payout_method'           => __( 'Bank Transfer', 'nxt-affiliate' ),
			'coupon_discount_type'    => __( 'Fixed cart discount', 'nxt-affiliate' ),
			'coupon_discount_amount'  => '10.00 USD',
			'coupon_expiry'           => __( 'No expiry', 'nxt-affiliate' ),
			'date'                    => wp_date( get_option( 'date_format' ) ),
			'time'                    => wp_date( get_option( 'time_format' ) ),
			'admin_email'             => (string) get_option( 'admin_email', '' ),
			'first_name'              => 'John',
			'last_name'               => 'Doe',
			'username'                => 'john_doe',
			'currency_symbol'         => '$',
			'portal_url'              => home_url( '/affiliate-dashboard/' ),
			'login_url'               => NXTAF_Config::get_login_button_url(),
			'review_url'              => admin_url( 'admin.php?page=' . NXTAF_Config::get_applications_page_slug() ),
			'reason'                  => __( 'More review is required.', 'nxt-affiliate' ),
			'notes'                   => __( 'This is a sample note used in the notification preview.', 'nxt-affiliate' ),
			'cta_url'                 => home_url( '/affiliate-dashboard/' ),
			'cta_label'               => __( 'View Dashboard', 'nxt-affiliate' ),
			'affiliate_number'        => 'AFF-000123',
			'applicant_name'          => 'John Doe',
			'applicant_email'         => 'john@example.com',
			'referral_code'           => 'john-doe',
			'commission_number'       => 'COM-000321',
			'coupon_code'             => 'JOHN10',
			'payment_number'          => 'PAY-000045',
			'payment_method'          => __( 'Bank Transfer', 'nxt-affiliate' ),
			'reference_number'        => 'BANK-REF-12345',
		);

		$overrides = array(
			'application_submitted_admin'          => array(
				'application_status' => __( 'Pending', 'nxt-affiliate' ),
				'cta_label'          => __( 'Review Application', 'nxt-affiliate' ),
			),
			'application_received_applicant'       => array(
				'cta_label' => __( 'Log In', 'nxt-affiliate' ),
			),
			'application_approved_applicant'       => array(
				'application_status' => __( 'Approved', 'nxt-affiliate' ),
				'cta_label'          => __( 'Open Dashboard', 'nxt-affiliate' ),
			),
			'application_rejected_applicant'       => array(
				'application_status' => __( 'Rejected', 'nxt-affiliate' ),
			),
			'application_info_requested_applicant' => array(
				'application_status' => __( 'Pending Info', 'nxt-affiliate' ),
				'cta_label'          => __( 'Review Request', 'nxt-affiliate' ),
			),
			'commission_approved_affiliate'        => array(
				'cta_label' => __( 'View Commissions', 'nxt-affiliate' ),
			),
			'coupon_assigned_affiliate'            => array(
				'cta_label' => __( 'View Coupons', 'nxt-affiliate' ),
			),
			'payment_processing_affiliate'         => array(
				'payment_status' => __( 'Processing', 'nxt-affiliate' ),
				'cta_label'      => __( 'View Payouts', 'nxt-affiliate' ),
			),
			'payment_paid_affiliate'               => array(
				'payment_status' => __( 'Paid', 'nxt-affiliate' ),
				'cta_label'      => __( 'View Payouts', 'nxt-affiliate' ),
			),
		);

		return wp_parse_args(
			isset( $overrides[ $event_key ] ) && is_array( $overrides[ $event_key ] ) ? $overrides[ $event_key ] : array(),
			$base
		);
	}

	/**
	 * Build one Email definition array.
	 *
	 * @param  string   $key                    Event key.
	 * @param  string   $label                  Label.
	 * @param  string   $description            Description.
	 * @param  string   $trigger_event          Trigger event.
	 * @param  string   $entity_type            Entity type.
	 * @param  string   $default_recipient_mode Default recipient mode.
	 * @param  string[] $recipient_modes        Recipient modes.
	 * @param  string   $subject                Default subject.
	 * @param  string   $heading                Default heading.
	 * @param  string   $body                   Default body.
	 * @param  string   $additional             Default additional content.
	 * @param  string[] $placeholders           Available placeholders.
	 * @return array<string, mixed>
	 */
	protected function build_email_definition( $key, $label, $description, $trigger_event, $entity_type, $default_recipient_mode, $recipient_modes, $subject, $heading, $body, $additional, $placeholders ) {
		return array(
			'key'                    => $key,
			'label'                  => $label,
			'description'            => $description,
			'trigger_event'          => $trigger_event,
			'entity_type'            => $entity_type,
			'channels'               => array( 'email' ),
			'default_enabled'        => 1,
			'content_type'           => 'text/html',
			'default_recipient_mode' => $default_recipient_mode,
			'recipient_modes'        => $recipient_modes,
			'default_subject'        => $subject,
			'default_heading'        => $heading,
			'default_body'           => $body,
			'default_additional'     => $additional,
			'placeholders'           => $placeholders,
		);
	}

	/**
	 * Get the default logo URL from the current site branding.
	 *
	 * @return string
	 */
	protected function get_default_logo_url() {
		$logo_id = absint( get_theme_mod( 'custom_logo' ) );

		if ( $logo_id > 0 ) {
			$logo_url = wp_get_attachment_image_url( $logo_id, 'full' );

			if ( is_string( $logo_url ) && '' !== $logo_url ) {
				return $logo_url;
			}
		}

		$site_icon = get_site_icon_url( 512 );

		return is_string( $site_icon ) ? $site_icon : '';
	}

	/**
	 * Get all available placeholder keys.
	 *
	 * @return string[]
	 */
	protected function get_email_placeholder_keys() {
		return array_keys( $this->get_email_placeholder_catalog() );
	}
}
