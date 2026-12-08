<?php
/**
 * Spam filter — domain blocklist and honeypot checks.
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Li_CF7_Spam
 *
 * Registers CF7 spam filter hooks (wpcf7_spam and wpcf7_form_elements).
 * Handles honeypot injection, honeypot check, and email domain blocklist check.
 * Writes block log rows to the li_cf7_blocked table on every blocked submission.
 *
 * Admin UI (Settings tab, Blocked tab) and AJAX handlers live in Li_CF7_Admin (Plans 02-03).
 * This class only reads li_cf7_blocked_domains via get_option() — it never registers settings.
 *
 * Instantiated by Li_CF7::__construct() outside is_admin() because wpcf7_spam and
 * wpcf7_form_elements fire on frontend requests.
 */
class Li_CF7_Spam {

	/**
	 * Constructor. Registers CF7 spam filter hooks.
	 *
	 * Returns early if CF7 is not active — mirrors Li_CF7::__construct() soft-dependency guard.
	 */
	public function __construct() {
		if ( ! class_exists( 'WPCF7' ) ) {
			return;
		}
		add_filter( 'wpcf7_form_elements', array( $this, 'inject_honeypot' ), 10, 1 );
		add_filter( 'wpcf7_spam', array( $this, 'check_honeypot' ), 9, 2 );
		add_filter( 'wpcf7_spam', array( $this, 'check_domain_blocklist' ), 11, 2 );
	}

	/**
	 * Inject a hidden honeypot field into every CF7 form.
	 *
	 * The field name is deterministic and site/form-specific (AUTH_SALT keyed).
	 * Inline style prevents CSS-injection removal. aria-hidden and tabindex="-1"
	 * ensure the field is invisible to assistive technology and keyboard navigation.
	 *
	 * @param  string $content Rendered CF7 form HTML.
	 * @return string          Form HTML with honeypot appended.
	 */
	public function inject_honeypot( $content ) {
		$contact_form = WPCF7_ContactForm::get_current();
		if ( ! $contact_form ) {
			return $content; // Safety: no current form (e.g. REST context without render).
		}
		$form_id  = $contact_form->id();
		$hp_field = li_cf7_honeypot_field_name( $form_id );

		// Inline style is harder for bots to neutralise via CSS injection.
		// aria-hidden prevents assistive technology from announcing the field.
		// tabindex="-1" removes it from keyboard tab order.
		$hp_html  = "\n" . '<span style="display:none!important" aria-hidden="true">';
		$hp_html .= '<input type="text" name="' . esc_attr( $hp_field ) . '" value="" tabindex="-1" autocomplete="off" />';
		$hp_html .= '</span>';

		return $content . $hp_html;
	}

	/**
	 * Check the honeypot field on submission.
	 *
	 * Fires at priority 9 (before domain blocklist at 11) — no DB read required,
	 * making it the fastest possible short-circuit for bot submissions.
	 *
	 * @param  bool             $spam       Current spam flag from prior filters.
	 * @param  WPCF7_Submission $submission CF7 submission instance.
	 * @return bool                            True if spam, false otherwise.
	 */
	public function check_honeypot( $spam, $submission ) {
		if ( $spam ) {
			return $spam; // Early exit — prior agent already flagged.
		}
		$contact_form = $submission->get_contact_form(); // Authoritative; NOT get_current().
		$form_id      = $contact_form->id();
		$hp_field     = li_cf7_honeypot_field_name( $form_id );
		$value        = $submission->get_posted_data( $hp_field );

		if ( ! empty( $value ) ) {
			$submission->add_spam_log(
				array(
					'agent'  => 'li_cf7',
					'reason' => 'Honeypot field was filled.',
				)
			);
			$this->log_blocked( $contact_form, 'honeypot', '' );
			return true;
		}
		return $spam;
	}

	/**
	 * Check the submitted email domain against the admin-managed blocklist.
	 *
	 * Fires at priority 11 (after honeypot at 9) — reads wp_options cache once.
	 * Scans all email-type fields on the form; blocks on first domain match.
	 *
	 * @param  bool             $spam       Current spam flag from prior filters.
	 * @param  WPCF7_Submission $submission CF7 submission instance.
	 * @return bool                            True if spam, false otherwise.
	 */
	public function check_domain_blocklist( $spam, $submission ) {
		if ( $spam ) {
			return $spam; // Early exit — prior agent already flagged.
		}

		$contact_form = $submission->get_contact_form();
		$email_tags   = $contact_form->scan_form_tags( array( 'basetype' => array( 'email' ) ) );

		if ( empty( $email_tags ) ) {
			return $spam; // No email field on this form — cannot check domain.
		}

		$domains = get_option( 'li_cf7_blocked_domains', array() );
		if ( ! is_array( $domains ) || empty( $domains ) ) {
			return $spam; // Defensive: empty or corrupt option — nothing to check.
		}

		foreach ( $email_tags as $tag ) {
			$email_value = $submission->get_posted_string( $tag->name );
			if ( ! $email_value ) {
				continue;
			}
			$domain = strtolower( rtrim( substr( strrchr( $email_value, '@' ), 1 ), '.' ) );
			if ( $domain && in_array( $domain, $domains, true ) ) {
				$submission->add_spam_log(
					array(
						'agent'  => 'li_cf7',
						'reason' => 'Email domain is blocklisted.',
					)
				);
				$this->log_blocked( $contact_form, 'domain_blocklist', $domain );
				return true;
			}
		}
		return $spam;
	}

	/**
	 * Insert a row into the li_cf7_blocked table.
	 *
	 * Follows WR-02 pattern: checks $wpdb->insert() return value and logs on failure.
	 * Only the email domain (not the full address) is stored — GDPR-clean.
	 * IP is always hashed before storage — no PII exposure.
	 *
	 * @param  WPCF7_ContactForm $contact_form CF7 contact form instance.
	 * @param  string            $reason       'honeypot' or 'domain_blocklist'.
	 * @param  string            $email_domain Domain part of blocked email, or empty string for honeypot.
	 * @return void
	 */
	private function log_blocked( $contact_form, $reason, $email_domain ) {
		global $wpdb;
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'li_cf7_blocked',
			array(
				'form_id'      => absint( $contact_form->id() ),
				'form_name'    => sanitize_text_field( $contact_form->title() ),
				'block_reason' => sanitize_key( $reason ),
				'email_domain' => sanitize_text_field( $email_domain ),
				'ip_hash'      => li_cf7_hash_ip( li_cf7_get_client_ip() ),
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( false === $inserted ) {
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'sp-lead-insights-for-contact-form-7: failed to log blocked submission for form ' . absint( $contact_form->id() ) );
			}
		}
	}
}
