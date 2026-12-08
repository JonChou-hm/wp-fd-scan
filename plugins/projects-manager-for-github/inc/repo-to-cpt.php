<?php
if (!defined('ABSPATH')) {
    exit;
}

class PROJMAFO_Repo_CPT_Manager
{
    public function __construct() {
        add_action('wp_ajax_projmafo_check_repo_exists', [$this, 'check_repo_exists']);
        add_action('wp_ajax_projmafo_add_repo_to_cpt', [$this, 'add_repo_to_cpt']);
        add_action('wp_ajax_projmafo_check_existing_repos', [$this, 'check_existing_repos']);
        add_action('wp_ajax_projmafo_delete_repo', [$this, 'delete_repo']);
    }

    public function check_repo_exists() {
        check_ajax_referer('projmafo_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied', 'projects-manager-for-github')]);
        }

        if(empty($_POST['repo_url'])){
            wp_send_json_error(['message' => __('No repo URL provided', 'projects-manager-for-github')]);
        }

        $repo_url = esc_url_raw($_POST['repo_url']);

        $existing = get_posts([
            'post_type' => 'projmafo_projects',
            'meta_key' => 'repo_url',
            'meta_value' => $repo_url,
            'numberposts' => 1,
            'post_status' => 'any'
        ]);

        wp_send_json_success(['exists' => !empty($existing)]);
    }

    public function add_repo_to_cpt() {
        check_ajax_referer('projmafo_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied', 'projects-manager-for-github')]);
        }

        if (empty($_POST['repo']) || !is_array($_POST['repo'])) {
            wp_send_json_error(['message' => __('No repo data received', 'projects-manager-for-github')]);
        }

        // Sanitize the entire repo array recursively
        $repo = $this->sanitize_repo_array($_POST['repo']);

        // Basic verification
        if (empty($repo['html_url']) || empty($repo['name'])) {
            wp_send_json_error(['message' => __('Invalid repository data', 'projects-manager-for-github')]);
        }

        $repo_url = esc_url_raw($repo['html_url']);

        $existing = get_posts([
            'post_type'  => 'projmafo_projects',
            'meta_key'   => 'repo_url',
            'meta_value' => $repo_url,
            'numberposts' => 1,
            'post_status' => 'any'
        ]);

        if ($existing) {
            wp_send_json_error(['message' => __('This repository has already been added.', 'projects-manager-for-github')]);
        }

        // Insert CPT post
        $post_title = sanitize_text_field($repo['name']);
        $post_content = isset($repo['description']) ? wp_kses_post($repo['description']) : '';

        $post_id = wp_insert_post([
            'post_title'   => $post_title,
            'post_content' => $post_content,
            'post_status'  => 'publish',
            'post_type'    => 'projmafo_projects'
        ]);

        if (!$post_id) {
            wp_send_json_error(['message' => __('Failed to save repository.', 'projects-manager-for-github')]);
        }

        // Helper to safely get nested array values
        $safe_get = function($array, $key, $sanitize_callback = 'sanitize_text_field') {
            return isset($array[$key]) ? $sanitize_callback($array[$key]) : '';
        };

        // Save required metadata
        update_post_meta($post_id, 'repo_url', $repo_url);
        update_post_meta($post_id, 'repo_owner', isset($repo['owner']['login']) ? sanitize_text_field($repo['owner']['login']) : '');
        update_post_meta($post_id, 'repo_name', sanitize_text_field($repo['name']));
        update_post_meta($post_id, 'repo_full_name', isset($repo['full_name']) ? sanitize_text_field($repo['full_name']) : '');
        update_post_meta($post_id, 'repo_description', $post_content);
        update_post_meta($post_id, 'repo_language', $safe_get($repo, 'language'));
        update_post_meta($post_id, 'repo_stars', intval($safe_get($repo, 'stargazers_count', 'intval')));
        update_post_meta($post_id, 'repo_forks', intval($safe_get($repo, 'forks_count', 'intval')));
        update_post_meta($post_id, 'repo_watchers', intval($safe_get($repo, 'watchers_count', 'intval')));
        update_post_meta($post_id, 'repo_created_at', $safe_get($repo, 'created_at'));
        update_post_meta($post_id, 'repo_updated_at', $safe_get($repo, 'updated_at'));
        update_post_meta($post_id, 'repo_pushed_at', $safe_get($repo, 'pushed_at'));

        // Topics (array -> JSON)
        if (isset($repo['topics']) && is_array($repo['topics'])) {
            $sanitized_topics = array_map('sanitize_text_field', $repo['topics']);
            update_post_meta($post_id, 'repo_topics', json_encode($sanitized_topics));
        }

        // Default branch
        update_post_meta($post_id, 'repo_default_branch', $safe_get($repo, 'default_branch'));

        // Sync timestamp
        update_post_meta($post_id, 'sync_status', current_time('mysql'));

        // Optionally fetch README and save
        if (!empty($repo['owner']['login']) && !empty($repo['name'])) {
            $owner = sanitize_text_field($repo['owner']['login']);
            $name = sanitize_text_field($repo['name']);
            $readme_url = "https://api.github.com/repos/{$owner}/{$name}/readme";

            $readme_response = wp_remote_get($readme_url, [
                'headers' => ['User-Agent' => 'WordPress/' . get_bloginfo('version')]
            ]);

            if (!is_wp_error($readme_response)) {
                $readme_body = json_decode(wp_remote_retrieve_body($readme_response), true);
                if (!empty($readme_body['content'])) {
                    $decoded = base64_decode($readme_body['content']);
                    // We treat README as potentially HTML, so we use wp_kses_post but it might be markdown
                    // Ideally we store raw and render later, but current logic stores it.
                    update_post_meta($post_id, 'repo_readme', sanitize_textarea_field($decoded));
                }
            }
        }

        wp_send_json_success(['message' => __('Repository added successfully!', 'projects-manager-for-github')]);
    }

    /**
     * Recursively sanitize repo array from POST data
     */
    private function sanitize_repo_array($data) {
        if (!is_array($data)) {
            return sanitize_text_field($data);
        }

        $sanitized = [];
        foreach ($data as $key => $value) {
            $sanitized_key = sanitize_key($key);
            
            if (is_array($value)) {
                $sanitized[$sanitized_key] = $this->sanitize_repo_array($value);
            } else {
                // Sanitize based on key type
                if (in_array($sanitized_key, ['html_url', 'url', 'git_url', 'ssh_url', 'clone_url', 'svn_url', 'homepage'])) {
                    $sanitized[$sanitized_key] = esc_url_raw($value);
                } elseif (in_array($sanitized_key, ['id', 'stargazers_count', 'watchers_count', 'forks_count', 'open_issues_count', 'size'])) {
                    $sanitized[$sanitized_key] = intval($value);
                } elseif (in_array($sanitized_key, ['fork', 'private', 'has_issues', 'has_projects', 'has_downloads', 'has_wiki', 'has_pages', 'archived', 'disabled'])) {
                    $sanitized[$sanitized_key] = (bool) $value;
                } else {
                    $sanitized[$sanitized_key] = sanitize_text_field($value);
                }
            }
        }
        
        return $sanitized;
    }

    public function check_existing_repos() {
        check_ajax_referer('projmafo_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied', 'projects-manager-for-github')]);
        }

        if(empty($_POST['repos']) || !is_array($_POST['repos'])){
            wp_send_json_error(['message' => __('No repo data provided', 'projects-manager-for-github')]);
        }

        $repos = array_map('esc_url_raw', $_POST['repos']);
        $existing_repos = [];

        foreach($repos as $repo_url){
            $existing = get_posts([
                'post_type' => 'projmafo_projects',
                'meta_key' => 'repo_url',
                'meta_value' => $repo_url,
                'numberposts' => 1,
                'post_status' => 'any'
            ]);

            if(!empty($existing)){
                $existing_repos[] = $repo_url;
            }
        }

        wp_send_json_success(['existing' => $existing_repos]);
    }

    public function delete_repo() {
        check_ajax_referer('projmafo_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied', 'projects-manager-for-github')]);
        }

        if (empty($_POST['repo_url'])) {
            wp_send_json_error(['message' => __('No repo URL provided', 'projects-manager-for-github')]);
        }

        $repo_url = esc_url_raw($_POST['repo_url']);

        $existing = get_posts([
            'post_type'  => 'projmafo_projects',
            'meta_key'   => 'repo_url',
            'meta_value' => $repo_url,
            'numberposts' => 1,
            'post_status' => 'any'
        ]);

        if (!$existing) {
            wp_send_json_error(['message' => __('Repository not found in CPT', 'projects-manager-for-github')]);
        }

        $post_id = $existing[0]->ID;

        wp_delete_post($post_id, true);

        wp_send_json_success(['message' => __('Repository deleted', 'projects-manager-for-github')]);
    }
}

new PROJMAFO_Repo_CPT_Manager();
