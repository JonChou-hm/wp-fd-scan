<?php
/**
 * Plugin Name: Ruxo SEO
 * Plugin URI: https://ruxoseo.com/
 * Version: 16.10.2
 * Description: AI-powered SEO for WooCommerce — bulk-generate metadata, sync Google Merchant Center, and optimize for AI search engines.
 * Author: Ruxo SEO Team
 * Author URI: https://rocreativ.com/
 * Text Domain: ruxoseo
 * License: GPLv2 or later
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Support: contact@ruxoseo.com
 */

if (!defined('ABSPATH'))
    exit;

// Constants
define('RUXOSEO_VERSION', '16.10.2');
define('RUXOSEO_DIR', plugin_dir_path(__FILE__));
define('RUXOSEO_URL', plugin_dir_url(__FILE__));
define('RUXOSEO_BASENAME', plugin_basename(__FILE__));

// Manual file loading - NO AUTOLOADER
// This guarantees it will work on any server

// Load traits first
if (file_exists(RUXOSEO_DIR . 'traits/trait-singleton.php')) require_once RUXOSEO_DIR . 'traits/trait-singleton.php';
if (file_exists(RUXOSEO_DIR . 'traits/trait-ajax-handler.php')) require_once RUXOSEO_DIR . 'traits/trait-ajax-handler.php';

// Load security
if (file_exists(RUXOSEO_DIR . 'security/class-encryption.php')) require_once RUXOSEO_DIR . 'security/class-encryption.php';
if (file_exists(RUXOSEO_DIR . 'security/class-rate-limiter.php')) require_once RUXOSEO_DIR . 'security/class-rate-limiter.php';
if (file_exists(RUXOSEO_DIR . 'security/class-idor-guard.php')) require_once RUXOSEO_DIR . 'security/class-idor-guard.php';
if (file_exists(RUXOSEO_DIR . 'security/class-sanitizer.php')) require_once RUXOSEO_DIR . 'security/class-sanitizer.php';
if (file_exists(RUXOSEO_DIR . 'security/class-security-scanner.php')) require_once RUXOSEO_DIR . 'security/class-security-scanner.php';

// Load core
if (file_exists(RUXOSEO_DIR . 'includes/class-installer.php')) require_once RUXOSEO_DIR . 'includes/class-installer.php';
if (file_exists(RUXOSEO_DIR . 'includes/class-plugin.php')) require_once RUXOSEO_DIR . 'includes/class-plugin.php';
if (file_exists(RUXOSEO_DIR . 'includes/class-logger.php')) require_once RUXOSEO_DIR . 'includes/class-logger.php'; // Logger
if (file_exists(RUXOSEO_DIR . 'includes/class-ajax-handlers.php')) require_once RUXOSEO_DIR . 'includes/class-ajax-handlers.php';
if (file_exists(RUXOSEO_DIR . 'includes/class-migration-ajax.php')) require_once RUXOSEO_DIR . 'includes/class-migration-ajax.php'; // Migration AJAX

// Load Migration Engine
if (file_exists(RUXOSEO_DIR . 'includes/migration/class-abstract-importer.php')) require_once RUXOSEO_DIR . 'includes/migration/class-abstract-importer.php';
if (file_exists(RUXOSEO_DIR . 'includes/migration/class-yoast-importer.php')) require_once RUXOSEO_DIR . 'includes/migration/class-yoast-importer.php';
if (file_exists(RUXOSEO_DIR . 'includes/migration/class-rankmath-importer.php')) require_once RUXOSEO_DIR . 'includes/migration/class-rankmath-importer.php';
if (file_exists(RUXOSEO_DIR . 'includes/migration/class-migration-manager.php')) require_once RUXOSEO_DIR . 'includes/migration/class-migration-manager.php';

