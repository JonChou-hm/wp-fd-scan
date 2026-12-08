<?php
/**
 * Plugin Name: Sage Auto Upload Images
 * Plugin URI: https://wordpress.org/plugins/sage-auto-upload-images/
 * Description: Automatically detect external images in the post content, import them to your site, add them to the media library, and replace image URLs.
 * Tags: upload images, auto upload images, image url, external images, media,
 * Version: 1.0.0
 * Author: Joseph Adediji
 * Author URI: https://profiles.wordpress.org/josylad/
 * License: GPL3
 */

if (!defined('ABSPATH')) {
    exit;
}

// Define constants
define('SAUIMG_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SAUIMG_PLUGIN_URL', plugin_dir_url(__FILE__));

// Register plugin settings
function sauimg_register_settings() {
    register_setting('sauimg_settings_group', 'sauimg_settings', 'sauimg_sanitize_settings');
    add_settings_section('sauimg_main_section', 'Sage Auto Upload Images Settings', null, 'sauimg-settings');

    add_settings_field('sauimg_excluded_post_types', 'Excluded Post Types', 'sauimg_excluded_post_types_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_excluded_domains', 'Excluded Domains', 'sauimg_excluded_domains_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_base_url', 'Custom Base URL', 'sauimg_base_url_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_filename_pattern', 'Image File Name Pattern', 'sauimg_filename_pattern_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_alt_pattern', 'Image Alt Pattern', 'sauimg_alt_pattern_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_max_width', 'Max Image Width', 'sauimg_max_width_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_max_height', 'Max Image Height', 'sauimg_max_height_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_auto_featured_image', 'Auto Set Featured Image', 'sauimg_auto_featured_image_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_compression_quality', 'JPEG Compression Quality', 'sauimg_compression_quality_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_skip_duplicates', 'Skip Duplicate Images', 'sauimg_skip_duplicates_field', 'sauimg-settings', 'sauimg_main_section');
    add_settings_field('sauimg_retry_attempts', 'Download Retry Attempts', 'sauimg_retry_attempts_field', 'sauimg-settings', 'sauimg_main_section');
}

function sauimg_excluded_post_types_field() {
    $options = get_option('sauimg_settings');
    $post_types = get_post_types(['public' => true], 'objects');
    $excluded = isset($options['excluded_post_types']) ? (array)$options['excluded_post_types'] : [];
    echo '<div class="d-flex flex-wrap gap-3">';
    foreach ($post_types as $type) {
        $id = 'sauimg_exclude_' . $type->name;
        echo '<div class="form-check">';
        echo '<input class="form-check-input" type="checkbox" name="sauimg_settings[excluded_post_types][]" value="' . esc_attr($type->name) . '"' . (in_array($type->name, $excluded) ? ' checked' : '') . ' id="' . esc_attr($id) . '">';
        echo '<label class="form-check-label" for="' . esc_attr($id) . '">' . esc_html($type->label) . '</label>';
        echo '</div>';
    }
    echo '</div>';
}

function sauimg_excluded_domains_field() {
    $options = get_option('sauimg_settings');
    $val = isset($options['excluded_domains']) ? $options['excluded_domains'] : '';
    echo '<input type="text" name="sauimg_settings[excluded_domains]" value="' . esc_attr($val) . '" class="form-control">';
    echo '<div class="form-text">Comma-separated list of domains to exclude (e.g. example.com,another.com)</div>';
}

function sauimg_base_url_field() {
    $options = get_option('sauimg_settings');
    $val = isset($options['base_url']) ? $options['base_url'] : '';
    echo '<input type="text" name="sauimg_settings[base_url]" value="' . esc_attr($val) . '" class="form-control">';
    echo '<div class="form-text">Custom base URL for uploaded images (optional)</div>';
}

function sauimg_filename_pattern_field() {
    $options = get_option('sauimg_settings');
    $val = isset($options['filename_pattern']) ? $options['filename_pattern'] : '';
    echo '<input type="text" name="sauimg_settings[filename_pattern]" value="' . esc_attr($val) . '" class="form-control">';
    echo '<div class="form-text">Pattern for image file names (e.g. post-{post_id}-image-{index})</div>';
}

