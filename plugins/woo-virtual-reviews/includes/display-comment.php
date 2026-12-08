<?php

/**
 * Created by PhpStorm.
 * User: Administrator
 * Date: 12/11/2018
 * Time: 11:00 SA
 */

namespace WooVR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Intentional wvr_ / WVR_ / WooVR prefixes.

class Display_Comment {

	protected static $instance = null;

	/**
	 * Request-scoped paid order objects keyed by customer id.
	 *
	 * @var array<int, array>
	 */
	private $customer_orders_cache = array();

	/**
	 * Request-scoped purchase qty maps keyed by "customer_id:product_id".
	 *
	 * @var array<string, array<int, int>>
	 */
	private $purchase_qty_cache = array();

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function __construct() {
		add_filter( 'woocommerce_product_review_comment_form_args', array( $this, 'sv_add_wc_review_notes' ) );
		add_action( 'woocommerce_review_after_comment_text', array( $this, 'show_comments' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	public function enqueue_scripts() {
		if ( ! is_product() ) {
			return;
		}

		$suffix = WP_DEBUG ? '' : '.min';
		wp_enqueue_style( 'wvr-front-comment', WVR_PLUGIN_URL . 'assets/css/front-comment' . $suffix . '.css', array(), VI_WOO_VIRTUAL_REVIEWS_VERSION );

		$data = Data::instance();

		$canned_text_color       = $this->sanitize_color( $data->get_param( 'canned_text_color' ), '#000000' );
		$canned_bg_color         = $this->sanitize_color( $data->get_param( 'canned_bg_color' ), '#dddddd' );
		$canned_text_hover_color = $this->sanitize_color( $data->get_param( 'canned_text_hover_color' ), '#ffffff' );
		$canned_hover_color      = $this->sanitize_color( $data->get_param( 'canned_hover_color' ), '#ff0000' );
		$purchased_text_color    = $this->sanitize_color( $data->get_param( 'purchased_text_color' ), '#000000' );
		$purchased_bg_color      = $this->sanitize_color( $data->get_param( 'purchased_bg_color' ), '#eeeeee' );
		$purchased_icon_color    = $this->sanitize_color( $data->get_param( 'purchased_icon_color' ), '#000000' );
		$purchased_label_icon    = $data->get_param( 'purchased_label_icon' );
		$allowed_icons           = array_keys( Data::get_icons() );

		if ( ! in_array( $purchased_label_icon, $allowed_icons, true ) ) {
			$purchased_label_icon = 'e900';
		}

		$custom_css = $data->get_param( 'custom_css' );
		if ( is_array( $custom_css ) ) {
			$custom_css = implode( '', $custom_css );
		}
		$custom_css = wp_strip_all_tags( (string) $custom_css );

		$custom_css .= ".wvr-customer-pick .wvr-select-sample-cmt{color: {$canned_text_color}; background-color:{$canned_bg_color};}";
		$custom_css .= ".wvr-customer-pick .wvr-select-sample-cmt:hover{color: {$canned_text_hover_color}; background-color:{$canned_hover_color};}";
		$custom_css .= ".wvr-product-purchased{color: {$purchased_text_color}; background-color:{$purchased_bg_color};}";
		$custom_css .= ".wvr-icon-purchased{color: {$purchased_icon_color};}";
		if ( 'no_icon' !== $purchased_label_icon && '' !== $purchased_label_icon ) {
			$custom_css .= '.wvr-icon-purchased:before{content:"\\' . $purchased_label_icon . '"; margin-right:5px}';
		}

		wp_add_inline_style( 'wvr-front-comment', $custom_css );

		wp_enqueue_script( 'wvr-front-script', WVR_PLUGIN_URL . 'assets/js/front-script' . $suffix . '.js', array( 'jquery' ), VI_WOO_VIRTUAL_REVIEWS_VERSION, true );
		wp_localize_script(
			'wvr-front-script',
			'wvrFrontParams',
			array(
				'auto_rating'   => Data::is_enabled( $data->get_param( 'auto_rating' ) ) ? '1' : '',
				'first_comment' => (string) $data->get_param( 'auto_fill_review' ),
			)
		);
	}

	public function sv_add_wc_review_notes( $review_form ) {
		$data                 = Data::instance();
		$sample_cmts          = $data->get_param( 'cmt_frontend' );
		$show_canned          = Data::is_enabled( $data->get_param( 'show_canned' ) );
		$canned_style_desktop = $data->get_param( 'canned_style_desktop' );
		$canned_style_mobile  = $data->get_param( 'canned_style_mobile' );

		if ( is_array( $sample_cmts ) && isset( $sample_cmts['default'] ) ) {
			$sample_cmts = $sample_cmts['default'];
		}
		if ( ! is_array( $sample_cmts ) ) {
			$sample_cmts = array();
		}

		if ( ! $show_canned || empty( $sample_cmts ) ) {
			return $review_form;
		}

		$review_form['comment_notes_after'] = $review_form['comment_notes_after'] ?? '';
		$review_form['comment_notes_after'] .= $this->render_canned_block( $sample_cmts, $canned_style_desktop, 'wvr-desktop-style' );
		$review_form['comment_notes_after'] .= $this->render_canned_block( $sample_cmts, $canned_style_mobile, 'wvr-mobile-style' );

		return $review_form;
	}

	public function show_comments( $comment ) {
		if ( ! is_object( $comment ) || 'review' !== $comment->comment_type ) {
			return;
		}

		if ( ! Data::is_enabled( Data::instance()->get_param( 'show_purchased_label' ) ) ) {
			return;
		}

		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$comment_author_id = (int) $comment->user_id;
		$string            = '';

		if ( $comment_author_id > 0 ) {
			$string = $this->build_logged_in_purchased_label( $comment_author_id, $product );
		} else {
			$string = $this->build_guest_purchased_label( $comment, $product );
		}

		if ( $string ) {
			?>
            <div class="wvr-comments-group">
                <i class="wvr-icon-purchased wvr-purchased-format"> </i>
				<?php echo wp_kses( $string, array( 'span' => array( 'class' => true ) ) ); ?>
            </div>
			<?php
		}
	}

	/**
	 * Guest / virtual review label: no order queries.
	 *
	 * @param object      $comment Comment object.
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function build_guest_purchased_label( $comment, $product ) {
		$string = '';

		if ( $product->is_type( 'variable' ) ) {
			$var_id = get_comment_meta( (int) $comment->comment_ID, 'wvr_variation', true );
			if ( is_numeric( $var_id ) ) {
				$var = wc_get_product( $var_id );
				if ( $var instanceof \WC_Product_Variation ) {
					$attrs = wc_get_formatted_variation( $var->get_variation_attributes(), true );
					$attrs = apply_filters( 'wvr_variation_label', $attrs, $var );
					$attrs = apply_filters( 'wvr-variation-label', $attrs, $var );
					if ( $attrs ) {
						$string .= '<span class="wvr-product-purchased">' . esc_html( $attrs . ' x 1' ) . '</span>';
					}
				}
			}
		} else {
			$string .= '<span class="wvr-product-purchased"> ' . esc_html__( '1 product', 'woo-virtual-reviews' ) . '</span>';
		}

		return $string;
	}

	/**
	 * Logged-in purchased label using bounded, cached lookups.
	 *
	 * @param int         $customer_id Customer user id.
	 * @param \WC_Product $product     Product.
	 * @return string
	 */
	private function build_logged_in_purchased_label( $customer_id, $product ) {
		$result = $this->get_purchased_quantities( $customer_id, $product );
		if ( empty( $result ) ) {
			return '';
		}

		$string = '';

		if ( $product->is_type( 'variable' ) ) {
			$rendered = false;
			foreach ( $result as $var_id => $qty ) {
				$var = wc_get_product( (int) $var_id );
				if ( ! $var instanceof \WC_Product_Variation ) {
					continue;
				}
				$attrs = wc_get_formatted_variation( $var->get_variation_attributes(), true );
				$attrs = apply_filters( 'wvr_variation_label', $attrs, $var );
				$attrs = apply_filters( 'wvr-variation-label', $attrs, $var );
				$qty   = absint( $qty );
				if ( empty( $attrs ) ) {
					$unit    = $qty > 1 ? __( 'products', 'woo-virtual-reviews' ) : __( 'product', 'woo-virtual-reviews' );
					$string .= '<span class="wvr-product-purchased">' . esc_html( $qty . ' ' . $unit ) . '</span>';
				} else {
					$string .= '<span class="wvr-product-purchased">' . esc_html( $attrs . ' x ' . $qty ) . '</span>';
				}
				$rendered = true;
			}
			if ( ! $rendered ) {
				$qty    = absint( array_sum( $result ) );
				$qty    = $qty > 0 ? $qty : 1;
				$unit   = $qty > 1 ? __( 'products', 'woo-virtual-reviews' ) : __( 'product', 'woo-virtual-reviews' );
				$string = '<span class="wvr-product-purchased">' . esc_html( $qty . ' ' . $unit ) . '</span>';
			}
		} else {
			foreach ( $result as $qty ) {
				$qty    = absint( $qty );
				$unit   = $qty > 1 ? __( 'products', 'woo-virtual-reviews' ) : __( 'product', 'woo-virtual-reviews' );
				$string .= '<span class="wvr-product-purchased">' . esc_html( $qty . ' ' . $unit ) . '</span>';
			}
		}

		return $string;
	}

	/**
	 * Aggregated purchased quantities for a customer + product (request-cached).
	 *
	 * @param int         $customer_id Customer user id.
	 * @param \WC_Product $product     Product.
	 * @return array<int, int> Map of product or variation id => quantity.
	 */
	private function get_purchased_quantities( $customer_id, $product ) {
		$product_id = (int) $product->get_id();
		$cache_key  = $customer_id . ':' . $product_id;

		if ( isset( $this->purchase_qty_cache[ $cache_key ] ) ) {
			return $this->purchase_qty_cache[ $cache_key ];
		}

		$email = '';
		$user  = get_userdata( $customer_id );
		if ( $user && ! empty( $user->user_email ) ) {
			$email = $user->user_email;
		}

		if ( ! wc_customer_bought_product( $email, $customer_id, $product_id ) ) {
			$this->purchase_qty_cache[ $cache_key ] = array();

			return array();
		}

		$orders = $this->get_bounded_customer_orders( $customer_id );
		$result = array();

		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof \WC_Order_Item_Product ) {
					continue;
				}
				if ( $product_id !== (int) $item->get_product_id() ) {
					continue;
				}
				if ( $product->is_type( 'variable' ) && $item->get_variation_id() ) {
					$var_id = (int) $item->get_variation_id();
					if ( ! isset( $result[ $var_id ] ) ) {
						$result[ $var_id ] = 0;
					}
					$result[ $var_id ] += (int) $item->get_quantity();
				} else {
					$pid = (int) $item->get_product_id();
					if ( ! isset( $result[ $pid ] ) ) {
						$result[ $pid ] = 0;
					}
					$result[ $pid ] += (int) $item->get_quantity();
				}
			}
		}

		// Bought (lookup table) but outside the recent order window: simple fallback.
		if ( empty( $result ) ) {
			$result[ $product_id ] = 1;
		}

		$this->purchase_qty_cache[ $cache_key ] = $result;

		return $result;
	}