// Load admin (only if in admin)
if (is_admin()) {
    if (file_exists(RUXOSEO_DIR . 'admin/class-admin-menu.php')) require_once RUXOSEO_DIR . 'admin/class-admin-menu.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-dashboard-page.php')) require_once RUXOSEO_DIR . 'admin/class-dashboard-page.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-dashboard-widgets.php')) require_once RUXOSEO_DIR . 'admin/class-dashboard-widgets.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-settings-page.php')) require_once RUXOSEO_DIR . 'admin/class-settings-page.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-about-page.php')) require_once RUXOSEO_DIR . 'admin/class-about-page.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-meta-box.php')) require_once RUXOSEO_DIR . 'admin/class-meta-box.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-taxonomy-meta.php')) require_once RUXOSEO_DIR . 'admin/class-taxonomy-meta.php'; // New Taxonomy Meta
    if (file_exists(RUXOSEO_DIR . 'admin/class-migration-page.php')) require_once RUXOSEO_DIR . 'admin/class-migration-page.php'; // Migration UI
    if (file_exists(RUXOSEO_DIR . 'admin/class-bulk-actions.php')) require_once RUXOSEO_DIR . 'admin/class-bulk-actions.php'; // Bulk Actions
    if (file_exists(RUXOSEO_DIR . 'admin/class-seo-score.php')) require_once RUXOSEO_DIR . 'admin/class-seo-score.php'; // SEO Score Semafor
    if (file_exists(RUXOSEO_DIR . 'admin/class-geo-monitor.php')) require_once RUXOSEO_DIR . 'admin/class-geo-monitor.php'; // GEO Monitor
    if (file_exists(RUXOSEO_DIR . 'admin/class-gsc-dashboard.php')) require_once RUXOSEO_DIR . 'admin/class-gsc-dashboard.php'; // GSC Dashboard
    if (file_exists(RUXOSEO_DIR . 'admin/class-seo-oracle.php')) require_once RUXOSEO_DIR . 'admin/class-seo-oracle.php'; // SEO Oracle
    if (file_exists(RUXOSEO_DIR . 'admin/class-bulk-generate-page.php')) require_once RUXOSEO_DIR . 'admin/class-bulk-generate-page.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-instant-indexing-page.php')) require_once RUXOSEO_DIR . 'admin/class-instant-indexing-page.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-csv-manager.php')) require_once RUXOSEO_DIR . 'admin/class-csv-manager.php';
    if (file_exists(RUXOSEO_DIR . 'admin/class-ai-overview-monitor.php')) require_once RUXOSEO_DIR . 'admin/class-ai-overview-monitor.php';
}

// Load API
if (file_exists(RUXOSEO_DIR . 'api/class-openai.php')) require_once RUXOSEO_DIR . 'api/class-openai.php';
if (file_exists(RUXOSEO_DIR . 'api/class-gemini.php')) require_once RUXOSEO_DIR . 'api/class-gemini.php';
if (file_exists(RUXOSEO_DIR . 'api/class-wp-ai-client-provider.php')) require_once RUXOSEO_DIR . 'api/class-wp-ai-client-provider.php';
if (file_exists(RUXOSEO_DIR . 'api/class-ai-factory.php')) require_once RUXOSEO_DIR . 'api/class-ai-factory.php';
if (file_exists(RUXOSEO_DIR . 'api/class-indexnow.php')) require_once RUXOSEO_DIR . 'api/class-indexnow.php';
if (file_exists(RUXOSEO_DIR . 'api/class-keyword-trends.php')) require_once RUXOSEO_DIR . 'api/class-keyword-trends.php';
if (file_exists(RUXOSEO_DIR . 'api/class-google-oauth.php')) require_once RUXOSEO_DIR . 'api/class-google-oauth.php';
if (file_exists(RUXOSEO_DIR . 'api/class-google-search-console.php')) require_once RUXOSEO_DIR . 'api/class-google-search-console.php';
if (file_exists(RUXOSEO_DIR . 'api/class-google-business-profile.php')) require_once RUXOSEO_DIR . 'api/class-google-business-profile.php'; // Google Business Profile (Local SEO)
if (file_exists(RUXOSEO_DIR . 'api/class-google-merchant.php')) require_once RUXOSEO_DIR . 'api/class-google-merchant.php'; // New GMC
if (file_exists(RUXOSEO_DIR . 'api/class-bing-webmaster.php')) require_once RUXOSEO_DIR . 'api/class-bing-webmaster.php';
if (file_exists(RUXOSEO_DIR . 'api/class-google-analytics.php')) require_once RUXOSEO_DIR . 'api/class-google-analytics.php';
if (file_exists(RUXOSEO_DIR . 'api/class-google-indexing.php')) require_once RUXOSEO_DIR . 'api/class-google-indexing.php';

