<?php
defined( 'ABSPATH' ) || exit;

class Wpcfc_Checklist {
	protected static $instance = null;

	// Meta key to store checklist state per order
	const META_KEY = '_wpcfc_checklist';

	public static function get_instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	function __construct() {
		// Add meta box — works for both legacy (shop_order) and HPOS (woocommerce_page_wc-orders)
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );

		// Save checklist via AJAX
		add_action( 'wp_ajax_wpcfc_save_checklist', [ $this, 'ajax_save_checklist' ] );
		add_action( 'wp_ajax_wpcfc_reset_checklist', [ $this, 'ajax_reset_checklist' ] );

		// Load checklist HTML for the quick-edit modal
		add_action( 'wp_ajax_wpcfc_get_checklist_html', [ $this, 'ajax_get_checklist_html' ] );

		// Render modal container in admin footer (once per page)
		add_action( 'admin_footer', [ $this, 'render_modal_container' ] );

		// HPOS orders list column (WooCommerce Custom Order Tables / COT)
		add_filter( 'woocommerce_shop_order_list_table_columns', [ $this, 'add_orders_column' ] );
		add_action( 'woocommerce_shop_order_list_table_custom_column', [ $this, 'render_orders_column_hpos' ], 10, 2 );

		// Legacy orders list column (post-based shop_order)
		add_filter( 'manage_edit-shop_order_columns', [ $this, 'add_orders_column' ] );
		add_action( 'manage_shop_order_posts_custom_column', [ $this, 'render_orders_column_legacy' ], 10, 2 );

