<?php
/**
 * Merchant reconciliation UI for manual payments.
 *
 * Important implementation note: the order-edit screen is itself one big <form>
 * (legacy post.php and HPOS alike). HTML does not allow nested forms, so the
 * action buttons inside the order box use the HTML5 `form="…"` attribute to point
 * at standalone forms printed in the admin footer. Do not move a <form> tag back
 * inside the meta box — the browser would silently submit the order-save form instead.
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VVZC_Manual_Payments_Admin {

	/** @var int[] Orders whose action forms must be printed in the footer. */
	private static $footer_forms = array();

	/** @var string|false Hook suffix for the reconciliation page. */
	private static $queue_hook = false;

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function bootstrap() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 58 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_order_meta_box' ), 10, 2 );
		add_action( 'admin_post_vccp_manual_confirm_payment', array( __CLASS__, 'confirm_payment' ) );
		add_action( 'admin_post_vccp_manual_not_found', array( __CLASS__, 'payment_not_found' ) );
		add_action( 'admin_notices', array( __CLASS__, 'show_admin_result_notice' ) );
		add_action( 'admin_footer', array( __CLASS__, 'print_footer_forms' ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Menu + badge
	|--------------------------------------------------------------------------
	*/

	/**
	 * Add the reconciliation queue under WooCommerce, with a badge for orders the
	 * customer reported as paid that still need checking.
	 *
	 * @return void
	 */
	public static function add_menu() {
		$count = self::reported_count();
		$label = __( 'VERIFIED Payments', 'verified-manual-transfer-checkout' );
		if ( $count > 0 ) {
			$label .= ' <span class="awaiting-mod count-' . absint( $count ) . '"><span class="pending-count">' . absint( $count ) . '</span></span>';
		}
		self::$queue_hook = add_submenu_page(
			'woocommerce',
			__( 'VERIFIED Payments', 'verified-manual-transfer-checkout' ),
			$label,
			'manage_woocommerce',
			'vccp-manual-payments',
			array( __CLASS__, 'render_reconciliation_page' )
		);
	}

	/**
	 * Load styles and confirmation prompts on the WooCommerce screens that use them.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$hpos_screen              = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : '';
		$is_reconciliation_screen = self::$queue_hook === $hook_suffix || 'shop_order' === $screen->id || $hpos_screen === $screen->id;
		if ( ! $is_reconciliation_screen && ! in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-settings' ), true ) ) {
			return;
		}

		$base_url = plugin_dir_url( VVZC_PLUGIN_FILE );
		wp_enqueue_style( 'vvzc-manual-payments-admin', $base_url . 'assets/css/vccp-manual-payments-admin.css', array(), VVZC_PLUGIN_VERSION );
		if ( $is_reconciliation_screen ) {
			wp_enqueue_script( 'vvzc-manual-payments-admin', $base_url . 'assets/js/vccp-manual-payments-admin.js', array(), VVZC_PLUGIN_VERSION, true );
		}
	}

	/**
	 * Number of open manual orders the customer reported as sent (cached 10 minutes,
	 * flushed on every manual-order state change).
	 *
	 * @return int
	 */
	private static function reported_count() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$cached = get_transient( VVZC_Manual_Payments::COUNT_TRANSIENT );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$count = 0;
		foreach ( self::query_open_orders( 200 ) as $order ) {
			if ( 'reported' === $order->get_meta( '_vccp_manual_payment_state', true ) ) {
				$count++;
			}
		}
		set_transient( VVZC_Manual_Payments::COUNT_TRANSIENT, $count, 10 * MINUTE_IN_SECONDS );
		return $count;
	}

	/*
	|--------------------------------------------------------------------------
	| Order box
	|--------------------------------------------------------------------------
	*/

	/**
	 * Add the side box only to manual-payment orders (legacy and HPOS screens).
	 *
	 * @param string $screen_or_type Screen ID or post type.
	 * @param mixed  $post_or_order  WP_Post (legacy) or WC_Order (HPOS).
	 * @return void
	 */
	public static function add_order_meta_box( $screen_or_type = '', $post_or_order = null ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = self::resolve_order( $post_or_order );
		if ( ! $order || ! VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) ) {
			return;
		}
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'vccp-manual-payment-reconciliation',
				sprintf( /* translators: %s: Zelle, Cash App or Venmo */ __( '%s payment', 'verified-manual-transfer-checkout' ), VVZC_Manual_Payments::service_name( $order->get_payment_method() ) ),
				array( __CLASS__, 'render_order_meta_box' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	/**
	 * Resolve a WC_Order from legacy or HPOS meta-box arguments.
	 *
	 * @param mixed $post_or_order Post or order object.
	 * @return WC_Order|false
	 */
	private static function resolve_order( $post_or_order ) {
		if ( is_a( $post_or_order, 'WC_Order' ) ) {
			return $post_or_order;
		}
		if ( is_object( $post_or_order ) && isset( $post_or_order->ID ) ) {
			return wc_get_order( absint( $post_or_order->ID ) );
		}
		return false;
	}

	/**
	 * Human label for the manual state.
	 *
	 * @param WC_Order $order Order.
	 * @return array{0:string,1:string} [label, css modifier]
	 */
	private static function state_label( $order ) {
		/**
		 * Filter the order box headline. Return [text, css modifier] to override.
		 *
		 * @since 1.57.2
		 * @param array|null $label Null to use the default.
		 * @param WC_Order   $order Order.
		 */
		$filtered = apply_filters( 'vccp_manual_state_label', null, $order );
		if ( is_array( $filtered ) && 2 === count( $filtered ) ) {
			return array_values( $filtered );
		}
		if ( $order->is_paid() ) {
			return array( __( 'Payment confirmed', 'verified-manual-transfer-checkout' ), 'verified' );
		}
		if ( ! VVZC_Manual_Payments::is_awaiting_payment( $order ) ) {
			return array( wc_get_order_status_name( $order->get_status() ), 'closed' );
		}
		if ( 'reported' === $order->get_meta( '_vccp_manual_payment_state', true ) ) {
			return array( __( 'Customer says sent — check your account', 'verified-manual-transfer-checkout' ), 'reported' );
		}
		return array( __( 'Waiting for customer to pay', 'verified-manual-transfer-checkout' ), 'awaiting' );
	}

	/**
	 * Render stored matching data and the explicit verification controls.
	 *
	 * @param mixed $post_or_order Post or order object.
	 * @return void
	 */
	public static function render_order_meta_box( $post_or_order ) {
		$order = self::resolve_order( $post_or_order );
		if ( ! $order || ! VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) ) {
			return;
		}

		$id                   = (int) $order->get_id();
		$reference            = VVZC_Manual_Payments::get_reference( $order );
		$reported_at          = absint( $order->get_meta( '_vccp_manual_reported_at', true ) );
		$verified_at          = absint( $order->get_meta( '_vccp_manual_verified_at', true ) );
		$verified_by          = absint( $order->get_meta( '_vccp_manual_verified_by', true ) );
		$customer_transaction = (string) $order->get_meta( '_vccp_manual_customer_transaction_reference', true );
		$merchant_transaction = (string) $order->get_meta( '_vccp_manual_merchant_transaction_reference', true );
		$fmt                  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		list( $state_text, $state_mod ) = self::state_label( $order );
		?>
		<div class="vccp-mp-box">
			<p class="vccp-mp-state is-<?php echo esc_attr( $state_mod ); ?>"><?php echo esc_html( $state_text ); ?></p>
			<table class="vccp-mp-facts">
				<tr><th><?php echo esc_html__( 'Amount', 'verified-manual-transfer-checkout' ); ?></th><td><strong><?php echo esc_html( VVZC_Manual_Payments::amount_display( $order ) ); ?></strong></td></tr>
				<tr><th><?php echo esc_html__( 'Memo', 'verified-manual-transfer-checkout' ); ?></th><td><code><?php echo esc_html( '' !== $reference ? $reference : '—' ); ?></code></td></tr>
				<tr><th><?php echo esc_html__( 'Payer', 'verified-manual-transfer-checkout' ); ?></th><td><?php echo esc_html( (string) $order->get_meta( '_vccp_manual_payer_name', true ) ); ?></td></tr>
				<tr><th><?php echo esc_html__( 'From', 'verified-manual-transfer-checkout' ); ?></th><td><?php echo esc_html( (string) $order->get_meta( '_vccp_manual_sender_identifier', true ) ?: '—' ); ?></td></tr>
				<?php if ( $reported_at ) : ?>
					<tr><th><?php echo esc_html__( 'Reported', 'verified-manual-transfer-checkout' ); ?></th><td><?php echo esc_html( wp_date( $fmt, $reported_at ) ); ?></td></tr>
				<?php endif; ?>
				<?php if ( '' !== $customer_transaction ) : ?>
					<tr><th><?php echo esc_html__( 'Cust. ref', 'verified-manual-transfer-checkout' ); ?></th><td><code><?php echo esc_html( $customer_transaction ); ?></code></td></tr>
				<?php endif; ?>
				<?php if ( $verified_at ) : ?>
					<?php $user = $verified_by ? get_userdata( $verified_by ) : false; ?>
					<tr><th><?php echo esc_html__( 'Confirmed', 'verified-manual-transfer-checkout' ); ?></th><td><?php echo esc_html( wp_date( $fmt, $verified_at ) . ( $user ? ' · ' . $user->display_name : '' ) ); ?></td></tr>
				<?php endif; ?>
				<?php if ( '' !== $merchant_transaction ) : ?>
					<tr><th><?php echo esc_html__( 'Your ref', 'verified-manual-transfer-checkout' ); ?></th><td><code><?php echo esc_html( $merchant_transaction ); ?></code></td></tr>
				<?php endif; ?>
			</table>

			<?php if ( VVZC_Manual_Payments::is_awaiting_payment( $order ) ) : ?>
				<?php self::$footer_forms[ $id ] = true; ?>
				<p class="vccp-mp-hint"><?php echo esc_html__( 'Customer details are matching aids only. Confirm only after you see cleared funds with this memo in your receiving account.', 'verified-manual-transfer-checkout' ); ?></p>
				<p>
					<label for="vccp-mp-ref-<?php echo esc_attr( $id ); ?>"><?php echo esc_html__( 'Transaction ID from your account (optional)', 'verified-manual-transfer-checkout' ); ?></label>
					<input type="text" class="widefat" maxlength="100" id="vccp-mp-ref-<?php echo esc_attr( $id ); ?>" name="merchant_reference" form="vccp-mp-confirm-<?php echo esc_attr( $id ); ?>" autocomplete="off" />
				</p>
				<p>
					<button type="submit" class="button button-primary vccp-mp-confirm" form="vccp-mp-confirm-<?php echo esc_attr( $id ); ?>"><?php echo esc_html__( 'Confirm payment received', 'verified-manual-transfer-checkout' ); ?></button>
				</p>
				<?php if ( 'reported' === $order->get_meta( '_vccp_manual_payment_state', true ) ) : ?>
					<details class="vccp-mp-notfound">
						<summary><?php echo esc_html__( 'Can’t find this payment?', 'verified-manual-transfer-checkout' ); ?></summary>
						<p><?php echo esc_html__( 'Moves the order back to “waiting for payment” and emails the customer a note asking them to check the recipient, amount and memo.', 'verified-manual-transfer-checkout' ); ?></p>
						<p>
							<label><input type="checkbox" name="notify_customer" value="yes" checked form="vccp-mp-notfound-<?php echo esc_attr( $id ); ?>" /> <?php echo esc_html__( 'Email the customer', 'verified-manual-transfer-checkout' ); ?></label>
						</p>
						<button type="submit" class="button" form="vccp-mp-notfound-<?php echo esc_attr( $id ); ?>"><?php echo esc_html__( 'Payment not found', 'verified-manual-transfer-checkout' ); ?></button>
					</details>
				<?php endif; ?>
			<?php elseif ( ! $order->is_paid() ) : ?>
				<p class="vccp-mp-hint"><?php echo esc_html__( 'To accept a payment for this order, set its status back to On hold and update the order first.', 'verified-manual-transfer-checkout' ); ?></p>
			<?php endif; ?>
			<?php
			/**
			 * Extra content at the end of the order screen's manual payment box.
			 *
			 * @since 1.57.2
			 * @param WC_Order $order Order.
			 */
			do_action( 'vccp_manual_order_box_after', $order );
			?>
		</div>
		<?php
	}

	/**
	 * Print the standalone action forms referenced by the order box buttons.
	 *
	 * @return void
	 */
	public static function print_footer_forms() {
		foreach ( array_keys( self::$footer_forms ) as $id ) {
			?>
			<form id="vccp-mp-confirm-<?php echo esc_attr( $id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.getAttribute('data-vccp-payment-confirm'));" data-vccp-payment-confirm="<?php esc_attr_e( 'Confirm only after you have seen cleared funds in your receiving account. This marks the order paid and starts fulfilment. Continue?', 'verified-manual-transfer-checkout' ); ?>" hidden>
				<input type="hidden" name="action" value="vccp_manual_confirm_payment" />
				<input type="hidden" name="order_id" value="<?php echo esc_attr( $id ); ?>" />
				<input type="hidden" name="return_to" value="order" />
				<?php wp_nonce_field( 'vccp_manual_confirm_' . $id, 'vccp_manual_admin_nonce', false ); ?>
			</form>
			<form id="vccp-mp-notfound-<?php echo esc_attr( $id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<input type="hidden" name="action" value="vccp_manual_not_found" />
				<input type="hidden" name="order_id" value="<?php echo esc_attr( $id ); ?>" />
				<input type="hidden" name="return_to" value="order" />
				<?php wp_nonce_field( 'vccp_manual_notfound_' . $id, 'vccp_manual_admin_nonce', false ); ?>
			</form>
			<?php
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Actions
	|--------------------------------------------------------------------------
	*/

	/**
	 * Shared guard for admin actions. Dies on failure.
	 *
	 * @param string $nonce_action Nonce action prefix.
	 * @return WC_Order
	 */
	private static function guarded_order( $nonce_action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to update manual payments.', 'verified-manual-transfer-checkout' ), '', array( 'response' => 403 ) );
		}
		$order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$nonce    = isset( $_POST['vccp_manual_admin_nonce'] ) && is_scalar( $_POST['vccp_manual_admin_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['vccp_manual_admin_nonce'] ) ) : '';
		if ( ! $order_id || ! wp_verify_nonce( $nonce, $nonce_action . $order_id ) ) {
			wp_die( esc_html__( 'This request has expired. Go back, refresh the page and try again.', 'verified-manual-transfer-checkout' ), '', array( 'response' => 403, 'back_link' => true ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) ) {
			wp_die( esc_html__( 'This order does not use a manual payment method.', 'verified-manual-transfer-checkout' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		return $order;
	}

	/**
	 * Redirect back to the order or queue with a result flag.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $result Result key.
	 * @return void
	 */
	private static function redirect_back( $order, $result ) {
		$return_to = isset( $_POST['return_to'] ) && is_scalar( $_POST['return_to'] ) ? sanitize_key( wp_unslash( $_POST['return_to'] ) ) : 'queue'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guarded_order().
		$url       = 'order' === $return_to ? $order->get_edit_order_url() : admin_url( 'admin.php?page=vccp-manual-payments' );
		if ( 'queue' === $return_to && ! empty( $_POST['queue_state'] ) && is_scalar( $_POST['queue_state'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$url = add_query_arg( 'manual_state', sanitize_key( wp_unslash( $_POST['queue_state'] ) ), $url ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		wp_safe_redirect( add_query_arg( 'vccp_manual_result', $result, $url ) );
		exit;
	}

	/**
	 * Explicit merchant-only payment confirmation.
	 *
	 * @return void
	 */
	public static function confirm_payment() {
		$order = self::guarded_order( 'vccp_manual_confirm_' );

		if ( $order->is_paid() ) {
			self::redirect_back( $order, 'already' );
		}
		if ( ! $order->has_status( array( 'on-hold', 'pending' ) ) ) {
			wp_die( esc_html__( 'Only Pending payment or On hold orders can be confirmed. Change the order status back to On hold first.', 'verified-manual-transfer-checkout' ), '', array( 'response' => 400, 'back_link' => true ) );
		}

		$merchant_reference = isset( $_POST['merchant_reference'] ) && is_scalar( $_POST['merchant_reference'] ) ? sanitize_text_field( wp_unslash( $_POST['merchant_reference'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		// Shared with add-ons through the public API (fires vccp_manual_payment_verified).
		$ok = VVZC_Manual_Payments::mark_verified(
			$order,
			array(
				'merchant_reference' => $merchant_reference,
				'verified_by'        => get_current_user_id(),
				'source'             => 'manual',
			)
		);

		if ( ! $ok ) {
			$fresh = wc_get_order( $order->get_id() );
			self::redirect_back( $order, $fresh && $fresh->is_paid() ? 'already' : 'busy' );
		}
		self::redirect_back( $order, 'confirmed' );
	}

	/**
	 * Merchant could not find a reported payment: reset to awaiting and (optionally)
	 * send the customer a WooCommerce customer note.
	 *
	 * @return void
	 */
	public static function payment_not_found() {
		$order = self::guarded_order( 'vccp_manual_notfound_' );
		if ( ! VVZC_Manual_Payments::is_awaiting_payment( $order ) ) {
			self::redirect_back( $order, 'already' );
		}

		$order->update_meta_data( '_vccp_manual_payment_state', 'awaiting' );
		$order->update_meta_data( '_vccp_manual_not_found_at', time() );
		$order->save();

		$notify = isset( $_POST['notify_customer'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['notify_customer'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$order->add_order_note( __( 'Merchant could not find the reported manual payment. Order returned to “waiting for payment”.', 'verified-manual-transfer-checkout' ) );
		if ( $notify && class_exists( 'VVZC_Manual_Emails' ) && VVZC_Manual_Emails::is_enabled( 'vccp_manual_customer_not_found' ) ) {
			do_action( VVZC_Manual_Emails::ACTION_NOT_FOUND, $order->get_id() );
			$order->add_order_note( __( '“Payment not found” email sent to the customer.', 'verified-manual-transfer-checkout' ) );
		} elseif ( $notify ) {
			// Email disabled in WooCommerce → Settings → Emails: fall back to a customer note.
			$svc = VVZC_Manual_Payments::service( $order->get_payment_method() );
			$order->add_order_note(
				sprintf(
					/* translators: 1: service, 2: amount, 3: recipient, 4: memo, 5: order link */
					__( 'We haven’t received your %1$s payment yet. Please check that you sent %2$s to %3$s with the memo %4$s. If you already did, reply to this email with your confirmation number. You can see the payment details here: %5$s', 'verified-manual-transfer-checkout' ),
					$svc['name'],
					VVZC_Manual_Payments::amount_display( $order ),
					VVZC_Manual_Payments::recipient( $order->get_payment_method() ),
					VVZC_Manual_Payments::get_or_create_reference( $order ),
					$order->get_checkout_order_received_url()
				),
				1
			);
		}
		VVZC_Manual_Payments::flush_counts();
		do_action( 'vccp_manual_payment_not_found', $order );

		self::redirect_back( $order, 'notfound' );
	}

	/**
	 * Result notice after redirect.
	 *
	 * @return void
	 */
	public static function show_admin_result_notice() {
		$result = isset( $_GET['vccp_manual_result'] ) ? sanitize_key( wp_unslash( $_GET['vccp_manual_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map    = array(
			'confirmed' => array( 'success', __( 'Manual payment confirmed. WooCommerce has marked the order paid and moved it on using its normal workflow.', 'verified-manual-transfer-checkout' ) ),
			'notfound'  => array( 'warning', __( 'Order returned to “waiting for payment”.', 'verified-manual-transfer-checkout' ) ),
			'already'   => array( 'info', __( 'No change — this order is no longer awaiting a manual payment.', 'verified-manual-transfer-checkout' ) ),
			'busy'      => array( 'warning', __( 'No change — this order was being updated at the same moment. Reload it and try again.', 'verified-manual-transfer-checkout' ) ),
		);
		if ( ! isset( $map[ $result ] ) ) {
			return;
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $map[ $result ][0] ), esc_html( $map[ $result ][1] ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Reconciliation queue
	|--------------------------------------------------------------------------
	*/

	/**
	 * Open (on-hold / pending) manual orders, oldest first so nothing ages out of view.
	 *
	 * @param int $limit Per-gateway limit.
	 * @return WC_Order[]
	 */
	/** Orders per page on database-filtered tabs. */
	const PAGE_SIZE = 50;

	/**
	 * One page of open manual orders matching meta clauses, filtered in the database for
	 * both HPOS (meta_query) and legacy storage (translated by legacy_meta_query()).
	 *
	 * @param array $clauses meta_query clauses.
	 * @param int   $paged   Page (1-based).
	 * @return array{orders:WC_Order[],total:int,pages:int}
	 */
	private static function query_page( array $clauses, $paged ) {
		$args = array(
			'type'           => 'shop_order',
			'payment_method' => VVZC_Manual_Payments::gateway_ids(),
			'status'         => array( 'wc-on-hold', 'wc-pending' ),
			'limit'          => self::PAGE_SIZE,
			'paged'          => max( 1, (int) $paged ),
			'orderby'        => 'date',
			'order'          => 'ASC',
			'paginate'       => true,
		);
		if ( self::hpos_enabled() ) {
			$args['meta_query'] = $clauses; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		} else {
			$args['vccp_manual_meta'] = $clauses;
		}
		// Legacy (post) order storage ignores 'meta_query' in wc_get_orders(); translate
		// the queue's own argument into the WP_Query meta_query for this one query.
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( __CLASS__, 'legacy_meta_query' ), 10, 2 );
		try {
			$result = wc_get_orders( $args );
		} finally {
			remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( __CLASS__, 'legacy_meta_query' ), 10 );
		}
		$orders = array_values(
			array_filter(
				(array) $result->orders,
				function ( $order ) {
					return $order && VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) && ! $order->has_status( 'checkout-draft' );
				}
			)
		);
		return array(
			'orders' => $orders,
			'total'  => (int) $result->total,
			'pages'  => max( 1, (int) $result->max_num_pages ),
		);
	}

	/**
	 * @return bool
	 */
	private static function hpos_enabled() {
		return class_exists( 'Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Legacy storage: turn 'vccp_manual_meta' into WP_Query meta_query clauses.
	 *
	 * @param array $query      WP_Query args.
	 * @param array $query_vars wc_get_orders() args.
	 * @return array
	 */
	public static function legacy_meta_query( $query, $query_vars ) {
		if ( ! empty( $query_vars['vccp_manual_meta'] ) && is_array( $query_vars['vccp_manual_meta'] ) ) {
			$meta                = isset( $query['meta_query'] ) && is_array( $query['meta_query'] ) ? $query['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$query['meta_query'] = array_merge( $meta, array_values( $query_vars['vccp_manual_meta'] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
		return $query;
	}

	/** Open orders loaded per method for the Awaiting tab and search. */
	const OPEN_WINDOW = 1000;

	private static function query_open_orders( $limit ) {
		return self::query_orders(
			array(
				'status'  => array( 'wc-on-hold', 'wc-pending' ),
				'limit'   => $limit,
				'orderby' => 'date',
				'order'   => 'ASC',
			)
		);
	}

	/**
	 * Query both manual gateways and merge.
	 *
	 * @param array $args wc_get_orders args (without payment_method).
	 * @return WC_Order[]
	 */
	private static function query_orders( $args ) {
		$orders = array();
		foreach ( VVZC_Manual_Payments::gateway_ids() as $gateway_id ) {
			$found = wc_get_orders( array_merge( $args, array( 'payment_method' => $gateway_id, 'type' => 'shop_order' ) ) );
			foreach ( $found as $order ) {
				if ( $order && VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) && ! $order->has_status( 'checkout-draft' ) ) {
					$orders[ $order->get_id() ] = $order;
				}
			}
		}
		return array_values( $orders );
	}

	/**
	 * Render a compact, searchable reconciliation queue.
	 *
	 * @return void
	 */
	public static function render_reconciliation_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state  = isset( $_GET['manual_state'] ) ? sanitize_key( wp_unslash( $_GET['manual_state'] ) ) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		/**
		 * Extra queue tabs from add-ons, as key => label. Built-in tabs cannot be replaced.
		 *
		 * @since 1.57.2
		 * @param array $states Extra tabs.
		 */
		$extra_states = array_diff_key( (array) apply_filters( 'vccp_manual_queue_states', array() ), array_flip( array( 'open', 'reported', 'verified', 'all' ) ) );
		if ( ! in_array( $state, array_merge( array( 'open', 'reported', 'verified', 'all' ), array_keys( $extra_states ) ), true ) ) {
			$state = 'open';
		}

		$capped = false;
		$paging = null;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'reported' === $state ) {
			// Filtered and paginated in the database (HPOS and legacy storage), so every
			// reported order is reachable without loading the whole queue.
			$paging = self::query_page( array( array( 'key' => '_vccp_manual_payment_state', 'value' => 'reported' ) ), $paged );
			$orders = $paging['orders'];
		} elseif ( isset( $extra_states[ $state ] ) ) {
			/**
			 * Database meta_query clauses for an add-on queue tab, so its orders are found
			 * however many orders are open. Return an empty array to use the open-order window.
			 *
			 * @since 1.57.2
			 * @param array  $clauses meta_query clauses.
			 * @param string $state   Tab key.
			 */
			$clauses = (array) apply_filters( 'vccp_manual_queue_meta_query', array(), $state );
			if ( $clauses ) {
				$paging = self::query_page( $clauses, $paged );
				$orders = $paging['orders'];
			} else {
				$orders = self::query_open_orders( self::OPEN_WINDOW );
			}
		} elseif ( 'open' === $state ) {
			$orders = self::query_open_orders( self::OPEN_WINDOW );
			$capped = count( $orders ) >= self::OPEN_WINDOW;
		} elseif ( 'verified' === $state ) {
			$orders = self::query_orders(
				array(
					'status'  => array_map( function ( $s ) { return 'wc-' . $s; }, wc_get_is_paid_statuses() ),
					'limit'   => 100,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);
		} else {
			$orders = self::query_orders(
				array(
					'limit'   => 100,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);
		}

		// Direct lookup: a memo (VZL-1847-X7KQ) or plain order number finds the order even outside the window.
		if ( '' !== $search && preg_match( '/^(?:[A-Z0-9]{1,6}-)?#?(\d+)(?:-[A-Z0-9]{4})?$/i', $search, $m ) ) {
			$direct = wc_get_order( absint( $m[1] ) );
			if ( $direct && VVZC_Manual_Payments::is_manual_gateway( $direct->get_payment_method() ) && ! $direct->has_status( 'checkout-draft' ) ) {
				$orders = array( $direct );
				$state  = 'all';
			}
		}

		$orders = array_values(
			array_filter(
				$orders,
				function ( $order ) use ( $search, $state ) {
					$order_state = (string) $order->get_meta( '_vccp_manual_payment_state', true );
					/**
					 * Decide whether an order belongs in an add-on queue tab.
					 *
					 * @since 1.57.2
					 * @param bool|null $include Null for built-in tabs.
					 * @param WC_Order  $order   Order.
					 * @param string    $state   Tab key.
					 */
					$include = apply_filters( 'vccp_manual_queue_include', null, $order, $state );
					if ( null !== $include && ! (bool) $include ) {
						return false;
					}
					if ( 'open' === $state && ! VVZC_Manual_Payments::is_awaiting_payment( $order ) ) {
						return false;
					}
					if ( 'reported' === $state && ( 'reported' !== $order_state || ! VVZC_Manual_Payments::is_awaiting_payment( $order ) ) ) {
						return false;
					}
					if ( '' === $search ) {
						return true;
					}
					$haystack = implode(
						' ',
						array(
							$order->get_order_number(),
							$order->get_billing_first_name(),
							$order->get_billing_last_name(),
							$order->get_billing_email(),
							$order->get_meta( '_vccp_manual_reference', true ),
							$order->get_meta( '_vccp_manual_payer_name', true ),
							$order->get_meta( '_vccp_manual_sender_identifier', true ),
							$order->get_meta( '_vccp_manual_customer_transaction_reference', true ),
							VVZC_Manual_Payments::amount_number( $order ),
						)
					);
					return false !== stripos( $haystack, $search );
				}
			)
		);

		// Customer-reported first, then oldest first — the order a merchant should work through them.
		if ( 'open' === $state ) {
			usort(
				$orders,
				function ( $a, $b ) {
					$ra = 'reported' === $a->get_meta( '_vccp_manual_payment_state', true ) ? 0 : 1;
					$rb = 'reported' === $b->get_meta( '_vccp_manual_payment_state', true ) ? 0 : 1;
					if ( $ra !== $rb ) {
						return $ra - $rb;
					}
					$ta = $a->get_date_created() ? $a->get_date_created()->getTimestamp() : 0;
					$tb = $b->get_date_created() ? $b->get_date_created()->getTimestamp() : 0;
					return $ta - $tb;
				}
			);
		}

		$tabs = array(
			'open'     => __( 'Awaiting payment', 'verified-manual-transfer-checkout' ),
			'reported' => __( 'Customer says sent', 'verified-manual-transfer-checkout' ),
			'verified' => __( 'Confirmed', 'verified-manual-transfer-checkout' ),
			'all'      => __( 'All recent', 'verified-manual-transfer-checkout' ),
		) + $extra_states;
		$base = admin_url( 'admin.php?page=vccp-manual-payments' );
		?>
		<div class="wrap vccp-mp-queue">
			<h1 class="wp-heading-inline"><?php echo esc_html__( 'VERIFIED Payments', 'verified-manual-transfer-checkout' ); ?></h1>
			<?php
			// Link the settings of the methods this store's currency can use; a Canadian
			// store sees Interac e-Transfer, a U.S. store the four U.S. dollar methods.
			$vvzc_settings_links = array(
				VVZC_Manual_Payments::ZELLE_ID    => __( 'Zelle settings', 'verified-manual-transfer-checkout' ),
				VVZC_Manual_Payments::CASH_APP_ID => __( 'Cash App settings', 'verified-manual-transfer-checkout' ),
				VVZC_Manual_Payments::VENMO_ID    => __( 'Venmo settings', 'verified-manual-transfer-checkout' ),
				VVZC_Manual_Payments::PAYPAL_ID   => __( 'PayPal settings', 'verified-manual-transfer-checkout' ),
				VVZC_Manual_Payments::INTERAC_ID  => __( 'Interac e-Transfer settings', 'verified-manual-transfer-checkout' ),
			);
			$vvzc_any_currency = false;
			foreach ( array_keys( $vvzc_settings_links ) as $vvzc_id ) {
				$vvzc_any_currency = $vvzc_any_currency || VVZC_Manual_Payments::currency_ok( $vvzc_id );
			}
			foreach ( $vvzc_settings_links as $vvzc_id => $vvzc_label ) :
				if ( $vvzc_any_currency && ! VVZC_Manual_Payments::currency_ok( $vvzc_id ) ) {
					continue;
				}
				?>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . $vvzc_id ) ); ?>"><?php echo esc_html( $vvzc_label ); ?></a>
			<?php endforeach; ?>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ); ?>"><?php echo esc_html__( 'Email settings', 'verified-manual-transfer-checkout' ); ?></a>
			<hr class="wp-header-end" />
			<p class="description"><?php echo esc_html( apply_filters( 'vccp_manual_queue_description', __( 'Open your Zelle, Cash App, Venmo, PayPal or Interac e-Transfer account, find each incoming payment by its memo, then confirm it here. Nothing on this page checks for money automatically.', 'verified-manual-transfer-checkout' ) ) ); ?></p>

			<ul class="subsubsub">
				<?php
				$i = 0;
				foreach ( $tabs as $key => $label ) {
					$i++;
					printf(
						'<li><a href="%1$s"%2$s>%3$s</a>%4$s</li>',
						esc_url( add_query_arg( 'manual_state', $key, $base ) ),
						$key === $state ? ' class="current" aria-current="page"' : '',
						esc_html( $label ),
						$i < count( $tabs ) ? ' |' : ''
					);
				}
				?>
			</ul>
			<form method="get" class="search-box">
				<input type="hidden" name="page" value="vccp-manual-payments" />
				<input type="hidden" name="manual_state" value="<?php echo esc_attr( $state ); ?>" />
				<label class="screen-reader-text" for="vccp-manual-search"><?php echo esc_html__( 'Search manual payments', 'verified-manual-transfer-checkout' ); ?></label>
				<input type="search" id="vccp-manual-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Memo, order #, name, $Cashtag, amount…', 'verified-manual-transfer-checkout' ); ?>" />
				<button class="button"><?php echo esc_html__( 'Search', 'verified-manual-transfer-checkout' ); ?></button>
			</form>

			<table class="widefat striped vccp-mp-table">
				<thead><tr>
					<th scope="col"><?php echo esc_html__( 'Payment memo', 'verified-manual-transfer-checkout' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Amount', 'verified-manual-transfer-checkout' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Paying from', 'verified-manual-transfer-checkout' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Status', 'verified-manual-transfer-checkout' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Order', 'verified-manual-transfer-checkout' ); ?></th>
					<th scope="col" class="column-action"><?php echo esc_html__( 'Action', 'verified-manual-transfer-checkout' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( empty( $orders ) ) : ?>
					<tr><td colspan="6"><?php echo esc_html( '' !== $search ? __( 'No manual-payment orders match that search.', 'verified-manual-transfer-checkout' ) : __( 'Nothing here right now.', 'verified-manual-transfer-checkout' ) ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $orders as $order ) : ?>
						<?php
						$id        = (int) $order->get_id();
						$reference = VVZC_Manual_Payments::get_reference( $order );
						$cust_ref  = (string) $order->get_meta( '_vccp_manual_customer_transaction_reference', true );
						list( $state_text, $state_mod ) = self::state_label( $order );
						?>
						<tr>
							<td><code class="vccp-mp-memo"><?php echo esc_html( '' !== $reference ? $reference : '—' ); ?></code><br /><small><?php echo esc_html( VVZC_Manual_Payments::service_name( $order->get_payment_method() ) ); ?></small></td>
							<td><strong><?php echo esc_html( VVZC_Manual_Payments::amount_display( $order ) ); ?></strong></td>
							<td><?php echo esc_html( (string) $order->get_meta( '_vccp_manual_payer_name', true ) ); ?><br /><small><?php echo esc_html( (string) $order->get_meta( '_vccp_manual_sender_identifier', true ) ); ?></small></td>
							<td><span class="vccp-mp-pill is-<?php echo esc_attr( $state_mod ); ?>"><?php echo esc_html( $state_text ); ?></span><?php if ( '' !== $cust_ref ) : ?><br /><small><?php echo esc_html( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Cust. ref: %s', 'verified-manual-transfer-checkout' ), $cust_ref ) ); ?></small><?php endif; ?></td>
							<td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a><br /><small><?php echo esc_html( $order->get_date_created() ? wc_format_datetime( $order->get_date_created(), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ); ?></small></td>
							<td class="column-action">
								<?php if ( VVZC_Manual_Payments::is_awaiting_payment( $order ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.getAttribute('data-vccp-payment-confirm'));" data-vccp-payment-confirm="<?php echo esc_attr( sprintf( /* translators: 1: amount, 2: payment memo */ __( 'Confirm only if you see %1$s with memo %2$s in your account. Continue?', 'verified-manual-transfer-checkout' ), VVZC_Manual_Payments::amount_display( $order ), $reference ) ); ?>">
										<input type="hidden" name="action" value="vccp_manual_confirm_payment" />
										<input type="hidden" name="order_id" value="<?php echo esc_attr( $id ); ?>" />
										<input type="hidden" name="return_to" value="queue" />
										<input type="hidden" name="queue_state" value="<?php echo esc_attr( $state ); ?>" />
										<?php wp_nonce_field( 'vccp_manual_confirm_' . $id, 'vccp_manual_admin_nonce', false ); ?>
										<button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Confirm received', 'verified-manual-transfer-checkout' ); ?></button>
									</form>
								<?php else : ?>
									<span class="vccp-mp-muted">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
			<?php if ( $paging && $paging['pages'] > 1 ) : ?>
				<p class="vccp-mp-pages">
					<?php
					/* translators: 1: page, 2: pages, 3: total orders */
					echo esc_html( sprintf( __( 'Page %1$d of %2$d (%3$d orders)', 'verified-manual-transfer-checkout' ), $paged, $paging['pages'], $paging['total'] ) );
					$page_base = add_query_arg( array( 'manual_state' => $state, 's' => $search ), $base );
					if ( $paged > 1 ) {
						echo ' <a class="button" href="' . esc_url( add_query_arg( 'paged', $paged - 1, $page_base ) ) . '">' . esc_html__( '&larr; Previous', 'verified-manual-transfer-checkout' ) . '</a>';
					}
					if ( $paged < $paging['pages'] ) {
						echo ' <a class="button" href="' . esc_url( add_query_arg( 'paged', $paged + 1, $page_base ) ) . '">' . esc_html__( 'Next &rarr;', 'verified-manual-transfer-checkout' ) . '</a>';
					}
					?>
				</p>
			<?php endif; ?>
			<p class="description"><?php echo esc_html__( 'Awaiting shows open manual orders (oldest first, customer-reported at the top; up to 1,000 per method). The "Customer says sent" tab shows every reported order, 50 per page. Confirmed and All show the 100 most recent per method. Searching an exact memo or order number finds any order.', 'verified-manual-transfer-checkout' ); ?></p>
			<?php if ( ! empty( $capped ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html__( 'More than 1,000 open orders for a payment method: only the oldest 1,000 are listed. Search by memo or order number to find any other order.', 'verified-manual-transfer-checkout' ); ?></p></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
