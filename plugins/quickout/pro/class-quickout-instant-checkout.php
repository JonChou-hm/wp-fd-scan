<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Distraction-free checkout: strips the active theme's header/footer/sidebar
 * from a page by swapping in a minimal "canvas" template that still calls
 * wp_head()/wp_footer() (so tracking pixels, theme styles, and WooCommerce
 * scripts keep working — only the theme's own header.php/footer.php markup
 * is skipped).
 */
class Quickout_Instant_Checkout {

	const META_KEY = '_quickout_instant_checkout';

	public static function init() {
		add_action( 'add_meta_boxes_' . Quickout_Step_CPT::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . Quickout_Step_CPT::POST_TYPE, array( __CLASS__, 'save' ) );
		add_filter( 'template_include', array( __CLASS__, 'maybe_use_canvas_template' ) );
	}

	public static function add_meta_box() {
		add_meta_box(
			'quickout_instant_checkout',
			__( 'Quickout Instant Checkout (free for now)', 'quickout' ),
			array( __CLASS__, 'render' ),
			Quickout_Step_CPT::POST_TYPE,
			'side',
			'default'
		);
	}

	public static function render( $post ) {
		wp_nonce_field( 'quickout_instant_checkout', 'quickout_instant_checkout_nonce' );
		$enabled = get_post_meta( $post->ID, self::META_KEY, true );
		?>
		<label>
			<input type="checkbox" name="quickout_instant_checkout" value="1" <?php checked( $enabled, '1' ); ?> />
			<?php esc_html_e( 'Hide theme header/footer on this step', 'quickout' ); ?>
		</label>
		<?php
	}

	public static function save( $post_id ) {
		if ( ! isset( $_POST['quickout_instant_checkout_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_instant_checkout_nonce'] ) ), 'quickout_instant_checkout' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, self::META_KEY, ! empty( $_POST['quickout_instant_checkout'] ) ? '1' : '' );
	}

	public static function maybe_use_canvas_template( $template ) {
		if ( ! is_singular( Quickout_Step_CPT::POST_TYPE ) ) {
			return $template;
		}

		$post_id = get_queried_object_id();
		if ( '1' !== get_post_meta( $post_id, self::META_KEY, true ) ) {
			return $template;
		}

		$canvas = QUICKOUT_PATH . 'templates/checkout/instant-canvas.php';
		return file_exists( $canvas ) ? $canvas : $template;
	}
}
