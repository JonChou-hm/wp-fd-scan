<?php
/**
 * WooCommerce-backed tax persistence.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Tax;

use RuntimeException;
use WC_REST_Taxes_Controller;
use WC_Tax;
use WP_REST_Request;

final class WooCommerceTaxRateRepository implements TaxRateRepository {
	private ?WC_REST_Taxes_Controller $controller = null;

	public function enable_taxes(): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
	}

	public function ensure_class( string $slug, string $name ): void {
		if ( 'standard' === $slug || WC_Tax::get_tax_class_by( 'slug', $slug ) ) {
			return;
		}
		$result = WC_Tax::create_tax_class( $name, $slug );
		if ( is_wp_error( $result ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is logged by the caller, not rendered.
			throw new RuntimeException( $result->get_error_message() );
		}
	}

	public function save_rate( ?int $managed_id, array $definition ): int {
		$existing = null !== $managed_id ? $this->get_rate( $managed_id ) : null;
		$request  = new WP_REST_Request( null === $existing ? 'POST' : 'PUT' );
		$request->set_body_params(
			array(
				'country'  => 'TR',
				'state'    => '',
				'postcode' => '',
				'city'     => '',
				'rate'     => $definition['rate'],
				'name'     => $definition['name'],
				'priority' => 1,
				'compound' => false,
				'shipping' => $definition['shipping'],
				'class'    => $definition['class'],
			)
		);
		if ( null !== $existing ) {
			$request->set_param( 'id', $managed_id );
			$response = $this->controller()->update_item( $request );
		} else {
			$response = $this->controller()->create_item( $request );
		}
		if ( is_wp_error( $response ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is logged by the caller, not rendered.
			throw new RuntimeException( $response->get_error_message() );
		}
		$data = $response->get_data();
		return (int) $data['id'];
	}

	public function delete_rate( int $managed_id ): void {
		if ( null === $this->get_rate( $managed_id ) ) {
			return;
		}
		$request = new WP_REST_Request( 'DELETE' );
		$request->set_param( 'id', $managed_id );
		$request->set_param( 'force', true );
		$response = $this->controller()->delete_item( $request );
		if ( is_wp_error( $response ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is logged by the caller, not rendered.
			throw new RuntimeException( $response->get_error_message() );
		}
	}

	/** @return array<string, mixed>|null */
	private function get_rate( int $id ): ?array {
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'id', $id );
		$response = $this->controller()->get_item( $request );
		return is_wp_error( $response ) ? null : $response->get_data();
	}

	private function controller(): WC_REST_Taxes_Controller {
		if ( null === $this->controller ) {
			$this->controller = new WC_REST_Taxes_Controller();
		}
		return $this->controller;
	}
}
