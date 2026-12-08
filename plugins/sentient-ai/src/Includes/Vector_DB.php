<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Vector_DB {

    const TABLE = 'sentient_ai_vectors';

    public static function init() {
        add_action('init', [__CLASS__, 'ensure_table']);
        add_action('admin_menu', [__CLASS__, 'add_settings_section'], 26);
        add_action('save_post', [__CLASS__, 'on_save_post'], 10, 3);
    }

    public static function ensure_table() {
        $cache_key = 'sentient_ai_vectors_table_exists';
        if (get_transient($cache_key)) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) === $table;
        if (!$table_exists) {
            $charset = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE $table (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                post_id BIGINT UNSIGNED NOT NULL,
                content_hash VARCHAR(64) NOT NULL,
                embedding LONGTEXT NOT NULL,
                content_preview TEXT,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY idx_post_hash (post_id, content_hash),
                KEY idx_post (post_id),
                KEY idx_updated (updated_at)
            ) $charset;";
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta($sql);
        }
        set_transient($cache_key, true, HOUR_IN_SECONDS);
    }

    public static function on_save_post($post_id, $post, $update) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if ($post->post_status !== 'publish') return;
        if (!in_array($post->post_type, ['post', 'page', 'sentient_ai_faq'])) return;
        if (!get_option('sentient_ai_vector_engine', 'disabled') || get_option('sentient_ai_vector_engine', 'disabled') === 'disabled') return;

        $content = wp_strip_all_tags($post->post_title . ' ' . $post->post_content);
        if (strlen($content) < 20) return;

        $hash = md5($content);
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $existing = $wpdb->get_var($wpdb->prepare("SELECT content_hash FROM {$table} WHERE post_id = %d", $post_id));
        if ($existing === $hash) return;

        self::store_embedding($post_id, $content, $hash);
    }

    public static function store_embedding($post_id, $content, $hash = '') {
        if (empty($hash)) $hash = md5($content);
        $preview = mb_substr($content, 0, 500);

        $engine = get_option('sentient_ai_vector_engine', 'disabled');
        if ($engine === 'local') {
            $embedding = self::generate_embedding($content);
            if (!empty($embedding)) {
                self::store_local($post_id, $hash, $embedding, $preview);
            }
        } elseif ($engine === 'pinecone' || $engine === 'supabase') {
            $embedding = self::generate_embedding($content);
            if (!empty($embedding)) {
                self::store_cloud($post_id, $content, $embedding, $engine);
                self::store_local($post_id, $hash, $embedding, $preview);
            }
        }
    }

    private static function store_local($post_id, $hash, $embedding, $preview) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $encoded = wp_json_encode($embedding);

        $existing_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE post_id = %d", $post_id));
        if ($existing_id) {
            $wpdb->update($table, ['embedding' => $encoded, 'content_hash' => $hash, 'content_preview' => $preview, 'updated_at' => current_time('mysql')], ['id' => $existing_id]);
        } else {
            $wpdb->insert($table, ['post_id' => $post_id, 'content_hash' => $hash, 'embedding' => $encoded, 'content_preview' => $preview]);
        }
    }

    private static function store_cloud($post_id, $content, $embedding, $engine) {
        if ($engine === 'pinecone') {
            $api_key = get_option('sentient_ai_pinecone_api_key', '');
            $index = get_option('sentient_ai_pinecone_index', '');
            $region = get_option('sentient_ai_pinecone_region', '');
            if (empty($api_key) || empty($index)) return;

            $namespace = 'sentient-ai';
            $vector = ['id' => "post_{$post_id}", 'values' => $embedding, 'metadata' => ['post_id' => $post_id, 'content' => mb_substr($content, 0, 1000)]];

            wp_remote_post("https://{$index}.svc.{$region}.pinecone.io/vectors/upsert", [
                'headers' => ['Api-Key' => $api_key, 'Content-Type' => 'application/json'],
                'body'    => wp_json_encode(['vectors' => [$vector], 'namespace' => $namespace]),
                'timeout' => 15,
            ]);
        } elseif ($engine === 'supabase') {
            $url = get_option('sentient_ai_supabase_url', '');
            $key = get_option('sentient_ai_supabase_key', '');
            if (empty($url) || empty($key)) return;

            wp_remote_post(rtrim($url, '/') . '/rest/v1/sentient_vectors', [
                'headers' => ['apikey' => $key, 'Authorization' => "Bearer {$key}", 'Content-Type' => 'application/json', 'Prefer' => 'resolution=merge-duplicates'],
                'body'    => wp_json_encode(['post_id' => $post_id, 'embedding' => $embedding, 'content' => mb_substr($content, 0, 1000)]),
                'timeout' => 15,
            ]);
        }
    }

    public static function search($query_embedding, $limit = 10) {
        $engine = get_option('sentient_ai_vector_engine', 'disabled');
        if ($engine === 'disabled' || !$engine) return [];

        if ($engine === 'local') return self::search_local($query_embedding, $limit);
        return self::search_cloud($query_embedding, $limit);
    }

    private static function search_local($query_embedding, $limit) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $rows = $wpdb->get_results("SELECT post_id, embedding, content_preview FROM {$table} ORDER BY updated_at DESC LIMIT 200");
        if (empty($rows)) return [];

        $results = [];
        foreach ($rows as $row) {
            $stored = json_decode($row->embedding, true);
            if (!is_array($stored)) continue;
            $similarity = self::cosine_similarity($query_embedding, $stored);
            if ($similarity > 0.5) {
                $results[] = ['post_id' => $row->post_id, 'score' => round($similarity * 100, 1), 'preview' => $row->content_preview];
            }
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($results, 0, $limit);
    }

    private static function search_cloud($query_embedding, $limit) {
        $engine = get_option('sentient_ai_vector_engine', 'disabled');
        $results = [];

        if ($engine === 'pinecone') {
            $api_key = get_option('sentient_ai_pinecone_api_key', '');
            $index = get_option('sentient_ai_pinecone_index', '');
            $region = get_option('sentient_ai_pinecone_region', '');
            if (empty($api_key) || empty($index)) return [];

            $resp = wp_remote_post("https://{$index}.svc.{$region}.pinecone.io/query", [
                'headers' => ['Api-Key' => $api_key, 'Content-Type' => 'application/json'],
                'body'    => wp_json_encode(['vector' => $query_embedding, 'topK' => $limit, 'includeMetadata' => true, 'namespace' => 'sentient-ai']),
                'timeout' => 10,
            ]);
            if (is_wp_error($resp)) return [];
            $body = json_decode(wp_remote_retrieve_body($resp), true);
            foreach ($body['matches'] ?? [] as $m) {
                $results[] = ['post_id' => intval(str_replace('post_', '', $m['id'])), 'score' => round($m['score'] * 100, 1), 'preview' => $m['metadata']['content'] ?? ''];
            }
        } elseif ($engine === 'supabase') {
            $url = get_option('sentient_ai_supabase_url', '');
            $key = get_option('sentient_ai_supabase_key', '');
            if (empty($url) || empty($key)) return [];

            $resp = wp_remote_post(rtrim($url, '/') . '/rest/v1/rpc/match_vectors', [
                'headers' => ['apikey' => $key, 'Authorization' => "Bearer {$key}", 'Content-Type' => 'application/json'],
                'body'    => wp_json_encode(['query_embedding' => $query_embedding, 'match_threshold' => 0.5, 'match_count' => $limit]),
                'timeout' => 10,
            ]);
            if (is_wp_error($resp)) return [];
            $body = json_decode(wp_remote_retrieve_body($resp), true);
            foreach ($body ?? [] as $m) {
                $results[] = ['post_id' => intval($m['post_id']), 'score' => round($m['similarity'] * 100, 1), 'preview' => $m['content'] ?? ''];
            }
        }

        return $results;
    }

    public static function cosine_similarity($a, $b) {
        // Vectors from different embedding providers/models have incompatible
        // dimensions. Comparing them produces garbage, so return 0 (no match)
        // instead of silently truncating to the shorter vector.
        if (count($a) !== count($b)) {
            return 0;
        }
        $dot = 0; $norm_a = 0; $norm_b = 0;
        $len = count($a);
        for ($i = 0; $i < $len; $i++) {
            $dot += $a[$i] * $b[$i];
            $norm_a += $a[$i] * $a[$i];
            $norm_b += $b[$i] * $b[$i];
        }
        $denom = sqrt($norm_a) * sqrt($norm_b);
        return $denom < 0.0001 ? 0 : $dot / $denom;
    }

    public static function generate_embedding($text) {
        $text = trim(mb_substr($text, 0, 8000));
        if (empty($text)) return [];

        $provider = get_option('sentient_ai_embedding_provider', 'auto');
        $resolved = self::resolve_embedding_provider($provider);

        switch ($resolved) {
            case 'openai':
                $embedding = self::embed_openai($text);
                break;
            case 'openrouter':
                $embedding = self::embed_openrouter($text);
                break;
            case 'gemini':
                $embedding = self::embed_gemini($text);
                break;
            case 'huggingface':
                $embedding = self::embed_huggingface($text);
                break;
            default:
                $embedding = [];
        }

        // Fallback: generate a simple hash-based embedding for demo / local use
        // This is not semantically meaningful but allows the system to work
        if (empty($embedding)) {
            return self::simple_embedding($text);
        }

        return $embedding;
    }

    /**
     * Resolve which embedding provider should be used.
     *
     * @param string $provider Configured provider ('auto', 'openai', 'openrouter', 'gemini', 'huggingface', 'local').
     * @return string Resolved provider name.
     */
    private static function resolve_embedding_provider($provider) {
        if ($provider !== 'auto') {
            return $provider;
        }

        // Auto: use the first provider that has an API key configured.
        if (get_option('sentient_ai_assistant_api_key', '')) {
            return 'openai';
        }
        if (get_option('sentient_ai_openrouter_api_key', '')) {
            return 'openrouter';
        }
        if (get_option('sentient_ai_gemini_api_key', '')) {
            return 'gemini';
        }
        if (get_option('sentient_ai_huggingface_api_key', '')) {
            return 'huggingface';
        }

        return 'local';
    }

    /**
     * Generate an embedding via the OpenAI embeddings API.
     *
     * @param string $text Text to embed.
     * @return array Embedding vector, empty on failure.
     */
    private static function embed_openai($text) {
        $api_key = get_option('sentient_ai_assistant_api_key', '');
        $model   = get_option('sentient_ai_embedding_model', 'text-embedding-3-small');
        if (!$api_key) return [];

        $resp = wp_remote_post('https://api.openai.com/v1/embeddings', [
            'headers' => ['Authorization' => "Bearer {$api_key}", 'Content-Type' => 'application/json'],
            'body'    => wp_json_encode(['input' => $text, 'model' => $model]),
            'timeout' => 15,
        ]);
        if (is_wp_error($resp)) return [];
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        return $body['data'][0]['embedding'] ?? [];
    }

    /**
     * Generate an embedding via the OpenRouter embeddings API (proxies embedding models).
     *
     * @param string $text Text to embed.
     * @return array Embedding vector, empty on failure.
     */
    private static function embed_openrouter($text) {
        $api_key = get_option('sentient_ai_openrouter_api_key', '');
        $model   = get_option('sentient_ai_openrouter_embedding_model', 'openai/text-embedding-3-small');
        if (!$api_key) return [];

        $resp = wp_remote_post('https://openrouter.ai/api/v1/embeddings', [
            'headers' => ['Authorization' => "Bearer {$api_key}", 'Content-Type' => 'application/json'],
            'body'    => wp_json_encode(['input' => $text, 'model' => $model]),
            'timeout' => 15,
        ]);
        if (is_wp_error($resp)) return [];
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        return $body['data'][0]['embedding'] ?? [];
    }

    /**
     * Generate an embedding via the Google Gemini embeddings API.
     *
     * @param string $text Text to embed.
     * @return array Embedding vector, empty on failure.
     */
    private static function embed_gemini($text) {
        $api_key = get_option('sentient_ai_gemini_api_key', '');
        $model   = get_option('sentient_ai_gemini_embedding_model', 'text-embedding-004');
        if (!$api_key) return [];

        $resp = wp_remote_post(
            'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':embedContent?key=' . $api_key,
            [
                'headers' => ['Content-Type' => 'application/json'],
                'body'    => wp_json_encode([
                    'model'   => 'models/' . $model,
                    'content' => ['parts' => [['text' => $text]]],
                ]),
                'timeout' => 15,
            ]
        );
        if (is_wp_error($resp)) return [];
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        return $body['embedding']['values'] ?? [];
    }

    /**
     * Generate an embedding via the Hugging Face Inference API.
     *
     * @param string $text Text to embed.
     * @return array Embedding vector, empty on failure.
     */
    private static function embed_huggingface($text) {
        $api_key = get_option('sentient_ai_huggingface_api_key', '');
        $model   = get_option('sentient_ai_huggingface_embedding_model', 'BAAI/bge-base-en-v1.5');
        if (!$api_key) return [];

        $resp = wp_remote_post('https://router.huggingface.co/pipeline/feature-extraction/' . $model, [
            'headers' => ['Authorization' => "Bearer {$api_key}", 'Content-Type' => 'application/json'],
            'body'    => wp_json_encode(['inputs' => $text]),
            'timeout' => 15,
        ]);
        if (is_wp_error($resp)) return [];
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        if (!is_array($body) || empty($body)) return [];
        // Some models return [ [values] ]; unwrap if needed.
        if (isset($body[0]) && is_array($body[0]) && is_array($body[0][0])) {
            return $body[0];
        }
        return $body;
    }

    private static function simple_embedding($text) {
        $dim = 128;
        $embedding = array_fill(0, $dim, 0.0);
        $words = preg_split('/\s+/', mb_strtolower(trim($text)));
        $total = count($words);
        if ($total === 0) return $embedding;

        foreach ($words as $i => $word) {
            $hash = crc32($word);
            $idx = abs($hash) % $dim;
            $embedding[$idx] += 1.0;
        }

        $norm = sqrt(array_sum(array_map(fn($v) => $v * $v, $embedding)));
        if ($norm > 0) {
            foreach ($embedding as $i => $v) $embedding[$i] = $v / $norm;
        }
        return $embedding;
    }

    public static function add_settings_section() {
        // Menu registration now handled by Admin_UI grouped pages
    }

    public static function render_settings_page() {
        if (isset($_POST['save_vector_settings']) && check_admin_referer('sentientai_vector_db')) {
            update_option('sentient_ai_vector_engine', sanitize_text_field($_POST['sentient_ai_vector_engine'] ?? 'disabled'));
            update_option('sentient_ai_pinecone_api_key', sanitize_text_field($_POST['sentient_ai_pinecone_api_key'] ?? ''));
            update_option('sentient_ai_pinecone_index', sanitize_text_field($_POST['sentient_ai_pinecone_index'] ?? ''));
            update_option('sentient_ai_pinecone_region', sanitize_text_field($_POST['sentient_ai_pinecone_region'] ?? ''));
            update_option('sentient_ai_supabase_url', sanitize_text_field($_POST['sentient_ai_supabase_url'] ?? ''));
            update_option('sentient_ai_supabase_key', sanitize_text_field($_POST['sentient_ai_supabase_key'] ?? ''));
            update_option('sentient_ai_embedding_provider', sanitize_text_field($_POST['sentient_ai_embedding_provider'] ?? 'auto'));
            update_option('sentient_ai_openrouter_embedding_model', sanitize_text_field($_POST['sentient_ai_openrouter_embedding_model'] ?? 'openai/text-embedding-3-small'));
            update_option('sentient_ai_gemini_embedding_model', sanitize_text_field($_POST['sentient_ai_gemini_embedding_model'] ?? 'text-embedding-004'));
            update_option('sentient_ai_huggingface_embedding_model', sanitize_text_field($_POST['sentient_ai_huggingface_embedding_model'] ?? 'BAAI/bge-base-en-v1.5'));
            echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved.', 'sentient-ai') . '</p></div>';
        }

        $engine = get_option('sentient_ai_vector_engine', 'disabled');
        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header" style="background:linear-gradient(135deg,#7c3aed,#6366f1);">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
                        <?php esc_html_e('Vector Database', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Semantic AI search with two-tier architecture — works on any hosting', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:24px;">
                <div class="sai-card" style="text-align:center;padding:20px;border-left:4px solid <?php echo $engine === 'local' ? '#10b981' : '#e2e8f0'; ?>;">
                    <div style="font-size:13px;font-weight:600;color:#1e293b;margin-bottom:8px;">🔒</div>
                    <div style="font-size:14px;font-weight:600;color:#1e293b;"><?php esc_html_e('Local MySQL Engine', 'sentient-ai'); ?></div>
                    <div style="font-size:12px;color:#6b7280;margin-top:4px;"><?php esc_html_e('No external APIs, works on shared hosting. Best for up to 10K posts.', 'sentient-ai'); ?></div>
                </div>
                <div class="sai-card" style="text-align:center;padding:20px;border-left:4px solid <?php echo $engine === 'pinecone' ? '#6366f1' : '#e2e8f0'; ?>;">
                    <div style="font-size:13px;font-weight:600;color:#1e293b;margin-bottom:8px;">🌲</div>
                    <div style="font-size:14px;font-weight:600;color:#1e293b;">Pinecone</div>
                    <div style="font-size:12px;color:#6b7280;margin-top:4px;"><?php esc_html_e('SOC 2, GDPR compliant. Handles millions of vectors. Free tier available.', 'sentient-ai'); ?></div>
                </div>
                <div class="sai-card" style="text-align:center;padding:20px;border-left:4px solid <?php echo $engine === 'supabase' ? '#10b981' : '#e2e8f0'; ?>;">
                    <div style="font-size:13px;font-weight:600;color:#1e293b;margin-bottom:8px;">⚡</div>
                    <div style="font-size:14px;font-weight:600;color:#1e293b;">Supabase</div>
                    <div style="font-size:12px;color:#6b7280;margin-top:4px;"><?php esc_html_e('SOC 2 compliant. pgvector extension. Free tier available.', 'sentient-ai'); ?></div>
                </div>
            </div>

            <form method="post">
                <?php wp_nonce_field('sentientai_vector_db'); ?>
                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2><?php esc_html_e('Engine Selection', 'sentient-ai'); ?></h2>
                            <p><?php esc_html_e('Choose based on your hosting environment and scale needs', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:20px;">
                            <label style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:16px;background:<?php echo $engine === 'disabled' ? '#f0f0ff' : '#f8fafc'; ?>;border:2px solid <?php echo $engine === 'disabled' ? '#6366f1' : '#e2e8f0'; ?>;border-radius:10px;cursor:pointer;text-align:center;">
                                <input type="radio" name="sentient_ai_vector_engine" value="disabled" <?php checked($engine, 'disabled'); ?> style="display:none;" />
                                <div style="font-size:24px;">🚫</div>
                                <strong style="font-size:13px;"><?php esc_html_e('Disabled', 'sentient-ai'); ?></strong>
                                <span style="font-size:11px;color:#94a3b8;"><?php esc_html_e('Use keyword FAQ matching only', 'sentient-ai'); ?></span>
                            </label>
                            <label style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:16px;background:<?php echo $engine === 'local' ? '#f0fdf4' : '#f8fafc'; ?>;border:2px solid <?php echo $engine === 'local' ? '#10b981' : '#e2e8f0'; ?>;border-radius:10px;cursor:pointer;text-align:center;">
                                <input type="radio" name="sentient_ai_vector_engine" value="local" <?php checked($engine, 'local'); ?> style="display:none;" />
                                <div style="font-size:24px;">🔒</div>
                                <strong style="font-size:13px;"><?php esc_html_e('Local (MySQL)', 'sentient-ai'); ?></strong>
                                <span style="font-size:11px;color:#94a3b8;"><?php esc_html_e('No API key needed', 'sentient-ai'); ?></span>
                            </label>
                            <label style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:16px;background:<?php echo $engine === 'pinecone' ? '#eef2ff' : '#f8fafc'; ?>;border:2px solid <?php echo $engine === 'pinecone' ? '#6366f1' : '#e2e8f0'; ?>;border-radius:10px;cursor:pointer;text-align:center;">
                                <input type="radio" name="sentient_ai_vector_engine" value="pinecone" <?php checked($engine, 'pinecone'); ?> style="display:none;" />
                                <div style="font-size:24px;">🌲</div>
                                <strong style="font-size:13px;">Pinecone</strong>
                                <span style="font-size:11px;color:#94a3b8;"><?php esc_html_e('API key required', 'sentient-ai'); ?></span>
                            </label>
                            <label style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:16px;background:<?php echo $engine === 'supabase' ? '#f0fdf4' : '#f8fafc'; ?>;border:2px solid <?php echo $engine === 'supabase' ? '#10b981' : '#e2e8f0'; ?>;border-radius:10px;cursor:pointer;text-align:center;">
                                <input type="radio" name="sentient_ai_vector_engine" value="supabase" <?php checked($engine, 'supabase'); ?> style="display:none;" />
                                <div style="font-size:24px;">⚡</div>
                                <strong style="font-size:13px;">Supabase</strong>
                                <span style="font-size:11px;color:#94a3b8;"><?php esc_html_e('API key required', 'sentient-ai'); ?></span>
                            </label>
                        </div>

                        <div id="sai-local-info" style="display:<?php echo $engine === 'local' ? 'block' : 'none'; ?>;">
                            <div style="padding:16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;">
                                <strong style="color:#166534;font-size:14px;">🔒 <?php esc_html_e('Local MySQL Engine', 'sentient-ai'); ?></strong>
                                <p style="margin:8px 0 0;font-size:13px;color:#4b5563;line-height:1.6;">
                                    <?php esc_html_e('Stores embeddings in your WordPress MySQL database. Uses PHP cosine similarity for search. No external API calls. Best for sites with up to 10,000 posts. Requires an OpenAI API key for generating embeddings (text-embedding-ada-002).', 'sentient-ai'); ?>
                                </p>
                            </div>
                        </div>

                        <div id="sai-pinecone-info" style="display:<?php echo $engine === 'pinecone' ? 'block' : 'none'; ?>;">
                            <div style="padding:16px;background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;margin-bottom:16px;">
                                <strong style="color:#4338ca;font-size:14px;">🌲 <?php esc_html_e('Pinecone Configuration', 'sentient-ai'); ?></strong>
                                <p style="margin:8px 0 0;font-size:13px;color:#4b5563;line-height:1.6;"><?php esc_html_e('Sign up at pinecone.io, create an index with dimension matching your embedding model (1536 for OpenAI text-embedding-ada-002). Free tier supports up to 100K vectors.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('API Key', 'sentient-ai'); ?></label>
                                <input type="password" name="sentient_ai_pinecone_api_key" value="<?php echo esc_attr(get_option('sentient_ai_pinecone_api_key', '')); ?>" class="sai-input" placeholder="pcsk_..." />
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                                <div class="sai-field">
                                    <label class="sai-label"><?php esc_html_e('Index Name', 'sentient-ai'); ?></label>
                                    <input type="text" name="sentient_ai_pinecone_index" value="<?php echo esc_attr(get_option('sentient_ai_pinecone_index', '')); ?>" class="sai-input" placeholder="sentient-ai" />
                                </div>
                                <div class="sai-field">
                                    <label class="sai-label"><?php esc_html_e('Region', 'sentient-ai'); ?></label>
                                    <input type="text" name="sentient_ai_pinecone_region" value="<?php echo esc_attr(get_option('sentient_ai_pinecone_region', '')); ?>" class="sai-input" placeholder="us-east-1-aws" />
                                </div>
                            </div>
                        </div>

                        <div id="sai-supabase-info" style="display:<?php echo $engine === 'supabase' ? 'block' : 'none'; ?>;">
                            <div style="padding:16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;margin-bottom:16px;">
                                <strong style="color:#166534;font-size:14px;">⚡ <?php esc_html_e('Supabase Configuration', 'sentient-ai'); ?></strong>
                                <p style="margin:8px 0 0;font-size:13px;color:#4b5563;line-height:1.6;"><?php esc_html_e('Sign up at supabase.com, enable the pgvector extension in your project, and create a match_vectors function. Free tier supports up to 500MB database size.', 'sentient-ai'); ?></p>
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                                <div class="sai-field">
                                    <label class="sai-label"><?php esc_html_e('Project URL', 'sentient-ai'); ?></label>
                                    <input type="url" name="sentient_ai_supabase_url" value="<?php echo esc_attr(get_option('sentient_ai_supabase_url', '')); ?>" class="sai-input" placeholder="https://xxxxx.supabase.co" />
                                </div>
                                <div class="sai-field">
                                    <label class="sai-label"><?php esc_html_e('Service Role Key', 'sentient-ai'); ?></label>
                                    <input type="password" name="sentient_ai_supabase_key" value="<?php echo esc_attr(get_option('sentient_ai_supabase_key', '')); ?>" class="sai-input" placeholder="eyJhbGciOiJIUzI1NiIs..." />
                                </div>
                            </div>
                        </div>

                        <div style="padding:16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;margin-top:20px;">
                            <strong style="color:#1e293b;font-size:14px;">🔎 <?php esc_html_e('Embedding Provider', 'sentient-ai'); ?></strong>
                            <p style="margin:8px 0 0;font-size:13px;color:#4b5563;line-height:1.6;">
                                <?php esc_html_e('Provider used to generate embeddings for posts and knowledge base chunks. Must remain consistent — switching providers requires re-indexing.', 'sentient-ai'); ?>
                            </p>
                            <div class="sai-field" style="margin-top:12px;">
                                <label class="sai-label"><?php esc_html_e('Provider', 'sentient-ai'); ?></label>
                                <select name="sentient_ai_embedding_provider" id="sai-embedding-provider" class="sai-select">
                                    <option value="auto" <?php selected(get_option('sentient_ai_embedding_provider', 'auto'), 'auto'); ?>><?php esc_html_e('Auto (first available API key)', 'sentient-ai'); ?></option>
                                    <option value="openai" <?php selected(get_option('sentient_ai_embedding_provider', 'auto'), 'openai'); ?>>OpenAI</option>
                                    <option value="openrouter" <?php selected(get_option('sentient_ai_embedding_provider', 'auto'), 'openrouter'); ?>>OpenRouter</option>
                                    <option value="gemini" <?php selected(get_option('sentient_ai_embedding_provider', 'auto'), 'gemini'); ?>>Google Gemini</option>
                                    <option value="huggingface" <?php selected(get_option('sentient_ai_embedding_provider', 'auto'), 'huggingface'); ?>>Hugging Face</option>
                                    <option value="local" <?php selected(get_option('sentient_ai_embedding_provider', 'auto'), 'local'); ?>>Local (no API)</option>
                                </select>
                            </div>
                            <div id="sai-embedding-openrouter" style="display:<?php echo get_option('sentient_ai_embedding_provider', 'auto') === 'openrouter' ? 'block' : 'none'; ?>;">
                                <div class="sai-field" style="margin-top:10px;">
                                    <label class="sai-label"><?php esc_html_e('OpenRouter Model', 'sentient-ai'); ?></label>
                                    <input type="text" name="sentient_ai_openrouter_embedding_model" value="<?php echo esc_attr(get_option('sentient_ai_openrouter_embedding_model', 'openai/text-embedding-3-small')); ?>" class="sai-input" />
                                </div>
                            </div>
                            <div id="sai-embedding-gemini" style="display:<?php echo get_option('sentient_ai_embedding_provider', 'auto') === 'gemini' ? 'block' : 'none'; ?>;">
                                <div class="sai-field" style="margin-top:10px;">
                                    <label class="sai-label"><?php esc_html_e('Gemini Model', 'sentient-ai'); ?></label>
                                    <input type="text" name="sentient_ai_gemini_embedding_model" value="<?php echo esc_attr(get_option('sentient_ai_gemini_embedding_model', 'text-embedding-004')); ?>" class="sai-input" />
                                </div>
                            </div>
                            <div id="sai-embedding-huggingface" style="display:<?php echo get_option('sentient_ai_embedding_provider', 'auto') === 'huggingface' ? 'block' : 'none'; ?>;">
                                <div class="sai-field" style="margin-top:10px;">
                                    <label class="sai-label"><?php esc_html_e('Hugging Face Model', 'sentient-ai'); ?></label>
                                    <input type="text" name="sentient_ai_huggingface_embedding_model" value="<?php echo esc_attr(get_option('sentient_ai_huggingface_embedding_model', 'BAAI/bge-base-en-v1.5')); ?>" class="sai-input" />
                                </div>
                            </div>
                        </div>

                        <button type="submit" name="save_vector_settings" value="1" class="sai-submit-btn" style="margin-top:20px;">
                            <?php esc_html_e('Save Settings', 'sentient-ai'); ?>
                        </button>
                    </div>
                </div>
            </form>

            <div class="sai-card" style="margin-top:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Vector Index Status', 'sentient-ai'); ?></h2>
                        <p><?php esc_html_e('Current vectors stored in the database', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <?php
                    global $wpdb;
                    $table = $wpdb->prefix . self::TABLE;
                    $escaped_table = esc_sql($table);
                    $count = $wpdb->get_var("SELECT COUNT(*) FROM `{$escaped_table}`");
                    $last = $wpdb->get_var("SELECT MAX(updated_at) FROM `{$escaped_table}`");
                    ?>
                    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;">
                        <div style="text-align:center;padding:16px;background:#f8fafc;border-radius:8px;">
                            <div style="font-size:28px;font-weight:700;color:#6366f1;"><?php echo intval($count); ?></div>
                            <div style="font-size:13px;color:#6b7280;margin-top:4px;"><?php esc_html_e('Vectors Indexed', 'sentient-ai'); ?></div>
                        </div>
                        <div style="text-align:center;padding:16px;background:#f8fafc;border-radius:8px;">
                            <div style="font-size:28px;font-weight:700;color:#6366f1;"><?php echo !empty($engine) && $engine !== 'disabled' ? '✓ Active' : '—'; ?></div>
                            <div style="font-size:13px;color:#6b7280;margin-top:4px;"><?php esc_html_e('Engine Status', 'sentient-ai'); ?></div>
                        </div>
                        <div style="text-align:center;padding:16px;background:#f8fafc;border-radius:8px;">
                            <div style="font-size:28px;font-weight:700;color:#6366f1;"><?php echo $last ? esc_html(date_i18n('M j, Y', strtotime($last))) : '—'; ?></div>
                            <div style="font-size:13px;color:#6b7280;margin-top:4px;"><?php esc_html_e('Last Indexed', 'sentient-ai'); ?></div>
                        </div>
                    </div>
                    <p class="sai-desc" style="margin-top:16px;text-align:center;">
                        <?php esc_html_e('Vectors are automatically generated when posts/pages/FAQs are saved. To re-index all content, use the button below.', 'sentient-ai'); ?>
                    </p>
                </div>
            </div>

            <script>
            jQuery(document).ready(function($) {
                $('input[name="sentient_ai_vector_engine"]').on('change', function() {
                    var val = $(this).val();
                    $('#sai-local-info, #sai-pinecone-info, #sai-supabase-info').hide();
                    if (val === 'local') $('#sai-local-info').show();
                    else if (val === 'pinecone') $('#sai-pinecone-info').show();
                    else if (val === 'supabase') $('#sai-supabase-info').show();
                });

                var ep = $('#sai-embedding-provider');
                if (ep.length) {
                    var showEmbeddingFields = function() {
                        var val = ep.val();
                        $('#sai-embedding-openrouter, #sai-embedding-gemini, #sai-embedding-huggingface').hide();
                        if (val === 'openrouter') $('#sai-embedding-openrouter').show();
                        else if (val === 'gemini') $('#sai-embedding-gemini').show();
                        else if (val === 'huggingface') $('#sai-embedding-huggingface').show();
                    };
                    showEmbeddingFields();
                    ep.on('change', showEmbeddingFields);
                }
            });
            </script>
        </div>
        <?php
    }

    public static function query($text) {
        $engine = get_option('sentient_ai_vector_engine', 'disabled');
        if ($engine === 'disabled') return [];

        $embedding = self::generate_embedding($text);
        if (empty($embedding)) return [];

        return self::search($embedding);
    }
}
