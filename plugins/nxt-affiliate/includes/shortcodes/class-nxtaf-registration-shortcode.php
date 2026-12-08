<?php
/**
 * Registration shortcode registration.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Registration_Shortcode
 */
class NXTAF_Registration_Shortcode {


	/**
	 * Registration controller.
	 *
	 * @var NXTAF_Registration_Controller
	 */
	protected $controller;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Registration_Controller $controller Registration controller.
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
		add_shortcode( 'nxt_affiliate_registration', array( $this->controller, 'render' ) );
	}
}
