<?php
/**
 * Revenue attribution service for automatically assigning order revenue to WhatsApp channels.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Analytics;

use Revenuza\RevenueAutomation\Cart\CartRepository;
use Revenuza\RevenueAutomation\COD\CODRepository;
use Revenuza\RevenueAutomation\Database\Schema;
use Revenuza\RevenueAutomation\Messages\MessageRepository;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class AttributionService
 */
class AttributionService {

	/**
	 * Revenue repository.
	 *
	 * @var RevenueRepository
	 */
	private RevenueRepository $revenue;

	/**
	 * Message repository.
	 *
	 * @var MessageRepository
	 */
	private MessageRepository $messages;

	/**
	 * Cart repository.
	 *
	 * @var CartRepository
	 */
	private CartRepository $carts;

	/**
	 * COD repository.
	 *
	 * @var CODRepository
	 */
	private CODRepository $cod;

	/**
	 * Constructor.
	 *
	 * @param RevenueRepository|null $revenue  Revenue repository.
	 * @param MessageRepository|null $messages Message repository.
	 * @param CartRepository|null    $carts     Cart repository.
	 * @param CODRepository|null     $cod       COD repository.
	 */
	public function __construct(
		?RevenueRepository $revenue = null,
		?MessageRepository $messages = null,
		?CartRepository $carts = null,
		?CODRepository $cod = null
	) {
		$this->revenue  = $revenue ?? new RevenueRepository();
		$this->messages = $messages ?? new MessageRepository();
		$this->carts    = $carts ?? new CartRepository();
		$this->cod      = $cod ?? new CODRepository();
	}

	/**
	 * Register WooCommerce order status hooks and wacamp attribution listeners.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'woocommerce_order_status_processing', array( $this, 'maybe_attribute_order_revenue' ), 20, 2 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'maybe_attribute_order_revenue' ), 20, 2 );

		add_action( 'wp_loaded', array( $this, 'capture_campaign_param' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'attach_campaign_id_to_order' ), 10, 2 );
	}

	/**
	 * Capture wacamp query parameter into WooCommerce session or cookie.
	 *
	 * @return void
	 */
	public function capture_campaign_param(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['wacamp'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$campaign_id = absint( wp_unslash( $_GET['wacamp'] ) );

		if ( $campaign_id <= 0 ) {
			return;
		}

		if ( function_exists( 'WC' ) && null !== WC() && null !== WC()->session ) {
			WC()->session->set( 'revenuza_campaign_id', $campaign_id );
		}

		if ( ! headers_sent() ) {
			@setcookie( 'revenuza_campaign_id', (string) $campaign_id, time() + ( 30 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
		}
		$_COOKIE['revenuza_campaign_id'] = (string) $campaign_id;
	}

	/**
	 * Attach persisted campaign ID from session or cookie to order meta during checkout.
	 *
	 * @param WC_Order $order WooCommerce order object.
	 * @param array    $data  Posted checkout data.
	 * @return void
	 */
	public function attach_campaign_id_to_order( $order, array $data = array() ): void {
		unset( $data );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$campaign_id = 0;

		if ( function_exists( 'WC' ) && null !== WC() && null !== WC()->session ) {
			$campaign_id = absint( WC()->session->get( 'revenuza_campaign_id' ) );
		}

		if ( $campaign_id <= 0 && ! empty( $_COOKIE['revenuza_campaign_id'] ) ) {
			$campaign_id = absint( $_COOKIE['revenuza_campaign_id'] );
		}

		if ( $campaign_id > 0 ) {
			$order->update_meta_data( '_revenuza_campaign_id', $campaign_id );
		}
	}

	/**
	 * Evaluate and attribute order revenue to appropriate WhatsApp interaction source.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    WooCommerce order object.
	 * @return bool True if attribution recorded, false otherwise.
	 */
	public function maybe_attribute_order_revenue( int $order_id, $order = null ): bool {
		$wc_order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );

		if ( ! $wc_order ) {
			return false;
		}

		$total    = floatval( $wc_order->get_total() );
		$currency = (string) $wc_order->get_currency();

		if ( $total <= 0 ) {
			return false;
		}

		// 1. Check Cart Recovery Attribution
		$recovered_cart = $this->carts->find_by_recovered_order( $order_id );
		if ( $recovered_cart ) {
			return (bool) $this->revenue->record_attribution(
				array(
					'order_id'         => $order_id,
					'customer_id'      => $wc_order->get_customer_id(),
					'cart_id'          => $recovered_cart['id'],
					'order_total'      => $total,
					'currency'         => $currency,
					'attribution_type' => 'cart_recovery',
				)
			);
		}

		// 2. Check COD Verification Attribution
		$cod_verification = $this->cod->find_by_order_id( $order_id );
		if ( $cod_verification && 'confirmed' === ( $cod_verification['status'] ?? '' ) ) {
			return (bool) $this->revenue->record_attribution(
				array(
					'order_id'         => $order_id,
					'customer_id'      => $wc_order->get_customer_id(),
					'order_total'      => $total,
					'currency'         => $currency,
					'attribution_type' => 'cod_recovery',
				)
			);
		}

		// 3. Check Campaign Broadcast Attribution
		$campaign_id = $wc_order->get_meta( '_revenuza_campaign_id' );
		if ( ! empty( $campaign_id ) ) {
			return (bool) $this->revenue->record_attribution(
				array(
					'order_id'         => $order_id,
					'customer_id'      => $wc_order->get_customer_id(),
					'automation_id'    => absint( $campaign_id ),
					'order_total'      => $total,
					'currency'         => $currency,
					'attribution_type' => 'campaign_broadcast',
				)
			);
		}

		// 4. Check Payment Recovery or Automation via Message History
		$msg_records = $this->messages->query(
			array(
				'order_id' => $order_id,
				'per_page' => 10,
			)
		);
		if ( ! empty( $msg_records ) ) {
			foreach ( $msg_records as $msg ) {
				$msg_type = (string) ( $msg['message_type'] ?? '' );

				if ( str_contains( $msg_type, 'payment_recovery' ) ) {
					return (bool) $this->revenue->record_attribution(
						array(
							'order_id'         => $order_id,
							'customer_id'      => $wc_order->get_customer_id(),
							'message_id'       => $msg['id'],
							'order_total'      => $total,
							'currency'         => $currency,
							'attribution_type' => 'payment_recovery',
						)
					);
				}

				if ( str_starts_with( $msg_type, 'automation_' ) ) {
					return (bool) $this->revenue->record_attribution(
						array(
							'order_id'         => $order_id,
							'customer_id'      => $wc_order->get_customer_id(),
							'automation_id'    => $msg['automation_id'],
							'message_id'       => $msg['id'],
							'order_total'      => $total,
							'currency'         => $currency,
							'attribution_type' => 'automation',
						)
					);
				}
			}

			// Fallback: Standard Order Notification.
			$first_msg = $msg_records[0];
			return (bool) $this->revenue->record_attribution(
				array(
					'order_id'         => $order_id,
					'customer_id'      => $wc_order->get_customer_id(),
					'message_id'       => $first_msg['id'],
					'order_total'      => $total,
					'currency'         => $currency,
					'attribution_type' => 'order_notification',
				)
			);
		}

		return false;
	}
}
