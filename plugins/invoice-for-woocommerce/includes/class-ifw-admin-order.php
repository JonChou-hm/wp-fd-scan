<?php
/**
 * Order screen: invoice meta box, orders list columns and secure downloads.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin order integration (works with legacy post storage and HPOS).
 */
class IFW_Admin_Order {

	/**
	 * Orders that received an automatic number during this request.
	 *
	 * @var int[]
	 */
	private static $auto_numbered = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save' ), 60, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'maybe_auto_number' ), 10, 4 );
		add_action( 'admin_post_ifw_invoice', array( __CLASS__, 'download' ) );
		add_action( 'admin_init', array( __CLASS__, 'legacy_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );

		// Orders list - legacy posts screen.
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column_legacy' ), 20, 2 );
		// Orders list - HPOS screen.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column_hpos' ), 20, 2 );
	}

	/**
	 * Whether the current user may work with invoices.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function user_can( $order_id = 0 ) {
		$can = current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_shop_orders' );
		return (bool) apply_filters( 'ifw_user_can_manage_invoice', $can, $order_id );
	}

	/**
	 * Secure download URL for an invoice.
	 *
	 * @param WC_Order $order  Order.
	 * @param bool     $inline Open in the browser.
	 * @param string   $lang   '' or 'lang' (second-language invoice).
	 * @return string
	 */
	public static function download_url( $order, $inline = false, $lang = '' ) {
		$args = array(
			'action'   => 'ifw_invoice',
			'order_id' => $order->get_id(),
		);
		if ( $inline ) {
			$args['inline'] = 1;
		}
		if ( 'lang' === $lang ) {
			$args['lang'] = 'lang';
		}
		$args['_wpnonce'] = wp_create_nonce( 'ifw_invoice_' . $order->get_id() );
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Register the meta box on both order screens.
	 */
	public static function add_meta_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		add_meta_box( 'ifw_box_id', __( 'Create Invoice', 'invoice-for-woocommerce' ), array( __CLASS__, 'render_meta_box' ), array_unique( $screens ), 'normal', 'high' );
	}

	/**
	 * Meta box content.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post (legacy) or order (HPOS).
	 */
	public static function render_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}

