<?php
/**
 * WooCommerce Orders list Risk column, Order Edit Risk Breakdown metabox, and 1-click customer actions.
 *
 * Fully compatible with both HPOS (wc-orders) and Legacy (shop_order) order screens.
 *
 * @package CODFraudDuplicateOrderGuardForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles Orders table risk column and single order risk metabox actions.
 *
 * @since 1.0.0
 */
class CFDG_Orders {

	/**
	 * Order IDs already indexed in the current request.
	 *
	 * @since 1.0.0
	 * @var array<int, bool>
	 */
	private $indexed_in_request = array();

	/**
	 * Constructor. Registers HPOS and Legacy order screen hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// HPOS Orders table column.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_risk_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_hpos_risk_column' ), 20, 2 );

		// Legacy CPT Orders table column.
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_risk_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy_risk_column' ), 20, 2 );

		// Order Edit metabox (both HPOS and Legacy).
		add_action( 'add_meta_boxes', array( $this, 'register_order_metabox' ) );

		// 1-click quick actions from the Order Edit metabox.
		add_action( 'admin_post_cfdg_order_quick_action', array( $this, 'handle_order_quick_action' ) );

		// Index manual/admin orders and status updates for accurate RTO phone lookups.
		add_action( 'woocommerce_new_order', array( $this, 'index_order_by_id' ), 20, 2 );
		add_action( 'woocommerce_update_order', array( $this, 'index_order_by_id' ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'index_order_on_status_change' ), 20, 4 );

		// Enqueue admin badge styles on Orders screens.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_order_screen_assets' ) );
	}

	/**
	 * Index a newly created or updated order's normalized billing phone.
	 *
	 * @since 1.0.0
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Optional order object.
	 * @return void
	 */
	public function index_order_by_id( $order_id, $order = null ) {
		$order_id = absint( $order_id );
		if ( $order_id <= 0 || isset( $this->indexed_in_request[ $order_id ] ) ) {
			return;
		}

		if ( ! is_a( $order, 'WC_Order' ) ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! is_a( $order, 'WC_Order' ) || 'auto-draft' === $order->get_status() ) {
			return;
		}

		$this->indexed_in_request[ $order_id ] = true;
		CFDG_Plugin::index_order_phone( $order );
	}

	/**
	 * Ensure orders transitioning status (e.g. cancelled/failed/refunded) are indexed.
	 *
	 * @since 1.0.0
	 * @param int           $order_id   Order ID.
	 * @param string        $old_status Previous status.
	 * @param string        $new_status New status.
	 * @param WC_Order|null $order      Optional order object.
	 * @return void
	 */
	public function index_order_on_status_change( $order_id, $old_status, $new_status, $order = null ) {
		unset( $old_status, $new_status );
		$this->index_order_by_id( $order_id, $order );
	}

	/**
	 * Enqueue plugin admin CSS on WooCommerce Orders list and Order Edit screens.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function enqueue_order_screen_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$order_screens = array(
			'shop_order',
			'edit-shop_order',
			'woocommerce_page_wc-orders',
		);

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$order_screens[] = wc_get_page_screen_id( 'shop-order' );
		}

		if ( ! in_array( $screen->id, $order_screens, true ) ) {
			return;
		}

		wp_enqueue_style(
			'cfdg-admin',
			CFDG_PLUGIN_URL . 'assets/css/cfdg-admin.css',
			array(),
			CFDG_VERSION
		);
	}

	/**
	 * Insert the COD Risk column right after order status in the Orders table.
	 *
	 * @since 1.0.0
	 * @param array<string, string> $columns Existing table columns.
	 * @return array<string, string>
	 */
	public function add_risk_column( $columns ) {
		$updated = array();

		foreach ( $columns as $key => $label ) {
			$updated[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$updated['cfdg_risk'] = __( 'COD Risk', 'codnoxa-cod-order-guard-for-woocommerce' );
			}
		}

		if ( ! isset( $updated['cfdg_risk'] ) ) {
			$updated['cfdg_risk'] = __( 'COD Risk', 'codnoxa-cod-order-guard-for-woocommerce' );
		}

		return $updated;
	}