		// Auto-reset when order status changes back to processing
		add_action( 'woocommerce_order_status_changed', [ $this, 'maybe_auto_reset' ], 10, 4 );
	}

	// -------------------------------------------------------------------------
	// Meta Box — registered for both legacy and HPOS screens
	// -------------------------------------------------------------------------

	function add_meta_box() {
		// Register on both legacy post screen and HPOS custom order table screen
		$screens = [ 'shop_order', 'woocommerce_page_wc-orders' ];

		foreach ( $screens as $screen ) {
			add_meta_box(
				'wpcfc-checklist',
				esc_html__( 'Order Fulfillment Checklist', 'wpc-order-fulfillment-checklist' ),
				[ $this, 'render_meta_box' ],
				$screen,
				'side',
				'default'
			);
		}
	}

	function render_meta_box( $post_or_order ) {
		// HPOS passes a WC_Order; legacy passes a WP_Post
		$order = ( $post_or_order instanceof WC_Order )
			? $post_or_order
			: wc_get_order( $post_or_order->ID );

		if ( ! $order ) {
			return;
		}

		$this->render_checklist( $order );
	}

	// -------------------------------------------------------------------------
	// Shared rendering
	// -------------------------------------------------------------------------

	function render_checklist( $order ) {
		$order_id = $order->get_id();
		$steps    = Wpcfc_Options::get_steps();
		$checked  = $this->get_checklist_state( $order_id );
		$total    = count( $steps );
		$done     = 0;

		// Count completed steps
		foreach ( $steps as $step ) {
			if ( ! empty( $checked[ $step['id'] ] ) ) {
				$done++;
			}
		}

		$all_done   = ( $total > 0 && $done === $total );
		$settings   = Wpcfc_Options::get_settings();
		$sequential = ( $settings['sequential'] ?? 'no' ) === 'yes';
		?>
        <div class="wpcfc-checklist-wrap <?php echo $all_done ? 'wpcfc-all-done' : ''; ?>"
             data-order-id="<?php echo esc_attr( $order_id ); ?>"
             data-sequential="<?php echo $sequential ? '1' : '0'; ?>">

            <!-- Progress bar -->
            <div class="wpcfc-progress-bar-wrap">
                <div class="wpcfc-progress-bar">
                    <div class="wpcfc-progress-bar-inner"
                         style="width:<?php echo $total > 0 ? esc_attr( round( ( $done / $total ) * 100 ) ) : 0; ?>%"></div>
                </div>
                <span class="wpcfc-progress-label">
					<?php echo esc_html( sprintf(
					/* translators: 1: done steps, 2: total steps */
						__( '%1$d / %2$d steps completed', 'wpc-order-fulfillment-checklist' ),
						$done,
						$total
					) ); ?>
				</span>
            </div>

            <!-- Step list -->
            <ul class="wpcfc-steps-list">
				<?php foreach ( $steps as $step ) :
					$step_id    = sanitize_key( $step['id'] );
					$step_label = sanitize_text_field( $step['label'] );
					$is_checked = ! empty( $checked[ $step_id ] );
					?>
                    <li class="wpcfc-step <?php echo $is_checked ? 'wpcfc-step--done' : ''; ?>"
                        data-step-id="<?php echo esc_attr( $step_id ); ?>">
                        <label class="wpcfc-step-label">
                            <input type="checkbox"
                                   class="wpcfc-step-checkbox"
                                   data-step-id="<?php echo esc_attr( $step_id ); ?>"
								<?php checked( $is_checked ); ?>
                            />
                            <span class="wpcfc-step-text"><?php echo esc_html( $step_label ); ?></span>
                            <span class="wpcfc-step-checkmark dashicons dashicons-yes"></span>
                        </label>
                    </li>
				<?php endforeach; ?>
            </ul>

            <!-- Actions -->
            <div class="wpcfc-checklist-actions">
                <button type="button" class="button wpcfc-btn-reset" data-order-id="<?php echo esc_attr( $order_id ); ?>">
                    <span class="dashicons dashicons-image-rotate"></span>
					<?php esc_html_e( 'Reset Checklist', 'wpc-order-fulfillment-checklist' ); ?>
                </button>
                <span class="wpcfc-save-status"></span>
            </div>
        </div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Orders List column
	// -------------------------------------------------------------------------

	function add_orders_column( $columns ) {
		$settings = Wpcfc_Options::get_settings();

		if ( ( $settings['show_in_list'] ?? 'yes' ) !== 'yes' ) {
			return $columns;
		}

		// Insert before 'actions' column if it exists
		// Note: HPOS uses 'wc_actions', legacy uses 'order_actions'
		$new_columns  = [];
		$action_keys  = [ 'wc_actions', 'order_actions', 'actions' ];
		$inserted     = false;

		foreach ( $columns as $key => $label ) {
			if ( ! $inserted && in_array( $key, $action_keys, true ) ) {
				$new_columns['wpcfc_progress'] = esc_html__( 'Fulfillment', 'wpc-order-fulfillment-checklist' );
				$inserted = true;
			}

			$new_columns[ $key ] = $label;
		}

		// If no actions column found, append at end
		if ( ! $inserted ) {
			$new_columns['wpcfc_progress'] = esc_html__( 'Fulfillment', 'wpc-order-fulfillment-checklist' );
		}

		return $new_columns;
	}

	// HPOS orders list column content
	// Hook: woocommerce_shop_order_list_table_custom_column( $column, $order_or_id )
	// $order_or_id can be a WC_Order object (HPOS) or a numeric post ID (legacy fallback)
	function render_orders_column_hpos( $column, $order_or_id ) {
		if ( $column !== 'wpcfc_progress' ) {
			return;
		}

		if ( is_a( $order_or_id, 'WC_Order' ) ) {
			$this->render_progress_mini( $order_or_id->get_id() );
		} elseif ( is_numeric( $order_or_id ) ) {
			$this->render_progress_mini( (int) $order_or_id );
		}
	}

	// Legacy orders list column content
	// Hook: manage_shop_order_posts_custom_column( $column, $post_id )
	function render_orders_column_legacy( $column, $post_id ) {
		if ( $column !== 'wpcfc_progress' ) {
			return;
		}

		$this->render_progress_mini( (int) $post_id );
	}

	function render_progress_mini( $order_id ) {
		$steps   = Wpcfc_Options::get_steps();
		$checked = $this->get_checklist_state( $order_id );
		$total   = count( $steps );
		$done    = 0;

		foreach ( $steps as $step ) {
			if ( ! empty( $checked[ $step['id'] ] ) ) {
				$done++;
			}
		}

		if ( $total === 0 ) {
			echo '<span class="wpcfc-mini-na">—</span>';

			return;
		}

		$percent  = round( ( $done / $total ) * 100 );
		$all_done = ( $done === $total );
		$title    = sprintf( /* translators: 1: done, 2: total */ __( '%1$d/%2$d steps — click to manage', 'wpc-order-fulfillment-checklist' ), $done, $total );

		// Clickable button — opens the quick-edit modal
		echo '<button type="button"'
		     . ' class="wpcfc-mini-progress' . ( $all_done ? ' wpcfc-mini-progress--done' : '' ) . '"'
		     . ' data-order-id="' . esc_attr( $order_id ) . '"'
		     . ' title="' . esc_attr( $title ) . '"'
		     . '>';
		echo '<span class="wpcfc-mini-bar"><span class="wpcfc-mini-bar-inner" style="width:' . esc_attr( $percent ) . '%"></span></span>';
		echo '<span class="wpcfc-mini-text">' . esc_html( $done . '/' . $total ) . '</span>';
		if ( $all_done ) {
			echo '<span class="wpcfc-mini-done-icon dashicons dashicons-yes-alt"></span>';
		}
		echo '</button>';
	}

	// -------------------------------------------------------------------------
	// Modal container (rendered once in admin footer)
	// -------------------------------------------------------------------------

	function render_modal_container() {
		// Only on order list pages
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		$is_orders_list = ( $screen->id === 'edit-shop_order' ) ||
		                  ( $screen->id === 'woocommerce_page_wc-orders' && empty( $_GET['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $is_orders_list ) {
			return;
		}
		?>
        <div id="wpcfc-modal-overlay" class="wpcfc-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="wpcfc-modal-title">
            <div class="wpcfc-modal">
                <div class="wpcfc-modal-header">
                    <h2 id="wpcfc-modal-title" class="wpcfc-modal-title">
						<?php esc_html_e( 'Order Fulfillment Checklist', 'wpc-order-fulfillment-checklist' ); ?>
                        <span class="wpcfc-modal-order-num"></span>
                    </h2>
                    <button type="button" class="wpcfc-modal-close" aria-label="<?php esc_attr_e( 'Close', 'wpc-order-fulfillment-checklist' ); ?>">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </div>
                <div class="wpcfc-modal-body">
                    <div class="wpcfc-modal-loading">
                        <span class="spinner is-active"></span>
                        <?php esc_html_e( 'Loading checklist…', 'wpc-order-fulfillment-checklist' ); ?>
                    </div>
                    <div class="wpcfc-modal-content"></div>
                </div>
            </div>
        </div>
		<?php
	}

	// -------------------------------------------------------------------------
	// AJAX handlers
	// -------------------------------------------------------------------------

	function ajax_save_checklist() {
		check_ajax_referer( 'wpcfc_save_checklist', 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'wpc-order-fulfillment-checklist' ) ] );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$step_id  = sanitize_key( $_POST['step_id'] ?? '' );
		$checked  = (bool) absint( wp_unslash( $_POST['checked'] ?? 0 ) );

		if ( ! $order_id || ! $step_id ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Invalid request.', 'wpc-order-fulfillment-checklist' ) ] );
		}

		$state = $this->get_checklist_state( $order_id );
		$steps = Wpcfc_Options::get_steps();

		// Validate step_id is in allowed list
		$valid_ids = array_column( $steps, 'id' );

		if ( ! in_array( $step_id, $valid_ids, true ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Invalid step.', 'wpc-order-fulfillment-checklist' ) ] );
		}

		$settings   = Wpcfc_Options::get_settings();
		$sequential = ( $settings['sequential'] ?? 'no' ) === 'yes';

		if ( $sequential ) {
			$step_index = array_search( $step_id, array_column( $steps, 'id' ), true );

			if ( $checked ) {
				// Check all steps up to and including this one
				for ( $i = 0; $i <= $step_index; $i++ ) {
					$state[ $steps[ $i ]['id'] ] = true;
				}
			} else {
				// Uncheck all steps from this one onwards
				for ( $i = $step_index; $i < count( $steps ); $i++ ) {
					unset( $state[ $steps[ $i ]['id'] ] );
				}
			}
		} else {
			if ( $checked ) {
				$state[ $step_id ] = true;
			} else {
				unset( $state[ $step_id ] );
			}
		}

		$this->save_checklist_state( $order_id, $state );

		// Recalculate progress
		$total = count( $steps );
		$done  = 0;

		foreach ( $steps as $step ) {
			if ( ! empty( $state[ $step['id'] ] ) ) {
				$done++;
			}
		}

		wp_send_json_success( [
			'done'     => $done,
			'total'    => $total,
			'percent'  => $total > 0 ? round( ( $done / $total ) * 100 ) : 0,
			'all_done' => ( $done === $total ),
		] );
	}

	function ajax_reset_checklist() {
		check_ajax_referer( 'wpcfc_save_checklist', 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'wpc-order-fulfillment-checklist' ) ] );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );

		if ( ! $order_id ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Invalid order ID.', 'wpc-order-fulfillment-checklist' ) ] );
		}

		$this->save_checklist_state( $order_id, [] );
		$steps = Wpcfc_Options::get_steps();

		wp_send_json_success( [
			'done'    => 0,
			'total'   => count( $steps ),
			'percent' => 0,
		] );
	}

	function ajax_get_checklist_html() {
		check_ajax_referer( 'wpcfc_save_checklist', 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'wpc-order-fulfillment-checklist' ) ] );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );

		if ( ! $order_id ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Invalid order ID.', 'wpc-order-fulfillment-checklist' ) ] );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Order not found.', 'wpc-order-fulfillment-checklist' ) ] );
		}

		// Capture the checklist HTML
		ob_start();
		$this->render_checklist( $order );
		$html = ob_get_clean();

		wp_send_json_success( [
			'html'         => $html,
			'order_number' => '#' . $order->get_order_number(),
		] );
	}

	// -------------------------------------------------------------------------
	// Auto-reset on status change
	// -------------------------------------------------------------------------

	function maybe_auto_reset( $order_id, $from_status, $to_status, $order ) {
		$settings = Wpcfc_Options::get_settings();

		if ( ( $settings['auto_reset'] ?? 'no' ) !== 'yes' ) {
			return;
		}

		if ( $to_status === 'processing' ) {
			$this->save_checklist_state( $order_id, [] );
		}
	}

	// -------------------------------------------------------------------------
	// State helpers
	// -------------------------------------------------------------------------

	function get_checklist_state( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return [];
		}

		$state = $order->get_meta( self::META_KEY, true );

		return is_array( $state ) ? $state : [];
	}

	function save_checklist_state( $order_id, $state ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$order->update_meta_data( self::META_KEY, $state );
		$order->save_meta_data();
	}
}

new Wpcfc_Checklist();
