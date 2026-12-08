<?php
/**
 * DominoPost SEO Suite - read-through fallback for data left behind by other SEO plugins.
 *
 * Why this exists: when a site switches from Yoast / Rank Math / AIOSEO / SEOPress to DominoPost,
 * the old plugin's per-post titles, descriptions, canonicals, robots and social data stay in the
 * database. Without this class, every post that has not been imported would silently fall back to
 * DominoPost's generic templates the moment the other plugin is deactivated.
 *
 * Rules:
 *  - Only active while NO other SEO plugin is running (otherwise they would fight each other).
 *  - Only for posts / terms that DominoPost has not "touched" yet (never saved or imported here).
 *    As soon as someone saves the post in DominoPost, DominoPost's own values win - including
 *    deliberately empty ones.
 *  - Can be switched off with the `legacy_fallback` option.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_Legacy
{
    const TOUCHED_KEY = '_dominopost_seo_touched';

    /** @var array post id => normalised legacy data */
    private static $post_cache = array();

    /** @var array|null Yoast taxonomy meta */
    private static $yoast_terms = null;

    public static function enabled()
    {
        return DominoPost_SEO::get('legacy_fallback', '1') === '1' && empty(DominoPost_SEO::detect_conflicts());
    }

    /**
     * Legacy value for a post field (title, desc, canonical, noindex, nofollow, og_title, og_desc, og_image).
     * Returns '' when there is nothing to fall back to.
     */
    public static function post($post_id, $key)
    {
        $post_id = (int) $post_id;
        if (!$post_id || get_post_meta($post_id, self::TOUCHED_KEY, true) === '1') {
            return '';
        }
        if (!isset(self::$post_cache[$post_id])) {
            self::$post_cache[$post_id] = self::load_post($post_id);
        }
        $data = self::$post_cache[$post_id];
        return isset($data[$key]) ? (string) $data[$key] : '';
    }

    private static function load_post($post_id)
    {
        foreach (array('yoast', 'rankmath', 'seopress', 'aioseo') as $source) {
            $data = DominoPost_SEO_Import::read_post($source, $post_id);
            if (is_array($data)) {
                foreach ($data as $v) {
                    if ($v !== '' && $v !== null && $v !== false) {
                        return $data; // first plugin that actually has something for this post
                    }
                }
            }
        }
        return array();
    }

    /**
     * Legacy value for a term field (title, desc, noindex).
     */
    public static function term($term, $key)
    {
        if (!($term instanceof WP_Term) || get_term_meta($term->term_id, self::TOUCHED_KEY, true) === '1') {
            return '';
        }

        // Rank Math stores term data as term meta.
        $rm = array('title' => 'rank_math_title', 'desc' => 'rank_math_description');
        if (isset($rm[$key])) {
            $v = get_term_meta($term->term_id, $rm[$key], true);
            if (is_string($v) && $v !== '') {
                return DominoPost_SEO_Import::convert_vars($v);
            }
        }
        if ($key === 'noindex') {
            $robots = get_term_meta($term->term_id, 'rank_math_robots', true);
            if (is_array($robots) && in_array('noindex', $robots, true)) {
                return '1';
            }
        }

        // Yoast keeps all term data in one option.
        if (self::$yoast_terms === null) {
            $opt = get_option('wpseo_taxonomy_meta', array());
            self::$yoast_terms = is_array($opt) ? $opt : array();
        }
        if (!empty(self::$yoast_terms[$term->taxonomy][$term->term_id]) && is_array(self::$yoast_terms[$term->taxonomy][$term->term_id])) {
            $m   = self::$yoast_terms[$term->taxonomy][$term->term_id];
            $map = array('title' => 'wpseo_title', 'desc' => 'wpseo_desc');
            if (isset($map[$key]) && !empty($m[$map[$key]])) {
                return DominoPost_SEO_Import::convert_vars($m[$map[$key]]);
            }
            if ($key === 'noindex' && isset($m['wpseo_noindex']) && $m['wpseo_noindex'] === 'noindex') {
                return '1';
            }
        }
        return '';
    }

    /**
     * Post IDs that another plugin marks as noindex and that DominoPost has not taken over yet.
     * Used to keep them out of the DominoPost XML sitemap.
     */
    public static function noindex_post_ids()
    {
        global $wpdb;
        $ids = $wpdb->get_col(
            "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
             WHERE (
                   (pm.meta_key = '_yoast_wpseo_meta-robots-noindex' AND pm.meta_value = '1')
                OR (pm.meta_key = 'rank_math_robots' AND pm.meta_value LIKE '%\"noindex\"%')
                OR (pm.meta_key = '_seopress_robots_index' AND pm.meta_value = 'yes')
             )
             AND pm.post_id NOT IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '" . self::TOUCHED_KEY . "')
             LIMIT 5000"
        );
        return array_map('intval', (array) $ids);
    }
}
