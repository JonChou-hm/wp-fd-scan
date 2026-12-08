<?php
/**
 * Multi Keyword Support Class
 *
 * @package RuxoSEO\Features
 * @since 16.2.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Multi Keyword Class
 *
 * Handles secondary keywords per post/product, AI suggestions, and density calculations.
 */
class Multi_Keyword
{
    /**
     * Constructor
     */
    public function __construct()
    {
        add_action('save_post', [$this, 'save_secondary_keywords'], 10, 2);
        add_action('wp_ajax_ruxoseo_get_keyword_suggestions', [$this, 'get_keyword_suggestions']);
        add_action('ruxoseo_meta_box_seo_tab_after_focus_keyword', [$this, 'render_meta_box_field']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Enqueue the secondary-keywords tag input script on post edit screens.
     *
     * @param string $hook Current admin page hook.
     * @return void
     */
    public function enqueue_assets($hook)
    {
        if ($hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }
        $js = RUXOSEO_DIR . 'assets/js/admin-multi-keyword.js';
        wp_enqueue_script(
            'ruxoseo-multi-keyword',
            RUXOSEO_URL . 'assets/js/admin-multi-keyword.js',
            ['jquery'],
            file_exists($js) ? filemtime($js) : RUXOSEO_VERSION,
            true
        );
        wp_localize_script('ruxoseo-multi-keyword', 'ruxoseoMultiKeyword', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('ruxoseo_get_keyword_suggestions'),
            'post_id' => get_the_ID() ?: 0,
            'i18n'    => [
                'max_reached'    => __('You can add a maximum of 5 secondary keywords.', 'ruxoseo'),
                'enter_focus'    => __('Please enter the focus keyword first.', 'ruxoseo'),
                'suggesting'     => __('⏳ Suggesting...', 'ruxoseo'),
                'suggest_btn'    => __('🔮 Suggest related keywords (AI)', 'ruxoseo'),
                'error'          => __('Error: ', 'ruxoseo'),
                'no_suggestions' => __('Could not generate suggestions.', 'ruxoseo'),
                'server_error'   => __('Server error while fetching suggestions.', 'ruxoseo'),
            ],
        ]);
    }

    /**
     * Save secondary keywords on post save
     *
     * @param int $post_id Post ID
     * @param \WP_Post $post Post object
     * @return void
     */
    public function save_secondary_keywords($post_id, $post)
    {
        // Autosave bypass
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Permission check
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $nonce_valid = false;
        if (
            isset($_POST['ruxoseo_verify_nonce']) &&
            wp_verify_nonce(sanitize_key(wp_unslash($_POST['ruxoseo_verify_nonce'])), 'ruxoseo_save_meta_box')
        ) {
            $nonce_valid = true;
        }
        if (
            isset($_POST['ruxoseo_verify_location_nonce']) &&
            wp_verify_nonce(sanitize_key(wp_unslash($_POST['ruxoseo_verify_location_nonce'])), 'ruxoseo_save_location_meta_box')
        ) {
            $nonce_valid = true;
        }

        if (!$nonce_valid) {
            return;
        }

        if (isset($_POST['ruxoseo_secondary_keywords'])) {
            // Nonce verified above ($nonce_valid) via ruxoseo_verify_nonce / ruxoseo_verify_location_nonce.
            $raw_keywords = sanitize_text_field(wp_unslash($_POST['ruxoseo_secondary_keywords'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via $nonce_valid.
            $keywords_array = array_filter(array_map('trim', explode(',', $raw_keywords)));
            
            // Limit to max 5 keywords
            $keywords_array = array_slice($keywords_array, 0, 5);
            
            update_post_meta(
                $post_id,
                '_ruxoseo_secondary_keywords',
                array_map('sanitize_text_field', $keywords_array)
            );
        }
    }

    /**
     * AJAX handler to get connected keyword suggestions from AI
     *
     * @return void
     */
    public function get_keyword_suggestions()
    {
        check_ajax_referer('ruxoseo_get_keyword_suggestions', 'nonce');

        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Insufficient permissions or invalid post ID.', 'ruxoseo'));
        }

        $focus_keyword = isset($_POST['focus_keyword']) ? sanitize_text_field(wp_unslash($_POST['focus_keyword'])) : '';
        if (empty($focus_keyword)) {
            wp_send_json_error(__('The primary keyword is required to generate suggestions.', 'ruxoseo'));
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('The post does not exist.', 'ruxoseo'));
        }

        $ai = \RuxoSEO\API\AI_Factory::get_provider();
        $prompt = sprintf(
            "Sugerează exact 5 cuvinte cheie secundare (keyword-uri conexe) pentru un produs sau articol cu titlul: '%s' și keyword-ul principal focus: '%s'. " .
            "Returnează exclusiv un array JSON valid de stringuri, fără formatare markdown de cod block sau alte cuvinte explicative. " .
            "Exemplu: [\"cuvant1\", \"cuvant2\", \"cuvant3\", \"cuvant4\", \"cuvant5\"]",
            $post->post_title,
            $focus_keyword
        );

        $res = $ai->call_with_retry($prompt);
        if (!$res['success']) {
            wp_send_json_error($res['error']);
        }

        $text = $res['content'];
        $json = $ai->extract_json($text);
        if (!is_array($json)) {
            wp_send_json_error(__('Error processing the AI suggestions.', 'ruxoseo'));
        }

        wp_send_json_success(array_slice($json, 0, 5));
    }

    /**
     * Render the multi-keyword UI fields in the meta box
     *
     * @param int $post_id Post ID
     */
    public function render_meta_box_field($post_id)
    {
        $secondary_keywords = get_post_meta($post_id, '_ruxoseo_secondary_keywords', true);
        if (!is_array($secondary_keywords)) {
            $secondary_keywords = [];
        }
        $secondary_str = implode(',', $secondary_keywords);
        $nonce = wp_create_nonce('ruxoseo_get_keyword_suggestions');
        ?>
        <div class="mx-field" style="margin-top: 15px;">
            <label style="font-weight:600;"><?php esc_html_e('Secondary Keywords (Max 5)', 'ruxoseo'); ?></label>
            
            <div class="ruxoseo-tags-input-wrapper" style="border:1px solid #8c8f94; border-radius:4px; padding:6px; background:#fff; display:flex; flex-wrap:wrap; gap:6px; min-height:30px; align-items:center; margin-top:5px;">
                <div id="ruxoseo-tags-container" style="display:flex; flex-wrap:wrap; gap:6px;">
                    <?php foreach ($secondary_keywords as $kw): ?>
                        <span class="ruxoseo-tag" style="background:#f0f0f1; border:1px solid #c3c4c7; border-radius:3px; padding:3px 8px; display:inline-flex; align-items:center; gap:5px; font-size:12px;" data-tag="<?php echo esc_attr($kw); ?>">
                           <?php echo esc_html($kw); ?>
                           <span class="ruxoseo-tag-remove" style="cursor:pointer; font-weight:bold; color:#646970;">×</span>
                        </span>
                    <?php endforeach; ?>
                </div>
                <input type="text" id="ruxoseo-new-tag-input" placeholder="<?php esc_attr_e('Add keyword...', 'ruxoseo'); ?>" style="border:none; padding:4px 0; outline:none; box-shadow:none; flex:1; min-width:100px; height:auto; margin:0; line-height:1;" />
            </div>
            
            <input type="hidden" name="ruxoseo_secondary_keywords" id="ruxoseo_secondary_keywords_hidden" value="<?php echo esc_attr($secondary_str); ?>" />
            
            <p class="description" style="margin:4px 0 10px 0;">
                <?php esc_html_e('Press Enter or comma after each keyword to add it.', 'ruxoseo'); ?>
            </p>

            <button type="button" id="ruxoseo-suggest-keywords-btn" class="button" style="display:inline-flex; align-items:center; gap:5px;">
                🔮 <?php esc_html_e('Suggest related keywords (AI)', 'ruxoseo'); ?>
            </button>
            
            <div id="ruxoseo-suggestions-container" style="margin-top:10px; display:none; background:#f0f6fc; border:1px solid #c3c4c7; padding:10px; border-radius:4px;">
                <strong style="display:block; font-size:12px; margin-bottom:5px;"><?php esc_html_e('AI Suggestions:', 'ruxoseo'); ?></strong>
                <div id="ruxoseo-suggestions-list" style="display:flex; flex-wrap:wrap; gap:6px;"></div>
            </div>
        </div>
       <?php
    }
}

// Instantiate to register hooks
new \RuxoSEO\Features\Multi_Keyword();

// require_once RUXOSEO_DIR . 'features/class-multi-keyword.php';
