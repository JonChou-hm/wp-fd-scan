<?php
/**
 * Admin WP_List_Table view under WooCommerce > SEPA Subscriptions.
 *
 * @package Sovrelis_Sepa_Subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Sovrelis_Sepa_Subscriptions_Table extends WP_List_Table {

	/**
	 * Initializes the WooCommerce > SEPA Subscriptions submenu and row actions.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'process_row_actions' ) );
	}

	/**
	 * Registers the submenu item under WooCommerce.
	 */
	public static function register_submenu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'SEPA Subscriptions', 'sovrelis-subscriptions-sepa' ),
			__( 'SEPA Subscriptions', 'sovrelis-subscriptions-sepa' ),
			'manage_woocommerce',
			'sovrelis-subscriptions-sepa',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Processes single-row actions (admin cancellation or Pro actions via hook).
	 */
	public static function process_row_actions(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'], $_GET['sovrelis_action'], $_GET['sub_id'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'sovrelis-subscriptions-sepa' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sub_id = absint( wp_unslash( $_GET['sub_id'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = sanitize_key( wp_unslash( $_GET['sovrelis_action'] ) );

		check_admin_referer( 'sovrelis_sub_action_' . $action . '_' . $sub_id );

		global $wpdb;
		$table_name = $wpdb->prefix . 'sovrelis_subscriptions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$subscription = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table_name, $sub_id ) );

		if ( $subscription && 'cancel' === $action && 'cancelled' !== $subscription->status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table_name,
				array(
					'status'   => 'cancelled',
					'end_date' => current_time( 'mysql', true ),
				),
				array( 'id' => $sub_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);

			do_action( 'sovrelis_sepa_subscription_status_changed', $sub_id, $subscription->status, 'cancelled' );
		} else {
			do_action( 'sovrelis_sepa_handle_admin_row_action', $action, $subscription );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=sovrelis-sepa-subscriptions&updated=1' ) );
		exit;
	}

	/**
	 * Renders the full admin page.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Access denied.', 'sovrelis-subscriptions-sepa' ) );
		}

		$table = new self();
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'SEPA Subscriptions', 'sovrelis-subscriptions-sepa' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=sovrelis_sepa' ) ); ?>" class="page-title-action">
				<?php esc_html_e( 'SEPA Settings', 'sovrelis-subscriptions-sepa' ); ?>
			</a>
			<hr class="wp-header-end">

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Subscription updated.', 'sovrelis-subscriptions-sepa' ); ?></p>
				</div>
			<?php endif; ?>

			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="sovrelis-sepa-subscriptions" />
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'sovrelis_subscription',
				'plural'   => 'sovrelis_subscriptions',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Table columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'id'                => __( 'ID', 'sovrelis-subscriptions-sepa' ),
			'status'            => __( 'Status', 'sovrelis-subscriptions-sepa' ),
			'customer'          => __( 'Customer', 'sovrelis-subscriptions-sepa' ),
			'product'           => __( 'Product', 'sovrelis-subscriptions-sepa' ),
			'recurring_amount'  => __( 'Amount & Cycle', 'sovrelis-subscriptions-sepa' ),
			'next_payment_date' => __( 'Next Payment', 'sovrelis-subscriptions-sepa' ),
			'parent_order_id'   => __( 'Parent Order', 'sovrelis-subscriptions-sepa' ),
		);
	}

	/**
	 * Quick status filter views above the table.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		global $wpdb;
		$table_name     = $wpdb->prefix . 'sovrelis_subscriptions';
		$current_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base_url       = admin_url( 'admin.php?page=sovrelis-sepa-subscriptions' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$counts_raw = $wpdb->get_results(
			$wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', $table_name ),
			OBJECT_K
		);
		$total_all  = 0;
		foreach ( $counts_raw as $row ) {
			$total_all += (int) $row->total;
		}

		$statuses = array(
			''          => __( 'All', 'sovrelis-subscriptions-sepa' ),
			'active'    => __( 'Active', 'sovrelis-subscriptions-sepa' ),
			'trial'     => __( 'Trial', 'sovrelis-subscriptions-sepa' ),
			'paused'    => __( 'Paused', 'sovrelis-subscriptions-sepa' ),
			'past_due'  => __( 'Past Due', 'sovrelis-subscriptions-sepa' ),
			'suspended' => __( 'Suspended', 'sovrelis-subscriptions-sepa' ),
			'cancelled' => __( 'Cancelled', 'sovrelis-subscriptions-sepa' ),
		);

		$views = array();
		foreach ( $statuses as $slug => $label ) {
			$count = '' === $slug ? $total_all : ( isset( $counts_raw[ $slug ] ) ? (int) $counts_raw[ $slug ]->total : 0 );
			if ( '' !== $slug && 0 === $count ) {
				continue;
			}
			$url            = '' === $slug ? $base_url : add_query_arg( 'status', $slug, $base_url );
			$is_current     = ( $current_status === $slug );
			$views[ $slug ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $url ),
				$is_current ? ' class="current"' : '',
				esc_html( $label ),
				$count
			);
		}

		return $views;
	}

	/**
	 * Loads paginated rows from wp_sovrelis_subscriptions.
	 */
	public function prepare_items(): void {
		global $wpdb;

		$table_name   = $wpdb->prefix . 'sovrelis_subscriptions';
		$per_page     = 20;
		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;

		$allowed_statuses = array( 'pending', 'trial', 'active', 'paused', 'past_due', 'suspended', 'cancelled' );
		$status_filter    = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( in_array( $status_filter, $allowed_statuses, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total_items = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table_name, $status_filter )
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->items = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d',
					$table_name,
					$status_filter,
					$per_page,
					$offset
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total_items = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_name )
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->items = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d',
					$table_name,
					$per_page,
					$offset
				)
			);
		}

		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total_items / $per_page ),
			)
		);
	}

	/**
	 * Message displayed when no subscriptions exist yet.
	 */
	public function no_items(): void {
		esc_html_e( 'No SEPA subscriptions recorded yet.', 'sovrelis-subscriptions-sepa' );
	}

	/**
	 * Renders the ID column with hover row actions.
	 *
	 * @param object $item Subscription row.
	 */
	protected function column_id( $item ): string {
		$actions = array();
		if ( 'cancelled' !== $item->status ) {
			$cancel_url        = wp_nonce_url(
				add_query_arg(
					array(
						'page'            => 'sovrelis-subscriptions-sepa',
						'sovrelis_action' => 'cancel',
						'sub_id'          => (int) $item->id,
					),
					admin_url( 'admin.php' )
				),
				'sovrelis_sub_action_cancel_' . (int) $item->id
			);
			$actions['cancel'] = '<a href="' . esc_url( $cancel_url ) . '" style="color:#b32d2e;">' . esc_html__( 'Cancel', 'sovrelis-subscriptions-sepa' ) . '</a>';
		}

		$actions = apply_filters( 'sovrelis_sepa_admin_row_actions', $actions, $item );

		return '<strong>#' . (int) $item->id . '</strong>' . $this->row_actions( $actions );
	}

	/**
	 * Renders standard columns.
	 *
	 * @param object $item        Subscription row.
	 * @param string $column_name Column slug.
	 */
	protected function column_default( $item, $column_name ): string {
		switch ( $column_name ) {
			case 'status':
				$labels = array(
					'pending'   => __( 'Pending', 'sovrelis-subscriptions-sepa' ),
					'trial'     => __( 'Trial', 'sovrelis-subscriptions-sepa' ),
					'active'    => __( 'Active', 'sovrelis-subscriptions-sepa' ),
					'paused'    => __( 'Paused', 'sovrelis-subscriptions-sepa' ),
					'past_due'  => __( 'Past Due', 'sovrelis-subscriptions-sepa' ),
					'suspended' => __( 'Suspended', 'sovrelis-subscriptions-sepa' ),
					'cancelled' => __( 'Cancelled', 'sovrelis-subscriptions-sepa' ),
				);
				$label  = $labels[ $item->status ] ?? $item->status;
				return '<span class="sovrelis-status-badge status-' . esc_attr( $item->status ) . '">' . esc_html( $label ) . '</span>';

			case 'customer':
				$user = get_userdata( (int) $item->user_id );
				if ( ! $user ) {
					return esc_html__( 'Deleted customer', 'sovrelis-subscriptions-sepa' );
				}
				return '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html( $user->display_name ) . '</a><br><small>' . esc_html( $user->user_email ) . '</small>';

			case 'product':
				$product_id = (int) ( $item->variation_id ?: $item->product_id );
				$product    = wc_get_product( $product_id );
				if ( ! $product ) {
					return '#' . $product_id;
				}
				return '<a href="' . esc_url( get_edit_post_link( (int) $item->product_id ) ) . '">' . esc_html( $product->get_name() ) . '</a>';

			case 'recurring_amount':
				$periods = array(
					'day'   => __( 'day(s)', 'sovrelis-subscriptions-sepa' ),
					'week'  => __( 'week(s)', 'sovrelis-subscriptions-sepa' ),
					'month' => __( 'month', 'sovrelis-subscriptions-sepa' ),
					'year'  => __( 'year(s)', 'sovrelis-subscriptions-sepa' ),
				);
				$unit    = $periods[ $item->billing_period ] ?? $item->billing_period;
				if ( (int) $item->billing_interval > 1 ) {
					/* translators: 1: billing interval number, 2: billing period unit */
					$cadence = sprintf( __( 'every %1$d %2$s', 'sovrelis-subscriptions-sepa' ), (int) $item->billing_interval, $unit );
				} else {
					/* translators: %s: billing period unit */
					$cadence = sprintf( __( 'every %s', 'sovrelis-subscriptions-sepa' ), $unit );
				}
				return wp_kses_post( wc_price( (float) $item->recurring_amount, array( 'currency' => $item->currency ) ) ) . ' <small>(' . esc_html( $cadence ) . ')</small>';

			case 'next_payment_date':
				if ( empty( $item->next_payment_date ) ) {
					return '—';
				}
				return esc_html( date_i18n( get_option( 'date_format' ), strtotime( $item->next_payment_date ) ) );

			case 'parent_order_id':
				$order = wc_get_order( (int) $item->parent_order_id );
				if ( ! $order ) {
					return '#' . (int) $item->parent_order_id;
				}
				return '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>';

			default:
				return '';
		}
	}
}

Sovrelis_Sepa_Subscriptions_Table::init();