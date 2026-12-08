<?php
/**
 * RankMath Importer
 *
 * Importă din RankMath SEO (seo-by-rank-math):
 *  - Meta title, meta description, focus keyword (primul din lista cu virgule)
 *  - Canonical URL, robots (array serializat)
 *  - Open Graph: title, description, image (URL + ID)
 *  - Twitter: title, description, image (URL + ID), card type
 *  - Breadcrumb title
 *  - Schema type (rank_math_rich_snippet)
 *  - Pillar content (echivalent Cornerstone)
 *  - SEO score
 *  - Focus keywords secundare
 *
 * @package RuxoSEO\Includes\Migration
 * @since 16.1.0
 */

namespace RuxoSEO\Includes\Migration;

if (!defined('ABSPATH')) {
    exit;
}

class RankMath_Importer extends Abstract_Importer
{
    public function __construct()
    {
        $this->source_slug = 'rankmath';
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
                'rank_math_title',
                'rank_math_description',
                'rank_math_focus_keyword'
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
            WHERE meta_key = 'rank_math_title' AND meta_value != ''
        ");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $with_desc = (int) $wpdb->get_var("
            SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
            WHERE meta_key = 'rank_math_description' AND meta_value != ''
        ");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $with_kw = (int) $wpdb->get_var("
            SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
            WHERE meta_key = 'rank_math_focus_keyword' AND meta_value != ''
        ");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $with_og = (int) $wpdb->get_var("
            SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
            WHERE meta_key IN (
                'rank_math_facebook_title',
                'rank_math_facebook_image',
                'rank_math_facebook_image_id',
                'rank_math_twitter_title',
                'rank_math_twitter_image'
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
                'rank_math_title',
                'rank_math_description',
                'rank_math_focus_keyword'
            )
            AND p.post_status = 'publish'
            ORDER BY pm.post_id DESC
            LIMIT %d OFFSET %d
        ", $limit, $offset));
    }

    // ── MIGRATE SINGLE ITEM ───────────────────────────────────────────────────

