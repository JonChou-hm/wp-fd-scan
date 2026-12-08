<?php
defined('ABSPATH') || exit;
/**
 * @var array $items_tpl  Resolved items
 * @var array $config
 * @var int   $gallery_id
 * @var bool  $schema_enabled
 */
// wp_unique_id() restarts per request — a REST-rendered fragment injected
// into a page can repeat an id already in the DOM, breaking the lightbox
// '#id' selector. Salt REST renders so injected markup never collides.
$gawpg_wrapper_id = 'gawpg-' . absint($gallery_id) . '-' . wp_unique_id();
if (defined('REST_REQUEST') && REST_REQUEST) {
    $gawpg_wrapper_id .= '-r' . wp_rand(1000, 9999);
}
// Optional per-breakpoint column overrides (0 = keep stylesheet defaults).
$gawpg_cols_vars = '--gawpg-cols: ' . absint($config['columns']) . ';';
if (!empty($config['columns_tablet'])) {
    $gawpg_cols_vars .= ' --gawpg-cols-tablet: ' . absint($config['columns_tablet']) . ';';
}
if (!empty($config['columns_mobile'])) {
    $gawpg_cols_vars .= ' --gawpg-cols-mobile: ' . absint($config['columns_mobile']) . ';';
}
?>
<div
    id="<?php echo esc_attr($gawpg_wrapper_id); ?>"
    class="gawpg-wrapper gawpg-layout-grid gawpg-hover-<?php echo esc_attr($config['hover']); ?>"
    style="<?php echo esc_attr($gawpg_cols_vars); ?> --gawpg-gap: <?php echo absint($config['gap']); ?>px;"
    data-gallery-id="<?php echo esc_attr($gallery_id); ?>"
    data-lightbox="<?php echo $config['lightbox'] ? '1' : '0'; ?>"
    <?php if ($schema_enabled): ?>itemscope itemtype="https://schema.org/ImageGallery"<?php endif; ?>
>
    <?php foreach ($items_tpl as $gawpg_item): ?>
        <?php if ($gawpg_item['kind'] === 'image'): ?>
            <figure class="gawpg-item gawpg-item--image"
                    style="aspect-ratio: <?php echo esc_attr(\GrowthAIWPGallery\API\Image_Helper::aspect_ratio_css($config['aspect'], $gawpg_item['width'], $gawpg_item['height'])); ?>"
                    <?php if ($schema_enabled): ?>itemprop="associatedMedia" itemscope itemtype="https://schema.org/ImageObject"<?php endif; ?>>
                <?php
                // PhotoSwipe (children:'a') reads the pswp data from the
                // ANCHOR, not the figure — on the figure the lightbox sees
                // 0×0 and stretches the image to the viewport. The lightbox
                // opens the FULL-size original (full_*) so a large image
                // fills the screen; the grid <img> stays on the smaller size.
                $gawpg_full_src = $gawpg_item['full_src'] ?? $gawpg_item['src'];
                $gawpg_full_w   = $gawpg_item['full_width'] ?? $gawpg_item['width'];
                $gawpg_full_h   = $gawpg_item['full_height'] ?? $gawpg_item['height'];
                $gawpg_full_ss  = $gawpg_item['full_srcset'] ?? ($gawpg_item['srcset'] ?? '');
                // data-gawpg-thumb: the thumbnail URL for the lightbox strip
                // and album slideshow. Lazy-load plugins (WP Rocket, LiteSpeed…)
                // swap the <img> src for a placeholder until it scrolls into
                // view — the album's hidden galleries never do — so JS must
                // not read the thumbnail from the <img>.
                ?>
                <a href="<?php echo esc_url($gawpg_full_src); ?>"
                   data-gawpg-thumb="<?php echo esc_url($gawpg_item['src']); ?>"
                   data-pswp-src="<?php echo esc_url($gawpg_full_src); ?>"
                   <?php if ($gawpg_full_ss): ?>data-pswp-srcset="<?php echo esc_attr($gawpg_full_ss); ?>"<?php endif; ?>
                   data-pswp-width="<?php echo absint($gawpg_full_w); ?>"
                   data-pswp-height="<?php echo absint($gawpg_full_h); ?>"
                   <?php if ($schema_enabled): ?>itemprop="contentUrl"<?php endif; ?>>
                    <img
                        src="<?php echo esc_url($gawpg_item['src']); ?>"
                        srcset="<?php echo esc_attr($gawpg_item['srcset']); ?>"
                        sizes="<?php echo esc_attr($gawpg_item['sizes']); ?>"
                        alt="<?php echo esc_attr($gawpg_item['alt']); ?>"
                        loading="lazy" decoding="async"
                        width="<?php echo absint($gawpg_item['width']); ?>"
                        height="<?php echo absint($gawpg_item['height']); ?>"
                    >
                </a>
                <?php if ($gawpg_item['caption']): ?>
                    <figcaption class="gawpg-caption" <?php if ($schema_enabled): ?>itemprop="caption"<?php endif; ?>>
                        <?php echo esc_html($gawpg_item['caption']); ?>
                    </figcaption>
                <?php endif; ?>
            </figure>
        <?php elseif ($gawpg_item['kind'] === 'youtube'): ?>
            <figure class="gawpg-item gawpg-item--video gawpg-item--youtube"
                    style="aspect-ratio: 16/9"
                    data-pswp-video="youtube"
                    data-pswp-embed="<?php echo esc_url($gawpg_item['embed']); ?>">
                <a href="<?php echo esc_url($gawpg_item['embed']); ?>" target="_blank" rel="noopener"
                   data-gawpg-thumb="<?php echo esc_url($gawpg_item['thumb']); ?>">
                    <img src="<?php echo esc_url($gawpg_item['thumb']); ?>"
                         alt="<?php echo esc_attr($gawpg_item['alt']); ?>"
                         loading="lazy" decoding="async">
                    <span class="gawpg-play" aria-hidden="true">&#9654;</span>
                </a>
                <?php if ($gawpg_item['caption']): ?>
                    <figcaption class="gawpg-caption"><?php echo esc_html($gawpg_item['caption']); ?></figcaption>
                <?php endif; ?>
            </figure>
        <?php else: ?>
            <?php
            // Pro extension point: lets Pro render vimeo/selfhosted/iframe
            // items in the same grid layout. Filter must echo (or return via
            // string) the full <figure> markup, fully escaped.
            $gawpg_pro_html = apply_filters('gawpg_render_item', '', $gawpg_item, $config, $schema_enabled);
            if ($gawpg_pro_html) {
                echo wp_kses((string) $gawpg_pro_html, \GrowthAIWPGallery\Utils\kses_gallery_allowed_html());
            }
            ?>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
