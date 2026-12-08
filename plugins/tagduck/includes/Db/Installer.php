<?php
/**
 * Runs the schema on activation, new sites, lazily on updates, and on site removal.
 *
 * @package TagDuck
 */

namespace TagDuck\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Multisite aware wiring around Schema.
 */
class Installer {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_initialize_site', array( $this, 'on_initialize_site' ), 20 );
		add_action( 'wp_uninitialize_site', array( $this, 'on_uninitialize_site' ) );
		// Early on every request type (admin, cron, Action Scheduler runner), so workers never meet an old table.
		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ), 5 );
	}

	/**
	 * Activation hook (single site, or network-wide: every existing site).
	 *
	 * @param bool $network_wide Whether activated for the whole network.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				Schema::install();
				restore_current_blog();
			}
			return;
		}

		Schema::install();
	}

	/**
	 * A new sub-site was created. The table is only installed when the plugin is
	 * network-active; a plugin active on selected sites installs lazily via
	 * maybe_upgrade() on plugins_loaded.
	 *
	 * @param \WP_Site $site New site.
	 * @return void
	 */
	public function on_initialize_site( $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( TAGDUCK_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		Schema::install();
		restore_current_blog();
	}

	/**
	 * A sub-site is being deleted: its custom table is not dropped by core.
	 * Dropping is always safe (IF EXISTS), whatever the activation scope.
	 *
	 * @param \WP_Site $site Site being removed.
	 * @return void
	 */
	public function on_uninitialize_site( $site ): void {
		switch_to_blog( (int) $site->blog_id );
		Schema::drop();
		restore_current_blog();
	}

	/**
	 * Lazy check (plugin updates, sites created without the hook).
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		Schema::upgrade_if_needed();
	}
}
