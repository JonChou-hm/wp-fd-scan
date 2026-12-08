<?php
/** Admin order list and tracking columns. */

namespace CepCerto\Presentation\Admin;

use CepCerto\Application\Order\OrderListService;
use CepCerto\Application\Order\TrackingService;

final class OrderController {
	/** @var OrderListService */
	private $orders;
	/** @var TrackingService */
	private $tracking;

	public function __construct( OrderListService $orders, TrackingService $tracking ) {
		$this->orders   = $orders;
		$this->tracking = $tracking;
	}

	public function register() {
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_tracking_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_classic_column' ), 20, 2 );
		add_filter( 'woocommerce_shop_order_list_table_columns', array( $this, 'add_tracking_column' ), 20 );
		add_action( 'woocommerce_shop_order_list_table_custom_column', array( $this, 'render_hpos_column' ), 20, 2 );
	}

	public function add_tracking_column( $columns ) {
		$columns = is_array( $columns ) ? $columns : array();
		$columns['cepcerto_rastreio'] = __( 'Rastreio', 'cepcerto' );
		return $columns;
	}

	public function render_classic_column( $column, $post_id ) {
		if ( 'cepcerto_rastreio' !== $column ) {
			return;
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $post_id ) : null;
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is escaped in tracking_html().
		echo $this->tracking_html( $order );
	}

	public function render_hpos_column( $column, $order ) {
		if ( 'cepcerto_rastreio' !== $column ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is escaped in tracking_html().
		echo $this->tracking_html( $order );
	}

	public function tracking_html( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return '<span style="color:#999;">—</span>';
		}
		$label = $order->get_meta( '_cepcerto_etiqueta', true );
		if ( ! is_array( $label ) || empty( $label['codigoObjeto'] ) ) {
			return '<span style="color:#999;">—</span>';
		}
		$summary = $this->tracking->summary( (string) $label['codigoObjeto'] );
		if ( ! $summary ) {
			return '<span style="color:#999;">—</span>';
		}
		$code = '<code>' . esc_html( $summary['code'] ) . '</code>';
		if ( '' !== $summary['url'] ) {
			$code = '<a href="' . esc_url( $summary['url'] ) . '" target="_blank" rel="noopener noreferrer">' . $code . '</a>';
		}
		$detail = trim( $summary['description'] . ( '' !== $summary['date'] ? ' · ' . $summary['date'] : '' ) );
		return $code . ( '' !== $detail ? '<br><small style="color:#555;">' . esc_html( $detail ) . '</small>' : '' );
	}

	public function render() {
		$page   = isset( $_GET['orders_page'] ) ? absint( wp_unslash( $_GET['orders_page'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$model  = $this->orders->page( $status, $page, 20 );
		$model['base_url'] = add_query_arg( array( 'page' => 'cepcerto', 'tab' => 'pedidos' ), admin_url( 'admin.php' ) );
		$model['controller'] = $this;
		$view = CEPCERTO_PLUGIN_DIR . 'views/admin/orders.php';
		if ( is_readable( $view ) ) {
			require $view;
		}
	}
}
