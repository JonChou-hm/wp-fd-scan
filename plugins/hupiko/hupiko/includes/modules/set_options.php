<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Set_Options {

	const META = '_hupiko_set_option';

	private static $internal = false;

	private static $running = false;

	public static function init() {

		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_item_meta_keys' ) );

		if ( is_admin() && ! wp_doing_ajax() ) {

			if ( hupiko_on( 'hupiko_set_options_enabled' ) ) {
				add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'product_data_tab' ) );
				add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'render_panel' ) );
				add_action( 'save_post_product', array( __CLASS__, 'save_panel' ) );
				add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
			}
			return;
		}

		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'sync_cart' ), 25 );

		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'apply_prices_on_load' ), 20 );
		add_filter( 'woocommerce_cart_item_price', array( __CLASS__, 'cart_item_price' ), 20, 2 );
		add_filter( 'woocommerce_cart_item_subtotal', array( __CLASS__, 'cart_item_subtotal' ), 20, 2 );
		add_filter( 'woocommerce_cart_item_quantity', array( __CLASS__, 'cart_item_quantity' ), 20, 3 );
		add_filter( 'woocommerce_cart_item_remove_link', array( __CLASS__, 'cart_item_remove_link' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_labels' ), 10, 2 );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'on_item_removed' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_item_meta' ), 10, 3 );

		if ( ! hupiko_on( 'hupiko_set_options_enabled' ) ) {
			return;
		}

		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_picker' ) );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_item_data' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'frontend_assets' ) );
	}

	public static function frontend_assets() {
		wp_enqueue_style( 'hupiko-set-options', HUPIKO_URL . 'assets/set-options.css', array(), HUPIKO_VERSION );
	}

	public static function admin_assets( $hook ) {
		if ( ( 'post.php' !== $hook && 'post-new.php' !== $hook ) || 'product' !== get_post_type() ) {
			return;
		}
		wp_register_style( 'hupiko-set-options-admin', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-set-options-admin' );
		wp_add_inline_style(
			'hupiko-set-options-admin',
			'#woocommerce-product-data ul.wc-tabs li.hupiko_set_option_options a::before{content:"\\f309";font-family:dashicons;}'
			. '#hupiko_set_option_data .form-field .description{display:block;clear:both;margin:6px 0 0;max-width:640px;}'
		);
	}

	public static function config( $product_id ) {
		$meta = get_post_meta( $product_id, self::META, true );
		if ( ! is_array( $meta ) || '' === trim( (string) ( $meta['title'] ?? '' ) ) ) {
			return null;
		}
		$ids = array();
		foreach ( (array) ( $meta['products'] ?? array() ) as $pid ) {
			$pid = absint( $pid );
			if ( $pid && $pid !== (int) $product_id ) {
				$ids[] = $pid;
			}
		}
		$ids = array_values( array_unique( $ids ) );
		if ( ! $ids ) {
			return null;
		}
		return array(
			'title'    => trim( (string) $meta['title'] ),
			'products' => $ids,
		);
	}

	public static function choices( $config ) {
		$out = array();
		foreach ( $config['products'] as $pid ) {
			$p = wc_get_product( $pid );
			if ( ! $p || 'publish' !== $p->get_status() ) {
				continue;
			}
			$out[] = array(
				'id'       => (int) $pid,
				'product'  => $p,
				'in_stock' => $p->is_purchasable() && $p->is_in_stock(),

				'qty'      => $p->managing_stock() ? (int) $p->get_stock_quantity() : 0,
			);
		}
		return $out;
	}

	public static function default_choice( $choices ) {
		$best     = 0;
		$best_qty = null;
		foreach ( $choices as $c ) {
			if ( ! $c['in_stock'] ) {
				continue;
			}
			if ( null === $best_qty || $c['qty'] > $best_qty ) {
				$best     = $c['id'];
				$best_qty = $c['qty'];
			}
		}
		return $best;
	}

	public static function unit_price( $product_id ) {
		return Hupiko_Bundles::gift_unit_price( $product_id );
	}

	public static function render_picker() {
		global $product;
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) ) {
			return;
		}
		$config = self::config( $product->get_id() );
		if ( ! $config ) {
			return;
		}
		$choices = self::choices( $config );
		if ( ! $choices ) {
			return;
		}
		$default = self::default_choice( $choices );

		?>
		<div class="hupiko-set-option">
			<label class="hso-title" for="hupiko-set-choice"><?php echo esc_html( $config['title'] ); ?></label>
			<select id="hupiko-set-choice" name="hupiko_set_choice">
				<?php foreach ( $choices as $c ) :
					$img_id = $c['product']->get_image_id();
					$thumb  = $img_id ? wp_get_attachment_image_url( $img_id, 'woocommerce_gallery_thumbnail' ) : '';
					$thumb  = $thumb ? $thumb : wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' );
					?>
					<option value="<?php echo (int) $c['id']; ?>" data-thumb="<?php echo esc_url( $thumb ); ?>" <?php selected( $c['id'], $default ); ?> <?php disabled( ! $c['in_stock'] ); ?>>
						<?php echo esc_html( $c['product']->get_name() . ( $c['in_stock'] ? '' : ' ' . __( '(sold out)', 'hupiko' ) ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
		$inline_js = <<<'HUPIKOJS'
		(function () {
			document.querySelectorAll('.hupiko-set-option').forEach(function (wrap) {
				var sel = wrap.querySelector('select[name="hupiko_set_choice"]');
				if (!sel || wrap.querySelector('.hso-dropdown')) {
					return;
				}
				var dd = document.createElement('div');
				dd.className = 'hso-dropdown';
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'hso-toggle';
				btn.setAttribute('aria-haspopup', 'listbox');
				btn.setAttribute('aria-expanded', 'false');
				var lbl = wrap.querySelector('.hso-title');
				if (lbl) {
					btn.setAttribute('aria-label', lbl.textContent.trim());
				}
				var menu = document.createElement('ul');
				menu.className = 'hso-menu';
				menu.setAttribute('role', 'listbox');
				menu.hidden = true;

				function row(opt) {
					var img = document.createElement('img');
					img.alt = '';
					img.src = opt.getAttribute('data-thumb') || '';
					var span = document.createElement('span');
					span.textContent = opt.text;
					return [img, span];
				}
				function paint() {
					var opt = sel.options[sel.selectedIndex];
					btn.textContent = '';
					row(opt).forEach(function (el) { btn.appendChild(el); });
					var arrow = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
					arrow.setAttribute('class', 'hso-arrow');
					arrow.setAttribute('viewBox', '0 0 24 24');
					arrow.setAttribute('width', '16');
					arrow.setAttribute('height', '16');
					arrow.setAttribute('fill', 'none');
					arrow.setAttribute('stroke', 'currentColor');
					arrow.setAttribute('stroke-width', '2');
					arrow.setAttribute('stroke-linecap', 'round');
					arrow.setAttribute('stroke-linejoin', 'round');
					arrow.setAttribute('aria-hidden', 'true');
					var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
					path.setAttribute('d', 'm6 9 6 6 6-6');
					arrow.appendChild(path);
					btn.appendChild(arrow);
					menu.querySelectorAll('.hso-opt').forEach(function (li) {
						var current = li.getAttribute('data-value') === sel.value;
						li.classList.toggle('is-current', current);
						li.setAttribute('aria-selected', current ? 'true' : 'false');
					});
				}
				function toggle(open) {
					menu.hidden = !open;
					btn.setAttribute('aria-expanded', open ? 'true' : 'false');
					dd.classList.toggle('is-open', open);
				}
				Array.prototype.forEach.call(sel.options, function (opt) {
					var li = document.createElement('li');
					li.className = 'hso-opt' + (opt.disabled ? ' is-disabled' : '');
					li.setAttribute('role', 'option');
					li.setAttribute('data-value', opt.value);
					row(opt).forEach(function (el) { li.appendChild(el); });
					if (!opt.disabled) {
						li.addEventListener('click', function () {
							sel.value = opt.value;
							sel.dispatchEvent(new Event('change', { bubbles: true }));
							paint();
							toggle(false);
							btn.focus();
						});
					}
					menu.appendChild(li);
				});
				btn.addEventListener('click', function () { toggle(menu.hidden); });
				document.addEventListener('keydown', function (e) {
					if ('Escape' === e.key && !menu.hidden) { toggle(false); btn.focus(); }
				});
				document.addEventListener('click', function (e) {
					if (!dd.contains(e.target)) { toggle(false); }
				});
				dd.appendChild(btn);
				dd.appendChild(menu);
				sel.classList.add('hso-native-hidden');
				sel.after(dd);
				paint();
			});
		})();
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
	}

	public static function add_cart_item_data( $cart_item_data, $product_id ) {

		if ( isset( $cart_item_data['hupiko_set_choice'] ) || isset( $cart_item_data['hupiko_set_companion'] ) || isset( $cart_item_data['hupiko_bundle'] ) || isset( $cart_item_data['hupiko_bundle_unlock'] ) ) {
			return $cart_item_data;
		}
		$config = self::config( $product_id );
		if ( ! $config ) {
			return $cart_item_data;
		}
		$choices  = self::choices( $config );
		$in_stock = array();
		foreach ( $choices as $c ) {
			$in_stock[ $c['id'] ] = $c['in_stock'];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC sepete ekle formunun kendisi nonce taşımaz; değer yalnız aday listesine karşı doğrulanır.
		$posted = isset( $_POST['hupiko_set_choice'] ) ? absint( wp_unslash( $_POST['hupiko_set_choice'] ) ) : 0;
		if ( $posted && isset( $in_stock[ $posted ] ) && ! $in_stock[ $posted ] ) {

			throw new Exception( esc_html( sprintf(
				/* translators: %s: seçim başlığı (örn. Örtü Rengi) */
				__( 'The %s you picked has just sold out. Please pick another one.', 'hupiko' ),
				$config['title']
			) ) );
		}
		$choice = ( $posted && ! empty( $in_stock[ $posted ] ) ) ? $posted : self::default_choice( $choices );
		if ( ! $choice ) {
			throw new Exception( esc_html( sprintf(
				/* translators: %s: seçim başlığı (örn. Örtü Rengi) */
				__( 'All %s options for this set are sold out right now.', 'hupiko' ),
				$config['title']
			) ) );
		}

		$cart_item_data['hupiko_set_choice'] = array(
			'product' => (int) $choice,
			'title'   => $config['title'],
		);
		return $cart_item_data;
	}

	public static function apply_prices_on_load( $cart ) {
		foreach ( $cart->cart_contents as $item ) {
			if ( isset( $item['hupiko_set_companion'] ) && isset( $item['data'] ) && $item['data'] instanceof WC_Product ) {
				$item['data']->set_price( self::unit_price( (int) $item['product_id'] ) );
			}
		}
	}

	public static function sync_cart( $cart ) {
		if ( self::$running || ! $cart ) {
			return;
		}
		self::$running = true;

		$parents = array();
		foreach ( $cart->cart_contents as $key => $item ) {
			if ( isset( $item['hupiko_set_choice']['product'] ) ) {
				$parents[ $key ] = array(
					'product' => (int) $item['hupiko_set_choice']['product'],
					'qty'     => (int) $item['quantity'],
					'title'   => (string) ( $item['hupiko_set_choice']['title'] ?? '' ),
					'set'     => (int) $item['product_id'],
				);
			}
		}

		foreach ( $cart->cart_contents as $key => $item ) {
			if ( ! isset( $item['hupiko_set_companion']['parent'] ) ) {
				continue;
			}
			$pk = (string) $item['hupiko_set_companion']['parent'];
			if ( ! isset( $parents[ $pk ] ) || isset( $parents[ $pk ]['done'] ) || (int) $item['product_id'] !== $parents[ $pk ]['product'] ) {
				self::$internal = true;
				$cart->remove_cart_item( $key );
				self::$internal = false;
				continue;
			}
			$want = self::clamp_parent_qty( $cart, $pk, $parents[ $pk ] );
			if ( null === $want ) {
				continue;
			}
			if ( (int) $item['quantity'] !== $want ) {
				$cart->set_quantity( $key, $want, false );
			}
			$cart->cart_contents[ $key ]['data']->set_price( self::unit_price( (int) $item['product_id'] ) );
			$parents[ $pk ]['done'] = $key;
		}

		foreach ( $parents as $pk => $p ) {
			if ( isset( $p['done'] ) || ! isset( $cart->cart_contents[ $pk ] ) ) {
				continue;
			}
			$want = self::clamp_parent_qty( $cart, $pk, $p );
			if ( null === $want ) {
				continue;
			}
			try {
				$new_key = $cart->add_to_cart( $p['product'], $want, 0, array(), array(
					'hupiko_set_companion' => array(
						'parent'  => $pk,
						'product' => $p['product'],
						'set'     => $p['set'],
						'title'   => $p['title'],
					),
				) );
			} catch ( Exception $e ) {
				$new_key = false;
			}
			if ( ! $new_key || ! isset( $cart->cart_contents[ $new_key ] ) ) {

				$piece    = wc_get_product( $p['product'] );
				$set_name = isset( $cart->cart_contents[ $pk ] ) ? $cart->cart_contents[ $pk ]['data']->get_name() : '';
				self::$internal = true;
				$cart->remove_cart_item( $pk );
				self::$internal = false;
				self::notice( sprintf(
					/* translators: 1: parça adı, 2: set adı */
					__( 'The "%1$s" piece could not be added to your cart, so "%2$s" was removed.', 'hupiko' ),
					$piece ? $piece->get_name() : $p['title'],
					$set_name
				), 'error' );
				continue;
			}
			$cart->cart_contents[ $new_key ]['data']->set_price( self::unit_price( $p['product'] ) );
		}

		self::$running = false;
	}

	private static function clamp_parent_qty( $cart, $parent_key, $parent ) {
		$piece    = wc_get_product( $parent['product'] );
		$set_name = isset( $cart->cart_contents[ $parent_key ] ) ? $cart->cart_contents[ $parent_key ]['data']->get_name() : '';

		if ( ! $piece || ! $piece->is_purchasable() || ! $piece->is_in_stock() ) {
			self::$internal = true;
			$cart->remove_cart_item( $parent_key );
			self::$internal = false;
			self::notice( sprintf(
				/* translators: 1: parça adı, 2: set adı */
				__( '"%1$s" is sold out, so "%2$s" was removed from your cart.', 'hupiko' ),
				$piece ? $piece->get_name() : $parent['title'],
				$set_name
			), 'error' );
			return null;
		}

		$qty   = (int) $parent['qty'];
		$avail = ( $piece->managing_stock() && ! $piece->backorders_allowed() )
			? max( 0, (int) $piece->get_stock_quantity() - self::piece_usage_elsewhere( $cart, (int) $parent['product'], $parent_key ) )
			: -1;
		if ( 0 === $avail ) {

			self::$internal = true;
			$cart->remove_cart_item( $parent_key );
			self::$internal = false;
			self::notice( sprintf(
				/* translators: 1: parça adı, 2: set adı */
				__( 'The remaining stock of "%1$s" is already in your cart, so "%2$s" was removed.', 'hupiko' ),
				$piece->get_name(),
				$set_name
			), 'error' );
			return null;
		}
		if ( $avail > -1 && $qty > $avail ) {
			$cart->set_quantity( $parent_key, $avail, false );
			self::notice( sprintf(
				/* translators: 1: kalan stok, 2: parça adı, 3: set adı */
				__( 'Only %1$d of "%2$s" left in stock, so the "%3$s" quantity was reduced.', 'hupiko' ),
				$avail,
				$piece->get_name(),
				$set_name
			), 'notice' );
			$qty = $avail;
		}
		return $qty;
	}

	private static function piece_usage_elsewhere( $cart, $product_id, $parent_key ) {
		$used = 0;
		foreach ( $cart->cart_contents as $item ) {
			if ( (int) $item['product_id'] !== $product_id ) {
				continue;
			}
			if ( isset( $item['hupiko_set_companion']['parent'] ) ) {
				$owner = (string) $item['hupiko_set_companion']['parent'];
				if ( (string) $parent_key === $owner || ! isset( $cart->cart_contents[ $owner ] ) ) {
					continue;
				}
			}
			$used += (int) $item['quantity'];
		}
		return $used;
	}

	private static function notice( $message, $type ) {
		if ( function_exists( 'wc_add_notice' ) && WC()->session ) {
			wc_add_notice( $message, $type );
		}
	}

	public static function cart_item_price( $price_html, $cart_item ) {
		if ( ! isset( $cart_item['hupiko_set_companion'] ) || isset( $cart_item['hupiko_share'] ) ) {
			return $price_html;
		}
		$fresh = wc_get_product( $cart_item['product_id'] );
		if ( $fresh && (float) $cart_item['data']->get_price() < (float) $fresh->get_price() ) {
			return '<del>' . wc_price( wc_get_price_to_display( $fresh ) ) . '</del> <ins>' . $price_html . '</ins>';
		}
		return $price_html;
	}

	public static function cart_item_subtotal( $subtotal_html, $cart_item ) {
		if ( ! isset( $cart_item['hupiko_set_companion'] ) || isset( $cart_item['hupiko_share'] ) ) {
			return $subtotal_html;
		}
		$fresh = wc_get_product( $cart_item['product_id'] );
		if ( $fresh && (float) $cart_item['data']->get_price() < (float) $fresh->get_price() ) {
			return '<del>' . wc_price( wc_get_price_to_display( $fresh ) * (int) $cart_item['quantity'] ) . '</del> <ins>' . $subtotal_html . '</ins>';
		}
		return $subtotal_html;
	}

	public static function cart_item_quantity( $quantity_html, $cart_item_key, $cart_item ) {
		if ( isset( $cart_item['hupiko_set_companion'] ) ) {
			return '<span class="hupiko-set-piece-qty">' . (int) $cart_item['quantity'] . '</span>';
		}
		return $quantity_html;
	}

	public static function cart_item_remove_link( $link, $cart_item_key ) {
		$item = WC()->cart ? ( WC()->cart->cart_contents[ $cart_item_key ] ?? null ) : null;
		if ( $item && isset( $item['hupiko_set_companion'] ) ) {
			return '';
		}
		return $link;
	}

	public static function cart_item_labels( $item_data, $cart_item ) {
		if ( isset( $cart_item['hupiko_set_choice'] ) ) {
			$piece = wc_get_product( (int) $cart_item['hupiko_set_choice']['product'] );
			if ( $piece ) {
				$item_data[] = array(
					'key'   => (string) $cart_item['hupiko_set_choice']['title'],
					'value' => $piece->get_name(),
				);
			}
		} elseif ( isset( $cart_item['hupiko_set_companion'] ) ) {
			$set         = wc_get_product( (int) $cart_item['hupiko_set_companion']['set'] );
			$item_data[] = array(
				'key'   => __( 'Set', 'hupiko' ),
				'value' => $set
					? sprintf( /* translators: %s: set ürününün adı */ __( 'Included with "%s"', 'hupiko' ), $set->get_name() )
					: __( 'Included with the set', 'hupiko' ),
			);
		}
		return $item_data;
	}

	public static function on_item_removed( $cart_item_key, $cart ) {
		if ( self::$internal ) {
			return;
		}
		$item = $cart->removed_cart_contents[ $cart_item_key ] ?? null;
		if ( ! $item || ! isset( $item['hupiko_set_choice'] ) ) {
			return;
		}
		self::$internal = true;
		foreach ( $cart->cart_contents as $k => $it ) {
			if ( isset( $it['hupiko_set_companion']['parent'] ) && $cart_item_key === $it['hupiko_set_companion']['parent'] ) {
				$cart->remove_cart_item( $k );
			}
		}
		self::$internal = false;
	}

	public static function order_line_item_meta( $item, $cart_item_key, $values ) {
		if ( isset( $values['hupiko_set_choice'] ) ) {
			$item->add_meta_data( '_hupiko_set_choice', (int) $values['hupiko_set_choice']['product'] );
			$piece = wc_get_product( (int) $values['hupiko_set_choice']['product'] );
			if ( $piece && '' !== (string) $values['hupiko_set_choice']['title'] ) {
				$item->add_meta_data( (string) $values['hupiko_set_choice']['title'], $piece->get_name() );
			}
		} elseif ( isset( $values['hupiko_set_companion'] ) ) {
			$item->add_meta_data( '_hupiko_set_companion', (int) $values['hupiko_set_companion']['set'] );
			$set = wc_get_product( (int) $values['hupiko_set_companion']['set'] );
			$item->add_meta_data(
				__( 'Set', 'hupiko' ),
				$set
					? sprintf( /* translators: %s: set ürününün adı */ __( 'Included with "%s"', 'hupiko' ), $set->get_name() )
					: __( 'Included with the set', 'hupiko' )
			);
		}
	}

	public static function hidden_item_meta_keys( $keys ) {
		return array_merge( (array) $keys, array(
			'_hupiko_set_choice',
			'_hupiko_set_companion',
		) );
	}

	public static function product_data_tab( $tabs ) {
		$tabs['hupiko_set_option'] = array(
			'label'    => __( 'Set Option (Hupiko)', 'hupiko' ),
			'target'   => 'hupiko_set_option_data',
			'class'    => array( 'show_if_simple' ),
			'priority' => 65,
		);
		return $tabs;
	}

	public static function render_panel() {
		global $post;
		$meta  = get_post_meta( $post->ID, self::META, true );
		$title = is_array( $meta ) ? (string) ( $meta['title'] ?? '' ) : '';
		$ids   = is_array( $meta ) ? array_filter( array_map( 'absint', (array) ( $meta['products'] ?? array() ) ) ) : array();
		?>
		<div id="hupiko_set_option_data" class="panel woocommerce_options_panel hidden">
			<?php wp_nonce_field( 'hupiko_set_option_save', 'hupiko_set_option_nonce' ); ?>
			<div class="options_group">
				<p style="margin:10px 12px;color:#646970;">
					<?php esc_html_e( 'Lets the customer pick one piece of this set while adding it to the cart. Example: a picnic set where the customer picks the blanket color. The picked product is added to the cart as its own line at no extra charge (the set price is shared between the set and the piece, so neither line is 0), its stock is tracked by WooCommerce, its quantity follows the set and it cannot be removed on its own.', 'hupiko' ); ?>
				</p>
			</div>
			<div class="options_group">
				<p class="form-field">
					<label for="hupiko-set-option-title"><?php esc_html_e( 'Selection title', 'hupiko' ); ?></label>
					<input type="text" id="hupiko-set-option-title" name="hupiko_set_option_title" value="<?php echo esc_attr( $title ); ?>" style="width:50%;" placeholder="<?php esc_attr_e( 'e.g. Blanket Color', 'hupiko' ); ?>">
					<span class="description"><?php esc_html_e( 'Shown above the choices on the product page and next to the choice in the cart and on the order.', 'hupiko' ); ?></span>
				</p>
				<p class="form-field">
					<label for="hupiko-set-option-products"><?php esc_html_e( 'Products to choose from', 'hupiko' ); ?></label>
					<select id="hupiko-set-option-products" class="wc-product-search" multiple="multiple" style="width:50%;" name="hupiko_set_option_products[]"
						data-placeholder="<?php esc_attr_e( 'Search for a product…', 'hupiko' ); ?>"
						data-action="woocommerce_json_search_products" data-exclude="<?php echo (int) $post->ID; ?>">
						<?php foreach ( $ids as $pid ) :
							$p = wc_get_product( $pid );
							if ( ! $p ) {
								continue;
							}
							?>
							<option value="<?php echo (int) $pid; ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $p->get_formatted_name() ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="description"><?php esc_html_e( 'Only simple products can be picked (e.g. Blanket - Red, Blanket - Blue). The option with the highest stock comes pre-selected; sold out options are shown as unavailable. Both fields must be filled for the picker to appear on the product page.', 'hupiko' ); ?></span>
				</p>
			</div>
		</div>
		<?php
	}

	public static function save_panel( $post_id ) {
		if ( ! isset( $_POST['hupiko_set_option_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['hupiko_set_option_nonce'] ) ), 'hupiko_set_option_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$title = sanitize_text_field( wp_unslash( $_POST['hupiko_set_option_title'] ?? '' ) );
		$ids   = array();
		foreach ( array_map( 'absint', (array) wp_unslash( $_POST['hupiko_set_option_products'] ?? array() ) ) as $pid ) {
			$pid = absint( $pid );
			if ( ! $pid || $pid === (int) $post_id ) {
				continue;
			}
			$p = wc_get_product( $pid );
			if ( ! $p || ! $p->is_type( 'simple' ) ) {
				continue;
			}
			$ids[] = $pid;
		}
		$ids = array_values( array_unique( $ids ) );

		if ( '' === $title && ! $ids ) {
			delete_post_meta( $post_id, self::META );
			return;
		}
		update_post_meta( $post_id, self::META, array(
			'title'    => $title,
			'products' => $ids,
		) );
	}

	public static function settings_fields() {
		if ( 'sets' !== Hupiko_Settings::current_section() ) {
			return array();
		}
		return array(
			array(
				'title' => __( 'Set Options', 'hupiko' ),
				'type'  => 'title',
				'desc'  => Hupiko_Settings::flow_notice()
					. __( 'Lets the customer pick one piece of a multi-piece set product while adding it to the cart. Example: a "Picnic Set" that includes a blanket; the customer picks the blanket color (Red / Blue / Green) on the product page. Set it up per product: the "Set Option (Hupiko)" tab in the product data panel on the product edit screen takes a selection title and the simple products to choose from.', 'hupiko' )
					. ' ' . __( 'The picked product is added to the cart as its own line at no extra charge, so its stock is tracked and restocked by WooCommerce itself; the set price is shared between the set and the piece, so neither line is 0. Its quantity follows the set and it cannot be removed on its own; removing the set removes it too. The option with the highest stock comes pre-selected.', 'hupiko' ),
				'id'    => 'hupiko_set_options_section',
				'hupiko_preview' => 'set-options.webp',
			),
			array(
				'title'   => __( 'Set options', 'hupiko' ),
				'desc'    => __( 'Show the piece picker on set product pages', 'hupiko' ),
				'id'      => 'hupiko_set_options_enabled',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_set_options_section',
			),
		);
	}
}
