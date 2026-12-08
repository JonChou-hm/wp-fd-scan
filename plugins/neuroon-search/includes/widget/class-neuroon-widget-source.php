<?php

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Widget_Source
{

	const CHANNEL_RELEASE = 'release';
	const CHANNEL_DEV = 'dev';
	const RELEASE_CDN_BASE = 'https://cdn.neuroon.ai/widget@';
	const DEV_CDN_HOST = 'https://dev-cdn.neuroon.ai';
	const FALLBACK_VERSION = '0.1.20';

	public static function current()
	{
		return self::resolve(self::read_settings());
	}

	public static function serves_product_families()
	{
		$settings = self::read_settings();
		$min_version = defined('NEUROON_FAMILIES_MIN_WIDGET_VERSION') ? NEUROON_FAMILIES_MIN_WIDGET_VERSION : '999.0.0';

		return (bool) apply_filters(
			'neuroon_serves_product_families',
			self::option_families_served_for($settings['channel'], $settings['release_version'], $min_version)
		);
	}

	public static function option_families_served_for($channel, $version, $min_version)
	{
		if (self::CHANNEL_DEV === $channel) {
			return true;
		}

		return '' !== (string) $version && version_compare((string) $version, (string) $min_version, '>=');
	}

	public static function resolve(array $settings)
	{
		$is_dev_channel = self::CHANNEL_DEV === $settings['channel'] && 'production' !== $settings['environment'];

		if ($is_dev_channel) {
			$dev_version = $settings['dev_version'];
			$is_pinned = '' !== $dev_version;
			$cdn_base_url = $is_pinned ? self::DEV_CDN_HOST . '/widget@' . $dev_version : self::DEV_CDN_HOST;

			return self::build(
				self::CHANNEL_DEV,
				$dev_version,
				$cdn_base_url,
				$is_pinned ? $settings['dev_sri'] : ''
			);
		}

		$release_version = $settings['release_version'];
		$cdn_base_url = null !== $settings['release_cdn_url']
			? $settings['release_cdn_url']
			: self::RELEASE_CDN_BASE . ('' !== $release_version ? $release_version : self::FALLBACK_VERSION);

		return self::build(self::CHANNEL_RELEASE, $release_version, $cdn_base_url, $settings['release_sri']);
	}

	private static function build($channel, $version, $cdn_base_url, $sri)
	{
		$cdn_base_url = apply_filters('neuroon_widget_cdn_url', $cdn_base_url);

		return array(
			'channel'      => $channel,
			'version'      => $version,
			'cdn_base_url' => $cdn_base_url,
			'script_url'   => apply_filters('neuroon_widget_script_url', $cdn_base_url . '/widget.js'),
			'sri'          => $sri,
		);
	}

	private static function read_settings()
	{
		return array(
			'channel'         => defined('NEUROON_WIDGET_CHANNEL') ? NEUROON_WIDGET_CHANNEL : self::CHANNEL_RELEASE,
			'environment'     => wp_get_environment_type(),
			'release_version' => defined('NEUROON_WIDGET_VERSION') ? NEUROON_WIDGET_VERSION : '',
			'release_cdn_url' => defined('NEUROON_WIDGET_CDN_URL') ? NEUROON_WIDGET_CDN_URL : null,
			'release_sri'     => defined('NEUROON_WIDGET_SRI_HASH') ? NEUROON_WIDGET_SRI_HASH : '',
			'dev_version'     => defined('NEUROON_WIDGET_DEV_VERSION') ? NEUROON_WIDGET_DEV_VERSION : '',
			'dev_sri'         => defined('NEUROON_WIDGET_DEV_SRI') ? NEUROON_WIDGET_DEV_SRI : '',
		);
	}
}
