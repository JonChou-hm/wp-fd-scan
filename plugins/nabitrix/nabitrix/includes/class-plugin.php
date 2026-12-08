<?php
/**
 * Plugin wiring.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's hooks. Does no work at file-load time.
 */
final class Plugin {

	/**
	 * Cron hook that purges expired data (scheduled from FASE 4).
	 */
	const PURGE_HOOK = 'nabitrix_purge_data';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Singleton: use Plugin::instance().
	 */
	private function __construct() {}

	/**
	 * Hooks everything the plugin needs on each request.
	 *
	 * @return void
	 */
	public function run() {
		add_action( 'plugins_loaded', array( Schema::class, 'maybe_upgrade' ) );
		add_action( 'template_redirect', array( $this, 'track_request' ), 0 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_beacon' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( self::PURGE_HOOK, array( Retention::class, 'purge' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( Retention::class, 'schedule' ) );
			( new Admin\Admin_Menu() )->register();
		}
	}

	/**
	 * Logs the current request when it is an AI bot hit or an AI referral.
	 *
	 * @return void
	 */
	public function track_request() {
		Tracker::create()->maybe_track();
	}

	/**
	 * Loads the beacon script, only when AI referrals are being counted by beacon.
	 *
	 * @return void
	 */
	public function enqueue_beacon() {
		if ( is_user_logged_in() || 'beacon' !== Cache_Detector::effective_referral_mode( Settings::get() ) ) {
			return;
		}

		$allowlist = ( new Referral_Detector( Referrer_Registry::all() ) )->allowlist();

		wp_enqueue_script( 'nabitrix-beacon', NABITRIX_URL . 'assets/js/beacon.js', array(), NABITRIX_VERSION, true );
		wp_add_inline_script(
			'nabitrix-beacon',
			'window.nabitrixBeacon = ' . wp_json_encode(
				array(
					'url'   => esc_url_raw( rest_url( Rest\Beacon_Controller::REST_NAMESPACE . '/beacon' ) ),
					'hosts' => (object) $allowlist['hosts'],
					'utm'   => (object) $allowlist['utm'],
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Registers REST routes.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		foreach ( array( new Rest\Beacon_Controller(), new Rest\Stats_Controller(), new Rest\Status_Controller() ) as $controller ) {
			$controller->register_routes();
		}
	}

}
