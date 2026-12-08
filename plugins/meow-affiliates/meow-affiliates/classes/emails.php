<?php

defined( 'ABSPATH' ) || exit;

/**
 * The six emails: what they say by default, when they go out, and how they are built.
 */
class Meow_MWAFF_Emails {

	private $core;

	public function __construct( $core ) {
		$this->core = $core;
		add_action( 'mwaff_referral_confirmed', array( $this, 'on_commission' ) );
		add_action( 'mwaff_affiliate_status', array( $this, 'on_affiliate_status' ), 10, 3 );
		add_action( 'mwaff_application', array( $this, 'on_application' ) );
	}

	/** Every email, keyed by ID: label, recipient, when it goes out, default text, usable tags. */
	public function all() {
		$common = array( 'name', 'username', 'email', 'affiliate_id', 'referral_url', 'rate', 'area_url', 'site_name' );
		return array(
			'affiliate_commission' => array(
				'label'   => __( 'New commission', 'meow-affiliates' ),
				'to'      => 'affiliate',
				'when'    => __( 'When a paid order earns them a commission, if they asked for these emails in their Affiliate Area.', 'meow-affiliates' ),
				'subject' => __( 'You earned a commission!', 'meow-affiliates' ),
				'body'    => __( "Congratulations {name}!\n\nYou just earned {amount} on {site_name}, for: {products}.\n\nYour numbers are here: {area_url}", 'meow-affiliates' ),
				'tags'    => array_merge( $common, array( 'amount', 'products' ) ),
			),
			'affiliate_accepted'   => array(
				'label'   => __( 'Application accepted', 'meow-affiliates' ),
				'to'      => 'affiliate',
				'when'    => __( 'When you approve an application.', 'meow-affiliates' ),
				'subject' => __( 'Welcome to our affiliate program', 'meow-affiliates' ),
				'body'    => __( "Hi {name},\n\nYour application on {site_name} has been accepted!\n\nYour link: {referral_url}\nYour rate: {rate}\n\nYour numbers are here: {area_url}", 'meow-affiliates' ),
				'tags'    => $common,
			),
			'affiliate_received'   => array(
				'label'   => __( 'Application received', 'meow-affiliates' ),
				'to'      => 'affiliate',
				'when'    => __( 'When someone applies and applications need your approval.', 'meow-affiliates' ),
				'subject' => __( 'We received your application', 'meow-affiliates' ),
				'body'    => __( "Hi {name},\n\nThanks for applying to the affiliate program of {site_name}. We are having a look and will be in touch soon.", 'meow-affiliates' ),
				'tags'    => $common,
			),
			'affiliate_rejected'   => array(
				'label'   => __( 'Application rejected', 'meow-affiliates' ),
				'to'      => 'affiliate',
				'when'    => __( 'When you reject an application.', 'meow-affiliates' ),
				'subject' => __( 'About your application', 'meow-affiliates' ),
				'body'    => __( "Hi {name},\n\nThank you for your interest in the affiliate program of {site_name}. We are sorry, we cannot accept your application at this time.", 'meow-affiliates' ),
				'tags'    => $common,
			),
			'admin_commission'     => array(
				'label'   => __( 'New commission', 'meow-affiliates' ),
				'to'      => 'you',
				'when'    => __( 'Every time a paid order earns an affiliate a commission.', 'meow-affiliates' ),
				'subject' => __( 'New affiliate commission', 'meow-affiliates' ),
				'body'    => __( '{name} earned {amount} on {site_name}, for: {products}.', 'meow-affiliates' ),
				'tags'    => array_merge( $common, array( 'amount', 'products' ) ),
			),
			'admin_application'    => array(
				'label'   => __( 'New application', 'meow-affiliates' ),
				'to'      => 'you',
				'when'    => __( 'When someone applies to become an affiliate.', 'meow-affiliates' ),
				'subject' => __( 'New affiliate application', 'meow-affiliates' ),
				'body'    => __( "{name} ({email}) applied to the affiliate program of {site_name}.\n\nWebsite: {website}\nHow they will promote: {promotion}", 'meow-affiliates' ),
				'tags'    => array_merge( $common, array( 'website', 'promotion' ) ),
			),
		);
	}

	/** One email as saved, falling back to its default text. On unless switched off. */
	public function get( $key ) {
		$all = $this->all();
		if ( ! isset( $all[ $key ] ) ) {
			return null;
		}
		$saved = (array) $this->core->get_option( 'emails', array() );
		$saved = isset( $saved[ $key ] ) ? (array) $saved[ $key ] : array();
		$email = $all[ $key ];
		$email['on']      = ! isset( $saved['on'] ) || (bool) $saved['on'];
		$email['subject'] = isset( $saved['subject'] ) && '' !== trim( $saved['subject'] ) ? $saved['subject'] : $email['subject'];
		$email['body']    = isset( $saved['body'] ) && '' !== trim( $saved['body'] ) ? $saved['body'] : $email['body'];
		return $email;
	}

	public function manager_email() {
		$email = $this->core->get_option( 'manager_email' );
		return $email ? $email : get_option( 'admin_email' );
	}

