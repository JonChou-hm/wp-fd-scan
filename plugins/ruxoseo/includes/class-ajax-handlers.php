<?php
/**
 * AJAX Handlers Class
 *
 * @package RuxoSEO\Includes
 * @since 16.1.0
 */

namespace RuxoSEO\Includes;

use RuxoSEO\Generators\SEO_Generator;
use RuxoSEO\Generators\FAQ_Generator;
use RuxoSEO\Generators\Image_Optimizer;
use RuxoSEO\Security\Rate_Limiter;
use RuxoSEO\Security\IDOR_Guard;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AJAX Handlers class
 */
class AJAX_Handlers
{
    use \RuxoSEO\Traits\AJAX_Handler;

    /**
     * Rate limiter instance
     *
     * @var Rate_Limiter
     */
    private $rate_limiter;

    /**
     * IDOR guard instance
     *
     * @var IDOR_Guard
     */
    private $idor_guard;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->rate_limiter = new Rate_Limiter();
        $this->idor_guard = new IDOR_Guard();

        // Register AJAX handlers
        add_action('wp_ajax_ruxoseo_generate_all', [$this, 'generate_all']);
        add_action('wp_ajax_ruxoseo_generate_seo', [$this, 'generate_seo']);
        add_action('wp_ajax_ruxoseo_generate_faq', [$this, 'generate_faq']);
        add_action('wp_ajax_ruxoseo_generate_category', [$this, 'generate_category']);
        add_action('wp_ajax_ruxoseo_check_pagespeed', [$this, 'check_pagespeed']);
        add_action('wp_ajax_ruxoseo_run_pagespeed_audit', [$this, 'run_pagespeed_audit_manual']);
        add_action('wp_ajax_ruxoseo_reset_rate_limits', [$this, 'reset_rate_limits']);

        // Debug Logs Handlers
        add_action('wp_ajax_ruxoseo_download_logs', [$this, 'handle_download_logs']);
        add_action('wp_ajax_ruxoseo_clear_logs', [$this, 'handle_clear_logs']);
        add_action('wp_ajax_ruxoseo_run_diagnostics', [$this, 'handle_run_diagnostics']);
        add_action('wp_ajax_ruxoseo_ai_optimize', [$this, 'handle_ai_optimize']);
        add_action('wp_ajax_ruxoseo_keyword_trend', [$this, 'handle_keyword_trend']);
        add_action('wp_ajax_ruxoseo_get_crux', [$this, 'handle_get_crux']);
        add_action('wp_ajax_ruxoseo_save_card_order', [$this, 'handle_save_card_order']);

        // GMC Bulk Sync
        add_action('wp_ajax_ruxoseo_sync_gmc',          [$this, 'sync_all_gmc']);
        add_action('wp_ajax_ruxoseo_test_gmc',           [$this, 'test_gmc_connection']);
        add_action('wp_ajax_ruxoseo_gmc_diagnostics',    [$this, 'gmc_diagnostics']);
        add_action('wp_ajax_ruxoseo_gmc_ai_fix',         [$this, 'gmc_ai_fix']);

        // Google Business Profile (Local SEO)
        add_action('wp_ajax_ruxoseo_gbp_list_locations', [$this, 'gbp_list_locations']);
        add_action('wp_ajax_ruxoseo_gbp_import_location', [$this, 'gbp_import_location']);
        add_action('wp_ajax_ruxoseo_gbp_refresh_reviews', [$this, 'gbp_refresh_reviews']);

        // Rank Tracker Handlers
        add_action('wp_ajax_ruxoseo_get_tracked_keywords', [$this, 'get_tracked_keywords']);
        add_action('wp_ajax_ruxoseo_add_tracked_keyword',    [$this, 'add_tracked_keyword']);
        add_action('wp_ajax_ruxoseo_delete_tracked_keyword', [$this, 'delete_tracked_keyword']);
        add_action('wp_ajax_ruxoseo_refresh_tracked_ranks',  [$this, 'refresh_tracked_ranks']);

        // Link Whisperer Handlers
        add_action('wp_ajax_ruxoseo_scan_internal_links',  [$this, 'scan_internal_links']);
        add_action('wp_ajax_ruxoseo_apply_internal_link',  [$this, 'apply_internal_link']);

        // Redirect Manager Handlers
        add_action('wp_ajax_ruxoseo_add_redirect',    [$this, 'add_redirect']);
        add_action('wp_ajax_ruxoseo_delete_redirect', [$this, 'delete_redirect']);
        add_action('wp_ajax_ruxoseo_get_redirects',   [$this, 'get_redirects']);

