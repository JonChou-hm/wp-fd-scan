<?php
// no direct access
defined('ABSPATH') || die();

/** @var array $params */
/** @var int $post_id */
/** @var LSD_Element_Gallery $this */

$width = $params['width'] ?? 1920;
$height = $params['height'] ?? 500;
$link_method = isset($params['link_method']) && trim($params['link_method']) ? $params['link_method'] : 'normal';
$lightbox = !isset($params['lightbox']) || $params['lightbox'];
$autoplay = !isset($params['autoplay']) || $params['autoplay'];
$auto_height = !isset($params['auto_height']) || $params['auto_height'];
$loop = isset($params['loop']) && $params['loop'];
$thumbnail_status = $params['thumbnail_status'] ?? 'image';
$navigation_method = $params['navigation_method'] ?? 'dots';
$include_thumbnail = $params['include_thumbnail'] ?? false;
$image_limit = $params['image_limit'] ?? 4;
$image_fit = $params['image_fit'] ?? 'cover';
$image_height = $params['image_height'] ?? '300';
$native_image_styles = !empty($params['native_image_styles']);
$native_image_height = $native_image_styles || !empty($params['native_image_height']);
$native_image_fit = $native_image_styles || !empty($params['native_image_fit']);
$image_styles = [];
if (!$native_image_fit) $image_styles[] = 'object-fit: ' . esc_attr($image_fit);
if (!$native_image_height)
{
    $image_styles[] = 'max-height: ' . esc_attr($image_height) . 'px';
    $image_styles[] = 'min-height: ' . esc_attr($image_height) . 'px';
}
$image_style = $image_styles ? ' style="' . implode('; ', $image_styles) . ';"' : '';
$image_itemprop = LSD_Schema::suppressing_markup() ? '' : ' itemprop="https://schema.org/image"';

$gallery = $this->get_gallery($post_id, $include_thumbnail);
$featured_image_id = get_post_thumbnail_id($post_id);

// There is no Gallery!
if (!count($gallery)) return '';
?>
<div class="lsd-gallery-linear" <?php echo lsd_schema()->scope()->type('https://schema.org/ImageGallery'); ?>>
    <?php
        $count = 0;
        foreach ($gallery as $index => $id)
        {
            if ($count >= $image_limit) break;

            $thumb = wp_get_attachment_image_src($id, [$width, $height]);
            $full = wp_get_attachment_image_src($id, 'full');

            if (!$thumb || !$full) continue;

            $item_width = 100 / $image_limit;
            $count++;
            $alt = LSD_Entity_Listing::image_alt($post_id, $id, $include_thumbnail && $index === 0 && (int) $id === (int) $featured_image_id);
            ?>
            <div class="lsd-gallery-grid-item" style="width: <?php echo esc_attr($item_width); ?>%;">
                <img<?php echo $image_style; ?> alt="<?php echo esc_attr($alt); ?>" src="<?php echo esc_url($thumb[0]); ?>" width="<?php echo esc_attr($width); ?>" height="<?php echo esc_attr($height); ?>"<?php echo $image_itemprop; ?>>
            </div>
            <?php
        }
    ?>

    <button class="lsd-all-photos-button" type="button" data-modal-id="<?php echo esc_attr($params['modal_id']); ?>">
        <?php printf(
            /* translators: %d: Total number of gallery photos. */
            esc_html__('See all %d photos', 'listdom'),
            count($gallery)
        ); ?>
    </button>

    <div id="<?php echo esc_attr($params['modal_id']); ?>" class="lsd-gallery-modal">
        <div class="lsd-gallery-modal-wrapper">
            <div class="lsd-gallery-modal-top-bar">
                <h3><?php echo sprintf(
                    /* translators: %s: Listing title. */
                    esc_html__('Photos for %s', 'listdom'),
                    get_the_title($post_id)
                ); ?></h3>
                <span class="lsd-gallery-modal-close">&times;</span>
            </div>
            <div class="lsd-gallery-modal-content">
                <div class="lsd-gallery-modal-images lsd-image-lightbox">
                    <?php foreach ($gallery as $index => $id): ?>
                        <?php
                            $thumb = wp_get_attachment_image_src($id, [$width, $height]);
                            $full = wp_get_attachment_image_src($id, 'full');
                            if (!$full) continue;
                            $alt = LSD_Entity_Listing::image_alt($post_id, $id, $include_thumbnail && $index === 0 && (int) $id === (int) $featured_image_id);
                        ?>
                        <div class="lsd-gallery-item">
                            <?php if ($lightbox): echo '<a href="' . esc_url($full[0]) . '"><img alt="' . esc_attr($alt) . '" src="' . esc_url($thumb[0]) . '" width="' . esc_attr($width) . '" height="' . esc_attr($height) . '"' . $image_itemprop . '></a>'; ?>
                            <?php else: echo '<img alt="' . esc_attr($alt) . '" src="' . esc_url($thumb[0]) . '" width="' . esc_attr($width) . '" height="' . esc_attr($height) . '"' . $image_itemprop . '>'; ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

</div>
