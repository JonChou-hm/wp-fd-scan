<?php
/**
 * Migration Manager
 *
 * @package RuxoSEO\Includes\Migration
 * @since 16.1.0
 */

namespace RuxoSEO\Includes\Migration;

if (!defined('ABSPATH')) {
    exit;
}

class Migration_Manager
{
    protected $sources = [];

    public function __construct()
    {
        $this->detect_sources();
    }

    private function detect_sources()
    {
        // Yoast SEO — detectat dacă plugin-ul e activ SAU dacă există date în DB
        if (defined('WPSEO_VERSION') || $this->has_meta_data('_yoast_wpseo_title') || $this->has_meta_data('_yoast_wpseo_focuskw')) {
            $importer = new Yoast_Importer();
            $this->sources['yoast'] = [
                'name'      => 'Yoast SEO',
                'slug'      => 'wordpress-seo',
                'importer'  => $importer,
                'fields'    => [
                    'Meta Title', 'Meta Description', 'Focus Keyword',
                    'Canonical URL', 'Robots (noindex/nofollow)',
                    'OG Title', 'OG Description', 'OG Image',
                    'Twitter Title', 'Twitter Description', 'Twitter Image', 'Twitter Card',
                    'Breadcrumb Title', 'Schema Type', 'Cornerstone', 'SEO Score',
                ],
            ];
        }

        // RankMath — detectat dacă plugin-ul e activ SAU dacă există date în DB
        if (defined('RANK_MATH_VERSION') || $this->has_meta_data('rank_math_title') || $this->has_meta_data('rank_math_focus_keyword')) {
            $importer = new RankMath_Importer();
            $this->sources['rankmath'] = [
                'name'      => 'RankMath SEO',
                'slug'      => 'seo-by-rank-math',
                'importer'  => $importer,
                'fields'    => [
                    'Meta Title', 'Meta Description', 'Focus Keyword', 'Keywords secundare',
                    'Canonical URL', 'Robots (noindex/nofollow/noarchive)',
                    'OG Title', 'OG Description', 'OG Image',
                    'Twitter Title', 'Twitter Description', 'Twitter Image', 'Twitter Card',
                    'Breadcrumb Title', 'Schema Type', 'Pillar Content', 'SEO Score',
                ],
            ];
        }
    }

    private function has_meta_data($meta_key)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
            $meta_key
        ));
        return !empty($result);
    }

    public function get_sources()
    {
        return $this->sources;
    }

    public function get_importer($source_id)
    {
        return isset($this->sources[$source_id]) ? $this->sources[$source_id]['importer'] : null;
    }

    public function count_items($source_id)
    {
        if (!isset($this->sources[$source_id])) return 0;
        return $this->sources[$source_id]['importer']->count_items();
    }

    public function scan_stats($source_id)
    {
        if (!isset($this->sources[$source_id])) return [];
        return $this->sources[$source_id]['importer']->scan_stats();
    }
}
