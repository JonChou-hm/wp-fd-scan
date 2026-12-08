<?php
/**
 * REST endpoints for Network Admin → Optimazz (multisite, super admins only).
 *
 * @package Optimazz
 */

namespace Optimazz\Admin;

use Optimazz\Core\Network;
use Optimazz\Modules\Cache\Dropin;
use Optimazz\Modules\Cache\Manager;
use Optimazz\Modules\Cache\Preloader;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

class NetworkRestController {

	/**
	 * @return void
	 */
	public function register() {
		if ( is_multisite() ) {
			add_action( 'rest_api_init', array( $this, 'routes' ) );
		}
	}

	/**
	 * @return void
	 */
	public function routes() {
		$routes = array(
			'/network'          => array( 'GET', 'overview' ),
			'/network/settings' => array( 'POST', 'save_settings' ),
			'/network/purge'    => array( 'POST', 'purge' ),
			'/network/preload'  => array( 'POST', 'preload' ),
			'/network/preload-batch' => array( 'POST', 'preload_batch' ),
			'/network/takeover' => array( 'POST', 'takeover' ),
		);
		foreach ( $routes as $route => $def ) {
			register_rest_route(
				RestController::NAMESPACE,
				$route,
				array(
					'methods'             => $def[0],
					'callback'            => array( $this, $def[1] ),
					'permission_callback' => array( $this, 'can_manage_network' ),
				)
			);
		}
	}

	/**
	 * Only super admins (network options) may change network caching.
	 *
	 * @return bool
	 */
	public function can_manage_network() {
		return is_multisite() && current_user_can( 'manage_network_options' );
	}

	/**
	 * Network settings, sites and cache health.
	 *
	 * @return WP_REST_Response
	 */
	public function overview() {
		return new WP_REST_Response( $this->payload(), 200 );
	}

	/**
	 * Save the network page-cache settings and apply them.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function save_settings( WP_REST_Request $request ) {
		$in = $request->get_param( 'settings' );
		Network::update( is_array( $in ) ? $in : array() );
		return new WP_REST_Response( $this->payload(), 200 );
	}

	/**
	 * Purge one site's cache (site_id) or the whole network's (no site_id).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function purge( WP_REST_Request $request ) {
		Network::purge_sites( (int) $request->get_param( 'site_id' ), (bool) $request->get_param( 'preload' ) );
		return new WP_REST_Response( $this->payload(), 200 );
	}

	/**
	 * Start a background preload of one site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function preload( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'site_id' );
		if ( ! Network::cache_enabled() || ! Network::is_cached_site( $id ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Page caching is off for this site.', 'optimazz' ) ), 400 );
		}
		switch_to_blog( $id );
		Preloader::queue_soon();
		restore_current_blog();
		return new WP_REST_Response( $this->payload(), 200 );
	}

	/**
	 * Warm one step of a site's pages, for the live progress panel on the
	 * Network screen (same result shape as the site's own /cache/preload).
	 *
	 * @param WP_REST_Request $request Request (site_id, offset).
	 * @return WP_REST_Response
	 */
	public function preload_batch( WP_REST_Request $request ) {
		$id     = (int) $request->get_param( 'site_id' );
		$offset = max( 0, (int) $request->get_param( 'offset' ) );
		if ( ! Network::cache_enabled() || ! Network::is_cached_site( $id ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Page caching is off for this site.', 'optimazz' ) ), 400 );
		}
		Network::switch_to( $id ); // With this site's own link rules, so its page list is right.
		// Up to 4 pages per step; warm_batch() stops starting new ones after ~5s
		// so each request stays short.
		$result                = Preloader::warm_batch( $offset, 4 );
		$result['next_offset'] = $offset + (int) $result['processed'];
		$result['stats']       = Manager::storage()->stats();
		Network::restore();
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Replace another plugin's advanced-cache.php with Optimazz's.
	 *
	 * @return WP_REST_Response
	 */
	public function takeover() {
		if ( ! in_array( true, wp_list_pluck( Network::sites(), 'active' ), true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Optimazz is not active on any site yet. Network-activate it (or activate it on a site) first.', 'optimazz' ) ), 400 );
		}
		Network::with_shared_writes( array( Dropin::class, 'take_over' ) );
		// Taking over means using Optimazz's cache: make sure it is on, or the
		// sync below would remove the drop-in again and nothing would cache.
		if ( ! Network::cache_enabled() ) {
			Network::save( array_merge( Network::settings(), array( 'enabled' => true ) ) ); // Saves and syncs.
		} else {
			Network::sync();
		}
		return new WP_REST_Response( $this->payload(), 200 );
	}

	/**
	 * @return array
	 */
	private function payload() {
		$on    = Network::cache_enabled();
		$sites = array();
		foreach ( Network::sites() as $site ) {
			switch_to_blog( $site['id'] );
			// Walking a site's cache folder costs time — only while caching is on.
			$stats   = ( $on && $site['active'] ) ? Manager::storage()->stats() : array( 'pages' => 0, 'bytes' => 0 );
			$sites[] = array(
				'id'        => $site['id'],
				'name'      => (string) get_bloginfo( 'name' ),
				'url'       => home_url( '/' ),
				'admin_url' => admin_url( 'admin.php?page=' . Admin::MENU_SLUG ),
				'active'    => $site['active'],
				'pages'     => isset( $stats['pages'] ) ? (int) $stats['pages'] : 0,
				'bytes'     => isset( $stats['bytes'] ) ? (int) $stats['bytes'] : 0,
			);
			restore_current_blog();
		}
		$health = Dropin::health();
		return array(
			'settings'       => Network::settings(),
			'sites'          => $sites,
			'network_active' => Network::network_active(),
			'health'         => array(
				'dropin_ours'       => ! empty( $health['dropin_ours'] ),
				'conflict'          => ! empty( $health['conflict'] ),
				'conflict_name'     => (string) $health['conflict_name'],
				'wp_cache'          => ! empty( $health['wp_cache'] ),
				'wpconfig_writable' => ! empty( $health['wpconfig_writable'] ),
				'content_writable'  => ! empty( $health['content_writable'] ),
			),
		);
	}
}
