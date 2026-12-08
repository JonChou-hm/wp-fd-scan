<?php
/**
 * DominoPost SEO Suite - breadcrumbs.
 *
 * Shortcode [dominopost_breadcrumbs] and template tag dominopost_breadcrumbs().
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_Breadcrumbs
{
    public function __construct()
    {
        add_shortcode('dominopost_breadcrumbs', array($this, 'shortcode'));
    }

    public function shortcode($atts = array())
    {
        if (class_exists('DominoPost_SEO') && !DominoPost_SEO::is_enabled()) {
            return '';
        }
        return self::render();
    }

    /**
     * Breadcrumb trail as a list of [ 'name' => ..., 'url' => ... ].
     * The last item (current page) has an empty url.
     */
    public static function get_items()
    {
        $o     = DominoPost_SEO::get_options();
        $items = array(
            array('name' => $o['bc_home'] !== '' ? $o['bc_home'] : __('Home', 'dominopost-advanced-post-editor'), 'url' => home_url('/')),
        );

        $ctx = DominoPost_SEO_Frontend::context();

        switch ($ctx['type']) {
            case 'singular':
                $post = $ctx['post'];
                if (!empty($ctx['is_front'])) {
                    return array();
                }
                $pto = get_post_type_object($post->post_type);

                if ($post->post_type === 'page') {
                    foreach (array_reverse(get_post_ancestors($post)) as $anc) {
                        $items[] = array('name' => self::crumb_title($anc), 'url' => get_permalink($anc));
                    }
                } else {
                    if ($pto && $pto->has_archive && $post->post_type !== 'post') {
                        $link = get_post_type_archive_link($post->post_type);
                        if ($link) {
                            $items[] = array('name' => $pto->labels->name, 'url' => $link);
                        }
                    } elseif ($post->post_type === 'post' && get_option('page_for_posts')) {
                        $items[] = array('name' => get_the_title(get_option('page_for_posts')), 'url' => get_permalink(get_option('page_for_posts')));
                    }
                    $tax = self::primary_taxonomy($post);
                    if ($tax) {
                        $term = self::primary_term($post, $tax);
                        if ($term) {
                            $chain = array_reverse(get_ancestors($term->term_id, $tax, 'taxonomy'));
                            foreach ($chain as $tid) {
                                $t = get_term($tid, $tax);
                                if ($t && !is_wp_error($t)) {
                                    $items[] = array('name' => $t->name, 'url' => get_term_link($t));
                                }
                            }
                            $items[] = array('name' => $term->name, 'url' => get_term_link($term));
                        }
                    }
                }
                $items[] = array('name' => self::crumb_title($post->ID), 'url' => '');
                break;

            case 'term':
                $term = $ctx['term'];
                $chain = array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy'));
                foreach ($chain as $tid) {
                    $t = get_term($tid, $term->taxonomy);
                    if ($t && !is_wp_error($t)) {
                        $items[] = array('name' => $t->name, 'url' => get_term_link($t));
                    }
                }
                $items[] = array('name' => $term->name, 'url' => '');
                break;

            case 'author':
                $items[] = array('name' => $ctx['author'] instanceof WP_User ? $ctx['author']->display_name : __('Author', 'dominopost-advanced-post-editor'), 'url' => '');
                break;

            case 'search':
                /* translators: %s: search query */
                $items[] = array('name' => sprintf(__('Search results for "%s"', 'dominopost-advanced-post-editor'), get_search_query()), 'url' => '');
                break;

            case 'notfound':
                $items[] = array('name' => __('Page not found', 'dominopost-advanced-post-editor'), 'url' => '');
                break;

            case 'archive':
                $items[] = array('name' => post_type_archive_title('', false), 'url' => '');
                break;

            case 'date':
                $items[] = array('name' => get_the_archive_title(), 'url' => '');
                break;

            case 'home':
                return array();

            default:
                return array();
        }

        foreach ($items as &$it) {
            if (is_wp_error($it['url'])) {
                $it['url'] = '';
            }
            $it['name'] = wp_strip_all_tags(html_entity_decode((string) $it['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        unset($it);

        return apply_filters('dominopost_seo_breadcrumb_items', $items);
    }

    private static function crumb_title($post_id)
    {
        $custom = (string) get_post_meta($post_id, '_dominopost_seo_breadcrumb_title', true);
        return $custom !== '' ? $custom : get_the_title($post_id);
    }

    private static function primary_taxonomy($post)
    {
        $taxes = get_object_taxonomies($post->post_type, 'objects');
        if ($post->post_type === 'post') {
            return 'category';
        }
        foreach ($taxes as $slug => $tax) {
            if ($tax->public && $tax->hierarchical) {
                return $slug;
            }
        }
        return '';
    }

    private static function primary_term($post, $taxonomy)
    {
        $terms = get_the_terms($post->ID, $taxonomy);
        if (empty($terms) || is_wp_error($terms)) {
            return null;
        }
        // Prefer the deepest term; ties broken by id for stable output.
        usort($terms, function ($a, $b) use ($taxonomy) {
            $da = count(get_ancestors($a->term_id, $taxonomy, 'taxonomy'));
            $db = count(get_ancestors($b->term_id, $taxonomy, 'taxonomy'));
            return $db === $da ? $a->term_id - $b->term_id : $db - $da;
        });
        return $terms[0];
    }

    public static function render()
    {
        $items = self::get_items();
        if (count($items) < 2) {
            return '';
        }
        $o   = DominoPost_SEO::get_options();
        $sep = $o['bc_separator'] !== '' ? $o['bc_separator'] : '»';

        $html = '<nav class="dominopost-breadcrumbs" aria-label="' . esc_attr__('Breadcrumb', 'dominopost-advanced-post-editor') . '"><ol style="list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:.4em;font-size:.9em">';
        $last = count($items) - 1;
        foreach ($items as $i => $it) {
            $is_last = ($i === $last);
            if ($is_last && $o['bc_show_current'] !== '1') {
                continue;
            }
            $html .= '<li>';
            if ($it['url'] !== '' && !$is_last) {
                $html .= '<a href="' . esc_url($it['url']) . '">' . esc_html($it['name']) . '</a>';
            } else {
                $html .= '<span aria-current="page">' . esc_html($it['name']) . '</span>';
            }
            if (!$is_last) {
                $html .= '<span class="dominopost-bc-sep" aria-hidden="true" style="margin-left:.4em">' . esc_html($sep) . '</span>';
            }
            $html .= '</li>';
        }
        $html .= '</ol></nav>';
        return $html;
    }
}

if (!function_exists('dominopost_breadcrumbs')) {
    /**
     * Template tag. Echoes (or returns) the breadcrumb trail.
     */
    function dominopost_breadcrumbs($echo = true)
    {
        $html = DominoPost_SEO_Breadcrumbs::render();
        if ($echo) {
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
            return '';
        }
        return $html;
    }
}
