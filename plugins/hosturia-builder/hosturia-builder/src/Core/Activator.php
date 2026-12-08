<?php
/**
 * Plugin activation.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

use Hosturia\Builder\Data\SchemaManager;
use Hosturia\Builder\Data\SettingsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables, default settings, capabilities and the protected uploads folder.
 * On a network activation every site is set up.
 */
final class Activator {

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}

		self::activate_site();
	}

	/**
	 * A site created after a network activation: set it up like the others.
	 *
	 * @param \WP_Site $site New site.
	 */
	public static function new_site( \WP_Site $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( HOSTURIA_BUILDER_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::activate_site();
		restore_current_blog();
	}

	/**
	 * Set up the current site.
	 */
	private static function activate_site(): void {
		( new SchemaManager() )->install();
		( new SettingsRepository() )->install();
		( new Capabilities() )->add();

		$uploads = new UploadsDirectory();
		$uploads->ensure( UploadsDirectory::CSS );
	}
}
