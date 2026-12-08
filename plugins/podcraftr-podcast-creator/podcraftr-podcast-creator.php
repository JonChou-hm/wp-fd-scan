<?php
/*
Plugin Name: Podcraftr Podcast Creator
Description: Instantly create studio-quality podcast episodes from your WordPress posts using the Podcraftr API.
Version: 1.0.1
Author: Podcraftr
Author URI: https://podcraftr.com/
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: podcraftr-podcast-creator
Domain Path: /languages
*/

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (!class_exists('PodcraftrPodcastCreator')) :

class PodcraftrPodcastCreator {
    private static $instance = null;

    /**
     * Private constructor to enforce singleton pattern
     */
    private function __construct() {
        // Load text domain for translations
        add_action('plugins_loaded', array($this, 'load_textdomain'));

        // Register hooks
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('add_meta_boxes', array($this, 'add_podcast_meta_box'));
        add_action('wp_ajax_create_podcast_episode', array($this, 'create_podcast_episode'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('admin_notices', array($this, 'display_admin_notices'));

        // Add Settings link on Plugins page
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_plugin_action_links'));
    }

    /**
     * Get the singleton instance
     *
     * @return PodcraftrPodcastCreator
     */
    public static function get_instance() {
        if (self::$instance == null) {
            self::$instance = new PodcraftrPodcastCreator();
        }
        return self::$instance;
    }

    /**
     * Load plugin textdomain for translations
     */
    public function load_textdomain() {
        load_plugin_textdomain('podcraftr-podcast-creator', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    /**
     * Add Settings Page under Settings menu
     */
    public function add_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        add_options_page(
            esc_html__('Podcraftr Podcast Creator Settings', 'podcraftr-podcast-creator'),
            esc_html__('Podcraftr Podcast', 'podcraftr-podcast-creator'),
            'manage_options',
            'podcraftr-podcast-creator',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Register Settings
     */
    public function register_settings() {
        register_setting('podcraftr_settings_group', 'podcraftr_api_token', array('sanitize_callback' => 'sanitize_text_field'));
        register_setting('podcraftr_settings_group', 'podcraftr_email', array('sanitize_callback' => 'sanitize_email'));

        add_settings_section(
            'podcraftr_settings_section',
            esc_html__('Podcraftr API Settings', 'podcraftr-podcast-creator'),
            array($this, 'settings_section_callback'),
            'podcraftr-podcast-creator'
        );

        add_settings_field(
            'podcraftr_api_token',
            esc_html__('Podcraftr API Token', 'podcraftr-podcast-creator'),
            array($this, 'api_token_callback'),
            'podcraftr-podcast-creator',
            'podcraftr_settings_section'
        );

        add_settings_field(
            'podcraftr_email',
            esc_html__('Podcraftr Login Email', 'podcraftr-podcast-creator'),
            array($this, 'email_callback'),
            'podcraftr-podcast-creator',
            'podcraftr_settings_section'
        );
    }

    /**
     * Settings Section Callback
     *
     * @param array $args
     */
    public function settings_section_callback($args) {
        ?>
        <p><?php esc_html_e('Configure your Podcraftr API settings below.', 'podcraftr-podcast-creator'); ?></p>
        <?php
    }

    /**
     * API Token Field Callback
     */
    public function api_token_callback() {
        ?>
        <p id="podcraftr-docs-link"><?php
            /* translators: %s: Podcraftr Documentation URL */
            printf(
                /* translators: %1$s: Podcraftr Documentation URL */
                wp_kses_post(__('Enter your Podcraftr API key below. Find your API key here: <a href="%s" target="_blank">Podcraftr Documentation</a>.', 'podcraftr-podcast-creator')),
                esc_url('https://podcraftr.freshdesk.com/support/solutions/articles/153000222669-where-do-i-find-my-api-key-')
            );
        ?></p>
        <input type="text" name="podcraftr_api_token" id="podcraftr_api_token" value="<?php echo esc_attr(get_option('podcraftr_api_token')); ?>" size="50" style="margin: 12px 0;"/>
        <p id="podcraftr-signup-link"><?php
            /* translators: %1$s: Bold text, %2$s: Podcraftr Signup URL */
            printf(
                /* translators: %1$s: Bold text, %2$s: Podcraftr Signup URL */
                wp_kses_post(__("Don't have a Podcraftr account yet? <strong>Get 10 free production credits</strong> at <a href='%s' target='_blank'>Podcraftr</a>.", 'podcraftr-podcast-creator')),
                esc_url('https://podcraftr.com?utm_source=wp_plugin&utm_medium=link&utm_campaign=wp_plugin&utm_id=wp_20241023')
            );
        ?></p>
        <?php
    }

    /**
     * Email Field Callback
     */
    public function email_callback() {
        ?>
        <input type="email" name="podcraftr_email" id="podcraftr_email" value="<?php echo esc_attr(get_option('podcraftr_email')); ?>" size="50" />
        <?php
    }

    /**
     * Render Settings Page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap podcraftr-settings-page">
            <div class="podcraftr-logo">
                <a href="<?php echo esc_url('https://podcraftr.com/?utm_source=wp_plugin&utm_medium=link&utm_campaign=wp_plugin&utm_id=wp_20241023'); ?>" target="_blank">
                    <img src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'images/podcraftr-logo.png'); ?>" alt="<?php esc_attr_e('Podcraftr Logo', 'podcraftr-podcast-creator'); ?>" style="max-width: 480px; margin:16px 0;"/>
                </a>
            </div>
            <h1><?php esc_html_e('Podcraftr Podcast Creator Settings', 'podcraftr-podcast-creator'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('podcraftr_settings_group');
                do_settings_sections('podcraftr-podcast-creator');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Fetch Podcasts from Podcraftr API without Caching
     *
     * @return array|false
     */
    private function fetch_podcasts() {
        $api_token = get_option('podcraftr_api_token');
        $email = get_option('podcraftr_email');

        if (!$api_token || !$email) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log('Podcraftr Podcast Creator: API token or email not set.');
            }
            return false;
        }

        $response = wp_remote_get('https://app.podcraftr.com/api/v1/podcasts', array( // Updated URL
            'headers' => array(
                'Authorization' => 'Token token=' . $api_token . ',email=' . $email,
                'Content-Type'  => 'application/json',
            ),
            'timeout' => 15,
            // 'sslverify' => false, // Uncomment if testing SSL issues (not recommended for production)
        ));

        if (is_wp_error($response)) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log('Podcraftr Podcast Creator: API request error - ' . $response->get_error_message());
            }
            return false;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ( defined('WP_DEBUG') && WP_DEBUG ) {
            error_log('Podcraftr Podcast Creator: API Response Code - ' . $status_code);
            error_log('Podcraftr Podcast Creator: API Response Body - ' . $body);
        }

        if ($status_code !== 200) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log('Podcraftr Podcast Creator: Unexpected API response code.');
            }
            return false;
        }

        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log('Podcraftr Podcast Creator: JSON decode error - ' . json_last_error_msg());
            }
            return false;
        }

        if (!is_array($data)) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log('Podcraftr Podcast Creator: API response is not an array.');
            }
            return false;
        }

        return $data; // Assuming the response is an array of podcasts
    }

    /**
     * Add Podcast Meta Box to Post Editor
     */
    public function add_podcast_meta_box() {
        add_meta_box(
            'podcraftr_podcast_meta_box',
            esc_html__('Create Podcast Episode', 'podcraftr-podcast-creator'),
            array($this, 'render_podcast_meta_box'),
            'post',
            'side',
            'high'
        );
    }

    /**
     * Render Podcast Meta Box
     *
     * @param WP_Post $post
     */
    public function render_podcast_meta_box($post) {
        // Use nonce for verification
        wp_nonce_field('podcraftr_podcast_nonce_action', 'podcraftr_podcast_nonce');

        // Fetch podcasts
        $podcasts = $this->fetch_podcasts();

        // Retrieve last creation time
        $last_creation_time = get_post_meta($post->ID, '_podcraftr_last_creation_time', true);
        ?>
        <div class="podcraftr-meta-box-container">
            <?php if ($last_creation_time): ?>
                <div class="podcraftr-last-created">
                    <?php
                    /* translators: %s: date and time when the podcast was last created */
                    printf(
                        esc_html__('Podcast last created on %s.', 'podcraftr-podcast-creator'),
                        esc_html($last_creation_time)
                    );
                    ?>
                </div>
            <?php endif; ?>

            <button type="button" class="button button-primary" id="create-podcast-episode">
                <?php esc_html_e('Create Podcast Episode', 'podcraftr-podcast-creator'); ?>
            </button>
            <div id="podcraftr-podcast-modal" class="podcraftr-podcast-modal" style="display:none; margin-top:10px;">
                <h2><?php esc_html_e('Select Podcast Series', 'podcraftr-podcast-creator'); ?></h2>
                <?php if ($podcasts): ?>
                    <select id="podcraftr_podcast_series" class="podcraftr-podcast-select">
                        <option value=""><?php esc_html_e('Select a podcast', 'podcraftr-podcast-creator'); ?></option>
                        <?php foreach ($podcasts as $podcast): ?>
                            <option value="<?php echo esc_attr($podcast['id']); ?>">
                                <?php echo esc_html($podcast['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <p><?php esc_html_e('No podcasts found. Please check your API settings.', 'podcraftr-podcast-creator'); ?></p>
                <?php endif; ?>
                <button type="button" class="button button-secondary" id="submit-podcast-episode" style="margin-top:10px;">
                    <?php esc_html_e('Submit', 'podcraftr-podcast-creator'); ?>
                </button>
            </div>
        </div>
        <?php
    }


    /**
     * Enqueue Admin Scripts and Styles
     *
     * @param string $hook
     */
    public function enqueue_admin_scripts($hook) {
        if ($hook != 'post.php' && $hook != 'post-new.php') {
            return;
        }

        // Enqueue custom script
        wp_enqueue_script(
            'podcraftr-podcast-script',
            plugin_dir_url(__FILE__) . 'js/podcraftr-podcast.js',
            array('jquery'),
            filemtime(plugin_dir_path(__FILE__) . 'js/podcraftr-podcast.js'), // Dynamic version based on file modification time
            true // Load in footer
        );

        // Enqueue custom styles
        wp_enqueue_style(
            'podcraftr-podcast-style',
            plugin_dir_url(__FILE__) . 'css/podcraftr-podcast.css',
            array(),
            filemtime(plugin_dir_path(__FILE__) . 'css/podcraftr-podcast.css') // Dynamic version
        );

        // Localize script with AJAX URL and nonce
        wp_localize_script('podcraftr-podcast-script', 'podcraftr_ajax_object', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('podcraftr_nonce'),
            'loading_text' => esc_html__('Creating podcast episode...', 'podcraftr-podcast-creator'),
            'success_text' => esc_html__('Podcast episode created successfully!', 'podcraftr-podcast-creator'),
            'error_text'   => esc_html__('An error occurred while creating the podcast episode.', 'podcraftr-podcast-creator'),
        ));
    }

    /**
     * Handle AJAX Request to Create Podcast Episode
     */
    public function create_podcast_episode() {
        // Check nonce for security
        check_ajax_referer('podcraftr_nonce', 'nonce');

        // Get and sanitize POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $podcast_id = isset($_POST['podcast_id']) ? sanitize_text_field(wp_unslash($_POST['podcast_id'])) : '';

        if (!$post_id || !$podcast_id) {
            wp_send_json_error(__('Invalid post or podcast ID.', 'podcraftr-podcast-creator'));
            wp_die();
        }

        // Get the post
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'post') {
            wp_send_json_error(__('Invalid post.', 'podcraftr-podcast-creator'));
            wp_die();
        }

        // Get API credentials
        $api_token = get_option('podcraftr_api_token');
        $email = get_option('podcraftr_email');

        if (!$api_token || !$email) {
            wp_send_json_error(__('API token or email not set in settings.', 'podcraftr-podcast-creator'));
            wp_die();
        }

        // Prepare data for API request
        $data = array(
            'episode' => array(
                'title'       => $post->post_title,
                'source_html' => apply_filters('the_content', $post->post_content), // Apply content filters
            ),
            'podcast_id' => $podcast_id,
        );

        // Make API request
        $response = wp_remote_post('https://app.podcraftr.com/api/v1/podcasts/' . $podcast_id . '/episodes', array( // Updated URL
            'headers' => array(
                'Authorization' => 'Token token=' . $api_token . ',email=' . $email,
                'Content-Type'  => 'application/json',
            ),
            'body'    => wp_json_encode($data),
            'timeout' => 30,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(__('API request failed: ', 'podcraftr-podcast-creator') . $response->get_error_message());
            wp_die();
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);

        if (($status_code === 201 || $status_code === 200) && isset($result['id'])) { // Modified to accept 200 and 201
            // Store the last creation time as post meta
            $current_time = current_time('mysql');
            update_post_meta($post_id, '_podcraftr_last_creation_time', $current_time);

            set_transient('podcraftr_podcast_success_' . get_current_user_id(), __('Podcast episode created successfully!', 'podcraftr-podcast-creator'), 30);
            wp_send_json_success(__('Podcast episode created successfully!', 'podcraftr-podcast-creator'));
        } else {
            // Attempt to extract error message from API response
            $error_message = __('Failed to create podcast episode.', 'podcraftr-podcast-creator');
            if (isset($result['error'])) {
                $error_message = $result['error'];
            } elseif (isset($result['message'])) {
                $error_message = $result['message'];
            }

            set_transient('podcraftr_podcast_error_' . get_current_user_id(), $error_message, 30);
            wp_send_json_error($error_message);
        }

        wp_die();
    }

    /**
     * Display Admin Notices
     */
    public function display_admin_notices() {
        $user_id = get_current_user_id();

        if ($message = get_transient('podcraftr_podcast_success_' . $user_id)) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p></div>';
            delete_transient('podcraftr_podcast_success_' . $user_id);
        }

        if ($message = get_transient('podcraftr_podcast_error_' . $user_id)) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($message) . '</p></div>';
            delete_transient('podcraftr_podcast_error_' . $user_id);
        }
    }

    /**
     * Add Settings link on Plugins page
     *
     * @param array $links
     * @return array
     */
    public function add_plugin_action_links($links) {
        $settings_link = '<a href="' . esc_url(admin_url('options-general.php?page=podcraftr-podcast-creator')) . '">' . esc_html__('Settings', 'podcraftr-podcast-creator') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}

endif;

// Initialize the plugin
function podcraftr_podcast_creator_init() {
    PodcraftrPodcastCreator::get_instance();
}

add_action('plugins_loaded', 'podcraftr_podcast_creator_init');
