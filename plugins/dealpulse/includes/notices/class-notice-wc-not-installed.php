<?php
/**
 * WooCommerce missing notice.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Alert when WooCommerce is not active.
 */
class WPEXT_Dealpulse_Notice_WC_Not_Installed extends WPEXT_Dealpulse_Notice {

	/**
	 * @var mixed Summary.
	 */
	protected $type     = 'alert';
	/**
	 * @var mixed Summary.
	 */
	protected $priority = 5;
	/**
	 * @var mixed Summary.
	 */
	protected $group    = 'woocommerce';

	/**
	 * Summary.
	 * @return string
	 */
	public function get_id() {
		return 'wc_not_installed';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_title() {
		return __( 'WooCommerce required', 'dealpulse' );
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_message() {
		return __( 'WooCommerce is required. Please install and activate it to use deal pricing features.', 'dealpulse' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public function condition() {
		return ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' );
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_actions() {
		return array(
			array(
				'text'    => __( 'Go to Plugins', 'dealpulse' ),
				'type'    => 'link',
				'url'     => admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ),
				'variant' => 'primary',
			),
			array(
				'text'    => __( 'Open Tools', 'dealpulse' ),
				'type'    => 'link',
				'route'   => '/tools',
				'url'     => wpext_dealpulse_tools_admin_url(),
				'variant' => 'secondary',
			),
		);
	}
}
