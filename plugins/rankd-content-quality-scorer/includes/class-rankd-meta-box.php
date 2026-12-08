<?php
/**
 * Rankd_Meta_Box — registers the sidebar meta box, settings page, and AJAX
 * proxy that sends explicit verdict requests to rankd under the user's quota.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rankd_Meta_Box {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_settings_page']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('add_meta_boxes', [__CLASS__, 'register_meta_box']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('wp_ajax_rankd_content_score', [__CLASS__, 'ajax_content_score']);
    }

    public static function register_settings_page() {
        add_options_page(
            esc_html__('rankd content scorer', 'rankd-content-quality-scorer'),
            esc_html__('rankd', 'rankd-content-quality-scorer'),
            'manage_options',
            'rankd-content-quality-scorer',
            [__CLASS__, 'render_settings_page']
        );
    }

    public static function register_settings() {
        register_setting('rankd_content_quality_scorer', 'rankd_api_token', [
            'type' => 'string',
            'sanitize_callback' => [__CLASS__, 'sanitize_api_token'],
            'default' => '',
        ]);
    }

    public static function sanitize_api_token($value) {
        $value = is_string($value) ? trim($value) : '';
        return preg_match('/^rkd_live_[A-Za-z0-9_-]{20,}$/', $value) ? $value : '';
    }

    public static function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('rankd content scorer', 'rankd-content-quality-scorer'); ?></h1>
            <p><?php esc_html_e('Connect this site to a rankd account. Each WordPress verdict uses that account quota: free accounts get 2 verdicts/day, Pro gets 500/month.', 'rankd-content-quality-scorer'); ?></p>
            <p>
                <a href="https://rankd.voiddo.com/me" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Create or copy a WordPress token from your rankd profile', 'rankd-content-quality-scorer'); ?>
                </a>
            </p>
            <form method="post" action="options.php">
                <?php settings_fields('rankd_content_quality_scorer'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="rankd_api_token"><?php esc_html_e('rankd API token', 'rankd-content-quality-scorer'); ?></label></th>
                        <td>
                            <input
                                type="password"
                                id="rankd_api_token"
                                name="rankd_api_token"
                                value="<?php echo esc_attr(get_option('rankd_api_token', '')); ?>"
                                class="regular-text"
                                autocomplete="off"
                                placeholder="rkd_live_..."
                            />
                            <p class="description"><?php esc_html_e('Stored in WordPress options. Revoke it from rankd if this site is compromised.', 'rankd-content-quality-scorer'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public static function register_meta_box() {
        $post_types = get_post_types(['public' => true], 'names');
        foreach ($post_types as $pt) {
            add_meta_box(
                'rankd-content-scorer',
                esc_html__('rankd — content quality score', 'rankd-content-quality-scorer'),
                [__CLASS__, 'render_meta_box'],
                $pt,
                'side',
                'high'
            );
        }
    }

    public static function render_meta_box($post) {
        $has_token = (bool) get_option('rankd_api_token', '');
        ?>
        <div class="rankd-shell" id="rankd-shell" data-post-id="<?php echo esc_attr($post->ID); ?>" data-has-token="<?php echo $has_token ? '1' : '0'; ?>">
            <div class="rankd-score-block">
                <div class="rankd-score-ring" id="rankd-score-ring">
                    <span class="rankd-score-value" id="rankd-score-value">—</span>
                    <span class="rankd-score-suffix">/100</span>
                </div>
                <div class="rankd-score-label" id="rankd-score-label">
                    <?php echo $has_token
                        ? esc_html__('ready — run a rankd verdict when the draft is worth spending quota on.', 'rankd-content-quality-scorer')
                        : esc_html__('connect rankd first — free accounts get 2 verdicts/day, Pro gets 500/month.', 'rankd-content-quality-scorer'); ?>
                </div>
            </div>

            <button type="button" class="button button-primary rankd-run" id="rankd-run-score" <?php disabled(!$has_token); ?>>
                <?php esc_html_e('run rankd verdict', 'rankd-content-quality-scorer'); ?>
            </button>
            <div class="rankd-status" id="rankd-status"></div>

            <ul class="rankd-axes" id="rankd-axes">
                <li data-axis="readability"><span class="ax-name"><?php esc_html_e('readability', 'rankd-content-quality-scorer'); ?></span><span class="ax-bar"><span class="ax-fill" style="width:0%"></span></span><span class="ax-val">—</span></li>
                <li data-axis="structure"><span class="ax-name"><?php esc_html_e('structure', 'rankd-content-quality-scorer'); ?></span><span class="ax-bar"><span class="ax-fill" style="width:0%"></span></span><span class="ax-val">—</span></li>
                <li data-axis="length"><span class="ax-name"><?php esc_html_e('length', 'rankd-content-quality-scorer'); ?></span><span class="ax-bar"><span class="ax-fill" style="width:0%"></span></span><span class="ax-val">—</span></li>
                <li data-axis="links"><span class="ax-name"><?php esc_html_e('links', 'rankd-content-quality-scorer'); ?></span><span class="ax-bar"><span class="ax-fill" style="width:0%"></span></span><span class="ax-val">—</span></li>
                <li data-axis="images"><span class="ax-name"><?php esc_html_e('images', 'rankd-content-quality-scorer'); ?></span><span class="ax-bar"><span class="ax-fill" style="width:0%"></span></span><span class="ax-val">—</span></li>
                <li data-axis="title"><span class="ax-name"><?php esc_html_e('title', 'rankd-content-quality-scorer'); ?></span><span class="ax-bar"><span class="ax-fill" style="width:0%"></span></span><span class="ax-val">—</span></li>
            </ul>

            <h4 class="rankd-suggest-head"><?php esc_html_e('suggestions', 'rankd-content-quality-scorer'); ?></h4>
            <ul class="rankd-suggest" id="rankd-suggest">
                <li class="rankd-suggest-empty"><?php esc_html_e('start writing — suggestions will appear here.', 'rankd-content-quality-scorer'); ?></li>
            </ul>

            <div class="rankd-foot">
                <span class="rankd-foot-mark"><?php esc_html_e('uses your rankd quota', 'rankd-content-quality-scorer'); ?></span>
                <a class="rankd-foot-link" href="<?php echo esc_url(admin_url('options-general.php?page=rankd-content-quality-scorer')); ?>"><?php esc_html_e('settings', 'rankd-content-quality-scorer'); ?></a>
            </div>
        </div>
        <?php
    }

    public static function enqueue_assets($hook) {
        // Only load on post/page edit screens to keep wp-admin lean.
        if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
            return;
        }
        wp_enqueue_style(
            'rankd-scorer',
            RANKD_PLUGIN_URL . 'assets/scorer.css',
            [],
            RANKD_VERSION
        );
        wp_enqueue_script(
            'rankd-scorer',
            RANKD_PLUGIN_URL . 'assets/scorer.js',
            [],
            RANKD_VERSION,
            true
        );
        wp_localize_script('rankd-scorer', 'RANKD_I18N', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('rankd_score_nonce'),
            'settingsUrl' => admin_url('options-general.php?page=rankd-content-quality-scorer'),
            'rankdUrl' => 'https://rankd.voiddo.com/me',
            'units' => [
                'words' => __('words', 'rankd-content-quality-scorer'),
                'sentences' => __('sentences', 'rankd-content-quality-scorer'),
            ],
            'labels' => [
                'empty' => __('run a verdict when ready', 'rankd-content-quality-scorer'),
                'thin' => __('too thin — needs more content', 'rankd-content-quality-scorer'),
                'fair' => __('fair — room to improve', 'rankd-content-quality-scorer'),
                'good' => __('good — close to publish-ready', 'rankd-content-quality-scorer'),
                'great' => __('great — publish-ready', 'rankd-content-quality-scorer'),
                'working' => __('running rankd verdict…', 'rankd-content-quality-scorer'),
                'missingToken' => __('connect a rankd token in Settings → rankd.', 'rankd-content-quality-scorer'),
                'quota' => __('quota limit reached — upgrade rankd Pro or wait for reset.', 'rankd-content-quality-scorer'),
                'error' => __('rankd could not score this draft.', 'rankd-content-quality-scorer'),
            ],
            'sugg' => [
                'titleShort' => __('Title is short — aim for 30-65 characters for SEO impact.', 'rankd-content-quality-scorer'),
                'titleLong' => __('Title is long — Google truncates at ~60 characters.', 'rankd-content-quality-scorer'),
                'noH2' => __('No H2 subheadings — break the post into 2-4 sections to improve scannability.', 'rankd-content-quality-scorer'),
                'tooShort' => __('Body is short — under 300 words usually fails to rank.', 'rankd-content-quality-scorer'),
                'tooLong' => __('Body is long — consider splitting into a series.', 'rankd-content-quality-scorer'),
                'noImages' => __('No images — at least one image with alt text helps engagement and accessibility.', 'rankd-content-quality-scorer'),
                'imgNoAlt' => __('Some images are missing alt text — accessibility + SEO penalty.', 'rankd-content-quality-scorer'),
                'noLinks' => __('No outbound or internal links — credible posts cite sources or link to related content.', 'rankd-content-quality-scorer'),
                'longSentences' => __('Several sentences exceed 25 words — readability suffers, consider splitting.', 'rankd-content-quality-scorer'),
                'noKeyword' => __('Hard to detect a focus topic — use repeated terminology to anchor the subject.', 'rankd-content-quality-scorer'),
            ],
        ]);
    }

    public static function ajax_content_score() {
        check_ajax_referer('rankd_score_nonce', 'nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('permission denied', 'rankd-content-quality-scorer')], 403);
        }

        $token = get_option('rankd_api_token', '');
        if (!$token) {
            wp_send_json_error(['message' => __('rankd token is missing', 'rankd-content-quality-scorer')], 400);
        }

        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $html = isset($_POST['html']) ? wp_kses_post(wp_unslash($_POST['html'])) : '';
        if (!$title && !trim(wp_strip_all_tags($html))) {
            wp_send_json_error(['message' => __('empty content', 'rankd-content-quality-scorer')], 400);
        }

        $response = wp_remote_post('https://rankd.voiddo.com/api/wp/content-score', [
            'timeout' => 25,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
                'X-Idempotency-Key' => 'wp:' . get_current_blog_id() . ':' . md5($title . "\n" . $html),
            ],
            'body' => wp_json_encode([
                'title' => $title,
                'html' => $html,
                'site' => home_url('/'),
            ]),
        ]);

        if (is_wp_error($response)) {
            wp_send_json_error(['message' => $response->get_error_message()], 502);
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            wp_send_json_error([
                'message' => isset($body['error']) ? sanitize_text_field($body['error']) : __('rankd request failed', 'rankd-content-quality-scorer'),
                'payload' => is_array($body) ? $body : null,
            ], $code);
        }

        wp_send_json_success(is_array($body) ? $body : []);
    }
}
