<?php
/**
 * Request/Trigger-scoped Evaluation Context and Cache for Automation Rules.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Automation;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class AutomationEvaluationContext
 */
class AutomationEvaluationContext {

	/**
	 * Order instance if evaluating an order context.
	 *
	 * @var WC_Order|null
	 */
	private ?WC_Order $order = null;

	/**
	 * Cart data array if evaluating a cart context.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cart_data = null;

	/**
	 * Cached customer order count.
	 *
	 * @var int|null
	 */
	private ?int $cached_customer_order_count = null;

	/**
	 * Cached customer total spent.
	 *
	 * @var float|null
	 */
	private ?float $cached_customer_total_spent = null;

	/**
	 * Cached product IDs (parent product IDs + variation IDs).
	 *
	 * @var array<int, int>|null
	 */
	private ?array $cached_product_ids = null;

	/**
	 * Cached category IDs (product_cat term IDs).
	 *
	 * @var array<int, int>|null
	 */
	private ?array $cached_category_ids = null;

	/**
	 * Cached coupon codes.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $cached_coupon_codes = null;

	/**
	 * Create context for WooCommerce Order.
	 *
	 * @param WC_Order $order WooCommerce Order.
	 * @return self
	 */
	public static function for_order( WC_Order $order ): self {
		$ctx        = new self();
		$ctx->order = $order;
		return $ctx;
	}

	/**
	 * Create context for Cart session array.
	 *
	 * @param array<string, mixed> $cart_data Cart data.
	 * @return self
	 */
	public static function for_cart( array $cart_data ): self {
		$ctx            = new self();
		$ctx->cart_data = $cart_data;
		return $ctx;
	}

	/**
	 * Create context from mixed input.
	 *
	 * @param mixed $context Context (AutomationEvaluationContext, WC_Order, or array).
	 * @return self
	 */
	public static function wrap( $context ): self {
		if ( $context instanceof self ) {
			return $context;
		}

		if ( $context instanceof WC_Order ) {
			return self::for_order( $context );
		}

		if ( is_array( $context ) ) {
			return self::for_cart( $context );
		}

		return new self();
	}

	/**
	 * Get raw context object (Order or Cart array).
	 *
	 * @return WC_Order|array<string, mixed>|null
	 */
	public function get_raw_context() {
		return $this->order ?? $this->cart_data;
	}

	/**
	 * Get customer ID.
	 *
	 * @return int
	 */
	public function get_customer_id(): int {
		if ( $this->order instanceof WC_Order ) {
			return (int) $this->order->get_customer_id();
		}

		if ( is_array( $this->cart_data ) ) {
			return absint( $this->cart_data['customer_id'] ?? 0 );
		}

		return 0;
	}

	/**
	 * Get normalized customer billing email.
	 *
	 * @return string
	 */
	public function get_billing_email(): string {
		$email = '';

		if ( $this->order instanceof WC_Order ) {
			$email = (string) $this->order->get_billing_email();
		} elseif ( is_array( $this->cart_data ) ) {
			$email = (string) ( $this->cart_data['email'] ?? '' );
		}

		return strtolower( trim( $email ) );
	}

