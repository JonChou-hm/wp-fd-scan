<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Companions {

	const META = '_hupiko_companion_ids';

	const TITLE_META = '_hupiko_companion_title';

	const DESC_META = '_hupiko_companion_desc';

	const LABEL_META = '_hupiko_companion_label';

	const META_COMPANION = 'hupiko_companion';

	private static $adding = false;

	public static function init() {

		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_item_meta_keys' ) );

		add_filter( 'woocommerce_order_item_display_meta_key', array( __CLASS__, 'display_meta_key' ), 10, 2 );

		if ( is_admin() && ! wp_doing_ajax() ) {

			if ( hupiko_on( 'hupiko_companions_enabled' ) ) {
				add_action( 'woocommerce_product_options_related', array( __CLASS__, 'render_product_fields' ) );
				add_action( 'save_post_product', array( __CLASS__, 'save_product_fields' ) );
			}
			return;
		}

		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_labels' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_item_meta' ), 10, 3 );

		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'group_cart_order' ), 110 );

		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'on_main_removed' ), 10, 2 );
		add_action( 'woocommerce_cart_item_restored', array( __CLASS__, 'on_main_restored' ), 10, 2 );

		if ( ! hupiko_on( 'hupiko_companions_enabled' ) ) {
			return;
		}

		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_form_offer' ) );

		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'add_from_form' ), 15, 6 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 99999 );
	}

	public static function enqueue_assets() {
		wp_enqueue_style( 'hupiko-companions', HUPIKO_URL . 'assets/companions.css', array(), HUPIKO_VERSION );
	}

	public static function companions_for( $product_id ) {
		$ids = get_post_meta( $product_id, self::META, true );
		if ( ! is_array( $ids ) || ! $ids ) {
			return array();
		}
		$out = array();
		foreach ( $ids as $cid ) {
			$cid = absint( $cid );
			if ( ! $cid || $cid === (int) $product_id || isset( $out[ $cid ] ) ) {
				continue;
			}
			$p = wc_get_product( $cid );
			if ( ! $p || 'publish' !== $p->get_status() || ! $p->is_type( 'simple' ) || ! $p->is_purchasable() || ! $p->is_in_stock() ) {
				continue;
			}
			$out[ $cid ] = $p;
		}
		return $out;
	}

	public static function section_title( $product_id ) {
		$title = trim( (string) get_post_meta( $product_id, self::TITLE_META, true ) );
		if ( '' === $title ) {
			$title = trim( (string) get_option( 'hupiko_companions_title', '' ) );
		}
		return '' !== $title ? $title : __( 'Buy together', 'hupiko' );
	}

	public static function render_form_offer() {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		self::render( $product );
	}

	public static function render( $product ) {
		$items = self::companions_for( $product->get_id() );
		if ( ! $items ) {
			return;
		}
		$desc    = trim( (string) get_post_meta( $product->get_id(), self::DESC_META, true ) );
		$label   = trim( (string) get_post_meta( $product->get_id(), self::LABEL_META, true ) );
		$compact = '' !== $desc;
		self::print_assets();
		?>
		<div class="hupiko-companions<?php echo $compact ? ' is-compact' : ''; ?>">
			<span class="hc-title"><?php echo esc_html( self::section_title( $product->get_id() ) ); ?></span>
			<?php if ( $compact ) : ?>
			<div class="hc-box">
				<p class="hc-desc"><?php echo esc_html( $desc ); ?></p>
			<?php endif; ?>
			<?php foreach ( $items as $cid => $p ) : ?>
				<label class="hc-item">
					<input type="checkbox" class="hc-check" name="hupiko_companions[]" value="<?php echo (int) $cid; ?>" data-name="<?php echo esc_attr( $p->get_name() ); ?>">
					<?php if ( $compact ) : ?>
						<span class="hc-name"><?php echo esc_html( 1 === count( $items ) && '' !== $label ? $label : $p->get_name() ); ?>
							<span class="hc-plus">+ <?php echo wp_kses_post( wc_price( wc_get_price_to_display( $p ) ) ); ?></span></span>
					<?php else : ?>
						<span class="hc-thumb"><?php echo wp_kses( Hupiko_Bundles::thumb_html( $p ), Hupiko_Bundles::allowed_html() ); ?></span>
						<span class="hc-name"><?php echo esc_html( $p->get_name() ); ?></span>
						<span class="hc-price"><?php echo wp_kses_post( wc_price( wc_get_price_to_display( $p ) ) ); ?></span>
					<?php endif; ?>
					<span class="hc-qty">
						<input type="number" name="hupiko_companion_qty[<?php echo (int) $cid; ?>]" value="1" min="1" max="99" step="1" inputmode="numeric" aria-label="<?php echo esc_attr__( 'Quantity', 'hupiko' ); ?>">
					</span>
				</label>
			<?php endforeach; ?>
			<?php if ( $compact ) : ?>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function print_assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		wp_enqueue_style( 'hupiko-companions', HUPIKO_URL . 'assets/companions.css', array(), HUPIKO_VERSION );
		$inline_js = <<<'HUPIKOJS'
		(function () {
			if (window.hupikoCompanionsBound) { return; }
			window.hupikoCompanionsBound = true;
			function setQty(input, value) {
				var v = parseInt(value, 10);
				if (isNaN(v) || v < 1) { v = 1; }
				input.value = Math.min(v, parseInt(input.max, 10) || 99);
			}
			function onChange(e) {
				var t = e.target;
				if (t.classList && t.classList.contains('hc-check')) {
					var qtyWrap = t.closest('.hc-item').querySelector('.hc-qty');
					if (qtyWrap) {
						qtyWrap.classList.toggle('is-open', t.checked);
						if (t.checked && !qtyWrap.hasAttribute('data-hc-dirty')) {
							var form = t.closest('form.cart');
							var main = form ? form.querySelector('input.qty') : null;
							if (main) { setQty(qtyWrap.querySelector('input'), main.value); }
						}
					}
					return;
				}
				if (t.closest && t.closest('.hupiko-companions .hc-qty')) {
					t.closest('.hc-qty').setAttribute('data-hc-dirty', '1');
					setQty(t, t.value);
					return;
				}
				if (t.classList && t.classList.contains('qty')) {
					var f = t.closest('form.cart');
					if (!f) { return; }
					f.querySelectorAll('.hupiko-companions .hc-qty:not([data-hc-dirty])').forEach(function (w) {
						setQty(w.querySelector('input'), t.value);
					});
				}
			}
			document.addEventListener('change', onChange);
			function bindJq() {
				if (window.jQuery) { window.jQuery(document).on('change', onChange); }
			}
			if ('loading' === document.readyState) { document.addEventListener('DOMContentLoaded', bindJq); } else { bindJq(); }
		})();
HUPIKOJS;
		$js = $inline_js;

		$late = wp_doing_ajax() || ! empty( $_GET['wc-ajax'] ) || ! did_action( 'template_redirect' ) || did_action( 'wp_print_footer_scripts' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız bağlam tespiti.
		if ( $late ) {
			wp_print_inline_script_tag( $js );
			return;
		}
		wp_register_script( 'hupiko-companions', false, array(), HUPIKO_VERSION, true );
		wp_enqueue_script( 'hupiko-companions' );
		wp_add_inline_script( 'hupiko-companions', $js );
	}

	public static function add_from_form( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( self::$adding ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WC sepete ekle formu nonce taşımaz; seçim ürün metasına karşı doğrulanır.
		if ( empty( $_REQUEST['add-to-cart'] ) || absint( $_REQUEST['add-to-cart'] ) !== absint( $product_id ) ) {
			return;
		}
		if ( isset( $cart_item_data['hupiko_bundle'] ) || isset( $cart_item_data['hupiko_bundle_unlock'] ) || isset( $cart_item_data['hupiko_set_companion'] ) || isset( $cart_item_data['hupiko_companion'] ) ) {
			return;
		}
		self::add_selected( absint( $product_id ), self::posted_selection(), (string) $cart_item_key, absint( $variation_id ) );
	}

	public static function posted_selection() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce add-to-cart is a public action without a nonce by design; ids are validated against product meta in add_selected.
		$checked = isset( $_POST['hupiko_companions'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['hupiko_companions'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce add-to-cart is a public action without a nonce by design.
		$qtys = isset( $_POST['hupiko_companion_qty'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['hupiko_companion_qty'] ) ) : array();

		$selection = array();
		foreach ( $checked as $cid ) {
			if ( $cid ) {
				$selection[ $cid ] = isset( $qtys[ $cid ] ) ? absint( $qtys[ $cid ] ) : 1;
			}
		}
		return $selection;
	}

	public static function add_selected( $main_id, $selection, $main_key = '', $main_variation = 0 ) {
		if ( ! $selection || ! hupiko_on( 'hupiko_companions_enabled' ) || ! WC()->cart ) {
			return;
		}
		$allowed = self::companions_for( $main_id );
		foreach ( $selection as $cid => $qty ) {
			$cid = absint( $cid );
			if ( ! isset( $allowed[ $cid ] ) ) {
				continue;
			}

			if ( class_exists( 'Hupiko_Gift_Unlocks' ) && Hupiko_Gift_Unlocks::is_gift_only( $cid ) ) {
				continue;
			}
			self::add_line( $cid, max( 1, min( absint( $qty ), 99 ) ), $main_id, $main_variation, $main_key );
		}
	}

	private static function add_line( $cid, $qty, $main_id, $main_variation, $main_key ) {
		self::$adding = true;
		try {
			WC()->cart->add_to_cart( $cid, $qty, 0, array(), array(
				'hupiko_companion' => array(
					'main'           => (int) $main_id,
					'main_variation' => (int) $main_variation,
					'main_key'       => (string) $main_key,
				),
			) );
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- isteğe bağlı satır; hata ana akışı durdurmaz.

		}
		self::$adding = false;
	}

	public static function plan_for_bundle( $offer_id, $selection, $counts, $targets = array() ) {
		$plan = array();
		if ( ! $selection || ! $counts || ! hupiko_on( 'hupiko_companions_enabled' ) ) {
			return $plan;
		}
		$offer_id = (int) $offer_id;
		$counts   = array_filter( array_map( 'absint', $counts ) );
		$units    = (int) array_sum( $counts );
		if ( ! isset( $counts[ $offer_id ] ) ) {
			return $plan;
		}
		$allowed = self::companions_for( $offer_id );
		foreach ( $selection as $cid => $qty ) {
			$cid = absint( $cid );
			if ( ! isset( $allowed[ $cid ] ) || ( class_exists( 'Hupiko_Gift_Unlocks' ) && Hupiko_Gift_Unlocks::is_gift_only( $cid ) ) ) {
				continue;
			}
			$qty = max( 1, min( absint( $qty ), 99 ) );
			if ( 1 === count( $counts ) ) {
				$plan[ $cid ] = array( $offer_id => $qty );
				continue;
			}
			if ( $qty >= $units ) {
				$lines               = $counts;
				$lines[ $offer_id ] += $qty - $units;
				$plan[ $cid ]        = $lines;
				continue;
			}
			$picked = array();
			foreach ( (array) ( $targets[ $cid ] ?? array() ) as $pid ) {
				$pid            = absint( $pid );
				$picked[ $pid ] = ( $picked[ $pid ] ?? 0 ) + 1;
			}
			$valid = array_sum( $picked ) === $qty;
			foreach ( $picked as $pid => $n ) {
				if ( ! isset( $counts[ $pid ] ) || $n > $counts[ $pid ] ) {
					$valid = false;
				}
			}
			if ( ! $valid ) {
				return new WP_Error(
					'hupiko_companion_targets',
					/* translators: %1$d: seçilmesi gereken ürün adedi, %2$s: tamamlayıcı ürünün adı */
					sprintf( __( 'Select %1$d products for %2$s.', 'hupiko' ), $qty, $allowed[ $cid ]->get_name() )
				);
			}
			$plan[ $cid ] = $picked;
		}
		return $plan;
	}

	public static function add_bundle_plan( $plan, $keys ) {
		if ( ! $plan || ! WC()->cart ) {
			return;
		}
		foreach ( $plan as $cid => $lines ) {
			foreach ( $lines as $pid => $qty ) {
				if ( $qty > 0 && ! empty( $keys[ $pid ] ) ) {
					self::add_line( (int) $cid, (int) $qty, (int) $pid, 0, (string) $keys[ $pid ] );
				}
			}
		}
	}

	public static function group_cart_order( $cart ) {
		$contents = $cart->cart_contents;
		if ( count( $contents ) < 2 ) {
			return;
		}
		$by_main = array();
		foreach ( $contents as $key => $item ) {
			$mk = (string) ( $item['hupiko_companion']['main_key'] ?? '' );
			if ( '' !== $mk && isset( $contents[ $mk ] ) ) {
				$by_main[ $mk ][] = $key;
			}
		}
		if ( ! $by_main ) {
			return;
		}
		$ordered = array();
		$emitted = array();
		foreach ( $contents as $key => $item ) {
			if ( isset( $emitted[ $key ] ) ) {
				continue;
			}

			if ( isset( $contents[ (string) ( $item['hupiko_companion']['main_key'] ?? '' ) ] ) ) {
				continue;
			}
			$ordered[ $key ] = $item;
			$emitted[ $key ] = true;
			foreach ( $by_main[ $key ] ?? array() as $ck ) {
				if ( ! isset( $emitted[ $ck ] ) ) {
					$ordered[ $ck ] = $contents[ $ck ];
					$emitted[ $ck ] = true;
				}
			}
		}
		foreach ( $contents as $key => $item ) {
			if ( ! isset( $emitted[ $key ] ) ) {
				$ordered[ $key ] = $item;
			}
		}
		$cart->cart_contents = $ordered;
	}

	private static $cascading = false;

	public static function on_main_removed( $cart_item_key, $cart ) {
		if ( self::$cascading ) {
			return;
		}
		$removed = $cart->removed_cart_contents[ $cart_item_key ] ?? null;
		if ( ! $removed || isset( $removed['hupiko_companion'] ) ) {
			return;
		}
		self::$cascading = true;
		foreach ( array_keys( $cart->cart_contents ) as $key ) {
			if ( ( $cart->cart_contents[ $key ]['hupiko_companion']['main_key'] ?? '' ) === $cart_item_key ) {
				$cart->remove_cart_item( $key );
			}
		}
		self::$cascading = false;
	}

	public static function on_main_restored( $cart_item_key, $cart ) {
		if ( self::$cascading ) {
			return;
		}
		self::$cascading = true;
		foreach ( array_keys( $cart->removed_cart_contents ) as $key ) {
			if ( ( $cart->removed_cart_contents[ $key ]['hupiko_companion']['main_key'] ?? '' ) === $cart_item_key ) {
				$cart->restore_cart_item( $key );
			}
		}
		self::$cascading = false;
	}

	public static function cart_item_labels( $item_data, $cart_item ) {
		if ( isset( $cart_item['hupiko_companion']['main'] ) ) {
			$main        = wc_get_product( (int) $cart_item['hupiko_companion']['main'] );
			$item_data[] = array(
				'key'   => __( 'Bought together', 'hupiko' ),
				'value' => $main
					/* translators: %s: ana ürünün adı */
					? sprintf( __( 'With "%s"', 'hupiko' ), $main->get_name() )
					: __( 'With this order', 'hupiko' ),
			);
		}
		return $item_data;
	}

	public static function order_line_item_meta( $item, $cart_item_key, $values ) {
		if ( isset( $values['hupiko_companion']['main'] ) ) {
			$c    = $values['hupiko_companion'];
			$main = wc_get_product( (int) $c['main'] );
			$item->add_meta_data( '_hupiko_companion_of', (int) $c['main'] );
			if ( ! empty( $c['main_variation'] ) ) {
				$item->add_meta_data( '_hupiko_companion_of_variation', (int) $c['main_variation'] );
			}
			if ( ! empty( $c['main_key'] ) ) {
				$item->add_meta_data( '_hupiko_companion_of_key', (string) $c['main_key'] );
			}

			$item->add_meta_data(
				self::META_COMPANION,
				$main
					/* translators: %s: ana ürünün adı */
					? Hupiko_Bundles::order_meta_text( sprintf( __( 'With "%s"', 'hupiko' ), $main->get_name() ) )
					: __( 'With this order', 'hupiko' )
			);
			return;
		}

		if ( WC()->cart ) {
			foreach ( WC()->cart->cart_contents as $it ) {
				if ( ( $it['hupiko_companion']['main_key'] ?? '' ) === $cart_item_key ) {
					$item->add_meta_data( '_hupiko_companion_host_key', (string) $cart_item_key );
					break;
				}
			}
		}
	}

	public static function display_meta_key( $display_key, $meta = null ) {
		if ( is_object( $meta ) && isset( $meta->key ) && self::META_COMPANION === (string) $meta->key ) {
			return __( 'Bought together', 'hupiko' );
		}
		return $display_key;
	}

	public static function hidden_item_meta_keys( $keys ) {
		return array_merge( (array) $keys, array(
			'_hupiko_companion_of',
			'_hupiko_companion_of_variation',
			'_hupiko_companion_of_key',
			'_hupiko_companion_host_key',
		) );
	}

	public static function render_product_fields() {
		global $post;
		$ids   = array_filter( array_map( 'absint', (array) get_post_meta( $post->ID, self::META, true ) ) );
		$title = (string) get_post_meta( $post->ID, self::TITLE_META, true );
		wp_nonce_field( 'hupiko_companions_save', 'hupiko_companions_nonce' );
		?>
		<p class="form-field">
			<label for="hupiko-companion-ids"><?php esc_html_e( 'Buy together (Hupiko)', 'hupiko' ); ?></label>
			<select id="hupiko-companion-ids" class="wc-product-search" multiple="multiple" style="width:50%;" name="hupiko_companion_ids[]"
				data-placeholder="<?php esc_attr_e( 'Search for a product…', 'hupiko' ); ?>"
				data-action="woocommerce_json_search_products" data-exclude="<?php echo (int) $post->ID; ?>">
				<?php foreach ( $ids as $cid ) :
					$p = wc_get_product( $cid );
					if ( ! $p ) {
						continue;
					}
					?>
					<option value="<?php echo (int) $cid; ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $p->get_formatted_name() ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php echo wc_help_tip( __( 'Optional companion products offered while adding this product to the cart, e.g. a pillow inner for a pillow cover or gift wrapping. Only simple products; each is added as its own full-price line.', 'hupiko' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() returns escaped HTML. ?>
		</p>
		<p class="form-field">
			<label for="hupiko-companion-title"><?php esc_html_e( 'Buy together title', 'hupiko' ); ?></label>
			<input type="text" id="hupiko-companion-title" name="hupiko_companion_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( self::section_title( 0 ) ); ?>">
			<?php echo wc_help_tip( __( 'Shown above the companion products on the product page. Leave empty to use the default from the settings.', 'hupiko' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() returns escaped HTML. ?>
		</p>
		<p class="form-field">
			<label for="hupiko-companion-desc"><?php esc_html_e( 'Buy together description', 'hupiko' ); ?></label>
			<textarea id="hupiko-companion-desc" name="hupiko_companion_desc" rows="2" placeholder="<?php esc_attr_e( 'e.g. This product is the pillow cover only; tick below if you also want an inner pillow.', 'hupiko' ); ?>"><?php echo esc_textarea( (string) get_post_meta( $post->ID, self::DESC_META, true ) ); ?></textarea>
			<?php echo wc_help_tip( __( 'Optional. When filled, the offer switches to a compact look: a single framed box with this text and plain checkbox rows without product photos.', 'hupiko' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() returns escaped HTML. ?>
		</p>
		<p class="form-field">
			<label for="hupiko-companion-label"><?php esc_html_e( 'Checkbox label', 'hupiko' ); ?></label>
			<input type="text" id="hupiko-companion-label" name="hupiko_companion_label" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, self::LABEL_META, true ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Yes, I want it', 'hupiko' ); ?>">
			<?php echo wc_help_tip( __( 'Optional, only used in the compact look and with a single companion product: shown next to the checkbox instead of the product name; the price is appended automatically.', 'hupiko' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() returns escaped HTML. ?>
		</p>
		<?php
	}

	public static function save_product_fields( $post_id ) {
		if ( ! isset( $_POST['hupiko_companions_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['hupiko_companions_nonce'] ) ), 'hupiko_companions_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$ids = array();
		foreach ( array_map( 'absint', (array) wp_unslash( $_POST['hupiko_companion_ids'] ?? array() ) ) as $cid ) {
			$cid = absint( $cid );
			if ( ! $cid || $cid === (int) $post_id ) {
				continue;
			}
			$p = wc_get_product( $cid );
			if ( ! $p || ! $p->is_type( 'simple' ) ) {
				continue;
			}
			$ids[] = $cid;
		}
		$ids = array_values( array_unique( $ids ) );
		if ( $ids ) {
			update_post_meta( $post_id, self::META, $ids );
		} else {
			delete_post_meta( $post_id, self::META );
		}

		$title = sanitize_text_field( wp_unslash( $_POST['hupiko_companion_title'] ?? '' ) );
		if ( '' !== $title ) {
			update_post_meta( $post_id, self::TITLE_META, $title );
		} else {
			delete_post_meta( $post_id, self::TITLE_META );
		}

		$desc = sanitize_textarea_field( wp_unslash( $_POST['hupiko_companion_desc'] ?? '' ) );
		if ( '' !== $desc ) {
			update_post_meta( $post_id, self::DESC_META, $desc );
		} else {
			delete_post_meta( $post_id, self::DESC_META );
		}

		$label = sanitize_text_field( wp_unslash( $_POST['hupiko_companion_label'] ?? '' ) );
		if ( '' !== $label ) {
			update_post_meta( $post_id, self::LABEL_META, $label );
		} else {
			delete_post_meta( $post_id, self::LABEL_META );
		}
	}

	public static function settings_fields() {
		if ( 'companions' !== Hupiko_Settings::current_section() ) {
			return array();
		}
		return array(
			array(
				'title' => __( 'Buy Together', 'hupiko' ),
				'type'  => 'title',
				'desc'  => Hupiko_Settings::flow_notice()
					. __( 'Offers optional companion products while a product is being added to the cart. Example: a pillow inner offered with a pillow cover, or gift wrapping offered with every product. Set it up per product: the "Buy together (Hupiko)" field under Linked Products in the product data panel takes the companion products (simple products only).', 'hupiko' )
					. ' ' . __( 'The customer ticks the ones they want and picks a quantity; each companion is added to the cart as its own full-price line labeled with the product it was bought with. Its quantity can be changed or it can be removed on its own; removing the main product also removes the companions bought with it.', 'hupiko' ),
				'id'    => 'hupiko_companions_section',
				'hupiko_preview' => 'companions.webp',
			),
			array(
				'title'   => __( 'Buy Together', 'hupiko' ),
				'desc'    => __( 'Show companion product offers on product pages', 'hupiko' ),
				'id'      => 'hupiko_companions_enabled',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'       => __( 'Section title', 'hupiko' ),
				'desc'        => __( 'Shown above the companion products.', 'hupiko' ),
				'hupiko_more' => __( 'Can be overridden per product; e.g. "Complete it with", "Add gift wrapping".', 'hupiko' ),
				'id'          => 'hupiko_companions_title',
				'type'        => 'text',
				'default'     => '',
				'placeholder' => __( 'Buy together', 'hupiko' ),
				'css'         => 'min-width:300px;',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_companions_section',
			),
		);
	}

}
