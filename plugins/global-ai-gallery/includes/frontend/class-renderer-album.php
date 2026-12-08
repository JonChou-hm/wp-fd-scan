<?php
namespace GrowthAIWPGallery\Frontend;

use GrowthAIWPGallery\API\Image_Helper;
use GrowthAIWPGallery\API\Video_Resolver;
use GrowthAIWPGallery\Admin\Album_Meta_Box;
use GrowthAIWPGallery\Admin\Gallery_Meta_Box;

defined('ABSPATH') || exit;

/**
 * Album card grid renderer.
 *
 * Free renders one card style ("minimal"), pre-renders each gallery's HTML
 * hidden in the DOM, and clicking a card opens the PhotoSwipe lightbox on
 * the pre-rendered DOM.
 *
 * The card style is data-driven: the wrapper carries a
 * `gawpg-album-style-<style>` class taken from $config['card_style'], and
 * the list of selectable styles is the `gawpg_album_card_styles` filter
 * (Free offers only 'minimal'). A separate Pro add-on hooks
 * 'gawpg_render_album_layout' to provide the additional structural card
 * styles (hover-reveal, side-by-side, slide-up), four click modes, and
 * animations — none of that markup ships in Free.
 */
final class Renderer_Album {

    /**
     * columns_tablet / columns_mobile: 0 means "not set" — the stylesheet
     * keeps its default breakpoint behavior (2 columns ≤768px, 1 ≤480px).
     *
     * @return array{columns:int,columns_tablet:int,columns_mobile:int,aspect:string,show_title:bool,show_count:bool,gap:int}
     */
    public static function defaults(): array {
        return [
            'columns'        => 2,
            'columns_tablet' => 0,
            'columns_mobile' => 0,
            'aspect'     => '4:3',
            'show_title' => true,
            'show_count' => true,
            'gap'        => 16,
            // Free always opens cards via the PhotoSwipe lightbox.
            // Pro overrides this through the gawpg_render_album_layout filter
            // to support inline / page / modal modes.
            'click_mode' => 'lightbox',
            // Free only ships the 'minimal' card style; Pro extends the
            // gawpg_album_card_styles whitelist and renders the rest.
            'card_style' => 'minimal',
        ];
    }

