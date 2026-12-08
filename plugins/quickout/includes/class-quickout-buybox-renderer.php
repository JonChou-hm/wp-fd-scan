<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared markup for the "Product Buy Box" — a grid of compact cards
 * (checkbox + thumbnail + title + qty stepper + price) used by both the
 * Gutenberg block and the Elementor widget, same pattern as
 * Quickout_Checkout_Renderer. "Pre-select" products (see
 * Quickout_Funnel_Products::get_default_products()) render checked and are
 * already in the cart; other attached products render unchecked so the
 * shopper can opt them in — multiple can be selected at once.
 */
class Quickout_BuyBox_Renderer {

	public static function render( $post_id = null, $heading = null ) {
		$post_id   = $post_id ? $post_id : get_the_ID();
		$funnel_id = get_post_meta( $post_id, '_quickout_funnel_id', true );

		if ( ! $funnel_id ) {
			return current_user_can( 'edit_posts' )
				? '<p style="color:#b32d2e;">' . esc_html__( 'Quickout: this page isn\'t part of a funnel yet.', 'quickout' ) . '</p>'
				: '';
		}

		$products = Quickout_Funnel_Products::get_enabled_products( $funnel_id );

		if ( ! $products ) {
			return current_user_can( 'edit_posts' )
				? '<p style="color:#b32d2e;">' . esc_html__( 'Quickout: no products attached to this funnel yet — add some on the Funnel edit screen.', 'quickout' ) . '</p>'
				: '';
		}

		wp_enqueue_style( 'quickout-checkout' );

		wp_register_script( 'quickout-buybox', QUICKOUT_URL . 'assets/js/buybox.js', array( 'jquery' ), QUICKOUT_VERSION, true );
		wp_enqueue_script( 'quickout-buybox' );
		wp_localize_script(
			'quickout-buybox',
			'quickoutBuybox',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'qtyNonce'     => wp_create_nonce( 'quickout_update_qty' ),
				'toggleNonce'  => wp_create_nonce( 'quickout_toggle_product' ),
				'funnelId'     => $funnel_id,
			)
		);

		$heading = null !== $heading && '' !== $heading ? $heading : __( 'Your Products', 'quickout' );

		ob_start();
		?>
		<h2 class="quickout-buybox__heading"><?php echo esc_html( $heading ); ?></h2>
		<div class="quickout-buybox">
			<?php foreach ( $products as $product_id => $config ) : ?>
				<?php
				$product = wc_get_product( $product_id );
				if ( ! $product ) {
					continue;
				}
				$checked = ! empty( $config['highlight'] );
				?>
				<div class="quickout-buybox__card">
					<label class="quickout-buybox__select">
						<input
							type="checkbox"
							class="quickout-buybox__check"
							data-product-id="<?php echo esc_attr( $product_id ); ?>"
							<?php checked( $checked ); ?>
						/>
						<span class="quickout-buybox__image"><?php echo wp_kses_post( $product->get_image( 'thumbnail' ) ); ?></span>
						<span class="quickout-buybox__title"><?php echo esc_html( $product->get_name() ); ?></span>
					</label>

					<span class="quickout-buybox__qty" data-product-id="<?php echo esc_attr( $product_id ); ?>">
						<button type="button" class="quickout-buybox__qty-minus" aria-label="<?php esc_attr_e( 'Decrease quantity', 'quickout' ); ?>">−</button>
						<input type="number" min="1" step="1" class="quickout-buybox__qty-input" value="<?php echo esc_attr( $config['qty'] ); ?>" />
						<button type="button" class="quickout-buybox__qty-plus" aria-label="<?php esc_attr_e( 'Increase quantity', 'quickout' ); ?>">+</button>
					</span>

					<span class="quickout-buybox__price"><?php echo wp_kses_post( $product->get_price_html() ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
