<?php

namespace Rma\Admin\SetupWizard;

defined( 'ABSPATH' ) || exit;

use Rma\DataAccess\Authorization;
use Rma\DataAccess\Exceptions\MissingCredentialsException;
use Rma\Helpers\ProfileTypes;
use Rma\Helpers\TemplateHelpers;
use Rma\Options\RmaOptions;

class SetupWizardPage
{
	private static int $step = 1;
	private static ?string $notification = null;

	private const NONCE_KEY = RMA_NONCE_KEY;

	private const MENU_SLUG = 'rma-settings-wizard';
	private const TOTAL = 3;
	private const INPUTS = [
		'region'             => 'rma-settings-region',
		'profile_code'       => 'rma-profile-code',
		'profile_type'       => 'rma-profile-type',
		'client_id'          => 'rma-client-id',
		'client_secret'      => 'rma-client-secret',
		'set_region_action'  => 'rma-wizard-set-region',
		'set_client_action'  => 'rma-wizard-set-client-details',
		'set_profile_action' => 'rma-wizard-set-profile',
	];

	public function __construct()
	{
		add_action('admin_menu', [self::class, 'add_submenu_item']);
		// We don't want this showing up in the navigation
		add_action('admin_head', [self::class, 'hide_submenu_item']);
	}

	public static function add_submenu_item()
	{
		add_submenu_page(
			'rma-settings',
			__('RateMyAgent Setup Wizard', 'ratemyagent-official'),
			__('Setup Wizard', 'ratemyagent-official'),
			'edit_pages',
			self::MENU_SLUG,
			[self::class, 'render']
		);
	}

	public static function hide_submenu_item(): void
	{
		remove_submenu_page('rma-settings', self::MENU_SLUG);
	}

	public static function render(): void
	{
		self::handle_actions();
		$path    = dirname(__FILE__) . '/partial.php';
		$fields  = (object) self::INPUTS;
		$options = RmaOptions::get_options();

		$data = [
			'options'       => $options,
			'profile_types' => ProfileTypes::get_profile_types($options->region),
			'inputs'        => $fields,
			'step'          => self::$step,
			'total'         => self::TOTAL,
			'notification'  => self::$notification,
			'nonce_key' 	=> self::NONCE_KEY,
		];

		echo wp_kses(TemplateHelpers::render_partial($path, $data), TemplateHelpers::allowed_html());
	}

	private static function getActions(array $actions): array
	{
		return array_filter($actions, function ($action) {

			if (!isset($_POST[$action])) {
				return false;
			}
			check_admin_referer(self::NONCE_KEY);
			return wp_validate_boolean(self::get_post_value($action));
		});
	}

	private static function handle_actions(): void
	{
		$fields       		= (object) self::INPUTS;
		$available_actions 	= [$fields->set_region_action, $fields->set_client_action, $fields->set_profile_action];
		$actions 			=  self::getActions($available_actions);

		if (!count($actions)) {
			return;
		}

		if (in_array($fields->set_region_action, $actions)) {
			self::update_region(self::get_post_action('region'));
			self::$step = 2;
		}

		if (in_array($fields->set_client_action, $actions)) {
			try {
				$id     = self::get_post_action('client_id');
				$secret = self::get_post_action('client_secret');
				self::update_credentials($id, $secret);
				self::$step = 3;
			} catch (\Exception $e) {
				self::$notification = \Rma\Helpers\TemplateHelpers::notification('error', __('There was an error saving. Please check your credentials.', 'ratemyagent-official'));
				self::$step = 2;
			}
		}

		if (in_array($fields->set_profile_action, $actions)) {
			$code = self::get_post_action('profile_code');
			$type = self::get_post_action('profile_type');
			self::update_profile_details($type, $code);
			RmaOptions::set_setup_complete(true);
			self::$step = 4;
		}
	}

	private static function update_region(string $region)
	{
		RmaOptions::set_region($region);
	}

	/**
	 * Update and validate API credentials
	 *
	 * @param string $id     Client ID
	 * @param string $secret Client secret
	 * @return void
	 * @throws MissingCredentialsException When credentials are invalid or authentication fails.
	 */
	private static function update_credentials(string $id, string $secret)
	{
		$auth = new Authorization();
		$auth->test_token($id, $secret);

		RmaOptions::set_client_options($id, $secret);
	}

	private static function update_profile_details($type, $code)
	{
		RmaOptions::set_profile_options($type, $code);
	}

	private static function get_post_action(string $action)
	{

		$key = self::INPUTS[$action];
		return self::get_post_value($key);
	}

	private static function get_post_value(string $key)
	{

		if (!isset($_POST[$key])) {
			return '';
		}
		check_admin_referer(self::NONCE_KEY);
		return sanitize_text_field(wp_unslash($_POST[$key]));
	}
}
