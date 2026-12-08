<?php
/**
 * Basil administration shortcuts and project links.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Admin;

use WP_Admin_Bar;

/**
 * Adds discoverable, capability-aware navigation without remote requests.
 */
final class AdminLinks {

	private const DASHBOARD_URL = 'admin.php?page=basil';
	private const WEBSITE_URL   = 'https://basilcache.com/';

	/**
	 * Register plugin-row and toolbar integrations.
	 */
	public function register(): void {
		if ( ! defined( 'BASIL_CACHE_FILE' ) ) {
			return;
		}

		add_filter(
			'plugin_action_links_' . plugin_basename( BASIL_CACHE_FILE ),
			array( $this, 'plugin_action_links' )
		);
		add_action( 'admin_bar_menu', array( $this, 'add_toolbar_link' ), 80 );
	}

	/**
	 * Add Dashboard and website shortcuts to Basil's plugin row.
	 *
	 * @param array<string, string> $links Existing plugin actions.
	 * @return array<string, string>
	 */
	public function plugin_action_links( array $links ): array {
		$custom = array(
			'basil_cache_dashboard' => '<a href="'
				. esc_url( admin_url( self::DASHBOARD_URL ) )
				. '">' . esc_html__( 'Dashboard', 'basil' ) . '</a>',
			'basil_cache_website'   => '<a href="'
				. esc_url( self::WEBSITE_URL )
				. '">' . esc_html__( 'Website', 'basil' ) . '</a>',
		);

		return array_merge( $custom, $links );
	}

	/**
	 * Add an administrator-only Basil shortcut to the WordPress toolbar.
	 *
	 * @param WP_Admin_Bar $admin_bar Current toolbar instance.
	 */
	public function add_toolbar_link( WP_Admin_Bar $admin_bar ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'    => 'basil-cache-dashboard',
				'title' => esc_html__( 'Basil Cache', 'basil' ),
				'href'  => esc_url( admin_url( self::DASHBOARD_URL ) ),
			)
		);
	}
}
