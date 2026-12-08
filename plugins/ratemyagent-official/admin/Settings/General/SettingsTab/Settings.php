<?php

namespace Rma\Admin\Settings\General\SettingsTab;

use Exception;
use Rma\DataAccess\AgencyRosterApi;
use Rma\Helpers\RmaLogger;
use Rma\Helpers\TemplateHelpers;
use Rma\Helpers\ValidationConstants;
use Rma\DataAccess\Authorization;
use Rma\Helpers\ProfileTypes;
use Rma\Options\RmaOptions;

class Settings
{

	private const INPUTS = [
		'region'        => 'rma-settings-region',
		'profile_code'  => 'rma-profile-code',
		'profile_type'  => 'rma-profile-type',
		'client_id'     => 'rma-client-id',
		'client_secret' => 'rma-client-secret',
		'update_action' => 'rma_admin_update_api_settings',
		'test_action'   => 'rma_test_api_access',
		'reset_action'  => 'rma_reset_api_details',
	];

	private static string $NONCE_KEY = RMA_NONCE_KEY;

	public static function handle_tab(): string
	{
		$path         = dirname(__FILE__) . '/partial.php';
		$fields       = (object) self::INPUTS;
		$notification = self::handle_actions();
		$options      = RmaOptions::get_options();

		$data = [
			'options'       => $options,
			'notification'  => $notification,
			'profile_types' => ProfileTypes::get_profile_types($options->region),
			'inputs'        => $fields,
			'debug'         => isset($_GET['debug']) && wp_validate_boolean(sanitize_text_field(wp_unslash($_GET['debug']))),
			'nonce_key'     => self::$NONCE_KEY,
		];

		return wp_kses(TemplateHelpers::render_partial($path, $data), TemplateHelpers::allowed_html());
	}

	private static function test_token($client_id, $client_secret): void
	{
		$auth = new Authorization();
		$auth->test_token($client_id, $client_secret);
	}

	private static function test_credentials(): string
	{
		$options = RmaOptions::get_options();
		try {
			self::test_token($options->client->id, $options->client->secret);

			return TemplateHelpers::notification('success', __('API credentials working correctly', 'ratemyagent-official'));
		} catch (Exception $e) {
			RmaLogger::exception($e, 'Failed to test API credentials');
			return TemplateHelpers::notification('error', RmaLogger::get_safe_message($e->getMessage(), __('Failed to test credentials. Please check your Client ID and Secret.', 'ratemyagent-official')));
		}
	}

	private static function reset_credentials(): string
	{
		try {
			RmaOptions::reset();
			return TemplateHelpers::notification('success', __('API details reset', 'ratemyagent-official'));
		} catch (Exception $e) {
			RmaLogger::exception($e, 'Failed to reset credentials');
			return TemplateHelpers::notification('error', RmaLogger::get_safe_message($e->getMessage(), __('Failed to reset credentials. Please try again.', 'ratemyagent-official')));
		}
	}

	private static function attempt_update($client_id, $client_secret, $region, $profile_type, $profile_code): string
	{
		try {
			self::test_token($client_id, $client_secret);
			self::update_options($client_id, $client_secret, $region, $profile_type, $profile_code);

			return TemplateHelpers::notification('success', __('API credentials updated and working correctly', 'ratemyagent-official'));
		} catch (Exception $e) {
			RmaLogger::exception($e, 'Failed to update API credentials');
			return TemplateHelpers::notification('error', RmaLogger::get_safe_message($e->getMessage(), __('Failed to update credentials. Please check your Client ID and Secret are correct.', 'ratemyagent-official')));
		}
	}

	private static function update_options($id, $secret, $region, $profile_type, $profile_code): void
	{
		RmaOptions::set_region($region);
		RmaOptions::set_client_options($id, $secret);
		RmaOptions::set_profile_options($profile_type, $profile_code);
	}

	private static function getActions(array $actions): array
	{
		return array_filter($actions, function ($action) {
			if (!isset($_POST[$action])) {
				return false;
			}
			check_admin_referer(self::$NONCE_KEY);

			return wp_validate_boolean(sanitize_text_field(wp_unslash($_POST[$action])));
		});
	}