function sauimg_alt_pattern_field() {
    $options = get_option('sauimg_settings');
    $val = isset($options['alt_pattern']) ? $options['alt_pattern'] : '';
    echo '<input type="text" name="sauimg_settings[alt_pattern]" value="' . esc_attr($val) . '" class="form-control">';
    echo '<div class="form-text">Pattern for image alt text (e.g. Image for post {post_title})</div>';
}

function sauimg_max_width_field() {
    $options = get_option('sauimg_settings');
    $val = isset($options['max_width']) ? $options['max_width'] : '';
    echo '<input type="number" name="sauimg_settings[max_width]" value="' . esc_attr($val) . '" class="form-control w-auto d-inline-block"> <span class="ms-2">px</span>';
}

function sauimg_max_height_field() {
    $options = get_option('sauimg_settings');
    $val = isset($options['max_height']) ? $options['max_height'] : '';
    echo '<input type="number" name="sauimg_settings[max_height]" value="' . esc_attr($val) . '" class="form-control w-auto d-inline-block"> <span class="ms-2">px</span>';
}

function sauimg_auto_featured_image_field() {
    $options = get_option('sauimg_settings');
    $checked = isset($options['auto_featured_image']) && $options['auto_featured_image'] ? ' checked' : '';
    echo '<div class="form-check">';
    echo '<input class="form-check-input" type="checkbox" name="sauimg_settings[auto_featured_image]" value="1"' . esc_attr($checked) . ' id="sauimg_auto_featured_image">';
    echo '<label class="form-check-label" for="sauimg_auto_featured_image">Automatically set first imported image as featured image (if post has no featured image)</label>';
    echo '</div>';
}

function sauimg_compression_quality_field() {
    $options = get_option('sauimg_settings');
    $val = isset($options['compression_quality']) ? $options['compression_quality'] : '82';
    echo '<input type="number" name="sauimg_settings[compression_quality]" value="' . esc_attr($val) . '" class="form-control w-auto d-inline-block" min="1" max="100"> <span class="ms-2">% (1-100, default: 82)</span>';
    echo '<div class="form-text">Lower values = smaller file size but lower quality. WordPress default is 82%.</div>';
}

function sauimg_skip_duplicates_field() {
    $options = get_option('sauimg_settings');
    $checked = isset($options['skip_duplicates']) && $options['skip_duplicates'] ? ' checked' : '';
    echo '<div class="form-check">';
    echo '<input class="form-check-input" type="checkbox" name="sauimg_settings[skip_duplicates]" value="1"' . esc_attr($checked) . ' id="sauimg_skip_duplicates">';
    echo '<label class="form-check-label" for="sauimg_skip_duplicates">Skip importing images that already exist in the media library (based on filename)</label>';
    echo '</div>';
}

function sauimg_retry_attempts_field() {
    $options = get_option('sauimg_settings');
    $val = isset($options['retry_attempts']) ? $options['retry_attempts'] : '3';
    echo '<input type="number" name="sauimg_settings[retry_attempts]" value="' . esc_attr($val) . '" class="form-control w-auto d-inline-block" min="0" max="10"> <span class="ms-2">attempts (0-10, default: 3)</span>';
    echo '<div class="form-text">Number of times to retry failed downloads with exponential backoff. 0 = no retries.</div>';
}

add_action('admin_init', 'sauimg_register_settings');

// Add settings page to menu
function sauimg_add_settings_page() {
    add_options_page(
        'Sage Auto Upload Images',
        'Sage Auto Upload Images',
        'manage_options',
        'sauimg-settings',
        'sauimg_render_settings_page'
    );
}
add_action('admin_menu', 'sauimg_add_settings_page');

// Store upload results for admin notice
function sauimg_store_upload_result($result) {
    if (!is_admin()) return;
    set_transient('sauimg_upload_result', $result, 60);
}

