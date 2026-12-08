<?php
/**
 * Site status routes: robots.txt and caching.
 *
 * @package Nabitrix
 */

namespace Nabitrix\Rest;

use Nabitrix\Bot_Registry;
use Nabitrix\Cache_Detector;
use Nabitrix\Cache_Probe;
use Nabitrix\Robots_Parser;
use Nabitrix\Robots_Reader;
use Nabitrix\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * GET /robots, GET /cache, POST /cache/probe. Administrators only. Nothing here changes any setting.
 */
final class Status_Controller extends Admin_Controller {

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$routes = array(
			'/robots'      => array( \WP_REST_Server::READABLE, 'robots' ),
			'/cache'       => array( \WP_REST_Server::READABLE, 'cache' ),
			'/cache/probe' => array( \WP_REST_Server::CREATABLE, 'probe' ),
		);

		foreach ( $routes as $route => $definition ) {
			register_rest_route(
				self::REST_NAMESPACE,
				$route,
				array(
					'methods'             => $definition[0],
					'callback'            => array( $this, $definition[1] ),
					'permission_callback' => array( $this, 'can_manage' ),
				)
			);
		}
	}

	/**
	 * GET /robots: how each known AI crawler is treated by the current robots.txt (read only).
	 *
	 * @return \WP_REST_Response
	 */
	public function robots() {
		$robots = Robots_Reader::read();
		$groups = Robots_Parser::parse( $robots['text'] );
		$bots   = array();

		foreach ( Bot_Registry::all() as $bot ) {
			$result = Robots_Parser::status_for( $bot['token'], $groups );
			$bots[] = array(
				'id'     => $bot['id'],
				'name'   => $bot['name'],
				'vendor' => $bot['vendor'] ?? '',
				'class'  => $bot['class'],
				'status' => $result['status'],
				'via'    => $result['via'],
			);
		}

		return rest_ensure_response(
			array(
				'source'      => $robots['source'],
				'blog_public' => $robots['blog_public'],
				'bots'        => $bots,
			)
		);
	}

	/**
	 * GET /cache: detected cache plugins and how referrals are being counted.
	 *
	 * @return \WP_REST_Response
	 */
	public function cache() {
		$detected = array();
		foreach ( Cache_Detector::detect() as $id => $label ) {
			$detected[] = array(
				'id'    => $id,
				'label' => $label,
			);
		}

		$settings = Settings::get();

		return rest_ensure_response(
			array(
				'detected'      => $detected,
				'setting'       => $settings['referral_mode'],
				'referral_mode' => Cache_Detector::effective_referral_mode( $settings ),
			)
		);
	}

	/**
	 * POST /cache/probe: one request to the site's own home page, reporting cache headers.
	 *
	 * @return \WP_REST_Response
	 */
	public function probe() {
		return rest_ensure_response( Cache_Probe::run() );
	}
}
