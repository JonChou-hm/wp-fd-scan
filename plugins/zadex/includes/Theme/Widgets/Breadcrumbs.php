<?php
namespace Zadex\Theme\Widgets;

defined('ABSPATH') || exit;

/**
 * Breadcrumb trails for the breadcrumbs widget: home › parents (page ancestors, primary category and its
 * parents, term ancestors) › current. Each crumb is `['label' => string, 'url' => string]` (url '' = current).
 */
final class Breadcrumbs
{
    /** Trail of a post (single templates, the editor preview). */
    public static function for_post(object $post, string $home_label): array
    {
        $trail = [self::home($home_label)];
        $id = (int) ($post->ID ?? 0);
        $type = (string) ($post->post_type ?? 'post');
        if ($id > 0 && function_exists('get_option') && (int) get_option('page_on_front') === $id) {
            return [['label' => $home_label, 'url' => '']];
        }
        if ($type === 'post') {
            $blog = function_exists('get_option') ? (int) get_option('page_for_posts') : 0;
            if ($blog > 0 && function_exists('get_the_title')) {
                $trail[] = ['label' => (string) get_the_title($blog), 'url' => (string) get_permalink($blog)];
            }
            $cats = function_exists('get_the_category') ? get_the_category($id) : [];
            if (is_array($cats) && $cats) {
                $cat = $cats[0];
                foreach (self::term_ancestors($cat) as $crumb) {
                    $trail[] = $crumb;
                }
                $trail[] = ['label' => (string) $cat->name, 'url' => self::term_link($cat)];
            }
        } elseif ($type !== 'page') {
            $object = function_exists('get_post_type_object') ? get_post_type_object($type) : null;
            if (is_object($object) && !empty($object->has_archive) && function_exists('get_post_type_archive_link')) {
                $trail[] = ['label' => (string) ($object->labels->name ?? $object->label ?? $type), 'url' => (string) get_post_type_archive_link($type)];
            }
        }
        if (function_exists('get_post_ancestors')) {
            foreach (array_reverse(array_map('intval', (array) get_post_ancestors($post))) as $ancestor) {
                $trail[] = ['label' => (string) get_the_title($ancestor), 'url' => (string) get_permalink($ancestor)];
            }
        }
        $trail[] = ['label' => self::post_title($post), 'url' => ''];
        return $trail;
    }

    /** Trail of the current request (archives, search, 404, blog). */
    public static function for_request(string $home_label): array
    {
        $trail = [self::home($home_label)];
        if (is_front_page()) {
            return [['label' => $home_label, 'url' => '']];
        }
        if (is_search()) {
            /* translators: %s: search query */
            $trail[] = ['label' => sprintf(__('Search results for "%s"', 'zadex'), get_search_query(false)), 'url' => ''];
        } elseif (is_404()) {
            $trail[] = ['label' => __('Page not found', 'zadex'), 'url' => ''];
        } elseif (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if (is_object($term) && isset($term->term_id)) {
                foreach (self::term_ancestors($term) as $crumb) {
                    $trail[] = $crumb;
                }
                $trail[] = ['label' => (string) $term->name, 'url' => ''];
            }
        } elseif (is_author()) {
            $author = get_queried_object();
            $trail[] = ['label' => is_object($author) ? (string) ($author->display_name ?? '') : '', 'url' => ''];
        } elseif (is_date()) {
            $trail[] = ['label' => wp_strip_all_tags((string) get_the_archive_title()), 'url' => ''];
        } elseif (is_post_type_archive()) {
            $trail[] = ['label' => (string) post_type_archive_title('', false), 'url' => ''];
        } elseif (is_home()) {
            $blog = (int) get_option('page_for_posts');
            $trail[] = ['label' => $blog > 0 ? (string) get_the_title($blog) : __('Blog', 'zadex'), 'url' => ''];
        } elseif (is_singular()) {
            $post = get_queried_object();
            if (is_object($post) && isset($post->ID)) {
                return self::for_post($post, $home_label);
            }
        }
        return $trail;
    }

    private static function home(string $label): array
    {
        return ['label' => $label, 'url' => function_exists('home_url') ? (string) home_url('/') : '/'];
    }

    private static function post_title(object $post): string
    {
        $title = function_exists('get_the_title') ? (string) get_the_title($post) : (string) ($post->post_title ?? '');
        return $title !== '' ? wp_strip_all_tags($title) : __('(no title)', 'zadex');
    }

    /** Parents of a term, outermost first. */
    private static function term_ancestors(object $term): array
    {
        if (!function_exists('get_ancestors') || !isset($term->term_id, $term->taxonomy)) {
            return [];
        }
        $out = [];
        foreach (array_reverse((array) get_ancestors((int) $term->term_id, (string) $term->taxonomy, 'taxonomy')) as $parent_id) {
            $parent = get_term((int) $parent_id, (string) $term->taxonomy);
            if (is_object($parent) && isset($parent->name)) {
                $out[] = ['label' => (string) $parent->name, 'url' => self::term_link($parent)];
            }
        }
        return $out;
    }

    private static function term_link(object $term): string
    {
        if (!function_exists('get_term_link')) {
            return '';
        }
        $link = get_term_link($term);
        return is_string($link) ? $link : '';
    }
}
