<?php
namespace PISOL\AAOT\ADMIN;

class Order_Table{

    protected static $instance = null;

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    function __construct(){
        add_filter( 'manage_edit-shop_order_columns', array($this,'columns') );
        add_filter( 'manage_woocommerce_page_wc-orders_columns', array($this,'columns') ); //hpos    

        add_action( 'manage_shop_order_posts_custom_column', array($this,'column') );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', array($this,'columnHPOS'),10, 2 ); //hpos

    }

    function columns( $columns ) {
        $columns['pisol_aaot_tags'] = __('Tags','auto-assign-order-tags-for-woocommerce');
        return $columns;
    }

    function column( $column ) {
        global $post;
        $order = wc_get_order( $post->ID );

        if(empty($order)) return;

        if ( 'pisol_aaot_tags' === $column ) {
            // Get assigned tags
            $tag_ids = $order->get_meta('_aaot_order_tags', true);
            $this->display_tags($tag_ids);
        }
    }

    function columnHPOS( $column, $order ) {
        
        if(empty($order)) return;

        if ( 'pisol_aaot_tags' === $column ) {
            // Get assigned tags
            $tag_ids = $order->get_meta('_aaot_order_tags', true);
            $this->display_tags($tag_ids);
        }
    }

    function display_tags($tag_ids){
        if(!is_array($tag_ids) || empty($tag_ids)) return;
        foreach($tag_ids as $tag_id){
            // Get the tag post
            $tag = get_post($tag_id);
            if(!$tag || $tag->post_type !== 'pisol_aaot_tags') continue;
            
            // Get tag description for tooltip
            $description = $tag->post_content;
            $description_attr = !empty($description) ? esc_attr(wp_strip_all_tags($description)) : '';
            
            // Get tag color from meta if available
            $tag_color = get_post_meta($tag_id, '_pisol_aaot_tag_color', true);
            $text_color = '#000000';
            $style = '';
            if (!empty($tag_color)) {
                $text_color = self::get_contrast_color($tag_color);
                $style = sprintf('background-color:%s; color:%s; margin-right:5px;', esc_attr($tag_color), esc_attr($text_color));
            }
            
            //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            printf(
                '<span class="pisol-aaot-tag" style="%s">%s%s</span>',
                esc_attr($style), // Custom inline style for background color
                esc_html(get_the_title($tag_id)),
                !empty($description_attr) ? ' <span class="woocommerce-help-tip" data-tip="' . esc_attr($description_attr) . '"  style="color:' . esc_attr($text_color) . '"></span>' : ''
            );
        }
    }

    static function get_contrast_color($hexColor) {
        $hexColor = ltrim($hexColor, '#');

        if (strlen($hexColor) === 3) {
            $hexColor = $hexColor[0].$hexColor[0].$hexColor[1].$hexColor[1].$hexColor[2].$hexColor[2];
        }

        $r = hexdec(substr($hexColor, 0, 2));
        $g = hexdec(substr($hexColor, 2, 2));
        $b = hexdec(substr($hexColor, 4, 2));

        // Calculate luminance
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return ($luminance > 0.5) ? '#000000' : '#FFFFFF';
    }
}