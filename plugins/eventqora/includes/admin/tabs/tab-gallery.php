<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

?>
<div id="evqra-tab-gallery" class="evqra-settings-tab evqra-gallery-tab">
    <div class="evqra-editor-intro">
        <div class="evqra-editor-intro-icon" aria-hidden="true">
            <span class="dashicons dashicons-format-gallery"></span>
        </div>
        <div>
            <h3><?php esc_html_e('Event gallery', 'eventqora'); ?></h3>
            <p><?php esc_html_e('Add images that showcase the event. Drag and arrange them in the media library, then save the event.', 'eventqora'); ?></p>
        </div>
    </div>

    <section class="evqra-editor-card evqra-gallery-card" aria-labelledby="evqra-gallery-heading">
        <div class="evqra-card-heading">
            <div>
                <span class="evqra-card-eyebrow"><?php esc_html_e('Media', 'eventqora'); ?></span>
                <h3 id="evqra-gallery-heading"><?php esc_html_e('Event images', 'eventqora'); ?></h3>
                <p><?php esc_html_e('Choose one or more images from your WordPress Media Library.', 'eventqora'); ?></p>
            </div>
            <button type="button" class="button button-primary evqra-gallery-select" id="evqra-upload-gallery">
                <span class="dashicons dashicons-images-alt2" aria-hidden="true"></span>
                <?php esc_html_e('Select images', 'eventqora'); ?>
            </button>
        </div>

        <input type="hidden" id="evqra_event_gallery" name="evqra_event_gallery" value="<?php echo esc_attr(get_post_meta($post->ID, '_evqra_event_gallery', true)); ?>" />

        <div id="evqra-gallery-preview" class="evqra-gallery-preview" aria-live="polite">
            <?php
            $evqra_gallery_value = get_post_meta($post->ID, '_evqra_event_gallery', true);
            $evqra_gallery_ids = array_filter(array_map('absint', preg_split('/\s*,\s*/', (string) $evqra_gallery_value)));
            foreach ($evqra_gallery_ids as $id) {
                if (!wp_attachment_is_image($id)) {
                    continue;
                }
                $evqra_image = wp_get_attachment_image($id, 'medium', false, ['class' => 'evqra-gallery-thumb']);
                if (!$evqra_image) {
                    continue;
                }
                echo '<div class="evqra-gallery-thumb-wrap" data-attachment-id="' . esc_attr($id) . '">';
                echo wp_kses_post($evqra_image);
                echo '<button type="button" class="evqra-gallery-remove" aria-label="' . esc_attr__('Remove image', 'eventqora') . '"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>';
                echo '</div>';
            }
            ?>
        </div>

        <?php if (!$evqra_gallery_ids) : ?>
            <div class="evqra-gallery-empty" id="evqra-gallery-empty">
                <span class="dashicons dashicons-images-alt2" aria-hidden="true"></span>
                <strong><?php esc_html_e('No images selected yet', 'eventqora'); ?></strong>
                <span><?php esc_html_e('Select images to build the event gallery.', 'eventqora'); ?></span>
            </div>
        <?php endif; ?>
    </section>
</div>
