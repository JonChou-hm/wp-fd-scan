<?php 

namespace PISOL\AAOT\FRONT;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class Product_Tag {
    protected static $instance = null;

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        // Only hook if option is enabled
        
            add_action( 'woocommerce_order_item_meta_end', array( $this, 'add_product_tags' ), 10, 3 );
        
    }

    /**
     * Add product tags below each product line in order emails
     *
     * @param int $item_id
     * @param \WC_Order_Item_Product $item
     * @param \WC_Order $order
     */
    public function add_product_tags( $item_id, $item, $order ) {
        // Check if we are in email or success page context
        $show_in_email   = get_option( 'pisol_aaot_product_tag_in_email', '0' ) === '1';
        $show_in_success = get_option( 'pisol_aaot_product_tag_in_success', '0' ) === '1';

        $is_email = did_action( 'woocommerce_email_header' ) > 0;
        $is_success = ( is_wc_endpoint_url( 'order-received' ) || ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT ) );

        // Only show if the relevant setting is enabled for the current context
        if ( ( $is_email && ! $show_in_email ) || ( $is_success && ! $show_in_success ) ) {
            return;
        }
        // If neither context matches, don't show
        if ( ! $is_email && ! $is_success ) {
            return;
        }

        $product = $item->get_product();
        if ( ! $product ) {
            return;
        }

        $tags_html = $this->get_product_tags_html( $product->get_id() );
        if ( $tags_html ) {
            //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $tags_html;
        }
    }

    /**
     * Get product tags as HTML badges with links
     *
     * @param int $product_id
     * @return string
     */
    public function get_product_tags_html( $product_id ) {
        $tags = get_the_terms( $product_id, 'product_tag' );
        if ( empty( $tags ) || is_wp_error( $tags ) ) {
            return '';
        }

        $badges = array();
        foreach ( $tags as $tag ) {
            $tag_link = get_term_link( $tag );
            if ( is_wp_error( $tag_link ) ) {
                continue;
            }
            $badges[] = apply_filters('pisol_aaot_product_tag', '<a href="' . esc_url( $tag_link ) . '" style="display:inline-block;background:#f1f1f1;color:#333;border-radius:3px;padding:2px 7px;margin:0 2px 2px 0;font-size:11px;text-decoration:none;line-height:1;" target="_blank">' . esc_html( $tag->name ) . '</a>', $tag, $product_id );
        }
        if ( empty( $badges ) ) {
            return '';
        }
        return '<div class="pisol-aaot-product-tags" style="margin-top:4px;font-size:12px;color:#888;"><strong>' . esc_html__( 'Tags:', 'auto-assign-order-tags-for-woocommerce' ) . '</strong> ' . implode( ' ', $badges ) . '</div>';
    }
}
