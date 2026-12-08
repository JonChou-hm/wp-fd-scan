<?php
/**
 * Historical custom-field privacy support, including after switching to Free.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Checkout;

use WC_Order;

final class CustomFieldPrivacy {
	public function register(): void {
		add_filter( 'woocommerce_privacy_export_order_personal_data', array( $this, 'export' ), 10, 2 );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( $this, 'erase' ) );
	}

	/**
	 * @param array<array<string, mixed>> $data Existing export.
	 * @return array<array<string, mixed>>
	 */
	public function export( array $data, WC_Order $order ): array {
		$fields = $order->get_meta( '_wctt_custom_fields' );
		if ( is_array( $fields ) ) {
			foreach ( $fields as $field ) {
				if ( is_array( $field ) && is_string( $field['label'] ?? null ) && isset( $field['value'] ) && is_scalar( $field['value'] ) ) {
					$data[] = array(
						'name'  => $field['label'],
						'value' => is_bool( $field['value'] ) ? ( $field['value'] ? '1' : '0' ) : (string) $field['value'],
					);
				}
			}
		}
		return $data;
	}

	public function erase( WC_Order $order ): void {
		$order->delete_meta_data( '_wctt_custom_fields' );
		self::remove_native_values( $order );
		$order->save_meta_data();
	}

	public static function remove_native_values( WC_Order $order ): void {
		foreach ( $order->get_meta_data() as $meta ) {
			$key = $meta->get_data()['key'];
			if ( is_string( $key ) && str_starts_with( $key, '_wc_other/woocommerce-turkiye-toolkit/custom-' ) ) {
				$order->delete_meta_data( $key );
			}
		}
	}
}
