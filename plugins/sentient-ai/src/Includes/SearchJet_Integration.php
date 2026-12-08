<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class SearchJet_Integration {

    const API_BASE = 'https://app.searchjetengine.com';

    public static function init() {
        add_action('save_post', [__CLASS__, 'on_save_post'], 100, 3);
        add_action('delete_post', [__CLASS__, 'on_delete_post'], 10, 1);
    }

    public static function is_configured() {
        return !empty(get_option('sentient_ai_searchjet_api_key')) && !empty(get_option('sentient_ai_searchjet_site_id'));
    }

    public static function get_api_key() {
        return get_option('sentient_ai_searchjet_api_key', '');
    }

    public static function get_site_id() {
        return get_option('sentient_ai_searchjet_site_id', '');
    }

    // ===========================================
    //  CONTENT INDEXING
    // ===========================================

    public static function on_save_post($post_id, $post, $update) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!self::is_configured()) return;
        if (!in_array($post->post_type, ['post', 'page', 'product', 'sentient_ai_faq'])) return;
        if ($post->post_status !== 'publish') return;

        $content = self::build_document($post);
        if (empty($content)) return;

        self::index_document($content);
    }

    public static function on_delete_post($post_id) {
        if (!self::is_configured()) return;
        self::delete_document($post_id);
    }

    private static function build_document($post) {
        $excerpt = !empty($post->post_excerpt)
            ? wp_strip_all_tags($post->post_excerpt)
            : wp_trim_words(wp_strip_all_tags($post->post_content), 40);

        return [
            'id'      => (string) $post->ID,
            'title'   => $post->post_title,
            'content' => wp_strip_all_tags($post->post_content),
            'url'     => get_permalink($post->ID),
            'excerpt' => $excerpt,
            'author'  => get_the_author_meta('display_name', $post->post_author),
            'date'    => get_the_date('Y-m-d', $post->ID),
            'type'    => $post->post_type,
        ];
    }

    public static function index_document($document) {
        $resp = wp_remote_post(self::API_BASE . '/api/v1/index/bulk', [
            'headers' => [
                'Authorization' => 'Bearer ' . self::get_api_key(),
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode([
                'site'      => intval(self::get_site_id()),
                'documents' => [$document],
            ]),
            'timeout' => 15,
        ]);

        if (is_wp_error($resp)) {
            Logger::debug_log('[searchjet] Index error: ' . $resp->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($resp), true);
        return !empty($body['success']);
    }

    public static function bulk_index($post_type = 'post', $limit = 100) {
        if (!self::is_configured()) return 0;

        $posts = get_posts([
            'post_type'      => $post_type,
            'posts_per_page' => $limit,
            'post_status'    => 'publish',
        ]);

        $documents = [];
        foreach ($posts as $post) {
            $doc = self::build_document($post);
            if ($doc) $documents[] = $doc;
        }

        if (empty($documents)) return 0;

        $resp = wp_remote_post(self::API_BASE . '/api/v1/index/bulk', [
            'headers' => [
                'Authorization' => 'Bearer ' . self::get_api_key(),
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode([
                'site'      => intval(self::get_site_id()),
                'documents' => $documents,
            ]),
            'timeout' => 30,
        ]);

        if (is_wp_error($resp)) return 0;

        $body = json_decode(wp_remote_retrieve_body($resp), true);
        return !empty($body['success']) ? count($documents) : 0;
    }

    public static function delete_document($post_id) {
        $resp = wp_remote_post(self::API_BASE . '/api/v1/index/destroy', [
            'headers' => [
                'Authorization' => 'Bearer ' . self::get_api_key(),
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode([
                'site' => intval(self::get_site_id()),
                'id'   => (string) $post_id,
            ]),
            'timeout' => 10,
        ]);

        if (is_wp_error($resp)) {
            Logger::debug_log('[searchjet] Delete error: ' . $resp->get_error_message());
            return false;
        }

        return true;
    }

    // ===========================================
    //  SEARCH
    // ===========================================

    public static function search($query, $limit = 5) {
        if (!self::is_configured()) return [];

        $resp = wp_remote_get(self::API_BASE . '/v1/search?' . http_build_query([
            'q'     => $query,
            'limit' => $limit,
        ]), [
            'headers' => [
                'Authorization' => 'Bearer ' . self::get_api_key(),
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($resp)) return [];

        $body = json_decode(wp_remote_retrieve_body($resp), true);
        $hits = $body['hits'] ?? [];

        $results = [];
        foreach ($hits as $hit) {
            $results[] = [
                'post_id' => intval($hit['id'] ?? 0),
                'title'   => $hit['title'] ?? '',
                'content' => $hit['content'] ?? '',
                'url'     => $hit['url'] ?? '',
                'score'   => round(($hit['_score'] ?? 0) * 100, 1),
            ];
        }

        return $results;
    }

    // ===========================================
    //  ANALYTICS
    // ===========================================

    public static function get_analytics() {
        if (!self::is_configured()) return [];

        $resp = wp_remote_get(self::API_BASE . '/api/analytics?' . http_build_query([
            'site' => intval(self::get_site_id()),
        ]), [
            'headers' => [
                'Authorization' => 'Bearer ' . self::get_api_key(),
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($resp)) return [];

        return json_decode(wp_remote_retrieve_body($resp), true) ?: [];
    }

    // ===========================================
    //  ADMIN SETTINGS RENDERING
    // ===========================================

    public static function render_admin_fields() {
        $api_key = self::get_api_key();
        $site_id = self::get_site_id();
        $configured = self::is_configured();
        ?>
        <div id="sai-searchjet-info" style="display:none;">
            <div style="padding:16px;background:linear-gradient(135deg,#f0fdf4,#ecfdf5);border:1px solid #bbf7d0;border-radius:10px;margin-bottom:16px;">
                <div style="display:flex;gap:14px;align-items:flex-start;">
                    <div style="width:48px;height:48px;background:#10b981;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:24px;">🔍</div>
                    <div>
                        <strong style="font-size:15px;color:#166534;">SearchJet Engine</strong>
                        <p style="margin:4px 0 8px;font-size:13px;color:#4b5563;line-height:1.5;">
                            Managed Meilisearch-powered search with a <strong>Free tier</strong> — 10,000 queries/month, 1,000 indexed pages.
                            No server resources required. Your content is automatically indexed when published.
                        </p>
                        <a href="https://searchjetengine.com" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:#10b981;color:#fff;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;">
                            Start Free →
                        </a>
                    </div>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:2fr 1fr;gap:16px;">
                <div class="sai-field">
                    <label class="sai-label"><?php esc_html_e('API Key', 'sentient-ai'); ?></label>
                    <input type="password" name="sentient_ai_searchjet_api_key" value="<?php echo esc_attr($api_key); ?>" class="sai-input" placeholder="Bearer token from SearchJet dashboard" />
                </div>
                <div class="sai-field">
                    <label class="sai-label"><?php esc_html_e('Site ID', 'sentient-ai'); ?></label>
                    <input type="number" name="sentient_ai_searchjet_site_id" value="<?php echo esc_attr($site_id); ?>" class="sai-input" placeholder="Your site ID" />
                </div>
            </div>
            <?php if ($configured) : ?>
                <div style="margin-top:12px;padding:12px 16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;display:flex;gap:10px;align-items:center;">
                    <span style="color:#22c55e;font-size:18px;">✓</span>
                    <span style="font-size:13px;color:#166534;">SearchJet is configured. Content will be auto-indexed on save.</span>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    // ===========================================
    //  SETTINGS REGISTRATION (called from Admin_UI)
    // ===========================================

    public static function get_settings() {
        return [
            'sentient_ai_searchjet_api_key' => [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            ],
            'sentient_ai_searchjet_site_id' => [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 0,
            ],
        ];
    }
}