        // Google Indexing & Bulk AI Generation Handlers
        add_action('wp_ajax_ruxoseo_google_indexing_push', [$this, 'google_indexing_push']);
        add_action('wp_ajax_ruxoseo_bulk_ai_generate',     [$this, 'bulk_ai_generate']);
        add_action('wp_ajax_ruxoseo_restore_revision',     [$this, 'restore_revision']);
    }

    /**
     * GMC Bulk Sync
     */
    public function sync_all_gmc()
    {
        try {
            $this->verify_ajax('ruxoseo_gmc_sync', 'nonce');

            if (!current_user_can('manage_options')) {
                $this->send_error('Insufficient permissions.');
            }

            $gmc = new \RuxoSEO\API\Google_Merchant_Center();

            if (!$gmc->is_active()) {
                $this->send_error(__('Google Merchant Center is not active. Check: Merchant ID filled in + Google account connected in Settings → Google Integration.', 'ruxoseo'));
            }

            // Test conexiunea înainte de sync
            $test = $gmc->test_connection();
            if (!$test['success']) {
                $this->send_error('Eroare conectare GMC: ' . $test['error']);
            }

            $query = new \WP_Query([
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => 20,
                'fields'         => 'ids',
                'meta_query'     => [[ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    'key'     => '_ruxoseo_gmc_synced',
                    'compare' => 'NOT EXISTS',
                ]],
            ]);

            $success_count = 0;
            $error_count   = 0;
            $error_details = []; // Primele 5 erori cu detalii

            foreach ($query->posts as $product_id) {
                $result = $gmc->sync_product($product_id);

                if ($result === true) {
                    $success_count++;
                } else {
                    $error_count++;
                    // Colectăm detalii pentru primele 5 erori
                    if (count($error_details) < 5 && is_array($result) && !empty($result['error'])) {
                        $error_details[] = 'Produs #' . $product_id . ': ' . $result['error'];
                    }
                }
            }

            // Totalul rămas după acest batch
            $total_remaining = max(0, $query->found_posts - $success_count - $error_count);

            $this->send_success([
                'success'       => $success_count,
                'errors'        => $error_count,
                'remaining'     => $total_remaining,
                'error_details' => $error_details,
                'merchant_name' => $test['name'] ?? '',
            ]);

        } catch (\Throwable $e) {
            $this->send_error(__('Unexpected error: ', 'ruxoseo') . $e->getMessage());
        }
    }

    /**
     * Test GMC connection (AJAX)
     */
    public function test_gmc_connection()
    {
        check_ajax_referer('ruxoseo_gmc_sync', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $gmc    = new \RuxoSEO\API\Google_Merchant_Center();
        $result = $gmc->test_connection();
        wp_send_json_success($result);
    }


    /**
     * Generate all content (SEO + FAQ)
     *
     * @return void
     */
    public function generate_all()
    {
        try {
            if (function_exists('set_time_limit')) {
                // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
                set_time_limit(120);
            }

            // Clean output buffer to prevent 500 errors from stray output
            if (ob_get_length()) {
                ob_clean();
            }

            // Verify nonce
            if (!check_ajax_referer('ruxoseo_generate', 'nonce', false)) {
                wp_send_json_error('Invalid nonce.');
            }

            // Check permissions
            if (!current_user_can('edit_posts')) {
                wp_send_json_error('Insufficient permissions.');
            }

            // Get product ID
            $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;

            if (!$product_id) {
                wp_send_json_error('ID produs invalid.');
            }

            // Check IDOR
            if (!$this->idor_guard->can_edit_product($product_id)) {
                wp_send_json_error('Nu ai acces la acest produs.');
            }

            // Rate limiting
            if (!$this->rate_limiter->check(get_current_user_id(), 'generate_all', 100, 3600)) {
                $this->send_error(__('Too many requests. Try again in 1 hour.', 'ruxoseo'));
            }

            // Get options
            $options = isset($_POST['options']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['options'])) : [];
            // Default to all if empty (legacy support)
            if (empty($options)) {
                $options = ['title', 'desc', 'keyword', 'tags', 'short_desc', 'long_desc', 'faq'];
            }

            // Generate SEO
            $seo_generator = new SEO_Generator();
            // Pass options to generator
            $seo_data = $seo_generator->generate($product_id, $options);

            // Optimize Images (using Focus Keyword) - Only if keyword is updated or generated
            if (in_array('keyword', $options)) {
                $image_optimizer = new Image_Optimizer();
                $focus_keyword = isset($seo_data['focus_keyword']) ? $seo_data['focus_keyword'] : '';
                $image_optimizer->force_optimize($product_id, $focus_keyword);
            }

            // Generate FAQ
            $faq_data = [];
            if (in_array('faq', $options)) {
                $faq_generator = new FAQ_Generator();
                $faq_data = $faq_generator->generate($product_id);
            }

            // Append FAQ to Long Description (only if both are generated)
            $long_desc = isset($seo_data['long_desc']) ? $seo_data['long_desc'] : '';

            // Safety: If long_desc is empty but should have been generated, use short_desc or a basic template
            if (empty($long_desc) && in_array('long_desc', $options)) {
                $product = wc_get_product($product_id);
                $name = $product ? $product->get_name() : 'Produs';
                $short = isset($seo_data['short_desc']) ? $seo_data['short_desc'] : '';

                $long_desc = "<h2>Despre {$name}</h2>\n" . ($short ?: "<p>Acest produs oferă o experiență de utilizare superioară și este conceput pentru a satisface nevoile dumneavoastră.</p>");

                // Add category link if missing in fallback
                $cats = wp_get_post_terms($product_id, 'product_cat');
                if (!empty($cats) && !is_wp_error($cats)) {
                    $cat_link = get_term_link($cats[0]);
                    $long_desc .= "\n<p>Descoperă mai multe în categoria <a href=\"{$cat_link}\">{$cats[0]->name}</a>.</p>";
                }
            }

            if (!empty($faq_data) && in_array('long_desc', $options)) {
                $long_desc .= "\n\n<div class=\"ruxoseo-faq-section\">\n<h2>Întrebări Frecvente</h2>\n";
                foreach ($faq_data['mainEntity'] as $item) {
                    $question = $item['name'];
                    $answer = $item['acceptedAnswer']['text'];
                    $long_desc .= "<h3>{$question}</h3>\n<p>{$answer}</p>\n";
                }
                $long_desc .= "</div>";
            }

            $this->send_success([
                'title' => isset($seo_data['title']) ? $seo_data['title'] : null,
                'description' => isset($seo_data['description']) ? $seo_data['description'] : null,
                'focus_keyword' => isset($seo_data['focus_keyword']) ? $seo_data['focus_keyword'] : null,
                'tags' => isset($seo_data['tags']) ? $seo_data['tags'] : null,
                'short_desc' => isset($seo_data['short_desc']) ? $seo_data['short_desc'] : null,
                'long_desc' => $long_desc ?: null,
                'faq' => !empty($faq_data) ? $faq_data : null
            ]);

        } catch (\Throwable $e) {
            wp_send_json_error('Eroare: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    /**
     * Generate SEO only
     *
     * @return void
     */
    public function generate_seo()
    {
        try {
            // Verify nonce
            $this->verify_ajax('ruxoseo_generate', 'nonce');

            // Check permissions
            if (!current_user_can('edit_posts')) {
                $this->send_error('Insufficient permissions.');
            }

            // Get product ID
            $product_id = $this->get_post_int('product_id');

            if (!$product_id) {
                $this->send_error('ID produs invalid.');
            }

            // Check IDOR
            if (!$this->idor_guard->can_edit_product($product_id)) {
                $this->send_error('Nu ai acces la acest produs.');
            }

            // Rate limiting
            if (!$this->rate_limiter->check(get_current_user_id(), 'generate_seo', 100, 3600)) {
                $this->send_error(__('Too many requests. Try again in 1 hour.', 'ruxoseo'));
            }

            $seo_generator = new SEO_Generator();
            $seo_data = $seo_generator->generate($product_id);

            // Optimize Images (using Focus Keyword)
            $image_optimizer = new Image_Optimizer();
            $focus_keyword = isset($seo_data['focus_keyword']) ? $seo_data['focus_keyword'] : '';
            $image_optimizer->force_optimize($product_id, $focus_keyword);

            $this->send_success([
                'title' => $seo_data['title'],
                'description' => $seo_data['description'],
                'focus_keyword' => isset($seo_data['focus_keyword']) ? $seo_data['focus_keyword'] : '',
                'tags' => isset($seo_data['tags']) ? $seo_data['tags'] : '',
                'short_desc' => isset($seo_data['short_desc']) ? $seo_data['short_desc'] : '',
                'long_desc' => isset($seo_data['long_desc']) ? $seo_data['long_desc'] : ''
            ]);

        } catch (\Throwable $e) {
            wp_send_json_error('Eroare: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    /**
     * Generate FAQ only
     *
     * @return void
     */
    public function generate_faq()
    {
        try {
            // Verify nonce
            $this->verify_ajax('ruxoseo_generate', 'nonce');

            // Check permissions
            if (!current_user_can('edit_posts')) {
                $this->send_error('Insufficient permissions.');
            }

            // Get product ID
            $product_id = $this->get_post_int('product_id');

            if (!$product_id) {
                $this->send_error('ID produs invalid.');
            }

            // Check IDOR
            if (!$this->idor_guard->can_edit_product($product_id)) {
                $this->send_error('Nu ai acces la acest produs.');
            }

            // Rate limiting
            if (!$this->rate_limiter->check(get_current_user_id(), 'generate_faq', 100, 3600)) {
                $this->send_error(__('Too many requests. Try again in 1 hour.', 'ruxoseo'));
            }

            $faq_generator = new FAQ_Generator();
            $faq_data = $faq_generator->generate($product_id);

            $this->send_success(['faq' => $faq_data]);

        } catch (\Throwable $e) {
            wp_send_json_error('Eroare: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    /**
     * Generate Category SEO
     */
    public function generate_category()
    {
        try {
            // Verify nonce (reuse same nonce for simplicity or new one)
            // We'll use 'ruxoseo_generate' as established
            $this->verify_ajax('ruxoseo_generate', 'nonce');

            if (!current_user_can('manage_categories')) {
                $this->send_error('Insufficient permissions.');
            }

            $term_id = $this->get_post_int('term_id');
            $term = null;
            $name = '';
            $desc = '';

            if ($term_id > 0) {
                $term = get_term($term_id, 'product_cat');
                if (!$term || is_wp_error($term)) {
                    $this->send_error(__('Invalid category.', 'ruxoseo'));
                }
                $data_source = $term;
            } else {
                // Try getting from POST (Add New Screen)
                $name = $this->get_post_text('term_name');
                $desc = $this->get_post_text('term_desc'); // Ideally sanitize_textarea_field but we only have text helper in trait for now

                if (empty($name)) {
                    $this->send_error('Numele categoriei este necesar.');
                }

                $data_source = [
                    'name' => $name,
                    'description' => $desc
                ];
            }

            // Rate limit
            if (!$this->rate_limiter->check(get_current_user_id(), 'generate_category', 100, 3600)) {
                $this->send_error('Prea multe cereri.');
            }

            $seo_generator = new SEO_Generator();
            $data = $seo_generator->generate_category_seo($data_source);

            // Search Google Taxonomy
            $taxonomy_id = '';
            $taxonomy_path = '';

            if (!empty($data['google_taxonomy_search'])) {
                $search_term = $data['google_taxonomy_search'];
                $json_file = dirname(dirname(__FILE__)) . '/assets/structs/google_taxonomy.json';

                if (file_exists($json_file)) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- Reading a bundled local JSON data file shipped with the plugin.
                    $taxonomy = json_decode(file_get_contents($json_file), true);

                    // 1. Try exact match on leaf
                    foreach ($taxonomy as $id => $path) {
                        $parts = explode('>', $path);
                        $leaf = trim(end($parts));
                        if (strcasecmp($leaf, $search_term) === 0) {
                            $taxonomy_id = $id;
                            $taxonomy_path = $path;
                            break;
                        }
                    }

                    // 2. Try contains if no match
                    if (!$taxonomy_id) {
                        foreach ($taxonomy as $id => $path) {
                            if (stripos($path, $search_term) !== false) {
                                $taxonomy_id = $id;
                                $taxonomy_path = $path;
                                break; // Take first match
                            }
                        }
                    }
                }
            }

            $this->send_success([
                'title' => $data['title'],
                'description' => $data['description'],
                'focus_keyword' => $data['focus_keyword'],
                'google_taxonomy_id' => $taxonomy_id,
                'google_taxonomy_path' => $taxonomy_path
            ]);

        } catch (\Throwable $e) {
            $this->send_error('Eroare: ' . $e->getMessage());
        }
    }


    /**
     * Check PageSpeed
     */
    public function check_pagespeed()
    {
        // 1. Verify Nonce
        // 1. Verify Nonce
        $this->verify_ajax('ruxoseo_check_pagespeed', 'nonce');

        // 2. Verify Permissions
        if (!current_user_can('manage_options')) {
            $this->send_error('Insufficient permissions (manage_options)');
        }

        require_once RUXOSEO_DIR . 'api/class-pagespeed.php';
        $psi = new \RuxoSEO\API\PageSpeed();

        $url = home_url();
        $mobile = $psi->get_score($url, 'mobile');

        // Wait longer for desktop to avoid rate limit?
        // Just return mobile first, or both.
        // Let's try both.
        $desktop = $psi->get_score($url, 'desktop');

        if ($mobile !== false) {
            set_transient('ruxoseo_psi_home_mobile', $mobile, 86400);
            if ($desktop !== false) {
                set_transient('ruxoseo_psi_home_desktop', $desktop, 86400);
            }

            $this->send_success([
                'mobile' => $mobile,
                'desktop' => $desktop ?: 0
            ]);
        } else {
            $this->send_error('API Failed. Try again later.');
        }
    }

    /**
     * Run full PageSpeed weekly audit manually via AJAX
     */
    public function run_pagespeed_audit_manual()
    {
        $this->verify_ajax('ruxoseo_check_pagespeed', 'nonce');

        if (!current_user_can('manage_options')) {
            $this->send_error('Insufficient permissions (manage_options).');
        }

        if (class_exists('RuxoSEO\Features\Technical_SEO')) {
            $tech_seo = new \RuxoSEO\Features\Technical_SEO();
            $tech_seo->run_weekly_pagespeed_audit();
            $this->send_success('Auditul PageSpeed a fost rulat cu succes.');
        } else {
            $this->send_error('Modulul Technical SEO nu este disponibil.');
        }
    }

    /**
     * Download Logs
     */
    public function handle_download_logs()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions.');
        }

        check_ajax_referer('ruxoseo_debug', 'nonce');

        $logger = Logger::instance(); // Used via namespace RuxoSEO\Includes
        $file = $logger->get_log_path();

        if (file_exists($file)) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="ruxoseo-debug-' . gmdate('Y-m-d') . '.log"');
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . filesize($file));

            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once(ABSPATH . 'wp-admin/includes/file.php');
                WP_Filesystem();
            }

            if ($wp_filesystem->exists($file)) {
                // Safe: File download with proper headers, escaping would corrupt the binary/text file
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- File download with proper headers and authorization
                echo $wp_filesystem->get_contents($file);
            }
            exit;
        } else {
            wp_die(esc_html__('There are no logs to download.', 'ruxoseo'));
        }
    }

    /**
     * Clear Logs
     */
    public function handle_clear_logs()
    {
        if (!current_user_can('manage_options')) {
            $this->send_error('Insufficient permissions.');
        }

        check_ajax_referer('ruxoseo_debug', 'nonce');

        $logger = Logger::instance();
        if ($logger->clear_logs()) {
            $this->send_success(__('Logs cleared.', 'ruxoseo'));
        } else {
            $this->send_error(__('Could not delete the log file.', 'ruxoseo'));
        }
    }

    /**
     * Run full diagnostics — tests environment and API connectivity.
     *
     * Returns a structured array consumed by the About page Debug tab:
     * [ 'Test name' => [ 'ok' => bool, 'message' => string ], ... ]
     *
     * @return void
     */
    public function handle_run_diagnostics()
    {
        if (!current_user_can('manage_options')) {
            $this->send_error('Insufficient permissions.');
        }

        check_ajax_referer('ruxoseo_debug', 'nonce');

        $results = [];

        // 1. PHP version
        $php_ok = version_compare(phpversion(), '7.4', '>=');
        $results['PHP Version'] = [
            'ok'      => $php_ok,
            'message' => phpversion() . ($php_ok ? ' (OK)' : ' — necesită 7.4+'),
        ];

        // 2. WordPress version
        $wp_version = get_bloginfo('version');
        $wp_ok = version_compare($wp_version, '6.0', '>=');
        $results['WordPress Version'] = [
            'ok'      => $wp_ok,
            'message' => $wp_version . ($wp_ok ? ' (OK)' : ' — necesită 6.0+'),
        ];

        // 3. WooCommerce active
        $wc_active = class_exists('WooCommerce');
        $results['WooCommerce'] = [
            'ok'      => $wc_active,
            'message' => $wc_active ? 'Activ (' . WC()->version . ')' : 'Neinstalat sau inactiv',
        ];

        // 4. cURL available
        $curl_ok = function_exists('curl_init');
        $results['cURL'] = [
            'ok'      => $curl_ok,
            'message' => $curl_ok ? 'Disponibil' : 'Indisponibil — necesar pentru apeluri API',
        ];

        // 5. mbstring
        $mb_ok = extension_loaded('mbstring');
        $results['MBString'] = [
            'ok'      => $mb_ok,
            'message' => $mb_ok ? 'Încărcat' : 'Lipsă — recomandat pentru procesare text',
        ];

        // 6. OpenSSL (required for API key encryption)
        $ssl_ok = extension_loaded('openssl');
        $results['OpenSSL'] = [
            'ok'      => $ssl_ok,
            'message' => $ssl_ok ? 'Încărcat (criptare chei API activă)' : 'Lipsă — criptarea cheilor nu funcționează',
        ];

        // 7. Memory limit
        $mem = ini_get('memory_limit');
        $mem_mb = (int) $mem;
        $mem_ok = ($mem_mb <= 0 || $mem_mb >= 128);
        $results['Memory Limit'] = [
            'ok'      => $mem_ok,
            'message' => $mem . ($mem_ok ? '' : ' — recomandat minim 128M'),
        ];

        // 8. Database tables
        global $wpdb;
        $missing = [];
        foreach (['ruxoseo_logs', 'ruxoseo_ranks', 'ruxoseo_redirects'] as $tbl) {
            $full = $wpdb->prefix . $tbl;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) !== $full) {
                $missing[] = $tbl;
            }
        }
        $results['Tabele Bază de Date'] = [
            'ok'      => empty($missing),
            'message' => empty($missing) ? 'Toate cele 3 tabele există' : 'Lipsesc: ' . implode(', ', $missing),
        ];

        // 9. AI provider configured
        $openai = !empty(get_option('ruxoseo_api_key', ''));
        $gemini = !empty(get_option('ruxoseo_gemini_key', ''));
        $native = function_exists('wp_ai_client_prompt');
        $ai_ok = $openai || $gemini || $native;
        $ai_msg = [];
        if ($native) {
            $ai_msg[] = 'WordPress 7.0 AI Client disponibil';
        }
        if ($openai) {
            $ai_msg[] = 'OpenAI configurat';
        }
        if ($gemini) {
            $ai_msg[] = 'Gemini configurat';
        }
        $results['Provider AI'] = [
            'ok'      => $ai_ok,
            'message' => $ai_ok ? implode(' · ', $ai_msg) : 'Niciun provider AI configurat — mergi la Setări → General',
        ];

        // 10. Google Search Console
        $gsc = !empty(get_option('ruxoseo_gsc_token', ''));
        $results['Google Search Console'] = [
            'ok'      => $gsc,
            'message' => $gsc ? 'Conectat' : 'Neconectat (opțional)',
        ];

        // 11. Log file writable
        $log_writable = false;
        if (class_exists('RuxoSEO\Includes\Logger')) {
            $log_path = Logger::instance()->get_log_path();
            $log_dir = dirname($log_path);
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Read-only permission probe for a diagnostics check; WP_Filesystem is not needed to test writability.
            $log_writable = (file_exists($log_path) && is_writable($log_path)) || (is_dir($log_dir) && is_writable($log_dir));
        }
        $results['Fișier Log'] = [
            'ok'      => $log_writable,
            'message' => $log_writable ? 'Director de log accesibil pentru scriere' : 'Directorul de log nu poate fi scris',
        ];

        $this->send_success($results);
    }

    /**
     * AI Optimize — takes failed SEO checks and asks AI to fix them.
     *
     * Expects: post_id, keyword, failed_checks (array of strings).
     * Returns: optimized title, meta description, and content suggestions.
     *
     * @return void
     */
    public function handle_ai_optimize()
    {
        if (!current_user_can('edit_posts')) {
            $this->send_error('Insufficient permissions.');
        }

        check_ajax_referer('ruxoseo_generate', 'nonce');

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via verify_ajax().
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized on the next line via array_map('sanitize_text_field').
        $failed  = isset($_POST['failed_checks']) ? (array) wp_unslash($_POST['failed_checks']) : [];
        $failed  = array_map('sanitize_text_field', $failed);

        if (!$post_id || empty($keyword)) {
            $this->send_error(__('Missing post ID or keyword.', 'ruxoseo'));
        }

        $post = get_post($post_id);
        if (!$post) {
            $this->send_error(__('The post does not exist.', 'ruxoseo'));
        }

        $current_title = get_post_meta($post_id, '_ruxoseo_title', true) ?: get_the_title($post_id);
        $current_desc  = get_post_meta($post_id, '_ruxoseo_desc', true);
        $content_excerpt = wp_strip_all_tags($post->post_content);
        $content_excerpt = mb_substr($content_excerpt, 0, 1500);

        $language = get_option('ruxoseo_global_language', 'ro');
        $lang_name = ($language === 'ro') ? 'Română' : 'English';
        $custom_instr = get_option('ruxoseo_custom_instructions', '');

        // Build the optimization prompt
        $prompt = "Ești un specialist SEO expert. Optimizezi o pagină pentru cuvântul cheie: \"{$keyword}\".\n";
        $prompt .= "LIMBA: {$lang_name}.\n\n";

        if (!empty(trim($custom_instr))) {
            $prompt .= "Instrucțiuni proprietar (respectă-le):\n{$custom_instr}\n\n";
        }

        $prompt .= "=== SITUAȚIA ACTUALĂ ===\n";
        $prompt .= "Titlu SEO actual: {$current_title}\n";
        $prompt .= "Meta descriere actuală: " . ($current_desc ?: '(lipsește)') . "\n";
        $prompt .= "Început conținut: {$content_excerpt}\n\n";

        $prompt .= "=== PROBLEME SEO DE REZOLVAT ===\n";
        if (!empty($failed)) {
            foreach ($failed as $f) {
                $prompt .= "- {$f}\n";
            }
        } else {
            $prompt .= "- Optimizare generală pentru cuvântul cheie.\n";
        }

        $prompt .= "\n=== CE TREBUIE SĂ RETURNEZI ===\n";
        $prompt .= "Rezolvă problemele de mai sus. Returnează STRICT un JSON valid, fără text în plus:\n";
        $prompt .= "{\n";
        $prompt .= "  \"title\": \"titlu SEO optimizat, max 60 caractere, cu keyword la început și dacă e natural un număr sau power word\",\n";
        $prompt .= "  \"description\": \"meta descriere optimizată, max 155 caractere, cu keyword și call-to-action\",\n";
        $prompt .= "  \"content_suggestions\": [\"sugestie concretă 1 pentru conținut\", \"sugestie 2\", \"sugestie 3\"],\n";
        $prompt .= "  \"suggested_headings\": [\"subtitlu H2 propus care conține keyword\", \"alt subtitlu util\"]\n";
        $prompt .= "}\n";

        $ai = \RuxoSEO\API\AI_Factory::get_provider();
        $result = $ai->call_with_retry($prompt);

        if (!$result['success']) {
            $this->send_error('Eroare AI: ' . ($result['error'] ?? 'necunoscută'));
        }

        $content = trim($result['content']);
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        $content = trim($content);

        $decoded = json_decode($content, true);
        if (!$decoded || json_last_error() !== JSON_ERROR_NONE) {
            $this->send_error(__('The AI returned an unexpected format. Please try again.', 'ruxoseo'));
        }

        // Save the optimized title & description directly
        if (!empty($decoded['title'])) {
            update_post_meta($post_id, '_ruxoseo_title', sanitize_text_field($decoded['title']));
        }
        if (!empty($decoded['description'])) {
            update_post_meta($post_id, '_ruxoseo_desc', sanitize_textarea_field($decoded['description']));
        }

        // Log activity for the dashboard timeline
        if (class_exists('RuxoSEO\Admin\Dashboard_Widgets')) {
            \RuxoSEO\Admin\Dashboard_Widgets::log_activity(
                sprintf('Optimizat cu AI: %s', get_the_title($post_id)),
                '✨',
                'success'
            );
        }

        $this->send_success([
            'title' => $decoded['title'] ?? '',
            'description' => $decoded['description'] ?? '',
            'content_suggestions' => $decoded['content_suggestions'] ?? [],
            'suggested_headings' => $decoded['suggested_headings'] ?? [],
        ]);
    }

    /**
     * Fetch Google Trends interest for a keyword.
     *
     * @return void
     */
    public function handle_keyword_trend()
    {
        if (!current_user_can('edit_posts')) {
            $this->send_error('Insufficient permissions.');
        }
        check_ajax_referer('ruxoseo_generate', 'nonce');

        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        if ($keyword === '') {
            $this->send_error(__('The keyword is missing.', 'ruxoseo'));
        }

        $geo = class_exists('WooCommerce') ? WC()->countries->get_base_country() : 'RO';

        if (!class_exists('RuxoSEO\API\Keyword_Trends')) {
            $this->send_error('Modulul de trends nu este disponibil.');
        }

        $trends = new \RuxoSEO\API\Keyword_Trends();
        $data = $trends->get_interest($keyword, $geo);

        $this->send_success($data);
    }

    /**
     * Fetch real-user Core Web Vitals (CrUX) for a post URL.
     *
     * @return void
     */
    public function handle_get_crux()
    {
        if (!current_user_can('edit_posts')) {
            $this->send_error('Insufficient permissions.');
        }
        check_ajax_referer('ruxoseo_generate', 'nonce');

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via verify_ajax().
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $strategy = isset($_POST['strategy']) && $_POST['strategy'] === 'desktop' ? 'desktop' : 'mobile';

        if (!$post_id) {
            $this->send_error(__('Missing post ID.', 'ruxoseo'));
        }

        $url = get_permalink($post_id);
        if (!$url) {
            $this->send_error('URL invalid.');
        }

        if (!class_exists('RuxoSEO\API\PageSpeed')) {
            $this->send_error('Modulul PageSpeed nu este disponibil.');
        }

        $psi = new \RuxoSEO\API\PageSpeed();
        $data = $psi->get_field_data($url, $strategy);

        if ($data === false) {
            $this->send_error(__('Could not retrieve the data. Check the PageSpeed API key in Settings.', 'ruxoseo'));
        }

        $this->send_success($data);
    }

    /**
     * Save the dashboard card order for the current user.
     *
     * @return void
     */
    public function handle_save_card_order()
    {
        if (!current_user_can('manage_options')) {
            $this->send_error('Insufficient permissions.');
        }
        check_ajax_referer('ruxoseo_dashboard', 'nonce');

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized on the next line with array_map('sanitize_text_field').
        $order = isset($_POST['order']) ? (array) wp_unslash($_POST['order']) : [];
        $order = array_map('sanitize_text_field', $order);

        update_user_meta(get_current_user_id(), 'ruxoseo_card_order', $order);
        $this->send_success(__('Order saved.', 'ruxoseo'));
    }
    /**
     * Reset rate limits pentru userul curent
     */
    public function reset_rate_limits()
    {
        check_ajax_referer('ruxoseo_reset_limits', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $user_id = get_current_user_id();
        $actions = ['generate_seo', 'generate_faq', 'generate_category', 'generate_all'];

        foreach ($actions as $action) {
            $this->rate_limiter->reset($user_id, $action);
        }

        wp_send_json_success('Rate limits resetate cu succes.');
    }

    /**
     * Get tracked keywords and positions/history.
     */
    public function get_tracked_keywords()
    {
        check_ajax_referer('ruxoseo_gsc_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $tracker = new \RuxoSEO\Features\Rank_Tracker();
        $keywords = $tracker->get_keywords();

        $selected_keyword = isset($_GET['keyword']) ? sanitize_text_field(wp_unslash($_GET['keyword'])) : '';

        if (!empty($selected_keyword)) {
            // Get history for specific keyword
            global $wpdb;
            $table = $wpdb->prefix . 'ruxoseo_ranks';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            $latest = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE keyword = %s ORDER BY date DESC LIMIT 1", $table, $selected_keyword));
            
            $history = $tracker->get_keyword_history($selected_keyword, 30);
            
            wp_send_json_success([
                'keyword'          => $selected_keyword,
                'current_position' => $latest ? (float) $latest->position : null,
                'total_clicks'     => $latest ? (int) $latest->clicks : 0,
                'total_impressions'=> $latest ? (int) $latest->impressions : 0,
                'history'          => $history
            ]);
            return;
        }

        // Return summary list of all keywords
        $summary = [];
        global $wpdb;
        $table = $wpdb->prefix . 'ruxoseo_ranks';

        foreach ($keywords as $kw) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            $latest = $wpdb->get_row($wpdb->prepare("SELECT position FROM %i WHERE keyword = %s ORDER BY date DESC LIMIT 1", $table, $kw));
            $summary[] = [
                'keyword'  => $kw,
                'position' => $latest ? (float) $latest->position : null
            ];
        }

        wp_send_json_success($summary);
    }

    /**
     * Add tracked keyword.
     */
    public function add_tracked_keyword()
    {
        check_ajax_referer('ruxoseo_gsc_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        if (empty($keyword)) {
            wp_send_json_error('Keyword-ul nu poate fi gol.');
        }

        $tracker = new \RuxoSEO\Features\Rank_Tracker();
        if ($tracker->add_keyword($keyword)) {
            wp_send_json_success(__('Keyword added.', 'ruxoseo'));
        } else {
            wp_send_json_error(__('The keyword already exists or is invalid.', 'ruxoseo'));
        }
    }

    /**
     * Delete tracked keyword.
     */
    public function delete_tracked_keyword()
    {
        check_ajax_referer('ruxoseo_gsc_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        if (empty($keyword)) {
            wp_send_json_error('Keyword-ul nu poate fi gol.');
        }

        $tracker = new \RuxoSEO\Features\Rank_Tracker();
        if ($tracker->delete_keyword($keyword)) {
            wp_send_json_success(__('Keyword deleted.', 'ruxoseo'));
        } else {
            wp_send_json_error(__('The keyword was not found.', 'ruxoseo'));
        }
    }

    /**
     * Refresh tracked keyword rankings immediately from GSC.
     */
    public function refresh_tracked_ranks()
    {
        check_ajax_referer('ruxoseo_gsc_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        $tracker = new \RuxoSEO\Features\Rank_Tracker();
        $date = gmdate('Y-m-d', strtotime('-3 days')); // GSC latency

        if (!empty($keyword)) {
            if ($tracker->fetch_keyword_rank($keyword, $date)) {
                wp_send_json_success(__('Keyword updated.', 'ruxoseo'));
            } else {
                wp_send_json_error(__('Error getting the position. Make sure Google Search Console is connected.', 'ruxoseo'));
            }
            return;
        }

        // Run checking for all keywords if no keyword is specified
        $tracker->run_daily_check();
        wp_send_json_success('Toate cuvintele cheie au fost actualizate.');
    }

    /**
     * Scan site for Link Whisperer opportunities.
     */
    public function scan_internal_links()
    {
        check_ajax_referer('ruxoseo_oracle', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $lw = new \RuxoSEO\Features\Link_Whisperer();
        $opportunities = $lw->scan_opportunities();
        wp_send_json_success($opportunities);
    }

    /**
     * Apply Link Whisperer suggestion.
     */
    public function apply_internal_link()
    {
        check_ajax_referer('ruxoseo_oracle', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $source_id = isset($_POST['source_id']) ? (int)$_POST['source_id'] : 0;
        $keyword   = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        $target_url = isset($_POST['target_url']) ? esc_url_raw(wp_unslash($_POST['target_url'])) : '';

        if (!$source_id || empty($keyword) || empty($target_url)) {
            wp_send_json_error('Parametri invalizi.');
        }

        $lw = new \RuxoSEO\Features\Link_Whisperer();
        if ($lw->apply_link($source_id, $keyword, $target_url)) {
            wp_send_json_success('Link inserat cu succes.');
        } else {
            wp_send_json_error(__('Could not insert the link. The keyword may already be linked or was not found in the content.', 'ruxoseo'));
        }
    }

    /**
     * Fetch Google Merchant Center product diagnostics
     */
    public function gmc_diagnostics()
    {
        try {
            $this->verify_ajax('ruxoseo_gmc_sync', 'nonce');

            if (!current_user_can('manage_options')) {
                $this->send_error('Insufficient permissions.');
            }

            $gmc = new \RuxoSEO\API\Google_Merchant_Center();
            if (!$gmc->is_active()) {
                $this->send_error('Google Merchant Center nu este configurat sau activ.');
            }

            $resources = $gmc->get_product_statuses();
            if ($resources === false) {
                $this->send_error(__('Could not retrieve product statuses from Google Merchant Center.', 'ruxoseo'));
            }

            $diagnostics = [];
            foreach ($resources as $status) {
                $parts = explode(':', $status['productId']);
                $product_id = (int) end($parts);

                $product = wc_get_product($product_id);
                if (!$product) {
                    continue;
                }

                $issues = [];
                if (!empty($status['itemLevelIssues'])) {
                    foreach ($status['itemLevelIssues'] as $issue) {
                        $severity = $issue['severity'] ?? 'error';
                        $issues[] = [
                            'code'        => $issue['code'] ?? '',
                            'severity'    => $severity,
                            'attribute'   => $issue['attributeName'] ?? '',
                            'description' => $issue['description'] ?? '',
                            'detail'      => $issue['detail'] ?? '',
                        ];
                    }
                }

                if (!empty($issues)) {
                    $diagnostics[] = [
                        'id'        => $product_id,
                        'name'      => $product->get_name(),
                        'edit_link' => get_edit_post_link($product_id, 'raw'),
                        'issues'    => $issues,
                    ];
                }
            }

            $this->send_success($diagnostics);

        } catch (\Throwable $e) {
            $this->send_error('Eroare: ' . $e->getMessage());
        }
    }

    /**
     * Run AI Fix for Google Merchant Center issues
     */
    public function gmc_ai_fix()
    {
        try {
            $this->verify_ajax('ruxoseo_gmc_sync', 'nonce');

            if (!current_user_can('manage_options')) {
                $this->send_error('Insufficient permissions.');
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via verify_ajax().
            $product_id   = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via verify_ajax().
            $issue_code   = isset($_POST['issue_code']) ? sanitize_text_field(wp_unslash($_POST['issue_code'])) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via verify_ajax().
            $attribute    = isset($_POST['attribute']) ? sanitize_text_field(wp_unslash($_POST['attribute'])) : '';

            $sanitizer    = new \RuxoSEO\Security\Sanitizer();
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Sanitized via sanitize_for_prompt(); nonce verified above via verify_ajax().
            $issue_desc   = $sanitizer->sanitize_for_prompt(isset($_POST['issue_desc']) ? wp_unslash($_POST['issue_desc']) : '');
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Sanitized via sanitize_for_prompt(); nonce verified above via verify_ajax().
            $issue_detail = $sanitizer->sanitize_for_prompt(isset($_POST['issue_detail']) ? wp_unslash($_POST['issue_detail']) : '');

            if (!$product_id || empty($attribute)) {
                $this->send_error('Parametri invalizi.');
            }

            $product = wc_get_product($product_id);
            if (!$product) {
                $this->send_error(__('The product does not exist.', 'ruxoseo'));
            }

            $prompt  = "Ai sarcina de a corecta o eroare raportată de Google Merchant Center pentru produsul \"{$product->get_name()}\" (ID: {$product_id}).\n";
            $prompt .= "Eroarea raportată este: \"{$issue_desc}\" (cod: {$issue_code}) pentru atributul \"{$attribute}\".\n";
            $prompt .= "Detalii eroare: \"{$issue_detail}\".\n";
            $prompt .= "Descrierea actuală a produsului: \"" . wp_strip_all_tags($product->get_description()) . "\".\n";
            $prompt .= "Te rog să generezi valoarea corectată pentru atributul \"{$attribute}\".\n";
            $prompt .= "Regulă extrem de importantă: Răspunde DOAR cu noua valoare propusă pentru acest atribut. Nu adăuga nicio introducere, nicio explicație, niciun marcaj de cod (ex: nu folosi ```). Doar valoarea finală pe care o putem pune direct în baza de date.";

            $ai = \RuxoSEO\API\AI_Factory::get_provider();
            $response = $ai->call_with_retry($prompt);

            if (!$response['success']) {
                $this->send_error('Eroare AI: ' . $response['error']);
            }

            $corrected_value = trim($response['content']);
            $corrected_value = preg_replace('/^```.*?$/m', '', $corrected_value);
            $corrected_value = trim($corrected_value, " \t\n\r\0\x0B\"'");

            if ($attribute === 'description') {
                $corrected_value = wp_kses_post($corrected_value);
                if (empty($corrected_value)) {
                    $this->send_error(__('The proposed corrected description value is invalid.', 'ruxoseo'));
                }
                $product->set_description($corrected_value);
                $product->save();
            } elseif ($attribute === 'title') {
                $corrected_value = sanitize_text_field(wp_strip_all_tags($corrected_value));
                if (empty($corrected_value) || mb_strlen($corrected_value) > 150) {
                    $this->send_error(__('The proposed corrected title value is invalid or exceeds the allowed limit.', 'ruxoseo'));
                }
                $product->set_name($corrected_value);
                $product->save();
            } elseif ($attribute === 'gtin') {
                $corrected_value = sanitize_text_field(wp_strip_all_tags($corrected_value));
                if (!preg_match('/^[A-Za-z0-9]{8,14}$/', $corrected_value)) {
                    $this->send_error(__('The proposed corrected GTIN value is invalid (must contain only 8-14 alphanumeric characters).', 'ruxoseo'));
                }
                update_post_meta($product_id, '_ruxoseo_gtin', $corrected_value);
            } elseif ($attribute === 'mpn') {
                $corrected_value = sanitize_text_field(wp_strip_all_tags($corrected_value));
                if (!preg_match('/^[A-Za-z0-9-]{3,70}$/', $corrected_value)) {
                    $this->send_error(__('The proposed corrected MPN value is invalid.', 'ruxoseo'));
                }
                update_post_meta($product_id, '_ruxoseo_mpn', $corrected_value);
            } else {
                $corrected_value = sanitize_text_field(wp_strip_all_tags($corrected_value));
                update_post_meta($product_id, '_ruxoseo_' . sanitize_key($attribute), $corrected_value);
            }

            $gmc = new \RuxoSEO\API\Google_Merchant_Center();
            $sync_result = $gmc->sync_product($product_id);

            if ($sync_result === true) {
                $this->send_success([
                    'message'         => 'Produsul a fost corectat cu AI și sincronizat cu succes în Google Merchant Center.',
                    'corrected_value' => $corrected_value,
                ]);
            } else {
                $err_msg = is_array($sync_result) ? $sync_result['error'] : 'Sincronizarea GMC a eșuat.';
                $this->send_success([
                    'message'         => 'Produsul a fost actualizat local cu valoarea: "' . $corrected_value . '", dar re-sincronizarea GMC a eșuat: ' . $err_msg,
                    'corrected_value' => $corrected_value,
                ]);
            }

        } catch (\Throwable $e) {
            $this->send_error('Eroare: ' . $e->getMessage());
        }
    }

    /**
     * AJAX: list Business Profile locations for the connected Google account.
     */
    public function gbp_list_locations()
    {
        $this->verify_ajax('ruxoseo_gbp_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            $this->send_error(__('Insufficient permissions.', 'ruxoseo'));
        }

        if (!class_exists('\\RuxoSEO\\API\\Google_Business_Profile')) {
            $this->send_error(__('Google Business Profile module is not available.', 'ruxoseo'));
        }

        $gbp = new \RuxoSEO\API\Google_Business_Profile();
        if (!$gbp->is_connected()) {
            $this->send_error(__('Please connect your Google account first (Settings → Google Integration).', 'ruxoseo'));
        }

        $accounts = $gbp->list_accounts();
        if (is_wp_error($accounts)) {
            $this->send_error($accounts->get_error_message());
        }
        if (empty($accounts)) {
            $this->send_error(__('No Business Profile accounts found for this Google account.', 'ruxoseo'));
        }

        // Use the first account (most users have one). Its resource name.
        $account_name = isset($accounts[0]['name']) ? $accounts[0]['name'] : '';
        update_option('ruxoseo_gbp_account', sanitize_text_field($account_name));

        $locations = $gbp->list_locations($account_name);
        if (is_wp_error($locations)) {
            $this->send_error($locations->get_error_message());
        }

        // Return a trimmed list for the dropdown.
        $out = [];
        foreach ($locations as $loc) {
            $city = '';
            if (!empty($loc['storefrontAddress']['locality'])) {
                $city = $loc['storefrontAddress']['locality'];
            }
            $out[] = [
                'name'  => isset($loc['name']) ? $loc['name'] : '',
                'title' => isset($loc['title']) ? $loc['title'] : __('(untitled location)', 'ruxoseo'),
                'city'  => $city,
            ];
        }

        $this->send_success([
            'account'   => $account_name,
            'locations' => $out,
        ]);
    }

    /**
     * AJAX: import a selected location's details into Local SEO settings.
     */
    public function gbp_import_location()
    {
        $this->verify_ajax('ruxoseo_gbp_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            $this->send_error(__('Insufficient permissions.', 'ruxoseo'));
        }

        $location_name = isset($_POST['location']) ? sanitize_text_field(wp_unslash($_POST['location'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via verify_ajax().
        if (empty($location_name)) {
            $this->send_error(__('No location selected.', 'ruxoseo'));
        }

        $gbp = new \RuxoSEO\API\Google_Business_Profile();
        if (!$gbp->is_connected()) {
            $this->send_error(__('Please connect your Google account first.', 'ruxoseo'));
        }

        $location = $gbp->get_location($location_name);
        if (is_wp_error($location)) {
            $this->send_error($location->get_error_message());
        }

        if ($gbp->import_location_to_local_seo($location)) {
            $this->send_success(__('Business details imported from Google. Your Local SEO fields and schema are now in sync.', 'ruxoseo'));
        } else {
            $this->send_error(__('Could not import the selected location.', 'ruxoseo'));
        }
    }

    /**
     * AJAX: refresh the review summary (rating + count) for the saved location.
     */
    public function gbp_refresh_reviews()
    {
        $this->verify_ajax('ruxoseo_gbp_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            $this->send_error(__('Insufficient permissions.', 'ruxoseo'));
        }

        $account  = get_option('ruxoseo_gbp_account', '');
        $location = get_option('ruxoseo_gbp_location', '');

        if (empty($account) || empty($location)) {
            $this->send_error(__('Connect and import a location first.', 'ruxoseo'));
        }

        $gbp = new \RuxoSEO\API\Google_Business_Profile();
        $summary = $gbp->get_review_summary($account, $location);
        if (is_wp_error($summary)) {
            $this->send_error($summary->get_error_message());
        }

        update_option('ruxoseo_gbp_rating', (float) $summary['average']);
        update_option('ruxoseo_gbp_review_count', (int) $summary['total']);

        $this->send_success([
            'average' => $summary['average'],
            'total'   => $summary['total'],
            'message' => sprintf(
                /* translators: 1: average rating, 2: number of reviews */
                __('Rating %1$s from %2$d reviews.', 'ruxoseo'),
                number_format_i18n($summary['average'], 1),
                (int) $summary['total']
            ),
        ]);
    }

    /**
     * AJAX handler to add a redirect rule
     */
    public function add_redirect()
    {
        try {
            check_ajax_referer('ruxoseo_redirects_nonce', 'nonce');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Insufficient permissions.');
            }

            $url_from = isset($_POST['url_from']) ? sanitize_text_field(wp_unslash($_POST['url_from'])) : '';
            $url_to = isset($_POST['url_to']) ? sanitize_text_field(wp_unslash($_POST['url_to'])) : '';
            $status_code = isset($_POST['status_code']) ? (int)$_POST['status_code'] : 301;

            if (empty($url_from) || empty($url_to)) {
                wp_send_json_error('Ambele URL-uri sunt obligatorii.');
            }

            $manager = new \RuxoSEO\Features\Redirect_Manager();
            $success = $manager->add_redirect($url_from, $url_to, $status_code);

            if ($success) {
                \RuxoSEO\Features\Webhook_Manager::trigger_webhook('redirect_created', [
                    'url_from'    => $url_from,
                    'url_to'      => $url_to,
                    'status_code' => $status_code
                ]);
                wp_send_json_success(__('Redirect added successfully.', 'ruxoseo'));
            } else {
                wp_send_json_error(__('Could not add the redirect (possible redirect loop).', 'ruxoseo'));
            }
        } catch (\Throwable $e) {
            wp_send_json_error('Eroare: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler to delete a redirect rule
     */
    public function delete_redirect()
    {
        try {
            check_ajax_referer('ruxoseo_redirects_nonce', 'nonce');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Insufficient permissions.');
            }

            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            if (!$id) {
                wp_send_json_error('Invalid ID.');
            }

            $manager = new \RuxoSEO\Features\Redirect_Manager();
            if ($manager->delete_redirect($id)) {
                wp_send_json_success(__('Redirect deleted successfully.', 'ruxoseo'));
            } else {
                wp_send_json_error(__('Could not delete the redirect.', 'ruxoseo'));
            }
        } catch (\Throwable $e) {
            wp_send_json_error('Eroare: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler to get redirect rules
     */
    public function get_redirects()
    {
        try {
            check_ajax_referer('ruxoseo_redirects_nonce', 'nonce');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Insufficient permissions.');
            }

            $limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 100;
            $offset = isset($_POST['offset']) ? (int)$_POST['offset'] : 0;

            $manager = new \RuxoSEO\Features\Redirect_Manager();
            $redirects = $manager->get_redirects($limit, $offset);

            wp_send_json_success($redirects);
        } catch (\Throwable $e) {
            wp_send_json_error('Eroare: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler to push URLs to Google Indexing API
     */
    public function google_indexing_push()
    {
        try {
            check_ajax_referer('ruxoseo_indexing_nonce', 'nonce');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Insufficient permissions.');
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Split into lines and each URL sanitized with esc_url_raw below.
            $urls_input = isset($_POST['urls']) ? trim(wp_unslash($_POST['urls'])) : '';
            $action_type = isset($_POST['action_type']) ? sanitize_text_field(wp_unslash($_POST['action_type'])) : 'URL_UPDATED';

            if (empty($urls_input)) {
                wp_send_json_error('Nu s-au introdus URL-uri.');
            }

            // Split URLs by newline/whitespace and clean them
            $urls_array = preg_split('/\s+/', $urls_input);
            $urls_array = array_filter(array_map('esc_url_raw', $urls_array));

            if (empty($urls_array)) {
                wp_send_json_error('Niciun URL valid nu a fost detectat.');
            }

            $google_indexing = new \RuxoSEO\API\Google_Indexing();
            $results = [];
            $success_count = 0;
            $total_count = count($urls_array);

            foreach ($urls_array as $url) {
                $res = $google_indexing->submit_url($url, $action_type);
                $results[] = [
                    'url' => $url,
                    'success' => $res['success'],
                    'message' => $res['message']
                ];
                if ($res['success']) {
                    $success_count++;
                }
            }

            wp_send_json_success([
                'results' => $results,
                'success_count' => $success_count,
                'total_count' => $total_count
            ]);

        } catch (\Throwable $e) {
            wp_send_json_error('Eroare: ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler for Bulk AI Metadata Generation
     */
    public function bulk_ai_generate()
    {
        try {
            check_ajax_referer('ruxoseo_bulk_nonce', 'nonce');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Insufficient permissions.');
            }

            $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
            $tone = isset($_POST['tone']) ? sanitize_text_field(wp_unslash($_POST['tone'])) : 'professional';
            $fields = isset($_POST['fields']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['fields'])) : [];

            if (!$post_id) {
                wp_send_json_error('Invalid ID.');
            }

            $post = get_post($post_id);
            if (!$post) {
                wp_send_json_error(__('The post/product does not exist.', 'ruxoseo'));
            }

            // Verify post type is post, page, or product
            if (!in_array($post->post_type, ['post', 'page', 'product'], true)) {
                wp_send_json_error(__('Unsupported content type.', 'ruxoseo'));
            }

            // Check AI Provider configured keys
            $openai_key = get_option('ruxoseo_api_key', '');
            $gemini_key = get_option('ruxoseo_gemini_key', '');
            $provider = get_option('ruxoseo_ai_provider', 'openai');

            if ($provider === 'gemini' && empty($gemini_key)) {
                wp_send_json_error(__('The Gemini API key is not configured in settings.', 'ruxoseo'));
            } elseif ($provider === 'openai' && empty($openai_key)) {
                wp_send_json_error(__('The OpenAI API key is not configured in settings.', 'ruxoseo'));
            }

            $language = get_option('ruxoseo_global_language', 'ro');
            $lang_name = ($language === 'ro') ? 'Română' : 'English';
            $store_context = get_option('ruxoseo_store_context', '');

            // Tone explanation
            $tone_desc = '';
            switch ($tone) {
                case 'professional':
                    $tone_desc = 'Profesional & Informativ';
                    break;
                case 'friendly':
                    $tone_desc = 'Prietenos & Apropiat';
                    break;
                case 'luxury':
                    $tone_desc = 'Lux & Eleganță';
                    break;
                case 'sales':
                    $tone_desc = 'Urgent & Vânzare (FOMO)';
                    break;
                case 'educational':
                    $tone_desc = 'Educațional & Expert';
                    break;
                default:
                    $tone_desc = 'Profesional';
            }

            // Gather context text
            $body = wp_strip_all_tags(strip_shortcodes($post->post_content));
            $body_snippet = mb_substr($body, 0, 1500);

            // Construct specific instructions
            $prompt  = "Ești un expert SEO experimentat. Sarcina ta este să generezi metadate SEO optimizate pentru următorul conținut în limba {$lang_name}, folosind un ton {$tone_desc}.\n\n";
            if (!empty($store_context)) {
                $prompt .= "Context site/magazin: {$store_context}\n";
            }
            $prompt .= "Tip conținut: {$post->post_type}\n";
            $prompt .= "Titlu original: {$post->post_title}\n";
            if (!empty($post->post_excerpt)) {
                $prompt .= "Rezumat original: {$post->post_excerpt}\n";
            }
            $prompt .= "Snippet conținut: {$body_snippet}\n\n";
            $prompt .= "Cerințe pentru generare:\n";
            
            if (in_array('title', $fields, true)) {
                $prompt .= "- \"title\": Generează un Titlu SEO (Meta Title) atractiv, optimizat cu cuvinte cheie relevante, de maximum 60 de caractere.\n";
            }
            if (in_array('description', $fields, true)) {
                $prompt .= "- \"description\": Generează o Meta Descriere (Meta Description) persuasivă care descrie beneficiul principal și conține un îndemn la acțiune (CTA) clar, de maximum 155 de caractere.\n";
            }
            if (in_array('keyword', $fields, true)) {
                $prompt .= "- \"keyword\": Identifică un singur cuvânt cheie focus principal (1-3 cuvinte) cel mai potrivit pentru ca utilizatorii să găsească acest conținut.\n";
            }

            $prompt .= "\nReturnează EXCLUSIV un obiect JSON valid, fără text în jur, fără explicații suplimentare, și fără a folosi formatarea markdown de tip ```json. JSON-ul trebuie să conțină doar câmpurile cerute dintre:\n";
            $prompt .= "{\n";
            $json_fields = [];
            if (in_array('title', $fields, true)) {
                $json_fields[] = '  "title": "titlul SEO generat"';
            }
            if (in_array('description', $fields, true)) {
                $json_fields[] = '  "description": "descrierea SEO generată"';
            }
            if (in_array('keyword', $fields, true)) {
                $json_fields[] = '  "keyword": "cuvânt cheie focus"';
            }
            $prompt .= implode(",\n", $json_fields) . "\n";
            $prompt .= "}\n";

            $ai = \RuxoSEO\API\AI_Factory::get_provider();
            $result = $ai->call_with_retry($prompt);

            if (!$result['success']) {
                wp_send_json_error('Eroare AI: ' . $result['error']);
            }

            $content = trim($result['content']);
            // Strip markdown JSON wrappers
            $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
            $content = preg_replace('/```\s*$/', '', $content);
            $content = trim($content);

            $decoded = json_decode($content, true);
            if (!$decoded || json_last_error() !== JSON_ERROR_NONE) {
                // Regex fallback parser
                $decoded = [];
                if (in_array('title', $fields, true) && preg_match('/"title"\s*:\s*"(.*?)"/s', $content, $m)) {
                    $decoded['title'] = $m[1];
                }
                if (in_array('description', $fields, true) && preg_match('/"description"\s*:\s*"(.*?)"/s', $content, $m)) {
                    $decoded['description'] = $m[1];
                }
                if (in_array('keyword', $fields, true) && preg_match('/"keyword"\s*:\s*"(.*?)"/s', $content, $m)) {
                    $decoded['keyword'] = $m[1];
                }
            }

            if (empty($decoded)) {
                wp_send_json_error(__('Could not parse the AI response.', 'ruxoseo'));
            }

            // Save variables
            if (in_array('title', $fields, true) && !empty($decoded['title'])) {
                update_post_meta($post_id, '_ruxoseo_title', sanitize_text_field($decoded['title']));
            }
            if (in_array('description', $fields, true) && !empty($decoded['description'])) {
                update_post_meta($post_id, '_ruxoseo_desc', sanitize_textarea_field($decoded['description']));
            }
            if (in_array('keyword', $fields, true) && !empty($decoded['keyword'])) {
                update_post_meta($post_id, '_ruxoseo_focus_keyword', sanitize_text_field($decoded['keyword']));
            }

            // Trigger webhook
            \RuxoSEO\Features\Webhook_Manager::trigger_webhook('ai_generation_completed', [
                'post_id'     => $post_id,
                'fields'      => $fields,
                'title'       => isset($decoded['title']) ? $decoded['title'] : '',
                'description' => isset($decoded['description']) ? $decoded['description'] : '',
                'keyword'     => isset($decoded['keyword']) ? $decoded['keyword'] : ''
            ]);

            wp_send_json_success(__('Generated and saved successfully.', 'ruxoseo'));

        } catch (\Throwable $e) {
            wp_send_json_error(__('Exception error: ', 'ruxoseo') . $e->getMessage());
        }
    }

    /**
     * Restore an SEO metadata revision
     */
    public function restore_revision()
    {
        try {
            $this->verify_ajax('ruxoseo_restore_revision', 'nonce');

            if (!current_user_can('edit_posts')) {
                $this->send_error('Insufficient permissions.');
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via verify_ajax().
            $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
            if (!$post_id) {
                $this->send_error('Parametri invalizi.');
            }

            if (!$this->idor_guard->can_edit_product($post_id)) {
                $this->send_error('Acces neautorizat la acest produs.');
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via verify_ajax().
            $revision_index = isset($_POST['revision_index']) ? intval($_POST['revision_index']) : -1;

            if (!$post_id || $revision_index < 0) {
                $this->send_error('Parametri invalizi.');
            }

            $revisions = get_post_meta($post_id, '_ruxoseo_revision_history', true);
            if (!is_array($revisions) || !isset($revisions[$revision_index])) {
                $this->send_error(__('The revision was not found.', 'ruxoseo'));
            }

            $rev = $revisions[$revision_index];

            // Restore the fields
            foreach ($rev['changes'] as $key => $val) {
                update_post_meta($post_id, $key, $val);
            }

            // Trigger action hook
            do_action('ruxoseo_revision_restored', $post_id, $rev);

            $this->send_success(__('The revision was restored successfully.', 'ruxoseo'));
        } catch (\Exception $e) {
            $this->send_error($e->getMessage());
        }
    }
}