		if ( ! IFW_Order::can_invoice( $order ) ) {
			$labels = array();
			foreach ( IFW_Order::allowed_statuses() as $status ) {
				$labels[] = wc_get_order_status_name( $status );
			}
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: list of order statuses */
					__( 'Invoices can be created for orders with status: %s.', 'invoice-for-woocommerce' ),
					implode( ', ', $labels )
				)
			) . '</p>';
			return;
		}

		$number     = IFW_Order::invoice_number( $order );
		$suggestion = '' === $number ? IFW_Order::next_number() : '';
		$active     = (string) $order->get_meta( 'ifv_activate_invoice' );
		$flag       = ifw_flag_url( (string) get_option( 'countries_flag' ) );

		wp_nonce_field( 'ifw_save_invoice', 'ifw_invoice_nonce' );
		?>
		<table class="ifw-order-box">
			<tr>
				<td>
					<label for="invoice_number"><?php esc_html_e( 'Invoice Number:', 'invoice-for-woocommerce' ); ?></label>
					<input id="invoice_number" type="text" name="invoice_number" maxlength="50" value="<?php echo esc_attr( $number ); ?>" <?php echo '' !== $suggestion ? 'placeholder="' . esc_attr( $suggestion ) . '"' : ''; ?>>
					<?php if ( '' !== $suggestion ) : ?>
						<button type="button" class="button" onclick="document.getElementById('invoice_number').value=this.getAttribute('data-number');" data-number="<?php echo esc_attr( $suggestion ); ?>">
							<?php
							/* translators: %s: suggested invoice number */
							echo esc_html( sprintf( __( 'Use %s', 'invoice-for-woocommerce' ), $suggestion ) );
							?>
						</button>
					<?php endif; ?>
					<button type="submit" class="button save_order button-primary" name="save" value="Update"><?php esc_html_e( 'Save', 'invoice-for-woocommerce' ); ?></button>
				</td>
			</tr>
			<?php if ( '' !== $number ) : ?>
				<tr>
					<td>
						<a class="button" href="<?php echo esc_url( self::download_url( $order ) ); ?>">
							<?php esc_html_e( 'Generate Invoice', 'invoice-for-woocommerce' ); ?>
							<?php if ( $flag ) : ?>
								<img style="width:20px; height:12px;" alt="" src="<?php echo esc_url( $flag ); ?>">
							<?php endif; ?>
						</a>
						<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( self::download_url( $order, true ) ); ?>"><?php esc_html_e( 'Preview', 'invoice-for-woocommerce' ); ?></a>
						<select name="ifv_activate_invoice" id="ifv_activate_invoice" class="ifv_activate_invoice">
							<?php foreach ( self::activation_options( $active ) as $ifw_value => $ifw_label ) : ?>
								<option value="<?php echo esc_attr( $ifw_value ); ?>" <?php selected( $active, $ifw_value ); ?>><?php echo esc_html( $ifw_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php do_action( 'ifw_meta_box_main_invoice_after', $order ); ?>
						<?php if ( IFW_Order::has_snapshot( $order ) ) : ?>
							<p>
								<label>
									<input type="checkbox" name="ifw_refresh_snapshot" value="1">
									<?php esc_html_e( 'Update the invoice data (customer, address, products, totals) from the current order when saving.', 'invoice-for-woocommerce' ); ?>
								</label>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<?php do_action( 'ifw_meta_box_rows', $order ); ?>
			<?php endif; ?>
		</table>
		<?php
	}

	/**
	 * Options of the "activate invoice" select.
	 *
	 * @param string $current Current value.
	 * @return array<string,string>
	 */
	public static function activation_options( $current = '' ) {
		$options = array(
			''               => __( 'Deactivate Invoice', 'invoice-for-woocommerce' ),
			'yes_order_list' => __( 'Activate Invoice to order list', 'invoice-for-woocommerce' ),
		);
		if ( 'yes' === $current ) {
			$options['yes'] = __( 'Activate Invoice to order list and user account', 'invoice-for-woocommerce' );
		}
		return (array) apply_filters( 'ifw_activation_options', $options, $current );
	}

	/**
	 * Save invoice fields. Runs after WooCommerce verified its nonce and saved the order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function save( $order_id ) {
		if ( ! isset( $_POST['ifw_invoice_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ifw_invoice_nonce'] ) ), 'ifw_save_invoice' ) ) {
			// The VAT field may be on the page even when the invoice box is not (e.g. not allowed status).
			self::save_vat_field( $order_id );
			return;
		}
		if ( ! self::user_can( $order_id ) ) {
			return;
		}
		self::save_vat_field( $order_id );

		$order = wc_get_order( $order_id );
		if ( ! $order || ! IFW_Order::can_invoice( $order ) ) {
			return;
		}

		$old_number = IFW_Order::invoice_number( $order );
		$new_number = isset( $_POST['invoice_number'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['invoice_number'] ) ), 0, 50 ) : $old_number;

		// Do not wipe a number that was assigned automatically in this same request.
		if ( '' === $new_number && in_array( (int) $order_id, self::$auto_numbered, true ) ) {
			$new_number = $old_number;
		}

		if ( $new_number !== $old_number ) {
			$taken = '' !== $new_number ? IFW_Order::orders_with_number( $new_number, $order_id ) : array();
			if ( $taken ) {
				self::add_notice(
					sprintf(
						/* translators: 1: invoice number, 2: order number */
						__( 'Invoice number %1$s is already used by order #%2$s. The invoice number was not changed.', 'invoice-for-woocommerce' ),
						$new_number,
						implode( ', #', $taken )
					),
					'error'
				);
				$new_number = $old_number;
			} else {
				$order->update_meta_data( 'invoice_number', $new_number );
				if ( '' !== $new_number ) {
					IFW_Order::bump_counter( $new_number );
				}
			}
		}

		if ( isset( $_POST['ifv_activate_invoice'] ) ) {
			$active = sanitize_key( wp_unslash( $_POST['ifv_activate_invoice'] ) );
			if ( array_key_exists( $active, self::activation_options( 'yes' ) ) ) {
				$order->update_meta_data( 'ifv_activate_invoice', $active );
			}
		}
		$order->save();

		if ( '' !== $new_number && ( ! IFW_Order::has_snapshot( $order ) || ! empty( $_POST['ifw_refresh_snapshot'] ) ) ) {
			IFW_Order::snapshot( $order );
		}

		if ( '' !== $new_number && IFW_Order::is_active( $order ) ) {
			$result = IFW_Pdf::store( $order );
			if ( is_wp_error( $result ) ) {
				self::add_notice( $result->get_error_message(), 'error' );
			}
		} elseif ( ! IFW_Order::is_active( $order ) || '' === $new_number ) {
			IFW_Pdf::delete_file( $order );
		}

		do_action( 'ifw_invoice_saved', $order, $new_number );
	}

	/**
	 * Save the VAT number field shown under the billing address.
	 *
	 * @param int $order_id Order ID.
	 */
	private static function save_vat_field( $order_id ) {
		// The WooCommerce order nonce was verified before this hook runs.
		if ( ! isset( $_POST['ifw_admin_vat_number'] ) || ! self::user_can( $order_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$vat = strtoupper( sanitize_text_field( wp_unslash( $_POST['ifw_admin_vat_number'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$vat = substr( preg_replace( '/[^A-Z0-9+*]/', '', $vat ), 0, 20 );
		if ( IFW_Order::vat_number( $order ) !== $vat ) {
			$order->update_meta_data( 'vat_number', $vat );
			$order->save();
		}
	}

	/**
	 * Assign an automatic invoice number when an order reaches an allowed status.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function maybe_auto_number( $order_id, $from, $to, $order = null ) {
		if ( ! get_option( 'ifw_auto_number' ) || ! in_array( $to, IFW_Order::allowed_statuses(), true ) ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || '' !== IFW_Order::invoice_number( $order ) ) {
			return;
		}
		if ( '' !== IFW_Order::assign_next_number( $order ) ) {
			self::$auto_numbered[] = (int) $order_id;
			if ( ! IFW_Order::has_snapshot( $order ) ) {
				IFW_Order::snapshot( $order );
			}
		}
	}

	/**
	 * Handle the invoice download / preview request.
	 */
	public static function download() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		if ( ! $order_id || ! self::user_can( $order_id ) ) {
			wp_die( esc_html__( 'You do not have permission to download this invoice.', 'invoice-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ifw_invoice_' . $order_id );

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'invoice-for-woocommerce' ), '', array( 'response' => 404 ) );
		}
		if ( ! IFW_Order::has_snapshot( $order ) ) {
			IFW_Order::snapshot( $order );
		}
		$lang = isset( $_GET['lang'] ) && 'lang' === $_GET['lang'] && IFW_PREMIUM ? 'lang' : '';
		do_action( 'ifw_before_invoice_download', $order, $lang );
		IFW_Pdf::stream( $order, ! empty( $_GET['inline'] ), $lang );
	}

	/**
	 * Keep download links from version 2.x working (post.php?...&link=go and edit.php?...&invoice=ID).
	 */
	public static function legacy_links() {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only redirects to the nonce-protected handler.
		$order_id = 0;
		if ( 'post.php' === $pagenow && isset( $_GET['link'], $_GET['post'] ) && 'go' === $_GET['link'] ) {
			$order_id = absint( $_GET['post'] );
		} elseif ( 'edit.php' === $pagenow && isset( $_GET['invoice'], $_GET['post_type'] ) && 'shop_order' === $_GET['post_type'] ) {
			$order_id = absint( $_GET['invoice'] );
		}
		// phpcs:enable
		if ( ! $order_id || ! self::user_can( $order_id ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order ) {
			wp_safe_redirect( self::download_url( $order ) );
			exit;
		}
	}

	/**
	 * Add the invoice (and VAT) columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$new['ifv-active'] = __( 'Invoices', 'invoice-for-woocommerce' );
			}
			if ( 'order_total' === $key && get_option( 'activate_all_VAT_fields' ) ) {
				$new['VAT_EU'] = __( 'EU VAT or TAX', 'invoice-for-woocommerce' );
			}
		}
		if ( ! isset( $new['ifv-active'] ) ) {
			$new['ifv-active'] = __( 'Invoices', 'invoice-for-woocommerce' );
		}
		return (array) apply_filters( 'ifw_order_columns', $new );
	}

	/**
	 * Column content - legacy screen.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Order ID.
	 */
	public static function column_legacy( $column, $post_id ) {
		if ( self::is_own_column( $column ) ) {
			self::column_content( $column, wc_get_order( $post_id ) );
		}
	}

	/**
	 * Whether a column belongs to this plugin.
	 *
	 * @param string $column Column key.
	 * @return bool
	 */
	private static function is_own_column( $column ) {
		return in_array( $column, (array) apply_filters( 'ifw_own_order_columns', array( 'ifv-active', 'VAT_EU' ) ), true );
	}

	/**
	 * Column content - HPOS screen.
	 *
	 * @param string   $column Column.
	 * @param WC_Order $order  Order.
	 */
	public static function column_hpos( $column, $order ) {
		if ( self::is_own_column( $column ) ) {
			self::column_content( $column, $order instanceof WC_Order ? $order : wc_get_order( $order ) );
		}
	}

	/**
	 * Print column content.
	 *
	 * @param string   $column Column.
	 * @param WC_Order $order  Order.
	 */
	private static function column_content( $column, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( 'ifv-active' === $column ) {
			$number = IFW_Order::invoice_number( $order );
			if ( '' === $number ) {
				return;
			}
			echo '<div class="ifw-col">';
			echo '<span class="ifw-num" title="' . esc_attr__( 'Invoice Number', 'invoice-for-woocommerce' ) . '">№ ' . esc_html( $number ) . '</span>';
			ob_start();
			if ( IFW_Order::is_active( $order ) && self::user_can( $order->get_id() ) ) {
				self::column_button( self::download_url( $order ), (string) get_option( 'countries_flag' ) );
			}
			do_action( 'ifw_invoice_column_buttons', $order );
			$buttons = (string) ob_get_clean();
			if ( '' !== trim( $buttons ) ) {
				echo '<div class="ifw-btns">' . $buttons . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in column_button().
			}
			do_action( 'ifw_invoice_column_after', $order );
			echo '</div>';
			return;
		}

		if ( 'VAT_EU' === $column ) {
			$country = $order->get_billing_country();
			if ( $country && invoice_for_woocommerce_isEU( $country ) ) {
				echo '<img class="ifv-order-flag" alt="EU" src="' . esc_url( IFW_URL . 'assets/flags/europe-flag.jpg' ) . '" /> ';
			}
			echo esc_html__( 'TAX Rate', 'invoice-for-woocommerce' ) . ' ' . esc_html( IFW_Order::tax_percent( $order ) );
			$vat = IFW_Order::vat_number( $order );
			echo '<br>';
			if ( '' !== $vat ) {
				echo '<strong>' . esc_html( $vat ) . '</strong>';
				$status = (string) $order->get_meta( '_ifw_vat_status' );
				if ( 'valid' === $status ) {
					echo ' <span class="dashicons dashicons-yes" style="color:#2B9100" title="' . esc_attr__( 'Valid (VIES)', 'invoice-for-woocommerce' ) . '"></span>';
				} elseif ( 'unverified' === $status ) {
					echo ' <span class="dashicons dashicons-warning" style="color:#dba617" title="' . esc_attr__( 'Not verified - VIES was unavailable', 'invoice-for-woocommerce' ) . '"></span>';
				}
			} elseif ( $country ) {
				echo esc_html( IFW_Order::country_name( $country ) );
			}
			return;
		}

		do_action( 'ifw_order_column_content', $column, $order );
	}

	/**
	 * Compact download button for the orders list: flag + "PDF" + download icon.
	 *
	 * @param string $url          Download URL.
	 * @param string $country_name Flag country (option value).
	 */
	public static function column_button( $url, $country_name ) {
		$flag  = ifw_flag_url( $country_name );
		$title = '' !== $country_name
			/* translators: %s: country name of the invoice language */
			? sprintf( __( 'Download invoice (%s)', 'invoice-for-woocommerce' ), $country_name )
			: __( 'Download invoice', 'invoice-for-woocommerce' );
		echo '<a class="ifw-btn" href="' . esc_url( $url ) . '" title="' . esc_attr( $title ) . '" aria-label="' . esc_attr( $title ) . '">';
		if ( $flag ) {
			echo '<img class="ifw-btn-flag" alt="" src="' . esc_url( $flag ) . '">';
		}
		echo '<span class="ifw-btn-text">PDF</span><span class="dashicons dashicons-download" aria-hidden="true"></span></a>';
	}

	/**
	 * Queue an admin notice for the current user.
	 *
	 * @param string $message Message.
	 * @param string $type    error|success|warning.
	 */
	public static function add_notice( $message, $type = 'error' ) {
		$key            = 'ifw_notices_' . get_current_user_id();
		$notices        = (array) get_transient( $key );
		$notices[]      = array(
			'message' => (string) $message,
			'type'    => $type,
		);
		set_transient( $key, array_filter( $notices ), 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Show queued notices.
	 */
	public static function notices() {
		$key     = 'ifw_notices_' . get_current_user_id();
		$notices = get_transient( $key );
		if ( empty( $notices ) || ! is_array( $notices ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $notices as $notice ) {
			if ( empty( $notice['message'] ) ) {
				continue;
			}
			$type = in_array( $notice['type'], array( 'error', 'success', 'warning', 'info' ), true ) ? $notice['type'] : 'error';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p><strong>' . esc_html__( 'Invoice for WooCommerce:', 'invoice-for-woocommerce' ) . '</strong> ' . esc_html( $notice['message'] ) . '</p></div>';
		}
	}
}
