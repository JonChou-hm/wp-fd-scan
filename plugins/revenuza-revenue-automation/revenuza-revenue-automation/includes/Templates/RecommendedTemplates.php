<?php
/**
 * Recommended WhatsApp Templates definitions and parameter validation guidance.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Class RecommendedTemplates
 */
final class RecommendedTemplates {

	/**
	 * Recommended templates definition list for user guidance and documentation.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_all(): array {
		$templates = array(
			'revenuza_order_confirmation' => array(
				'name'             => 'revenuza_order_confirmation',
				'title'            => __( 'Order Confirmation', 'revenuza-revenue-automation' ),
				'category'         => 'UTILITY',
				'language'         => 'en',
				'body_example'     => 'Hi {{1}}, thank you for your order #{{2}}! We are processing it now.',
				'parameter_count'  => 2,
				'parameter_map'    => array(
					1 => 'customer_name',
					2 => 'order_number',
				),
				'description'      => __( 'Sent automatically when a customer places a new WooCommerce order.', 'revenuza-revenue-automation' ),
			),
			'revenuza_order_processing'   => array(
				'name'             => 'revenuza_order_processing',
				'title'            => __( 'Order Processing', 'revenuza-revenue-automation' ),
				'category'         => 'UTILITY',
				'language'         => 'en',
				'body_example'     => 'Hi {{1}}, order #{{2}} is being packed and prepared for dispatch.',
				'parameter_count'  => 2,
				'parameter_map'    => array(
					1 => 'customer_name',
					2 => 'order_number',
				),
				'description'      => __( 'Sent when order status changes to processing.', 'revenuza-revenue-automation' ),
			),
			'revenuza_order_completed'    => array(
				'name'             => 'revenuza_order_completed',
				'title'            => __( 'Order Completed', 'revenuza-revenue-automation' ),
				'category'         => 'UTILITY',
				'language'         => 'en',
				'body_example'     => 'Hi {{1}}, your order #{{2}} has been completed. Thank you for shopping with us!',
				'parameter_count'  => 2,
				'parameter_map'    => array(
					1 => 'customer_name',
					2 => 'order_number',
				),
				'description'      => __( 'Sent when order status is marked completed.', 'revenuza-revenue-automation' ),
			),
			'revenuza_order_cancelled'    => array(
				'name'             => 'revenuza_order_cancelled',
				'title'            => __( 'Order Cancelled', 'revenuza-revenue-automation' ),
				'category'         => 'UTILITY',
				'language'         => 'en',
				'body_example'     => 'Hi {{1}}, your order #{{2}} has been cancelled.',
				'parameter_count'  => 2,
				'parameter_map'    => array(
					1 => 'customer_name',
					2 => 'order_number',
				),
				'description'      => __( 'Sent when an order is cancelled.', 'revenuza-revenue-automation' ),
			),
			'revenuza_abandoned_cart'     => array(
				'name'             => 'revenuza_abandoned_cart',
				'title'            => __( 'Abandoned Cart Recovery', 'revenuza-revenue-automation' ),
				'category'         => 'MARKETING',
				'language'         => 'en',
				'body_example'     => 'Hi {{1}}, you left items in your cart totaling {{2}}. Complete your order here: {{3}}',
				'parameter_count'  => 3,
				'parameter_map'    => array(
					1 => 'customer_name',
					2 => 'cart_total',
					3 => 'cart_url',
				),
				'description'      => __( 'Sent to recover abandoned shopping carts.', 'revenuza-revenue-automation' ),
			),
			'revenuza_payment_recovery'   => array(
				'name'             => 'revenuza_payment_recovery',
				'title'            => __( 'Payment Recovery', 'revenuza-revenue-automation' ),
				'category'         => 'UTILITY',
				'language'         => 'en',
				'body_example'     => 'Hi {{1}}, payment for order #{{2}} failed. Complete payment here: {{3}}',
				'parameter_count'  => 3,
				'parameter_map'    => array(
					1 => 'customer_name',
					2 => 'order_number',
					3 => 'payment_url',
				),
				'description'      => __( 'Sent when order payment fails or is pending.', 'revenuza-revenue-automation' ),
			),
			'revenuza_cod_verification'   => array(
				'name'             => 'revenuza_cod_verification',
				'title'            => __( 'COD Order Verification', 'revenuza-revenue-automation' ),
				'category'         => 'UTILITY',
				'language'         => 'en',
				'body_example'     => 'Hi {{1}}, please confirm your Cash-on-Delivery order #{{2}} of {{3}}.',
				'parameter_count'  => 3,
				'parameter_map'    => array(
					1 => 'customer_name',
					2 => 'order_number',
					3 => 'order_total',
				),
				'description'      => __( 'Sent to verify Cash on Delivery orders before shipping.', 'revenuza-revenue-automation' ),
			),
			'revenuza_order_shipped'      => array(
				'name'             => 'revenuza_order_shipped',
				'title'            => __( 'Order Shipped / Delivery Update', 'revenuza-revenue-automation' ),
				'category'         => 'UTILITY',
				'language'         => 'en',
				'body_example'     => 'Hi {{1}}, order #{{2}} has been shipped! Track your package here: {{3}}',
				'parameter_count'  => 3,
				'parameter_map'    => array(
					1 => 'customer_name',
					2 => 'order_number',
					3 => 'order_url',
				),
				'description'      => __( 'Sent when shipment or tracking information is updated.', 'revenuza-revenue-automation' ),
			),
		);

		/**
		 * Filter recommended templates.
		 *
		 * @param array<string, array<string, mixed>> $templates Recommended template definitions.
		 */
		return (array) apply_filters( 'revenuza_recommended_templates', $templates );
	}

	/**
	 * Validate parameters count for a template before queuing/sending.
	 * Compares the provided parameters array against the synced template definition from Meta.
	 *
	 * @param array<string, mixed> $template   Synced template record from database.
	 * @param array<string, mixed> $parameters Resolved parameter values array.
	 * @return array{valid: bool, error: string}
	 */
	public static function validate_parameters( array $template, array $parameters ): array {
		$template_name = (string) ( $template['template_name'] ?? 'Unknown' );
		$components    = is_array( $template['components'] ?? null ) ? $template['components'] : array();
		$variables     = is_array( $template['variables'] ?? null ) ? $template['variables'] : array();

		// Count required body parameters in synced Meta template component structure.
		$expected_count = 0;

		if ( ! empty( $components['BODY']['variables'] ) && is_array( $components['BODY']['variables'] ) ) {
			$expected_count = count( $components['BODY']['variables'] );
		} elseif ( ! empty( $variables ) ) {
			$expected_count = count( $variables );
		}

		// Count actual parameters supplied.
		$actual_count = count( $parameters );

		if ( $expected_count > 0 && $actual_count !== $expected_count ) {
			return array(
				'valid' => false,
				'error' => sprintf(
					/* translators: 1: Template name, 2: Expected parameter count, 3: Provided parameter count */
					__( 'Meta template "%1$s" expects %2$d parameter(s), but %3$d parameter(s) were supplied.', 'revenuza-revenue-automation' ),
					$template_name,
					$expected_count,
					$actual_count
				),
			);
		}

		return array(
			'valid' => true,
			'error' => '',
		);
	}
}
