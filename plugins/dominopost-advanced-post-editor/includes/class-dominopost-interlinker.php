<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class DominoPost_Interlinker
{
    private $table_name;
    const DB_VERSION = '1.0';

    public function __construct()
    {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'dominopost_interlinks';

        // Automatically handle table creation/updates
        $this->maybe_update_table();

        add_action('wp_ajax_dominopost_interlink_save_rule', array($this, 'ajax_save_rule'));
        add_action('wp_ajax_dominopost_interlink_get_rules', array($this, 'ajax_get_rules'));
        add_action('wp_ajax_dominopost_interlink_delete_rule', array($this, 'ajax_delete_rule'));
        add_action('wp_ajax_dominopost_interlink_save_settings', array($this, 'ajax_save_settings'));
        add_action('wp_ajax_dominopost_interlink_get_settings', array($this, 'ajax_get_settings'));
        add_action('wp_ajax_dominopost_interlink_ai_build', array($this, 'ajax_start_ai_building'));
        add_action('wp_ajax_dominopost_get_link_analytics', array($this, 'ajax_get_link_analytics'));
        add_action('wp_ajax_dominopost_auto_link_orphans', array($this, 'ajax_auto_link_orphans'));
        
        // Auto-migrate database on admin init if version mismatch
        add_action('admin_init', array($this, 'check_for_migration'));

        // Filter content to apply auto-links
        add_filter('the_content', array($this, 'apply_interlinks'), 30);
    }

    /**
     * Check if table needs update/creation
     */
    private function maybe_update_table()
    {
        $current_db_version = get_option('dominopost_interlinker_db_version', '0');
        if (version_compare($current_db_version, self::DB_VERSION, '<')) {
            self::create_table();
            update_option('dominopost_interlinker_db_version', self::DB_VERSION);
        }
    }

    /**
     * Check if database needs migration
     */
    public function check_for_migration()
    {
        $db_version = get_option('dominopost_interlinker_db_version', '1.0.0');
        $current_version = '1.1.2'; // Increment when schema changes

        if ($db_version !== $current_version) {
            self::create_table();
            update_option('dominopost_interlinker_db_version', $current_version);
        }
    }

    /**
     * Create/Update the interlinks table
     */
    public static function create_table()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'dominopost_interlinks';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            keyword varchar(255) NOT NULL,
            url varchar(255) NOT NULL,
            usage_count int(11) DEFAULT 0,
            post_count int(11) DEFAULT 0,
            post_ids longtext NOT NULL,
            open_new_tab tinyint(1) DEFAULT 0,
            rel_attr varchar(50) DEFAULT 'follow',
            is_active tinyint(1) DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Apply interlinks to the content
     */
    public function apply_interlinks($content)
    {
        if (is_admin() || !is_main_query() || !is_singular()) {
            return $content;
        }

        $options = get_option('dominopost_general_options', array());
        $max_links = isset($options['max_links_per_post']) ? intval($options['max_links_per_post']) : 5;
        $max_per_keyword = isset($options['max_links_per_keyword']) ? intval($options['max_links_per_keyword']) : 1;
        $enable_balancer = isset($options['enable_link_balancer']) ? (bool)$options['enable_link_balancer'] : true;

        if ($enable_balancer) {
            $site_url = home_url();
            $home_domain = wp_parse_url($site_url, PHP_URL_HOST);
            $existing_internal = 0;
            if (preg_match_all('/<a\s+(?:[^>]*?\s+)?href=(["\'])(.*?)\1[^>]*>/is', $content, $matches)) {
                foreach ($matches[2] as $u) {
                    $u_host = wp_parse_url($u, PHP_URL_HOST);
                    if (empty($u_host) || $u_host === $home_domain || strpos($u, $site_url) === 0) {
                        $existing_internal++;
                    }
                }
            }

            if ($existing_internal >= $max_links) {
                return $content; // Post is already at maximum link capacity. Prevent stuffing!
            }
            $max_links = $max_links - $existing_internal;
        }
        
        // Get active rules
        global $wpdb;
        $rules = $wpdb->get_results("SELECT * FROM $this->table_name WHERE is_active = 1", ARRAY_A);

        if (empty($rules)) {
            return $content;
        }

        $link_count = 0;
        foreach ($rules as $rule) {
            if ($link_count >= $max_links) {
                break;
            }

            $keyword = preg_quote($rule['keyword'], '/');
            $url = esc_url($rule['url']);
            
            $target = !empty($rule['open_new_tab']) ? ' target="_blank"' : '';
            $rel = !empty($rule['rel_attr']) && $rule['rel_attr'] !== 'follow' ? ' rel="' . esc_attr($rule['rel_attr']) . '"' : '';
            
            // Refined Regex: Match keyword but skip if inside <a> or headings, or inside any HTML tag attributes
            $pattern = '/\b(' . $keyword . ')\b(?![^<]*>)(?![^<>]*<\/(?:a|h[1-6])>)/iu';
            
            // Limit replacement based on setting
            $processed_content = preg_replace($pattern, '<a href="' . $url . '" class="dominopost-auto-link"' . $target . $rel . ' title="Auto-link for $1">$1</a>', $content, $max_per_keyword, $count);
            
            if ($count > 0) {
                $content = $processed_content;
                $link_count += $count;
                
                $current_post_id = get_the_ID();
                $existing_ids = !empty($rule['post_ids']) ? explode(',', $rule['post_ids']) : array();
                
                $update_post_count = "";
                if (!in_array($current_post_id, $existing_ids)) {
                    $existing_ids[] = $current_post_id;
                    $new_ids_str = implode(',', $existing_ids);
                    $update_post_count = ", post_count = post_count + 1, post_ids = '" . esc_sql($new_ids_str) . "'";
                }

                // Increment usage count and post count in DB
                $wpdb->query($wpdb->prepare(
                    "UPDATE $this->table_name SET usage_count = usage_count + %d $update_post_count WHERE id = %d",
                    $count,
                    $rule['id']
                ));
            }
        }

        return $content;
    }

    /**
     * AJAX: Save internal linking rule
     */
    public function ajax_save_rule()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied.'));
        }

        global $wpdb;
        $keyword = sanitize_text_field($_POST['keyword']);
        $url = esc_url_raw($_POST['url']);
        $open_new_tab = isset($_POST['open_new_tab']) ? intval($_POST['open_new_tab']) : 0;
        $rel_attr = isset($_POST['rel_attr']) ? sanitize_text_field($_POST['rel_attr']) : 'follow';
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;

        if (empty($keyword) || empty($url)) {
            wp_send_json_error(array('message' => 'Keyword and URL are required.'));
        }

        if ($id > 0) {
            $wpdb->update(
                $this->table_name,
                array('keyword' => $keyword, 'url' => $url, 'open_new_tab' => $open_new_tab, 'rel_attr' => $rel_attr),
                array('id' => $id),
                array('%s', '%s', '%d', '%s'),
                array('%d')
            );
            wp_send_json_success(array('message' => 'Rule updated successfully.'));
        } else {
            $wpdb->insert(
                $this->table_name,
                array('keyword' => $keyword, 'url' => $url, 'open_new_tab' => $open_new_tab, 'rel_attr' => $rel_attr),
                array('%s', '%s', '%d', '%s')
            );
            wp_send_json_success(array('message' => 'Rule added successfully.'));
        }
    }

    public function ajax_get_rules()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied.'));
        }

        global $wpdb;
        $search = isset($_REQUEST['search']) ? sanitize_text_field($_REQUEST['search']) : '';
        $page = isset($_REQUEST['page']) ? max(1, intval($_REQUEST['page'])) : 1;
        $per_page = isset($_REQUEST['per_page']) ? intval($_REQUEST['per_page']) : 10;
        $offset = ($page - 1) * $per_page;

        $where = "1=1";
        $params = array();

        if (!empty($search)) {
            $where .= " AND (keyword LIKE %s OR url LIKE %s)";
            $params[] = '%' . $wpdb->esc_like($search) . '%';
            $params[] = '%' . $wpdb->esc_like($search) . '%';
        }

        $total_query = "SELECT COUNT(*) FROM $this->table_name WHERE $where";
        if (!empty($params)) {
            $total_rules = $wpdb->get_var($wpdb->prepare($total_query, $params));
        } else {
            $total_rules = $wpdb->get_var($total_query);
        }

        $query = "SELECT * FROM $this->table_name WHERE $where ORDER BY created_at DESC LIMIT %d, %d";
        $current_params = $params;
        $current_params[] = $offset;
        $current_params[] = $per_page;
        
        $rules = $wpdb->get_results($wpdb->prepare($query, $current_params), ARRAY_A);

        wp_send_json_success(array(
            'rules' => $rules,
            'total' => intval($total_rules),
            'page' => $page,
            'per_page' => $per_page
        ));
    }

    /**
     * AJAX: Delete rule
     */
    public function ajax_delete_rule()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied.'));
        }

        global $wpdb;
        $id = isset($_POST['rule_id']) ? intval($_POST['rule_id']) : 0;

        if (!$id) {
            wp_send_json_error(array('message' => 'Invalid ID.'));
        }

        $result = $wpdb->delete($this->table_name, array('id' => $id), array('%d'));

        if ($result) {
            wp_send_json_success(array('message' => 'Rule deleted successfully.'));
        } else {
            wp_send_json_error(array('message' => 'Failed to delete rule.'));
        }
    }

    /**
     * AJAX: Save general interlinking settings
     */
    public function ajax_save_settings()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied.'));
        }

        $max_per_post = isset($_POST['max_links_per_post']) ? absint($_POST['max_links_per_post']) : 5;
        $max_per_keyword = isset($_POST['max_links_per_keyword']) ? absint($_POST['max_links_per_keyword']) : 1;
        $max_inbound = isset($_POST['max_inbound_per_post']) ? absint($_POST['max_inbound_per_post']) : 5;
        $enable_balancer = isset($_POST['enable_link_balancer']) ? intval($_POST['enable_link_balancer']) : 1;

        $options = get_option('dominopost_general_options', array());
        $options['max_links_per_post'] = $max_per_post;
        $options['max_links_per_keyword'] = $max_per_keyword;
        $options['max_inbound_per_post'] = $max_inbound;
        $options['enable_link_balancer'] = $enable_balancer;

        update_option('dominopost_general_options', $options);
        wp_send_json_success(array(
            'message' => 'Settings saved successfully.',
            'options' => $options
        ));
    }

    /**
     * AJAX: Get general interlinking settings
     */
    public function ajax_get_settings()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        $options = get_option('dominopost_general_options', array());
        $settings = array(
            'max_links_per_post'    => isset($options['max_links_per_post']) ? intval($options['max_links_per_post']) : 5,
            'max_links_per_keyword' => isset($options['max_links_per_keyword']) ? intval($options['max_links_per_keyword']) : 1,
            'max_inbound_per_post'  => isset($options['max_inbound_per_post']) ? intval($options['max_inbound_per_post']) : 5,
            'enable_link_balancer'  => isset($options['enable_link_balancer']) ? intval($options['enable_link_balancer']) : 1
        );

        wp_send_json_success($settings);
    }

    /**
     * Calculate internal link statistics across all published posts.
     * Core engine for Link Balancer and Link Analytics.
     */
    public function calculate_site_link_stats()
    {
        global $wpdb;
        $site_url = home_url();
        $home_domain = wp_parse_url($site_url, PHP_URL_HOST);

        // Fetch published posts
        $posts = $wpdb->get_results("
            SELECT ID, post_title, post_name, post_type, post_content
            FROM $wpdb->posts 
            WHERE post_status = 'publish' 
            AND post_type = 'post'
        ");

        $all_urls_in_content = array();
        $post_stats = array();
        $posts_by_id = array();

        foreach ($posts as $post) {
            $posts_by_id[$post->ID] = $post;
            $internal_outbound = 0;
            $external_outbound = 0;
            
            if (preg_match_all('/<a\s+(?:[^>]*?\s+)?href=(["\'])(.*?)\1[^>]*>/is', $post->post_content, $matches)) {
                foreach ($matches[2] as $url) {
                    $url = esc_url_raw($url);
                    if (empty($url)) continue;
                    
                    $url_host = wp_parse_url($url, PHP_URL_HOST);
                    $is_internal = empty($url_host) || $url_host === $home_domain || strpos($url, $site_url) === 0;

                    if ($is_internal) {
                        $internal_outbound++;
                        // Normalize internal URL
                        $normalized_url = strtok($url, '?');
                        $normalized_url = strtok($normalized_url, '#');
                        $normalized_url = rtrim($normalized_url, '/');
                        
                        if (!isset($all_urls_in_content[$normalized_url])) {
                            $all_urls_in_content[$normalized_url] = array();
                        }
                        $all_urls_in_content[$normalized_url][] = $post->ID;
                    } else {
                        $external_outbound++;
                    }
                }
            }

            $post_stats[$post->ID] = array(
                'id' => $post->ID,
                'title' => html_entity_decode($post->post_title, ENT_QUOTES, 'UTF-8'),
                'type' => $post->post_type,
                'url' => get_permalink($post->ID),
                'internal_outbound' => $internal_outbound,
                'external_outbound' => $external_outbound,
                'inbound_internal' => 0
            );
        }

        $orphan_pages = array();
        $missing_internal_outbound = array();
        $missing_external_outbound = array();

        foreach ($posts as $post) {
            $permalink = rtrim(get_permalink($post->ID), '/');
            $inbound_count = 0;

            if (isset($all_urls_in_content[$permalink])) {
                $referrers = array_unique($all_urls_in_content[$permalink]);
                $referrers = array_filter($referrers, function($id) use ($post) {
                    return $id !== $post->ID;
                });
                $inbound_count = count($referrers);
            }

            $post_stats[$post->ID]['inbound_internal'] = $inbound_count;
            $stat = $post_stats[$post->ID];

            if ($inbound_count === 0 && !get_post_meta($post->ID, '_dominopost_skip_orphan', true)) {
                $orphan_pages[] = $stat;
            }
            if ($stat['internal_outbound'] === 0) {
                $missing_internal_outbound[] = $stat;
            }
            if ($stat['external_outbound'] === 0) {
                $missing_external_outbound[] = $stat;
            }
        }

        return array(
            'posts'                     => $posts,
            'posts_by_id'               => $posts_by_id,
            'post_stats'                => $post_stats,
            'orphan_pages'              => $orphan_pages,
            'missing_internal_outbound' => $missing_internal_outbound,
            'missing_external_outbound' => $missing_external_outbound
        );
    }

    /**
     * AJAX: Start AI Interlinking for selected posts
     */
    public function ajax_start_ai_building()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied.'));
        }

        if (!$this->is_pro()) {
            wp_send_json_error(array('message' => 'AI Batch Interlinking is a PRO feature. Please upgrade to DominoPost PRO.'));
        }

        // Increase time limit for AI processing
        @set_time_limit(300);

        $post_ids = isset($_POST['post_ids']) ? array_map('intval', $_POST['post_ids']) : array();

        if (empty($post_ids)) {
            wp_send_json_error(array('message' => 'No posts selected.'));
        }

        $options = get_option('dominopost_ai_options', array());
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        if (empty($api_key)) {
            wp_send_json_error(array('message' => 'AI API Key is missing. Please configure it in settings.'));
        }

        $gen_options = get_option('dominopost_general_options', array());
        $max_outbound = isset($gen_options['max_links_per_post']) ? intval($gen_options['max_links_per_post']) : 5;
        $max_inbound = isset($gen_options['max_inbound_per_post']) ? intval($gen_options['max_inbound_per_post']) : 5;
        $enable_balancer = isset($gen_options['enable_link_balancer']) ? (bool)$gen_options['enable_link_balancer'] : true;

        $link_stats = $this->calculate_site_link_stats();
        $post_stats = $link_stats['post_stats'];

        // Build candidate target posts to link to
        // If Link Balancer is enabled: filter out posts exceeding max inbound, and prioritize 0-inbound & low-inbound posts
        $candidate_targets = array();
        foreach ($link_stats['posts'] as $cp) {
            if (in_array($cp->ID, $post_ids)) continue; // Can't link to current batch source posts

            $stat = isset($post_stats[$cp->ID]) ? $post_stats[$cp->ID] : null;
            $inbound = $stat ? $stat['inbound_internal'] : 0;

            if ($enable_balancer && $inbound >= $max_inbound) {
                continue; // Cap reached for this target! Prevent inbound link stuffing!
            }

            $candidate_targets[] = array(
                'id' => $cp->ID,
                'title' => $cp->post_title,
                'url' => get_permalink($cp->ID),
                'inbound' => $inbound
            );
        }

        if ($enable_balancer) {
            // Sort ascending by inbound links so 0-inbound (orphans) and least-linked posts are top targets!
            usort($candidate_targets, function($a, $b) {
                return $a['inbound'] - $b['inbound'];
            });
        } else {
            shuffle($candidate_targets);
        }

        $link_index = array_slice($candidate_targets, 0, 20);

        if (empty($link_index)) {
            wp_send_json_error(array('message' => 'Not enough available target posts found within link balancer limits.'));
        }

        $results = array(
            'success_count' => 0,
            'links_added' => 0,
            'errors' => array()
        );

        error_log('DominoPost AI Interlinking: Starting process for ' . count($post_ids) . ' posts.');

        foreach ($post_ids as $post_id) {
            $post = get_post($post_id);
            if (!$post) {
                error_log("DominoPost AI Interlinking: Post #{$post_id} not found.");
                continue;
            }

            $existing_stat = isset($post_stats[$post_id]) ? $post_stats[$post_id] : null;
            $existing_outbound = $existing_stat ? $existing_stat['internal_outbound'] : 0;

            // Link Balancer Anti-Stuffing Check on source post
            if ($enable_balancer && $existing_outbound >= $max_outbound) {
                $msg = "Post #{$post_id} already has {$existing_outbound} internal links (max allowed: {$max_outbound}). Skipped by Link Balancer to prevent link stuffing.";
                $results['errors'][] = $msg;
                error_log("DominoPost AI Interlinking: " . $msg);
                continue;
            }

            $allowed_links = $enable_balancer ? min(3, $max_outbound - $existing_outbound) : 3;
            if ($allowed_links <= 0) continue;

            try {
                $links_count = $this->build_ai_links_for_post($post, $link_index, $options, $allowed_links);
                if ($links_count > 0) {
                    $results['success_count']++;
                    $results['links_added'] += $links_count;
                    error_log("DominoPost AI Interlinking: Successfully added {$links_count} links to Post #{$post_id}.");
                } else {
                    error_log("DominoPost AI Interlinking: No links added to Post #{$post_id} (AI returned same content).");
                }
            } catch (Exception $e) {
                $results['errors'][] = "Post #{$post_id}: " . $e->getMessage();
                error_log("DominoPost AI Interlinking: Error for Post #{$post_id}: " . $e->getMessage());
            }
        }

        if ($results['success_count'] > 0) {
            wp_send_json_success(array(
                'message' => sprintf('Successfully processed %d posts and added %d links.', $results['success_count'], $results['links_added']),
                'links_added' => $results['links_added'],
                'success_count' => $results['success_count'],
                'results' => $results
            ));
        } else {
            $error_msg = !empty($results['errors']) ? $results['errors'][0] : 'Failed to build links.';
            wp_send_json_error(array(
                'message' => 'AI Interlinking: ' . $error_msg,
                'errors' => $results['errors']
            ));
        }
    }

    /**
     * Build links for a single post using AI
     */
    private function build_ai_links_for_post($post, $link_index, $options, $allowed_links = 3)
    {
        $content = $post->post_content;
        
        // Construct AI prompt with target URLs that need inbound links
        $index_str = "";
        foreach ($link_index as $item) {
            $index_str .= "- {$item['title']} : {$item['url']}\n";
        }

        $prompt = "You are a WordPress SEO expert. I have an article and a list of internal URLs that need inbound links.
Your task is to insert up to {$allowed_links} natural internal links into the article content.
IMPORTANT: Strictly insert at most {$allowed_links} new links. Do NOT over-optimize or add more than {$allowed_links} links.
Return the MODIFIED HTML content only. Do not add any explanation or preamble.

URL LIST:
$index_str

ARTICLE CONTENT:
$content";

        if (!class_exists('DominoPost_AI_Writer')) {
            require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-ai-writer.php';
        }
        
        $ai_writer = new DominoPost_AI_Writer();
        
        $new_content = $this->call_ai($prompt, $options);

        if (!empty($new_content) && $new_content !== $content) {
            wp_update_post(array(
                'ID' => $post->ID,
                'post_content' => $new_content
            ));
            
            // Heuristic to count links added
            preg_match_all('/<a\b[^>]*>/i', $new_content, $new_matches);
            preg_match_all('/<a\b[^>]*>/i', $content, $old_matches);
            
            return count($new_matches[0]) - count($old_matches[0]);
        }

        return 0;
    }

    /**
     * Simple AI call wrapper
     */
    private function call_ai($prompt, $options)
    {
        $api_url = isset($options['api_url']) && !empty($options['api_url']) ? $options['api_url'] : 'https://api.openai.com/v1/chat/completions';
        $model = isset($options['model']) && !empty($options['model']) ? $options['model'] : 'gpt-3.5-turbo';
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        $body = array(
            'model' => $model,
            'messages' => array(
                array('role' => 'system', 'content' => 'You are an expert SEO editor. Return ONLY the edited HTML content.'),
                array('role' => 'user', 'content' => $prompt)
            ),
            'temperature' => 0.3
        );

        $args = array(
            'body' => json_encode($body),
            'headers' => array('Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key),
            'timeout' => 300,
            'method' => 'POST'
        );

        error_log("DominoPost AI Interlinking: Calling AI API ($api_url) with model ($model)...");
        $response = wp_remote_post($api_url, $args);
        
        if (is_wp_error($response)) {
            error_log("DominoPost AI Interlinking: API Request Failed - " . $response->get_error_message());
            throw new Exception($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $body_text = wp_remote_retrieve_body($response);
        error_log("DominoPost AI Interlinking: API Response Code - " . $code);

        // Throw exception for any non-200 HTTP response
        if ($code < 200 || $code >= 300) {
            $error_detail = '';
            $decoded = json_decode($body_text, true);
            if (isset($decoded['error']['message'])) {
                $error_detail = $decoded['error']['message'];
            } elseif (!empty($body_text)) {
                $error_detail = substr($body_text, 0, 200);
            }
            $msg = "API returned HTTP $code" . ($error_detail ? ": $error_detail" : '');
            error_log("DominoPost AI Interlinking: $msg");
            throw new Exception($msg);
        }

        $data = json_decode($body_text, true);
        if (isset($data['choices'][0]['message']['content'])) {
            return $data['choices'][0]['message']['content'];
        }
        
        if (isset($data['error']['message'])) {
            throw new Exception($data['error']['message']);
        }

        error_log("DominoPost AI Interlinking: Unexpected response body - " . substr($body_text, 0, 300));
        return '';
    }

    public function ajax_get_link_analytics()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied.'));
        }

        $stats = $this->calculate_site_link_stats();

        wp_send_json_success(array(
            'total_posts' => count($stats['posts']),
            'orphan_pages' => array_values($stats['orphan_pages']),
            'missing_internal_outbound' => array_values($stats['missing_internal_outbound']),
            'missing_external_outbound' => array_values($stats['missing_external_outbound'])
        ));
    }

    public function ajax_auto_link_orphans()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied.'));
        }

        if (!$this->is_pro()) {
            wp_send_json_error(array('message' => 'Auto-linking orphan posts is a PRO feature. Please upgrade to DominoPost PRO.'));
        }

        $orphan_ids = isset($_POST['orphan_ids']) ? array_map('intval', $_POST['orphan_ids']) : array();
        
        if (empty($orphan_ids)) {
            wp_send_json_error(array('message' => 'No orphan posts provided.'));
        }
        
        $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 5;
        if ($limit > 10) $limit = 10;
        if ($limit < 1) $limit = 1;
        
        $orphan_ids = array_slice($orphan_ids, 0, $limit);

        $stop_words = array('a','about','above','after','again','against','all','am','an','and','any','are','aren\'t','as','at','be','because','been','before','being','below','between','both','but','by','can\'t','cannot','could','couldn\'t','did','didn\'t','do','does','doesn\'t','doing','don\'t','down','during','each','few','for','from','further','had','hadn\'t','has','hasn\'t','have','haven\'t','having','he','he\'d','he\'ll','he\'s','her','here','here\'s','hers','herself','him','himself','his','how','how\'s','i','i\'d','i\'ll','i\'m','i\'ve','if','in','into','is','isn\'t','it','it\'s','its','itself','let\'s','me','more','most','mustn\'t','my','myself','no','nor','not','of','off','on','once','only','or','other','ought','our','ours','ourselves','out','over','own','same','shan\'t','she','she\'d','she\'ll','she\'s','should','shouldn\'t','so','some','such','than','that','that\'s','the','their','theirs','them','themselves','then','there','there\'s','these','they','they\'d','they\'ll','they\'re','they\'ve','this','those','through','to','too','under','until','up','very','was','wasn\'t','we','we\'d','we\'ll','we\'re','we\'ve','were','weren\'t','what','what\'s','when','when\'s','where','where\'s','which','while','who','who\'s','whom','why','why\'s','with','won\'t','would','wouldn\'t','you','you\'d','you\'ll','you\'re','you\'ve','your','yours','yourself','yourselves');

        $gen_options = get_option('dominopost_general_options', array());
        $max_outbound = isset($gen_options['max_links_per_post']) ? intval($gen_options['max_links_per_post']) : 5;
        $enable_balancer = isset($gen_options['enable_link_balancer']) ? (bool)$gen_options['enable_link_balancer'] : true;

        $link_stats = $this->calculate_site_link_stats();
        $candidate_posts_by_id = $link_stats['posts_by_id'];
        $post_stats = $link_stats['post_stats'];

        // Partition source posts: Tier 1 = Zero Outbound posts, Tier 2 = Lowest Outbound posts
        $zero_outbound_post_ids = array();
        $other_post_ids = array();

        foreach ($post_stats as $pid => $stat) {
            $outbound_count = $stat['internal_outbound'];

            // Link Balancer check: Exclude any source post that has reached the max links limit to prevent stuffing!
            if ($enable_balancer && $outbound_count >= $max_outbound) {
                continue;
            }

            if ($outbound_count === 0) {
                $zero_outbound_post_ids[] = $pid;
            } else {
                $other_post_ids[] = $pid;
            }
        }

        // Sort other posts ascending by outbound count (least links first to avoid overloading any single post)
        usort($other_post_ids, function($a, $b) use ($post_stats) {
            return $post_stats[$a]['internal_outbound'] - $post_stats[$b]['internal_outbound'];
        });

        $links_created = 0;
        $details = array();
        $linked_orphan_ids = array();
        $used_source_ids = array(); // Enforce fair distribution: max 1 link per source post in this batch
        $zero_outbound_resolved = 0;

        foreach ($orphan_ids as $orphan_id) {
            $orphan_post = isset($candidate_posts_by_id[$orphan_id]) ? $candidate_posts_by_id[$orphan_id] : get_post($orphan_id);
            if (!$orphan_post) continue;

            $title = $orphan_post->post_title;
            $orphan_permalink = get_permalink($orphan_id);

            // Clean title and generate candidate search terms (2-word phrases and single words)
            $title_clean = preg_replace('/[^\w\s]/u', ' ', $title);
            $words = array_values(array_filter(array_map('trim', explode(' ', $title_clean))));

            $search_terms = array();

            // 1. Two-word phrases
            for ($i = 0; $i < count($words) - 1; $i++) {
                $w1 = strtolower($words[$i]);
                $w2 = strtolower($words[$i + 1]);
                if (strlen($w1) >= 3 && strlen($w2) >= 3 && !in_array($w1, $stop_words) && !in_array($w2, $stop_words)) {
                    $search_terms[] = $words[$i] . ' ' . $words[$i + 1];
                }
            }

            // 2. Meaningful single words (length >= 4 and not stop words)
            foreach ($words as $w) {
                $w_lower = strtolower($w);
                if (strlen($w_lower) >= 4 && !in_array($w_lower, $stop_words)) {
                    $search_terms[] = $w;
                }
            }

            if (empty($search_terms)) {
                // Fallback to any non-stop words
                foreach ($words as $w) {
                    $w_lower = strtolower($w);
                    if (strlen($w_lower) >= 3 && !in_array($w_lower, $stop_words)) {
                        $search_terms[] = $w;
                    }
                }
            }

            if (empty($search_terms)) continue;

            // Sort search terms by length descending to match the most specific context first
            usort($search_terms, function($a, $b) {
                return strlen($b) - strlen($a);
            });

            // Two-Pass Strategy:
            // Pass 1: Correlate strictly with "Zero Outbound" posts (resolves both Orphan & No-Outbound metrics)
            // Pass 2: Fallback to other posts sorted by fewest outbound links (fair, even link distribution)
            $tiers = array(
                array('ids' => $zero_outbound_post_ids, 'is_zero' => true),
                array('ids' => $other_post_ids, 'is_zero' => false)
            );

            $linked = false;

            foreach ($tiers as $tier) {
                if ($linked) break;

                foreach ($tier['ids'] as $source_id) {
                    if ($linked) break;

                    // Cannot link to itself
                    if ($source_id === $orphan_id) continue;

                    // FAIR DISTRIBUTION: Never reuse a source post that has already received a link in this run!
                    if (in_array($source_id, $used_source_ids)) continue;

                    $source_post = $candidate_posts_by_id[$source_id];

                    // Check if link already exists in this source post
                    if (strpos($source_post->post_content, $orphan_permalink) !== false) continue;

                    // Test each candidate search term
                    foreach ($search_terms as $term) {
                        if (stripos($source_post->post_content, $term) === false) continue;

                        $keyword_regex = '/\b' . preg_quote($term, '/') . '\b(?![^<]*>)(?![^<>]*<\/(?:a|h[1-6])>)/i';
                        $new_content = preg_replace($keyword_regex, '<a href="' . esc_url($orphan_permalink) . '">$0</a>', $source_post->post_content, 1, $count);

                        if ($count > 0 && $new_content !== $source_post->post_content) {
                            wp_update_post(array(
                                'ID'           => $source_id,
                                'post_content' => $new_content
                            ));

                            // Update in-memory content and tracking
                            $source_post->post_content = $new_content;
                            $used_source_ids[] = $source_id;
                            $post_stats[$source_id]['internal_outbound']++;
                            $links_created++;
                            $linked = true;
                            $linked_orphan_ids[] = $orphan_id;

                            if ($tier['is_zero']) {
                                $zero_outbound_resolved++;
                            }

                            $details[] = array(
                                'orphan_title'      => $title,
                                'orphan_id'         => $orphan_id,
                                'source_title'      => $source_post->post_title,
                                'source_id'         => $source_id,
                                'keyword'           => $term,
                                'was_zero_outbound' => $tier['is_zero']
                            );

                            break; // Stop testing terms for this orphan
                        }
                    }
                }
            }
        }
        
        $failed_orphan_ids = array_diff($orphan_ids, $linked_orphan_ids);
        foreach ($failed_orphan_ids as $failed_id) {
            update_post_meta($failed_id, '_dominopost_skip_orphan', 1);
        }
        
        wp_send_json_success(array(
            'message' => "Successfully created $links_created automatic internal links.",
            'links_created' => $links_created,
            'zero_outbound_resolved' => $zero_outbound_resolved,
            'details' => $details
        ));
    }

    /**
     * Check if user has an active Pro license
     */
    private function is_pro()
    {
        if (!defined('DOMINOPOST_PRO_VERSION')) {
            return false;
        }
        if (function_exists('dp_fs')) {
            return dp_fs()->can_use_premium_code();
        }
        return true;
    }
}
