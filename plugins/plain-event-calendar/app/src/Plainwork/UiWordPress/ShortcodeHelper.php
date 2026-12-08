<?php

namespace Plainwork\UiWordPress;

class ShortcodeHelper
{
    public static function getPostsByShortcode($shortcode)
    {
        global $wpdb;
        $ret = [];

        $pages = $wpdb->get_results(
            $wpdb->prepare(
"
SELECT 
    ID, post_content
FROM $wpdb->posts WHERE 
    (post_type IN ('post', 'page')) 
    AND 
    (post_content LIKE %s)
    AND 
    (post_status IN ('publish', 'private') )
", ['%' . $wpdb->esc_like($shortcode) . '%']
            )
        );

        if ($pages) {
            foreach ($pages as $p) {
                $pid = $p->ID;

                $link = get_permalink($pid);
                $title = get_the_title($pid);

            // find shortcode
                $pos1 = strpos($p->post_content, '[' . $shortcode);
                $pos2 = strpos($p->post_content, ']', $pos1);

                $shortcodeContent = substr($p->post_content, $pos1, $pos2 - $pos1 + 1);
                $shortcodeContent = substr($p->post_content, $pos1, $pos2 - $pos1) . ' ]';
                $shortcodeAtts = shortcode_parse_atts($shortcodeContent);

                unset($shortcodeAtts[0]);
                unset($shortcodeAtts[1]);

                $e = ['link' => $link, 'title' => $title, 'atts' => $shortcodeAtts];
                $ret[ $pid ] = $e;
            }
        }

        return $ret;
    }
}
