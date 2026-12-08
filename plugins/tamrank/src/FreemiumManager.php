<?php
/**
 * Tam Rank Freemium Manager
 *
 * Manages feature access for free and pro tiers
 *
 * @package TamRank
 * @since 6.4.0
 */

namespace TamRank;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Feature registry and tier metadata for the free/PRO split.
 *
 * WordPress.org compliance note: the 'pro'-tier entries in this map are
 * display/upsell METADATA only (labels, categories) that tell the
 * user which capabilities the separate TamRank PRO add-on provides. No PRO
 * feature code ships in this free plugin. can_use_feature() only hides UI for
 * capabilities whose implementation is absent from the free build (guarded
 * elsewhere by class_exists() / TAMRANK_PRO_VERSION) or that require an external
 * service; it never withholds functionality that runs locally. Every free-tier
 * feature is always fully functional.
 */
class FreemiumManager
{

    /**
     * Singleton instance
     *
     * @var FreemiumManager|null
     */
    private static $instance = null;

    /**
     * Feature definitions with tier assignments
     *
     * @var array
     */
    private $features = [];

    /**
     * Get singleton instance
     *
     * @return FreemiumManager
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->define_features();
    }

    /**
     * Define all features and their tier assignments
     *
     * Free features: Basic SEO tools accessible without license
     * Pro features: Advanced AI and automation features requiring license
     */
    private function define_features()
    {
        $this->features = [
            // ========================================
            // FREE FEATURES
            // ========================================

            // SEO Basis
            'seo_score' => [
                'tier' => 'free',
                'name' => tamrank__('feature_seo_score_name', 'SEO Score'),
                'category' => 'seo_basis',
            ],
            'meta_analysis' => [
                'tier' => 'free',
                'name' => tamrank__('feature_meta_analysis_name', 'Meta Analysis'),
                'category' => 'seo_basis',
            ],
            'content_analysis' => [
                'tier' => 'free',
                'name' => tamrank__('feature_content_analysis_name', 'Content Analysis'),
                'category' => 'seo_basis',
            ],
            'focus_keyword' => [
                'tier' => 'free',
                'name' => tamrank__('feature_focus_keyword_name', 'Focus Keyword'),
                'category' => 'seo_basis',
            ],
            'secondary_keywords' => [
                'tier' => 'free',
                'name' => tamrank__('feature_secondary_keywords_name', 'Secondary Keywords'),
                'category' => 'seo_basis',
            ],
            'meta_title' => [
                'tier' => 'free',
                'name' => tamrank__('feature_meta_title_name', 'Meta Title'),
                'category' => 'seo_basis',
            ],
            'meta_description' => [
                'tier' => 'free',
                'name' => tamrank__('feature_meta_description_name', 'Meta Description'),
                'category' => 'seo_basis',
            ],
            'heading_structure' => [
                'tier' => 'free',
                'name' => tamrank__('feature_heading_structure_name', 'Heading Structure'),
                'category' => 'seo_basis',
            ],
            'robots_meta' => [
                'tier' => 'free',
                'name' => tamrank__('feature_robots_meta_name', 'Robots Meta'),
                'category' => 'seo_basis',
            ],
            'robots_directives' => [
                'tier' => 'free',
                'name' => tamrank__('feature_robots_directives_name', 'Robots Directives'),
                'category' => 'seo_basis',
            ],
            // Two FREE features that shipped without a registry entry (REG-02,
            // 1.3.8). Both run unconditionally in the free plugin: the social
            // tags on wp_head (tam-rank.php:1332-1344) and the term fields on
            // every public taxonomy (admin/class-tamrank-taxonomy-meta.php:26).
            'social_meta' => [
                'tier' => 'free',
                'name' => tamrank__('feature_social_meta_name', 'Open Graph and Twitter Cards'),
                'category' => 'seo_basis',
            ],
            'taxonomy_seo_meta' => [
                'tier' => 'free',
                'name' => tamrank__('feature_taxonomy_seo_meta_name', 'Taxonomy SEO Fields'),
                'category' => 'seo_basis',
            ],
            'archive_noindex' => [
                'tier' => 'free',
                'name' => tamrank__('feature_archive_noindex_name', 'Archive Indexing'),
                'category' => 'seo_basis',
            ],

            // Technisch
            'robots_txt' => [
                'tier' => 'free',
                'name' => tamrank__('feature_robots_txt_name', 'Robots.txt Editor'),
                'category' => 'technisch',
            ],
            'xml_sitemap' => [
                'tier' => 'free',
                'name' => tamrank__('feature_xml_sitemap_name', 'XML Sitemap'),
                'category' => 'technisch',
            ],
            'redirect_checker' => [
                'tier' => 'free',
                'name' => tamrank__('feature_redirect_checker_name', 'Redirect Checker'),
                'category' => 'technisch',
            ],
            'redirect_suggestions_basic' => [
                'tier' => 'free',
                'name' => tamrank__('feature_redirect_suggestions_basic_name', 'Auto Redirect Suggestions (Basic)'),
                'category' => 'technisch',
            ],
            'auto_redirect_on_delete' => [
                'tier' => 'free',
                'name' => tamrank__('feature_auto_redirect_on_delete_name', 'Auto-redirect on delete'),
                'category' => 'technisch',
            ],
            '404_monitor' => [
                'tier' => 'free',
                'name' => tamrank__('feature_404_monitor_name', '404 Monitor'),
                'category' => 'technisch',
            ],
            'canonical_url' => [
                'tier' => 'free',
                'name' => tamrank__('feature_canonical_url_name', 'Canonical URL'),
                'category' => 'technisch',
            ],
            'rss_optimization' => [
                'tier' => 'free',
                'name' => tamrank__('feature_rss_optimization_name', 'RSS Feed Optimisation'),
                'category' => 'technisch',
            ],
            'html_sitemap' => [
                'tier' => 'free',
                'name' => tamrank__('feature_html_sitemap_name', 'HTML Sitemap'),
                'category' => 'technisch',
            ],
            'breadcrumbs' => [
                'tier' => 'free',
                'name' => tamrank__('feature_breadcrumbs_name', 'Breadcrumbs'),
                'category' => 'technisch',
            ],
            'htaccess_editor' => [
                'tier' => 'free',
                'name' => tamrank__('feature_htaccess_editor_name', '.htaccess Editor'),
                'category' => 'technisch',
            ],
            'migration_wizard' => [
                'tier' => 'free',
                'name' => tamrank__('feature_migration_wizard_name', 'Migration Wizard'),
                'category' => 'technisch',
            ],

            // Images
            'auto_alt_templates' => [
                'tier' => 'free',
                'name' => tamrank__('feature_auto_alt_templates_name', 'Automatic Alt Text'),
                'category' => 'images',
            ],
            'bulk_alt_existing_media' => [
                'tier' => 'free',
                'name' => tamrank__('feature_bulk_alt_existing_media_name', 'Bulk Alt Text for Existing Media'),
                'category' => 'images',
            ],
            'webp_conversion' => [
                'tier' => 'free',
                'name' => tamrank__('feature_webp_conversion_name', 'WebP Conversion'),
                'category' => 'images',
            ],

            // Indexering (FREE)
            'auto_indexing' => [
                'tier' => 'free',
                'name' => tamrank__('feature_auto_indexing_name', 'Auto-Indexing on Publish'),
                'category' => 'indexering',
            ],
            'manual_index_request' => [
                'tier' => 'free',
                'name' => tamrank__('feature_manual_index_request_name', 'Manual Request Indexing'),
                'category' => 'indexering',
            ],
            'indexnow' => [
                'tier' => 'free',
                'name' => tamrank__('feature_indexnow_name', 'IndexNow'),
                'category' => 'indexering',
            ],

            // Analyse (FREE)
            'internal_link_graph' => [
                'tier' => 'free',
                'name' => tamrank__('feature_internal_link_graph_name', 'Internal Link Graph'),
                'category' => 'analyse',
            ],
            // Third REG-02 entry. The scanner and detector are unconditional
            // FREE code (includes/class-tamrank-outdated-scanner.php:44) and the
            // result is its own task group on the dashboard (dashboard.php:1019).
            'outdated_content' => [
                'tier' => 'free',
                'name' => tamrank__('feature_outdated_content_name', 'Outdated Content Detection'),
                'category' => 'analyse',
            ],

            // Google Search Console (FREE tier)
            'gsc_connect' => [
                'tier' => 'free',
                'name' => tamrank__('feature_gsc_connect_name', 'Search Console Connect'),
                'category' => 'analyse',
            ],
            'gsc_dashboard_basic' => [
                'tier' => 'free',
                'name' => tamrank__('feature_gsc_dashboard_basic_name', 'Search Console Dashboard (7d/28d)'),
                'category' => 'analyse',
            ],

            // ========================================
            // PRO FEATURES
            // ========================================

            // AI Features
            'ai_meta_generator' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_ai_meta_generator_name', 'AI Meta Generator'),
                'category' => 'ai',
            ],
            'ai_schema_suggestor' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_ai_schema_suggestor_name', 'AI Schema Suggestor'),
                'category' => 'ai',
            ],
            'ai_internal_links' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_ai_internal_links_name', 'AI Internal Links'),
                'category' => 'ai',
            ],
            'vision_alt_text' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_vision_alt_text_name', 'Vision AI Alt Text'),
                'category' => 'ai',
            ],
            'ai_brand_profile' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_ai_brand_profile_name', 'AI Brand Profile & Tone'),
                'category' => 'ai',
            ],

            // Geavanceerde Redirects
            'smart_matching_v2' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_smart_matching_v2_name', 'Smart Matching v2'),
                'category' => 'redirects',
            ],
            'redirect_learning_engine' => [
                'tier' => 'free',
                'name' => tamrank__('feature_redirect_learning_engine_name', 'Redirect Learning Engine'),
                'category' => 'redirects',
            ],
            'regex_redirects' => [
                'tier' => 'free',
                'name' => tamrank__('feature_regex_redirects_name', 'Regex Redirects'),
                'category' => 'redirects',
            ],
            'redirect_chain_detector' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_redirect_chain_detector_name', 'Redirect Chain Detector & Auto-fix'),
                'category' => 'redirects',
            ],

            // Search Console — split in gsc_connect / gsc_dashboard_basic (FREE) and gsc_dashboard_extended / gsc_page_insights (PRO)
            'gsc_dashboard_extended' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_gsc_dashboard_extended_name', 'Search Console Extended Periods'),
                'category' => 'analyse',
            ],
            'gsc_page_insights' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_gsc_page_insights_name', 'Page Insights'),
                'category' => 'analyse',
            ],

            // Analyse
            'pagespeed_analysis' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_pagespeed_analysis_name', 'PageSpeed Analysis'),
                'category' => 'analyse',
            ],
            'seo_audit' => [
                'tier' => 'free',
                'name' => tamrank__('feature_seo_audit_name', 'SEO Audit'),
                'category' => 'analyse',
            ],
            'competitor_analysis' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_competitor_analysis_name', 'Competitor Analysis'),
                'category' => 'analyse',
            ],
            'priority_actions' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_priority_actions_name', 'Priority Actions Dashboard'),
                'category' => 'analyse',
            ],
            'change_tracker' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_change_tracker_name', 'SEO Change Tracker'),
                'category' => 'analyse',
            ],
            'position_stability' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_position_stability_name', 'Position Stability'),
                'category' => 'analyse',
            ],
            'keyword_potential' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_keyword_potential_name', 'Keyword Potential'),
                'category' => 'analyse',
            ],
            'crux_data' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_crux_data_name', 'CrUX Real User Data'),
                'category' => 'analyse',
            ],

            // Indexering (PRO)
            'index_status_column' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_index_status_column_name', 'Index Status Column'),
                'category' => 'indexering',
            ],
            'auto_index_bulk_scan' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_auto_index_bulk_scan_name', 'Auto Index Status Bulk Scan'),
                'category' => 'indexering',
            ],

            // REST API (PRO)
            'rest_api_unlimited_writes' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_rest_api_unlimited_writes_name', 'REST API Write Access'),
                'category' => 'api',
            ],
            'rest_api_batch' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_rest_api_batch_name', 'REST API Batch Writes'),
                'category' => 'api',
            ],

            // Topical Authority
            'topical_authority_map' => [
                'tier' => 'pro',
                'name' => tamrank__('feature_topical_authority_map_name', 'Topical Authority Map'),
                'category' => 'topical_authority',
            ],

            // Schema
            'schema_builder' => [
                'tier' => 'free',
                'name' => tamrank__('feature_schema_builder_name', 'Schema Builder'),
                'category' => 'schema',
            ],
            'schema_templates' => [
                'tier' => 'free',
                'name' => tamrank__('feature_schema_templates_name', 'Schema Templates'),
                'category' => 'schema',
            ],
            'auto_schema_detection' => [
                'tier' => 'free',
                'name' => tamrank__('feature_auto_schema_detection_name', 'Auto Schema Detection'),
                'category' => 'schema',
            ],
            'merchant_schema' => [
                'tier' => 'free',
                'name' => tamrank__('feature_merchant_schema_name', 'Webshop listing'),
                'category' => 'schema',
            ],
            'social_fallback_image' => [
                'tier' => 'free',
                'name' => tamrank__('feature_social_fallback_image_name', 'Fallback share image'),
                'category' => 'schema',
            ],

        ];
    }

    /**
     * Check if user can access a feature
     *
     * @param string $feature_id Feature identifier
     * @return bool True if feature is accessible
     */
    public function can_use_feature($feature_id)
    {
        // Feature doesn't exist - deny access
        if (!isset($this->features[$feature_id])) {
            return false;
        }

        $feature = $this->features[$feature_id];

        // Free features are always accessible
        if ($feature['tier'] === 'free') {
            return true;
        }

        // Pro features require active license
        return $this->is_pro_active();
    }

    /**
     * Check if Pro is active (license is valid)
     *
     * SINGLE SOURCE OF TRUTH for "is PRO active?". All other readers
     * (LicenseManager::is_license_active, tam_rank_license_active, tamrank_is_pro)
     * delegate here so the presence-guard below cannot be bypassed.
     *
     * Requires BOTH the persisted premium_active flag AND the PRO add-on to be
     * present: TAMRANK_PRO_VERSION is defined at file-scope in tam-rank-pro.php,
     * so a missing add-on means the constant is undefined. This guard means a
     * stale premium_active option on a FREE-only install (e.g. an ex-PRO
     * downgrade where the add-on was removed) can never re-enable PRO gates.
     * premium_active is PRO-owned; the constant is the FREE-side contract that
     * the owner exists. No fallbacks or API calls.
     *
     * @return bool
     */
    public function is_pro_active()
    {
        return (bool) tam_rank_cached_option('tam_rank_premium_active', false)
            && defined('TAMRANK_PRO_VERSION');
    }

    /**
     * Get all features
     *
     * @return array
     */
    public function get_all_features()
    {
        return $this->features;
    }
}

/**
 * Helper function to check feature access
 *
 * @param string $feature_id Feature identifier
 * @return bool
 */
function tamrank_can_use($feature_id)
{
    return FreemiumManager::get_instance()->can_use_feature($feature_id);
}

/**
 * Helper function to check if Pro is active
 *
 * @return bool
 */
function tamrank_is_pro()
{
    return FreemiumManager::get_instance()->is_pro_active();
}