// Show admin notice after post save
function sauimg_admin_notice() {
    if ($result = get_transient('sauimg_upload_result')) {
        delete_transient('sauimg_upload_result');
        if (!empty($result['uploaded'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($result['uploaded']) . ' image(s) were auto-uploaded and attached to this post.</p></div>';
        }
        if (!empty($result['errors'])) {
            echo '<div class="notice notice-error is-dismissible"><p>Some images could not be uploaded:</p><ul>';
            foreach ($result['errors'] as $err) {
                echo '<li>' . esc_html($err) . '</li>';
            }
            echo '</ul></div>';
        }
    }
}
add_action('admin_notices', 'sauimg_admin_notice');

// Helper function to check if an attachment with the same filename exists
function sauimg_attachment_exists($filename) {
    // Create cache key
    $cache_key = 'sauimg_attachment_exists_' . md5($filename);

    // Try to get from cache first
    $cached_result = wp_cache_get($cache_key, 'sauimg');
    if ($cached_result !== false) {
        return $cached_result;
    }

    // Check if file already exists in uploads directory
    $upload_dir = wp_upload_dir();
    $file_path = $upload_dir['path'] . '/' . $filename;
    $exists = file_exists($file_path);

    // If file doesn't exist locally, also check if attachment with same name exists
    if (!$exists) {
        // Use get_posts with post_name search (more efficient than meta_query)
        $name_without_ext = pathinfo($filename, PATHINFO_FILENAME);
        $posts = get_posts([
            'post_type' => 'attachment',
            'name' => $name_without_ext,
            'numberposts' => 1,
            'fields' => 'ids',
            'suppress_filters' => false, // WordPress best practice: enable caching and filters
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false
        ]);
        $exists = !empty($posts);
    }

    // Cache the result for 1 hour
    wp_cache_set($cache_key, $exists, 'sauimg', HOUR_IN_SECONDS);

    return $exists;
}

// Helper function to download image with retry mechanism
function sauimg_download_with_retry($url, $max_retries = 3) {
    $attempt = 0;
    $delay = 1; // Initial delay in seconds

    while ($attempt <= $max_retries) {
        $image_data = wp_remote_get($url, ['timeout' => 30]);

        if (!is_wp_error($image_data) && wp_remote_retrieve_response_code($image_data) == 200) {
            return $image_data; // Success
        }

        $attempt++;
        if ($attempt <= $max_retries) {
            sleep($delay);
            $delay *= 2; // Exponential backoff
        }
    }

    return $image_data; // Return the last failed attempt
}

// Enhanced process function to store results and log errors
function sauimg_process_post_images($post_id, $post, $update) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if ($post->post_type === 'revision') return;
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) return;

    $options = get_option('sauimg_settings');
    $excluded_types = isset($options['excluded_post_types']) ? (array)$options['excluded_post_types'] : [];
    if (in_array($post->post_type, $excluded_types)) return;

    $content = $post->post_content;
    $result = ['uploaded' => 0, 'errors' => []];
    $new_content = sauimg_handle_images_in_content($content, $post_id, $options, $result);
    if ($new_content !== $content) {
        remove_action('save_post', 'sauimg_process_post_images', 10);
        wp_update_post([
            'ID' => $post_id,
            'post_content' => $new_content
        ]);
        add_action('save_post', 'sauimg_process_post_images', 10, 3);
    }
    if ($result['uploaded'] > 0 || !empty($result['errors'])) {
        sauimg_store_upload_result($result);
    }
}

