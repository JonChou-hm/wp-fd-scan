<?php
/**
 * WhatsApp API client contract.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\API;

defined( 'ABSPATH' ) || exit;

/**
 * Interface WhatsAppClientInterface
 */
interface WhatsAppClientInterface {

	/**
	 * Verify that credentials can access the configured phone number.
	 *
	 * @return APIResponse
	 */
	public function verify_connection(): APIResponse;

	/**
	 * Retrieve WhatsApp Business Account information.
	 *
	 * @return APIResponse
	 */
	public function get_business_account(): APIResponse;

	/**
	 * Retrieve phone numbers for the configured WABA.
	 *
	 * @return APIResponse
	 */
	public function get_phone_numbers(): APIResponse;

	/**
	 * Retrieve details for the configured phone number.
	 *
	 * @param string|null $phone_number_id Optional phone number ID override.
	 * @return APIResponse
	 */
	public function get_phone_number( ?string $phone_number_id = null ): APIResponse;

	/**
	 * Retrieve message templates associated with the configured WABA.
	 *
	 * @return APIResponse
	 */
	public function get_templates(): APIResponse;

	/**
	 * Send a template message.
	 *
	 * @param string               $phone      Recipient phone in international format.
	 * @param string               $template   Approved template name.
	 * @param string               $language   Template language code (for example en_US).
	 * @param array<string, mixed> $components Optional template components.
	 * @return APIResponse
	 */
	public function send_template(
		string $phone,
		string $template,
		string $language,
		array $components = array()
	): APIResponse;
}