	/**
	 * Get customer completed/processing order count (Cached).
	 *
	 * @return int
	 */
	public function get_customer_order_count(): int {
		if ( null !== $this->cached_customer_order_count ) {
			return $this->cached_customer_order_count;
		}

		$user_id = $this->get_customer_id();
		$email   = $this->get_billing_email();

		if ( $user_id > 0 && function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'customer_id' => $user_id,
					'status'      => array( 'wc-processing', 'wc-completed' ),
					'return'      => 'ids',
					'limit'       => -1,
				)
			);
			$this->cached_customer_order_count = count( $orders );
			return $this->cached_customer_order_count;
		}

		if ( ! empty( $email ) && is_email( $email ) && function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'billing_email' => $email,
					'status'        => array( 'wc-processing', 'wc-completed' ),
					'return'        => 'ids',
					'limit'         => -1,
				)
			);
			$this->cached_customer_order_count = count( $orders );
			return $this->cached_customer_order_count;
		}

		$this->cached_customer_order_count = 0;
		return 0;
	}

	/**
	 * Get customer total spent (Cached).
	 *
	 * @return float
	 */
	public function get_customer_total_spent(): float {
		if ( null !== $this->cached_customer_total_spent ) {
			return $this->cached_customer_total_spent;
		}

		$user_id = $this->get_customer_id();
		$email   = $this->get_billing_email();

		if ( $user_id > 0 && function_exists( 'wc_get_customer_total_spent' ) ) {
			$this->cached_customer_total_spent = floatval( wc_get_customer_total_spent( $user_id ) );
			return $this->cached_customer_total_spent;
		}

		if ( ! empty( $email ) && is_email( $email ) && function_exists( 'wc_get_orders' ) ) {
			$order_ids = wc_get_orders(
				array(
					'billing_email' => $email,
					'status'        => array( 'wc-processing', 'wc-completed' ),
					'return'        => 'ids',
					'limit'         => -1,
				)
			);

			$total = 0.0;
			foreach ( $order_ids as $id ) {
				$o = wc_get_order( $id );
				if ( $o instanceof WC_Order ) {
					$total += floatval( $o->get_total() );
				}
			}

			$this->cached_customer_total_spent = $total;
			return $this->cached_customer_total_spent;
		}

		$this->cached_customer_total_spent = 0.0;
		return 0.0;
	}

	/**
	 * Get product IDs included in order/cart (Cached). Includes parent product IDs and variation IDs.
	 *
	 * @return array<int, int>
	 */
	public function get_product_ids(): array {
		if ( null !== $this->cached_product_ids ) {
			return $this->cached_product_ids;
		}

		$ids = array();

		if ( $this->order instanceof WC_Order ) {
			foreach ( $this->order->get_items() as $item ) {
				if ( is_callable( array( $item, 'get_product_id' ) ) ) {
					$pid = absint( $item->get_product_id() );
					if ( $pid > 0 ) {
						$ids[] = $pid;
					}
				}
				if ( is_callable( array( $item, 'get_variation_id' ) ) ) {
					$vid = absint( $item->get_variation_id() );
					if ( $vid > 0 ) {
						$ids[] = $vid;
					}
				}
			}
		} elseif ( is_array( $this->cart_data ) ) {
			$items = is_array( $this->cart_data['cart_data'] ?? null ) ? $this->cart_data['cart_data'] : array();
			foreach ( $items as $item ) {
				$pid = absint( $item['product_id'] ?? 0 );
				$vid = absint( $item['variation_id'] ?? 0 );
				if ( $pid > 0 ) {
					$ids[] = $pid;
				}
				if ( $vid > 0 ) {
					$ids[] = $vid;
				}
			}
		}

		$this->cached_product_ids = array_values( array_unique( $ids ) );
		return $this->cached_product_ids;
	}

	/**
	 * Get category term IDs associated with items (Cached).
	 *
	 * @return array<int, int>
	 */
	public function get_category_ids(): array {
		if ( null !== $this->cached_category_ids ) {
			return $this->cached_category_ids;
		}

		$cat_ids    = array();
		$parent_ids = array();

		if ( $this->order instanceof WC_Order ) {
			foreach ( $this->order->get_items() as $item ) {
				if ( is_callable( array( $item, 'get_product_id' ) ) ) {
					$pid = absint( $item->get_product_id() );
					if ( $pid > 0 ) {
						$parent_ids[] = $pid;
					}
				}
			}
		} elseif ( is_array( $this->cart_data ) ) {
			$items = is_array( $this->cart_data['cart_data'] ?? null ) ? $this->cart_data['cart_data'] : array();
			foreach ( $items as $item ) {
				$pid = absint( $item['product_id'] ?? 0 );
				if ( $pid > 0 ) {
					$parent_ids[] = $pid;
				}
			}
		}

		$parent_ids = array_unique( $parent_ids );

		foreach ( $parent_ids as $pid ) {
			if ( function_exists( 'wp_get_post_terms' ) ) {
				$terms = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term_id ) {
						$cat_ids[] = absint( $term_id );
					}
				}
			}
		}

		$this->cached_category_ids = array_values( array_unique( $cat_ids ) );
		return $this->cached_category_ids;
	}

	/**
	 * Get applied coupon codes (Cached, normalized to lowercase).
	 *
	 * @return array<int, string>
	 */
	public function get_coupon_codes(): array {
		if ( null !== $this->cached_coupon_codes ) {
			return $this->cached_coupon_codes;
		}

		$coupons = array();

		if ( $this->order instanceof WC_Order ) {
			$coupons = $this->order->get_coupon_codes();
		} elseif ( is_array( $this->cart_data ) ) {
			$coupons = is_array( $this->cart_data['applied_coupons'] ?? null ) ? $this->cart_data['applied_coupons'] : array();
		}

		$clean = array();
		foreach ( (array) $coupons as $c ) {
			$str = strtolower( trim( (string) $c ) );
			if ( '' !== $str ) {
				$clean[] = $str;
			}
		}

		$this->cached_coupon_codes = array_values( array_unique( $clean ) );
		return $this->cached_coupon_codes;
	}
}
