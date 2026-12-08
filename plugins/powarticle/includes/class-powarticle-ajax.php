<?php
/**
 * AJAX handlers class
 */

if (!defined('ABSPATH')) {
    exit;
}

class PowArticle_Ajax {
    
    /**
     * Constructor
     */
    public function __construct() {
    }

    /**
     * Verify nonce and capability; terminates the request on failure.
     */
    private function verify_request($nonce_action = 'powarticle_ajax_nonce') {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), $nonce_action)) {
            wp_send_json_error(array('message' => __('Security check failed', 'powarticle')), 403);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'powarticle')), 403);
        }
    }
    
    /**
     * Generate article ideas
     */
    public function generate_ideas() {
        $this->verify_request();
        
        $activity = isset($_POST['activity']) ? sanitize_text_field(wp_unslash($_POST['activity'])) : '';
        $keywords = isset($_POST['keywords']) ? sanitize_text_field(wp_unslash($_POST['keywords'])) : '';
        $website = get_site_url(); // Auto-detect WordPress site URL
        $country = isset($_POST['country']) ? sanitize_text_field(wp_unslash($_POST['country'])) : '';
        $language = isset($_POST['language']) ? sanitize_text_field(wp_unslash($_POST['language'])) : '';
        
        if (empty($activity)) {
            wp_send_json_error(array('message' => __('Activity/Sector is required', 'powarticle')));
            return;
        }
        
        if (PowArticle_Backend::is_available()) {
            $ideas = PowArticle_Backend::generate_ideas($activity, $keywords, $website, $country, $language);
        } else {
            $claude = new PowArticle_Claude();
            $ideas = $claude->generate_ideas_with_context($activity, $keywords, $website, $country, $language);
        }
        
        if (is_wp_error($ideas)) {
            $this->send_generation_error($ideas);
        }
        
        wp_send_json_success(array('ideas' => $ideas));
    }
    
    /**
     * Generate full article
     */
    public function generate_article() {
        $this->verify_request();
        
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $description = isset($_POST['description']) ? sanitize_text_field(wp_unslash($_POST['description'])) : '';
        
        if (empty($keyword) || empty($title)) {
            wp_send_json_error(array('message' => __('Keyword and title are required', 'powarticle')));
            return;
        }

        $links = array();
        if (isset($_POST['links']) && is_array($_POST['links'])) {
            foreach (array_slice(wp_unslash($_POST['links']), 0, 5) as $link) {
                $link = esc_url_raw(trim((string) $link));
                if ($link !== '') {
                    $links[] = $link;
                }
            }
        }

        $use_backend = PowArticle_Backend::is_available();


        // Tone and length chosen in the generator, falling back to the settings.
        $length = isset($_POST['length']) ? (int) $_POST['length'] : 0;
        if (!in_array($length, array(800, 1500, 2500), true)) {
            $length = (int) get_option('powarticle_article_length', 1500);
        }
        $tone = isset($_POST['tone']) ? sanitize_key(wp_unslash($_POST['tone'])) : '';
        if ($tone === '') {
            $tone = get_option('powarticle_tone', 'professional');
        }
        
        if ($use_backend) {
            $article = PowArticle_Backend::generate_article($keyword, $title, $description, $length, $tone, $links);
        } else {
            $claude = new PowArticle_Claude();
            $article = $claude->generate_article($keyword, $title, $description, $length, $tone, $links);
        }
        
        if (is_wp_error($article)) {
            $this->send_generation_error($article);
        }
        
        if (!$use_backend) {
            PowArticle_Plans::record_generation();
        }

        // Perform SEO checks
        $seo_checks = $this->perform_seo_checks($article['content'], $keyword);
        $article['seo_checks'] = $seo_checks['checks'];
        $article['seo_score'] = $seo_checks['score'];
        
        wp_send_json_success($article);
    }
    
    /**
     * Check SEO score
     */
    public function check_seo() {
        $this->verify_request();
        
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        
        $seo_checks = $this->perform_seo_checks($content, $keyword);
        
        wp_send_json_success($seo_checks);
    }
    
    /**
     * Publish article
     */
    public function publish_article() {
        $this->verify_request();
        
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
        $status = in_array($status, array('draft', 'publish', 'pending'), true) ? $status : 'draft';
        $category = isset($_POST['category']) ? intval($_POST['category']) : 0;
        if ($category <= 0) {
            $category = (int) get_option('powarticle_default_category', 1);
        }
        $tags = isset($_POST['tags']) ? sanitize_text_field(wp_unslash($_POST['tags'])) : '';
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        $description = isset($_POST['description']) ? sanitize_text_field(wp_unslash($_POST['description'])) : '';
        $seo_score = isset($_POST['seo_score']) ? intval($_POST['seo_score']) : 0;
        
        if (empty($title) || empty($content)) {
            wp_send_json_error(array('message' => __('Title and content are required', 'powarticle')));
            return;
        }
        
        $slug = isset($_POST['slug']) ? sanitize_title(wp_unslash($_POST['slug'])) : '';

        // Create post array
        $post_data = array(
            'post_name'    => $slug,
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => $status,
            'post_author'  => get_current_user_id(),
            'post_type'    => 'post',
            'post_category'=> array($category)
        );
        
        // Meta description: post excerpt, picked up by Yoast/Rank Math when installed.
        if ($description !== '' && get_option('powarticle_auto_meta_description', true)) {
            $post_data['post_excerpt'] = $description;
        }

        // Insert the post
        $post_id = wp_insert_post($post_data);

        if (is_wp_error($post_id)) {
            wp_send_json_error(array('message' => $post_id->get_error_message()));
            return;
        }

        if (!empty($post_data['post_excerpt'])) {
            update_post_meta($post_id, '_yoast_wpseo_metadesc', $description);
            update_post_meta($post_id, 'rank_math_description', $description);
        }
        
        // Add tags
        if (!empty($tags)) {
            // Keep short, tag-like terms only (the main keyword may be a whole title).
            $tags_array = array_filter(array_map('trim', explode(',', $tags)), static function ($tag) {
                return $tag !== '' && mb_strlen($tag) <= 40;
            });
            if ($tags_array) {
                wp_set_post_tags($post_id, array_values($tags_array));
            }
        }
        
        // Save to history
        $this->save_to_history($keyword, $title, $post_id, $seo_score, str_word_count(wp_strip_all_tags($content)), $status);
        
        // Return success with post links
        wp_send_json_success(array(
            'post_id'   => $post_id,
            'status'    => $status,
            'link'      => get_permalink($post_id),
            'edit_link' => admin_url('post.php?post=' . $post_id . '&action=edit')
        ));
    }
    
    /**
     * Send a generation failure; a quota error from the API also carries the upgrade link.
     */
    private function send_generation_error(WP_Error $error) {
        $payload = array('message' => $error->get_error_message());
        if ($error->get_error_code() === 'quota_exceeded') {
            $payload['upgrade_url'] = PowArticle_Plans::upgrade_url();
            $payload['usage'] = $error->get_error_data();
        }
        wp_send_json_error($payload);
    }

    /**
     * Save to history
     */
    private function save_to_history($keyword, $title, $post_id, $seo_score, $word_count, $status) {
        global $wpdb;
        $table = $wpdb->prefix . 'powarticle_history';
        
        $wpdb->insert(
            $table,
            array(
                'keyword'    => $keyword,
                'title'      => $title,
                'post_id'    => $post_id,
                'seo_score'  => $seo_score,
                'word_count' => $word_count,
                'status'     => $status
            ),
            array('%s', '%s', '%d', '%d', '%d', '%s')
        );
    }
    
    /**
     * Perform SEO checks
     */
    private function perform_seo_checks($content, $keyword) {
        $checks = array();
        $score = 0;
        $max_score = 0;
        
        // Strip HTML tags for text analysis
        $text_content = wp_strip_all_tags($content);
        $word_count = str_word_count($text_content);
        
        // Check 1: Keyword in title (assuming first H1/H2 is title)
        preg_match('/<h[12][^>]*>(.*?)<\/h[12]>/i', $content, $title_matches);
        $title = isset($title_matches[1]) ? wp_strip_all_tags($title_matches[1]) : '';
        
        if (stripos($title, $keyword) !== false) {
            $checks[] = array('description' => __('Keyword appears in title', 'powarticle'), 'passed' => true);
            $score += 20;
        } else {
            $checks[] = array('description' => __('Keyword does not appear in title', 'powarticle'), 'passed' => false);
        }
        $max_score += 20;
        
        // Check 2: Keyword density (should be 1-3%)
        $keyword_count = substr_count(strtolower($text_content), strtolower($keyword));
        $keyword_density = ($keyword_count / $word_count) * 100;
        
        if ($keyword_density >= 1 && $keyword_density <= 3) {
            $checks[] = array('description' => sprintf(
                /* translators: %.1f: keyword density percentage */
                __('Keyword density is %.1f%% (good)', 'powarticle'),
                $keyword_density
            ), 'passed' => true);
            $score += 15;
        } else if ($keyword_density < 1) {
            $checks[] = array('description' => sprintf(
                /* translators: %.1f: keyword density percentage */
                __('Keyword density is %.1f%% (too low)', 'powarticle'),
                $keyword_density
            ), 'passed' => false, 'warning' => true);
            $score += 5;
        } else {
            $checks[] = array('description' => sprintf(
                /* translators: %.1f: keyword density percentage */
                __('Keyword density is %.1f%% (too high)', 'powarticle'),
                $keyword_density
            ), 'passed' => false);
        }
        $max_score += 15;
        
        // Check 3: Content length
        if ($word_count >= 1000) {
            $checks[] = array('description' => sprintf(
                /* translators: %d: word count */
                __('Content length: %d words (excellent)', 'powarticle'),
                $word_count
            ), 'passed' => true);
            $score += 20;
        } else if ($word_count >= 600) {
            $checks[] = array('description' => sprintf(
                /* translators: %d: word count */
                __('Content length: %d words (good)', 'powarticle'),
                $word_count
            ), 'passed' => true, 'warning' => true);
            $score += 10;
        } else {
            $checks[] = array('description' => sprintf(
                /* translators: %d: word count */
                __('Content length: %d words (too short)', 'powarticle'),
                $word_count
            ), 'passed' => false);
        }
        $max_score += 20;
        
        // Check 4: Headings structure
        preg_match_all('/<h[123456][^>]*>/i', $content, $heading_matches);
        $heading_count = count($heading_matches[0]);
        
        if ($heading_count >= 3) {
            $checks[] = array('description' => sprintf(
                /* translators: %d: number of headings */
                __('%d headings found (good structure)', 'powarticle'),
                $heading_count
            ), 'passed' => true);
            $score += 15;
        } else if ($heading_count >= 1) {
            $checks[] = array('description' => sprintf(
                /* translators: %d: number of headings */
                __('%d headings found (could use more)', 'powarticle'),
                $heading_count
            ), 'passed' => true, 'warning' => true);
            $score += 8;
        } else {
            $checks[] = array('description' => __('No headings found', 'powarticle'), 'passed' => false);
        }
        $max_score += 15;
        
        // Check 5: Meta description length (first paragraph)
        preg_match('/<p[^>]*>(.*?)<\/p>/i', $content, $first_para);
        $meta_desc = isset($first_para[1]) ? wp_strip_all_tags($first_para[1]) : '';
        $meta_length = strlen($meta_desc);
        
        if ($meta_length >= 120 && $meta_length <= 160) {
            $checks[] = array('description' => __('First paragraph good for meta description', 'powarticle'), 'passed' => true);
            $score += 10;
        } else if ($meta_length > 0) {
            $checks[] = array('description' => $meta_length < 120 ? __('First paragraph too short for meta description', 'powarticle') : __('First paragraph too long for meta description', 'powarticle'), 'passed' => false, 'warning' => true);
            $score += 5;
        }
        $max_score += 10;
        
        // Check 6: Internal/External links
        preg_match_all('/<a[^>]+href/i', $content, $link_matches);
        $link_count = count($link_matches[0]);
        
        if ($link_count >= 2) {
            $checks[] = array('description' => sprintf(
                /* translators: %d: number of links */
                __('%d links found', 'powarticle'),
                $link_count
            ), 'passed' => true);
            $score += 10;
        } else if ($link_count >= 1) {
            $checks[] = array('description' => sprintf(
                /* translators: %d: number of links */
                __('%d link found (add more)', 'powarticle'),
                $link_count
            ), 'passed' => true, 'warning' => true);
            $score += 5;
        } else {
            $checks[] = array('description' => __('No links found', 'powarticle'), 'passed' => false, 'warning' => true);
        }
        $max_score += 10;
        
        // Check 7: Images
        preg_match_all('/<img[^>]+>/i', $content, $img_matches);
        $img_count = count($img_matches[0]);
        
        if ($img_count >= 1) {
            $checks[] = array('description' => sprintf(
                /* translators: %d: number of images */
                __('%d image(s) found', 'powarticle'),
                $img_count
            ), 'passed' => true);
            $score += 10;
        } else {
            $checks[] = array('description' => __('No images found (consider adding)', 'powarticle'), 'passed' => false, 'warning' => true);
        }
        $max_score += 10;
        
        // Calculate final score
        $final_score = round(($score / $max_score) * 100);
        
        return array(
            'checks' => $checks,
            'score' => $final_score
        );
    }
    
    /**
     * Test Claude API connection
     */
    public function test_claude_api() {
        $this->verify_request();
        
        $provider = isset($_POST['provider']) ? sanitize_key(wp_unslash($_POST['provider'])) : PowArticle_Providers::selected();
        if (!array_key_exists($provider, PowArticle_Providers::all())) {
            $provider = PowArticle_Providers::selected();
        }
        $result = PowArticle_Providers::test($provider);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        } else {
            wp_send_json_success(array('message' => __('API connection successful!', 'powarticle')));
        }
    }
    
    /**
     * Build the Google OAuth URL (with a CSRF state token) and return it to the client.
     */
    public function google_auth() {
        $this->verify_request();

        $client_id = get_option('powarticle_google_client_id', '');
        $client_secret = PowArticle_Admin::get_encrypted_option('powarticle_google_client_secret');

        if (empty($client_id) || empty($client_secret)) {
            wp_send_json_error(array('message' => __('Please enter your Google Client ID and Client Secret in Settings first.', 'powarticle')));
        }

        $state = wp_generate_password(32, false);
        set_transient('powarticle_google_oauth_state_' . get_current_user_id(), $state, 10 * MINUTE_IN_SECONDS);

        $google = new PowArticle_Google();
        $auth_url = add_query_arg('state', $state, $google->get_auth_url());

        wp_send_json_success(array('auth_url' => $auth_url));
    }

    /**
     * OAuth redirect target: Google sends the user back here via GET with a code and state.
     */
    public function google_callback() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'powarticle'), '', array('response' => 403));
        }

        $redirect = admin_url('admin.php?page=powarticle-performance');
        $state_key = 'powarticle_google_oauth_state_' . get_current_user_id();
        $expected_state = get_transient($state_key);
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';

        if (empty($expected_state) || !hash_equals($expected_state, $state)) {
            wp_safe_redirect(add_query_arg('google_error', 'invalid_state', $redirect));
            exit;
        }
        delete_transient($state_key);

        if (isset($_GET['error'])) {
            wp_safe_redirect(add_query_arg('google_error', sanitize_key($_GET['error']), $redirect));
            exit;
        }

        $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        if (empty($code)) {
            wp_safe_redirect(add_query_arg('google_error', 'missing_code', $redirect));
            exit;
        }

        $google = new PowArticle_Google();
        $result = $google->exchange_code($code);

        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg('google_error', rawurlencode($result->get_error_message()), $redirect));
            exit;
        }

        wp_safe_redirect(add_query_arg('google_connected', '1', $redirect));
        exit;
    }

    /**
     * Fetch Search Console data for a property, cache it and return a summary.
     */
    public function fetch_gsc_data() {
        $this->verify_request();

        $site_url = isset($_POST['site_url']) ? sanitize_text_field(wp_unslash($_POST['site_url'])) : '';
        if (empty($site_url)) {
            wp_send_json_error(array('message' => __('Please select a Search Console property.', 'powarticle')));
        }

        $google = new PowArticle_Google();
        if (!$google->is_connected()) {
            wp_send_json_error(array('message' => __('Not connected to Google Search Console.', 'powarticle')));
        }

        $data = $google->get_search_data($site_url);
        if (is_wp_error($data)) {
            wp_send_json_error(array('message' => $data->get_error_message()));
        }

        update_option('powarticle_gsc_property', $site_url);

        $rows = isset($data['rows']) ? $data['rows'] : array();
        $summary = array('clicks' => 0, 'impressions' => 0, 'rows' => count($rows));
        foreach ($rows as $row) {
            $summary['clicks'] += isset($row['clicks']) ? (int) $row['clicks'] : 0;
            $summary['impressions'] += isset($row['impressions']) ? (int) $row['impressions'] : 0;
        }

        wp_send_json_success(array(
            'summary'  => $summary,
            'keywords' => $google->get_top_keywords(20)
        ));
    }

    /**
     * List the Search Console properties available to the connected account.
     */
    public function get_properties() {
        $this->verify_request();

        $google = new PowArticle_Google();
        if (!$google->is_connected()) {
            wp_send_json_error(array('message' => __('Not connected to Google Search Console.', 'powarticle')));
        }

        $properties = $google->get_properties();
        if (is_wp_error($properties)) {
            wp_send_json_error(array('message' => $properties->get_error_message()));
        }

        $list = array();
        foreach ($properties as $property) {
            $list[] = array(
                'site_url'         => isset($property['siteUrl']) ? $property['siteUrl'] : '',
                'permission_level' => isset($property['permissionLevel']) ? $property['permissionLevel'] : ''
            );
        }

        wp_send_json_success(array(
            'properties' => $list,
            'selected'   => get_option('powarticle_gsc_property', '')
        ));
    }

    /**
     * Revoke the stored Google tokens and clear the GSC cache.
     */
    public function google_disconnect() {
        $this->verify_request();

        $google = new PowArticle_Google();
        $google->disconnect();
        delete_option('powarticle_gsc_property');

        wp_send_json_success(array('message' => __('Disconnected from Google Search Console.', 'powarticle')));
    }

    public function save_settings() {
        $this->verify_request('powarticle_settings');
        
        // Save Claude API key
        if (isset($_POST['claude_api_key'])) {
            $claude_key = sanitize_text_field(wp_unslash($_POST['claude_api_key']));
            if (!empty($claude_key)) {
                PowArticle_Admin::save_encrypted_option('powarticle_claude_api_key', $claude_key);
            }
        }
        
        if (isset($_POST['provider'])) {
            $provider = sanitize_key(wp_unslash($_POST['provider']));
            if (array_key_exists($provider, PowArticle_Providers::all())) {
                update_option(PowArticle_Providers::OPTION, $provider);
            }
        }
        foreach (array('gemini_api_key' => 'powarticle_gemini_api_key', 'mistral_api_key' => 'powarticle_mistral_api_key', 'openai_api_key' => 'powarticle_openai_api_key') as $field => $option) {
            if (!empty($_POST[$field])) {
                PowArticle_Admin::save_encrypted_option($option, sanitize_text_field(wp_unslash($_POST[$field])));
            }
        }

        // Save Google credentials
        if (isset($_POST['google_client_id'])) {
            update_option('powarticle_google_client_id', sanitize_text_field(wp_unslash($_POST['google_client_id'])));
        }
        if (isset($_POST['google_client_secret'])) {
            $secret = sanitize_text_field(wp_unslash($_POST['google_client_secret']));
            if (!empty($secret)) {
                PowArticle_Admin::save_encrypted_option('powarticle_google_client_secret', $secret);
            }
        }
        
        // Save article settings
        if (isset($_POST['default_author'])) {
            update_option('powarticle_default_author', intval($_POST['default_author']));
        }
        if (isset($_POST['default_category'])) {
            update_option('powarticle_default_category', intval($_POST['default_category']));
        }
        if (isset($_POST['auto_publish'])) {
            update_option('powarticle_auto_publish', sanitize_text_field(wp_unslash($_POST['auto_publish'])));
        }
        if (isset($_POST['article_length'])) {
            update_option('powarticle_article_length', intval($_POST['article_length']));
        }
        if (isset($_POST['tone'])) {
            update_option('powarticle_tone', sanitize_text_field(wp_unslash($_POST['tone'])));
        }
        
        wp_send_json_success(array('message' => __('Settings saved successfully', 'powarticle')));
    }
}