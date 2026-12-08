<?php
/**
 * Product card template for quiz results.
 *
 * @var WC_Product $_product
 * @var int $quiz_id
 * @var array $settings
 */
defined( 'ABSPATH' ) || exit;

// Set up global $product so WooCommerce hooks and third-party plugins can access it
global $product;
$original_product = $product;
$product          = $_product;
$product_id       = $product->get_id();
$product_price    = $product->get_price() ? (float) $product->get_price() : 0;

$link_target   = $settings['link_target'] ?? 'self';
$is_quick_view = ( $link_target === 'quick_view' && function_exists( 'woosq_init' ) );
$is_blank      = ( $link_target === 'blank' );
$link_class    = $is_quick_view ? 'woosq-link' : '';
$ref_nonce   = wp_create_nonce( 'wpcsq_ref_' . $quiz_id . '_' . $product_id );
$product_url = add_query_arg( [
    'wpcsq_ref'   => $quiz_id,
    'wpcsq_nonce' => $ref_nonce,
], $product->get_permalink() );
?>
    <div class="wpcsq-product-card" data-product-id="<?php echo esc_attr( $product_id ); ?>"
         data-name="<?php echo esc_attr( $product->get_name() ); ?>"
         data-price="<?php echo esc_attr( $product_price ); ?>">
        <div class="wpcsq-product-image">
            <a href="<?php echo esc_url( $product_url ); ?>"
               class="<?php echo esc_attr( $link_class ); ?>"<?php if ( $is_blank ) : ?> target="_blank" rel="noopener noreferrer"<?php endif; ?><?php if ( $is_quick_view ) : ?> data-id="<?php echo esc_attr( $product_id ); ?>"<?php endif; ?>>
                <?php echo wp_kses_post( $product->get_image( 'woocommerce_thumbnail' ) ); ?>
            </a>
            <?php if ( $product->is_on_sale() ) : ?>
                <span class="wpcsq-badge wpcsq-badge-sale"><?php esc_html_e( 'Sale', 'wpc-shop-quiz' ); ?></span>
            <?php endif; ?>
        </div>
        <div class="wpcsq-product-info">
            <h4 class="wpcsq-product-title">
                <a href="<?php echo esc_url( $product_url ); ?>"
                   class="<?php echo esc_attr( $link_class ); ?>"<?php if ( $is_blank ) : ?> target="_blank" rel="noopener noreferrer"<?php endif; ?><?php if ( $is_quick_view ) : ?> data-id="<?php echo esc_attr( $product_id ); ?>"<?php endif; ?>>
                    <?php echo esc_html( $product->get_name() ); ?>
                </a>
            </h4>
            <div class="wpcsq-product-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
            <?php if ( $product->get_average_rating() > 0 ) : ?>
                <div class="wpcsq-product-rating">
                    <?php echo wp_kses_post( wc_get_rating_html( $product->get_average_rating(), $product->get_review_count() ) ); ?>
                </div>
            <?php endif; ?>
            <div class="wpcsq-product-actions">
                <?php
                // Add to cart button
                if ( ( $settings['show_add_to_cart'] ?? 'yes' ) === 'yes' ) {
                    $btn_class = implode( ' ', array_filter( [
                            'button',
                            'product_type_' . $product->get_type(),
                            $product->is_purchasable() && $product->is_in_stock() ? 'add_to_cart_button' : '',
                            $product->supports( 'ajax_add_to_cart' ) && $product->is_purchasable() && $product->is_in_stock() ? 'ajax_add_to_cart' : '',
                            'wpcsq-add-to-cart'
                    ] ) );
                    do_action( 'wpcsq_before_add_to_cart_button', $product );

                    // Append quiz ref to add-to-cart URL (e.g. "Select options" link for variable products)
                    $url_filter = function ( $url ) use ( $quiz_id, $ref_nonce ) {
                        return add_query_arg( [
                            'wpcsq_ref'   => $quiz_id,
                            'wpcsq_nonce' => $ref_nonce,
                        ], $url );
                    };
                    // Inject quiz_id and nonce as data attributes for AJAX add-to-cart
                    $cart_nonce  = wp_create_nonce( 'wpcsq_add_to_cart' );
                    $args_filter = function ( $args ) use ( $quiz_id, $cart_nonce ) {
                        $args['attributes']['data-wpcsq_quiz_id'] = $quiz_id;
                        $args['attributes']['data-wpcsq_nonce']   = $cart_nonce;

                        return $args;
                    };
                    add_filter( 'woocommerce_product_add_to_cart_url', $url_filter );
                    add_filter( 'woocommerce_loop_add_to_cart_args', $args_filter );
                    woocommerce_template_loop_add_to_cart( [ 'class' => $btn_class ] );
                    remove_filter( 'woocommerce_product_add_to_cart_url', $url_filter );
                    remove_filter( 'woocommerce_loop_add_to_cart_args', $args_filter );

                    do_action( 'wpcsq_after_add_to_cart_button', $product );
                }
                ?>
            </div>
        </div>
    </div>
<?php $product = $original_product; ?>