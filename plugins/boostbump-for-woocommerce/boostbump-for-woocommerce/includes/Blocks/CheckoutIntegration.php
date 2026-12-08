<?php
/**
 * Checkout block integration: loads the bump script only where the Checkout block renders.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump\Blocks;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CheckoutIntegration
 */
class CheckoutIntegration implements IntegrationInterface {

	/**
	 * Script handle.
	 */
	const SCRIPT_HANDLE = 'boostbump-checkout-block';

	/**
	 * Integration name. Script data is available as getSetting( 'boostbump_data' ).
	 *
	 * @return string
	 */
	public function get_name() {
		return 'boostbump';
	}

	/**
	 * Register the front-end script.
	 */
	public function initialize() {
		wp_register_script(
			self::SCRIPT_HANDLE,
			BOOSTBUMP_URL . 'assets/js/bump-block.js',
			array( 'wc-blocks-checkout', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n', 'wp-plugins' ),
			BOOSTBUMP_VERSION,
			true
		);

		wp_set_script_translations( self::SCRIPT_HANDLE, 'boostbump-for-woocommerce', BOOSTBUMP_PATH . 'languages' );
	}

	/**
	 * Scripts loaded with the Checkout block on the front end.
	 *
	 * @return string[]
	 */
	public function get_script_handles() {
		return array( self::SCRIPT_HANDLE );
	}

	/**
	 * Scripts loaded in the block editor (none needed).
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Data passed to the front-end script. Called when the block renders,
	 * so this is also where the card styles are enqueued.
	 *
	 * @return array
	 */
	public function get_script_data() {
		if ( ! is_admin() ) {
			wp_enqueue_style( 'boostbump-frontend' );
		}

		return array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'boostbump_checkout_nonce' ),
		);
	}
}
