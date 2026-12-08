<?php
/**
 * Guard on the order screen.
 *
 * A meta box shows the cached risk and offers two manual actions — report the
 * customer to the network, or erase them from it (the buyer's GDPR request).
 * The customer's status in the orders list is shown inside the "Delivery"
 * column (the customer-info pill), not as a column of its own. Nothing here
 * calls the network on page load; it reads the result stored on the order by
 * the checkout check.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Guard;

use BulCommerce\Shipping\WaybillService;

final class GuardOrder {

	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'admin_post_bulcom_guard_report', array( $this, 'report' ) );
		add_action( 'admin_post_bulcom_guard_erase', array( $this, 'erase' ) );
	}

	/* -------------------------------------------------------------- meta box */

	public function add_box(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'bulcom-guard', __( 'BulCommerce Guard', 'bulcommerce' ), array( $this, 'render_box' ), $screen, 'side', 'default' );
		}
	}

	/** @param \WP_Post|\WC_Order $object */
	public function render_box( $object ): void {
		$order = $object instanceof \WC_Order ? $object : wc_get_order( is_object( $object ) ? $object->ID : $object );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$data = $order->get_meta( Guard::META );
		if ( is_array( $data ) ) {
			$result = GuardResult::from_array( $data );
			echo '<p style="color:' . esc_attr( $result->color() ) . '"><strong>' . esc_html( $result->summary() ) . '</strong></p>';
			if ( $result->checked_at ) {
				echo '<p class="description">' . esc_html( sprintf( /* translators: 1: masked phone, 2: date */ __( '%1$s, checked %2$s', 'bulcommerce' ), $result->phone_masked, wp_date( 'd.m.Y H:i', $result->checked_at ) ) ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Not checked.', 'bulcommerce' ) . '</p>';
		}
		$id = $order->get_id();
		echo '<p style="margin-top:10px"><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_guard_report&order_id=' . $id ), 'bulcom_guard_report_' . $id ) ) . '">' . esc_html__( 'Report the customer', 'bulcommerce' ) . '</a></p>';
		echo '<p><a class="button button-link-delete" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_guard_erase&order_id=' . $id ), 'bulcom_guard_erase_' . $id ) ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Erase this customer from the shared network? This cannot be undone.', 'bulcommerce' ) ) ) . ');">' . esc_html__( 'Erase from the network (GDPR)', 'bulcommerce' ) . '</a></p>';
	}

	private static function guard_order( string $nonce_prefix ): ?\WC_Order {
		$order_id = absint( $_GET['order_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified next
		check_admin_referer( $nonce_prefix . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$order = wc_get_order( $order_id );
		return $order instanceof \WC_Order ? $order : null;
	}

	/** Manual "this customer was a problem" → /signal (source: manual, outcome: refused). */
	public function report(): void {
		$order = self::guard_order( 'bulcom_guard_report_' );
		if ( $order instanceof \WC_Order && Guard::enabled() ) {
			// Also on the shop's own list, so this customer loses cash on delivery here on the next order.
			Guard::remember_reported( (string) $order->get_billing_phone() );
			$waybill = WaybillService::active( $order );
			$ok      = ( new GuardApi( Guard::license_key(), Guard::domain() ) )->signal(
				array(
					'order_ref' => $order->get_order_number(),
					'courier'   => $waybill?->courier ?? '',
					'tracking'  => $waybill?->number ?? '',
					'phone'     => (string) $order->get_billing_phone(),
					'outcome'   => 'refused',
					'source'    => 'manual',
					'currency'  => $order->get_currency(),
				)
			);
			$order->add_order_note( '[BulCommerce Guard] ' . ( $ok ? __( 'The customer was reported to the network.', 'bulcommerce' ) : __( 'The customer could not be reported to the network (it was unavailable).', 'bulcommerce' ) ) );
			$order->save();
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	/** The buyer's GDPR erase → /erase (by phone). */
	public function erase(): void {
		$order = self::guard_order( 'bulcom_guard_erase_' );
		if ( $order instanceof \WC_Order && Guard::enabled() ) {
			Guard::forget_reported( (string) $order->get_billing_phone() );
			$answer = ( new GuardApi( Guard::license_key(), Guard::domain() ) )->erase( (string) $order->get_billing_phone() );
			$order->delete_meta_data( Guard::META );
			$order->add_order_note( '[BulCommerce Guard] ' . ( ( $answer && $answer['ok'] ) ? __( 'The customer was erased from the shared network.', 'bulcommerce' ) : __( 'The customer could not be erased (the network was unavailable).', 'bulcommerce' ) ) );
			$order->save();
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}
}