	public function from_name() {
		$name = $this->core->get_option( 'from_name' );
		return $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	public function from_email() {
		$email = $this->core->get_option( 'from_email' );
		return $email ? $email : get_option( 'admin_email' );
	}

	public function on_commission( $referral_id ) {
		$referral  = $this->core->db->get_referral( $referral_id );
		$affiliate = $referral ? $this->core->db->get_affiliate( $referral->affiliate_id ) : null;
		if ( ! $affiliate ) {
			return;
		}
		if ( $affiliate->notify ) {
			$this->send( 'affiliate_commission', $affiliate, $referral );
		}
		$this->send( 'admin_commission', $affiliate, $referral );
	}

	public function on_affiliate_status( $affiliate_id, $new_status, $old_status ) {
		if ( 'pending' !== $old_status ) {
			return; // Pausing or reactivating someone is not news to them.
		}
		$affiliate = $this->core->db->get_affiliate( $affiliate_id );
		if ( $affiliate && 'active' === $new_status ) {
			$this->send( 'affiliate_accepted', $affiliate );
		} elseif ( $affiliate && 'rejected' === $new_status ) {
			$this->send( 'affiliate_rejected', $affiliate );
		}
	}

	public function on_application( $affiliate_id ) {
		$affiliate = $this->core->db->get_affiliate( $affiliate_id );
		if ( ! $affiliate ) {
			return;
		}
		$this->send( 'pending' === $affiliate->status ? 'affiliate_received' : 'affiliate_accepted', $affiliate );
		$this->send( 'admin_application', $affiliate );
	}

	/**
	 * Sends one email, if it is switched on.
	 *
	 * @param string $to Overrides the recipient (used by "send me a test", which also ignores the switch).
	 */
	public function send( $key, $affiliate, $referral = null, $to = '' ) {
		$email = $this->get( $key );
		if ( ! $email || ( ! $to && ! $email['on'] ) ) {
			return false;
		}
		if ( ! $to ) {
			$to = 'you' === $email['to'] ? $this->manager_email() : $this->core->db->email_of( $affiliate );
		}
		list( $subject, $body ) = $this->render( $key, $affiliate, $referral );
		$plain   = (bool) $this->core->get_option( 'email_plain' );
		$headers = array(
			'From: ' . $this->from_name() . ' <' . $this->from_email() . '>',
			'Content-Type: ' . ( $plain ? 'text/plain' : 'text/html' ) . '; charset=UTF-8',
		);
		return $to && wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * The subject and the body exactly as they are sent.
	 *
	 * @return array Subject, then body (HTML, or plain text when the plain setting is on).
	 */
	public function render( $key, $affiliate, $referral = null ) {
		$email   = $this->get( $key );
		$tags    = $this->tags( $affiliate, $referral );
		$subject = wp_strip_all_tags( strtr( $email['subject'], $tags ) );
		if ( $this->core->get_option( 'email_plain' ) ) {
			return array( $subject, wp_strip_all_tags( strtr( $email['body'], $tags ) ) );
		}
		// Typed text becomes paragraphs and line breaks; values are escaped before they go in.
		$body = wpautop( make_clickable( strtr( wp_kses_post( $email['body'] ), array_map( 'esc_html', $tags ) ) ) );
		return array( $subject, $this->wrap( $body ) );
	}

	private function tags( $affiliate, $referral ) {
		return array(
			'{name}'         => $this->core->db->name_of( $affiliate ),
			'{username}'     => $affiliate ? (string) $affiliate->user_login : '',
			'{email}'        => $affiliate ? $this->core->db->email_of( $affiliate ) : '',
			'{affiliate_id}' => $affiliate ? (string) $affiliate->id : '',
			'{referral_url}' => $affiliate ? $this->core->referral_url( $affiliate->id ) : '',
			'{rate}'         => $this->core->rate_label( $affiliate ),
			'{area_url}'     => $this->core->area_url(),
			'{site_name}'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{website}'      => $affiliate ? (string) $affiliate->website : '',
			'{promotion}'    => $affiliate ? (string) $affiliate->promotion : '',
			'{amount}'       => $referral ? $this->core->money( $referral->amount ) : '',
			'{products}'     => $referral ? (string) $referral->description : '',
		);
	}

	private function wrap( $body ) {
		$logo = $this->core->get_option( 'email_logo' );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$head = $logo
			? '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $site ) . '" style="max-width:240px;height:auto;border:0;">'
			: '<span style="font-size:20px;font-weight:600;color:#382525;">' . esc_html( $site ) . '</span>';
		return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
			. '<body style="margin:0;padding:0;background:#f4f2f3;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f2f3;"><tr><td align="center" style="padding:32px 16px;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">'
			. '<tr><td align="center" style="padding:0 0 24px;">' . $head . '</td></tr>'
			. '<tr><td style="background:#ffffff;border:1px solid #e7e4e6;border-radius:12px;padding:28px 32px;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#4a4550;">' . $body . '</td></tr>'
			. '<tr><td align="center" style="padding:18px 0 0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Helvetica,Arial,sans-serif;font-size:12px;color:#7c8290;"><a href="' . esc_url( home_url( '/' ) ) . '" style="color:#7c8290;">' . esc_html( $site ) . '</a></td></tr>'
			. '</table></td></tr></table></body></html>';
	}
}