	/**
	 * Recent paid orders for a customer (bounded, request-cached).
	 *
	 * @param int $customer_id Customer user id.
	 * @return array
	 */
	private function get_bounded_customer_orders( $customer_id ) {
		if ( isset( $this->customer_orders_cache[ $customer_id ] ) ) {
			return $this->customer_orders_cache[ $customer_id ];
		}

		$orders = wc_get_orders(
			array(
				'limit'       => 30,
				'customer_id' => $customer_id,
				'status'      => array_keys( wc_get_is_paid_statuses() ),
				'return'      => 'objects',
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);

		if ( ! is_array( $orders ) ) {
			$orders = array();
		}

		$this->customer_orders_cache[ $customer_id ] = $orders;

		return $orders;
	}

	private function render_canned_block( $sample_cmts, $style, $wrapper_class ) {
		$html = '';

		if ( 'slide' === $style ) {
			$items = '';
			foreach ( $sample_cmts as $sample_cmt ) {
				if ( ! is_scalar( $sample_cmt ) ) {
					continue;
				}
				$sample_cmt = stripslashes( (string) $sample_cmt );
				$items     .= '<span class="wvr-select-sample-cmt" data-value="' . esc_attr( $sample_cmt ) . '">' . esc_html( $sample_cmt ) . '</span>';
			}
			$html .= '<div class="wvr-customer-sample-cmt ' . esc_attr( $wrapper_class ) . '">';
			$html .= '<div style="display: flex"><div class="wvr-customer-pick">' . $items . '</div>';
			$html .= '<span class="wvr-clear-comment wvr-icon-bin"></span></div></div>';
		} elseif ( 'select' === $style ) {
			$items = '';
			foreach ( $sample_cmts as $sample_cmt ) {
				if ( ! is_scalar( $sample_cmt ) ) {
					continue;
				}
				$sample_cmt = stripslashes( (string) $sample_cmt );
				$items     .= '<option value="' . esc_attr( $sample_cmt ) . '">' . esc_html( $sample_cmt ) . '</option>';
			}
			$html .= '<div class="wvr-customer-sample-cmt ' . esc_attr( $wrapper_class ) . '">';
			$html .= '<div style="display: flex"><select class="wvr-customer-select"><option value="">' . esc_html__( 'Sample comments', 'woo-virtual-reviews' ) . '</option>' . $items . '</select>';
			$html .= '<span class="wvr-clear-comment wvr-icon-bin"></span></div></div>';
		}

		return $html;
	}

	private function sanitize_color( $color, $default ) {
		$color = sanitize_hex_color( is_string( $color ) ? $color : '' );

		return $color ? $color : $default;
	}
}
