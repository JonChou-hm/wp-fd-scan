<?php

declare(strict_types=1);

if (!defined('ABSPATH')) die;

/**
 * Handles plugin activation checks and requirements
 * 
 * @since      1.0.0
 * @package    LogicHop
 * @subpackage LogicHop/includes
 */
class LogicHop_Activate {

	/**
	 * Minimum required versions and dependencies
	 */
	private const REQUIREMENTS = [
		'php' => '7.4', // Updated to support modern PHP features
		'wp'  => '5.0',
		'extensions' => [
			'json',
			'curl',
			'mbstring'
		]
	];

	/**
	 * Activation Routine
	 *
	 * Checks PHP & WordPress versions and other requirements
	 * before activating the plugin.
	 *
	 * @since    1.0.0
	 * @return   void
	 * @throws   Exception If activation requirements are not met
	 */
	public static function activate(): void {
		global $wp_version;

		try {
			self::check_wordpress_version($wp_version);
			self::check_php_version();
			self::verify_dependencies();
			self::initialize_plugin_data();

		} catch (Exception $e) {
			self::deactivate_with_error($e->getMessage());
		}
	}

	/**
	 * Check WordPress version requirement
	 * 
	 * @param string $wp_version Current WordPress version
	 * @throws Exception If WordPress version is incompatible
	 */
	private static function check_wordpress_version(string $wp_version): void {
		if (version_compare($wp_version, self::REQUIREMENTS['wp'], '<')) {
			throw new Exception(
				sprintf(
					'<h1>%s</h1><p>%s</p><a href="%s">%s</a>',
					esc_html__('Important: Incompatible WordPress Version', 'logichop'),
					sprintf(
						esc_html__('This plugin requires WordPress version %s or higher. Your WordPress version is %s.', 'logichop'),
						esc_html(self::REQUIREMENTS['wp']),
						esc_html($wp_version)
					),
					esc_url(admin_url('plugins.php')),
					esc_html__('Back to Plugins', 'logichop')
				)
			);
		}
	}

	/**
	 * Check PHP version requirement
	 * 
	 * @throws Exception If PHP version is incompatible
	 */
	private static function check_php_version(): void {
		if (version_compare(PHP_VERSION, self::REQUIREMENTS['php'], '<')) {
			throw new Exception(
				sprintf(
					'<h1>%s</h1><p>%s</p><a href="%s">%s</a>',
					esc_html__('Important: Incompatible PHP Version', 'logichop'),
					sprintf(
						esc_html__('This plugin requires PHP version %s or higher. Your PHP version is %s.', 'logichop'),
						esc_html(self::REQUIREMENTS['php']),
						esc_html(PHP_VERSION)
					),
					esc_url(admin_url('plugins.php')),
					esc_html__('Back to Plugins', 'logichop')
				)
			);
		}
	}

	/**
	 * Verify required dependencies and extensions
	 * 
	 * @throws Exception If required dependencies are missing
	 */
	private static function verify_dependencies(): void {
		foreach (self::REQUIREMENTS['extensions'] as $ext) {
			if (!extension_loaded($ext)) {
				throw new Exception(
					sprintf(
						esc_html__('Required PHP extension missing: %s', 'logichop'),
						esc_html($ext)
					)
				);
			}
		}
	}

	/**
	 * Initialize plugin data and options
	 */
	private static function initialize_plugin_data(): void {
		// Set activation flag
		update_option('logichop_activated', true);

		// Initialize plugin options with defaults if they don't exist
		if (!get_option('logichop-settings')) {
			add_option('logichop-settings', [
				'debug_mode' => false,
				'cache_enabled' => true,
				// Add other default settings here
			]);
		}

		// Clear any existing transients
		self::clear_plugin_transients();

		// Trigger activation hook for other components
		do_action('logichop_after_activation');
	}

	/**
	 * Clear plugin-specific transients
	 */
	private static function clear_plugin_transients(): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like('_transient_logichop_') . '%',
				$wpdb->esc_like('_transient_timeout_logichop_') . '%'
			)
		);
	}

	/**
	 * Deactivate plugin with error message
	 * 
	 * @param string $message Error message to display
	 */
	private static function deactivate_with_error(string $message): void {
		require_once(ABSPATH . 'wp-admin/includes/plugin.php');
		deactivate_plugins(plugin_basename(__FILE__));
		wp_die(wp_kses_post($message), '', ['back_link' => true]);
	}
}
