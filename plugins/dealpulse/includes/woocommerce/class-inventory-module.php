<?php
/**
 * Tracks sold units via custom counter table (not product post meta).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inventory / sold-units module.
 */
class WPEXT_Dealpulse_Inventory_Module {

	/** @var string Order meta flag: deal inventory units are currently counted for this order. */
	const ORDER_META_COUNTED = '_wpext_dealpulse_inventory_counted';

	/** @var string Line meta: deal id whose inventory this line uses. */
	const ITEM_META_DEAL = '_wpext_dealpulse_inventory_deal_id';

	/** @var string Line meta: deal occurrence key at checkout. */
	const ITEM_META_KEY = '_wpext_dealpulse_inventory_occurrence';

	/** @var string Line meta: inventory quantity mode (custom|existing). */
	const ITEM_META_MODE = '_wpext_dealpulse_inventory_mode';

	/** @var string Line meta: units counted against deal inventory. */
	const ITEM_META_COUNTED = '_wpext_dealpulse_inventory_counted_qty';

	/** @var bool */
	private static $applying_stock_filters = false;

	/** @var array<int, array<string, mixed>|false> Per-product stock overlay cache (false = no overlay). */
	private static $stock_context_cache = array();

	/** @var array<int, bool> Products currently resolving stock context (prevents recursion). */
	private static $stock_context_pending = array();

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_order_processed' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_order_processed' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status_changed' ), 20, 4 );
		add_filter( 'wpext_dealpulse_is_stock_enable', array( __CLASS__, 'filter_stock_enable' ), 10, 2 );
	}

	/**
	 * Checkout: remember which deal inventory each line uses. Units are counted only
	 * once the order is paid (see on_order_status_changed()).
	 *
	 * @param mixed $order_or_id Order object or id.
	 * @return void
	 */
	public static function on_order_processed( $order_or_id ) {
		$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( $order_or_id );
		if ( ! $order ) {
			return;
		}

		self::stamp_order_lines( $order );

		if ( self::is_paid_status( $order->get_status() ) ) {
			self::count_order( $order );
		}
	}

	/**
	 * Count units on paid statuses; release them on cancelled / failed / refunded.
	 *
	 * @param int           $order_id Order id.
	 * @param string        $from     Old status.
	 * @param string        $to       New status.
	 * @param WC_Order|null $order    Order.
	 * @return void
	 */
	public static function on_order_status_changed( $order_id, $from, $to, $order = null ) {
		unset( $from );

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order ) {
			return;
		}

		if ( self::is_paid_status( $to ) ) {
			self::count_order( $order );
			return;
		}

		$release_statuses = (array) apply_filters( 'wpext_dealpulse_inventory_release_statuses', array( 'cancelled', 'failed', 'refunded' ) );
		if ( in_array( $to, $release_statuses, true ) ) {
			self::release_order( $order );
		}
	}

	/**
	 * Back-compat wrapper: release deal inventory for a cancelled order.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public static function on_order_cancelled( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::release_order( $order );
		}
	}

	/**
	 * Summary.
	 * @param string $status Order status (with or without wc- prefix).
	 * @return bool
	 */
	private static function is_paid_status( $status ) {
		$status = 0 === strpos( (string) $status, 'wc-' ) ? substr( (string) $status, 3 ) : (string) $status;
		$paid   = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );

		return in_array( $status, (array) $paid, true );
	}

	/**
	 * Store the deal / occurrence / mode on each line that uses deal inventory.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function stamp_order_lines( $order ) {
		foreach ( $order->get_items() as $item ) {
			if ( ! is_a( $item, 'WC_Order_Item_Product' ) || '' !== (string) $item->get_meta( self::ITEM_META_DEAL, true ) ) {
				continue;
			}

			$product_id = self::get_line_product_id( $item );
			if ( $product_id <= 0 ) {
				continue;
			}

			$deal = WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( $product_id );
			if ( ! $deal ) {
				continue;
			}

			$inventory = $deal['settings']['inventory'] ?? array();
			if ( ! self::is_inventory_enabled( $inventory ) ) {
				continue;
			}

			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			if ( ! $product || ! self::inventory_applies_to_product( $product, $deal, $inventory ) ) {
				continue;
			}

			$item->update_meta_data( self::ITEM_META_DEAL, (int) $deal['id'] );
			$item->update_meta_data( self::ITEM_META_KEY, (string) ( $deal['occurrence_key'] ?? '' ) );
			$item->update_meta_data( self::ITEM_META_MODE, (string) ( $inventory['quantity_mode'] ?? 'custom' ) );
			$item->save();
		}
	}

	/**
	 * Count deal inventory for a paid order exactly once.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function count_order( $order ) {
		if ( '' !== (string) $order->get_meta( self::ORDER_META_COUNTED ) ) {
			return;
		}

		// Set the flag first so a nested status change cannot count twice.
		// '2' = counted per line with line meta; legacy '1' = counted at order creation.
		$order->update_meta_data( self::ORDER_META_COUNTED, '2' );
		$order->save_meta_data();

		foreach ( $order->get_items() as $item ) {
			if ( is_a( $item, 'WC_Order_Item_Product' ) ) {
				self::record_line_inventory( $item );
			}
		}
	}

	/**
	 * Release counted deal inventory for an order exactly once.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function release_order( $order ) {
		$flag = (string) $order->get_meta( self::ORDER_META_COUNTED );
		if ( '' === $flag ) {
			return;
		}

		$order->delete_meta_data( self::ORDER_META_COUNTED );
		$order->save_meta_data();

		foreach ( $order->get_items() as $item ) {
			if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
				continue;
			}

			$product_id = self::get_line_product_id( $item );
			if ( $product_id <= 0 ) {
				continue;
			}

			$counted = $item->get_meta( self::ITEM_META_COUNTED, true );
			$deal_id = (int) $item->get_meta( self::ITEM_META_DEAL, true );

			if ( '' !== (string) $counted && $deal_id > 0 ) {
				// Line counted by this version: release exactly what was counted.
				$qty = (int) $counted;
				$key = (string) $item->get_meta( self::ITEM_META_KEY, true );

				$item->delete_meta_data( self::ITEM_META_COUNTED );
				$item->save();
			} elseif ( '1' === $flag ) {
				// Legacy order counted before line meta existed.
				$qty  = (int) $item->get_quantity();
				$deal = WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( $product_id );
				if ( ! $deal ) {
					$deal = self::get_deal_from_counter_row( $product_id );
				}
				if ( ! $deal ) {
					continue;
				}
				$deal_id = (int) $deal['id'];
				$key     = (string) ( $deal['occurrence_key'] ?? '' );
			} else {
				continue;
			}

			if ( $qty <= 0 ) {
				continue;
			}

			WPEXT_Dealpulse_Counter_Table::upsert(
				$deal_id,
				$product_id,
				$key,
				- $qty,
				0,
				true
			);
		}
	}

	/**
	 * Summary.
	 * @param WC_Order_Item_Product $item Order line item.
	 * @return int
	 */
	private static function get_line_product_id( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
			return 0;
		}

		$variation_id = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;

		return $variation_id > 0 ? $variation_id : (int) $item->get_product_id();
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @param string               $occurrence_key Occurrence key.
	 * @param int                  $product_id Product id for existing-stock goal.
	 * @return void
	 */
	private static function maybe_end_deal( $deal, $occurrence_key, $product_id = 0 ) {
		$inventory = $deal['settings']['inventory'] ?? array();
		if ( ! self::is_inventory_enabled( $inventory ) ) {
			return;
		}

		if ( $product_id <= 0 ) {
			return;
		}

		$deal_id = (int) ( $deal['id'] ?? 0 );
		if ( $deal_id <= 0 ) {
			return;
		}

		$row  = WPEXT_Dealpulse_Counter_Table::get( $deal_id, $product_id, $occurrence_key );
		$sold = $row ? (int) $row['sold_units'] : 0;
		$goal = $row && (int) ( $row['stock_goal'] ?? 0 ) > 0
			? (int) $row['stock_goal']
			: self::resolve_progress_goal( $deal, $inventory, $product_id );

		if ( $goal <= 0 || $sold < $goal ) {
			if ( ! self::is_product_inventory_depleted( $deal, $inventory, $product_id ) ) {
				return;
			}
		}

		self::handle_product_inventory_goal_met( $deal, $product_id, $occurrence_key );
	}

	/**
	 * Whether this product has no purchasable deal inventory left.
	 *
	 * @param array<string, mixed> $deal Deal.
	 * @param array<string, mixed> $inventory Inventory settings.
	 * @param int                  $product_id Product id.
	 * @return bool
	 */
	private static function is_product_inventory_depleted( $deal, $inventory, $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! self::inventory_applies_to_product( $product, $deal, $inventory ) ) {
			return false;
		}

		return self::get_remaining_units( $deal, $product_id ) <= 0;
	}

	/**
	 * Product hit its inventory goal — per-product actions; whole deal ends only when all rule products are sold out.
	 *
	 * @param array<string, mixed> $deal Deal.
	 * @param int                  $product_id Product id.
	 * @param string               $occurrence_key Occurrence key.
	 * @return void
	 */
	private static function handle_product_inventory_goal_met( $deal, $product_id, $occurrence_key ) {
		do_action( 'wpext_dealpulse_product_inventory_sold_out', $deal, $product_id );

		if ( ! self::should_end_deal_when_sold( $deal ) ) {
			return;
		}

		if ( ! self::deal_inventory_fully_sold( $deal, $occurrence_key ) ) {
			return;
		}

		self::deactivate_deal( $deal );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @return void
	 */
	private static function deactivate_deal( $deal ) {
		$deal_id = (int) ( $deal['id'] ?? 0 );
		if ( $deal_id <= 0 ) {
			return;
		}

		WPEXT_Dealpulse_Deal_Repository::update(
			$deal_id,
			array( 'status' => 'inactive' )
		);
		WPEXT_Dealpulse_Deal_Engine::flush_cache();

		if ( class_exists( 'WPEXT_Dealpulse_Deal_Lifecycle' ) ) {
			WPEXT_Dealpulse_Deal_Lifecycle::reset_deal( $deal_id );
		}

		$deal['status'] = 'inactive';
		do_action( 'wpext_dealpulse_after_deal_finished', $deal );
	}

	/**
	 * Whether every product in the deal has exhausted its inventory goal.
	 *
	 * @param array<string, mixed> $deal Deal.
	 * @param string               $occurrence_key Occurrence key.
	 * @return bool
	 */
	private static function deal_inventory_fully_sold( $deal, $occurrence_key ) {
		unset( $occurrence_key );

		$product_ids = array();
		if ( class_exists( 'WPEXT_Dealpulse_Rule_Helpers' ) ) {
			$product_ids = WPEXT_Dealpulse_Rule_Helpers::get_deal_rule_product_ids( $deal );
		}

		// Always / All Products / category-only rules have no explicit product list.
		// Keep the deal running; each product still becomes unpurchasable at its own goal.
		if ( empty( $product_ids ) ) {
			return false;
		}

		$inventory  = $deal['settings']['inventory'] ?? array();
		$applicable = 0;

		foreach ( $product_ids as $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product || ! self::inventory_applies_to_product( $product, $deal, $inventory ) ) {
				continue;
			}

			++$applicable;

			if ( self::get_remaining_units( $deal, $product_id ) > 0 ) {
				return false;
			}
		}

		return $applicable > 0;
	}

	/**
	 * Summary.
	 * @param bool                 $enabled Current.
	 * @param array<string, mixed> $deal Deal.
	 * @return bool
	 */
	public static function filter_stock_enable( $enabled, $deal ) {
		$inventory = $deal['settings']['inventory'] ?? array();
		return self::is_inventory_enabled( $inventory );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @return bool
	 */
	private static function should_end_deal_when_sold( $deal ) {
		/**
		 * Short-circuit whether a deal ends when its stock goal is sold out.
		 *
		 * @param bool|null            $should_end True or false to decide, or null to use the inventory setting.
		 * @param array<string, mixed> $deal       Deal.
		 */
		$should_end = apply_filters( 'wpext_dealpulse_end_deal_when_sold_out', null, $deal );
		if ( null !== $should_end ) {
			return (bool) $should_end;
		}

		$inventory = $deal['settings']['inventory'] ?? array();

		return 'yes' === ( $inventory['end_deal_when_sold'] ?? 'yes' );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $inventory Inventory settings.
	 * @return bool
	 */
	public static function is_inventory_enabled( $inventory ) {
		if ( ! is_array( $inventory ) ) {
			return false;
		}

		$value = $inventory['inventory_enabled'] ?? false;

		return true === $value
			|| 1 === $value
			|| '1' === $value
			|| 'yes' === $value
			|| 'on' === $value
			|| 'true' === $value;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @param int                  $product_id Product id.
	 * @return array{sold: int, goal: int, percent: float}
	 */
	public static function get_progress( $deal, $product_id = 0 ) {
		$key       = $deal['occurrence_key'] ?? '';
		$inventory = $deal['settings']['inventory'] ?? array();
		$goal      = self::resolve_progress_goal( $deal, $inventory, $product_id );
		$mode      = $inventory['quantity_mode'] ?? 'custom';

		if ( 'custom' === $mode || 'existing' === $mode ) {
			if ( $product_id > 0 ) {
				$row  = WPEXT_Dealpulse_Counter_Table::get( (int) $deal['id'], $product_id, $key );
				$sold = $row ? (int) $row['sold_units'] : 0;
			} else {
				$sold = WPEXT_Dealpulse_Counter_Table::get_deal_sold_total( (int) $deal['id'], $key );
			}
		} elseif ( $product_id ) {
			$row  = WPEXT_Dealpulse_Counter_Table::get( (int) $deal['id'], $product_id, $key );
			$sold = $row ? (int) $row['sold_units'] : 0;
		} else {
			$sold = WPEXT_Dealpulse_Counter_Table::get_deal_sold_total( (int) $deal['id'], $key );
		}

		$percent = $goal > 0 ? min( 100, round( ( $sold / $goal ) * 100, 1 ) ) : 0;

		return array(
			'sold'    => $sold,
			'goal'    => $goal,
			'percent' => $percent,
		);
	}

	/**
	 * Resolve inventory goal from deal settings.
	 *
	 * @param array<string, mixed>      $inventory Inventory settings.
	 * @param int                       $product_id Product id.
	 * @param array<string, mixed>|null $deal Optional deal for counter lookups.
	 * @return int
	 */
	public static function get_inventory_goal( $inventory, $product_id = 0, $deal = null ) {
		if ( ! self::is_inventory_enabled( $inventory ) ) {
			return 0;
		}

		if ( is_array( $deal ) && $product_id > 0 ) {
			return self::resolve_progress_goal( $deal, $inventory, $product_id );
		}

		if ( ( $inventory['quantity_mode'] ?? 'custom' ) === 'existing' && $product_id && function_exists( 'wc_get_product' ) ) {
			$stock = self::get_product_stock_quantity( $product_id );
			if ( null !== $stock ) {
				return $stock;
			}
		}

		if ( isset( $inventory['quantity_amount'] ) && '' !== $inventory['quantity_amount'] ) {
			return absint( $inventory['quantity_amount'] );
		}

		return isset( $inventory['quantity_sold'] ) ? absint( $inventory['quantity_sold'] ) : 0;
	}

	/**
	 * Progress-bar goal: frozen stock_goal for existing mode, settings quantity for custom.
	 *
	 * @param array<string, mixed> $deal Deal.
	 * @param array<string, mixed> $inventory Inventory settings.
	 * @param int                  $product_id Product id.
	 * @return int
	 */
	private static function resolve_progress_goal( $deal, $inventory, $product_id ) {
		$mode = $inventory['quantity_mode'] ?? 'custom';

		if ( 'existing' === $mode && $product_id > 0 ) {
			self::ensure_existing_counter_baseline( $deal, $product_id, $inventory );

			$key = $deal['occurrence_key'] ?? '';
			$row = WPEXT_Dealpulse_Counter_Table::get( (int) ( $deal['id'] ?? 0 ), $product_id, $key );
			if ( $row && (int) ( $row['stock_goal'] ?? 0 ) > 0 ) {
				return (int) $row['stock_goal'];
			}

			$native = self::read_native_stock_quantity( $product_id );
			if ( null !== $native ) {
				return max( 0, $native );
			}

			return 0;
		}

		if ( isset( $inventory['quantity_amount'] ) && '' !== $inventory['quantity_amount'] ) {
			return absint( $inventory['quantity_amount'] );
		}

		return isset( $inventory['quantity_sold'] ) ? absint( $inventory['quantity_sold'] ) : 0;
	}

	/**
	 * Snapshot WooCommerce stock into the counter row for existing-quantity mode.
	 *
	 * @param array<string, mixed> $deal Deal.
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $inventory Inventory settings.
	 * @return void
	 */
	private static function ensure_existing_counter_baseline( $deal, $product_id, $inventory ) {
		$deal_id = (int) ( $deal['id'] ?? 0 );
		$product_id  = absint( $product_id );
		if ( $deal_id <= 0 || $product_id <= 0 ) {
			return;
		}

		$key = $deal['occurrence_key'] ?? '';
		$row = WPEXT_Dealpulse_Counter_Table::get( $deal_id, $product_id, $key );
		if ( $row && (int) ( $row['stock_goal'] ?? 0 ) > 0 ) {
			return;
		}

		$native = self::read_native_stock_quantity( $product_id );
		$goal   = null !== $native ? max( 0, (int) $native ) : 0;

		if ( $goal <= 0 && ! self::is_inventory_out_of_stock_setup_enabled( $inventory ) ) {
			return;
		}

		WPEXT_Dealpulse_Counter_Table::upsert(
			$deal_id,
			$product_id,
			$key,
			$row ? (int) $row['sold_units'] : 0,
			$goal,
			false
		);
	}

	/**
	 * Read WooCommerce stock for existing-quantity mode.
	 *
	 * @param int $product_id Product or variation id.
	 * @return int|null Null when stock cannot be resolved.
	 */
	public static function get_product_stock_quantity( $product_id ) {
		return self::read_native_stock_quantity( $product_id );
	}

	/**
	 * Summary.
	 * @param int $product_id Product id.
	 * @return array<string, mixed>|null
	 */
	private static function get_deal_from_counter_row( $product_id ) {
		global $wpdb;

		$table = WPEXT_Dealpulse_DB_Installer::counters_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deal_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT deal_id FROM %i WHERE product_id = %d ORDER BY updated_at DESC LIMIT 1",
				$table,
				absint( $product_id )
			)
		);

		if ( $deal_id <= 0 || ! class_exists( 'WPEXT_Dealpulse_Deal_Repository' ) ) {
			return null;
		}

		$deal = WPEXT_Dealpulse_Deal_Repository::get( $deal_id );
		if ( ! $deal ) {
			return null;
		}

		if ( class_exists( 'WPEXT_Dealpulse_Schedule_Resolver' ) ) {
			$deal['occurrence_key'] = WPEXT_Dealpulse_Schedule_Resolver::get_occurrence_key( $deal );
		}

		return $deal;
	}

	/**
	 * Summary.
	 * @param WC_Order_Item_Product $item Order line item.
	 * @return void
	 */
	private static function record_line_inventory( $item ) {
		$product_id = self::get_line_product_id( $item );
		if ( $product_id <= 0 ) {
			return;
		}

		if ( '' !== (string) $item->get_meta( self::ITEM_META_COUNTED, true ) ) {
			return;
		}

		$qty     = (int) $item->get_quantity();
		$deal_id = (int) $item->get_meta( self::ITEM_META_DEAL, true );
		$deal    = null;

		if ( $deal_id > 0 && class_exists( 'WPEXT_Dealpulse_Deal_Repository' ) ) {
			// Deal captured at checkout: count it even if the deal ended before payment.
			$deal = WPEXT_Dealpulse_Deal_Repository::get( $deal_id );
			if ( is_array( $deal ) ) {
				$deal['occurrence_key'] = (string) $item->get_meta( self::ITEM_META_KEY, true );
			}
		} else {
			$deal = WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( $product_id );
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			if ( ! $deal || ! $product || ! self::inventory_applies_to_product( $product, $deal ) ) {
				return;
			}
		}

		if ( ! is_array( $deal ) ) {
			return;
		}

		$inventory = $deal['settings']['inventory'] ?? array();
		if ( ! self::is_inventory_enabled( $inventory ) || $qty <= 0 ) {
			return;
		}

		$key  = (string) ( $deal['occurrence_key'] ?? '' );
		$goal = 0;

		if ( ( $inventory['quantity_mode'] ?? 'custom' ) === 'existing' ) {
			self::ensure_existing_counter_baseline( $deal, $product_id, $inventory );
			$row = WPEXT_Dealpulse_Counter_Table::get( (int) $deal['id'], $product_id, $key );
			if ( $row && (int) ( $row['stock_goal'] ?? 0 ) > 0 ) {
				$goal = (int) $row['stock_goal'];
			} else {
				$goal = self::resolve_progress_goal( $deal, $inventory, $product_id );
			}
		} else {
			$goal = self::resolve_progress_goal( $deal, $inventory, $product_id );
		}

		WPEXT_Dealpulse_Counter_Table::upsert(
			(int) $deal['id'],
			$product_id,
			$key,
			$qty,
			$goal,
			true
		);

		$item->update_meta_data( self::ITEM_META_DEAL, (int) $deal['id'] );
		$item->update_meta_data( self::ITEM_META_KEY, $key );
		$item->update_meta_data( self::ITEM_META_COUNTED, $qty );
		$item->save();

		do_action( 'wpext_dealpulse_inventory_updated', $deal, $product_id, $qty );

		self::maybe_end_deal( $deal, $key, $product_id );
	}

	/**
	 * Remaining deal units available for purchase.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @param int                  $product_id Product or variation id.
	 * @return int
	 */
	public static function get_remaining_units( $deal, $product_id = 0 ) {
		$inventory = $deal['settings']['inventory'] ?? array();
		$mode      = $inventory['quantity_mode'] ?? 'custom';

		// Existing mode sells from the live WooCommerce stock pool (counter sold is display-only).
		if ( 'existing' === $mode && $product_id > 0 ) {
			$native = self::read_native_stock_quantity( $product_id );
			if ( null !== $native ) {
				return max( 0, $native );
			}

			return 0;
		}

		$progress = self::get_progress( $deal, $product_id );

		return max( 0, (int) $progress['goal'] - (int) $progress['sold'] );
	}

	/**
	 * Whether deal inventory stock rules apply to this product.
	 *
	 * @param WC_Product|false|null $product Product.
	 * @return bool
	 */
	public static function product_has_deal_stock( $product ) {
		return null !== self::get_stock_context_for_product( $product );
	}

	/**
	 * Whether the product uses custom-quantity deal inventory (not native WC pool).
	 *
	 * @param WC_Product|false|null $product Product.
	 * @return bool
	 */
	public static function product_uses_custom_inventory( $product ) {
		$context = self::get_stock_context_for_product( $product );

		return is_array( $context ) && 'custom' === ( $context['quantity_mode'] ?? '' );
	}

	/**
	 * Remaining units a customer can purchase (null = no deal overlay).
	 *
	 * @param WC_Product|false|null $product Product.
	 * @return int|null
	 */
	public static function get_purchasable_remaining( $product ) {
		$context = self::get_stock_context_for_product( $product );
		if ( ! is_array( $context ) ) {
			return null;
		}

		$remaining = (int) $context['remaining'];
		if ( 'custom' === ( $context['quantity_mode'] ?? '' ) ) {
			$inventory = $context['deal']['settings']['inventory'] ?? array();
			if ( ! self::is_inventory_out_of_stock_setup_enabled( $inventory ) ) {
				$native = self::read_native_stock_quantity( (int) $product->get_id() );
				if ( null !== $native ) {
					$remaining = min( $remaining, $native );
				}
			}
		}

		return max( 0, $remaining );
	}

	/**
	 * Whether deal inventory rules apply to this product (respects out-of-stock setting).
	 *
	 * @param WC_Product|false|null $product Product.
	 * @param array<string, mixed>  $deal Optional deal row.
	 * @param array<string, mixed>  $inventory Optional inventory settings.
	 * @return bool
	 */
	public static function inventory_applies_to_product( $product, $deal = null, $inventory = null ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		if ( ! is_array( $inventory ) && is_array( $deal ) ) {
			$inventory = $deal['settings']['inventory'] ?? array();
		}

		if ( ! is_array( $inventory ) || ! self::is_inventory_enabled( $inventory ) ) {
			return false;
		}

		if ( ! is_array( $deal ) ) {
			$deal = WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( (int) $product->get_id() );
		}

		if ( ! $deal || ! apply_filters( 'wpext_dealpulse_is_stock_enable', true, $deal ) ) {
			return false;
		}

		return self::should_apply_deal_stock( $product, $deal, $inventory );
	}

	/**
	 * Summary.
	 * @param WC_Product|false|null $product Product.
	 * @return array{deal: array<string, mixed>, remaining: int, quantity_mode: string}|null
	 */
	public static function get_stock_context_for_product( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		$product_id = (int) $product->get_id();
		if ( $product_id <= 0 ) {
			return null;
		}

		if ( array_key_exists( $product_id, self::$stock_context_cache ) ) {
			$cached = self::$stock_context_cache[ $product_id ];

			return false === $cached ? null : $cached;
		}

		if (
			self::$applying_stock_filters
			|| isset( self::$stock_context_pending[ $product_id ] )
			|| (
				class_exists( 'WPEXT_Dealpulse_Deal_Engine' )
				&& WPEXT_Dealpulse_Deal_Engine::is_resolving_deals()
			)
		) {
			return null;
		}

		self::$stock_context_pending[ $product_id ] = true;

		$deal = WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( $product_id );
		if ( ! $deal ) {
			self::$stock_context_cache[ $product_id ] = false;
			unset( self::$stock_context_pending[ $product_id ] );

			return null;
		}

		$inventory = $deal['settings']['inventory'] ?? array();
		if ( ! self::is_inventory_enabled( $inventory ) ) {
			self::$stock_context_cache[ $product_id ] = false;
			unset( self::$stock_context_pending[ $product_id ] );

			return null;
		}

		if ( ! apply_filters( 'wpext_dealpulse_is_stock_enable', true, $deal ) ) {
			self::$stock_context_cache[ $product_id ] = false;
			unset( self::$stock_context_pending[ $product_id ] );

			return null;
		}

		if ( ! self::should_apply_deal_stock( $product, $deal, $inventory ) ) {
			self::$stock_context_cache[ $product_id ] = false;
			unset( self::$stock_context_pending[ $product_id ] );

			return null;
		}

		if ( ( $inventory['quantity_mode'] ?? 'custom' ) === 'existing' ) {
			self::ensure_existing_counter_baseline( $deal, $product_id, $inventory );
		}

		$context = array(
			'deal'      => $deal,
			'remaining'     => self::get_remaining_units( $deal, $product_id ),
			'quantity_mode' => (string) ( $inventory['quantity_mode'] ?? 'custom' ),
		);

		self::$stock_context_cache[ $product_id ] = $context;
		unset( self::$stock_context_pending[ $product_id ] );

		return $context;
	}

	/**
	 * Whether native stock reads are in progress (skip WC stock overlay hooks).
	 *
	 * @return bool
	 */
	public static function is_bypassing_stock_filters() {
		return self::$applying_stock_filters;
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function flush_stock_context_cache() {
		self::$stock_context_cache    = array();
		self::$stock_context_pending  = array();
		self::$applying_stock_filters = false;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $inventory Inventory settings.
	 * @return bool
	 */
	public static function is_inventory_out_of_stock_setup_enabled( $inventory ) {
		return 'yes' === ( $inventory['out_of_stock_setup'] ?? 'no' );
	}

	/**
	 * Summary.
	 * @param WC_Product           $product  Product.
	 * @param array<string, mixed> $deal Deal.
	 * @param array<string, mixed> $inventory Inventory settings.
	 * @return bool
	 */
	private static function should_apply_deal_stock( $product, $deal, $inventory ) {
		unset( $deal );

		$mode      = $inventory['quantity_mode'] ?? 'custom';
		$oos_setup = self::is_inventory_out_of_stock_setup_enabled( $inventory );
		$native    = self::read_native_stock_quantity( (int) $product->get_id() );
		$in_stock  = null === $native || $native > 0;

		if ( 'custom' === $mode ) {
			return $oos_setup || $in_stock;
		}

		if ( 'existing' !== $mode ) {
			return false;
		}

		return $oos_setup || $in_stock;
	}

	/**
	 * Read WooCommerce stock without deal filters (existing-quantity mode).
	 *
	 * @param int $product_id Product or variation id.
	 * @return int|null
	 */
	public static function read_native_stock_quantity( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		self::$applying_stock_filters = true;
		$product                      = wc_get_product( $product_id );

		if ( ! $product ) {
			self::$applying_stock_filters = false;

			return null;
		}

		if ( $product->managing_stock() ) {
			$qty                          = $product->get_stock_quantity( 'edit' );
			self::$applying_stock_filters = false;

			return null !== $qty ? max( 0, (int) $qty ) : null;
		}

		$stock_status = $product->get_stock_status( 'edit' );
		if ( 'instock' === $stock_status ) {
			$meta                         = get_post_meta( $product_id, '_stock', true );
			self::$applying_stock_filters = false;
			if ( '' !== $meta && null !== $meta && is_numeric( $meta ) ) {
				return max( 0, (int) $meta );
			}

			return null;
		}

		self::$applying_stock_filters = false;

		if ( 'outofstock' === $stock_status ) {
			return 0;
		}

		return null;
	}
}