    protected function migrate_item($post_id, $overwrite)
    {
        $any   = false;
        $label = $this->post_label($post_id);

        // ── 1. SEO Core ─────────────────────────────────────────────────────
        $title = get_post_meta($post_id, 'rank_math_title', true);
        if ($this->map_meta($post_id, '_ruxoseo_title', $title, $overwrite)) $any = true;

        $desc = get_post_meta($post_id, 'rank_math_description', true);
        if ($this->map_meta($post_id, '_ruxoseo_description', $desc, $overwrite)) $any = true;
        if ($this->map_meta($post_id, '_ruxoseo_desc',        $desc, $overwrite)) $any = true;

        // RankMath stochează mai multe keywords separate prin virgulă
        $focus_kw_raw = get_post_meta($post_id, 'rank_math_focus_keyword', true);
        if (!empty($focus_kw_raw)) {
            $kws = array_map('trim', explode(',', $focus_kw_raw));
            $main_kw = $kws[0];
            if ($this->map_meta($post_id, '_ruxoseo_focus_keyword', $main_kw, $overwrite)) $any = true;
            // Keywords secundare
            if (count($kws) > 1) {
                $secondary = implode(', ', array_slice($kws, 1));
                if ($this->map_meta($post_id, '_ruxoseo_secondary_keywords', $secondary, $overwrite)) $any = true;
            }
        }

        $canonical = get_post_meta($post_id, 'rank_math_canonical_url', true);
        if ($this->map_meta($post_id, '_ruxoseo_canonical_url', $canonical, $overwrite)) $any = true;

        // ── 2. Robots ───────────────────────────────────────────────────────
        // RankMath: rank_math_robots poate fi array serializat sau string
        $robots_raw = get_post_meta($post_id, 'rank_math_robots', true);
        $robots = is_array($robots_raw) ? $robots_raw : (maybe_unserialize($robots_raw) ?: []);

        if (is_array($robots)) {
            if (in_array('noindex', $robots)) {
                if ($this->map_meta($post_id, '_ruxoseo_robots_index', 'noindex', $overwrite)) $any = true;
            } elseif (in_array('index', $robots)) {
                if ($this->map_meta($post_id, '_ruxoseo_robots_index', 'index', $overwrite)) $any = true;
            }
            if (in_array('nofollow', $robots)) {
                if ($this->map_meta($post_id, '_ruxoseo_robots_follow', 'nofollow', $overwrite)) $any = true;
            }
            // nosnippet, noarchive etc.
            $adv = array_filter($robots, fn($r) => in_array($r, ['nosnippet','noarchive','noimageindex','noodp']));
            if (!empty($adv) && $this->map_meta($post_id, '_ruxoseo_robots_advanced', implode(',', $adv), $overwrite)) $any = true;
        } elseif (is_string($robots_raw) && !empty($robots_raw)) {
            if (strpos($robots_raw, 'noindex') !== false) {
                if ($this->map_meta($post_id, '_ruxoseo_robots_index', 'noindex', $overwrite)) $any = true;
            }
        }

        // ── 3. Open Graph (Facebook) ─────────────────────────────────────────
        $og_title = get_post_meta($post_id, 'rank_math_facebook_title', true);
        if ($this->map_meta($post_id, '_ruxoseo_og_title', $og_title, $overwrite)) $any = true;

        $og_desc = get_post_meta($post_id, 'rank_math_facebook_description', true);
        if ($this->map_meta($post_id, '_ruxoseo_og_desc', $og_desc, $overwrite)) $any = true;

        // OG Image — preferăm ID pentru rezoluție mai bună
        $og_image_id = get_post_meta($post_id, 'rank_math_facebook_image_id', true);
        if (!empty($og_image_id)) {
            $og_image_url = wp_get_attachment_url($og_image_id);
            if ($og_image_url) {
                if ($this->map_meta($post_id, '_ruxoseo_og_image',    $og_image_url, $overwrite)) $any = true;
                if ($this->map_meta($post_id, '_ruxoseo_og_image_id', $og_image_id,  $overwrite)) $any = true;
            }
        } else {
            $og_image_url = get_post_meta($post_id, 'rank_math_facebook_image', true);
            if ($this->map_meta($post_id, '_ruxoseo_og_image', $og_image_url, $overwrite)) $any = true;
        }

        // OG Type
        $og_type = get_post_meta($post_id, 'rank_math_facebook_enable_image_overlay', true);
        // RankMath nu stochează og:type direct, dar are og_object_type în unele versiuni
        $og_obj  = get_post_meta($post_id, 'rank_math_og_object_type', true);
        if ($this->map_meta($post_id, '_ruxoseo_og_type', $og_obj, $overwrite)) $any = true;

        // ── 4. Twitter / X ───────────────────────────────────────────────────
        $tw_title = get_post_meta($post_id, 'rank_math_twitter_title', true);
        if ($this->map_meta($post_id, '_ruxoseo_twitter_title', $tw_title, $overwrite)) $any = true;

        $tw_desc = get_post_meta($post_id, 'rank_math_twitter_description', true);
        if ($this->map_meta($post_id, '_ruxoseo_twitter_desc', $tw_desc, $overwrite)) $any = true;

        // Twitter Image
        $tw_image_id = get_post_meta($post_id, 'rank_math_twitter_image_id', true);
        if (!empty($tw_image_id)) {
            $tw_image_url = wp_get_attachment_url($tw_image_id);
            if ($tw_image_url) {
                if ($this->map_meta($post_id, '_ruxoseo_twitter_image',    $tw_image_url, $overwrite)) $any = true;
                if ($this->map_meta($post_id, '_ruxoseo_twitter_image_id', $tw_image_id,  $overwrite)) $any = true;
            }
        } else {
            $tw_image_url = get_post_meta($post_id, 'rank_math_twitter_image', true);
            if ($this->map_meta($post_id, '_ruxoseo_twitter_image', $tw_image_url, $overwrite)) $any = true;
        }

        // Twitter Card Type
        $tw_card = get_post_meta($post_id, 'rank_math_twitter_card_type', true);
        if ($this->map_meta($post_id, '_ruxoseo_twitter_card', $tw_card, $overwrite)) $any = true;

        // Twitter use_image (true/false — dacă folosesc imaginea OG)
        $tw_use_image = get_post_meta($post_id, 'rank_math_twitter_use_image', true);
        if ($tw_use_image === 'on' && !empty($og_image_url) && empty($tw_image_url)) {
            if ($this->map_meta($post_id, '_ruxoseo_twitter_image', $og_image_url, $overwrite)) $any = true;
        }

        // ── 5. Breadcrumb ────────────────────────────────────────────────────
        $bc_title = get_post_meta($post_id, 'rank_math_breadcrumb_title', true);
        if ($this->map_meta($post_id, '_ruxoseo_breadcrumb_title', $bc_title, $overwrite)) $any = true;

        // ── 6. Schema ────────────────────────────────────────────────────────
        $schema_type = get_post_meta($post_id, 'rank_math_rich_snippet', true);
        if ($this->map_meta($post_id, '_ruxoseo_schema_type', $schema_type, $overwrite)) $any = true;

        // Schema specifice (Article, Product etc.)
        $schema_article_type = get_post_meta($post_id, 'rank_math_snippet_article_type', true);
        if ($this->map_meta($post_id, '_ruxoseo_schema_article_type', $schema_article_type, $overwrite)) $any = true;

        // ── 7. Pillar Content (= Cornerstone) ────────────────────────────────
        $pillar = get_post_meta($post_id, 'rank_math_pillar_content', true);
        if ($pillar === 'on' || $pillar === '1') {
            if ($this->map_meta($post_id, '_ruxoseo_is_cornerstone', 1, $overwrite)) $any = true;
        }

        // ── 8. SEO Score ─────────────────────────────────────────────────────
        $seo_score = get_post_meta($post_id, 'rank_math_seo_score', true);
        if ($this->map_meta($post_id, '_ruxoseo_rankmath_seo_score', $seo_score, $overwrite)) $any = true;

        // ── Log ──────────────────────────────────────────────────────────────
        if ($any) {
            $parts = array_filter([
                !empty($title)      ? 'titlu'     : '',
                !empty($desc)       ? 'descriere' : '',
                !empty($focus_kw_raw) ? 'keyword' : '',
                (!empty($og_title) || !empty($og_image_url)) ? 'OG' : '',
                (!empty($tw_title) || !empty($tw_image_url)) ? 'Twitter' : '',
                !empty($bc_title)   ? 'breadcrumb': '',
                !empty($schema_type)? 'schema'    : '',
            ]);
            $this->log_ok("{$label} — importat: " . implode(', ', $parts));
        } else {
            $this->log_skip("{$label} — omis (date goale sau deja existente)");
        }

        return $any;
    }
}
