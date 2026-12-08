<?php

namespace Rma\Admin\Settings\General\AdvancedTab;

defined( 'ABSPATH' ) || exit;

use Rma\Helpers\RmaLogger;
use Rma\Helpers\TemplateHelpers;
use Rma\Helpers\ValidationConstants;
use Rma\Cache\Cache;
use Rma\Options\RmaOptions;

class AdvancedSettings
{
	private static array $INPUTS = [
		'duration'      			=> 'rma_cache_duration',
		'rating_limit'      		=> 'rma_rating_limit',
		'update_advanced_config'	=> 'update_advanced_config',
		'update_action' 			=> 'rma_admin_update_cache_settings',
		'clear_action'  			=> 'rma_admin_clear_cache',
	];

	private static string $NONCE_KEY = RMA_NONCE_KEY;

	public static function handle_tab(): string
	{
		$template      = dirname(__FILE__) . '/partial.php';
		$cache         = Cache::get_instance();
		$hasPermission = $cache->check_folder_permissions();
		$notification  = self::process_actions($cache, $hasPermission);

		$data = [
			'inputs'        	=> (object) self::$INPUTS,
			'duration'      	=> RmaOptions::get_options()->cache_duration,
			'ratingLimit'     	=> RmaOptions::get_options()->rating_limit,
			'hasPermission' 	=> $hasPermission,
			'cacheFolder'   	=> $cache->get_cache_path(),
			'notification'  	=> $notification,
			'nonce_key'			=> self::$NONCE_KEY
		];

		return wp_kses(TemplateHelpers::render_partial($template, $data), TemplateHelpers::allowed_html());
	}

	private static function getAction(array $actions): array
	{
		return array_filter($actions, function ($action) {
			if (!isset($_POST[$action])) {
				return false;
			}
			check_admin_referer(self::$NONCE_KEY);
			return wp_validate_boolean(sanitize_text_field(wp_unslash($_POST[$action])));
		});
	}

	private static function process_actions(Cache $cache, bool $hasPermission): ?string
	{
		$inputs = (object) self::$INPUTS;
		if (!$hasPermission) {
			return TemplateHelpers::notification('error', __('We could not access the cache folder', 'ratemyagent-official'), false);
		}

		$actions = self::getAction([$inputs->update_action, $inputs->update_advanced_config, $inputs->clear_action]);

		if (!count($actions)) {
			return null;
		}

		check_admin_referer(self::$NONCE_KEY);

		if (in_array($inputs->update_action, $actions) && isset($_POST[$inputs->duration])) {
			$duration = intval(wp_unslash($_POST[$inputs->duration]));
			$validation_result = self::validate_cache_duration($duration);

			if ($validation_result !== true) {
				return TemplateHelpers::notification('error', $validation_result);
			}

			self::update_cache_details($duration);
			return TemplateHelpers::notification('success', __('Cache details has updated', 'ratemyagent-official'));
		}

		if (in_array($inputs->update_advanced_config, $actions) && isset($_POST[$inputs->rating_limit])) {
			$rating_limit = intval(wp_unslash($_POST[$inputs->rating_limit]));
			$validation_result = self::validate_rating_limit($rating_limit);

			if ($validation_result !== true) {
				return TemplateHelpers::notification('error', $validation_result);
			}

			self::update_advanced_config($rating_limit);
			return TemplateHelpers::notification('success', __('Configuration has updated', 'ratemyagent-official'));
		}

		if (in_array($inputs->clear_action, $actions)) {
			$cache->clear();
			return TemplateHelpers::notification('success', __('Cache has been clear', 'ratemyagent-official'));
		}

		return null;
	}

	private static function update_advanced_config(int $rating_limit): void
	{
		RmaOptions::set_rating_limit($rating_limit);
	}

	private static function update_cache_details(int $duration): void
	{
		RmaOptions::set_cache_duration($duration);
	}

	/**
	 * Validate cache duration
	 *
	 * @param int $duration Cache duration in seconds
	 * @return true|string Returns true if valid, error message if invalid
	 */
	private static function validate_cache_duration(int $duration)
	{
		if ($duration < ValidationConstants::MIN_CACHE_DURATION) {
			RmaLogger::warning('Invalid cache duration attempted', ['duration' => $duration]);
			return __('Cache duration cannot be negative', 'ratemyagent-official');
		}

		if ($duration > ValidationConstants::MAX_CACHE_DURATION) {
			RmaLogger::warning('Cache duration too large attempted', ['duration' => $duration]);
			return sprintf(
				/* translators: %d: maximum cache duration in seconds */
				__('Cache duration cannot exceed 30 days (%d seconds)', 'ratemyagent-official'),
				ValidationConstants::MAX_CACHE_DURATION
			);
		}

		return true;
	}

	/**
	 * Validate rating limit
	 *
	 * @param int $rating_limit Minimum star rating (1-5)
	 * @return true|string Returns true if valid, error message if invalid
	 */
	private static function validate_rating_limit(int $rating_limit)
	{
		if ($rating_limit < ValidationConstants::MIN_STAR_RATING || $rating_limit > ValidationConstants::MAX_STAR_RATING) {
			RmaLogger::warning('Invalid rating limit attempted', ['rating_limit' => $rating_limit]);
			return sprintf(
				/* translators: 1: minimum rating, 2: maximum rating */
				__('Rating limit must be between %1$d and %2$d stars', 'ratemyagent-official'),
				ValidationConstants::MIN_STAR_RATING,
				ValidationConstants::MAX_STAR_RATING
			);
		}

		return true;
	}
}