// Add error logging and result tracking
function sauimg_handle_images_in_content($content, $post_id, $options = [], &$result = null) {
    if (!preg_match_all('/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $content, $matches)) {
        return $content;
    }
    $srcs = $matches[1];
    $excluded_domains = isset($options['excluded_domains']) ? array_map('trim', explode(',', $options['excluded_domains'])) : [];
    $base_url = isset($options['base_url']) ? trim($options['base_url']) : '';
    $filename_pattern = isset($options['filename_pattern']) ? $options['filename_pattern'] : 'post-{post_id}-image-{index}';
    $alt_pattern = isset($options['alt_pattern']) ? $options['alt_pattern'] : '';
    $max_width = isset($options['max_width']) ? intval($options['max_width']) : 0;
    $max_height = isset($options['max_height']) ? intval($options['max_height']) : 0;
    $retry_attempts = isset($options['retry_attempts']) ? intval($options['retry_attempts']) : 3;
    $post = get_post($post_id);
    $post_title = $post ? $post->post_title : '';
    $upload_dir = wp_upload_dir();
    if ($result === null) $result = ['uploaded' => 0, 'errors' => []];
    foreach ($srcs as $i => $src) {
        if (strpos($src, $upload_dir['baseurl']) === 0) continue;
        $host = parse_url($src, PHP_URL_HOST);
        if ($host && in_array($host, $excluded_domains)) continue;
        $image_data = sauimg_download_with_retry($src, $retry_attempts);
        if (is_wp_error($image_data) || wp_remote_retrieve_response_code($image_data) != 200) {
            $err = 'Failed to download: ' . $src;
            $result['errors'][] = $err;
            continue;
        }
        $body = wp_remote_retrieve_body($image_data);
        $image_info = pathinfo(parse_url($src, PHP_URL_PATH));
        $ext = isset($image_info['extension']) ? strtolower($image_info['extension']) : 'jpg';
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) $ext = 'jpg';
        $filename = $filename_pattern;
        $filename = str_replace(['{post_id}', '{index}'], [$post_id, $i+1], $filename);
        $filename = sanitize_file_name($filename) . '.' . $ext;
        $filepath = $upload_dir['path'] . '/' . $filename;

        // Check for duplicates if enabled
        $skip_duplicates = isset($options['skip_duplicates']) && $options['skip_duplicates'];
        if ($skip_duplicates && sauimg_attachment_exists($filename)) {
            continue; // Skip this image as it already exists
        }
        if (file_put_contents($filepath, $body) === false) {
            $err = 'Failed to save file: ' . $filepath;
            $result['errors'][] = $err;
            continue;
        }
        // Process image with resizing and/or compression
        if (file_exists($filepath)) {
            $editor = wp_get_image_editor($filepath);
            if (!is_wp_error($editor)) {
                $needs_processing = false;

                // Apply resizing if needed
                if ($max_width > 0 || $max_height > 0) {
                    $editor->resize($max_width > 0 ? $max_width : null, $max_height > 0 ? $max_height : null, false);
                    $needs_processing = true;
                }

                // Apply compression if it's a JPEG and compression quality is set
                $compression_quality = isset($options['compression_quality']) ? intval($options['compression_quality']) : 82;
                if (in_array($ext, ['jpg', 'jpeg']) && $compression_quality != 82) {
                    $editor->set_quality($compression_quality);
                    $needs_processing = true;
                }

                // Save if any processing was applied
                if ($needs_processing) {
                    $editor->save($filepath);
                }
            }
        }
        $attachment = [
            'post_mime_type' => wp_check_filetype($filename, null)['type'],
            'post_title' => $filename,
            'post_content' => '',
            'post_status' => 'inherit'
        ];
        $attach_id = wp_insert_attachment($attachment, $filepath, $post_id);
        if (is_wp_error($attach_id)) {
            $err = 'Failed to insert media: ' . $filename;
            $result['errors'][] = $err;
            continue;
        }
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        $attach_data = wp_generate_attachment_metadata($attach_id, $filepath);
        wp_update_attachment_metadata($attach_id, $attach_data);

        // Auto set featured image if enabled and post has no featured image
        $auto_featured = isset($options['auto_featured_image']) && $options['auto_featured_image'];
        if ($auto_featured && !has_post_thumbnail($post_id)) {
            set_post_thumbnail($post_id, $attach_id);
        }

        $new_url = $base_url ? trailingslashit($base_url) . basename($filepath) : $upload_dir['url'] . '/' . basename($filepath);
        $pattern = '/(<img[^>]+src=["\'])' . preg_quote($src, '/') . '(["\'][^>]*>)/i';
        $alt = $alt_pattern ? str_replace(['{post_title}', '{post_id}', '{index}'], [$post_title, $post_id, $i+1], $alt_pattern) : '';
        $replacement = '$1' . esc_url($new_url) . '$2';
        if ($alt) {
            $replacement = preg_replace('/alt=["\'][^"\']*["\']/', 'alt="' . esc_attr($alt) . '"', $replacement);
            if (!preg_match('/alt=["\']/', $replacement)) {
                $replacement = preg_replace('/(<img[^>]+)(>)/i', '$1 alt="' . esc_attr($alt) . '"$2', $replacement);
            }
        }
        $content = preg_replace($pattern, $replacement, $content, 1);
        $result['uploaded']++;
    }
    return $content;
}

// Enqueue Bootstrap for plugin admin UI
function sauimg_enqueue_admin_assets($hook) {
    if ($hook !== 'settings_page_sauimg-settings') return;
    wp_enqueue_style('sauimg-bootstrap', plugins_url('assets/css/bootstrap.min.css', __FILE__), array(), '5.3.3');
    wp_enqueue_script('sauimg-bootstrap', plugins_url('assets/js/bootstrap.bundle.js', __FILE__), array('jquery'), '5.3.3', true);
}
add_action('admin_enqueue_scripts', 'sauimg_enqueue_admin_assets');

