<?php
/**
 * Featured image meta box markup.
 *
 * @var int $post_id  Set by featured_image_meta_box_callback().
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<p><?php esc_html_e( 'Generate featured image based on product details.', 'ai-content-generator-for-woocommerce' ); ?></p>

<button type="button" class="button button-primary wtofe-ai-action" id="generate-product-image" data-post-id="<?php echo absint( $post_id ); ?>">
    <?php esc_html_e( 'Generate Featured Image', 'ai-content-generator-for-woocommerce' ); ?>
</button>

<div id="featured-image-generation-status" class="generation-status" style="display: none;"></div>

<div id="featured-image-preview-container" class="image-preview-container" style="margin-top: 10px; display: none;">
    <div id="featured-image-grid" class="image-grid"></div>
    <button type="button" class="button wtofe-ai-action" id="regenerate-featured-image" style="margin-top: 15px;">
        <?php esc_html_e( 'Generate More Images', 'ai-content-generator-for-woocommerce' ); ?>
    </button>
</div>

<?php wp_nonce_field( 'wc_product_image_generator_nonce', 'wc_product_image_generator_nonce' ); ?>
