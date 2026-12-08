<?php
namespace GrowthAIWPGallery\Frontend;

use GrowthAIWPGallery\API\Video_Resolver;
use GrowthAIWPGallery\API\Image_Helper;
use GrowthAIWPGallery\Admin\Gallery_Meta_Box;
use function GrowthAIWPGallery\Utils\settings;

defined('ABSPATH') || exit;

final class Renderer_Gallery {

    /**
     * columns_tablet / columns_mobile: 0 means "not set" — the stylesheet
     * falls back to its historical defaults (tablet inherits desktop,
     * mobile forces 2 columns).
     *
     * @return array{layout:string,columns:int,columns_tablet:int,columns_mobile:int,gap:int,aspect:string,hover:string,lightbox:bool}
     */
    public static function defaults(): array {
        return [
            'layout'         => 'grid',
            'columns'        => 4,
            'columns_tablet' => 0,
            'columns_mobile' => 0,
            'gap'            => 12,
            'aspect'         => '1:1',
            'hover'          => 'overlay-dark',
            'lightbox'       => true,
        ];
    }

    /**
     * Renders the gallery HTML. The returned string contains only
     * pre-escaped output (every dynamic value passes through esc_html,
     * esc_attr or esc_url in the template). Callers may echo it directly.
     *
     * @return string Pre-escaped HTML ready to print.
     */
    public static function render(int $gallery_id, array $config = []): string {
        $config = array_merge(self::defaults(), $config);

        // Mirror the REST endpoint's read rule: non-publish galleries only
        // render for users who can actually read them (a stale shortcode id
        // or Elementor setting must not expose a draft/private gallery).
        if (get_post_status($gallery_id) !== 'publish' &&
            !current_user_can('read_post', $gallery_id)) {
            return '';
        }

        $items = (array) get_post_meta($gallery_id, Gallery_Meta_Box::META_KEY, true);
        if (empty($items)) return '';

        $opts = settings();
        $cookieless = !empty($opts['cookieless_video']);
        $schema_enabled = !empty($opts['schema_org_enabled']);

        $resolved = [];
        foreach ($items as $item) {
            $type = $item['type'] ?? '';
            if ($type === 'image') {
                $data = Image_Helper::attachment_data((int) ($item['attachment_id'] ?? 0));
                if (!$data) continue;
                $resolved[] = [
                    'kind'        => 'image',
                    'src'         => $data['src'],
                    'srcset'      => $data['srcset'],
                    'sizes'       => $data['sizes'],
                    'width'       => $data['width'],
                    'height'      => $data['height'],
                    // Full-size original for the lightbox (fills the screen).
                    'full_src'    => $data['full_src'],
                    'full_srcset' => $data['full_srcset'],
                    'full_width'  => $data['full_width'],
                    'full_height' => $data['full_height'],
                    'alt'         => $item['alt'] ?: $data['alt'],
                    'caption'     => $item['caption'] ?? '',
                ];
            } elseif ($type === 'youtube') {
                $video = Video_Resolver::parse($item['url'] ?? '', ['cookieless' => $cookieless]);
                if (!$video) continue;
                $thumb = Video_Resolver::cached_youtube_thumbnail($video['id']);
                $resolved[] = [
                    'kind'      => 'youtube',
                    'thumb'     => $thumb,
                    'embed'     => $video['embed'],
                    'video_id'  => $video['id'],
                    'alt'       => $item['alt'] ?: ($item['caption'] ?? ''),
                    'caption'   => $item['caption'] ?? '',
                ];
            } else {
                // Pro extension point: lets Pro resolve vimeo/selfhosted/iframe
                // items into the resolved item array. Filter returns the
                // resolved item with a 'kind' key, or null to skip.
                $extra = apply_filters('gawpg_resolve_item', null, $item, ['cookieless' => $cookieless]);
                if (is_array($extra) && !empty($extra['kind'])) {
                    $resolved[] = $extra;
                }
            }
        }

        // Pro hooks here to override layout
        $pro_html = apply_filters('gawpg_render_layout', null, $config['layout'], [
            'items'          => $resolved,
            'config'         => $config,
            'gallery_id'     => $gallery_id,
            'schema_enabled' => $schema_enabled,
        ]);
        if ($pro_html !== null) {
            Asset_Loader::mark_needed();
            return wp_kses((string) $pro_html, \GrowthAIWPGallery\Utils\kses_gallery_allowed_html());
        }

        Asset_Loader::mark_needed();

        $template = locate_template(['gawpg/grid.php'])
                 ?: GAWPG_PLUGIN_DIR . 'templates/gallery/grid.php';

        ob_start();
        // Expose vars to template
        $items_tpl = $resolved;
        include $template;
        return (string) ob_get_clean();
    }
}
