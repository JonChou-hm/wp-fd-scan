<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Commerce_Engine {

    public static function init() {
        add_action('wp_ajax_sentient_ai_vibe_search', [__CLASS__, 'ajax_vibe_search']);
        add_action('wp_ajax_nopriv_sentient_ai_vibe_search', [__CLASS__, 'ajax_vibe_search']);
        add_action('wp_ajax_sentient_ai_visual_shop', [__CLASS__, 'ajax_visual_shop']);
        add_action('wp_ajax_nopriv_sentient_ai_visual_shop', [__CLASS__, 'ajax_visual_shop']);
        add_action('wp_ajax_sentient_ai_gift_concierge', [__CLASS__, 'ajax_gift_concierge']);
        add_action('wp_ajax_nopriv_sentient_ai_gift_concierge', [__CLASS__, 'ajax_gift_concierge']);
    }

    /**
     * Per-minute limit for the anonymous commerce actions, because each call can spend the owner's
     * embedding or vision credit. Visitors 10 a minute, logged-in users 30. Uses read, add, save on a
     * transient, so it also counts with a persistent object cache.
     */
    private static function enforce_rate_limit($action) {
        $who   = is_user_logged_in() ? 'u' . get_current_user_id() : 'ip' . md5(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '')));
        $limit = is_user_logged_in() ? 30 : 10;
        $key   = 'sentient_ai_commerce_rl_' . md5($action . $who);
        $count = (int) get_transient($key);
        if ($count >= $limit) {
            wp_send_json_error(['message' => __('Too many requests. Please try again in a minute.', 'sentient-ai')], 429);
        }
        set_transient($key, $count + 1, MINUTE_IN_SECONDS);
    }

    // ===========================================
    //  1. SEMANTIC VIBE SEARCH
    // ===========================================

    public static function vibe_search($query, $limit = 5) {
        if (!WooCommerce_Integration::is_active() || !get_option('sentient_ai_vibe_search_enabled', false)) {
            return ['success' => false, 'message' => 'Vibe search is not enabled.'];
        }

        $embedding = Vector_DB::generate_embedding($query);
        if (empty($embedding)) {
            return self::keyword_search($query, $limit);
        }

        $vector_results = Vector_DB::search($embedding, $limit * 3);
        $product_ids = [];

        foreach ($vector_results as $vr) {
            $product = wc_get_product($vr['post_id']);
            if ($product) {
                $product_ids[$vr['post_id']] = $vr['score'];
            }
        }

        // Search by title/description as well
        $products = wc_get_products([
            'limit'  => $limit,
            'status' => 'publish',
            's'      => $query,
        ]);
        foreach ($products as $p) {
            $pid = $p->get_id();
            if (!isset($product_ids[$pid])) {
                $product_ids[$pid] = 60; // base score for keyword match
            }
        }

        arsort($product_ids);
        $product_ids = array_slice($product_ids, 0, $limit, true);

        $results = [];
        foreach ($product_ids as $pid => $score) {
            $product = wc_get_product($pid);
            if ($product) {
                $results[] = self::format_product_result($product, $query, round($score));
            }
        }

        return [
            'success'  => true,
            'query'    => $query,
            'matches'  => $results,
            'count'    => count($results),
            'mode'     => 'vibe',
        ];
    }

    private static function keyword_search($query, $limit) {
        $products = wc_get_products([
            'limit'  => $limit * 2,
            'status' => 'publish',
            's'      => $query,
        ]);

        $results = [];
        foreach ($products as $product) {
            $results[] = self::format_product_result($product, $query, 70);
        }
        return [
            'success' => true,
            'query'   => $query,
            'matches' => array_slice($results, 0, $limit),
            'count'   => min($limit, count($results)),
            'mode'    => 'keyword',
        ];
    }

    private static function format_product_result($product, $query, $score) {
        $attrs = [];
        foreach ($product->get_attributes() as $key => $attr) {
            if (is_object($attr) && $attr->is_taxonomy()) {
                $terms = wc_get_product_terms($product->get_id(), $key, ['fields' => 'names']);
                if (!empty($terms)) $attrs[str_replace('pa_', '', $key)] = implode(', ', $terms);
            }
        }

        $reasons = self::generate_match_reasons($product, $query);

        return [
            'id'          => $product->get_id(),
            'name'        => $product->get_name(),
            'price'       => wp_strip_all_tags($product->get_price_html()),
            'url'         => $product->get_permalink(),
            'image'       => wp_get_attachment_url($product->get_image_id()),
            'sku'         => $product->get_sku(),
            'stock'       => $product->get_stock_status(),
            'rating'      => $product->get_average_rating(),
            'review_count' => $product->get_rating_count(),
            'attributes'  => $attrs,
            'score'       => $score,
            'reasons'     => $reasons,
        ];
    }

    private static function generate_match_reasons($product, $query) {
        $reasons = [];
        $q = mb_strtolower($query);
        $name = mb_strtolower($product->get_name());
        $desc = mb_strtolower(wp_strip_all_tags($product->get_short_description()));
        $full = $name . ' ' . $desc;

        // Check individual query tokens against product name/desc
        $tokens = array_filter(explode(' ', $q), fn($t) => mb_strlen($t) > 2);
        foreach ($tokens as $token) {
            if (strpos($full, $token) !== false) {
                $reasons[] = 'Matches your search: "' . trim($token) . '"';
                break;
            }
        }

        // Check for price-related keywords
        if (preg_match('/(?:under|budget|less than|max|affordable)\s*\$?(\d+)/i', $query, $m)) {
            $max = floatval($m[1]);
            $price = floatval($product->get_price());
            if ($price <= $max) {
                $reasons[] = sprintf('Within your $%s budget', number_format($max));
            }
        }

        // Check for material/feature matches
        $feature_keywords = [
            'waterproof' => ['waterproof', 'water resistant', 'rain'],
            'organic' => ['organic', 'natural', 'eco-friendly'],
            'vegan' => ['vegan', 'plant-based', 'cruelty-free'],
            'wireless' => ['wireless', 'bluetooth', 'cordless'],
            'premium' => ['premium', 'luxury', 'high-end'],
        ];
        foreach ($feature_keywords as $feat => $keywords) {
            foreach ($keywords as $kw) {
                if (stripos($q, $kw) !== false && (stripos($name, $kw) !== false || stripos($desc, $kw) !== false)) {
                    $reasons[] = ucfirst($feat) . ' feature matches your needs';
                    break;
                }
            }
        }

        // Check attribute matches
        foreach ($product->get_attributes() as $key => $attr) {
            $label = str_replace('pa_', '', $key);
            if (stripos($q, $label) !== false) {
                $reasons[] = 'Has ' . str_replace('_', ' ', $label) . ' you\'re looking for';
            }
        }

        if (empty($reasons)) {
            $reasons[] = 'Popular product with great reviews';
        }

        return array_slice($reasons, 0, 3);
    }

    public static function ajax_vibe_search() {
        check_ajax_referer('sentient_ai_query_nonce', 'nonce');
        if (!get_option('sentient_ai_vibe_search_enabled', false)) {
            wp_send_json_error(['message' => 'Vibe search is disabled.']);
        }
        self::enforce_rate_limit('vibe_search');

        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        if (empty($query) || strlen($query) < 5) {
            wp_send_json_error(['message' => 'Please describe what you\'re looking for in more detail.']);
        }

        $result = self::vibe_search($query);
        if ($result['success'] && $result['count'] > 0) {
            wp_send_json_success($result);
        } else {
            wp_send_json_success([
                'matches' => [],
                'count'   => 0,
                'message' => 'No products matched your description. Try different keywords.',
                'mode'    => 'vibe',
                'query'   => $query,
            ]);
        }
    }

    // ===========================================
    //  2. VISUAL "SHOP THE LOOK"
    // ===========================================

    public static function visual_shop($image_url, $limit = 5) {
        if (!WooCommerce_Integration::is_active() || !get_option('sentient_ai_visual_shop_enabled', false)) {
            return ['success' => false, 'message' => 'Visual Shop is not enabled.'];
        }

        // Security: validate URL
        $image_url = esc_url_raw($image_url);
        if (empty($image_url) || !preg_match('/^https?:\/\/.+\/.+\.(jpg|jpeg|png|gif|webp)(\?.*)?$/i', $image_url)) {
            return ['success' => false, 'message' => 'Invalid image URL. Please provide a valid image link.'];
        }

        // Security: allowed domains check
        $allowed_domains = get_option('sentient_ai_visual_shop_domains', '');
        if (!empty($allowed_domains)) {
            $domains = array_map('trim', explode("\n", $allowed_domains));
            $host = wp_parse_url($image_url, PHP_URL_HOST);
            $allowed = false;
            foreach ($domains as $d) {
                if ($host === $d || strpos($host, '.' . $d) !== false) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                return ['success' => false, 'message' => 'Image domain not allowed. Contact the site administrator.'];
            }
        }

        // Download and verify image
        $tmp = download_url($image_url, 10);
        if (is_wp_error($tmp)) {
            return ['success' => false, 'message' => 'Could not download the image. Check the URL and try again.'];
        }

        $image_size = @getimagesize($tmp);
        @unlink($tmp);

        if (!$image_size) {
            return ['success' => false, 'message' => 'The URL does not point to a valid image.'];
        }

        // Generate image description via AI
        $description = self::describe_image($image_url);
        if (empty($description)) {
            return ['success' => false, 'message' => 'Could not analyze the image. Try uploading a clearer photo.'];
        }

        // Search products by the description
        $products = wc_get_products([
            'limit'  => $limit * 3,
            'status' => 'publish',
        ]);

        $results = [];
        $q = mb_strtolower($description);

        foreach ($products as $product) {
            $score = 0;
            $name = mb_strtolower($product->get_name());
            $desc = mb_strtolower(wp_strip_all_tags($product->get_short_description()));
            $full = $name . ' ' . $desc;

            // Tokenize and score
            $tokens = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($tokens as $token) {
                if (strlen($token) < 3) continue;
                if (stripos($full, $token) !== false) {
                    $score += strlen($token);
                }
            }

            // Color detection boost
            $colors = ['red','blue','green','black','white','pink','yellow','purple','orange','brown','gray','grey','gold','silver','navy','teal','coral','beige','cream','ivory'];
            foreach ($colors as $color) {
                if (stripos($q, $color) !== false && (stripos($name, $color) !== false || stripos($desc, $color) !== false)) {
                    $score += 10;
                }
            }

            // Category boost
            $cats = wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']);
            foreach ($cats as $cat) {
                if (stripos($q, $cat) !== false) {
                    $score += 15;
                }
            }

            if ($score > 5) {
                $results[] = self::format_product_result($product, $description, min(95, $score));
            }
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);
        $results = array_slice($results, 0, $limit);

        return [
            'success'     => true,
            'description' => $description,
            'matches'     => $results,
            'count'       => count($results),
            'mode'        => 'visual',
        ];
    }

    private static function describe_image($image_url) {
        $provider = get_option('sentient_ai_ai_provider', 'openai');
        $api_key = get_option('sentient_ai_assistant_api_key', '');
        if ($provider === 'openai' && $api_key) {
            $resp = wp_remote_post('https://api.openai.com/v1/chat/completions', [
                'headers' => ['Authorization' => "Bearer {$api_key}", 'Content-Type' => 'application/json'],
                'body'    => wp_json_encode([
                    'model' => 'gpt-4o-mini',
                    'messages' => [
                        ['role' => 'user', 'content' => [
                            ['type' => 'text', 'text' => 'Describe this image in detail for product matching. Focus on: item type, colors, materials, style, patterns, and visible features. Output only the description.'],
                            ['type' => 'image_url', 'image_url' => ['url' => $image_url, 'detail' => 'low']],
                        ]],
                    ],
                    'max_tokens' => 200,
                ]),
                'timeout' => 20,
            ]);
            if (!is_wp_error($resp)) {
                $body = json_decode(wp_remote_retrieve_body($resp), true);
                if (!empty($body['choices'][0]['message']['content'])) {
                    return trim($body['choices'][0]['message']['content']);
                }
            }
        }
        return ''; // fallback: keyword matching from URL
    }

    public static function ajax_visual_shop() {
        check_ajax_referer('sentient_ai_query_nonce', 'nonce');
        if (!get_option('sentient_ai_visual_shop_enabled', false)) {
            wp_send_json_error(['message' => 'Visual Shop is disabled.']);
        }
        self::enforce_rate_limit('visual_shop');
        $image_url = isset($_POST['image_url']) ? esc_url_raw(wp_unslash($_POST['image_url'])) : '';
        if (empty($image_url)) {
            wp_send_json_error(['message' => 'No image URL provided.']);
        }
        $result = self::visual_shop($image_url);
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error(['message' => $result['message'] ?? 'Could not process the image.']);
        }
    }

    // ===========================================
    //  3. GIFT CONCIERGE
    // ===========================================

    public static function gift_concierge_questions() {
        return [
            [
                'id'      => 'recipient',
                'question' => __('Who is the gift for?', 'sentient-ai') . ' 👤',
                'options' => [
                    __('Partner/Spouse', 'sentient-ai'),
                    __('Parent', 'sentient-ai'),
                    __('Child', 'sentient-ai'),
                    __('Friend', 'sentient-ai'),
                    __('Colleague', 'sentient-ai'),
                    __('Other', 'sentient-ai'),
                ],
            ],
            [
                'id'      => 'occasion',
                'question' => __('What\'s the occasion?', 'sentient-ai') . ' 🎉',
                'options' => [
                    __('Birthday', 'sentient-ai'),
                    __('Anniversary', 'sentient-ai'),
                    __('Holiday', 'sentient-ai'),
                    __('Wedding', 'sentient-ai'),
                    __('Graduation', 'sentient-ai'),
                    __('Just because', 'sentient-ai'),
                ],
            ],
            [
                'id'      => 'interest',
                'question' => __('What are their interests?', 'sentient-ai') . ' 💡',
                'options' => [
                    __('Fashion & Style', 'sentient-ai'),
                    __('Tech & Gadgets', 'sentient-ai'),
                    __('Home & Living', 'sentient-ai'),
                    __('Sports & Outdoors', 'sentient-ai'),
                    __('Books & Learning', 'sentient-ai'),
                    __('Food & Drink', 'sentient-ai'),
                    __('Art & Crafts', 'sentient-ai'),
                    __('Wellness & Self-care', 'sentient-ai'),
                ],
            ],
            [
                'id'      => 'budget',
                'question' => __('What\'s your budget?', 'sentient-ai') . ' 💰',
                'options' => [
                    __('Under $25', 'sentient-ai'),
                    __('$25 - $50', 'sentient-ai'),
                    __('$50 - $100', 'sentient-ai'),
                    __('$100 - $200', 'sentient-ai'),
                    __('$200+', 'sentient-ai'),
                    __('No limit', 'sentient-ai'),
                ],
            ],
            [
                'id'      => 'personality',
                'question' => __('How would you describe them?', 'sentient-ai') . ' 🎭',
                'options' => [
                    __('Minimalist & Classic', 'sentient-ai'),
                    __('Trendy & Bold', 'sentient-ai'),
                    __('Cozy & Comfortable', 'sentient-ai'),
                    __('Adventurous & Outdoorsy', 'sentient-ai'),
                    __('Creative & Artistic', 'sentient-ai'),
                    __('Practical & Useful', 'sentient-ai'),
                ],
            ],
        ];
    }

    public static function gift_concierge($answers, $limit = 6) {
        if (!WooCommerce_Integration::is_active() || !get_option('sentient_ai_gift_concierge_enabled', false)) {
            return ['success' => false, 'message' => 'Gift Concierge is not enabled.'];
        }

        // Build a rich search query from the answers
        $query_parts = [];
        if (!empty($answers['interest'])) $query_parts[] = $answers['interest'];
        if (!empty($answers['personality'])) $query_parts[] = $answers['personality'];
        if (!empty($answers['occasion'])) $query_parts[] = $answers['occasion'] . ' gift';
        if (!empty($answers['recipient'])) $query_parts[] = 'for ' . $answers['recipient'];

        $search_query = implode(' ', $query_parts);

        $products = wc_get_products([
            'limit'  => $limit * 3,
            'status' => 'publish',
            's'      => $search_query,
        ]);

        // Budget filter
        $budget_map = [
            'Under $25' => 25,
            '$25 - $50' => 50,
            '$50 - $100' => 100,
            '$100 - $200' => 200,
            '$200+' => 9999,
            'No limit' => 999999,
        ];
        $max_budget = $budget_map[$answers['budget'] ?? 'No limit'] ?? 999999;

        $results = [];
        foreach ($products as $product) {
            $price = floatval($product->get_price());
            if ($price > $max_budget && $max_budget < 999999) continue;

            $score = 50;

            // Interest match
            if (!empty($answers['interest'])) {
                $interest = mb_strtolower($answers['interest']);
                if (stripos($product->get_name(), $interest) !== false || stripos($product->get_short_description(), $interest) !== false) {
                    $score += 20;
                }
                // Category check
                $cats = wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']);
                foreach ($cats as $cat) {
                    if (stripos($interest, $cat) !== false || stripos($cat, $interest) !== false) {
                        $score += 15;
                    }
                }
            }

            // Personality match
            if (!empty($answers['personality'])) {
                $personality = mb_strtolower($answers['personality']);
                $tags = wp_get_post_terms($product->get_id(), 'product_tag', ['fields' => 'names']);
                foreach ($tags as $tag) {
                    if (stripos($personality, $tag) !== false || stripos($tag, $personality) !== false) {
                        $score += 10;
                    }
                }
            }

            // Rating boost (products with good reviews score higher)
            $rating = $product->get_average_rating();
            if ($rating >= 4.5) $score += 10;
            elseif ($rating >= 4.0) $score += 5;

            if ($score > 30) {
                $results[] = self::format_product_result($product, $search_query, min(99, $score));
            }
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);
        $results = array_slice($results, 0, $limit);

        return [
            'success'      => true,
            'answers'      => $answers,
            'matches'      => $results,
            'count'        => count($results),
            'mode'         => 'gift',
        ];
    }

    public static function ajax_gift_concierge() {
        check_ajax_referer('sentient_ai_query_nonce', 'nonce');
        if (!get_option('sentient_ai_gift_concierge_enabled', false)) {
            wp_send_json_error(['message' => 'Gift Concierge is disabled.']);
        }

        // If just fetching questions
        if (isset($_POST['action']) && $_POST['action'] === 'sentient_ai_gift_concierge' && isset($_POST['get_questions'])) {
            wp_send_json_success([
                'questions' => self::gift_concierge_questions(),
                'mode'      => 'gift',
            ]);
        }

        self::enforce_rate_limit('gift_concierge');

        // Process answers
        $answers = isset($_POST['answers']) ? (array) $_POST['answers'] : [];
        if (empty($answers)) {
            wp_send_json_error(['message' => 'No answers provided.']);
        }

        $sanitized = [];
        foreach ($answers as $key => $val) {
            $sanitized[sanitize_text_field($key)] = sanitize_text_field($val);
        }

        $result = self::gift_concierge($sanitized);
        wp_send_json_success($result);
    }

    // ===========================================
    //  4. ADMIN SETTINGS RENDERING
    // ===========================================

    public static function render_vibe_search_settings() {
        ?>
        <div class="sai-field">
            <div class="sai-toggle-row">
                <label class="sai-toggle"><input type="hidden" name="sentient_ai_vibe_search_enabled" value="0" /><input type="checkbox" name="sentient_ai_vibe_search_enabled" value="1" <?php checked(1, get_option('sentient_ai_vibe_search_enabled'), true); ?> /><span></span></label>
                <div class="sai-toggle-text"><strong><?php esc_html_e('Semantic Vibe Search', 'sentient-ai'); ?></strong><span><?php esc_html_e('Users describe what they want in natural language — AI finds matching products by meaning, not just keywords.', 'sentient-ai'); ?></span></div>
            </div>
        </div>
        <?php
    }

    public static function render_visual_shop_settings() {
        $domains = get_option('sentient_ai_visual_shop_domains', '');
        ?>
        <div class="sai-field">
            <div class="sai-toggle-row">
                <label class="sai-toggle"><input type="hidden" name="sentient_ai_visual_shop_enabled" value="0" /><input type="checkbox" name="sentient_ai_visual_shop_enabled" value="1" <?php checked(1, get_option('sentient_ai_visual_shop_enabled'), true); ?> /><span></span></label>
                <div class="sai-toggle-text"><strong><?php esc_html_e('Visual "Shop the Look"', 'sentient-ai'); ?></strong><span><?php esc_html_e('Users upload a photo (from Instagram, Pinterest, etc.) and the AI finds matching products.', 'sentient-ai'); ?></span></div>
            </div>
            <div style="margin-top:12px;padding-left:58px;">
                <label class="sai-label" style="font-size:12px;"><?php esc_html_e('Allowed Image Domains (one per line)', 'sentient-ai'); ?></label>
                <textarea name="sentient_ai_visual_shop_domains" rows="2" class="sai-input" placeholder="instagram.com&#10;pinterest.com&#10;imgur.com"><?php echo esc_textarea($domains); ?></textarea>
                <p class="sai-desc"><?php esc_html_e('Only images from these domains can be analyzed. Leave empty to allow all domains (not recommended).', 'sentient-ai'); ?></p>
            </div>
        </div>
        <?php
    }

    public static function render_gift_concierge_settings() {
        ?>
        <div class="sai-field">
            <div class="sai-toggle-row">
                <label class="sai-toggle"><input type="hidden" name="sentient_ai_gift_concierge_enabled" value="0" /><input type="checkbox" name="sentient_ai_gift_concierge_enabled" value="1" <?php checked(1, get_option('sentient_ai_gift_concierge_enabled'), true); ?> /><span></span></label>
                <div class="sai-toggle-text"><strong><?php esc_html_e('Gift Concierge', 'sentient-ai'); ?></strong><span><?php esc_html_e('A guided gift-finding mode. The AI asks about the recipient and builds a personalized gift guide.', 'sentient-ai'); ?></span></div>
            </div>
        </div>
        <?php
    }
}
