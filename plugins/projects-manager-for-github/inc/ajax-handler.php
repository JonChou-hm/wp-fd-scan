<?php
if (!defined('ABSPATH')) exit;

class PROJMAFO_AjaxHandler
{

    public function __construct()
    {
        add_action('wp_ajax_projmafo_fetch_github_repos', [$this, 'fetch_repos']);
       
    }

  public function fetch_repos() {
    check_ajax_referer('projmafo_nonce', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'projects-manager-for-github')]);
    }

    if (empty($_POST['username'])) {
        wp_send_json_error(['message' => __('Please enter a GitHub username', 'projects-manager-for-github')]);
    }

    $username = sanitize_text_field($_POST['username']);

    $apiUrl = "https://api.github.com/users/$username/repos?per_page=100";

    $response = wp_remote_get($apiUrl, [
        'headers' => ['User-Agent' => 'WordPress/' . get_bloginfo('version')],
        'timeout' => 15
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error(['message' => sprintf(__('Failed: %s', 'projects-manager-for-github'), $response->get_error_message())]);
    }

    $code = wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);

    
    if ($code === 404) {
        wp_send_json_error(['message' => __('User not found', 'projects-manager-for-github')]);
    }

    if ($code !== 200) {
        wp_send_json_error(['message' => __('Something went wrong', 'projects-manager-for-github')]);
    }

    // Return list of repos
    wp_send_json_success($body);
}

}

new PROJMAFO_AjaxHandler();
