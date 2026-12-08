<?php
/**
 * Gallery image meta box markup.
 *
 * @var int $post_id  Set by gallery_image_meta_box_callback().
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<p><?php esc_html_e( 'Generate gallery images based on product details.', 'ai-content-generator-for-woocommerce' ); ?></p>

<button type="button" class="button button-primary wtofe-ai-action" id="generate-gallery-images" data-post-id="<?php echo absint( $post_id ); ?>">
    <?php esc_html_e( 'Generate Gallery Images', 'ai-content-generator-for-woocommerce' ); ?>
</button>

<div id="gallery-generation-status" class="generation-status"></div>

<div id="gallery-image-preview-container" class="image-preview-container" style="margin-top: 10px; display: none;">
    <div id="gallery-image-grid" class="image-grid" style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-bottom: 10px;"></div>
    <button type="button" class="button wtofe-ai-action" id="regenerate-gallery-images" style="margin-top: 15px;">
        <?php esc_html_e( 'Generate More Gallery Images', 'ai-content-generator-for-woocommerce' ); ?>
    </button>
</div>
