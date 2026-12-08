<?php
/**
 * Contract for generic anti-spam checks.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Interface for local anti-spam checks.
 */
interface SpamCheckInterface {
	/**
	 * Get a stable check name.
	 */
	public function get_name(): string;

	/**
	 * Whether this check is enabled for the current settings.
	 *
	 * @param SettingsSnapshot $settings Immutable settings snapshot.
	 */
	public function is_enabled( SettingsSnapshot $settings ): bool;

	/**
	 * Evaluate a submission context.
	 *
	 * @param SubmissionContext $context  Normalized submission context.
	 * @param SettingsSnapshot  $settings Immutable settings snapshot.
	 */
	public function evaluate( SubmissionContext $context, SettingsSnapshot $settings ): CheckResult;
}
