<?php
/**
 * Block checkout script that pre-fills the company invoice fields from the EIK.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

final class CompanyBlocksIntegration implements IntegrationInterface {

	public function get_name() {
		return 'bulcom-company';
	}

	public function initialize() {
		wp_register_script( 'bulcom-company-blocks', BULCOMMERCE_URL . 'assets/js/company-blocks.js', array( 'wp-data', 'wp-api-fetch', 'wp-url', 'wc-blocks-data-store', 'wc-settings' ), BULCOMMERCE_VERSION, true );
	}

	public function get_script_handles() {
		return array( 'bulcom-company-blocks' );
	}

	public function get_editor_script_handles() {
		return array();
	}

	public function get_script_data() {
		return array(
			'endpoint' => rest_url( 'bulcom/v1/company' ),
			'nonce'    => \BulCommerce\Company\CompanyLookupController::nonce(),
			'ids'      => BlocksCompanyFields::IDS,
			'i18n'     => BlocksCompanyFields::strings(),
			'euVat'    => \BulCommerce\Vat\EuVatRegime::enabled(),
		);
	}
}
