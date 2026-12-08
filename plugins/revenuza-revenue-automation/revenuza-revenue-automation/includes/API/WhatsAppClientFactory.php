<?php
/**
 * Factory for WhatsApp API client implementations.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\API;

defined( 'ABSPATH' ) || exit;

/**
 * Class WhatsAppClientFactory
 */
final class WhatsAppClientFactory {

	/**
	 * Create the appropriate API client for the current mode.
	 *
	 * @return WhatsAppClientInterface|null
	 */
	public static function create(): ?WhatsAppClientInterface {
		$configuration = WhatsAppAuth::get_configuration();

		if ( null === $configuration ) {
			return null;
		}

		if ( WhatsAppAuth::is_test_mode() ) {
			return new MockWhatsAppClient(
				$configuration['waba_id'],
				$configuration['phone_number_id']
			);
		}

		return new WhatsAppClient(
			$configuration['access_token'],
			$configuration['waba_id'],
			$configuration['phone_number_id']
		);
	}
}
