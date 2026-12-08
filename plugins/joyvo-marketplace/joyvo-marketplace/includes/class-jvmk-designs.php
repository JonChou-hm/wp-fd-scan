<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing -- every form handler in this file starts with JVMK_Dashboard::guard(), which calls check_admin_referer() before any posted value is read.
/**
 * Sell a design (with the Joyvo Product Designer plugin): a seller designs on one of the store's customizable products,
 * then lists that design as their own product at their own price - never below the store's price for the product. Every
 * order line carries the design exactly like a customized line, so it is produced the same way; the seller earns the
 * markup (their price minus the store's price), less the marketplace commission.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seller designs on the store's products.
 */
class JVMK_Designs {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_jvmk_design_list', array( __CLASS__, 'handle_list' ) );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'cart_data' ), 20, 2 );
		add_filter( 'woocommerce_product_get_price', array( __CLASS__, 'never_below_base' ), 20, 2 );
	}

	/**
	 * Is the designer plugin here?
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'joyvo_designer_verify_design' );
	}

	/**
	 * The design a listing carries ([] when it is a normal product).
	 *
	 * @param int $product_id Product (or variation).
	 * @return array
	 */
	public static function design( $product_id ) {
		$p   = wc_get_product( $product_id );
		$pid = $p && $p->get_parent_id() ? $p->get_parent_id() : $product_id;
		$d   = get_post_meta( $pid, '_jvmk_design', true );
		return is_array( $d ) ? $d : array();
	}

	/**
	 * The store's own price for the product a design sits on.
	 *
	 * @param array $d Design.
	 * @return float
	 */
	public static function base_price( $d ) {
		$base = wc_get_product( (int) ( $d['base'] ?? 0 ) );
		return $base ? (float) $base->get_price( 'edit' ) : 0.0;
	}

	/**
	 * The store's unit price for the design: its product's price plus the store's fee for each extra print area (the
	 * designer adds that fee to the line, so it is the store's money, not the seller's).
	 *
	 * @param array $d Design.
	 * @return float
	 */
	public static function store_unit( $d ) {
		$areas = max( 1, (int) ( $d['facts']['print_areas'] ?? 1 ) );
		return self::base_price( $d ) + ( $areas - 1 ) * (float) get_post_meta( (int) ( $d['base'] ?? 0 ), '_jd_area_fee', true );
	}

	/**
	 * A design listing never sells below the store's price for its product (if the store raises it, the buyer pays that).
	 *
	 * @param string     $price   Price.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function never_below_base( $price, $product ) {
		$d = get_post_meta( $product->get_id(), '_jvmk_design', true );
		if ( ! is_array( $d ) || empty( $d['base'] ) || '' === $price ) {
			return $price;
		}
		return (string) max( (float) $price, self::base_price( $d ) );
	}

	/**
	 * A design listing goes into the cart carrying its design - the same data a customized line carries.
	 *
	 * @param array $data       Cart item data.
	 * @param int   $product_id Product.
	 * @return array
	 */
	public static function cart_data( $data, $product_id ) {
		$d = self::design( $product_id );
		if ( ! $d ) {
			return $data;
		}
		$data['joyvo_design_id'] = $d['design_id'];
		if ( ! empty( $d['preview'] ) ) {
			$data['joyvo_design_preview'] = $d['preview'];
		}
		if ( ! empty( $d['print_file'] ) ) {
			$data['joyvo_print_file'] = $d['print_file'];
		}
		$data['joyvo_facts'] = is_array( $d['facts'] ?? null ) ? $d['facts'] : array(); // the designer adds the store's print-area / setup fees from these
		$data['unique_key'] = md5( $d['design_id'] . microtime() );
		return $data;
	}

	/**
	 * What the seller earns on a line: for a design, only the markup over the store's price.
	 *
	 * @param WC_Order_Item_Product $item  Line.
	 * @param float                 $gross Line total.
	 * @return float
	 */
	public static function seller_gross( $item, $gross ) {
		$d = self::design( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
		if ( ! $d ) {
			return $gross;
		}
		return max( 0.0, round( $gross - self::store_unit( $d ) * (int) $item->get_quantity(), 4 ) );
	}

	/**
	 * The seller's part of a refund on a design line: the same share of it as their markup is of the line.
	 *
	 * @param WC_Order_Item_Product $item   The original line.
	 * @param float                 $refund Amount refunded on it.
	 * @return float
	 */
	public static function seller_refund( $item, $refund ) {
		$total = (float) $item->get_total();
		if ( ! self::design( $item->get_product_id() ) || $total <= 0 ) {
			return $refund;
		}
		return round( $refund * self::seller_gross( $item, $total ) / $total, 4 );
	}

	/**
	 * Dashboard tab: designs in the seller's cart they can list, and the designs they already sell.
	 *
	 * @param int $uid Seller.
	 */
	public static function tab_designs( $uid ) {
		if ( ! self::available() ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'Selling designs needs the Joyvo Product Designer plugin on this store.', 'joyvo-marketplace' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Open any product with a Customize button, make your design and add it to your cart. It shows up here - set your price and it becomes a product in your store. The store prints and ships every order; you earn everything above the store\'s price.', 'joyvo-marketplace' ) . '</p>';
		$lines = function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart() : array();
		$any   = false;
		foreach ( $lines as $line ) {
			if ( empty( $line['joyvo_design_id'] ) || self::design( $line['product_id'] ) ) {
				continue;
			}
			$base = wc_get_product( $line['product_id'] );
			if ( ! $base ) {
				continue;
			}
			$any = true;
			echo '<div class="jvmk-order"><div class="jvmk-order-head">';
			if ( ! empty( $line['joyvo_design_preview'] ) ) {
				echo '<img src="' . esc_url( $line['joyvo_design_preview'] ) . '" alt="" style="width:72px;height:72px;object-fit:contain;border-radius:12px" />';
			}
			/* translators: 1: product, 2: price */
			echo '<span>' . esc_html( sprintf( __( 'On %1$s - the store\'s price is %2$s', 'joyvo-marketplace' ), $base->get_name(), wp_strip_all_tags( wc_price( $base->get_price() ) ) ) ) . '</span></div>';
			echo '<form class="jvmk-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'jvmk_design_list' );
			echo '<input type="hidden" name="action" value="jvmk_design_list" /><input type="hidden" name="design_id" value="' . esc_attr( $line['joyvo_design_id'] ) . '" /><input type="hidden" name="base" value="' . esc_attr( (string) $line['product_id'] ) . '" />';
			echo '<div class="jvmk-row"><label>' . esc_html__( 'Title', 'joyvo-marketplace' ) . '<input type="text" name="name" required maxlength="200" value="' . esc_attr( $base->get_name() ) . '" /></label>';
			echo '<label>' . esc_html__( 'Your price', 'joyvo-marketplace' ) . '<input type="number" name="price" step="0.01" min="' . esc_attr( (string) $base->get_price() ) . '" required value="' . esc_attr( (string) round( (float) $base->get_price() * 1.5, 2 ) ) . '" /></label></div>';
			echo '<label>' . esc_html__( 'Description', 'joyvo-marketplace' ) . '<textarea name="description" rows="3"></textarea></label><button class="jvmk-btn" type="submit">' . esc_html__( 'Sell this design', 'joyvo-marketplace' ) . '</button></form></div>';
		}
		if ( ! $any ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'No designs in your cart yet.', 'joyvo-marketplace' ) . '</p>';
		}
	}

	/**
	 * Turn a design into the seller's product.
	 */
	public static function handle_list() {
		$vid = JVMK_Dashboard::guard( 'design_list' );
		$base = wc_get_product( absint( $_POST['base'] ?? 0 ) );
		if ( ! self::available() || ! $base || 'yes' !== get_post_meta( $base->get_id(), '_joyvo_designer_enabled', true ) ) {
			JVMK_Dashboard::back( 'designs', '', __( 'That product cannot carry a design.', 'joyvo-marketplace' ) );
		}
		$v = joyvo_designer_verify_design( sanitize_text_field( wp_unslash( $_POST['design_id'] ?? '' ) ) ); // the browser's word proves nothing
		if ( empty( $v['ok'] ) ) {
			JVMK_Dashboard::back( 'designs', '', __( 'We could not find that design - make it again and add it to your cart.', 'joyvo-marketplace' ) );
		}
		$price = (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['price'] ?? '0' ) ) );
		$floor = (float) $base->get_price();
		if ( $price < $floor ) {
			/* translators: %s: the store's price */
			JVMK_Dashboard::back( 'designs', '', sprintf( __( 'Set at least %s - that is the store\'s price for this product.', 'joyvo-marketplace' ), wp_strip_all_tags( wc_price( $floor ) ) ) );
		}
		$p = new WC_Product_Simple();
		$p->set_name( sanitize_text_field( wp_unslash( $_POST['name'] ?? $base->get_name() ) ) );
		$p->set_regular_price( (string) $price );
		$p->set_description( wp_kses_post( wp_unslash( $_POST['description'] ?? '' ) ) );
		$p->set_virtual( $base->is_virtual() );
		$p->set_status( JVMK_Settings::get( 'review_products' ) || ! JVMK_Vendor::is_active( $vid ) ? 'pending' : 'publish' );
		$id = $p->save();
		wp_update_post( array( 'ID' => $id, 'post_author' => $vid ) );
		update_post_meta(
			$id,
			'_jvmk_design',
			array(
				'design_id'  => sanitize_text_field( wp_unslash( $_POST['design_id'] ) ),
				'preview'    => esc_url_raw( (string) ( $v['preview'] ?? '' ) ),
				'print_file' => esc_url_raw( (string) ( $v['print_file'] ?? '' ) ),
				'base'       => $base->get_id(),
				'facts'      => is_array( $v['facts'] ?? null ) ? $v['facts'] : array(),
			)
		);
		// the store's own design fees apply to the seller's listing exactly as to any customer's design
		foreach ( array( '_jd_area_fee', '_jd_ink_setup' ) as $fee ) {
			update_post_meta( $id, $fee, get_post_meta( $base->get_id(), $fee, true ) );
		}
		if ( ! empty( $v['preview'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$att = media_sideload_image( esc_url_raw( $v['preview'] ), $id, '', 'id' );
			if ( ! is_wp_error( $att ) ) {
				set_post_thumbnail( $id, (int) $att );
			}
		}
		JVMK_Dashboard::back( 'designs', 'saved' );
	}
}
