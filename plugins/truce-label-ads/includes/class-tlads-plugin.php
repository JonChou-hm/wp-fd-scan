<?php
/**
 * Plugin orchestrator.
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TLAds_Plugin {

	/**
	 * Singleton.
	 *
	 * @var TLAds_Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return TLAds_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	protected function __construct() {
		$this->setup();
	}

	/**
	 * Wire up hooks.
	 *
	 * @return void
	 */
	protected function setup() {
		// Manual placement works everywhere.
		$shortcode = new TLAds_Shortcode();
		$shortcode->register();
		add_action( 'widgets_init', array( 'TLAds_Widget', 'register' ) );

		if ( is_admin() ) {
			$admin = new TLAds_Admin();
			$admin->register();
		} else {
			$placement = new TLAds_Placement();
			$placement->register();
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );
			add_filter( 'script_loader_tag', array( 'TLAds_Networks', 'filter_loader_tag' ), 10, 2 );
		}
	}

	/**
	 * Enqueue the (tiny) frontend stylesheet only when an ad can appear.
	 *
	 * @return void
	 */
	public function enqueue_frontend() {
		if ( ! $this->has_active_unit() ) {
			return;
		}
		wp_enqueue_style( 'truce-label-ads', TLADS_URL . 'assets/css/frontend.css', array(), TLADS_VERSION );
	}

	/**
	 * Whether at least one enabled, configured unit exists.
	 *
	 * @return bool
	 */
	protected function has_active_unit() {
		foreach ( TLAds_Settings::units() as $u ) {
			if ( ! empty( $u['enabled'] ) && TLAds_Networks::is_configured( $u ) ) {
				return true;
			}
		}
		return false;
	}
}
