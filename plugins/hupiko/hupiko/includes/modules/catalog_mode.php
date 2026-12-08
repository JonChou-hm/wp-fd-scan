<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Catalog_Mode {

	public static function init() {
		if ( is_admin() ) {

			add_action( 'woocommerce_admin_field_hupiko_cat_search', array( __CLASS__, 'render_cat_search_field' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_catalog_mode_cats', array( __CLASS__, 'sanitize_cats' ), 10, 3 );
		}

		if ( ! hupiko_on( 'hupiko_catalog_mode_enabled' ) ) {
			return;
		}

		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'filter_is_purchasable' ), 20, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( __CLASS__, 'filter_is_purchasable' ), 20, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'block_add_to_cart' ), 20, 2 );

		add_filter( 'woocommerce_loop_add_to_cart_link', array( __CLASS__, 'loop_button' ), 20, 2 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'replace_single_add_to_cart' ), 25 );

		if ( hupiko_on( 'hupiko_catalog_mode_hide_price' ) ) {
			add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'filter_price_html' ), 20, 2 );
			add_filter( 'woocommerce_product_is_on_sale', array( __CLASS__, 'filter_is_on_sale' ), 20, 2 );
			add_filter( 'woocommerce_sale_flash', array( __CLASS__, 'filter_sale_flash' ), 20, 3 );
		}

		if ( hupiko_on( 'hupiko_catalog_mode_close_cart' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'close_cart_pages' ) );
			add_filter( 'woocommerce_widget_cart_is_hidden', array( __CLASS__, 'hide_cart_widget' ) );
		}
	}

	public static function active_for_visitor() {
		if ( ! hupiko_on( 'hupiko_catalog_mode_enabled' ) ) {
			return false;
		}
		if ( 'guests' === get_option( 'hupiko_catalog_mode_audience', 'all' ) && is_user_logged_in() ) {
			return false;
		}
		return true;
	}

	private static function scoped_term_ids() {
		$ids = (array) get_option( 'hupiko_catalog_mode_cats', array() );
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return array();
		}

		$all = $ids;
		foreach ( $ids as $term_id ) {
			$children = get_term_children( $term_id, 'product_cat' );
			if ( ! is_wp_error( $children ) ) {
				$all = array_merge( $all, array_map( 'absint', $children ) );
			}
		}

		return array_values( array_unique( $all ) );
	}

	public static function applies( $product ) {
		if ( ! $product instanceof WC_Product || ! self::active_for_visitor() ) {
			return false;
		}

		if ( 'cats' !== get_option( 'hupiko_catalog_mode_scope', 'all' ) ) {
			return true;
		}

		$term_ids = self::scoped_term_ids();
		if ( ! $term_ids ) {
			return false;
		}

		$product_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();

		return $product_id && has_term( $term_ids, 'product_cat', $product_id );
	}

	public static function filter_is_purchasable( $purchasable, $product ) {
		return self::applies( $product ) ? false : $purchasable;
	}

	public static function block_add_to_cart( $passed, $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! self::applies( $product ) ) {
			return $passed;
		}

		if ( WC()->session ) {
			wc_add_notice( __( 'This product is not for sale online. You can contact us for information.', 'hupiko' ), 'error' );
		}

		return false;
	}

	public static function button_html( $product ) {
		$mode = get_option( 'hupiko_catalog_mode_button', 'none' );
		$text = trim( (string) get_option( 'hupiko_catalog_mode_button_text', '' ) );
		if ( '' === $text ) {
			$text = __( 'Request a quote', 'hupiko' );
		}

		if ( 'whatsapp' === $mode ) {
			return Hupiko_Shortcodes::render_whatsapp_button( $product ? $product->get_name() : '', $text );
		}

		if ( 'link' === $mode ) {
			$link = trim( (string) get_option( 'hupiko_catalog_mode_button_link', '' ) );
			if ( '' === $link ) {
				return '';
			}
			return sprintf(
				'<a class="button hupiko-catalog-mode-btn" href="%s">%s</a>',
				esc_url( $link ),
				esc_html( $text )
			);
		}

		return '';
	}

	public static function loop_button( $html, $product ) {
		if ( ! self::applies( $product ) ) {
			return $html;
		}
		return self::button_html( $product );
	}

	public static function replace_single_add_to_cart() {
		global $product;

		if ( ! self::applies( $product ) ) {
			return;
		}

		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_single_button' ), 30 );
	}

	public static function render_single_button() {
		global $product;

		if ( ! self::applies( $product ) ) {
			return;
		}

		$html = self::button_html( $product );
		if ( '' === $html ) {
			return;
		}

		echo '<div class="hupiko-catalog-mode">' . wp_kses_post( $html ) . '</div>';
	}

	public static function filter_price_html( $price_html, $product ) {
		if ( ! self::applies( $product ) ) {
			return $price_html;
		}

		$text = trim( (string) get_option( 'hupiko_catalog_mode_price_text', '' ) );

		return '' === $text ? '' : '<span class="hupiko-catalog-mode-price">' . esc_html( $text ) . '</span>';
	}

	public static function filter_sale_flash( $html, $post, $product ) {
		return self::applies( $product ) ? '' : $html;
	}

	public static function filter_is_on_sale( $on_sale, $product ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $on_sale;
		}
		return self::applies( $product ) ? false : $on_sale;
	}

	public static function close_cart_pages() {
		if ( ! self::active_for_visitor() || is_admin() ) {
			return;
		}

		if ( 'cats' === get_option( 'hupiko_catalog_mode_scope', 'all' ) ) {
			return;
		}

		if ( ! is_cart() && ! is_checkout() ) {
			return;
		}

		if ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) {
			return;
		}

		$shop = wc_get_page_permalink( 'shop' );
		if ( $shop ) {
			wp_safe_redirect( $shop );
			exit;
		}
	}

	public static function hide_cart_widget( $hidden ) {
		return self::active_for_visitor() && 'cats' !== get_option( 'hupiko_catalog_mode_scope', 'all' ) ? true : $hidden;
	}

	private static function category_options() {
		$terms = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
		) );

		if ( is_wp_error( $terms ) || ! $terms ) {
			return array();
		}

		$options = array();
		foreach ( $terms as $term ) {
			$depth                        = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
			$options[ (string) $term->term_id ] = str_repeat( '&nbsp;&nbsp;&nbsp;', $depth ) . $term->name;
		}

		return $options;
	}

	public static function render_cat_search_field( $value ) {
		$selected = array_filter( array_map( 'absint', (array) get_option( $value['id'], array() ) ) );
		$requires = array();
		foreach ( (array) ( $value['custom_attributes'] ?? array() ) as $attr => $attr_value ) {
			if ( 0 === strpos( $attr, 'data-hupiko-' ) ) {
				$requires[ $attr ] = $attr_value;
			}
		}
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?></label></th>
			<td class="forminp">
				<select class="wc-category-search" multiple="multiple" id="<?php echo esc_attr( $value['id'] ); ?>" name="<?php echo esc_attr( $value['id'] ); ?>[]"
					style="width:100%;max-width:480px;" data-placeholder="<?php echo esc_attr__( 'Search for a category…', 'hupiko' ); ?>"
					data-action="woocommerce_json_search_categories" data-return_id="1" data-minimum_input_length="2"<?php foreach ( $requires as $attr => $attr_value ) { echo ' ' . esc_attr( $attr ) . '="' . esc_attr( $attr_value ) . '"'; } ?>>
					<?php foreach ( $selected as $term_id ) :
						$term = get_term( $term_id, 'product_cat' );
						if ( ! $term || is_wp_error( $term ) ) {
							continue;
						}
						?>
						<option value="<?php echo (int) $term_id; ?>" selected><?php echo esc_html( $term->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function sanitize_cats( $sanitized, $option, $raw_value ) {
		$valid   = array_keys( self::category_options() );
		$checked = array();

		if ( is_array( $raw_value ) ) {
			foreach ( $raw_value as $id ) {
				$checked[] = (string) absint( $id );
			}
		}

		return array_values( array_intersect( $valid, $checked ) );
	}

	public static function settings_fields() {
		if ( 'mode' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		return array(
			array(
				'title' => __( 'Catalog Mode', 'hupiko' ),
				'type'  => 'title',
				'desc'  => Hupiko_Settings::flow_notice()
					. __( 'Turns the store into a showcase: products in scope cannot be added to the cart, and you can hide their prices and show a "Request a quote" button instead. Handy for wholesale/dealer stores, made-to-order products, and stores that are not selling online yet.', 'hupiko' ),
				'id'    => 'hupiko_catalog_mode_section',
			),
			array(
				'title'    => __( 'Catalog mode', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'The add to cart button is removed and the product is marked as not purchasable.', 'hupiko' ),
				'hupiko_more' => __( 'Direct add to cart links (<code>?add-to-cart=</code>) are rejected too.', 'hupiko' ),
				'id'       => 'hupiko_catalog_mode_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Who it applies to', 'hupiko' ),
				'desc'              => __( 'For a store where only members see prices and can order.', 'hupiko' ),
				'hupiko_more'       => __( 'Choose "Visitors who are not logged in" to run a store where prices are visible only to members and only members can order.', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_audience',
				'type'              => 'select',
				'default'           => 'all',
				'options'           => array(
					'all'    => __( 'All visitors', 'hupiko' ),
					'guests' => __( 'Visitors who are not logged in', 'hupiko' ),
				),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_catalog_mode_enabled' ),
			),
			array(
				'title'             => __( 'Scope', 'hupiko' ),
				'desc'              => __( 'Selecting categories keeps the rest of the store on sale as usual.', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_scope',
				'type'              => 'select',
				'default'           => 'all',
				'options'           => array(
					'all'  => __( 'All products', 'hupiko' ),
					'cats' => __( 'Selected categories', 'hupiko' ),
				),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_catalog_mode_enabled' ),
			),
			array(
				'title'             => __( 'Categories', 'hupiko' ),
				'desc'              => __( 'Selected categories go into catalog mode, together with their subcategories.', 'hupiko' ),
				'hupiko_more'       => __( 'If none are selected, nothing is restricted.', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_cats',
				'type'              => 'hupiko_cat_search',
				'default'           => array(),

				'custom_attributes' => array(
					'data-hupiko-requires'       => 'hupiko_catalog_mode_scope',
					'data-hupiko-requires-value' => 'cats',
				),
			),
			array(
				'title'             => __( 'Prices', 'hupiko' ),
				'desc'              => __( 'Hide', 'hupiko' ),
				'desc_tip'          => __( 'The price is not shown on the product page or in product lists.', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_hide_price',
				'type'              => 'checkbox',
				'default'           => 'no',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_catalog_mode_enabled' ),
			),
			array(
				'title'             => __( 'Text instead of the price', 'hupiko' ),
				'desc'              => __( 'Shown where the price used to be. E.g. "Call for price". If you leave it empty the price area stays blank.', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_price_text',
				'type'              => 'text',
				'default'           => '',
				'css'               => 'min-width:300px;',
				'placeholder'       => __( 'Call for price', 'hupiko' ),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_catalog_mode_hide_price' ),
			),
			array(
				'title'             => __( 'Button instead of add to cart', 'hupiko' ),
				'desc'              => __( 'The WhatsApp option uses the number in WhatsApp &gt; Order via WhatsApp.', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_button',
				'type'              => 'select',
				'default'           => 'none',
				'options'           => array(
					'none'     => __( 'No button', 'hupiko' ),
					'link'     => __( 'Button with a link', 'hupiko' ),
					'whatsapp' => __( 'WhatsApp button', 'hupiko' ),
				),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_catalog_mode_enabled' ),
			),
			array(
				'title'             => __( 'Button text', 'hupiko' ),
				'desc'              => __( 'E.g. "Request a quote", "Get info".', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_button_text',
				'type'              => 'text',
				'default'           => 'Teklif İste',
				'css'               => 'min-width:300px;',
				'custom_attributes' => array(
					'data-hupiko-requires'       => 'hupiko_catalog_mode_button',
					'data-hupiko-requires-value' => 'link,whatsapp',
				),
			),
			array(
				'title'             => __( 'Button link', 'hupiko' ),
				'desc'              => __( 'Where the button takes the customer. E.g. the address of your contact page.', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_button_link',
				'type'              => 'text',
				'default'           => '',
				'css'               => 'min-width:300px;',
				'placeholder'       => 'https://ornek-site.com/iletisim/',
				'custom_attributes' => array(
					'data-hupiko-requires'       => 'hupiko_catalog_mode_button',
					'data-hupiko-requires-value' => 'link',
				),
			),
			array(
				'title'             => __( 'Cart and checkout pages', 'hupiko' ),
				'desc'              => __( 'Close them', 'hupiko' ),
				'desc_tip'          => __( 'Visitors going to the cart or the checkout page are sent to the shop page.', 'hupiko' ),
				'hupiko_more'       => __( 'Only works when the scope is "All products". If catalog mode covers just a few categories, the cart stays open for the rest of the store. The "order received" and payment pages of existing orders keep working. The cart icon your theme puts in the header stays where it is; a visitor clicking it comes back to the shop.', 'hupiko' ),
				'id'                => 'hupiko_catalog_mode_close_cart',
				'type'              => 'checkbox',
				'default'           => 'no',

				'custom_attributes' => array(
					'data-hupiko-requires'       => 'hupiko_catalog_mode_scope',
					'data-hupiko-requires-value' => 'all',
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_catalog_mode_section',
			),
		);
	}
}