// Enhanced settings page with Bootstrap UI
function sauimg_render_settings_page() {
    ?>
    <div class="wrap container mt-4">
        <h1 class="mb-4">Sage Auto Upload Images</h1>
        <div class="row">
            <div class="col-lg-8">
                <ul class="nav nav-tabs mb-3" id="sauimgTab" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="settings-tab" data-bs-toggle="tab" data-bs-target="#settings" type="button" role="tab" aria-controls="settings" aria-selected="true">Settings</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="bulk-tab" data-bs-toggle="tab" data-bs-target="#bulk" type="button" role="tab" aria-controls="bulk" aria-selected="false">Bulk Import External Images</button>
                    </li>
                </ul>
                <div class="tab-content" id="sauimgTabContent">
                    <div class="tab-pane fade show active" id="settings" role="tabpanel" aria-labelledby="settings-tab">
                        <div class="card mb-4">
                            <div class="card-body">
                                <form method="post" action="options.php">
                                    <?php
                                    settings_fields('sauimg_settings_group');
                                    do_settings_sections('sauimg-settings');
                                    submit_button('Save Settings', 'primary');
                                    ?>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="bulk" role="tabpanel" aria-labelledby="bulk-tab">
                        <div class="card mb-4">
                            <div class="card-body">
                                <?php sauimg_bulk_process_page(false); ?>
                            </div>
                        </div>
                        <?php sauimg_bulk_process_page(true); ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">🚀 Recommended SEO Plugins</h5>
                    </div>
                    <div class="card-body">
                        <!-- Smart Image SEO Plugin -->
                        <div class="mb-4">
                            <h6 class="fw-bold text-primary">Smart Image SEO</h6>
                            <p class="small text-muted mb-2">Auto Alt Text Generator & Bulk Image Optimizer</p>
                            <p class="small">Automatically generate alt text, titles, captions, and descriptions for images to boost SEO and accessibility compliance.</p>
                            <div class="d-flex gap-2">
                                <a href="https://wordpress.org/plugins/smart-image-seo/" target="_blank" class="btn btn-sm btn-outline-primary">View Plugin</a>
                                <a href="<?php echo esc_url(admin_url('plugin-install.php?s=smart-image-seo&tab=search&type=term')); ?>" class="btn btn-sm btn-primary">Install</a>
                            </div>
                        </div>

                        <!-- SageLink Plugin -->
                        <div class="mb-3">
                            <h6 class="fw-bold text-success">SageLink</h6>
                            <p class="small text-muted mb-2">SEO Internal Link Builder & Auto Linker</p>
                            <p class="small">Automatically create intelligent internal links between your content to improve SEO rankings and user navigation.</p>
                            <div class="d-flex gap-2">
                                <a href="https://wordpress.org/plugins/sagelink/" target="_blank" class="btn btn-sm btn-outline-success">View Plugin</a>
                                <a href="<?php echo esc_url(admin_url('plugin-install.php?s=sagelink&tab=search&type=term')); ?>" class="btn btn-sm btn-success">Install</a>
                            </div>
                        </div>

                        <hr class="my-3">
                        <p class="small text-muted mb-0">
                            <strong>Perfect SEO Combo:</strong> Use Sage Auto Upload Images + Smart Image SEO + SageLink for complete content optimization.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
}

// Sanitization callback for settings
function sauimg_sanitize_settings($input) {
    $output = array();
    $output['excluded_post_types'] = isset($input['excluded_post_types']) && is_array($input['excluded_post_types'])
        ? array_map('sanitize_key', $input['excluded_post_types']) : array();
    $output['excluded_domains'] = isset($input['excluded_domains']) ? sanitize_text_field($input['excluded_domains']) : '';
    $output['base_url'] = isset($input['base_url']) ? esc_url_raw($input['base_url']) : '';
    $output['filename_pattern'] = isset($input['filename_pattern']) ? sanitize_text_field($input['filename_pattern']) : '';
    $output['alt_pattern'] = isset($input['alt_pattern']) ? sanitize_text_field($input['alt_pattern']) : '';
    $output['max_width'] = isset($input['max_width']) ? intval($input['max_width']) : '';
    $output['max_height'] = isset($input['max_height']) ? intval($input['max_height']) : '';
    $output['auto_featured_image'] = isset($input['auto_featured_image']) ? 1 : 0;
    $output['compression_quality'] = isset($input['compression_quality']) ? max(1, min(100, intval($input['compression_quality']))) : 82;
    $output['skip_duplicates'] = isset($input['skip_duplicates']) ? 1 : 0;
    $output['retry_attempts'] = isset($input['retry_attempts']) ? max(0, min(10, intval($input['retry_attempts']))) : 3;
    return $output;
}

