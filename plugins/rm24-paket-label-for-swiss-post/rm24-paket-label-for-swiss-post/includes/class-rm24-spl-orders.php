<?php
/**
 * Orders: meta box, bulk action, print page and PDF download.
 *
 * @package RM24_Paket_Label_For_Swiss_Post
 */

defined( 'ABSPATH' ) || exit;

/**
 * RM24 Paket-Label for Swiss Post – orders.
 */
class RM24_SPL_Orders {

	const BULK = 'rm24_spl_print_labels';
	const PAGE = 'rm24-spl-print';

	/**
	 * Hook suffix of the print page.
	 *
	 * @var string
	 */
	public static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_rm24_spl_print', array( __CLASS__, 'handle_print' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_filter( 'bulk_actions-' . $screen, array( __CLASS__, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-' . $screen, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		}
	}

	/**
	 * Capability to print labels.
	 *
	 * @return string
	 */
	public static function capability() {
		return 'edit_shop_orders';
	}

	/**
	 * PRO badge.
	 *
	 * @return string
	 */
	public static function pro_badge() {
		return class_exists( 'RM24_Hub' ) ? RM24_Hub::pro_badge() : '<span class="rm24-badge rm24-badge-pro">PRO</span>';
	}

	/**
	 * Order screen id (HPOS or classic).
	 *
	 * @return string
	 */
	public static function order_screen() {
		return function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	}

	/**
	 * Hidden print page (reached from the bulk action).
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page( '', __( 'Print labels', 'rm24-paket-label-for-swiss-post' ), '', self::capability(), self::PAGE, array( __CLASS__, 'render_print_page' ) );
		if ( self::$hook ) {
			add_action( 'load-' . self::$hook, array( __CLASS__, 'print_page_title' ) );
		}
	}

	/**
	 * Browser title of the hidden print page (WordPress finds none for pages without a menu entry).
	 */
	public static function print_page_title() {
		global $title;
		$title = __( 'Print labels', 'rm24-paket-label-for-swiss-post' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Hidden admin page has no menu title.
	}

	/**
	 * Assets on the order screens, the print page and the settings page.
	 *
	 * @param string $hook_suffix Hook suffix.
	 */
	public static function assets( $hook_suffix ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ours   = in_array( $hook_suffix, array_filter( array( self::$hook, RM24_SPL_Settings::$hook ) ), true )
			|| ( $screen && in_array( $screen->id, array( self::order_screen(), 'shop_order', 'woocommerce_page_wc-orders' ), true ) );
		if ( ! $ours ) {
			return;
		}
		if ( class_exists( 'RM24_Hub' ) && $hook_suffix === self::$hook ) {
			RM24_Hub::assets( 'rm24_page_' . self::PAGE );
		}
		wp_enqueue_style( 'rm24-spl-admin', RM24_SPL_URL . 'assets/admin.css', array(), RM24_SPL_VERSION );
		wp_enqueue_script( 'rm24-spl-admin', RM24_SPL_URL . 'assets/admin.js', array(), RM24_SPL_VERSION, true );
		wp_localize_script(
			'rm24-spl-admin',
			'RM24SPL',
			array(
				'printUrl' => admin_url( 'admin-post.php' ),
				'nonce'    => wp_create_nonce( 'rm24_spl_print' ),
			)
		);
	}

	/**
	 * Meta box on the order screen.
	 */
	public static function meta_box() {
		add_meta_box( 'rm24_spl_box', __( 'Shipping label', 'rm24-paket-label-for-swiss-post' ), array( __CLASS__, 'render_meta_box' ), self::order_screen(), 'side', 'high' );
	}

	/**
	 * Sheet select and start position grid.
	 *
	 * @param string $sheet Selected sheet.
	 */
	public static function render_sheet_fields( $sheet ) {
		$sheets = RM24_SPL_Settings::sheets();
		$id     = wp_unique_id( 'rm24-spl-sheet-' );
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>"><strong><?php esc_html_e( 'Label sheet', 'rm24-paket-label-for-swiss-post' ); ?></strong></label>
			<select id="<?php echo esc_attr( $id ); ?>" name="sheet" class="rm24-spl-sheet">
				<?php foreach ( $sheets as $key => $def ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" data-cols="<?php echo esc_attr( $def['cols'] ); ?>" data-rows="<?php echo esc_attr( $def['rows'] ); ?>" <?php selected( $sheet, $key ); ?>><?php echo esc_html( $def['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p><strong><?php esc_html_e( 'Start at position', 'rm24-paket-label-for-swiss-post' ); ?></strong><br><span class="description"><?php esc_html_e( 'Click the first free label of your sheet.', 'rm24-paket-label-for-swiss-post' ); ?></span></p>
		<div class="rm24-spl-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Start at position', 'rm24-paket-label-for-swiss-post' ); ?>"></div>
		<input type="hidden" name="start" class="rm24-spl-start" value="1">
		<?php
	}

	/**
	 * Order meta box.
	 *
	 * @param WP_Post|WC_Order $object Post or order.
	 */
	public static function render_meta_box( $object ) {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order ) {
			return;
		}
		$o     = RM24_SPL_Settings::all();
		$lines = RM24_SPL_Labels::recipient_lines( $order, $o['sender_country'] );
		?>
		<div class="rm24-spl-print" data-orders="<?php echo esc_attr( $order->get_id() ); ?>">
			<p class="rm24-spl-address"><?php echo $lines ? implode( '<br>', array_map( 'esc_html', $lines ) ) : esc_html__( 'This order has no address.', 'rm24-paket-label-for-swiss-post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped per line. ?></p>
			<?php
			/**
			 * Order box content (RM24 Paket-Label for Swiss Post PRO: service, signature, tracking number).
			 *
			 * @param WC_Order $order Order.
			 */
			do_action( 'rm24_spl_order_box', $order );
			self::render_sheet_fields( $o['sheet'] );
			?>
			<button type="button" class="button button-primary rm24-spl-go"<?php disabled( ! $lines ); ?>><?php esc_html_e( 'Print label (PDF)', 'rm24-paket-label-for-swiss-post' ); ?></button>
			<?php if ( ! has_action( 'rm24_spl_order_box' ) ) : ?>
				<p class="rm24-spl-pro-hint"><?php echo self::pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup. ?> <a href="<?php echo esc_url( RM24_SPL_PRO_URL ); ?>" target="_blank"><?php esc_html_e( 'Franked Swiss Post labels with tracking number', 'rm24-paket-label-for-swiss-post' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Bulk action in the order list.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions[ self::BULK ] = __( 'Print shipping labels', 'rm24-paket-label-for-swiss-post' );
		return $actions;
	}

	/**
	 * Bulk action: go to the print page.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param array  $ids      Order IDs.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( self::BULK !== $action || empty( $ids ) ) {
			return $redirect;
		}
		return add_query_arg(
			array(
				'page'   => self::PAGE,
				'orders' => implode( ',', array_map( 'absint', (array) $ids ) ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Order IDs from a comma separated list.
	 *
	 * @param string $list List.
	 * @return int[]
	 */
	public static function parse_ids( $list ) {
		return array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $list ) ) ) ) ), 0, 200 );
	}

	/**
	 * Print page after the bulk action.
	 */
	public static function render_print_page() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$ids    = self::parse_ids( isset( $_GET['orders'] ) ? sanitize_text_field( wp_unslash( $_GET['orders'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$orders = array_filter( array_map( 'wc_get_order', $ids ) );
		$o      = RM24_SPL_Settings::all();
		?>
		<div class="wrap rm24-wrap rm24-spl">
			<?php
			if ( class_exists( 'RM24_Hub' ) ) {
				RM24_Hub::page_header( __( 'Print labels', 'rm24-paket-label-for-swiss-post' ), RM24_SPL_VERSION );
			}
			?>
			<div class="rm24-card rm24-spl-print" data-orders="<?php echo esc_attr( implode( ',', array_map( static function ( $order ) { return $order->get_id(); }, $orders ) ) ); ?>">
				<?php if ( ! $orders ) : ?>
					<p><?php esc_html_e( 'No orders selected.', 'rm24-paket-label-for-swiss-post' ); ?></p>
				<?php else : ?>
					<h2>
						<?php
						/* translators: %d: number of orders */
						echo esc_html( sprintf( __( 'Selected orders: %d', 'rm24-paket-label-for-swiss-post' ), count( $orders ) ) );
						?>
					</h2>
					<p class="rm24-muted">
						<?php
						echo esc_html(
							implode(
								', ',
								array_map(
									static function ( $order ) {
										return '#' . $order->get_order_number() . ' ' . trim( $order->get_formatted_shipping_full_name() ? $order->get_formatted_shipping_full_name() : $order->get_formatted_billing_full_name() );
									},
									$orders
								)
							)
						);
						?>
					</p>
					<div class="rm24-spl-columns">
						<div>
							<?php
							/**
							 * Print page options (RM24 Paket-Label for Swiss Post PRO: franked labels).
							 *
							 * @param WC_Order[] $orders Orders.
							 */
							do_action( 'rm24_spl_print_options', $orders );
							self::render_sheet_fields( $o['sheet'] );
							?>
							<button type="button" class="button button-primary button-large rm24-spl-go"><?php esc_html_e( 'Print labels (PDF)', 'rm24-paket-label-for-swiss-post' ); ?></button>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Stream the PDF.
	 */
	public static function handle_print() {
		check_admin_referer( 'rm24_spl_print' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rm24-paket-label-for-swiss-post' ), 403 );
		}
		$ids    = self::parse_ids( isset( $_GET['orders'] ) ? sanitize_text_field( wp_unslash( $_GET['orders'] ) ) : '' );
		$orders = array_values( array_filter( array_map( 'wc_get_order', $ids ) ) );
		if ( ! $orders ) {
			wp_die( esc_html__( 'No orders selected.', 'rm24-paket-label-for-swiss-post' ) );
		}
		$args = array(
			'sheet' => isset( $_GET['sheet'] ) ? sanitize_key( wp_unslash( $_GET['sheet'] ) ) : RM24_SPL_Settings::all()['sheet'],
			'start' => isset( $_GET['start'] ) ? absint( $_GET['start'] ) : 1,
		);
		/**
		 * Print arguments from the request (RM24 Paket-Label for Swiss Post PRO: service, signature …).
		 *
		 * @param array $args    Arguments.
		 * @param array $request Query arguments, sanitized as plain text.
		 */
		$request = map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only print view; nonce checked above.
		$args    = (array) apply_filters( 'rm24_spl_print_args', $args, is_array( $request ) ? $request : array() );
		/**
		 * Before printing; return error messages to stop (RM24 Paket-Label for Swiss Post PRO: creates the labels at Swiss Post).
		 *
		 * @param string[]   $errors Errors.
		 * @param WC_Order[] $orders Orders.
		 * @param array      $args   Arguments.
		 */
		$errors = (array) apply_filters( 'rm24_spl_before_print', array(), $orders, $args );
		if ( $errors ) {
			$html = '<h1>' . esc_html__( 'The labels could not be created', 'rm24-paket-label-for-swiss-post' ) . '</h1><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $errors ) ) . '</li></ul>';
			wp_die( wp_kses_post( $html ), esc_html__( 'Print labels', 'rm24-paket-label-for-swiss-post' ), array( 'back_link' => true ) );
		}
		$pdf = RM24_SPL_Labels::pdf( $orders, $args['sheet'], $args['start'], $args );
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="labels-' . ( 1 === count( $orders ) ? $orders[0]->get_order_number() : gmdate( 'Y-m-d-His' ) ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF.
		exit;
	}
}
