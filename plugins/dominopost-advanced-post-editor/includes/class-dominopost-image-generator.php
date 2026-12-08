<?php
/**
 * DominoPost Image Generator Class
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class DominoPost_Image_Generator
{
    public function __construct()
    {
        // Enqueue modal HTML in admin footer
        add_action('admin_footer', array($this, 'add_image_generator_modal_html'));

        // AJAX handlers
        add_action('wp_ajax_dominopost_search_images', array($this, 'ajax_search_images'));
        add_action('wp_ajax_dominopost_download_import_image', array($this, 'ajax_download_import_image'));
    }

    /**
     * Search Unsplash images (requires the site's own Unsplash Access Key)
     */
    public function ajax_search_images()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Unauthorized.'));
        }

        $description = isset($_POST['description']) ? sanitize_text_field($_POST['description']) : '';
        if (empty($description)) {
            wp_send_json_error(array('message' => 'Description is required.'));
        }

        // 1. Keyword Extraction
        $keywords = $this->extract_keywords($description);

        // 2. Fetch images from Unsplash API
        $images = $this->fetch_unsplash_images($keywords);
        if (is_wp_error($images)) {
            wp_send_json_error(array('message' => $images->get_error_message()));
        }

        wp_send_json_success($images);
    }

    /**
     * Extract key search terms from user description
     */
    private function extract_keywords($description)
    {
        $options = get_option('dominopost_ai_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        // If Open AI key is configured, use it for super accurate keyphrase extraction
        if (!empty($api_key)) {
            try {
                $api_url = 'https://api.openai.com/v1/chat/completions';
                $model = isset($options['model']) ? $options['model'] : 'gpt-4o-mini';

                $system_prompt = "You are a keyword extraction assistant. Given a description of an image that a user wants, return EXACTLY 2 to 3 most relevant search keywords in English, separated by a single space. Output absolutely nothing else (no punctuation, no preamble, no wrapper). For example, if description is 'A cute golden retriever playing with a red ball in grass', output: 'golden retriever grass'.";

                $body = array(
                    'model' => $model,
                    'messages' => array(
                        array('role' => 'system', 'content' => $system_prompt),
                        array('role' => 'user', 'content' => $description)
                    ),
                    'temperature' => 0.3,
                    'max_tokens' => 20
                );

                $args = array(
                    'body' => json_encode($body),
                    'headers' => array('Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key),
                    'timeout' => 300,
                    'method' => 'POST'
                );

                $response = wp_remote_post($api_url, $args);
                if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                    $res_body = wp_remote_retrieve_body($response);
                    $data = json_decode($res_body, true);
                    if (isset($data['choices'][0]['message']['content'])) {
                        $extracted = trim(sanitize_text_field($data['choices'][0]['message']['content']));
                        if (!empty($extracted)) {
                            return $extracted;
                        }
                    }
                }
            } catch (Exception $e) {
                // Fail silently and use PHP fallback
            }
        }

        // PHP Fallback text extraction
        // Remove common filler words
        $stop_words = array('a', 'an', 'the', 'on', 'in', 'with', 'for', 'of', 'and', 'at', 'by', 'from', 'to', 'want', 'like', 'show', 'draw', 'picture', 'photo', 'image', 'generate', 'create', 'please', 'me');
        $words = explode(' ', strtolower($description));
        $filtered = array();
        foreach ($words as $word) {
            $cleaned = preg_replace('/[^a-z0-9]/', '', $word);
            if (!empty($cleaned) && !in_array($cleaned, $stop_words) && strlen($cleaned) > 2) {
                $filtered[] = $cleaned;
            }
        }

        if (empty($filtered)) {
            return $description; // fallback to full query if nothing remains
        }

        // Limit to 3 keywords
        return implode(' ', array_slice($filtered, 0, 3));
    }

    /**
     * Query the Unsplash API. Returns a list of images, or WP_Error with a clear message.
     * There are no canned/fallback photos: unrelated pictures are worse than none.
     */
    private function fetch_unsplash_images($keywords)
    {
        $res = DominoPost_Unsplash::search($keywords, 6);

        if ($res['error'] === 'none_found') {
            return array(); // valid search, simply no matches
        }
        if ($res['error'] !== '') {
            return new WP_Error('dp_unsplash_' . $res['error'], DominoPost_Unsplash::notice($res['error']));
        }

        $images = array();
        foreach ($res['images'] as $img) {
            $images[] = array(
                'id'               => $img['id'],
                'thumb'            => $img['thumb'],
                'full'             => $img['full'],
                // The editor script concatenates these into HTML, so hand them over escaped.
                'photographer'     => esc_html($img['photographer']),
                'photographer_url' => esc_url($img['photographer_url']),
                'description'      => esc_html($img['alt']),
            );
        }
        return $images;
    }
    /**
     * Download image, add to WordPress Media Library, and return editor HTML
     */
    public function ajax_download_import_image()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Unauthorized.'));
        }

        $image_url = isset($_POST['image_url']) ? esc_url_raw($_POST['image_url']) : '';
        $description = isset($_POST['description']) ? sanitize_text_field($_POST['description']) : 'Dominopost Generated Image';
        $photographer = isset($_POST['photographer']) ? sanitize_text_field($_POST['photographer']) : '';
        $photographer_url = isset($_POST['photographer_url']) ? esc_url_raw($_POST['photographer_url']) : '';

        if (empty($image_url)) {
            wp_send_json_error(array('message' => 'Image URL is required.'));
        }

        // Required WordPress files for media sideloading
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');

        // Temporarily disable SSL verify for downloading image in local environments
        add_filter('http_request_args', array($this, 'disable_ssl_verify_args'), 10, 2);

        // Download image to temp folder
        $tmp_file = download_url($image_url);

        // Remove SSL verify filter
        remove_filter('http_request_args', array($this, 'disable_ssl_verify_args'), 10);

        if (is_wp_error($tmp_file)) {
            wp_send_json_error(array('message' => 'Failed to download image: ' . $tmp_file->get_error_message()));
        }

        // Set up file array
        $file_array = array(
            'name' => sanitize_title($description) . '.jpg',
            'tmp_name' => $tmp_file
        );

        // Import into media library
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $attachment_id = media_handle_sideload($file_array, $post_id, $description);

        // Delete temp file if still exists
        if (file_exists($tmp_file)) {
            @unlink($tmp_file);
        }

        if (is_wp_error($attachment_id)) {
            wp_send_json_error(array('message' => 'Failed to import image to Media Library: ' . $attachment_id->get_error_message()));
        }

        // Add Unsplash attribution/credit meta
        if (!empty($photographer)) {
            update_post_meta($attachment_id, '_dominopost_unsplash_photographer', $photographer);
            update_post_meta($attachment_id, '_dominopost_unsplash_photographer_url', $photographer_url);
            
            // Set image caption/description to credit photographer
            $credit_text = sprintf('Photo by %s on Unsplash', $photographer);
            wp_update_post(array(
                'ID' => $attachment_id,
                'post_excerpt' => $credit_text
            ));
        }

        // Get full image url
        $full_image_url = wp_get_attachment_url($attachment_id);

        // Build premium SEO responsive HTML image tag
        $alt_text = esc_attr($description);
        $image_html = sprintf(
            '<figure class="wp-block-image size-large"><img src="%1$s" alt="%2$s" class="wp-image-%3$d aligncenter" /><figcaption>%4$s</figcaption></figure><p>&nbsp;</p>',
            esc_url($full_image_url),
            $alt_text,
            $attachment_id,
            esc_html(sprintf('Photo by %s on Unsplash', $photographer))
        );

        wp_send_json_success(array(
            'attachment_id' => $attachment_id,
            'image_url' => $full_image_url,
            'html' => $image_html
        ));
    }

    /**
     * Render the beautiful Image Generator modal overlay in admin footer
     */
    public function add_image_generator_modal_html()
    {
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->base, array('post', 'page'))) {
            return;
        }
        ?>
        <div id="dp-image-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <input type="hidden" id="dp-image-nonce" value="<?php echo esc_attr(wp_create_nonce('dominopost-admin-nonce')); ?>" />
            <div class="dp-ai-modal-box" style="max-width: 650px;">
                <!-- Header -->
                <div class="dp-ai-modal-header dp-image-modal-header" style="background: linear-gradient(135deg, #ec4899 0%, #9333ea 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                        </span>
                        <?php esc_html_e('AI Image Generator & Search', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-ai-modal-close dp-image-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>

                <!-- Body -->
                <div class="dp-ai-modal-body">
                    <p class="dp-ai-modal-subtitle">
                        <?php esc_html_e('Describe the image you want. Our AI will extract the key search phrases and pull royalty-free high-resolution photos. Select an image to import it directly into your post.', 'dominopost-advanced-post-editor'); ?>
                    </p>

                    <!-- Textarea for describing the image -->
                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Describe what kind of image you need', 'dominopost-advanced-post-editor'); ?> <span style="color: #ec4899;">*</span></label>
                        <textarea id="dp-image-description" class="dp-ai-textarea" rows="3" placeholder="e.g. A developer writing code on a desk at night with a neon mechanical keyboard and a coffee mug next to a window..."></textarea>
                    </div>

                    <!-- Generate button -->
                    <div style="text-align: right; margin-bottom: 18px;">
                        <button type="button" id="dp-image-search-submit" class="button button-primary dp-ai-btn-primary" style="background: linear-gradient(135deg, #ec4899 0%, #9333ea 100%) !important; color: white !important; box-shadow: 0 4px 12px rgba(217, 70, 239, 0.28) !important;">
                            <?php esc_html_e('Generate & Search Images', 'dominopost-advanced-post-editor'); ?>
                        </button>
                    </div>

                    <!-- Loader -->
                    <div id="dp-image-loader" style="display: none; text-align: center; padding: 32px 0;">
                        <div class="dp-spinner" style="width: 36px; height: 36px; border: 3px solid #f3e8ff; border-top: 3px solid #d946ef; border-radius: 50%; animation: dp-spin 0.9s linear infinite; margin: 0 auto 14px auto;"></div>
                        <p style="color: #64748b; font-size: 13px; font-weight: 600; margin: 0;"><?php esc_html_e('Analyzing description & fetching high-res images...', 'dominopost-advanced-post-editor'); ?></p>
                    </div>

                    <!-- Error Notice -->
                    <div id="dp-image-error" class="dp-ai-alert dp-ai-alert-danger" style="display: none;"></div>

                    <!-- Image Results Grid -->
                    <div id="dp-image-results-wrapper" style="display: none;">
                        <h4 style="font-weight: 700; color: #1e293b; font-size: 13px; margin-top: 0; margin-bottom: 12px;">
                            <?php esc_html_e('Select an image to download and insert:', 'dominopost-advanced-post-editor'); ?>
                        </h4>
                        <div id="dp-image-grid" style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px;"></div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-image-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>
                </div>
            </div>
        </div>

        <style>
            @keyframes dp-spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            .dp-image-card {
                position: relative;
                border-radius: 12px;
                overflow: hidden;
                box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
                border: 1px solid #e2e8f0;
                cursor: pointer;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                aspect-ratio: 4/3;
                background: #f1f5f9;
            }
            .dp-image-card:hover {
                transform: translateY(-4px);
                box-shadow: 0 12px 20px -8px rgba(0,0,0,0.15);
                border-color: #d946ef;
            }
            .dp-image-card img {
                width: 100%;
                height: 100%;
                object-fit: cover;
                transition: transform 0.5s ease;
            }
            .dp-image-card:hover img {
                transform: scale(1.05);
            }
            .dp-image-overlay {
                position: absolute;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: linear-gradient(to top, rgba(15,23,42,0.85) 0%, rgba(15,23,42,0.4) 50%, rgba(15,23,42,0.1) 100%);
                opacity: 0;
                transition: opacity 0.25s ease;
                display: flex;
                flex-direction: column;
                justify-content: flex-end;
                padding: 16px;
                box-sizing: border-box;
            }
            .dp-image-card:hover .dp-image-overlay {
                opacity: 1;
            }
            .dp-image-photographer {
                color: #ffffff;
                font-size: 11px;
                font-weight: 500;
                margin-bottom: 8px;
                text-shadow: 0 1px 2px rgba(0,0,0,0.5);
            }
            .dp-image-insert-btn {
                background: #d946ef;
                color: #ffffff !important;
                border: none;
                border-radius: 6px;
                font-size: 11px;
                font-weight: 700;
                padding: 6px 12px;
                text-align: center;
                cursor: pointer;
                transition: background 0.2s;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                box-shadow: 0 4px 6px rgba(217, 70, 239, 0.2);
            }
            .dp-image-insert-btn:hover {
                background: #c026d3;
            }
            #dp-image-modal-overlay {
                transition: opacity 0.2s ease;
            }
        </style>
        <?php
    }

    /**
     * Disable SSL verification for internal HTTP requests only in local environments
     */
    public function disable_ssl_verify_args($args, $url)
    {
        $env = function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production';
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
        if ($env === 'local' || $env === 'development' || preg_match('/(localhost|\.local|\.test|\.ddev)/i', $host)) {
            $args['sslverify'] = false;
        }
        return $args;
    }
}
