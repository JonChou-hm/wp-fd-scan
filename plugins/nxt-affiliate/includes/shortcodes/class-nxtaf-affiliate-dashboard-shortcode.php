<?php
/**
 * Affiliate dashboard shortcode registration.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_Dashboard_Shortcode
 */
class NXTAF_Affiliate_Dashboard_Shortcode {


	/**
	 * Portal controller.
	 *
	 * @var NXTAF_Portal_Controller
	 */
	protected $controller;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Portal_Controller $controller Portal controller.
	 */
	public function __construct( $controller ) {
		$this->controller = $controller;
	}

	/**
	 * Register shortcode hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'init', $this, 'register_shortcode' );
	}

	/**
	 * Register the shortcode tag.
	 *
	 * @return void
	 */
	public function register_shortcode() {
		add_shortcode( 'nxtaf_affiliate_dashboard', array( $this->controller, 'render' ) );
	}
}
