<?php
/**
 * Wires the courier features into WordPress / WooCommerce.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Support\Alerts;

final class ShippingModule {

	public const STATUS_CRON       = 'bulcom_courier_status_sync';

	/**
	 * Where the scheduling answer is remembered. Deliberately NOT under the bulcom_courier_ prefix:
	 * writing it would otherwise look like a courier's settings being saved and forget itself.
	 */
	private const TRACKS_OPTION = 'bulcom_cron_tracks';
	/** One status sync at a time: a run that outlasts the hourly tick must not overlap the next. */
	private const STATUS_LOCK      = 'bulcom_status_sync_lock';
	public const CREATE_HOOK       = 'bulcom_create_waybill';
	public const NOMENCLATURE_HOOK = 'bulcom_courier_nomenclature_sync';

	public static function register(): void {
		add_filter( 'woocommerce_shipping_methods', array( self::class, 'methods' ) );
		// A cart started before the delivery methods were renamed keeps the buyer's choice.
		add_action( 'woocommerce_cart_loaded_from_session', array( self::class, 'renamed_choice' ) );
		// The three heaviest of the checkout are hung by name, not built: ClassicDeliveryHooks and the
		// two beside it hold the hook lists, and the classes behind them are read the first time one of
		// those hooks fires. On a page that is not a cart or a checkout, that is never.
		Checkout\ClassicDeliveryHooks::register();
		Checkout\ClassicDeliveryHooks::register_own();
		( new Checkout\LockerPayment() )->register();
		( new Checkout\Abroad() )->register();
		OfficeAddress::register();
		( new Checkout\BlocksDeliveryFields() )->register();
		Checkout\CompactLayoutHooks::register();
		Checkout\DeliveryDisplayHooks::register();
		( new Checkout\OrderAddressCheckout() )->register();
		( new Checkout\OrderTracking() )->register();
		( new ReceiverFee() )->register();
		// Deliveries to the WooCommerce address (euShipments, BOX NOW home delivery) are saved by OrderAddressCheckout.
		( new \BulCommerce\Couriers\BoxNow\BoxNowWebhook() )->register();
		// By name, so the towns-and-offices controller is read on a REST request and not before.
		add_action( 'rest_api_init', array( Rest\LocalityController::class, 'add_routes' ) );
		// Products with no weight while a courier is asked for its real price: the shop is told once a day.
		WeightCheck::register();

		// Waybills made before the open-waybill mark existed are invisible to the hourly round.
		// Looked at once, in the admin, and then never again.
		OpenWaybillRepair::register();

		add_action( 'init', array( self::class, 'schedule' ) );
		foreach ( array( 'updated_option', 'added_option', 'deleted_option' ) as $changed ) {
			add_action( $changed, array( self::class, 'forget_tracking' ) );
		}
		add_filter( 'cron_schedules', array( self::class, 'cron_schedules' ) );
		add_action( self::STATUS_CRON, array( self::class, 'sync_statuses' ) );
		add_action( self::NOMENCLATURE_HOOK, array( self::class, 'sync_nomenclature' ) );
		add_action( self::NOMENCLATURE_HOOK . '_weekly', static fn() => self::sync_nomenclature( null, 'weekly' ) );
		add_action( self::NOMENCLATURE_HOOK . '_daily', static fn() => self::sync_nomenclature( null, 'daily' ) );
		add_action( self::NOMENCLATURE_HOOK . '_monthly', static fn() => self::sync_nomenclature( null, 'monthly' ) );
		add_action( self::CREATE_HOOK, array( self::class, 'create_now' ) );

		// The waybill is created when the order reaches the status a courier is set to. Both candidate
		// statuses are hooked and auto_create() checks the courier's own trigger inside, so this no longer
		// builds every courier profile and reads its settings on each request just to pick the hook.
		add_action( 'woocommerce_order_status_processing', array( self::class, 'auto_create' ), 20, 2 );
		add_action( 'woocommerce_order_status_completed', array( self::class, 'auto_create' ), 20, 2 );

		// Safety nets: a courier method must never produce an order that cannot be shipped.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'refuse_on_block_checkout' ), 5, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'check_delivery_saved' ), 99, 3 );
		// "As soon as the order is placed": before the payment step, so the waybill is in the order e-mails.
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'create_on_placement' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'create_on_placement' ), 20 );
		// An order paid online (or by bank) gets it once it is paid, never while the payment may still fail.
		add_action( 'woocommerce_payment_complete', array( self::class, 'create_after_payment' ), 20 );
		add_action( 'woocommerce_order_status_processing', array( self::class, 'create_after_payment' ), 20 );
		add_action( 'woocommerce_checkout_create_order_shipping_item', array( self::class, 'remember_package_items' ), 10, 4 );
		// Readable names for what the shipping line records; internal values hidden.
		add_filter( 'woocommerce_hidden_order_itemmeta', array( self::class, 'hidden_item_meta' ) );
		add_filter( 'woocommerce_order_item_display_meta_key', array( self::class, 'item_meta_label' ), 10, 2 );
		add_filter( 'woocommerce_order_item_display_meta_value', array( self::class, 'item_meta_value' ), 10, 3 );

		// Couriers refuse a waybill without the receiver's phone.
		add_filter( 'pre_option_woocommerce_checkout_phone_field', array( self::class, 'phone_required' ) );

		if ( is_admin() ) {
			// Three tiers by what the request reaches (see Plugin::boot). admin-ajax.php fires only
			// admin_init and wp_ajax_{action}; admin-post.php only admin_init and admin_post_{action};
			// neither fires admin_menu or the order-screen hooks.
			$ajax   = wp_doing_ajax();
			$screen = ! $ajax && 'admin-post.php' !== ( $GLOBALS['pagenow'] ?? '' );
			// Reached on AJAX: the courier settings (wp_ajax_bulcom_reveal_secret) and the shipment editor,
			// whose items_saved runs on the order-items AJAX save (woocommerce_saved_order_items).
			( new Admin\CourierSettingsPage() )->register();
			( new Admin\ShipmentEditor() )->register();
			// admin_post handlers: the waybill panel and the store-pickup screen.
			if ( ! $ajax ) {
				( new Admin\ShipmentPanel() )->register();
				( new StorePickup\StorePickup() )->register();
			}
			// Only a real admin page renders the orders column and the order-list bulk actions.
			if ( $screen ) {
				( new Admin\OrdersColumn() )->register();
				( new Admin\WaybillFinder() )->register();
			}
		}
	}

	/**
	 * While a courier is switched on, the checkout asks for the phone as required – on the
	 * classic and the block checkout. The WooCommerce setting itself is left as it is
	 * (and shown unchanged on its settings screens).
	 *
	 * @param mixed $pre
	 * @return mixed
	 */
	public static function phone_required( $pre ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $pre;
		}
		return CourierProfiles::enabled() ? 'required' : $pre;
	}

	/** The chosen delivery method of a session from before the rename, under its current name. */
	public static function renamed_choice(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$chosen = WC()->session->get( 'chosen_shipping_methods' );
		if ( ! is_array( $chosen ) ) {
			return;
		}
		$first   = \BulCommerce\Install\Schema::FIRST_PREFIX . '_';
		$renamed = array_map(
			static fn( $rate ) => is_string( $rate ) && str_starts_with( $rate, $first ) ? \BulCommerce\Install\Schema::PREFIX . '_' . substr( $rate, strlen( $first ) ) : $rate,
			$chosen
		);
		if ( $renamed !== $chosen ) {
			WC()->session->set( 'chosen_shipping_methods', $renamed );
		}
	}

	/** @param array<string,string> $methods */
	public static function methods( array $methods ): array {
		$methods['bulcom_econt_office']   = Methods\EcontOfficeMethod::class;
		$methods['bulcom_econt_locker']   = Methods\EcontLockerMethod::class;
		$methods['bulcom_econt_address']  = Methods\EcontAddressMethod::class;
		$methods['bulcom_speedy_office']  = Methods\SpeedyOfficeMethod::class;
		$methods['bulcom_speedy_locker']  = Methods\SpeedyLockerMethod::class;
		$methods['bulcom_speedy_address'] = Methods\SpeedyAddressMethod::class;
		$methods['bulcom_pigeon_office']  = Methods\PigeonOfficeMethod::class;
		$methods['bulcom_pigeon_locker']  = Methods\PigeonLockerMethod::class;
		$methods['bulcom_pigeon_address'] = Methods\PigeonAddressMethod::class;
		$methods['bulcom_boxnow_locker']  = Methods\BoxNowLockerMethod::class;
		$methods['bulcom_boxnow_address'] = Methods\BoxNowAddressMethod::class;
		// Pickup from the shop and the shop's own delivery — not couriers, self-contained (free core).
		$methods[ StorePickup\StorePickup::PICKUP_METHOD ]   = StorePickup\StorePickupMethod::class;
		$methods[ StorePickup\StorePickup::DELIVERY_METHOD ] = StorePickup\StoreDeliveryMethod::class;
		/**
		 * The WooCommerce shipping methods this plugin adds, keyed by method id. The paid edition adds
		 * its own couriers' methods here (euShipments), so the free code names no paid class.
		 *
		 * @param array<string,string> $methods
		 */
		return function_exists( 'apply_filters' ) ? apply_filters( 'bulcommerce_shipping_methods', $methods ) : $methods;
	}

	/**
	 * Records which cart lines a courier shipping line carries, so a waybill for a
	 * cart split into packages weighs only the parcels sent with that courier.
	 *
	 * @param \WC_Order_Item_Shipping $item
	 * @param int|string              $package_key
	 * @param array                   $package
	 * @param \WC_Order               $order
	 */
	public static function remember_package_items( $item, $package_key, $package, $order ): void {
		if ( ! $item instanceof \WC_Order_Item_Shipping || ! str_starts_with( (string) $item->get_method_id(), 'bulcom_' ) ) {
			return;
		}
		$lines = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $line ) {
			$lines[] = array(
				'product_id'   => (int) ( $line['product_id'] ?? 0 ),
				'variation_id' => (int) ( $line['variation_id'] ?? 0 ),
				'quantity'     => (float) ( $line['quantity'] ?? 0 ),
			);
		}
		$item->add_meta_data( WaybillService::PACKAGE_META, $lines, true );
		Admin\ShipmentEditor::tidy_items_meta_unsaved( $item );
		// A delivery the courier could not price is deliberately still offered, at nothing, so that a courier
		// briefly out of reach does not empty the checkout and lose the order (CourierMethod). The shop then
		// pays the courier its own tariff on the waybill - so it has to be able to see which orders those were.
		// The marker itself is dropped below with the rest of the checkout-only meta, which left no trace of it
		// on the order at all: a 0.00 courier fee from a table price looks exactly the same.
		if ( 'yes' === (string) $item->get_meta( '_bulcom_pending' ) && 0.0 === (float) $item->get_meta( '_bulcom_courier_fee' ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: the delivery method's name */
					__( '"%s" was placed without a delivery price: the courier could not be reached to price it, so the buyer was charged nothing for it and the courier will bill the shop its own tariff on the waybill. Check the price when you create the waybill.', 'bulcommerce' ),
					$item->get_method_title()
				)
			);
		}
		// Only the checkout display needs these.
		$item->delete_meta_data( '_bulcom_title' );
		$item->delete_meta_data( '_bulcom_pending' );
	}

	/**
	 * @param string[] $keys
	 * @return string[]
	 */
	public static function hidden_item_meta( $keys ) {
		// Shown as one readable block instead (Admin\ShipmentEditor), in view and edit mode alike.
		return array_merge( (array) $keys, array( '_bulcom_courier', '_bulcom_title', '_bulcom_pending', '_bulcom_price_source', '_bulcom_courier_fee', '_bulcom_receiver_pays', '_bulcom_delivery_date', '_bulcom_estimate', '_bulcom_desc', WaybillService::PACKAGE_META ), Admin\ShipmentEditor::LABEL_KEYS );
	}

	/**
	 * @param string        $label
	 * @param \WC_Meta_Data $meta
	 * @return string
	 */
	public static function item_meta_label( $label, $meta ) {
		return match ( is_object( $meta ) ? (string) $meta->key : '' ) {
			'_bulcom_price_source'  => __( 'Shipping price', 'bulcommerce' ),
			'_bulcom_courier_fee'   => __( 'Courier fee', 'bulcommerce' ),
			'_bulcom_receiver_pays' => __( 'Courier fee paid by', 'bulcommerce' ),
			// Stored in Bulgarian on the delivery line; shown in the language of whoever reads it.
			'Автомат'               => __( 'Parcel locker', 'bulcommerce' ),
			'Офис'                  => __( 'Office', 'bulcommerce' ),
			'Адрес'                 => __( 'Address', 'bulcommerce' ),
			default              => $label,
		};
	}

	/**
	 * @param string              $value
	 * @param \WC_Meta_Data       $meta
	 * @param \WC_Order_Item|null $item
	 * @return string
	 */
	public static function item_meta_value( $value, $meta, $item = null ) {
		$raw = is_object( $meta ) && is_scalar( $meta->value ) ? (string) $meta->value : '';
		return match ( is_object( $meta ) ? (string) $meta->key : '' ) {
			'_bulcom_price_source'  => Quote::SOURCE_LIVE === $raw ? __( 'from the courier at checkout', 'bulcommerce' ) : __( 'from the price table', 'bulcommerce' ),
			'_bulcom_courier_fee'   => html_entity_decode( wp_strip_all_tags( wc_price( (float) $raw, array( 'currency' => $item instanceof \WC_Order_Item && $item->get_order() ? $item->get_order()->get_currency() : '' ) ) ), ENT_QUOTES, 'UTF-8' ),
			'_bulcom_receiver_pays' => 'yes' === $raw ? __( 'the receiver, on delivery', 'bulcommerce' ) : __( 'us (the sender)', 'bulcommerce' ),
			default              => $value,
		};
	}

	/** Add the "once a month" cron recurrence (WordPress ships hourly…weekly, not monthly). */
	public static function cron_schedules( $schedules ) {
		if ( is_array( $schedules ) && ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array( 'interval' => 30 * DAY_IN_SECONDS, 'display' => __( 'Once a month', 'bulcommerce' ) );
		}
		return $schedules;
	}

	public static function schedule(): void {
		// Only while a courier actually tracks statuses: a shop with no courier, or none set to sync, got an
		// hourly event (and an hourly loopback request) for the life of the install, doing nothing but bail
		// at the top of sync_statuses(). On when there is something to do, retired when there is not - the way
		// the nomenclature refresh below already behaves.
		if ( self::tracks_statuses() ) {
			if ( ! wp_next_scheduled( self::STATUS_CRON ) ) {
				wp_schedule_event( time() + 300, 'hourly', self::STATUS_CRON );
			}
		} elseif ( wp_next_scheduled( self::STATUS_CRON ) ) {
			wp_unschedule_hook( self::STATUS_CRON );
		}
		self::schedule_nomenclature();
	}

	/**
	 * Whether any enabled courier is set to sync statuses and has the credentials to - the
	 * sync_statuses() test, and the only thing schedule() needs to know.
	 *
	 * Remembered, because schedule() runs on init - on every single request - and answering this from
	 * scratch built every courier profile and read every courier's settings to decide whether an
	 * hourly event should exist. The answer is forgotten the moment any courier's settings are saved,
	 * which is the only thing that can change it; and if it is ever stale the worst of it is an hourly
	 * job that bails at its first line, because sync_statuses() asks the couriers themselves again.
	 */
	private static function tracks_statuses(): bool {
		$remembered = get_option( self::TRACKS_OPTION, '' );
		if ( 'yes' === $remembered || 'no' === $remembered ) {
			return 'yes' === $remembered;
		}
		$answer = self::any_courier_tracks();
		update_option( self::TRACKS_OPTION, $answer ? 'yes' : 'no' );
		return $answer;
	}

	/**
	 * Forget what was worked out from the couriers' settings when those settings are saved: that is
	 * the one thing that changes either answer.
	 */
	public static function forget_tracking( $option = '' ): void {
		if ( is_string( $option ) && str_starts_with( $option, 'bulcom_courier_' ) ) {
			delete_option( self::TRACKS_OPTION );
			Checkout\MapScript::forget();
		}
	}

	/**
	 * Asked straight of the couriers, with no remembering in between: the Help screen reports on
	 * this, and a screen that tells a shop owner everything is in order has to be reading the
	 * truth rather than an answer written down earlier.
	 */
	public static function any_courier_tracks(): bool {
		// The real couriers only: pickup from the shop answers yes to both tests and has nothing to poll,
		// so counting it kept the hourly job scheduled for the life of a shop that uses no courier at all.
		foreach ( CourierProfiles::couriers_enabled() as $profile ) {
			if ( $profile->yes( 'sync_statuses' ) && $profile->has_credentials() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The automatic refresh of localities and offices is a paid-edition feature; the free edition
	 * refreshes on demand only (the "Refresh" button on each courier). Each cadence (daily, weekly,
	 * monthly) has its own event that refreshes the couriers the merchant set to it per courier; a
	 * courier on "off" matches no cadence and is only ever refreshed by hand.
	 */
	private static function schedule_nomenclature(): void {
		// An earlier build scheduled one global recurring event (no arguments); the per-courier one-off
		// syncs carry a courier id as argument and are left alone.
		if ( wp_next_scheduled( self::NOMENCLATURE_HOOK ) ) {
			wp_clear_scheduled_hook( self::NOMENCLATURE_HOOK );
		}
		$pro = \BulCommerce\Edition::is_pro();
		foreach ( array( 'daily', 'weekly', 'monthly' ) as $cadence ) {
			$hook = self::NOMENCLATURE_HOOK . '_' . $cadence;
			if ( $pro ) {
				if ( ! wp_next_scheduled( $hook ) ) {
					wp_schedule_event( time() + 3600, $cadence, $hook );
				}
			} elseif ( wp_next_scheduled( $hook ) ) {
				wp_unschedule_hook( $hook );
			}
		}
	}

	/**
	 * The block checkout has no office/address picker; if a cached courier rate
	 * still reaches it, stop the order with a clear message instead of creating
	 * an order without delivery details.
	 *
	 * @param \WC_Order $order
	 */
	public static function refuse_on_block_checkout( $order, $request ): void {
		if ( ! $order instanceof \WC_Order || ( $request instanceof \WP_REST_Request && 'POST' !== $request->get_method() ) ) {
			return;
		}
		$delivery = Delivery::from_order( $order );
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			// A courier picker method with no delivery saved, or one whose office/address is missing, would
			// only fail later at the waybill: stop the order now instead of creating it incomplete.
			if ( self::method_needs_picker( (string) $item->get_method_id() ) && ! ( $delivery && $delivery->is_complete() ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
					'bulcom_courier_needs_classic_checkout',
					esc_html__( 'This delivery option needs an office or address to be chosen, which is not possible on this checkout. Please choose another delivery option or contact the store.', 'bulcommerce' ),
					400
				);
			}
		}
	}

	/**
	 * Pickup, however it is implemented: WooCommerce's own two pickup methods and the shop's own
	 * "pickup from the shop" (the paid edition picks between several shops, the free one has the single
	 * shop's address). Nothing is delivered and no address is needed.
	 */
	public static function is_pickup_method( string $rate_or_method_id ): bool {
		return in_array( explode( ':', $rate_or_method_id )[0], self::pickup_methods(), true );
	}

	/**
	 * The pickup method ids themselves, for the places that need the list rather than a test
	 * (the checkout script that hides the address rows).
	 *
	 * @return string[]
	 */
	public static function pickup_methods(): array {
		return array( 'local_pickup', 'pickup_location', StorePickup\StorePickup::PICKUP_METHOD );
	}

	/**
	 * Whether this method's destination is chosen in the plugin's own picker — a courier office, a parcel
	 * locker or a looked-up street — so an order with nothing picked has no address to ship to and must be
	 * stopped at the checkout rather than at the waybill.
	 *
	 * Only the courier methods do that. The shop's own pickup and its own delivery are ours too, and take
	 * no WooCommerce address either, but there is nothing to pick: pickup is collected at the shop, and the
	 * shop's delivery goes to the address the buyer typed. Asking "is the id ours and not a
	 * WooCommerce-address method" refused both of them, so neither could be ordered at all.
	 *
	 * @param string $rate_or_method_id a chosen rate id ("method:instance") or a bare method id.
	 */
	public static function method_needs_picker( string $rate_or_method_id ): bool {
		$method_id = explode( ':', $rate_or_method_id )[0];
		$class     = self::methods( array() )[ $method_id ] ?? null;
		return is_string( $class )
			&& is_subclass_of( $class, Methods\ProfileMethod::class )
			&& ! self::method_uses_wc_address( $method_id );
	}

	/** Methods of couriers that take the ordinary WooCommerce address work on any checkout. */
	public static function method_uses_wc_address( string $method_id ): bool {
		$class = self::methods( array() )[ $method_id ] ?? null;
		if ( ! $class || ! is_subclass_of( $class, Methods\ProfileMethod::class ) ) {
			return false;
		}
		if ( is_subclass_of( $class, Methods\UsesOrderAddress::class ) ) {
			return true;
		}
		$courier = preg_match( '/^bulcom_([a-z0-9]+)_/', $method_id, $m ) ? $m[1] : '';
		return (bool) ( CourierProfiles::all()[ $courier ] ?? null )?->uses_wc_address();
	}

	/** @param \WC_Order|null $order */
	public static function check_delivery_saved( $order_id, $posted = array(), $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		$delivery = $order instanceof \WC_Order ? Delivery::from_order( $order ) : null;
		if ( ! $order instanceof \WC_Order || ( $delivery && $delivery->is_complete() ) ) {
			return;
		}
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			// No delivery saved, or one missing its office/address: flag it so the shop fixes it before shipping.
			if ( self::method_needs_picker( (string) $item->get_method_id() ) ) {
				Alerts::raise( __( 'The order uses a courier delivery method but has no office or address saved. Contact the customer and add the delivery details before shipping.', 'bulcommerce' ), $order );
				return;
			}
		}
	}

	public static function unschedule(): void {
		// Every event of each hook, also the per-courier ones scheduled with arguments.
		wp_unschedule_hook( self::STATUS_CRON );
		wp_unschedule_hook( self::NOMENCLATURE_HOOK . '_weekly' );
		wp_unschedule_hook( self::NOMENCLATURE_HOOK . '_daily' );
		wp_unschedule_hook( self::NOMENCLATURE_HOOK . '_monthly' );
		wp_unschedule_hook( self::NOMENCLATURE_HOOK );
	}

	public static function sync_statuses(): void {
		$tracked = array_filter( CourierProfiles::enabled(), static fn( CourierProfile $p ) => $p->yes( 'sync_statuses' ) && $p->has_credentials() );
		if ( ! $tracked ) {
			return;
		}
		// Do not let a slow run (a courier API that stalls, a long queue) overlap the next hourly tick:
		// both would refresh the same waybills and double the courier calls. The lock clears itself after
		// 15 minutes in case the process is killed before the finally releases it.
		if ( get_transient( self::STATUS_LOCK ) ) {
			return;
		}
		set_transient( self::STATUS_LOCK, 1, 15 * MINUTE_IN_SECONDS );
		try {
			self::refresh_tracked( $tracked );
			// The same question for the other shop's parcels. FluentCart refreshes tracking only when the
			// merchant presses the button on an order, so without this a FluentCart parcel stayed where it
			// was the day it was sent - and the cash-on-delivery report and the risk network's reporting
			// both read exactly that.
			\BulCommerce\FluentCart\StatusSync::refresh( $tracked );
		} finally {
			delete_transient( self::STATUS_LOCK );
		}
	}

	/**
	 * Refresh the open waybills of the tracked couriers, least recently updated first.
	 *
	 * @param array<string,CourierProfile> $tracked
	 */
	private static function refresh_tracked( array $tracked ): void {
		// The orders are WooCommerce's, and since 1.6.1 there are shops without it. wc_get_orders() does
		// not exist there, so this hourly job died with a fatal on every tick - and a fatal takes down
		// the whole wp-cron request, so whatever else was due in the same run (the accountant's digest,
		// the licence check, the Guard scan) did not run either. All of it invisible: nobody reads a
		// cron request's output. The FluentCart half of the round is a pass of its own, after this one.
		if ( ! \BulCommerce\Store::has_woo() ) {
			return;
		}
		// Least recently updated first: every checked order is saved, so the queue rotates
		// and waybills that never resolve cannot starve newer ones.
		$orders = wc_get_orders(
			array(
				'limit'      => 100,
				// Only couriers that are tracked: waybills of others would fill the queue and starve them.
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- open waybills of tracked couriers only.
					'relation' => 'AND',
					array(
						'key'   => WaybillService::OPEN_META,
						'value' => 'yes',
					),
					array_merge(
						array( 'relation' => 'OR' ),
						array_map(
							static fn( string $courier ) => array(
								'key'     => WaybillService::NUMBER_META,
								'value'   => $courier . ':',
								'compare' => 'LIKE',
							),
							array_keys( $tracked )
						)
					),
				),
				'orderby'    => 'modified',
				'order'      => 'ASC',
			)
		);
		$orders = array_values(
			array_filter(
				$orders,
				static fn( \WC_Order $o ) => isset( $tracked[ WaybillService::active( $o )?->courier ?? '' ] )
			)
		);
		if ( $orders ) {
			( new WaybillService() )->refresh( $orders );
		}
	}

	/** Refresh localities and offices of every enabled courier (or the one given). */
	/**
	 * @param string|null $courier_id one courier, or every enabled one
	 * @param string|null $every      only the couriers refreshed on this cadence ("daily", "weekly")
	 */
	public static function sync_nomenclature( $courier_id = null, $every = null ): void {
		$profiles = is_string( $courier_id ) && '' !== $courier_id ? array_intersect_key( CourierProfiles::enabled(), array( $courier_id => true ) ) : CourierProfiles::enabled();
		foreach ( $profiles as $profile ) {
			if ( ! $profile->has_credentials() || ( is_string( $every ) && $profile->sync_every() !== $every ) ) {
				continue;
			}
			try {
				$profile->sync_data();
			} catch ( \Throwable $e ) {
				// A stale list keeps working; only a missing list stops the methods, so alert in that case.
				if ( ! $profile->data_loaded() ) {
					// When the courier refuses the credentials, say what to check — otherwise the bare
						// "access denied" leaves the merchant guessing (the log fills with it every request).
						$hint = $e instanceof CourierError && CourierError::REFUSED === $e->kind
							? ' ' . __( 'Check the API username and password (the login for your own account with the courier) and that the account has API access enabled - the same login must work on the courier\'s own site.', 'bulcommerce' )
							: '';
						Alerts::raise( sprintf( /* translators: %s: courier */ __( '%s localities and offices could not be loaded, so its delivery methods are not offered yet:', 'bulcommerce' ), $profile->name() ) . ' ' . $e->getMessage() . $hint );
				} elseif ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->warning( $profile->name() . ' nomenclature refresh failed: ' . $e->getMessage(), array( 'source' => 'bulcommerce-shipping' ) );
				}
			}
		}
	}

	/**
	 * Queue waybill creation on status change, so a customer placing an order
	 * never waits for the courier API.
	 *
	 * @param \WC_Order|null $order
	 */
	public static function auto_create( int $order_id, $order = null ): void {
		$order    = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		$delivery = $order instanceof \WC_Order ? Delivery::from_order( $order ) : null;
		if ( ! $delivery || WaybillService::active( $order ) || WaybillService::uncertain( $order ) ) {
			return;
		}
		// The delivery must belong to the shipping method actually on the order.
		$matches = false;
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			$matches = $matches || str_starts_with( (string) $item->get_method_id(), 'bulcom_' . $delivery->courier . '_' );
		}
		if ( ! $matches ) {
			return;
		}
		// Each courier has its own trigger status.
		$profile = CourierProfiles::all()[ $delivery->courier ] ?? null;
		if ( ! $profile || ! $profile->enabled() || ! $order->has_status( $profile->get( 'auto_create_status' ) ) ) {
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::CREATE_HOOK, array( 'order_id' => $order->get_id() ), 'bulcommerce' );
			return;
		}
		self::create_now( $order->get_id() );
	}

	/**
	 * @param \WC_Order|int $order_or_id
	 * @param mixed         $posted
	 * @param mixed         $order
	 */
	public static function create_on_placement( $order_or_id, $posted = null, $order = null ): void {
		$order = $order_or_id instanceof \WC_Order ? $order_or_id : ( $order instanceof \WC_Order ? $order : wc_get_order( (int) $order_or_id ) );
		if ( $order instanceof \WC_Order && 'cod' !== $order->get_payment_method() && $order->needs_payment() ) {
			return; // unpaid yet: create_after_payment() takes over
		}
		self::create_if_placed_setting( $order );
	}

	/** @param int|\WC_Order $order_id */
	public static function create_after_payment( $order_id ): void {
		$order = $order_id instanceof \WC_Order ? $order_id : wc_get_order( (int) $order_id );
		if ( $order instanceof \WC_Order && 'cod' !== $order->get_payment_method() ) {
			self::create_if_placed_setting( $order );
		}
	}

	private static function create_if_placed_setting( $order ): void {
		$delivery = $order instanceof \WC_Order ? Delivery::from_order( $order ) : null;
		$profile  = $delivery ? ( CourierProfiles::all()[ $delivery->courier ] ?? null ) : null;
		if ( ! $profile || ! $profile->enabled() || 'placed' !== $profile->get( 'auto_create_status' ) ) {
			return;
		}
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( str_starts_with( (string) $item->get_method_id(), 'bulcom_' . $delivery->courier . '_' ) ) {
				self::create_now( $order->get_id() );
				return;
			}
		}
	}

	public static function create_now( $order_id ): void {
		$order = wc_get_order( is_array( $order_id ) ? (int) ( $order_id['order_id'] ?? 0 ) : (int) $order_id );
		if ( ! $order instanceof \WC_Order || WaybillService::active( $order ) || WaybillService::uncertain( $order ) ) {
			return;
		}
		// The order may have been cancelled or refunded between queueing this waybill and running it (the
		// status is only checked when the job is scheduled): do not ship an order that is no longer live.
		if ( $order->has_status( array( 'cancelled', 'refunded', 'failed', 'trash' ) ) ) {
			return;
		}
		try {
			( new WaybillService() )->create( $order );
		} catch ( \Throwable $e ) {
			// WaybillService already alerted for courier errors.
			if ( ! $e instanceof CourierError ) {
				Alerts::raise( __( 'Waybill was not created', 'bulcommerce' ) . ': ' . $e->getMessage(), $order );
			}
		}
	}
}
