<?php
/**
 * Optimazz admin-bar menu — quick cache actions from any page.
 *
 * @package Optimazz
 */

namespace Optimazz\Admin;

use Optimazz\Modules\Cache\Manager;
use Optimazz\Modules\Cache\Preloader;

defined( 'ABSPATH' ) || exit;

class AdminBar {

	/**
	 * Register the admin-bar node and its action handlers.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_bar_menu', array( $this, 'menu' ), 100 );
		add_action( 'admin_post_optimazz_purge', array( $this, 'do_purge' ) );
		add_action( 'admin_post_optimazz_preload', array( $this, 'do_preload' ) );
		add_action( 'admin_post_optimazz_clear_preload', array( $this, 'do_clear_preload' ) );
		// Action confirmation notices are rendered by Admin\Admin::render_notices.
	}

	/**
	 * Build the menu.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 * @return void
	 */
	public function menu( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = admin_url( 'admin.php?page=' . Admin::MENU_SLUG );

		$bar->add_node(
			array(
				'id'    => 'optimazz',
				'title' => '<span class="ab-icon dashicons dashicons-performance" style="top:2px;"></span><span class="ab-label">Optimazz</span>',
				'href'  => $settings,
			)
		);

		$items = array(
			'optimazz-settings' => array( __( 'Settings', 'optimazz' ), $settings ),
		);
		// Cache actions only where this site has a page cache (on multisite: when
		// the network admin has switched network caching on).
		if ( ! is_multisite() || \Optimazz\Core\Network::cache_enabled() ) {
			$items['optimazz-clear-preload'] = array( __( 'Clear & Preload Cache', 'optimazz' ), $this->action_url( 'optimazz_clear_preload' ) );
			$items['optimazz-preload']       = array( __( 'Preload Cache', 'optimazz' ), $this->action_url( 'optimazz_preload' ) );
			$items['optimazz-purge']         = array( __( 'Purge Cache', 'optimazz' ), $this->action_url( 'optimazz_purge' ) );
		}
		foreach ( $items as $id => $item ) {
			$bar->add_node(
				array(
					'parent' => 'optimazz',
					'id'     => $id,
					'title'  => $item[0],
					'href'   => $item[1],
				)
			);
		}

		// External help links.
		$bar->add_node(
			array(
				'parent' => 'optimazz',
				'id'     => 'optimazz-docs',
				'title'  => __( 'Documentation', 'optimazz' ),
				'href'   => 'https://wordpress.org/support/plugin/optimazz/',
				'meta'   => array( 'target' => '_blank' ),
			)
		);
	}

	/**
	 * Build a nonce-protected admin-post action URL.
	 *
	 * @param string $action Action name.
	 * @return string
	 */
	private function action_url( $action ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $action );
	}

	/**
	 * Verify the request, then return the URL to redirect back to.
	 *
	 * @param string $action Action name.
	 * @return string
	 */
	private function guard( $action ) {
		if ( ( is_multisite() && ! \Optimazz\Core\Network::cache_enabled() ) || ! current_user_can( 'manage_options' ) || ! check_admin_referer( $action ) ) {
			wp_die( esc_html__( 'Not allowed.', 'optimazz' ) );
		}
		return wp_get_referer() ? wp_get_referer() : admin_url();
	}

	/**
	 * @return void
	 */
	public function do_purge() {
		$back = $this->guard( 'optimazz_purge' );
		Manager::storage()->purge_all();
		wp_safe_redirect( add_query_arg( 'optimazz_notice', 'purged', $back ) );
		exit;
	}

	/**
	 * @return void
	 */
	public function do_preload() {
		$back = $this->guard( 'optimazz_preload' );
		// Queue async — a synchronous loopback of many URLs would time out.
		Preloader::queue_soon();
		wp_safe_redirect( add_query_arg( 'optimazz_notice', 'preloaded', $back ) );
		exit;
	}

	/**
	 * @return void
	 */
	public function do_clear_preload() {
		$back = $this->guard( 'optimazz_clear_preload' );
		Manager::storage()->purge_all();
		Preloader::queue_soon();
		wp_safe_redirect( add_query_arg( 'optimazz_notice', 'cleared', $back ) );
		exit;
	}
}
