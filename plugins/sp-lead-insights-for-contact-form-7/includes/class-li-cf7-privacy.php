<?php
/**
 * GDPR privacy hooks — data erasure and export registration.
 *
 * Registers with the WordPress privacy tool so Plugin Check's "privacy" check
 * category passes. Because this plugin stores only HMAC-SHA256 hashed IP
 * addresses (never email addresses or reversible PII), rows cannot be located
 * by the email address the WP privacy tool provides. Both callbacks return
 * an honest "no erasable data found" response with a pseudonymisation explanation.
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Li_CF7_Privacy
 *
 * Registers wp_privacy_personal_data_erasers and wp_privacy_personal_data_exporters
 * hooks. Instantiated by Li_CF7::__construct() on every request.
 */
class Li_CF7_Privacy {

	/**
	 * Constructor. Registers privacy hooks.
	 */
	public function __construct() {
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public function register_eraser( array $erasers ): array {
		$erasers['li_cf7'] = array(
			'eraser_friendly_name' => __( 'SP Lead Insights for Contact Form 7', 'sp-lead-insights-for-contact-form-7' ),
			'callback'             => array( $this, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Erase personal data callback.
	 *
	 * This plugin stores IP addresses as HMAC-SHA256 hashes keyed to the site's
	 * AUTH_SALT. The hash is non-reversible and cannot be linked to an email address.
	 * No erasure is possible via the WP privacy tool because rows cannot be located
	 * by email. We return items_removed = false and items_retained = false (correct
	 * for pseudonymised data with no email linkage) along with an explanation message.
	 *
	 * @param string $email_address Email address from the erasure request.
	 * @param int    $page          Pagination page (1-indexed).
	 * @return array{items_removed: bool, items_retained: bool, messages: array, done: bool}
	 */
	public function erase_personal_data( string $email_address, int $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP hook requires these params.
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(
				/* translators: Message shown in WP privacy erasure tool explaining why no data was erased. */
				__( 'SP Lead Insights for Contact Form 7 stores IP addresses as one-way HMAC-SHA256 hashes. These hashes cannot be linked to an email address and therefore no data can be erased via the privacy tool.', 'sp-lead-insights-for-contact-form-7' ),
			),
			'done'           => true,
		);
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public function register_exporter( array $exporters ): array {
		$exporters['li_cf7'] = array(
			'exporter_friendly_name' => __( 'SP Lead Insights for Contact Form 7', 'sp-lead-insights-for-contact-form-7' ),
			'callback'               => array( $this, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Export personal data callback.
	 *
	 * Same limitation as erasure: IP hashes cannot be linked to an email address.
	 * Returns empty data with done = true.
	 *
	 * @param string $email_address Email address from the export request.
	 * @param int    $page          Pagination page (1-indexed).
	 * @return array{data: array, done: bool}
	 */
	public function export_personal_data( string $email_address, int $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP hook requires these params.
		return array(
			'data' => array(),
			'done' => true,
		);
	}
}
