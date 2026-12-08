<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class Sitelet_FeedbackSubmitter {

    public function __construct() {
        //add_action('admin_menu', [$this, 'register_feedback_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('wp_ajax_submit_sitelet_feedback', [$this, 'handle_feedback_submission']);
    }

    /**
     * Register feedback menu.
     */
    public function register_feedback_menu() {
        add_menu_page('Submit Feedback', 'Submit Feedback', 'manage_options', 'submit-feedback', [$this, 'render_feedback_form'], 'dashicons-feedback');
    }

    /**
     * Enqueue necessary scripts.
     */
    public function enqueue_scripts($hook) {
        if ($hook === 'toplevel_page_submit-feedback') {
            wp_enqueue_script('feedback-submitter', plugin_dir_url(__FILE__) . 'feedback-submitter.js', ['jquery'], '1.0.0', true);
            wp_localize_script('feedback-submitter', 'feedbackSubmitter', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'apiEndpoint' => MULTISITE_SITELETS_FEEDBACK_URL,
            ]);
        }
    }

    /**
     * Render feedback form.
     */
    public function render_feedback_form() {
        echo '<div class="wrap">';
        echo '<h1>Submit Feedback</h1>';
        echo '<p>Your system information will be submitted along with your feedback to help us better address your issue.</p>';
        echo '<form id="feedback-form">';
        echo '<p><label for="issue_description">Issue Description:</label><br>';
        echo '<textarea id="issue_description" name="issue_description" rows="5" cols="50"></textarea></p>';
        echo '<p><button type="button" id="submit-feedback" class="button button-primary">Submit Feedback</button></p>';
        echo '<div id="feedback-message"></div>';
        echo '</form>';
        echo '</div>';
    }

    /**
     * Handle feedback submission via AJAX.
     */
    public function handle_feedback_submission() {
        $issue_description = isset($_POST['issue_description']) ? sanitize_textarea_field($_POST['issue_description']) : '';

        if (empty($issue_description)) {
            wp_send_json_error(['message' => 'Issue description is required.']);
        }

        $browser_info = $_SERVER['HTTP_USER_AGENT'];
        $plugins = get_plugins();
        $installed_plugins = implode(", ", array_keys($plugins));

        $response = wp_remote_post(MULTISITE_SITELETS_FEEDBACK_URL, [
            'body' => json_encode([
                'contact_info' => wp_get_current_user()->user_email,
                'browser_info' => $browser_info,
                'installed_plugins' => $installed_plugins,
                'issue_description' => $issue_description,
            ]),
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            wp_send_json_error(['message' => 'Error submitting feedback: ' . $response->get_error_message()]);
        }

        wp_send_json_success(['message' => 'Feedback submitted successfully.']);
    }
}

new Sitelet_FeedbackSubmitter();
