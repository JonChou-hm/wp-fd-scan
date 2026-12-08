<?php

namespace Rma\Options;

use Rma\Options\Dtos\ClientOptions;
use Rma\Options\Dtos\Options;
use Rma\Options\Dtos\ProfileOptions;
use Rma\Options\Dtos\ReviewThemeOptions;
use Rma\Options\Exceptions\OptionNotFoundException;

/**
 * Singleton manager for RateMyAgent plugin options
 *
 * Provides static methods for getting and setting plugin configuration including
 * client credentials, profile settings, cache configuration, and theme options.
 *
 * @package Rma\Options
 * @since 1.0.0
 */
class RmaOptions
{

	private static $instance;

	private const OPTION_KEY = 'rma-plugin-settings';

	/**
	 * Initialize plugin options in WordPress database
	 *
	 * Creates the options entry with default values if it doesn't exist.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function setup_options(): void
	{
		add_option(self::OPTION_KEY, json_encode(new Options()));
	}

	/**
	 * Check if plugin has been configured with required settings
	 *
	 * @return bool True if region is set (indicating configuration is complete)
	 * @since 1.0.0
	 */
	public static function is_setup(): bool
	{
		return isset(self::get_options()->region);
	}

	/**
	 * Retrieve plugin options (singleton pattern)
	 *
	 * Loads options from WordPress database on first call, then returns cached instance.
	 *
	 * @return Options The plugin options object
	 * @since 1.0.0
	 */
	public static function get_options(): Options
	{
		if (self::$instance === null) {
			$options        = json_decode(get_option(self::OPTION_KEY), true);
			self::$instance = new Options($options);
		}

		return self::$instance;
	}

	/**
	 * Update profile configuration
	 *
	 * @param string $type Profile type ('agent', 'agency', or 'mortgage-broker')
	 * @param string $code Unique profile identifier code
	 * @return void
	 * @since 1.0.0
	 */
	public static function set_profile_options(string $type, string $code): void
	{
		$options          = self::get_options();
		$options->profile = new ProfileOptions(compact('type', 'code'));
		self::update($options);
	}

	/**
	 * Update API client credentials
	 *
	 * @param string $id     Client ID from RateMyAgent developer portal
	 * @param string $secret Client secret from RateMyAgent developer portal
	 * @return void
	 * @since 1.0.0
	 */
	public static function set_client_options(string $id, string $secret): void
	{
		$options         = self::get_options();
		$options->client = new ClientOptions(compact('id', 'secret'));
		self::update($options);
	}

	/**
	 * Update regional configuration
	 *
	 * @param string $value Region code ('AU', 'NZ', or 'US')
	 * @return void
	 * @since 1.0.0
	 */
	public static function set_region(string $value): void
	{
		$options         = self::get_options();
		$options->region = $value;
		self::update($options);
	}

	/**
	 * Update minimum star rating filter
	 *
	 * @param int $value Minimum star rating (1-5)
	 * @return void
	 * @since 1.0.0
	 */
	public static function set_rating_limit(int $value): void
	{
		$options        		= self::get_options();
		$options->rating_limit 	= $value;
		self::update($options);
	}

	/**
	 * Update cache duration
	 *
	 * @param int $value Cache duration in seconds
	 * @return void
	 * @since 1.0.0
	 */
	public static function set_cache_duration(int $value): void
	{
		$options                 = self::get_options();
		$options->cache_duration = $value;
		self::update($options);
	}

	/**
	 * Update review display theme colors
	 *
	 * @param array $theme Array of color values (star, text_primary, text_secondary, bg, pagination)
	 * @return void
	 * @since 1.0.0
	 */
	public static function set_review_theme(array $theme): void
	{
		$options               = self::get_options();
		$options->review_theme = new ReviewThemeOptions($theme);
		self::update($options);
	}

	/**
	 * Update setup completion status
	 *
	 * @param bool $complete Whether plugin setup is complete
	 * @return void
	 * @since 1.0.0
	 */
	public static function set_setup_complete(bool $complete): void
	{
		$options                 = self::get_options();
		$options->setup_complete = $complete;
		self::update($options);
	}

	/**
	 * Reset all options to defaults
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function reset(): void
	{
		$options = self::$instance = new Options();
		self::update($options);
	}

	/**
	 * Persist options to WordPress database
	 *
	 * Updates both the database and the in-memory cache.
	 *
	 * @param Options $options The options object to save
	 * @return void
	 * @since 1.0.0
	 */
	public static function update(Options $options): void
	{
		update_option(self::OPTION_KEY, json_encode($options));
		self::$instance = $options;
	}
}