// Update sauimg_bulk_process_page to allow log-only output
function sauimg_bulk_process_page($log_only = false) {
    if (!current_user_can('manage_options')) return;
    static $log = [], $show_success = false, $processed = 0, $page = 1;
    $nonce_action = 'sauimg_bulk_process';
    $nonce_field = 'sauimg_bulk_nonce';
    if ($log_only) {
        // Only output the log box
        if (!empty($log)) {
            echo '<div class="mt-4">';
            echo '<h5>Bulk Import Log</h5>';
            echo '<div class="list-group">';
            foreach ($log as $entry) {
                echo '<div class="list-group-item">';
                echo '<strong>' . esc_html($entry['title']) . '</strong>: ';
                echo esc_html($entry['uploaded']) . ' image(s) uploaded.';
                if (!empty($entry['errors'])) {
                    echo '<ul class="mb-0 mt-2 text-danger small">';
                    foreach ($entry['errors'] as $err) {
                        echo '<li>' . esc_html($err) . '</li>';
                    }
                    echo '</ul>';
                }
                echo '</div>';
            }
            echo '</div>';
            echo '</div>';
        }
        return;
    }
    $show_success = false;
    $processed = 0;
    $log = [];
    if (isset($_POST['sauimg_bulk_process']) && isset($_POST[$nonce_field])) {
        $nonce = sanitize_text_field(wp_unslash($_POST[$nonce_field]));
        if (wp_verify_nonce($nonce, $nonce_action)) {
            $page = isset($_POST['sauimg_bulk_page']) ? intval($_POST['sauimg_bulk_page']) : 1;
            $args = [
                'post_type' => 'any',
                'post_status' => 'any',
                'posts_per_page' => 10,
                'paged' => $page
            ];
            $query = new WP_Query($args);
            if ($query->have_posts()) {
                foreach ($query->posts as $post) {
                    $options = get_option('sauimg_settings');
                    $content = $post->post_content;
                    $result = ['uploaded' => 0, 'errors' => []];
                    $new_content = sauimg_handle_images_in_content($content, $post->ID, $options, $result);
                    if ($new_content !== $content) {
                        wp_update_post([
                            'ID' => $post->ID,
                            'post_content' => $new_content
                        ]);
                    }
                    $processed++;
                    $log[] = [
                        'title' => get_the_title($post->ID),
                        'uploaded' => $result['uploaded'],
                        'errors' => $result['errors']
                    ];
                }
            }
            $show_success = true;
        }
    }
    $page = isset($_POST['sauimg_bulk_page']) ? intval($_POST['sauimg_bulk_page']) : 1;
    if ($show_success) {
        echo '<div class="alert alert-success alert-dismissible fade show" role="alert">Bulk processed ' . esc_html($processed) . ' posts on this page.<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
        // Output script to activate the bulk tab
        echo '<script>document.addEventListener("DOMContentLoaded",function(){
            var bulkTab = document.getElementById("bulk-tab");
            if(bulkTab){
                var tab = new bootstrap.Tab(bulkTab);
                tab.show();
            }
        });</script>';
    }
    echo '<h2 class="h4 mb-3">Bulk Import External Images</h2>';
    echo '<form method="post" class="row g-3">';
    echo '<input type="hidden" name="sauimg_bulk_page" value="' . esc_attr($page + 1) . '">';
    echo '<input type="hidden" name="sauimg_active_tab" value="bulk">';
    wp_nonce_field($nonce_action, $nonce_field);
    echo '<div class="col-auto"><button type="submit" name="sauimg_bulk_process" class="btn btn-primary">Process Next 10 Posts</button></div>';
    echo '</form>';
}

// Add settings link to plugins list page
function sauimg_plugin_action_links($links) {
    $settings_url = admin_url('options-general.php?page=sauimg-settings');
    $settings_link = '<a href="' . esc_url($settings_url) . '">' . esc_html__('Settings', 'sage-auto-upload-images') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'sauimg_plugin_action_links');
