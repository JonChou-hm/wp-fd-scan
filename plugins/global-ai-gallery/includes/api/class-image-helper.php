<?php
namespace GrowthAIWPGallery\API;

defined('ABSPATH') || exit;

final class Image_Helper {

    /**
     * Returns srcset-ready data for an attachment.
     *
     * `src`/`width`/`height`/`srcset`/`sizes` describe the grid thumbnail
     * ($size, default 'large'). `full_*` describe the original file — the
     * lightbox opens THAT so a large image fills the screen instead of
     * showing the 1024px 'large' copy shrunk to the middle of the viewport.
     * `full_*` fall back to the thumbnail data when no bigger size exists.
     *
     * @return array{src:string,srcset:string,sizes:string,width:int,height:int,alt:string,full_src:string,full_srcset:string,full_width:int,full_height:int}|null
     */
    public static function attachment_data(int $attachment_id, string $size = 'large'): ?array {
        $src = wp_get_attachment_image_src($attachment_id, $size);
        if (!$src) return null;

        $full = wp_get_attachment_image_src($attachment_id, 'full');

        return [
            'src'         => $src[0],
            'srcset'      => wp_get_attachment_image_srcset($attachment_id, $size) ?: '',
            'sizes'       => wp_get_attachment_image_sizes($attachment_id, $size) ?: '',
            'width'       => (int) $src[1],
            'height'      => (int) $src[2],
            'alt'         => (string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true),
            'full_src'    => $full ? $full[0]      : $src[0],
            'full_width'  => $full ? (int) $full[1] : (int) $src[1],
            'full_height' => $full ? (int) $full[2] : (int) $src[2],
            'full_srcset' => wp_get_attachment_image_srcset($attachment_id, 'full')
                             ?: (wp_get_attachment_image_srcset($attachment_id, $size) ?: ''),
        ];
    }

    /**
     * CSS aspect-ratio string from a token like '16:9', '4:3', '1:1', 'original'.
     */
    public static function aspect_ratio_css(string $token, ?int $orig_w = null, ?int $orig_h = null): string {
        if ($token === 'original' && $orig_w && $orig_h) {
            return $orig_w . ' / ' . $orig_h;
        }
        // Filterable so Pro-extended tokens (21:9, 9:16, golden, …) resolve
        // instead of silently falling back to a square.
        $map = apply_filters('gawpg_aspect_css_map', [
            '1:1' => '1 / 1', '4:3' => '4 / 3', '3:2' => '3 / 2', '16:9' => '16 / 9',
        ]);
        return $map[$token] ?? '1 / 1';
    }
}
