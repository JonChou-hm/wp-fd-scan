<?php
/**
 * Yoast SEO Importer
 *
 * Importă din Yoast SEO (wordpress-seo):
 *  - Meta title, meta description, focus keyword
 *  - Canonical URL, robots (noindex/nofollow)
 *  - Open Graph: title, description, image (URL + ID)
 *  - Twitter: title, description, image, card type
 *  - Breadcrumb title
 *  - Schema article type
 *  - Cornerstone content flag
 *  - SEO score (linkdex)
 *  - Opengraph image metadata (width/height/type)
 *
 * @package RuxoSEO\Includes\Migration
 * @since 16.1.0
 */

namespace RuxoSEO\Includes\Migration;

if (!defined('ABSPATH')) {
    exit;
}

class Yoast_Importer extends Abstract_Importer
{
    public function __construct()
    {
        $this->source_slug = 'yoast';
    }

    // ── SCAN ─────────────────────────────────────────────────────────────────

    public function count_items()
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var("
            SELECT COUNT(DISTINCT post_id)
            FROM {$wpdb->postmeta}
            WHERE meta_key IN (
                '_yoast_wpseo_title',
                '_yoast_wpseo_metadesc',
                '_yoast_wpseo_focuskw'
            )
        ");
    }

    public function scan_stats()
    {
        global $wpdb;

        $total = $this->count_items();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $with_title = (int) $wpdb->get_var("
            SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
            WHERE meta_key = '_yoast_wpseo_title' AND meta_value != ''
        ");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $with_desc = (int) $wpdb->get_var("
            SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
            WHERE meta_key = '_yoast_wpseo_metadesc' AND meta_value != ''
        ");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $with_kw = (int) $wpdb->get_var("
            SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
            WHERE meta_key = '_yoast_wpseo_focuskw' AND meta_value != ''
        ");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $with_og = (int) $wpdb->get_var("
            SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
            WHERE meta_key IN (
                '_yoast_wpseo_opengraph-title',
                '_yoast_wpseo_opengraph-image',
                '_yoast_wpseo_twitter-title',
                '_yoast_wpseo_twitter-image'
            ) AND meta_value != ''
        ");

        return compact('total', 'with_title', 'with_desc', 'with_kw', 'with_og');
    }

    // ── FETCH ─────────────────────────────────────────────────────────────────

    protected function get_items($offset, $limit)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_col($wpdb->prepare("
            SELECT DISTINCT pm.post_id
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key IN (
                '_yoast_wpseo_title',
                '_yoast_wpseo_metadesc',
                '_yoast_wpseo_focuskw'
            )
            AND p.post_status = 'publish'
            ORDER BY pm.post_id DESC
            LIMIT %d OFFSET %d
        ", $limit, $offset));
    }

    // ── MIGRATE SINGLE ITEM ───────────────────────────────────────────────────

    protected function migrate_item($post_id, $overwrite)
    {
        $any = false;
        $label = $this->post_label($post_id);

        // ── 1. SEO Core ─────────────────────────────────────────────────────
        $title = get_post_meta($post_id, '_yoast_wpseo_title', true);
        if ($this->map_meta($post_id, '_ruxoseo_title', $title, $overwrite)) {
            $any = true;
        }

        $desc = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
        if ($this->map_meta($post_id, '_ruxoseo_description', $desc, $overwrite)) {
            $any = true;
        }
        // Compatibilitate cu ambele chei Ruxo SEO (_ruxoseo_desc și _ruxoseo_description)
        if ($this->map_meta($post_id, '_ruxoseo_desc', $desc, $overwrite)) {
            $any = true;
        }

        $focus_kw = get_post_meta($post_id, '_yoast_wpseo_focuskw', true);
        if ($this->map_meta($post_id, '_ruxoseo_focus_keyword', $focus_kw, $overwrite)) {
            $any = true;
        }

        $canonical = get_post_meta($post_id, '_yoast_wpseo_canonical', true);
        if ($this->map_meta($post_id, '_ruxoseo_canonical_url', $canonical, $overwrite)) {
            $any = true;
        }

        // ── 2. Robots ───────────────────────────────────────────────────────
        // Yoast: _yoast_wpseo_meta-robots-noindex: 1 = noindex, 2 = index, 0/'' = default
        $noindex = get_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', true);
        if ($noindex == 1) {
            if ($this->map_meta($post_id, '_ruxoseo_robots_index', 'noindex', $overwrite)) $any = true;
        } elseif ($noindex == 2) {
            if ($this->map_meta($post_id, '_ruxoseo_robots_index', 'index', $overwrite)) $any = true;
        }

        $nofollow = get_post_meta($post_id, '_yoast_wpseo_meta-robots-nofollow', true);
        if ($nofollow == 1) {
            if ($this->map_meta($post_id, '_ruxoseo_robots_follow', 'nofollow', $overwrite)) $any = true;
        }

        // Advanced robots (nosnippet, noodp, noarchive etc.)
        $adv_robots = get_post_meta($post_id, '_yoast_wpseo_meta-robots-adv', true);
        if (!empty($adv_robots) && $adv_robots !== 'none') {
            if ($this->map_meta($post_id, '_ruxoseo_robots_advanced', $adv_robots, $overwrite)) $any = true;
        }

        // ── 3. Open Graph ────────────────────────────────────────────────────
        $og_title = get_post_meta($post_id, '_yoast_wpseo_opengraph-title', true);
        if ($this->map_meta($post_id, '_ruxoseo_og_title', $og_title, $overwrite)) $any = true;

        $og_desc = get_post_meta($post_id, '_yoast_wpseo_opengraph-description', true);
        if ($this->map_meta($post_id, '_ruxoseo_og_desc', $og_desc, $overwrite)) $any = true;

        // OG Image URL
        $og_image = get_post_meta($post_id, '_yoast_wpseo_opengraph-image', true);
        if ($this->map_meta($post_id, '_ruxoseo_og_image', $og_image, $overwrite)) $any = true;

        // OG Image ID (Yoast stochează și ID-ul separat din v14+)
        $og_image_id = get_post_meta($post_id, '_yoast_wpseo_opengraph-image-id', true);
        if ($this->map_meta($post_id, '_ruxoseo_og_image_id', $og_image_id, $overwrite)) $any = true;

        // Dacă avem ID dar nu URL, rezolvăm URL-ul
        if (empty($og_image) && !empty($og_image_id)) {
            $url = wp_get_attachment_url($og_image_id);
            if ($url && $this->map_meta($post_id, '_ruxoseo_og_image', $url, $overwrite)) $any = true;
        }

        // OG Type (article, website etc.)
        $og_type = get_post_meta($post_id, '_yoast_wpseo_opengraph-type', true);
        if ($this->map_meta($post_id, '_ruxoseo_og_type', $og_type, $overwrite)) $any = true;

        // ── 4. Twitter / X ───────────────────────────────────────────────────
        $tw_title = get_post_meta($post_id, '_yoast_wpseo_twitter-title', true);
        if ($this->map_meta($post_id, '_ruxoseo_twitter_title', $tw_title, $overwrite)) $any = true;

        $tw_desc = get_post_meta($post_id, '_yoast_wpseo_twitter-description', true);
        if ($this->map_meta($post_id, '_ruxoseo_twitter_desc', $tw_desc, $overwrite)) $any = true;

        // Twitter Image URL
        $tw_image = get_post_meta($post_id, '_yoast_wpseo_twitter-image', true);
        if ($this->map_meta($post_id, '_ruxoseo_twitter_image', $tw_image, $overwrite)) $any = true;

        // Twitter Image ID
        $tw_image_id = get_post_meta($post_id, '_yoast_wpseo_twitter-image-id', true);
        if ($this->map_meta($post_id, '_ruxoseo_twitter_image_id', $tw_image_id, $overwrite)) $any = true;

        if (empty($tw_image) && !empty($tw_image_id)) {
            $url = wp_get_attachment_url($tw_image_id);
            if ($url && $this->map_meta($post_id, '_ruxoseo_twitter_image', $url, $overwrite)) $any = true;
        }

        // Twitter Card Type (summary, summary_large_image etc.)
        $tw_card = get_post_meta($post_id, '_yoast_wpseo_twitter-card-type', true);
        if ($this->map_meta($post_id, '_ruxoseo_twitter_card', $tw_card, $overwrite)) $any = true;

        // ── 5. Breadcrumb ────────────────────────────────────────────────────
        $bc_title = get_post_meta($post_id, '_yoast_wpseo_bctitle', true);
        if ($this->map_meta($post_id, '_ruxoseo_breadcrumb_title', $bc_title, $overwrite)) $any = true;

        // ── 6. Schema ────────────────────────────────────────────────────────
        $schema_page   = get_post_meta($post_id, '_yoast_wpseo_schema_page_type', true);
        $schema_article= get_post_meta($post_id, '_yoast_wpseo_schema_article_type', true);
        if ($this->map_meta($post_id, '_ruxoseo_schema_page_type',    $schema_page,    $overwrite)) $any = true;
        if ($this->map_meta($post_id, '_ruxoseo_schema_article_type', $schema_article, $overwrite)) $any = true;

        // ── 7. Cornerstone & Score ───────────────────────────────────────────
        $cornerstone = get_post_meta($post_id, '_yoast_wpseo_is_cornerstone', true);
        if ($cornerstone) {
            if ($this->map_meta($post_id, '_ruxoseo_is_cornerstone', 1, $overwrite)) $any = true;
        }

        $seo_score = get_post_meta($post_id, '_yoast_wpseo_linkdex', true);
        if ($this->map_meta($post_id, '_ruxoseo_yoast_seo_score', $seo_score, $overwrite)) $any = true;

        // ── Log ──────────────────────────────────────────────────────────────
        if ($any) {
            $parts = array_filter([
                !empty($title)    ? 'titlu'    : '',
                !empty($desc)     ? 'descriere': '',
                !empty($focus_kw) ? 'keyword'  : '',
                (!empty($og_title) || !empty($og_image)) ? 'OG' : '',
                (!empty($tw_title) || !empty($tw_image)) ? 'Twitter' : '',
            ]);
            $this->log_ok("{$label} — importat: " . implode(', ', $parts));
        } else {
            $this->log_skip("{$label} — omis (date goale sau deja existente)");
        }

        return $any;
    }
}