// Load Generators
if (file_exists(RUXOSEO_DIR . 'generators/class-seo-generator.php')) require_once RUXOSEO_DIR . 'generators/class-seo-generator.php';
if (file_exists(RUXOSEO_DIR . 'generators/class-faq-generator.php')) require_once RUXOSEO_DIR . 'generators/class-faq-generator.php';
if (file_exists(RUXOSEO_DIR . 'generators/class-schema-generator.php')) require_once RUXOSEO_DIR . 'generators/class-schema-generator.php'; // Advanced Schema
if (file_exists(RUXOSEO_DIR . 'generators/class-image-optimizer.php')) require_once RUXOSEO_DIR . 'generators/class-image-optimizer.php';

// Load Features
if (file_exists(RUXOSEO_DIR . 'features/class-schema-output.php')) require_once RUXOSEO_DIR . 'features/class-schema-output.php';
if (file_exists(RUXOSEO_DIR . 'features/class-image-sitemap.php')) require_once RUXOSEO_DIR . 'features/class-image-sitemap.php';
if (file_exists(RUXOSEO_DIR . 'features/class-seo-frontend.php')) require_once RUXOSEO_DIR . 'features/class-seo-frontend.php';
if (file_exists(RUXOSEO_DIR . 'features/class-llms-txt.php')) require_once RUXOSEO_DIR . 'features/class-llms-txt.php';
if (file_exists(RUXOSEO_DIR . 'features/class-redirect-manager.php')) require_once RUXOSEO_DIR . 'features/class-redirect-manager.php';
if (file_exists(RUXOSEO_DIR . 'features/class-technical-seo.php')) require_once RUXOSEO_DIR . 'features/class-technical-seo.php';
if (file_exists(RUXOSEO_DIR . 'features/class-datalayer.php')) require_once RUXOSEO_DIR . 'features/class-datalayer.php'; // New Tracking Module
if (file_exists(RUXOSEO_DIR . 'features/class-google-ads.php')) require_once RUXOSEO_DIR . 'features/class-google-ads.php'; // Google Ads Tracking
if (file_exists(RUXOSEO_DIR . 'features/class-google-analytics.php')) require_once RUXOSEO_DIR . 'features/class-google-analytics.php'; // GA4 Tracking
if (file_exists(RUXOSEO_DIR . 'features/class-ga4-ecommerce.php')) require_once RUXOSEO_DIR . 'features/class-ga4-ecommerce.php'; // GA4 Ecommerce Tracking
if (file_exists(RUXOSEO_DIR . 'features/class-facebook-pixel.php')) require_once RUXOSEO_DIR . 'features/class-facebook-pixel.php'; // Facebook Pixel Tracking
// GEO Features (v14.1)
if (file_exists(RUXOSEO_DIR . 'features/class-ai-context.php')) require_once RUXOSEO_DIR . 'features/class-ai-context.php';
if (file_exists(RUXOSEO_DIR . 'features/class-breadcrumb-schema.php')) require_once RUXOSEO_DIR . 'features/class-breadcrumb-schema.php';
if (file_exists(RUXOSEO_DIR . 'features/class-rank-tracker.php')) require_once RUXOSEO_DIR . 'features/class-rank-tracker.php';
if (file_exists(RUXOSEO_DIR . 'features/class-link-whisperer.php')) require_once RUXOSEO_DIR . 'features/class-link-whisperer.php';
if (file_exists(RUXOSEO_DIR . 'features/class-multi-keyword.php')) require_once RUXOSEO_DIR . 'features/class-multi-keyword.php';
if (file_exists(RUXOSEO_DIR . 'features/class-cornerstone.php')) require_once RUXOSEO_DIR . 'features/class-cornerstone.php';
if (file_exists(RUXOSEO_DIR . 'features/class-video-sitemap.php')) require_once RUXOSEO_DIR . 'features/class-video-sitemap.php';
if (file_exists(RUXOSEO_DIR . 'features/class-news-sitemap.php')) require_once RUXOSEO_DIR . 'features/class-news-sitemap.php';
if (file_exists(RUXOSEO_DIR . 'features/class-webhook-manager.php')) require_once RUXOSEO_DIR . 'features/class-webhook-manager.php';