	/**
	 * Render COD Risk column cell for HPOS Orders table.
	 *
	 * @since 1.0.0
	 * @param string   $column_name Column key.
	 * @param WC_Order $order       Order object.
	 * @return void
	 */
	public function render_hpos_risk_column( $column_name, $order ) {
		if ( 'cfdg_risk' !== $column_name || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$this->output_risk_badge( $order );
	}

	/**
	 * Render COD Risk column cell for Legacy Orders table.
	 *
	 * @since 1.0.0
	 * @param string $column_name Column key.
	 * @param int    $post_id     Order post ID.
	 * @return void
	 */
	public function render_legacy_risk_column( $column_name, $post_id ) {
		if ( 'cfdg_risk' !== $column_name ) {
			return;
		}

		$order = wc_get_order( absint( $post_id ) );
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$this->output_risk_badge( $order );
	}

	/**
	 * Output escaped risk badge markup for an order.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	private function output_risk_badge( $order ) {
		$scored = $order->get_meta( '_cfdg_risk_scored', true );
		if ( 'yes' !== $scored ) {
			echo '<span class="cfdg-risk-pill cfdg-risk-pill--unscored">' . esc_html__( 'Not Scored', 'codnoxa-cod-order-guard-for-woocommerce' ) . '</span>';
			return;
		}

		$level = sanitize_key( (string) $order->get_meta( '_cfdg_risk_level', true ) );
		$score = absint( $order->get_meta( '_cfdg_risk_score', true ) );
		$label = CFDG_Risk_Engine::get_risk_level_label( $level );

		printf(
			'<span class="cfdg-risk-pill cfdg-risk-pill--%1$s">%2$s (%3$d)</span>',
			esc_attr( $level ),
			esc_html( $label ),
			absint( $score )
		);
	}

	/**
	 * Register the COD Risk Breakdown metabox on both HPOS and Legacy Order Edit screens.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_order_metabox() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = wc_get_page_screen_id( 'shop-order' );
			if ( $hpos_screen && ! in_array( $hpos_screen, $screens, true ) ) {
				$screens[] = $hpos_screen;
			}
		}

		foreach ( $screens as $screen_id ) {
			add_meta_box(
				'cfdg_order_risk_metabox',
				__( 'COD Fraud & Duplicate Guard', 'codnoxa-cod-order-guard-for-woocommerce' ),
				array( $this, 'render_order_metabox' ),
				$screen_id,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render the COD Risk Breakdown metabox with 1-click Blocklist/Allowlist actions.
	 *
	 * @since 1.0.0
	 * @param WP_Post|WC_Order $post_or_order Order object (HPOS) or WP_Post (Legacy).
	 * @return void
	 */
	public function render_order_metabox( $post_or_order ) {
		$order = is_a( $post_or_order, 'WC_Order' )
			? $post_or_order
			: ( is_object( $post_or_order ) && isset( $post_or_order->ID ) ? wc_get_order( absint( $post_or_order->ID ) ) : null );

		if ( ! is_a( $order, 'WC_Order' ) ) {
			echo '<p>' . esc_html__( 'Unable to load order details.', 'codnoxa-cod-order-guard-for-woocommerce' ) . '</p>';
			return;
		}

		$order_id = $order->get_id();
		$scored   = 'yes' === $order->get_meta( '_cfdg_risk_scored', true );
		$level    = sanitize_key( (string) $order->get_meta( '_cfdg_risk_level', true ) );
		$score    = absint( $order->get_meta( '_cfdg_risk_score', true ) );
		$reasons  = $order->get_meta( '_cfdg_risk_reasons', true );
		if ( ! is_array( $reasons ) ) {
			$reasons = array();
		}

		$phone   = (string) $order->get_billing_phone();
		$email   = (string) $order->get_billing_email();
		$ip      = (string) $order->get_customer_ip_address();
		$history = CFDG_Risk_Engine::get_customer_history_stats( $phone, $email, $order_id );

		$settings   = CFDG_Plugin::get_settings();
		$is_blocked = CFDG_Risk_Engine::matches_list( (string) $settings['blocklist_entries'], $phone, $email, $ip );
		$is_vip     = CFDG_Risk_Engine::matches_list( (string) $settings['allowlist_entries'], $phone, $email, $ip );

		$block_url   = $this->build_quick_action_url( $order_id, 'block_customer' );
		$allow_url   = $this->build_quick_action_url( $order_id, 'allow_customer' );
		$rescore_url = $this->build_quick_action_url( $order_id, 'rescore_order' );
		?>
		<div class="cfdg-metabox">
			<div class="cfdg-metabox-score">
				<?php if ( $scored ) : ?>
					<span class="cfdg-risk-pill cfdg-risk-pill--<?php echo esc_attr( $level ); ?>">
						<?php
						printf(
							/* translators: 1: risk label, 2: numeric risk score out of 100 */
							esc_html__( '%1$s — %2$d/100', 'codnoxa-cod-order-guard-for-woocommerce' ),
							esc_html( CFDG_Risk_Engine::get_risk_level_label( $level ) ),
							absint( $score )
						);
						?>
					</span>
				<?php else : ?>
					<span class="cfdg-risk-pill cfdg-risk-pill--unscored">
						<?php esc_html_e( 'Not Scored Yet', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
					</span>
				<?php endif; ?>
			</div>

			<?php if ( $is_blocked ) : ?>
				<p class="cfdg-metabox-flag cfdg-metabox-flag--blocked">
					<?php esc_html_e( 'Currently on Manual Blocklist', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
				</p>
			<?php elseif ( $is_vip ) : ?>
				<p class="cfdg-metabox-flag cfdg-metabox-flag--vip">
					<?php esc_html_e( 'Currently on VIP Allowlist', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
				</p>
			<?php endif; ?>

			<div class="cfdg-metabox-history">
				<strong><?php esc_html_e( 'Customer Order History (Prior):', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></strong>
				<ul>
					<li>
						<?php
						printf(
							/* translators: %d: count of completed orders */
							esc_html__( 'Completed: %d', 'codnoxa-cod-order-guard-for-woocommerce' ),
							absint( $history['completed'] )
						);
						?>
					</li>
					<li>
						<?php
						printf(
							/* translators: %d: count of cancelled, failed, or refunded orders */
							esc_html__( 'Cancelled / Failed / Refunded: %d', 'codnoxa-cod-order-guard-for-woocommerce' ),
							absint( $history['risk_count'] )
						);
						?>
					</li>
					<li>
						<?php
						printf(
							/* translators: %d: count of orders placed in the last 24 hours */
							esc_html__( 'Other orders (last 24h): %d', 'codnoxa-cod-order-guard-for-woocommerce' ),
							absint( $history['recent_24h'] )
						);
						?>
					</li>
				</ul>
			</div>

			<?php if ( ! empty( $reasons ) ) : ?>
				<div class="cfdg-metabox-reasons">
					<strong><?php esc_html_e( 'Risk Breakdown:', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></strong>
					<ul>
						<?php foreach ( $reasons as $reason ) : ?>
							<li><?php echo esc_html( (string) $reason ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<div class="cfdg-metabox-actions">
				<?php if ( 'auto-draft' === $order->get_status() ) : ?>
					<p class="description">
						<?php esc_html_e( 'Save this order first to calculate its risk score or update blocklist/VIP lists.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
					</p>
				<?php else : ?>
					<a class="button button-secondary cfdg-action-btn" href="<?php echo esc_url( $block_url ); ?>">
						<?php esc_html_e( 'Add to Blocklist', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
					</a>
					<a class="button button-secondary cfdg-action-btn" href="<?php echo esc_url( $allow_url ); ?>">
						<?php esc_html_e( 'Mark as VIP Trusted', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
					</a>
					<a class="button button-link cfdg-action-link" href="<?php echo esc_url( $rescore_url ); ?>">
						<?php esc_html_e( 'Recalculate Risk Score', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Build a nonce-protected URL for a 1-click Order Edit quick action.
	 *
	 * @since 1.0.0
	 * @param int    $order_id Order ID.
	 * @param string $task     Action key (block_customer|allow_customer|rescore_order).
	 * @return string
	 */
	private function build_quick_action_url( $order_id, $task ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'cfdg_order_quick_action',
					'order_id' => absint( $order_id ),
					'task'     => sanitize_key( $task ),
				),
				admin_url( 'admin-post.php' )
			),
			'cfdg_order_quick_action'
		);
	}

	/**
	 * Handle 1-click Blocklist, VIP Allowlist, and Re-score actions from the Order Edit metabox.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_order_quick_action() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
		}

		check_admin_referer( 'cfdg_order_quick_action' );

		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$task     = isset( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : '';

		if ( $order_id <= 0 || ! in_array( $task, array( 'block_customer', 'allow_customer', 'rescore_order' ), true ) ) {
			wp_die( esc_html__( 'Invalid order action request.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! is_a( $order, 'WC_Order' ) ) {
			wp_die( esc_html__( 'Order not found.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
		}

		$settings    = CFDG_Plugin::get_settings( true );
		$identifiers = array_filter(
			array(
				trim( (string) $order->get_billing_phone() ),
				trim( (string) $order->get_billing_email() ),
			)
		);

		if ( 'block_customer' === $task && ! empty( $identifiers ) ) {
			$settings['blocklist_entries'] = CFDG_Plugin::append_to_list( (string) $settings['blocklist_entries'], $identifiers );
			$settings['allowlist_entries'] = CFDG_Plugin::remove_from_list( (string) $settings['allowlist_entries'], $identifiers );
			CFDG_Plugin::save_settings( $settings );
			$order->add_order_note( __( 'COD Fraud Guard: Customer billing phone/email added to Manual Blocklist.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
			CFDG_Risk_Engine::score_and_save_order( $order );
		} elseif ( 'allow_customer' === $task && ! empty( $identifiers ) ) {
			$settings['allowlist_entries'] = CFDG_Plugin::append_to_list( (string) $settings['allowlist_entries'], $identifiers );
			$settings['blocklist_entries'] = CFDG_Plugin::remove_from_list( (string) $settings['blocklist_entries'], $identifiers );
			CFDG_Plugin::save_settings( $settings );
			$order->add_order_note( __( 'COD Fraud Guard: Customer billing phone/email added to VIP Allowlist.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
			CFDG_Risk_Engine::score_and_save_order( $order );
		} elseif ( 'rescore_order' === $task ) {
			CFDG_Risk_Engine::score_and_save_order( $order );
		}

		$redirect = $order->get_edit_order_url();
		if ( ! $redirect ) {
			$redirect = wp_get_referer();
		}
		if ( ! $redirect ) {
			$redirect = admin_url( 'admin.php?page=cfdg-settings' );
		}

		wp_safe_redirect( $redirect );
		exit;
	}
}
