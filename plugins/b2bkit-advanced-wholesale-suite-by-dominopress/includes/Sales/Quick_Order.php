<?php
namespace B2BKit\Sales;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Quick_Order {

	public function init() {
		// Shortcode registered in includes/Frontend/Shortcodes.php
		add_action( 'wp_ajax_b2bkit_quick_order_search', array( $this, 'ajax_search' ) );
		add_action( 'wp_ajax_nopriv_b2bkit_quick_order_search', array( $this, 'ajax_search' ) );
		add_action( 'wp_ajax_b2bkit_quick_order_add_to_cart', array( $this, 'ajax_add_to_cart' ) );
	}

	public function render_shortcode() {
		ob_start();
		?>
		<div class="b2bkit-quick-order">
			<input type="text" id="b2bkit-quick-search" placeholder="<?php esc_attr_e( 'Search by SKU or Product Name...', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?>">
			<table class="b2bkit-quick-order-table" id="b2bkit-qo-results" style="width:100%; display:none;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></th>
						<th><?php esc_html_e( 'SKU', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></th>
						<th><?php esc_html_e( 'Price', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></th>
						<th><?php esc_html_e( 'Quantity', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
			<button id="b2bkit-qo-add-all" class="button" style="display:none;"><?php esc_html_e( 'Add All to Cart', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></button>
		</div>
		<script>
			// Basic JS implementation (To be refined into proper enqueued script)
			document.addEventListener('DOMContentLoaded', function() {
				const searchInput = document.getElementById('b2bkit-quick-search');
				let typingTimer;
				
				searchInput.addEventListener('keyup', function() {
					clearTimeout(typingTimer);
					if (searchInput.value.length >= 3) {
						typingTimer = setTimeout(searchProducts, 500);
					}
				});

				function searchProducts() {
					fetch('<?php echo admin_url('admin-ajax.php'); ?>?action=b2bkit_quick_order_search&q=' + searchInput.value)
						.then(res => res.json())
						.then(data => {
							const tbody = document.querySelector('#b2bkit-qo-results tbody');
							tbody.innerHTML = '';
							data.forEach(p => {
								tbody.innerHTML += `
									<tr data-id="${p.id}">
										<td>${p.name}</td>
										<td>${p.sku}</td>
										<td>${p.price}</td>
										<td><input type="number" min="1" value="1" class="qo-qty"></td>
										<td><button class="button qo-add" data-id="${p.id}">Add</button></td>
									</tr>
								`;
							});
							document.getElementById('b2bkit-qo-results').style.display = 'table';
							document.getElementById('b2bkit-qo-add-all').style.display = 'block';
						});
				}
			});
		</script>
		<?php
		return ob_get_clean();
	}

	public function ajax_search() {
		$query = isset( $_GET['q'] ) ? sanitize_text_field( $_GET['q'] ) : '';
		
		if ( strlen( $query ) < 3 ) {
			wp_send_json( array() );
		}

		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			's'              => $query,
		);
		// Future: Enhance search to properly search SKUs via meta query or lookup tables

		$products = get_posts( $args );
		$results = array();

		foreach ( $products as $post ) {
			$product = wc_get_product( $post->ID );
			if ( $product && $product->is_purchasable() ) {
				$results[] = array(
					'id'    => $product->get_id(),
					'name'  => $product->get_name(),
					'sku'   => $product->get_sku(),
					'price' => wc_price( $product->get_price() ),
				);
			}
		}

		wp_send_json( $results );
	}

	public function ajax_add_to_cart() {
		// Future implementation for bulk add to cart
	}
}
