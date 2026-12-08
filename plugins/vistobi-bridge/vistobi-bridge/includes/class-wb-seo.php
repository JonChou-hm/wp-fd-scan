<?php
if (!defined('ABSPATH')) exit;

// Reads and writes the SEO fields of Yoast SEO or Rank Math, whichever the site uses.
class Vistobi_Bridge_SEO {
    public static function active_plugin() {
        if (defined('WPSEO_VERSION')) return 'yoast';
        if (defined('RANK_MATH_VERSION') || class_exists('RankMath')) return 'rankmath';
        return '';
    }

    public static function plugin_version() {
        if (defined('WPSEO_VERSION')) return (string) WPSEO_VERSION;
        if (defined('RANK_MATH_VERSION')) return (string) RANK_MATH_VERSION;
        return '';
    }

    private static function score($value) {
        if ($value === '' || $value === null || !is_numeric($value)) return null;
        return max(0, min(100, (int) $value));
    }

    private static function yoast($post_id) {
        $m = function ($key) use ($post_id) { return (string) get_post_meta($post_id, $key, true); };
        return [
            'title' => $m('_yoast_wpseo_title'),
            'meta_description' => $m('_yoast_wpseo_metadesc'),
            'focus_keyword' => $m('_yoast_wpseo_focuskw'),
            'additional_keywords' => [],
            'canonical' => $m('_yoast_wpseo_canonical'),
            'robots' => [
                'index' => $m('_yoast_wpseo_meta-robots-noindex') !== '1',
                'follow' => $m('_yoast_wpseo_meta-robots-nofollow') !== '1',
            ],
            'score' => self::score($m('_yoast_wpseo_linkdex')),
            'readability_score' => self::score($m('_yoast_wpseo_content_score')),
            'cornerstone' => $m('_yoast_wpseo_is_cornerstone') === '1',
        ];
    }

    private static function rank_math_robots($post_id) {
        $robots = get_post_meta($post_id, 'rank_math_robots', true);
        return is_array($robots) ? array_values(array_filter(array_map('strval', $robots))) : [];
    }

    private static function rank_math($post_id) {
        $m = function ($key) use ($post_id) { return (string) get_post_meta($post_id, $key, true); };
        $keywords = array_values(array_filter(array_map('trim', explode(',', $m('rank_math_focus_keyword')))));
        $robots = self::rank_math_robots($post_id);
        return [
            'title' => $m('rank_math_title'),
            'meta_description' => $m('rank_math_description'),
            'focus_keyword' => $keywords ? $keywords[0] : '',
            'additional_keywords' => array_slice($keywords, 1, 10),
            'canonical' => $m('rank_math_canonical_url'),
            'robots' => [
                'index' => !in_array('noindex', $robots, true),
                'follow' => !in_array('nofollow', $robots, true),
            ],
            'score' => self::score($m('rank_math_seo_score')),
            'readability_score' => null,
            'cornerstone' => $m('rank_math_pillar_content') === 'on',
        ];
    }

    public static function get($post_id) {
        $plugin = self::active_plugin();
        $data = $plugin === 'rankmath' ? self::rank_math($post_id) : self::yoast($post_id);
        $data['plugin'] = $plugin;
        return $data;
    }

    public static function update($post_id, $seo) {
        if (!is_array($seo)) return;
        if (self::active_plugin() === 'rankmath') {
            self::update_rank_math($post_id, $seo);
            return;
        }

        $map = [
            'title' => '_yoast_wpseo_title',
            'meta_description' => '_yoast_wpseo_metadesc',
            'focus_keyword' => '_yoast_wpseo_focuskw',
            'canonical' => '_yoast_wpseo_canonical',
        ];

        foreach ($map as $field => $meta_key) {
            if (array_key_exists($field, $seo)) {
                update_post_meta($post_id, $meta_key, is_scalar($seo[$field]) ? sanitize_text_field($seo[$field]) : '');
            }
        }

        if (isset($seo['robots']) && is_array($seo['robots'])) {
            if (array_key_exists('index', $seo['robots'])) {
                if (!empty($seo['robots']['index'])) delete_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex');
                else update_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', '1');
            }
            if (array_key_exists('follow', $seo['robots'])) {
                if (!empty($seo['robots']['follow'])) delete_post_meta($post_id, '_yoast_wpseo_meta-robots-nofollow');
                else update_post_meta($post_id, '_yoast_wpseo_meta-robots-nofollow', '1');
            }
        }

        // Tell Yoast SEO that its fields changed, so it refreshes its own index. This is Yoast's hook, not ours.
        if (defined('WPSEO_VERSION')) do_action('wpseo_saved_postdata', $post_id); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
    }

    private static function update_rank_math($post_id, $seo) {
        $map = [
            'title' => 'rank_math_title',
            'meta_description' => 'rank_math_description',
            'canonical' => 'rank_math_canonical_url',
        ];
        foreach ($map as $field => $meta_key) {
            if (array_key_exists($field, $seo)) {
                update_post_meta($post_id, $meta_key, is_scalar($seo[$field]) ? sanitize_text_field($seo[$field]) : '');
            }
        }

        // Rank Math keeps several keywords in one list; only the first (main) one is replaced.
        if (array_key_exists('focus_keyword', $seo)) {
            $current = array_values(array_filter(array_map('trim', explode(',', (string) get_post_meta($post_id, 'rank_math_focus_keyword', true)))));
            $main = is_scalar($seo['focus_keyword']) ? trim(str_replace(',', ' ', sanitize_text_field($seo['focus_keyword']))) : '';
            $rest = array_slice($current, 1);
            $list = $main !== '' ? array_merge([$main], $rest) : $rest;
            update_post_meta($post_id, 'rank_math_focus_keyword', implode(',', $list));
        }

        if (isset($seo['robots']) && is_array($seo['robots'])) {
            $robots = self::rank_math_robots($post_id);
            if (array_key_exists('index', $seo['robots'])) {
                $robots = array_diff($robots, ['index', 'noindex']);
                $robots[] = !empty($seo['robots']['index']) ? 'index' : 'noindex';
            }
            if (array_key_exists('follow', $seo['robots'])) {
                $robots = array_diff($robots, ['follow', 'nofollow']);
                $robots[] = !empty($seo['robots']['follow']) ? 'follow' : 'nofollow';
            }
            update_post_meta($post_id, 'rank_math_robots', array_values(array_unique($robots)));
        }
    }
}
