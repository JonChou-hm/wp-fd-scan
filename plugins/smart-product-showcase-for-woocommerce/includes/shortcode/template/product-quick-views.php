<?php if ( $pic_smartwoo_quickview_hide == '1' && $product->is_in_stock() && class_exists( 'YITH_WCQV' ) ): ?>
    <!-- Style 1: YITH Quick View -->
    <li>
        <a href="#" class="quick_view button yith-wcqv-button" data-product_id="<?php echo esc_attr( get_the_ID() ); ?>">
            <i class="fa fa-search"></i>
        </a>
    </li>
<?php endif; ?>