// Load textdomain and filter locale for ruxoseo.
// The plugin's source strings are in English (WordPress.org standard).
// Romanian is provided as a translation (ruxoseo-ro_RO.mo).
add_action('plugins_loaded', function() {
    $saved_lang = get_option('ruxoseo_plugin_language', 'en');
    // Only load a translation file when a non-English language is selected.
    // English needs no .mo — the source strings are already English.
    if ($saved_lang !== 'en') {
        // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
        load_plugin_textdomain('ruxoseo', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
}, 5);

add_filter('plugin_locale', function($locale, $domain) {
    if ($domain === 'ruxoseo') {
        $saved_lang = get_option('ruxoseo_plugin_language', 'en');
        if ($saved_lang === 'ro') {
            return 'ro_RO';
        }
        // For English (default), keep whatever the site uses; no .mo is loaded
        // so the English source strings display as-is.
    }
    return $locale;
}, 10, 2);

// Initialize plugin
add_action('plugins_loaded', function () {
    try {
        if (class_exists('RuxoSEO\Plugin')) {
            RuxoSEO\Plugin::instance();

            // Init Redirect Manager
            if (class_exists('RuxoSEO\Features\Redirect_Manager')) {
                new RuxoSEO\Features\Redirect_Manager();
            }

            // Init Technical SEO (Sitemap/Robots/404)
            if (class_exists('RuxoSEO\Features\Technical_SEO')) {
                new RuxoSEO\Features\Technical_SEO();
            }

            // Init DataLayer Tracking
            if (class_exists('RuxoSEO\Features\DataLayer')) {
                new RuxoSEO\Features\DataLayer();
            }

            // Init Google Ads Tracking
            if (class_exists('RuxoSEO\Features\Google_Ads')) {
                new RuxoSEO\Features\Google_Ads();
            }

            // Init GA4
            if (class_exists('RuxoSEO\Features\Google_Analytics')) {
                new RuxoSEO\Features\Google_Analytics();
            }

            // Init GA4 Ecommerce
            if (class_exists('RuxoSEO\Features\GA4_Ecommerce')) {
                new RuxoSEO\Features\GA4_Ecommerce();
            }

            // Init Facebook Pixel
            if (class_exists('RuxoSEO\Features\Facebook_Pixel')) {
                new RuxoSEO\Features\Facebook_Pixel();
            }

            // Init GEO Features (v14.1)
            if (class_exists('RuxoSEO\Features\AI_Context_Generator')) {
                new RuxoSEO\Features\AI_Context_Generator();
            }
            if (class_exists('RuxoSEO\Features\Breadcrumb_Schema')) {
                new RuxoSEO\Features\Breadcrumb_Schema();
            }
            if (is_admin() && class_exists('RuxoSEO\Admin\GEO_Monitor')) {
                new RuxoSEO\Admin\GEO_Monitor();
            }
            // Init GSC Dashboard (AJAX handlers activi și pe pagini non-admin)
            if (class_exists('RuxoSEO\Admin\GSC_Dashboard')) {
                new RuxoSEO\Admin\GSC_Dashboard();
            }

            // Init Rank Tracker
            if (class_exists('RuxoSEO\Features\Rank_Tracker')) {
                new RuxoSEO\Features\Rank_Tracker();
            }

            // Init Link Whisperer
            if (class_exists('RuxoSEO\Features\Link_Whisperer')) {
                new RuxoSEO\Features\Link_Whisperer();
            }

            // Init SEO Oracle (AJAX handlers)
            if (class_exists('RuxoSEO\Admin\SEO_Oracle')) {
                new RuxoSEO\Admin\SEO_Oracle();
            }

            // Init Dashboard Page (AJAX handlers)
            if (class_exists('RuxoSEO\Admin\Dashboard_Page')) {
                new RuxoSEO\Admin\Dashboard_Page();
            }

            // Init Migration
            if (is_admin()) {
                if (class_exists('RuxoSEO\Admin\Migration_Page')) {
                    new RuxoSEO\Admin\Migration_Page();
                }
                if (class_exists('RuxoSEO\Includes\Migration_AJAX')) {
                    new RuxoSEO\Includes\Migration_AJAX();
                }
                if (class_exists('RuxoSEO\Admin\Bulk_Actions')) {
                    new RuxoSEO\Admin\Bulk_Actions();
                }
                if (class_exists('RuxoSEO\Admin\Taxonomy_Meta_Box')) {
                    new RuxoSEO\Admin\Taxonomy_Meta_Box();
                }
            }
        } else {
            throw new Exception('Plugin class still not found after manual loading');
        }
    } catch (Exception $e) {
        add_action('admin_notices', function () use ($e) {
            ?>
            <div class="notice notice-error">
                <p><strong>Ruxo SEO Error:</strong>
                    <?php echo esc_html($e->getMessage()); ?>
                </p>
                <p><strong>Plugin Directory:</strong>
                    <?php echo esc_html(RUXOSEO_DIR); ?>
                </p>
                <p><strong>Plugin file exists:</strong>
                    <?php echo file_exists(RUXOSEO_DIR . 'includes/class-plugin.php') ? 'YES' : 'NO'; ?>
                </p>
            </div>
            <?php
        });
    }
}, 10);

// Activation
register_activation_hook(__FILE__, function ($network_wide = false) {
    try {
        if (class_exists('RuxoSEO\Installer')) {
            RuxoSEO\Installer::activate($network_wide);
        }

        // Ensure the IndexNow virtual key route is flushed in on next init.
        update_option('ruxoseo_indexnow_flush_needed', '1');

        set_transient('ruxoseo_activated', true, 60);
    } catch (Exception $e) {
        wp_die('Activation failed: ' . esc_html($e->getMessage()) . '<br><br><a href="' . esc_url(admin_url('plugins.php')) . '">Back to Plugins</a>');
    }
});

// Deactivation
register_deactivation_hook(__FILE__, function () {
    try {
        if (class_exists('RuxoSEO\Installer')) {
            RuxoSEO\Installer::deactivate();
        }
    } catch (Exception $e) {
        // Silently fail on deactivation
    }
});

// Multisite: Initialize new sub-sites automatically
add_action('wpmu_new_blog', function ($blog_id) {
    if (class_exists('RuxoSEO\Installer')) {
        RuxoSEO\Installer::new_blog_init($blog_id);
    }
});

// Register Virtual Locations CPT
add_action('init', function () {
    register_post_type('ruxo_location', [
        'labels' => [
            'name'               => __('Local SEO Locations', 'ruxoseo'),
            'singular_name'      => __('Local SEO Location', 'ruxoseo'),
            'menu_name'          => __('Locations (Local SEO)', 'ruxoseo'),
            'name_admin_bar'     => __('Local SEO Location', 'ruxoseo'),
            'add_new'            => __('Add Location', 'ruxoseo'),
            'add_new_item'       => __('Add New Location', 'ruxoseo'),
            'new_item'           => __('New Location', 'ruxoseo'),
            'edit_item'          => __('Edit Location', 'ruxoseo'),
            'view_item'          => __('View Location', 'ruxoseo'),
            'all_items'          => __('All Locations', 'ruxoseo'),
            'search_items'       => __('Search Locations', 'ruxoseo'),
            'parent_item_colon'  => __('Parent Locations:', 'ruxoseo'),
            'not_found'          => __('No locations found.', 'ruxoseo'),
            'not_found_in_trash' => __('No locations found in the Trash.', 'ruxoseo')
        ],
        'public'             => true,
        'publicly_queryable' => true,
        'show_ui'            => true,
        'show_in_menu'       => false,
        'query_var'          => true,
        'rewrite'            => ['slug' => 'locatii-seo'],
        'capability_type'    => 'post',
        'has_archive'        => true,
        'hierarchical'       => false,
        'menu_position'      => null,
        'supports'           => ['title', 'editor', 'thumbnail', 'excerpt']
    ]);
});

// Shortcode to list locations in grid format
add_shortcode('ruxoseo_locations', function () {
    $query = new \WP_Query([
        'post_type'      => 'ruxo_location',
        'post_status'    => 'publish',
        'posts_per_page' => -1
    ]);
    if (!$query->have_posts()) {
        return '<p>' . esc_html__('No locations found.', 'ruxoseo') . '</p>';
    }

    $html = '<div class="ruxoseo-locations-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:20px;margin:20px 0;">';
    while ($query->have_posts()) {
        $query->the_post();
        $id = get_the_ID();
        $addr = get_post_meta($id, '_ruxoseo_local_address', true);
        $city = get_post_meta($id, '_ruxoseo_local_city', true);
        $postal = get_post_meta($id, '_ruxoseo_local_postal_code', true);
        $phone = get_post_meta($id, '_ruxoseo_local_phone', true);
        $hours = get_post_meta($id, '_ruxoseo_local_opening_hours', true);
        $price = get_post_meta($id, '_ruxoseo_local_price_range', true);

        $html .= '<div class="location-card" style="background:#0f172a;border:1px solid #7C3AED;border-radius:8px;padding:20px;box-shadow:0 0 10px rgba(124,58,237,0.15);color:#fff;font-family:sans-serif;">';
        $html .= '<h3 style="margin-top:0;color:#8B5CF6;">' . esc_html(get_the_title()) . '</h3>';
        $html .= '<p><strong>📍 ' . esc_html__('Address:', 'ruxoseo') . '</strong> ' . esc_html($addr) . ', ' . esc_html($city) . ' ' . esc_html($postal) . '</p>';
        if ($phone) {
            $html .= '<p><strong>📞 ' . esc_html__('Phone:', 'ruxoseo') . '</strong> ' . esc_html($phone) . '</p>';
        }
        if ($hours) {
            $html .= '<p><strong>🕒 ' . esc_html__('Schedule:', 'ruxoseo') . '</strong> ' . esc_html($hours) . '</p>';
        }
        if ($price) {
            $html .= '<p><strong>💰 ' . esc_html__('Price range:', 'ruxoseo') . '</strong> ' . esc_html($price) . '</p>';
        }
        $html .= '</div>';
    }
    $html .= '</div>';
    wp_reset_postdata();
    return $html;
});

// Auto-display location details on single location pages
add_filter('the_content', function ($content) {
    if (is_singular('ruxo_location')) {
        $id = get_the_ID();
        $addr = get_post_meta($id, '_ruxoseo_local_address', true);
        $city = get_post_meta($id, '_ruxoseo_local_city', true);
        $postal = get_post_meta($id, '_ruxoseo_local_postal_code', true);
        $phone = get_post_meta($id, '_ruxoseo_local_phone', true);
        $hours = get_post_meta($id, '_ruxoseo_local_opening_hours', true);
        $price = get_post_meta($id, '_ruxoseo_local_price_range', true);

        $meta_html = '<div class="ruxoseo-location-details" style="background:#f8f9fa;border:1px solid #e2e4e7;border-radius:6px;padding:20px;margin-top:20px;color:#1d2327;">';
        $meta_html .= '<h4 style="margin-top:0;color:#2271b1;">📍 ' . esc_html__('Location Details', 'ruxoseo') . '</h4>';
        $meta_html .= '<p><strong>' . esc_html__('Address:', 'ruxoseo') . '</strong> ' . esc_html($addr) . ', ' . esc_html($city) . ' ' . esc_html($postal) . '</p>';
        if ($phone) {
            $meta_html .= '<p><strong>' . esc_html__('Phone:', 'ruxoseo') . '</strong> ' . esc_html($phone) . '</p>';
        }
        if ($hours) {
            $meta_html .= '<p><strong>' . esc_html__('Schedule:', 'ruxoseo') . '</strong> ' . esc_html($hours) . '</p>';
        }
        if ($price) {
            $meta_html .= '<p><strong>' . esc_html__('Prices:', 'ruxoseo') . '</strong> ' . esc_html($price) . '</p>';
        }
        $meta_html .= '</div>';
        $content .= $meta_html;
    }
    return $content;
});
