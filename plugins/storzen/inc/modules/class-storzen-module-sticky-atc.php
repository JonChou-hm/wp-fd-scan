<?php
/**
 * Storzen Module — Sticky Add to Cart
 *
 * Renders a floating product bar (thumbnail + title + price + ATC + Buy Now)
 * that appears as the customer scrolls past the configured offset on single
 * product pages. Massive conversion lift on long product pages.
 *
 * Works with:
 *   • Simple products (full AJAX add-to-cart + Buy Now)
 *   • Variable products (button scrolls back to the variation form)
 *   • Out-of-stock / unpurchasable products are skipped entirely
 *
 * Compatibility:
 *   • Classic + Block themes
 *   • HPOS (no order touches — only wc_get_product)
 *   • Mobile + desktop with independent device toggles
 *
 * @package storzen
 * @since   1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Storzen_Module_Sticky_Atc' ) ) {

	class Storzen_Module_Sticky_Atc {

		/** AJAX action — Buy Now (add to cart + return checkout URL) */
		const AJAX_BUY_NOW = 'storzen_buy_now';

		/** @var array Resolved settings cache (per request) */
		private $settings = null;

		public function __construct() {
			if ( ! function_exists( 'WC' ) ) {
				return;
			}

			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
			add_action( 'wp_footer',          array( $this, 'render_bar' ), 20 );

			// Buy Now endpoint — adds to cart + responds with checkout redirect URL.
			add_action( 'wp_ajax_'        . self::AJAX_BUY_NOW, array( $this, 'ajax_buy_now' ) );
			add_action( 'wp_ajax_nopriv_' . self::AJAX_BUY_NOW, array( $this, 'ajax_buy_now' ) );
		}

		// ─────────────────────────────────────────────────────────────────
		// Settings helper
		// ─────────────────────────────────────────────────────────────────

		/**
		 * Resolve module settings once per request with safe defaults.
		 *
		 * @return array
		 */
		private function get_settings() {
			if ( null !== $this->settings ) {
				return $this->settings;
			}

			$positions  = array( 'bottom', 'top' );
			$animations = array( 'slide', 'fade' );

			$position = (string) storzen_module_setting( 'sticky_atc', 'position' );
			if ( ! in_array( $position, $positions, true ) ) {
				$position = 'bottom';
			}

			$animation = (string) storzen_module_setting( 'sticky_atc', 'animation' );
			if ( ! in_array( $animation, $animations, true ) ) {
				$animation = 'slide';
			}

			$button_text = (string) storzen_module_setting( 'sticky_atc', 'button_text' );
			if ( '' === $button_text ) {
				$button_text = __( 'Add to Cart', 'storzen' );
			}

			$buy_now_text = (string) storzen_module_setting( 'sticky_atc', 'buy_now_text' );
			if ( '' === $buy_now_text ) {
				$buy_now_text = __( 'Buy Now', 'storzen' );
			}

			$this->settings = array(
				'position'        => $position,
				'animation'       => $animation,
				'trigger_offset'  => max( 100, min( 3000, (int) storzen_module_setting( 'sticky_atc', 'trigger_offset' ) ) ),
				'button_text'     => $button_text,
				'buy_now_text'    => $buy_now_text,
				'show_buy_now'    => (bool) storzen_module_setting( 'sticky_atc', 'show_buy_now' ),
				'show_thumbnail'  => (bool) storzen_module_setting( 'sticky_atc', 'show_thumbnail' ),
				'show_title'      => (bool) storzen_module_setting( 'sticky_atc', 'show_title' ),
				'show_price'      => (bool) storzen_module_setting( 'sticky_atc', 'show_price' ),
				'show_quantity'   => (bool) storzen_module_setting( 'sticky_atc', 'show_quantity' ),
				'show_on_mobile'  => (bool) storzen_module_setting( 'sticky_atc', 'show_on_mobile' ),
				'show_on_desktop' => (bool) storzen_module_setting( 'sticky_atc', 'show_on_desktop' ),
				'shadow'          => (bool) storzen_module_setting( 'sticky_atc', 'shadow' ),
				'border_top'      => (bool) storzen_module_setting( 'sticky_atc', 'border_top' ),

			);

			return $this->settings;
		}

		// ─────────────────────────────────────────────────────────────────
		// Asset enqueue (single product pages only)
		// ─────────────────────────────────────────────────────────────────

		public function enqueue_assets() {
			if ( is_admin() ) {
				return;
			}
			if ( ! function_exists( 'is_product' ) || ! is_product() ) {
				return;
			}
			if ( class_exists( 'Elementor\Storzen_Archive_Grid' ) && false === \Elementor\Storzen_Archive_Grid::is_page_module_enabled( 'sticky_atc' ) ) {
				return;
			}

			$settings = $this->get_settings();

			wp_enqueue_style(
				'storzen-sticky-atc',
				STORZEN_ROOT_URL . 'assets/css/modules/sticky-atc.css',
				array(),
				STORZEN_VERSION
			);

			wp_enqueue_script(
				'storzen-sticky-atc',
				STORZEN_ROOT_URL . 'assets/js/modules/sticky-atc.js',
				array( 'jquery' ),
				STORZEN_VERSION,
				true
			);

			wp_localize_script(
				'storzen-sticky-atc',
				'szStickyAtc',
				array(
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'checkoutUrl'  => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
					'cartUrl'      => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
					'i18n'         => array(
						'adding'      => __( 'Adding…', 'storzen' ),
						'added'       => __( 'Added!', 'storzen' ),
						'error'       => __( 'Could not add to cart. Please try again.', 'storzen' ),
						'goingTo'     => __( 'Going to checkout…', 'storzen' ),
					),
				)
			);
		}

		// ─────────────────────────────────────────────────────────────────
		// Sticky bar render
		// ─────────────────────────────────────────────────────────────────

		/**
		 * Render the sticky ATC bar in the page footer.
		 */
		public function render_bar() {
			if ( is_admin() ) {
				return;
			}
			if ( ! function_exists( 'is_product' ) || ! is_product() ) {
				return;
			}
			if ( class_exists( 'Elementor\Storzen_Archive_Grid' ) && false === \Elementor\Storzen_Archive_Grid::is_page_module_enabled( 'sticky_atc' ) ) {
				return;
			}

			global $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WC global.
			if ( ! $product instanceof WC_Product ) {
				$product = wc_get_product( get_the_ID() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WC global.
			}
			if ( ! $product instanceof WC_Product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return;
			}

			$settings = $this->get_settings();

			// If both device toggles are off there's nothing to show.
			if ( ! $settings['show_on_mobile'] && ! $settings['show_on_desktop'] ) {
				return;
			}

			$classes = array(
				'sz-sac',
				'sz-sac--' . sanitize_html_class( $settings['position'] ),
				'sz-sac--anim-' . sanitize_html_class( $settings['animation'] ),
			);
			if ( ! $settings['show_on_mobile'] )  { $classes[] = 'sz-sac--hide-mobile'; }
			if ( ! $settings['show_on_desktop'] ) { $classes[] = 'sz-sac--hide-desktop'; }
			if ( $settings['shadow'] )            { $classes[] = 'sz-sac--shadow'; }
			if ( $settings['border_top'] )        { $classes[] = 'sz-sac--border'; }

			$is_variable = $product->is_type( 'variable' );
			$nonce       = wp_create_nonce( 'storzen_sac_' . $product->get_id() );
			$max_qty     = $product->get_max_purchase_quantity();
			?>
			<div
				class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
				data-product-id="<?php echo esc_attr( (string) $product->get_id() ); ?>"
				data-product-type="<?php echo esc_attr( $product->get_type() ); ?>"
				data-trigger-offset="<?php echo esc_attr( (string) $settings['trigger_offset'] ); ?>"
				data-nonce="<?php echo esc_attr( $nonce ); ?>"
				role="region"
				aria-label="<?php esc_attr_e( 'Sticky add to cart bar', 'storzen' ); ?>"
				aria-hidden="true"
			>
				<div class="sz-sac__inner">

					<?php if ( $settings['show_thumbnail'] && $product->get_image_id() ) : ?>
						<div class="sz-sac__thumb">
							<?php
							echo wp_get_attachment_image(
								$product->get_image_id(),
								'thumbnail',
								false,
								array( 'alt' => esc_attr( $product->get_name() ) )
							);
							?>
						</div>
					<?php endif; ?>

					<div class="sz-sac__info">
						<?php if ( $settings['show_title'] ) : ?>
							<div class="sz-sac__title">
								<?php echo esc_html( wp_trim_words( $product->get_name(), 8 ) ); ?>
							</div>
						<?php endif; ?>

						<?php if ( $settings['show_price'] ) : ?>
							<div class="sz-sac__price">
								<?php echo wp_kses_post( $product->get_price_html() ); ?>
							</div>
						<?php endif; ?>
					</div>

					<div class="sz-sac__actions">

						<?php if ( $settings['show_quantity'] && ! $is_variable ) : ?>
							<div class="sz-sac__qty">
								<button type="button" class="sz-sac__qty-btn" data-action="dec" aria-label="<?php esc_attr_e( 'Decrease quantity', 'storzen' ); ?>">&minus;</button>
								<input
									type="number"
									class="sz-sac__qty-input"
									value="1"
									min="1"
									<?php echo $max_qty > 0 ? 'max="' . esc_attr( (string) $max_qty ) . '"' : ''; ?>
									aria-label="<?php esc_attr_e( 'Quantity', 'storzen' ); ?>"
								>
								<button type="button" class="sz-sac__qty-btn" data-action="inc" aria-label="<?php esc_attr_e( 'Increase quantity', 'storzen' ); ?>">+</button>
							</div>
						<?php endif; ?>

						<?php if ( $is_variable ) : ?>
							<a
								href="#"
								class="sz-sac__btn sz-sac__btn--scroll"
								data-target=".variations_form"
							>
								<span class="sz-sac__btn-label"><?php esc_html_e( 'Select Options', 'storzen' ); ?></span>
							</a>
						<?php else : ?>
							<button
								type="button"
								class="sz-sac__btn sz-sac__btn--atc"
								data-action="add-to-cart"
							>
								<span class="sz-sac__btn-label"><?php echo esc_html( $settings['button_text'] ); ?></span>
							</button>

							<?php if ( $settings['show_buy_now'] ) : ?>
								<button
									type="button"
									class="sz-sac__btn sz-sac__btn--buy"
									data-action="buy-now"
								>
									<span class="sz-sac__btn-label"><?php echo esc_html( $settings['buy_now_text'] ); ?></span>
								</button>
							<?php endif; ?>
						<?php endif; ?>

					</div>
				</div>
			</div>
			<?php
		}

		// ─────────────────────────────────────────────────────────────────
		// AJAX — Buy Now
		// ─────────────────────────────────────────────────────────────────

		/**
		 * AJAX: add product to cart and respond with checkout URL.
		 *
		 * POST: product_id, quantity, nonce
		 */
		public function ajax_buy_now() {
			$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

			if ( ! $product_id || ! wp_verify_nonce( $nonce, 'storzen_sac_' . $product_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid request.', 'storzen' ) ), 400 );
			}

			$product = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				wp_send_json_error( array( 'message' => __( 'Product unavailable.', 'storzen' ) ), 400 );
			}

			// Variable products go through the variation form — Buy Now is for simple here.
			if ( $product->is_type( 'variable' ) ) {
				wp_send_json_error( array( 'message' => __( 'Please choose product options first.', 'storzen' ) ), 400 );
			}

			$quantity = isset( $_POST['quantity'] ) ? max( 1, absint( wp_unslash( $_POST['quantity'] ) ) ) : 1;

			if ( ! WC()->cart ) {
				wp_send_json_error( array( 'message' => __( 'Cart is unavailable.', 'storzen' ) ), 500);
			}

			$added = WC()->cart->add_to_cart( $product_id, $quantity );

			if ( ! $added ) {
				$notices = wc_get_notices( 'error' );
				$message = '';
				if ( ! empty( $notices ) && isset( $notices[0]['notice'] ) ) {
					$message = wp_strip_all_tags( $notices[0]['notice'] );
				}
				if ( '' === $message ) {
					$message = __( 'Could not add to cart.', 'storzen' );
				}
				wc_clear_notices();
				wp_send_json_error( array( 'message' => $message ), 400 );
			}

			$redirect = function_exists( 'wc_get_checkout_url' )
				? wc_get_checkout_url()
				: home_url( '/checkout/' );

			wp_send_json_success(
				array(
					'redirect'  => esc_url_raw( $redirect ),
					'cart_hash' => WC()->cart->get_cart_hash(),
				)
			);
		}

	} // end class

} // end class_exists