    /**
     * Returns pre-escaped HTML. Caller may echo directly.
     */
    public static function render(int $album_id, array $config = []): string {
        $config = array_merge(self::defaults(), $config);
        $entries = (array) get_post_meta($album_id, Album_Meta_Box::META_KEY, true);
        if (empty($entries)) return '';

        // Pro override (4 styles + 4 click modes + animations).
        $pro_html = apply_filters('gawpg_render_album_layout', null, $album_id, $entries, $config);
        if ($pro_html !== null) {
            Asset_Loader::mark_needed();
            return wp_kses((string) $pro_html, \GrowthAIWPGallery\Utils\kses_gallery_allowed_html());
        }

        Asset_Loader::mark_needed();

        $wrapper_id = 'gawpg-album-' . absint($album_id) . '-' . wp_unique_id();
        $columns = absint($config['columns']);
        // Optional per-breakpoint overrides (0 = keep stylesheet defaults).
        $cols_vars = '--gawpg-cols: ' . $columns . ';';
        if (!empty($config['columns_tablet'])) {
            $cols_vars .= ' --gawpg-cols-tablet: ' . absint($config['columns_tablet']) . ';';
        }
        if (!empty($config['columns_mobile'])) {
            $cols_vars .= ' --gawpg-cols-mobile: ' . absint($config['columns_mobile']) . ';';
        }
        $gap = absint($config['gap']);
        $aspect = Image_Helper::aspect_ratio_css($config['aspect']);
        $show_title       = !empty($config['show_title']);
        $show_count       = !empty($config['show_count']);
        $show_description = !empty($config['show_description']);

        // Build per-entry card data and pre-rendered gallery HTML
        $cards = [];
        $hidden_galleries = [];

        foreach ($entries as $entry) {
            $gallery_id = (int) ($entry['gallery_id'] ?? 0);
            if (!$gallery_id) continue;

            // Allow drafts to appear for users who can edit that gallery (the
            // Elementor editor, admin previews), but only publish-status
            // galleries for everyone else. is_admin()/REST_REQUEST alone are
            // NOT editor signals — anonymous REST (?rest_route, admin-ajax)
            // would leak draft/private gallery markup.
            $status = get_post_status($gallery_id);
            if ($status !== 'publish' && !current_user_can('edit_post', $gallery_id)) continue;

            $cover = self::resolve_cover($gallery_id, 0);
            $gallery_post = get_post($gallery_id);
            $base_title = $gallery_post ? $gallery_post->post_title : '';
            $base_description = $gallery_post ? trim($gallery_post->post_excerpt) : '';
            // Free derives the card title/description from the gallery itself.
            // These filters are extension points so a separate Pro add-on can
            // override them per gallery — Free stores no override data.
            $title = (string) apply_filters('gawpg_album_card_title', $base_title, $gallery_id, $album_id);
            $description = (string) apply_filters('gawpg_album_card_description', $base_description, $gallery_id, $album_id);
            $count = self::count_items($gallery_id);

            // Build the hidden gallery markup — same Renderer as the standalone
            // widget. Skipped entirely when the caller sets render_hidden=false
            // (Pro click modes inline/page/modal fetch galleries on demand and
            // don't need the pre-rendered lightbox block).
            $hidden_id = $wrapper_id . '-g-' . $gallery_id;
            $render_hidden = !isset($config['render_hidden']) || $config['render_hidden'];
            $hidden_html = $render_hidden ? Renderer_Gallery::render($gallery_id, [
                'layout'   => 'grid',
                'columns'  => 4,
                'gap'      => 12,
                'aspect'   => '1:1',
                'hover'    => 'overlay-dark',
                'lightbox' => true,
            ]) : '';

            $cards[] = [
                'gallery_id'  => $gallery_id,
                'hidden_id'   => $hidden_id,
                'cover'       => $cover,   // can be null — placeholder card is rendered
                'title'       => $title,
                'description' => $description,
                'count'       => $count,
            ];

            if ($render_hidden) {
                $hidden_galleries[] = [
                    'id'   => $hidden_id,
                    'html' => $hidden_html,
                ];
            }
        }

        if (empty($cards)) return '';

        ob_start();
        ?>
        <div
            id="<?php echo esc_attr($wrapper_id); ?>"
            class="gawpg-album-wrapper gawpg-album-style-<?php echo esc_attr(sanitize_html_class((string) $config['card_style'])); ?>"
            style="<?php echo esc_attr($cols_vars); ?> --gawpg-gap: <?php echo absint($gap); ?>px;"
            data-album-id="<?php echo esc_attr($album_id); ?>"
            data-click-mode="<?php echo esc_attr($config['click_mode']); ?>"
        >
            <?php foreach ($cards as $card): ?>
                <article
                    class="gawpg-album-card<?php echo $card['cover'] ? '' : ' gawpg-album-card--placeholder'; ?>"
                    data-gallery-id="<?php echo esc_attr($card['gallery_id']); ?>"
                    data-target-id="<?php echo esc_attr($card['hidden_id']); ?>"
                    style="aspect-ratio: <?php echo esc_attr($aspect); ?>;"
                >
                    <button type="button" class="gawpg-album-card__link"
                            aria-label="<?php echo esc_attr(sprintf(
                                /* translators: %s: gallery title */
                                __('Abrir galeria %s', 'global-ai-gallery'),
                                $card['title']
                            )); ?>">
                        <?php if ($card['cover']): ?>
                            <div
                                class="gawpg-album-card__cover"
                                role="img"
                                aria-label="<?php echo esc_attr($card['cover']['alt'] ?: $card['title']); ?>"
                                style="background-image: url('<?php echo esc_url($card['cover']['src']); ?>');"
                            ></div>
                        <?php else: ?>
                            <div class="gawpg-album-card__placeholder" aria-hidden="true">
                                <span>&#8862;</span>
                            </div>
                        <?php endif; ?>
                        <div class="gawpg-album-card__info">
                            <?php if ($show_count): ?>
                                <span class="gawpg-album-card__count">
                                    <?php
                                    printf(
                                        esc_html(
                                            /* translators: %d: number of items in the gallery */
                                            _n('%d item', '%d itens', $card['count'], 'global-ai-gallery')
                                        ),
                                        absint($card['count'])
                                    );
                                    ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($show_title && $card['title']): ?>
                                <h3 class="gawpg-album-card__title"><?php echo esc_html($card['title']); ?></h3>
                            <?php endif; ?>
                            <?php if ($show_description && $card['description']): ?>
                                <p class="gawpg-album-card__desc"><?php echo esc_html($card['description']); ?></p>
                            <?php endif; ?>
                        </div>
                    </button>
                </article>
            <?php endforeach; ?>

            <?php // Hidden pre-rendered galleries — PhotoSwipe targets these on click ?>
            <?php if (!empty($hidden_galleries)): ?>
            <?php // inert: keeps the dozens of pre-rendered gallery anchors out
                  // of the Tab order (aria-hidden + focusable children is a
                  // WCAG failure); PhotoSwipe only parses them, never focuses. ?>
            <div class="gawpg-album-hidden" aria-hidden="true" inert>
                <?php foreach ($hidden_galleries as $hg): ?>
                    <div id="<?php echo esc_attr($hg['id']); ?>" class="gawpg-album-hidden-gallery">
                        <?php
                        // Renderer_Gallery output is pre-escaped; pass it
                        // through wp_kses() with the gallery allowlist so the
                        // static analyser sees a recognised escape boundary.
                        echo wp_kses($hg['html'], \GrowthAIWPGallery\Utils\kses_gallery_allowed_html());
                        ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Returns image data for the cover. Free uses the first image of the
     * gallery; Pro can override via 'gawpg_album_cover' filter.
     *
     * Public so a Pro add-on rendering its own card markup can reuse the exact
     * same cover-resolution logic instead of duplicating it.
     */
    public static function resolve_cover(int $gallery_id, int $cover_attachment_id): ?array {
        $cover = apply_filters('gawpg_album_cover', null, $gallery_id, $cover_attachment_id);
        if (is_array($cover)) return $cover;

        $items = (array) get_post_meta($gallery_id, Gallery_Meta_Box::META_KEY, true);
        foreach ($items as $item) {
            $type = $item['type'] ?? '';
            if ($type === 'image' && !empty($item['attachment_id'])) {
                $data = Image_Helper::attachment_data((int) $item['attachment_id'], 'large');
                if ($data) return $data;
            }
            if ($type === 'youtube' && !empty($item['video_id'])) {
                $thumb = Video_Resolver::cached_youtube_thumbnail($item['video_id']);
                return [
                    'src'    => $thumb,
                    'srcset' => '',
                    'sizes'  => '',
                    'width'  => 1280,
                    'height' => 720,
                    'alt'    => $item['caption'] ?? '',
                ];
            }
        }
        return null;
    }

    public static function count_items(int $gallery_id): int {
        $items = (array) get_post_meta($gallery_id, Gallery_Meta_Box::META_KEY, true);
        return count($items);
    }
}
