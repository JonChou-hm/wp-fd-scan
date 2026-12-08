<?php
/**
 * Frontend bootstrap.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Frontend
 */
class NXTAF_Frontend {


	/**
	 * Registration shortcode manager.
	 *
	 * @var NXTAF_Registration_Shortcode
	 */
	protected $registration_shortcode;

	/**
	 * Affiliate dashboard shortcode manager.
	 *
	 * @var NXTAF_Affiliate_Dashboard_Shortcode
	 */
	protected $dashboard_shortcode;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Registration_Service     $registration_service Registration service.
	 * @param NXTAF_Affiliate_Portal_Service $portal_service       Portal service.
	 * @param NXTAF_Assets                   $assets               Assets manager.
	 */
	public function __construct( $registration_service, $portal_service, $assets ) {
		include_once NXTAF_PATH . 'frontend/pages/registration/registration-page.php';
		include_once NXTAF_PATH . 'frontend/pages/registration/registration-controller.php';
		include_once NXTAF_PATH . 'frontend/pages/portal/portal-page.php';
		include_once NXTAF_PATH . 'frontend/pages/portal/portal-controller.php';

		$registration_controller      = new NXTAF_Registration_Controller( $registration_service, $assets );
		$portal_controller            = new NXTAF_Portal_Controller( $portal_service, $assets );
		$this->registration_shortcode = new NXTAF_Registration_Shortcode( $registration_controller );
		$this->dashboard_shortcode    = new NXTAF_Affiliate_Dashboard_Shortcode( $portal_controller );
	}

	/**
	 * Register frontend hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$this->registration_shortcode->register( $loader );
		$this->dashboard_shortcode->register( $loader );
	}
}
