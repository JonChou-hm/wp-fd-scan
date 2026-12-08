<?php
/**
 * Generic integration contract.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for form integrations.
 */
interface IntegrationInterface {
	/**
	 * Get stable integration source key.
	 */
	public function get_key(): string;

	/**
	 * Get human-readable integration label.
	 */
	public function get_label(): string;

	/**
	 * Get stable integration slug.
	 */
	public function get_slug(): string;

	/**
	 * Whether the third-party integration is available.
	 */
	public function is_available(): bool;

	/**
	 * Register integration hooks.
	 */
	public function register_hooks(): void;
}
