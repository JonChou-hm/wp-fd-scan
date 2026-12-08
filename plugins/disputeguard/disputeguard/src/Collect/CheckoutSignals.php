<?php
/**
 * Captures checkout signals for classic and block checkout.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Collect;

use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Events\EventFactory;
use DisputeGuard\WooCommerce\Events\EventQueue;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Support\OrderMeta;
use DisputeGuard\WooCommerce\Support\PolicyPages;
use DisputeGuard\WooCommerce\Support\RequestContext;

defined( 'ABSPATH' ) || exit;

/**
 * Stores device id, Accept-Language and terms acceptance on the order at checkout and records
 * checkout.completed / policy.acknowledged events.
 *
 * The device id is a first-party cookie (dg_device_id) set by assets/js/device-id.js. Both classic
 * checkout (wc-ajax=checkout) and block checkout (Store API) are same-origin requests, so the cookie
 * is available server-side in either flow.
 */
class CheckoutSignals {

	const SCRIPT_HANDLE = 'disputeguard-device-id';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Event queue.
	 *
	 * @var EventQueue
	 */
	private $events;

	/**
	 * Policy pages.
	 *
	 * @var PolicyPages
	 */
	private $policies;

	/**
	 * Constructor.
	 *
	 * @param Settings    $settings Settings.
	 * @param EventQueue  $events   Event queue.
	 * @param PolicyPages $policies Policy pages.
	 */
	public function __construct( Settings $settings, EventQueue $events, PolicyPages $policies ) {
		$this->settings = $settings;
		$this->events   = $events;
		$this->policies = $policies;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_device_script' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_classic_checkout' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_block_checkout' ), 10, 1 );
	}

	/**
	 * Enqueue the device id script on cart, checkout and account pages.
	 */
	public function enqueue_device_script(): void {
		if ( ! $this->settings->is_connected() || ! $this->settings->enabled( Settings::TOGGLE_DEVICE_DATA ) ) {
			return;
		}

		$is_relevant = ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() );

		/**
		 * Filters whether the device id script is loaded on the current page. Use this to integrate
		 * with a consent manager.
		 *
		 * @param bool $is_relevant Whether to enqueue.
		 */
		if ( ! apply_filters( 'disputeguard_enqueue_device_script', $is_relevant ) ) {
			return;
		}

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			DISPUTEGUARD_WC_URL . 'assets/js/device-id.js',
			array(),
			Config::version(),
			array(
				'in_footer' => false,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Classic checkout.
	 *
	 * @param int                  $order_id    Order id.
	 * @param array<string, mixed> $posted_data Posted checkout data.
	 * @param \WC_Order|null       $order       Order.
	 */
	public function on_classic_checkout( $order_id, $posted_data = array(), $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// WooCommerce refuses to place the order unless the terms box is ticked when it is shown.
		$terms_accepted = ( is_array( $posted_data ) && ! empty( $posted_data['terms'] ) )
			|| ( function_exists( 'wc_terms_and_conditions_checkbox_enabled' ) && wc_terms_and_conditions_checkbox_enabled() );

		$this->capture( $order, 'classic', $terms_accepted );
	}

	/**
	 * Block checkout (Store API).
	 *
	 * @param \WC_Order $order Order.
	 */
	public function on_block_checkout( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// The Checkout block either requires the terms checkbox or shows "By proceeding with your
		// purchase you agree to our Terms", so a placed order implies acceptance when a terms page exists.
		$this->capture( $order, 'block', true );
	}

	/**
	 * Persist signals on the order and record events.
	 *
	 * @param \WC_Order $order          Order.
	 * @param string    $checkout_type  classic|block.
	 * @param bool      $terms_accepted Whether terms were accepted.
	 */
	public function capture( $order, string $checkout_type, bool $terms_accepted ): void {
		if ( ! $this->settings->is_connected() ) {
			return;
		}

		$now = gmdate( 'Y-m-d\TH:i:s\Z' );
		$order->update_meta_data( OrderMeta::CHECKOUT_TYPE, $checkout_type );
		$order->update_meta_data( OrderMeta::CHECKOUT_AT, $now );

		if ( $this->settings->enabled( Settings::TOGGLE_DEVICE_DATA ) ) {
			$device_id = RequestContext::device_id();
			if ( null !== $device_id ) {
				$order->update_meta_data( OrderMeta::DEVICE_ID, $device_id );
			}
			$language = RequestContext::accept_language();
			if ( null !== $language ) {
				$order->update_meta_data( OrderMeta::ACCEPT_LANGUAGE, $language );
			}
			if ( '' === (string) $order->get_customer_ip_address() ) {
				$ip = RequestContext::ip();
				if ( null !== $ip ) {
					$order->set_customer_ip_address( $ip );
				}
			}
			if ( '' === (string) $order->get_customer_user_agent() ) {
				$ua = RequestContext::user_agent();
				if ( null !== $ua ) {
					$order->set_customer_user_agent( $ua );
				}
			}
		}

		$terms_page = $this->policies->terms_page_id();
		if ( $terms_accepted && null !== $this->policies->url( $terms_page ) ) {
			$order->update_meta_data( OrderMeta::TERMS_ACCEPTED_AT, $now );
		}

		$order->save();

		$terms_url = $this->policies->url( $terms_page );
		$this->events->record( EventFactory::checkout_completed( $order, $terms_url ) );
		$this->events->record( EventFactory::terms_acknowledged( $order, $terms_url, $this->policies->version( $terms_page ) ) );
	}
}
