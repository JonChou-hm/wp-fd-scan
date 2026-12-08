<?php
namespace B2BKit\Quotes;

use B2BKit\Rules\Context;
use B2BKit\Rules\Rule_Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Quote_Cart {

	public function init() {
		// Replace Add to Cart with Add to Quote based on rules
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'maybe_replace_add_to_cart' ), 99, 2 );
		add_action( 'woocommerce_single_product_summary', array( $this, 'maybe_add_quote_button' ), 31 );
		
		// Quote Cart Shortcode
		add_shortcode( 'b2bkit_quote_cart', array( $this, 'render_quote_cart' ) );

		// AJAX endpoint for adding to quote cart
		add_action( 'wp_ajax_b2bkit_add_to_quote', array( $this, 'ajax_add_to_quote' ) );
		
		// AJAX endpoint for submitting quote
		add_action( 'wp_ajax_b2bkit_submit_quote', array( $this, 'ajax_submit_quote' ) );
	}

	public function maybe_replace_add_to_cart( $html, $product ) {
		if ( $this->requires_quote( $product ) ) {
			return sprintf(
				'<a href="#" data-product_id="%d" class="button b2bkit-add-to-quote">%s</a>',
				esc_attr( $product->get_id() ),
				esc_html__( 'Add to Quote', 'b2bkit-advanced-wholesale-suite-by-dominopress' )
			);
		}
		return $html;
	}

	public function maybe_add_quote_button() {
		global $product;
		if ( $this->requires_quote( $product ) ) {
			echo sprintf(
				'<button type="button" data-product_id="%d" class="button b2bkit-add-to-quote single_add_to_cart_button">%s</button>',
				esc_attr( $product->get_id() ),
				esc_html__( 'Add to Quote', 'b2bkit-advanced-wholesale-suite-by-dominopress' )
			);
		}
	}

	private function requires_quote( $product ) {
		$context = Context::from_globals();
		$context->set_product( $product->get_id() );
		$engine = new Rule_Engine();
		
		$actions = $engine->evaluate( 'visibility', $context );
		foreach ( $actions as $action ) {
			if ( 'require_quote' === $action['type'] ) {
				return true;
			}
		}
		return false; // Default
	}

	public function render_quote_cart() {
		ob_start();
		// Real implementation would pull from session/transient
		?>
		<div class="b2bkit-quote-cart-wrapper">
			<h2><?php esc_html_e( 'Request for Quote', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></h2>
			<div id="b2bkit-quote-items">
				<p><?php esc_html_e( 'Your quote cart is empty.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></p>
			</div>
			<div id="b2bkit-quote-form" style="display:none;">
				<textarea id="b2bkit-quote-message" placeholder="<?php esc_attr_e( 'Add a message for the sales team...', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?>"></textarea>
				<button type="button" id="b2bkit-submit-quote" class="button"><?php esc_html_e( 'Submit Request', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></button>
			</div>
		</div>
		<script>
			// Basic JS implementation to handle quote buttons
			document.addEventListener('click', function(e) {
				if (e.target.classList.contains('b2bkit-add-to-quote')) {
					e.preventDefault();
					const productId = e.target.dataset.product_id;
					
					fetch('<?php echo admin_url('admin-ajax.php'); ?>?action=b2bkit_add_to_quote', {
						method: 'POST',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: 'product_id=' + productId
					})
					.then(res => res.json())
					.then(data => {
						alert('Added to quote cart!');
					});
				}
			});
		</script>
		<?php
		return ob_get_clean();
	}

	public function ajax_add_to_quote() {
		// Session handling logic here
		wp_send_json_success();
	}

	public function ajax_submit_quote() {
		// DB insertion logic here (insert into wp_b2bkit_quotes)
		wp_send_json_success();
	}
}
