<?php
/**
 * Fiscal printer integration: settings, order box section, REST endpoints for
 * the admin screens, optional automatic printing (server mode).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Fiscal;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Store;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\CalculationException;
use BulCommerce\Vat\Money;

final class FiscalModule {

	public function __construct( private ?FiscalService $service = null ) {}

	/** Built on first use, so merely registering the module never constructs the service graph. */
	private function service(): FiscalService {
		return $this->service ??= new FiscalService();
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_filter( 'option_page_capability_bulcom_fiscal_group', static fn() => 'manage_woocommerce' );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'bulcommerce_order_panel_documents', array( $this, 'render_panel' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		$s = FiscalSettings::all();
		if ( 'yes' === $s['enabled'] && 'server' === $s['mode'] && 'manual' !== $s['auto_status'] ) {
			add_action( 'woocommerce_order_status_' . $s['auto_status'], array( $this, 'queue_auto_print' ), 20, 2 );
			if ( 'completed' !== $s['auto_status'] ) {
				// Cash on delivery is paid when the parcel is delivered: its receipt waits for that.
				add_action( 'woocommerce_order_status_completed', array( $this, 'queue_auto_print' ), 20, 2 );
			}
		}
		add_action( 'bulcom_fiscal_auto_print', array( $this, 'auto_print' ), 10, 2 );
		// An order's fiscal receipts live on the order: deleting it would erase them.
		add_action( 'woocommerce_before_delete_order', array( $this, 'keep_on_delete' ), 10, 2 );
		add_action( 'before_delete_post', array( $this, 'keep_on_delete' ), 10, 2 );
		// The two corrections of a sale are separate: the invoice gets a credit note, the fiscal receipt a reversal.
		add_action( 'woocommerce_order_refunded', array( $this, 'refund_needs_reversal' ), 20, 2 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'refund_needs_reversal' ), 20 );
		// Whether a sale needs a fiscal receipt follows the payment method, not the buyer.
		add_action( 'woocommerce_order_status_processing', array( $this, 'payment_needs_receipt' ), 30 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'payment_needs_receipt' ), 30 );
	}

	/** Where the fiscal records of deleted orders are kept. */
	public const KEPT_OPTION = 'bulcom_fiscal_kept';

	/**
	 * Before an order is deleted, its fiscal receipts, reversals and refunds are copied aside: they
	 * are records of the fiscal device the shop must keep.
	 *
	 * @param int|string $id
	 * @param mixed      $object the order (HPOS) or post
	 */
	public function keep_on_delete( $id, $object = null ): void {
		if ( $object instanceof \WP_Post && ! in_array( $object->post_type, array( 'shop_order', 'shop_order_placehold' ), true ) ) {
			return;
		}
		// With HPOS and its compatibility sync both hooks fire for one deletion: the copy is taken once.
		static $kept_ids = array();
		if ( isset( $kept_ids[ (int) $id ] ) ) {
			return;
		}
		$kept_ids[ (int) $id ] = true;
		$native                = $object instanceof \WC_Order ? $object : wc_get_order( (int) $id );
		if ( ! $native instanceof \WC_Order || $native instanceof \WC_Order_Refund ) {
			return;
		}
		$order = SaleOrders::of( $native );
		if ( ! $order || ! ( FiscalService::receipt( $order ) || FiscalService::reversal( $order ) || $order->get_meta( '_bulcom_fiscal_history' ) ) ) {
			return;
		}
		$kept                        = get_option( self::KEPT_OPTION, array() );
		$kept                        = is_array( $kept ) ? $kept : array();
		$kept[ $order->get_id() ] = array(
			'number'   => $order->get_order_number(),
			'date'     => $native->get_date_created() ? $native->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
			'total'    => (string) $order->get_total(),
			'payment'  => $order->get_payment_method(),
			'receipt'  => FiscalService::receipt( $order ),
			'reversal' => FiscalService::reversal( $order ),
			'partial'  => FiscalService::partial_reversals( $order ),
			'history'  => $order->get_meta( '_bulcom_fiscal_history' ),
			'late'     => $order->get_meta( FiscalService::UNRECORDED_META ), // receipts the printer reported after they were expected
			'refunds'  => array_map(
				static fn( \WC_Order_Refund $r ) => array(
					'id'     => $r->get_id(),
					'amount' => (string) $r->get_amount(),
					'date'   => $r->get_date_created() ? $r->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
				),
				$native->get_refunds()
			),
			'deleted'  => current_datetime()->format( 'Y-m-d H:i:s' ),
		);
		update_option( self::KEPT_OPTION, $kept, false );
	}

	/**
	 * A refund or a cancellation of a sale that carries a fiscal receipt: the receipt is
	 * corrected with a reversal of its own, which a credit note does not replace.
	 *
	 * @param int $order_id
	 */
	public function refund_needs_reversal( $order_id ): void {
		$order = SaleOrders::find( (int) $order_id, Store::WOO );
		self::reversal_due( $order );
	}

	/**
	 * A refund or cancellation of an order that carries a receipt: say so once, whichever shop it is.
	 *
	 * Printing it is the merchant's own act at the device, so this is a reminder and nothing more.
	 */
	public static function reversal_due( ?SaleOrder $order ): void {
		if ( ! $order || ! FiscalService::receipt( $order ) || FiscalService::reversal( $order ) || ( $order->refunds() && ! FiscalService::unreversed_refunds( $order ) ) ) {
			return; // no receipt, reversed already, or every refund has its reversal
		}
		Alerts::raise_once(
			// The shop as well as the order: both shops number their orders from 1, and one shop's
			// reminder must never stand in for the other's.
			'fiscal_reversal_' . $order->shop() . '_' . $order->get_id(),
			sprintf(
				/* translators: 1: order number, 2: fiscal receipt number */
				__( 'Order %1$s was refunded, and it has fiscal receipt %2$s. Print a reversal (storno) of that receipt: a credit note corrects the invoice, not the fiscal receipt.', 'bulcommerce' ),
				$order->get_order_number(),
				(string) ( FiscalService::receipt( $order )['receipt_number'] ?? '' )
			),
			DAY_IN_SECONDS,
			$order
		);
	}

	/**
	 * A paid order whose payment is reported to the NRA as recorded with a fiscal receipt,
	 * but none was printed here.
	 *
	 * @param int $order_id
	 */
	public function payment_needs_receipt( $order_id ): void {
		self::receipt_due( SaleOrders::find( (int) $order_id, Store::WOO ) );
	}

	/**
	 * A paid order the NRA is told was recorded with a fiscal receipt, and none was printed: said once.
	 */
	public static function receipt_due( ?SaleOrder $order ): void {
		if ( ! $order || ! FiscalSettings::enabled() || FiscalService::receipt( $order ) || FiscalService::pending( $order ) ) {
			return; // printed, or a print is under way
		}
		$codes = \BulCommerce\Nra\AuditSettings::for_order( $order );
		if ( ! $codes || 6 !== (int) $codes['paym'] ) {
			return; // reported as a payment that needs no fiscal receipt from the shop
		}
		// Cash on delivery is paid on delivery: its receipt is due when the order completes, not before.
		if ( self::is_cod( $order ) && ! $order->has_status( 'completed' ) ) {
			return;
		}
		// Printing on this very status is queued (auto_print runs after this hook, on its own request):
		// warning now would be false; a print that then fails raises its own alert.
		$s = FiscalSettings::all();
		if ( 'server' === $s['mode'] && 'manual' !== $s['auto_status'] && ( $order->has_status( $s['auto_status'] ) || $order->has_status( 'completed' ) ) ) {
			return;
		}
		Alerts::raise_once(
			'fiscal_receipt_' . $order->shop() . '_' . $order->get_id(),
			sprintf(
				/* translators: 1: order number, 2: payment method */
				__( 'Order %1$s is paid by %2$s, which you report to the NRA as a payment recorded with a fiscal receipt, but no fiscal receipt was printed for it.', 'bulcommerce' ),
				$order->get_order_number(),
				$order->get_payment_method_title() ?: $order->get_payment_method()
			),
			DAY_IN_SECONDS,
			$order
		);
	}

	/** Whether this order is paid when the parcel is handed over - each shop's own word for it. */
	private static function is_cod( SaleOrder $order ): bool {
		return \BulCommerce\Nra\AuditSettings::is_cod_method( $order->get_payment_method() );
	}

	public function register_setting(): void {
		register_setting(
			'bulcom_fiscal_group',
			FiscalSettings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( FiscalSettings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Printing waits for the device, so it never runs inside the status change
	 * (e.g. a payment gateway's callback): it is queued.
	 *
	 * @param \WC_Order|null $order
	 */
	public function queue_auto_print( $order_id, $order = null ): void {
		self::queue( (int) $order_id, Store::WOO );
	}

	/**
	 * Queue the printing of one order's receipt. The shop travels with the id, and a queued job from
	 * before this existed carries none - which is WooCommerce, as it was then.
	 */
	public static function queue( int $order_id, string $shop ): void {
		$args = array( $order_id, $shop );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			// One job per order: two events about the same payment would otherwise queue two prints,
			// and the second of them can only end in a refusal.
			if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'bulcom_fiscal_auto_print', $args, 'bulcommerce' ) ) {
				return;
			}
			as_enqueue_async_action( 'bulcom_fiscal_auto_print', $args, 'bulcommerce' );
			return;
		}
		if ( ! wp_next_scheduled( 'bulcom_fiscal_auto_print', $args ) ) {
			wp_schedule_single_event( time(), 'bulcom_fiscal_auto_print', $args );
		}
	}

	/**
	 * @param int|string $order_id
	 * @param string     $shop
	 */
	public function auto_print( $order_id, $shop = Store::WOO ): void {
		$shop  = Store::FLUENT === $shop ? Store::FLUENT : Store::WOO;
		$order = SaleOrders::find( (int) $order_id, $shop );
		if ( ! $order || FiscalService::receipt( $order ) || FiscalService::pending( $order ) ) {
			return;
		}
		// Only a payment the shop records with a fiscal receipt (bank transfer, card and postal money
		// transfer need none), and cash on delivery only once it is paid (the order completed).
		$codes = \BulCommerce\Nra\AuditSettings::for_order( $order );
		if ( ! $codes || 6 !== (int) $codes['paym'] || ( self::is_cod( $order ) && ! $order->has_status( 'completed' ) ) ) {
			return;
		}
		// A receipt is built from the order's own lines and must equal get_total(), which WooCommerce does
		// NOT reduce when a refund is recorded - so a partly refunded order would auto-print a sale receipt
		// for the full original amount and over-report the sale to the NRA. The net amount collected cannot
		// be guessed safely from here, so the automatic print stands aside and the shop is told to issue the
		// receipt by hand for what was actually taken (the same "alert rather than guess" the credit note
		// takes on an ambiguous refund).
		if ( (float) $order->get_total_refunded() > 0 ) {
			Alerts::raise(
				/* translators: %s: order number */
				sprintf( __( 'Order %s has a refund, so its fiscal receipt was not printed automatically - the amount collected is no longer the order total. Issue the receipt by hand for what was actually taken.', 'bulcommerce' ), $order->get_order_number() ),
				$order
			);
			return;
		}
		try {
			$this->service()->print_on_server( $order, 'receipt' );
		} catch ( \Throwable $e ) {
			/* translators: %s: error */
			Alerts::raise( sprintf( __( 'The fiscal receipt was not printed automatically: %s', 'bulcommerce' ), $e->getMessage() ), $order );
		}
	}

	public function routes(): void {
		$order_route = static fn( string $path, callable $callback ) => register_rest_route(
			'bulcom/v1',
			'/fiscal/orders/(?P<id>\d+)/' . $path,
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn( \WP_REST_Request $r ) => current_user_can( 'edit_shop_order', (int) $r['id'] ) || current_user_can( 'edit_shop_orders' ) || current_user_can( \BulCommerce\Admin\AdminApp::CAPABILITY ),
				'callback'            => $callback,
			)
		);
		$order_route( 'prepare', array( $this, 'rest_prepare' ) );
		$order_route( 'result', array( $this, 'rest_result' ) );
		$order_route( 'print', array( $this, 'rest_print' ) );
		$order_route( 'resolve', array( $this, 'rest_resolve' ) );
		register_rest_route(
			'bulcom/v1',
			'/fiscal/printers',
			array(
				'methods'             => 'GET',
				'permission_callback' => static fn() => current_user_can( \BulCommerce\Admin\AdminApp::CAPABILITY ),
				'callback'            => array( $this, 'rest_printers' ),
			)
		);
	}

	/**
	 * The order a request is about.
	 *
	 * The shop comes with the request, because an order id is a shop's own counting; a request that
	 * names none is WooCommerce's, which is what every request was before there was a second shop.
	 */
	private static function order( \WP_REST_Request $request ): SaleOrder {
		$shop  = Store::FLUENT === sanitize_key( (string) ( $request['shop'] ?? '' ) ) ? Store::FLUENT : Store::WOO;
		$order = SaleOrders::find( (int) $request['id'], $shop );
		if ( ! $order ) {
			throw new CalculationException( __( 'Order not found.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $order;
	}

	private static function error( \Throwable $e ): \WP_Error {
		return new \WP_Error( 'bulcom_fiscal', $e->getMessage(), array( 'status' => 400 ) );
	}

	public function rest_prepare( \WP_REST_Request $request ) {
		try {
			return rest_ensure_response( $this->service()->prepare( self::order( $request ), 'reversal' === $request['kind'] ? 'reversal' : 'receipt', sanitize_key( (string) ( $request['reason'] ?? 'refund' ) ) ) );
		} catch ( \Throwable $e ) {
			return self::error( $e );
		}
	}

	public function rest_result( \WP_REST_Request $request ) {
		try {
			if ( 'browser' !== FiscalSettings::all()['mode'] ) {
				throw new CalculationException( __( 'Receipts are printed by the web server in this shop\'s settings.', 'bulcommerce' ) );
			}
			$response = $request['response'];
			if ( is_array( $response ) && isset( $response['transport_error'] ) ) {
				$outcome = array(
					'result'   => ErpNetClient::UNCERTAIN,
					'receipt'  => array( 'task' => sanitize_text_field( (string) ( $response['taskId'] ?? '' ) ) ),
					'messages' => array( sanitize_text_field( (string) $response['transport_error'] ) ),
				);
			} elseif ( is_array( $response ) && 'finished' === ( $response['taskStatus'] ?? '' ) ) {
				$outcome = ErpNetClient::parse( $response['result'] ?? null );
			} else {
				$outcome = ErpNetClient::parse( $response );
			}
			$result = $this->service()->record( self::order( $request ), sanitize_text_field( (string) $request['usn'] ), $outcome );
			return rest_ensure_response(
				array(
					'result'   => $result,
					'messages' => $outcome['messages'],
				)
			);
		} catch ( \Throwable $e ) {
			return self::error( $e );
		}
	}

	public function rest_print( \WP_REST_Request $request ) {
		try {
			$order  = self::order( $request );
			$result = $this->service()->print_on_server( $order, 'reversal' === $request['kind'] ? 'reversal' : 'receipt', sanitize_key( (string) ( $request['reason'] ?? 'refund' ) ) );
			return rest_ensure_response( array( 'result' => $result ) );
		} catch ( \Throwable $e ) {
			return self::error( $e );
		}
	}

	public function rest_resolve( \WP_REST_Request $request ) {
		try {
			$this->service()->resolve_uncertain( self::order( $request ), rest_sanitize_boolean( $request['printed'] ), sanitize_text_field( (string) $request['usn'] ), sanitize_text_field( (string) $request['receipt_number'] ), sanitize_text_field( (string) $request['fiscal_memory'] ), sanitize_text_field( (string) $request['receipt_datetime'] ) );
			return rest_ensure_response( array( 'ok' => true ) );
		} catch ( \Throwable $e ) {
			return self::error( $e );
		}
	}

	public function rest_printers() {
		try {
			return rest_ensure_response( ( new ErpNetClient( CourierProfile::transport(), FiscalSettings::all()['server_url'] ) )->printers() );
		} catch ( \Throwable $e ) {
			return self::error( $e );
		}
	}

	public function assets( string $hook ): void {
		if ( ! FiscalSettings::enabled() && ! str_contains( $hook, 'bulcom-settings' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$orders = $screen && ( 'shop_order' === $screen->id || str_contains( (string) $screen->id, 'wc-orders' ) );
		if ( ! $orders && ! str_contains( $hook, 'bulcom-settings' ) ) {
			return;
		}
		$s = FiscalSettings::all();
		wp_enqueue_script( 'bulcom-fiscal', BULCOMMERCE_URL . 'assets/js/fiscal.js', array( 'wp-api-fetch' ), BULCOMMERCE_VERSION, true );
		wp_localize_script(
			'bulcom-fiscal',
			'bulcomFiscal',
			array(
				'mode'      => $s['mode'],
				'serverUrl' => $s['server_url'],
				'i18n'      => array(
					'printing'    => __( 'Printing…', 'bulcommerce' ),
					'printed'     => __( 'The fiscal receipt was printed.', 'bulcommerce' ),
					'refused'     => __( 'The fiscal receipt was not printed:', 'bulcommerce' ),
					'uncertain'   => __( 'It is not known whether the receipt was printed. Check the fiscal device, then confirm on the order.', 'bulcommerce' ),
					'unreachable' => __( 'The ErpNet.FP server could not be reached from this computer. Is it running, and does its Web Access setting allow this site?', 'bulcommerce' ),
					'confirmNot'  => __( 'Confirm that this receipt was NOT printed? A new one can then be printed.', 'bulcommerce' ),
					'askNumber'   => __( 'Receipt number printed on the receipt:', 'bulcommerce' ),
					'askMemory'   => __( 'Fiscal memory number printed on the receipt:', 'bulcommerce' ),
					'askDate'     => __( 'Date and time printed on the receipt (e.g. 14.09.2026 13:55):', 'bulcommerce' ),
					'stillQueued' => __( 'The printer still has this receipt in its queue; it may print any moment. Wait and check again.', 'bulcommerce' ),
					'confirmRev'  => __( 'Print a reversal (storno) of the fiscal receipt?', 'bulcommerce' ),
					'found'       => __( 'Printers found:', 'bulcommerce' ),
					'none'        => __( 'No printers found.', 'bulcommerce' ),
				),
			)
		);
	}

	/**
	 * The fiscal box on the WooCommerce order screen.
	 *
	 * @param mixed $order
	 */
	public function render_panel( $order ): void {
		self::panel( SaleOrders::of( $order ) );
	}

	/**
	 * The fiscal box of one order: what was printed, and the buttons that print.
	 *
	 * The same box on any screen and for either shop - the script that drives it reads the order and
	 * its shop out of these two attributes and talks to the plugin's own REST routes.
	 */
	public static function panel( ?SaleOrder $order ): void {
		if ( ! $order || ! FiscalSettings::enabled() ) {
			return;
		}
		$receipt  = FiscalService::receipt( $order );
		$reversal = FiscalService::reversal( $order );
		$pending  = FiscalService::pending( $order );
		echo '<div class="bulcom-fiscal" data-order="' . esc_attr( (string) $order->get_id() ) . '" data-shop="' . esc_attr( $order->shop() ) . '" style="border-top:1px solid #dcdcde;margin-top:10px;padding-top:8px">';
		echo '<strong>' . esc_html__( 'Fiscal receipt', 'bulcommerce' ) . '</strong>';
		if ( $receipt ) {
			printf(
				'<p style="margin:4px 0">№ %1$s · %2$s<br><small>%3$s %4$s · %5$s</small></p>',
				esc_html( $receipt['receipt_number'] ),
				esc_html( Money::format( (int) ( $receipt['amount_minor'] ?? 0 ) ) . ' EUR' ),
				esc_html__( 'FM', 'bulcommerce' ),
				esc_html( $receipt['fiscal_memory'] ),
				esc_html( $receipt['usn'] )
			);
		}
		foreach ( FiscalService::partial_reversals( $order ) as $partial ) {
			/* translators: 1: receipt number, 2: amount */
			echo '<p style="margin:4px 0;color:#b45309">' . esc_html( sprintf( __( 'Partly reversed by receipt № %1$s (%2$s EUR)', 'bulcommerce' ), (string) ( $partial['receipt_number'] ?? '' ), Money::format( (int) ( $partial['amount_minor'] ?? 0 ) ) ) ) . '</p>';
		}
		if ( $reversal ) {
			/* translators: %s: receipt number */
			echo '<p style="margin:4px 0;color:#b32d2e">' . esc_html( sprintf( __( 'Reversed by receipt № %s', 'bulcommerce' ), $reversal['receipt_number'] ) ) . '</p>';
		}
		// A receipt the printer reported after it was no longer expected (the lock had expired): a real
		// fiscal document of this order, which the merchant must see, not only an alert that passes.
		foreach ( (array) $order->get_meta( FiscalService::UNRECORDED_META ) as $late ) {
			if ( is_array( $late ) && '' !== (string) ( $late['receipt_number'] ?? '' ) ) {
				/* translators: 1: receipt number, 2: sale number, 3: date and time */
				echo '<p style="margin:4px 0;color:#b45309">' . esc_html( sprintf( __( 'Late result: receipt № %1$s (sale number %2$s), reported %3$s - check it against the device.', 'bulcommerce' ), (string) $late['receipt_number'], (string) ( $late['usn'] ?? '' ), (string) ( $late['at'] ?? '' ) ) ) . '</p>';
			}
		}
		if ( $pending && ! empty( $pending['uncertain'] ) ) {
			echo '<p style="margin:4px 0;color:#b32d2e">' . esc_html__( 'Result unknown - check the fiscal device.', 'bulcommerce' ) . ( ! empty( $pending['detail'] ) ? '<br><small>' . esc_html( $pending['detail'] ) . '</small>' : '' ) . '</p>';
			$attrs = ' data-usn="' . esc_attr( $pending['usn'] ) . '" data-task="' . esc_attr( (string) ( $pending['task'] ?? '' ) ) . '"';
			echo '<p style="display:flex;gap:6px;flex-wrap:wrap"><button type="button" class="button bulcom-fiscal-resolve" data-printed="0"' . $attrs . '>' . esc_html__( 'It was not printed', 'bulcommerce' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
			echo '<button type="button" class="button bulcom-fiscal-resolve" data-printed="1"' . $attrs . '>' . esc_html__( 'It was printed', 'bulcommerce' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
		} elseif ( ! $receipt || $reversal ) {
			echo '<p><button type="button" class="button bulcom-fiscal-print" data-kind="receipt">' . esc_html__( 'Print fiscal receipt', 'bulcommerce' ) . '</button></p>';
		} else {
			echo '<p style="display:flex;gap:6px;align-items:center;flex-wrap:wrap"><select class="bulcom-fiscal-reason">';
			foreach ( array( 'refund' => __( 'refund', 'bulcommerce' ), 'operator-error' => __( 'operator error', 'bulcommerce' ), 'tax-base-reduction' => __( 'tax base reduction', 'bulcommerce' ) ) as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select><button type="button" class="button bulcom-fiscal-print" data-kind="reversal">' . esc_html__( 'Reversal receipt', 'bulcommerce' ) . '</button></p>';
		}
		echo '<p class="bulcom-fiscal-status" role="status" style="margin:4px 0"></p></div>';
	}

	public static function render_settings(): void {
		$s    = FiscalSettings::all();
		$name = static fn( string $key ): string => FiscalSettings::OPTION . '[' . $key . ']';
		$gateways = array();
		// FluentCart's own methods as well, where there is a FluentCart: a shop selling through it maps
		// how each of them is recorded on a receipt, the same as a WooCommerce gateway.
		if ( Store::has_fluent() && class_exists( '\BulCommerce\FluentCart\Payments' ) ) {
			foreach ( \BulCommerce\FluentCart\Payments::gateways() as $id => $title ) {
				$gateways[ (string) $id ] = $title;
			}
		}
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
				if ( 'yes' === $gateway->enabled ) {
					$gateways[ (string) $id ] = wp_strip_all_tags( (string) $gateway->get_title() );
				}
			}
		}
		?>
		<h2 id="fiscal"><?php esc_html_e( 'Fiscal printer (ErpNet.FP)', 'bulcommerce' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Prints fiscal receipts for orders on a Bulgarian fiscal device through ErpNet.FP, the free fiscal printer server. Online shops using a payment service provider or the Ordinance N-18 regime for card payments usually do not need this; ask your accountant.', 'bulcommerce' ); ?></p>
		<form method="post" action="options.php" class="bulcom-fiscal-settings">
			<?php settings_fields( 'bulcom_fiscal_group' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Enable', 'bulcommerce' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name( 'enabled' ) ); ?>" value="yes" <?php checked( 'yes', $s['enabled'] ); ?>> <?php esc_html_e( 'Print fiscal receipts from the order screen', 'bulcommerce' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'The printer is connected to', 'bulcommerce' ); ?></th><td>
					<select name="<?php echo esc_attr( $name( 'mode' ) ); ?>">
						<option value="browser" <?php selected( 'browser', $s['mode'] ); ?>><?php esc_html_e( 'the computer where the order screen is open (ErpNet.FP runs there)', 'bulcommerce' ); ?></option>
						<option value="server" <?php selected( 'server', $s['mode'] ); ?>><?php esc_html_e( 'a computer the web server can reach', 'bulcommerce' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'On the same computer: turn on "Web Access" in ErpNet.FP, allow this site\'s address and private network access.', 'bulcommerce' ); ?></p>
				</td></tr>
				<tr><th><label for="bulcom-fiscal-url"><?php esc_html_e( 'ErpNet.FP address', 'bulcommerce' ); ?></label></th><td><input id="bulcom-fiscal-url" class="regular-text code" name="<?php echo esc_attr( $name( 'server_url' ) ); ?>" value="<?php echo esc_attr( $s['server_url'] ); ?>"> <button type="button" class="button bulcom-fiscal-detect"><?php esc_html_e( 'Find printers', 'bulcommerce' ); ?></button><p class="description bulcom-fiscal-detect-result"></p></td></tr>
				<tr><th><label for="bulcom-fiscal-printer"><?php esc_html_e( 'Printer ID', 'bulcommerce' ); ?></label></th><td><input id="bulcom-fiscal-printer" class="regular-text code" name="<?php echo esc_attr( $name( 'printer_id' ) ); ?>" value="<?php echo esc_attr( $s['printer_id'] ); ?>"></td></tr>
				<tr><th><label for="bulcom-fiscal-serial"><?php esc_html_e( 'Device serial number', 'bulcommerce' ); ?></label></th><td><input id="bulcom-fiscal-serial" class="regular-text code" name="<?php echo esc_attr( $name( 'device_serial' ) ); ?>" value="<?php echo esc_attr( $s['device_serial'] ); ?>" placeholder="DT517985"></td></tr>
				<tr><th><label for="bulcom-fiscal-pos"><?php esc_html_e( 'Point-of-sale code', 'bulcommerce' ); ?></label></th><td><input id="bulcom-fiscal-pos" class="small-text code" maxlength="4" name="<?php echo esc_attr( $name( 'pos_code' ) ); ?>" value="<?php echo esc_attr( $s['pos_code'] ); ?>"><p class="description"><?php esc_html_e( 'Part of the unique sale number (device serial - code - sequence).', 'bulcommerce' ); ?></p></td></tr>
				<tr><th><label for="bulcom-fiscal-text"><?php esc_html_e( 'Characters per item name', 'bulcommerce' ); ?></label></th><td><input id="bulcom-fiscal-text" type="number" min="10" max="72" class="small-text" name="<?php echo esc_attr( $name( 'text_max' ) ); ?>" value="<?php echo esc_attr( $s['text_max'] ); ?>"></td></tr>
				<tr><th><?php esc_html_e( 'Operator', 'bulcommerce' ); ?></th><td><input class="small-text" name="<?php echo esc_attr( $name( 'operator' ) ); ?>" value="<?php echo esc_attr( $s['operator'] ); ?>"> <input class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr( $name( 'operator_password' ) ); ?>" value="" placeholder="<?php echo esc_attr( $s['operator_password'] ? __( '(saved - leave empty to keep)', 'bulcommerce' ) : __( 'password (optional)', 'bulcommerce' ) ); ?>"></td></tr>
				<tr><th><?php esc_html_e( 'Tax groups on the device', 'bulcommerce' ); ?></th><td>
					<?php
					foreach ( array( 'group_2000' => '20%', 'group_900' => '9%', 'group_0' => '0%', 'group_nonvat' => __( 'not VAT-registered', 'bulcommerce' ) ) as $key => $label ) {
						printf( '<label style="margin-right:12px">%1$s <input type="number" min="1" max="8" class="small-text" name="%2$s" value="%3$s"></label>', esc_html( $label ), esc_attr( $name( $key ) ), esc_attr( $s[ $key ] ) );
					}
					?>
					<p class="description"><?php esc_html_e( 'Group numbers 1-8 as programmed on the device (usually 1 = А, 2 = Б, 3 = В, 4 = Г).', 'bulcommerce' ); ?></p>
				</td></tr>
				<tr><th><?php esc_html_e( 'Payment types', 'bulcommerce' ); ?></th><td>
					<?php foreach ( $gateways as $id => $title ) : ?>
						<label style="display:block;margin-bottom:4px"><?php echo esc_html( $title ); ?>
							<select name="<?php echo esc_attr( FiscalSettings::OPTION . '[payments][' . $id . ']' ); ?>">
								<?php foreach ( FiscalSettings::PAYMENT_TYPES as $type ) : ?>
									<option value="<?php echo esc_attr( $type ); ?>" <?php selected( FiscalSettings::payment_type( $s, $id ), $type ); ?>><?php echo esc_html( $type ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endforeach; ?>
				</td></tr>
				<tr><th><?php esc_html_e( 'Print automatically', 'bulcommerce' ); ?></th><td>
					<select name="<?php echo esc_attr( $name( 'auto_status' ) ); ?>">
						<option value="manual" <?php selected( 'manual', $s['auto_status'] ); ?>><?php esc_html_e( 'no, from the order screen', 'bulcommerce' ); ?></option>
						<option value="processing" <?php selected( 'processing', $s['auto_status'] ); ?>><?php esc_html_e( 'when the order is processing', 'bulcommerce' ); ?></option>
						<option value="completed" <?php selected( 'completed', $s['auto_status'] ); ?>><?php esc_html_e( 'when the order is completed', 'bulcommerce' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Only when the web server reaches the printer.', 'bulcommerce' ); ?></p>
				</td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}
}
