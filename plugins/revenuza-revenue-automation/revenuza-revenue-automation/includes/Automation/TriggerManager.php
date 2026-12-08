<?php
/**
 * WooCommerce event listener and trigger dispatcher for automation rules.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Automation;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class TriggerManager
 */
class TriggerManager {

	/**
	 * Engine instance callback or object.
	 *
	 * @var AutomationEngine|null
	 */
	private ?AutomationEngine $engine;

	/**
	 * Constructor.
	 *
	 * @param AutomationEngine|null $engine Automation engine instance.
	 */
	public function __construct( ?AutomationEngine $engine = null ) {
		$this->engine = $engine;
	}

	/**
	 * Register WooCommerce hooks for automation triggers.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_new_order', array( $this, 'on_order_created' ), 20, 2 );
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_order_processing' ), 20, 2 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_order_completed' ), 20, 2 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_order_cancelled' ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_order_status_changed' ), 20, 4 );
	}

	/**
	 * Handle order created event.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    WooCommerce order object.
	 * @return void
	 */
	public function on_order_created( int $order_id, $order = null ): void {
		$wc_order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( $wc_order ) {
			$this->dispatch_trigger( 'order_created', $wc_order );
		}
	}

	/**
	 * Handle order processing event.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    WooCommerce order object.
	 * @return void
	 */
	public function on_order_processing( int $order_id, $order = null ): void {
		$wc_order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( $wc_order ) {
			$this->dispatch_trigger( 'order_status_processing', $wc_order );
		}
	}

	/**
	 * Handle order completed event.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    WooCommerce order object.
	 * @return void
	 */
	public function on_order_completed( int $order_id, $order = null ): void {
		$wc_order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( $wc_order ) {
			$this->dispatch_trigger( 'order_status_completed', $wc_order );
		}
	}

	/**
	 * Handle order cancelled event.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    WooCommerce order object.
	 * @return void
	 */
	public function on_order_cancelled( int $order_id, $order = null ): void {
		$wc_order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( $wc_order ) {
			$this->dispatch_trigger( 'order_status_cancelled', $wc_order );
		}
	}

	/**
	 * Handle general order status changed event.
	 *
	 * @param int      $order_id   Order ID.
	 * @param string   $old_status Old status.
	 * @param string   $new_status New status.
	 * @param WC_Order $order      WooCommerce order object.
	 * @return void
	 */
	public function on_order_status_changed( int $order_id, string $old_status, string $new_status, $order = null ): void {
		$wc_order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( $wc_order ) {
			$this->dispatch_trigger( 'order_status_changed', $wc_order );
		}
	}

	/**
	 * Dispatch a trigger event to the automation engine.
	 *
	 * @param string                             $trigger_type Trigger identifier.
	 * @param WC_Order|array<string, mixed>|null $context      Context object.
	 * @return void
	 */
	public function dispatch_trigger( string $trigger_type, $context ): void {
		if ( null !== $this->engine ) {
			$this->engine->handle_trigger( $trigger_type, $context );
		}
	}
}
