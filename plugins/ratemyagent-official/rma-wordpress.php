<?php

/**
 * Plugin Name: RateMyAgent Official
 * Plugin URI: https://wordpress-widget.ratemyagent.com/
 * Description: Tools for bringing RateMyAgent into your WordPress
 * Author: RateMyAgent
 * Author URI: https://www.ratemyagent.com
 * Version: 1.8.2
 * Requires PHP: 8.2
 * Requires at least: 6.7.3
 * Text Domain: ratemyagent-official
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package ratemyagent-official
 */

use Rma\Admin\AdminLoader;
use Rma\Blocks\BlocksLoader;
use Rma\Cache\Cache;
use Rma\Helpers\ValidationConstants;
use Rma\InternalApi\InternalApiLoader;
use Rma\Options\RmaOptions;
use Rma\StaticAssets\RmaStaticAssets;

global $wp_filesystem;

define('RMA_PLUGIN_VERSION', '1.8.2');
define('RMA_NONCE_KEY', 'rma_official_nonce');
define('RMA_TEXT_DOMAIN', 'ratemyagent-official');

defined('ABSPATH') || exit;

require_once plugin_dir_path(__FILE__) . 'vendor/autoload.php';

// Register activation hook to clear cache when plugin is activated/updated
register_activation_hook(__FILE__, [RmaWordpressPlugin::class, 'on_activation']);

class RmaWordpressPlugin
{
	const NOTIFICATION_TRANSIENT = 'rma-plugin-installation-message';

	/**
	 * Runs on plugin activation
	 * Clears cache and stores plugin version for upgrade detection
	 */
	public static function on_activation(): void
	{
		// Initialize WP_Filesystem
		if (!function_exists('WP_Filesystem')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;

		// Clear cache on activation without instantiating Cache class
		$cache_dir = plugin_dir_path(__FILE__) . 'cache/data/';
		if ($wp_filesystem->exists($cache_dir)) {
			self::recursive_delete($cache_dir, $wp_filesystem);
		}

		// Store plugin version for cache invalidation on future updates
		update_option('rma_cache_plugin_version', RMA_PLUGIN_VERSION);
		update_option('rma_plugin_db_version', RMA_PLUGIN_VERSION);
	}

	/**
	 * Recursively delete a directory and its contents using WP_Filesystem
	 *
	 * @param string $dir Directory path to delete
	 * @param WP_Filesystem_Base $wp_filesystem WordPress filesystem instance
	 */
	private static function recursive_delete(string $dir, $wp_filesystem): void
	{
		if (!$wp_filesystem->is_dir($dir)) {
			return;
		}

		$files = $wp_filesystem->dirlist($dir);
		if (is_array($files)) {
			foreach ($files as $file) {
				$path = trailingslashit($dir) . $file['name'];
				if ('d' === $file['type']) {
					self::recursive_delete($path, $wp_filesystem);
				} else {
					$wp_filesystem->delete($path);
				}
			}
		}
		$wp_filesystem->rmdir($dir);
	}

	public function __construct()
	{
		$this->register_translations();

		RmaOptions::setup_options();
		RmaStaticAssets::register_static();

		new BlocksLoader();

		new InternalApiLoader();

		$this->add_block_category();

		if (is_admin()) {


			if (! function_exists('WP_Filesystem')) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}

			WP_Filesystem();


			$this->load_admin_functionality();
		}
	}

	private function register_translations(): void
	{
		add_action('init', [self::class, 'plugin_load_textdomain']);
	}

	private function add_block_category(): void
	{
		add_filter('block_categories_all', [self::class, 'add_rma_category'], 10, 2);
	}

	private function load_admin_functionality(): void
	{
		new AdminLoader();
		add_filter(
			'plugin_action_links_' . basename(dirname(__FILE__)) . '/rma-wordpress.php',
			[self::class, 'add_settings_link_to_plugin_page']
		);
	}


	static function plugin_load_textdomain(): void
	{
		// WordPress.org automatically loads translations for plugins since WP 4.6
		// No need to call load_plugin_textdomain() for plugins hosted on WordPress.org
	}

	static function add_settings_link_to_plugin_page($links): array
	{
		$url = esc_url(wp_nonce_url(add_query_arg('page', 'rma-settings', get_admin_url() . 'admin.php'), RMA_NONCE_KEY));
		$settings_link = "<a href='$url'>" . __('Settings', 'ratemyagent-official') . '</a>';
		$links[] = $settings_link;

		return $links;
	}

	public static function add_rma_category($block_categories, $block_editor_context)
	{
		if (!empty($block_editor_context->post)) {
			// Insert RateMyAgent category at position 3 (not first, not last)
			array_splice(
				$block_categories,
				ValidationConstants::BLOCK_CATEGORY_POSITION,
				0,
				[
					[
						'slug' => 'ratemyagent',
						'title' => __('RateMyAgent', 'ratemyagent-official'),
						'icon' => null,
					]
				]
			);
		}

		return $block_categories;
	}
}

new RmaWordpressPlugin();
