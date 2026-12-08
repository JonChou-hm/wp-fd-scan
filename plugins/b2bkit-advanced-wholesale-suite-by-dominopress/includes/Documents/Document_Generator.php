<?php
/**
 * Document Generator
 *
 * @package B2BKit\Documents
 */

namespace B2BKit\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Document_Generator {

	public function init() {
		add_action( 'init', array( $this, 'add_rewrite_endpoints' ) );
		add_action( 'template_redirect', array( $this, 'render_document' ) );
	}

	public function add_rewrite_endpoints() {
		add_rewrite_rule( '^b2bkit-doc/([^/]+)/([^/]+)/?', 'index.php?b2bkit_doc_type=$matches[1]&b2bkit_doc_id=$matches[2]', 'top' );
		add_rewrite_tag( '%b2bkit_doc_type%', '([^&]+)' );
		add_rewrite_tag( '%b2bkit_doc_id%', '([0-9]+)' );
	}

	public function render_document() {
		global $wp_query;

		$doc_type = $wp_query->get( 'b2bkit_doc_type' );
		$doc_id   = $wp_query->get( 'b2bkit_doc_id' );

		if ( ! $doc_type || ! $doc_id ) {
			return;
		}

		// Security Check
		if ( ! is_user_logged_in() ) {
			wp_die( 'Unauthorized Access' );
		}

		// Rendering logic
		$this->output_html_for_print( $doc_type, $doc_id );
		exit;
	}

	private function output_html_for_print( $type, $id ) {
		global $wpdb;
		
		$order_id = 0;
		if ( 'invoice' === $type ) {
			$order_id = $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$wpdb->prefix}b2bkit_invoices WHERE id = %d", $id ) );
		}
		
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			wp_die( 'Invalid Document Reference' );
		}
		
		$items = $order->get_items();
		
		?>
		<!DOCTYPE html>
		<html>
		<head>
			<title>B2BKit <?php echo ucfirst( esc_html( $type ) ); ?> #<?php echo esc_html( $id ); ?></title>
			<style>
				body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; padding: 40px; color: #333; }
				.header { display: flex; justify-content: space-between; border-bottom: 2px solid #eee; padding-bottom: 20px; margin-bottom: 20px; }
				.brand { font-size: 24px; font-weight: bold; }
				.meta { text-align: right; color: #666; }
				.table { width: 100%; border-collapse: collapse; margin-top: 30px; }
				.table th, .table td { padding: 12px; border-bottom: 1px solid #eee; text-align: left; }
				@media print {
					@page { margin: 0; }
					body { padding: 2cm; }
				}
			</style>
		</head>
		<body onload="window.print()">
			<div class="header">
				<div class="brand">B2BKit <?php echo ucfirst( esc_html( $type ) ); ?></div>
				<div class="meta">
					<div>Document ID: #<?php echo esc_html( $id ); ?></div>
					<div>Order ID: #<?php echo esc_html( $order->get_id() ); ?></div>
					<div>Date: <?php echo esc_html( $order->get_date_created()->date( 'Y-m-d' ) ); ?></div>
				</div>
			</div>
			
			<p>Billing Address:</p>
			<address>
				<?php echo wp_kses_post( $order->get_formatted_billing_address() ); ?>
			</address>
			
			<table class="table">
				<thead>
					<tr>
						<th>Item</th>
						<th>Qty</th>
						<th>Total</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $items as $item_id => $item ) : ?>
					<tr>
						<td><?php echo esc_html( $item->get_name() ); ?></td>
						<td><?php echo esc_html( $item->get_quantity() ); ?></td>
						<td><?php echo wc_price( $item->get_total() ); ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr>
						<th colspan="2" style="text-align: right;">Total</th>
						<th><?php echo wc_price( $order->get_total() ); ?></th>
					</tr>
				</tfoot>
			</table>
		</body>
		</html>
		<?php
	}
}