	private static function handle_actions(): ?string
	{
		$notification 		= null;
		$fields       		= (object) self::INPUTS;
		$available_actions 	= [$fields->update_action, $fields->test_action, $fields->reset_action];
		$actions 			=  self::getActions($available_actions);

		if (!count($actions)) {
			return null;
		}

		check_admin_referer(self::$NONCE_KEY);

		if (in_array($fields->update_action, $actions)) {
			$client_id     = self::sanitise_field($fields->client_id);
			$client_secret = self::sanitise_field($fields->client_secret);
			$region        = self::sanitise_field($fields->region);
			$profile_type  = self::sanitise_field($fields->profile_type);
			$profile_code  = self::sanitise_field($fields->profile_code);

			// Validate inputs
			$validation_result = self::validate_settings($client_id, $client_secret, $region, $profile_type, $profile_code);
			if ($validation_result !== true) {
				return TemplateHelpers::notification('error', $validation_result);
			}

			$notification = self::attempt_update($client_id, $client_secret, $region, $profile_type, $profile_code);
		}

		if (in_array($fields->test_action, $actions)) {
			$notification = self::test_credentials();
		}

		if (in_array($fields->reset_action, $actions)) {
			$notification = self::reset_credentials();
		}

		return $notification;
	}

	private static function sanitise_field(string $key): ?string
	{
		if (!isset($_POST[$key])) {
			return null;
		}
		check_admin_referer(self::$NONCE_KEY);

		return sanitize_text_field(wp_unslash($_POST[$key]));
	}

	/**
	 * Validate all settings inputs
	 *
	 * @param string|null $client_id     API client ID.
	 * @param string|null $client_secret API client secret.
	 * @param string|null $region        Region code (e.g., 'au', 'nz', 'us').
	 * @param string|null $profile_type  Profile type ('agent', 'agency', 'mortgage-broker').
	 * @param string|null $profile_code  Profile identifier code.
	 * @return true|string Returns true if valid, error message if invalid
	 */
	private static function validate_settings($client_id, $client_secret, $region, $profile_type, $profile_code)
	{
		// Validate client ID
		if (empty($client_id)) {
			RmaLogger::warning('Empty client ID submitted');
			return __('Client ID is required', 'ratemyagent-official');
		}

		if (strlen($client_id) < ValidationConstants::MIN_CLIENT_ID_LENGTH) {
			RmaLogger::warning('Client ID too short', ['length' => strlen($client_id)]);
			return sprintf(
				/* translators: %d: minimum client ID length */
				__('Client ID appears to be invalid (minimum %d characters required)', 'ratemyagent-official'),
				ValidationConstants::MIN_CLIENT_ID_LENGTH
			);
		}

		// Validate client secret
		if (empty($client_secret)) {
			RmaLogger::warning('Empty client secret submitted');
			return __('Client Secret is required', 'ratemyagent-official');
		}

		if (strlen($client_secret) < ValidationConstants::MIN_CLIENT_SECRET_LENGTH) {
			RmaLogger::warning('Client secret too short', ['length' => strlen($client_secret)]);
			return sprintf(
				/* translators: %d: minimum client secret length */
				__('Client Secret appears to be invalid (minimum %d characters required)', 'ratemyagent-official'),
				ValidationConstants::MIN_CLIENT_SECRET_LENGTH
			);
		}

		// Validate region
		$allowed_regions = ['AU', 'NZ', 'US'];
		if (empty($region) || !in_array($region, $allowed_regions, true)) {
			RmaLogger::warning('Invalid region submitted', ['region' => $region]);
			return __('Invalid region. Must be AU, NZ, or US', 'ratemyagent-official');
		}

		// Validate profile type
		$allowed_types = ['agent', 'agency', 'mortgage-broker'];
		if (empty($profile_type) || !in_array($profile_type, $allowed_types, true)) {
			RmaLogger::warning('Invalid profile type submitted', ['profile_type' => $profile_type]);
			return __('Invalid profile type', 'ratemyagent-official');
		}

		// Validate profile code
		if (empty($profile_code)) {
			RmaLogger::warning('Empty profile code submitted');
			return __('Profile code is required', 'ratemyagent-official');
		}

		// Profile code should be lowercase alphanumeric
		if (!preg_match('/^[a-z0-9]+$/i', $profile_code)) {
			RmaLogger::warning('Invalid profile code format', ['profile_code' => $profile_code]);
			return __('Profile code must contain only letters and numbers', 'ratemyagent-official');
		}

		if (strlen($profile_code) < ValidationConstants::MIN_PROFILE_CODE_LENGTH) {
			RmaLogger::warning('Profile code too short', ['length' => strlen($profile_code)]);
			return sprintf(
				/* translators: %d: minimum profile code length */
				__('Profile code appears to be invalid (minimum %d characters required)', 'ratemyagent-official'),
				ValidationConstants::MIN_PROFILE_CODE_LENGTH
			);
		}

		return true;
	}
}
