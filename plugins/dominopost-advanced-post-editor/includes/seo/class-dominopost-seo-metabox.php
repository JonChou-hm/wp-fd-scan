<?php
/**
 * DominoPost SEO Suite - editor meta box, term fields and list columns.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_Metabox
{
    const NONCE_ACTION = 'dominopost_seo_save';
    const NONCE_FIELD  = 'dominopost_seo_nonce';

    public function __construct()
    {
        add_action('add_meta_boxes', array($this, 'add_meta_box'), 5);
        add_action('save_post', array($this, 'save_post'), 10, 2);
        add_action('admin_enqueue_scripts', array($this, 'enqueue'));

        // Taxonomy term fields.
        add_action('admin_init', array($this, 'register_term_hooks'));

        // List columns.
        add_action('admin_init', array($this, 'register_columns'));
        add_action('pre_get_posts', array($this, 'sort_by_score'));
    }

    /* ---------------------------------------------------------------------
     * Meta box
     * ------------------------------------------------------------------ */

    /**
     * Is the SEO metabox active?
     * Returns false if SEO Suite is disabled or another SEO plugin is in control.
     */
    public static function is_active()
    {
        if (class_exists('DominoPost_SEO')) {
            if (!DominoPost_SEO::is_enabled() || DominoPost_SEO::other_plugin_in_control()) {
                return false;
            }
        }
        return true;
    }

    public function add_meta_box($post_type)
    {
        // Two SEO boxes in one editor is confusing: stay out of the way while disabled or another plugin is in control.
        if (!self::is_active()) {
            return;
        }
        if (!array_key_exists($post_type, DominoPost_SEO::get_post_types())) {
            return;
        }
        add_meta_box(
            'dominopost_seo_box',
            __('DominoPost SEO', 'dominopost-advanced-post-editor'),
            array($this, 'render'),
            $post_type,
            'normal',
            'high'
        );
    }

    public function enqueue($hook)
    {
        if (!self::is_active()) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen) {
            return;
        }

        if (in_array($hook, array('post.php', 'post-new.php'), true) && array_key_exists($screen->post_type, DominoPost_SEO::get_post_types())) {
            wp_enqueue_media();
            wp_enqueue_style(
                'dominopost-seo-metabox',
                DOMINOPOST_PLUGIN_URL . 'assets/css/dominopost-seo-metabox.css',
                array(),
                filemtime(DOMINOPOST_PLUGIN_DIR . 'assets/css/dominopost-seo-metabox.css')
            );
            wp_enqueue_script(
                'dominopost-seo-metabox',
                DOMINOPOST_PLUGIN_URL . 'assets/js/dominopost-seo-metabox.js',
                array('jquery'),
                filemtime(DOMINOPOST_PLUGIN_DIR . 'assets/js/dominopost-seo-metabox.js'),
                true
            );
            $post = get_post();
            $o    = DominoPost_SEO::get_options();
            wp_localize_script('dominopost-seo-metabox', 'dominoSeo', array(
                'postId'    => $post ? (int) $post->ID : 0,
                'siteName'  => get_bloginfo('name'),
                'tagline'   => get_bloginfo('description'),
                'homeUrl'   => home_url('/'),
                'separator' => $o['separator'],
                'template'  => $this->template_for($screen->post_type),
                'restUrl'   => esc_url_raw(rest_url('dominopost/v1/seo/')),
                'restNonce' => wp_create_nonce('wp_rest'),
                'permalinkBase' => $post ? $this->permalink_base($post) : home_url('/'),
                'siteHost'  => wp_parse_url(home_url(), PHP_URL_HOST),
                'ai'        => DominoPost_SEO_AI::status(),
                'gscConnected' => (function () use ($post) {
                    $t = get_option('dominopost_gsc_tokens');
                    return is_array($t) && !empty($t['connected']) && $post && $post->post_status === 'publish';
                })(),
                'upgradeUrl' => 'https://dominopress.com/plugin/dominopost?ref=' . rawurlencode((string) wp_parse_url(home_url(), PHP_URL_HOST)),
                'settingsUrl' => admin_url('admin.php?page=dominopost-settings'),
                'i18n'      => array(
                    'aiTitle'     => __('AI title ideas', 'dominopost-advanced-post-editor'),
                    'aiDescription' => __('AI description ideas', 'dominopost-advanced-post-editor'),
                    'aiKeyword'   => __('AI keyword ideas', 'dominopost-advanced-post-editor'),
                    'aiRank'      => __('Keywords this page already ranks for', 'dominopost-advanced-post-editor'),
                    'good'        => __('Good', 'dominopost-advanced-post-editor'),
                    'ok'          => __('Needs improvement', 'dominopost-advanced-post-editor'),
                    'bad'         => __('Problem', 'dominopost-advanced-post-editor'),
                    'chooseImage' => __('Choose social image', 'dominopost-advanced-post-editor'),
                    'useImage'    => __('Use this image', 'dominopost-advanced-post-editor'),
                ),
            ));
        }

        // Term screens and post lists only need the small stylesheet.
        if (in_array($hook, array('term.php', 'edit-tags.php', 'edit.php'), true)) {
            wp_enqueue_style(
                'dominopost-seo-metabox',
                DOMINOPOST_PLUGIN_URL . 'assets/css/dominopost-seo-metabox.css',
                array(),
                filemtime(DOMINOPOST_PLUGIN_DIR . 'assets/css/dominopost-seo-metabox.css')
            );
        }
    }

    private function template_for($post_type)
    {
        $templates = DominoPost_SEO::get('templates', array());
        if (!empty($templates[$post_type]['title'])) {
            return $templates[$post_type];
        }
        return isset($templates['_singular']) ? $templates['_singular'] : array('title' => '%title% %sep% %sitename%', 'desc' => '');
    }

    private function permalink_base($post)
    {
        if (!get_option('permalink_structure')) {
            return home_url('/');
        }
        list($permalink) = get_sample_permalink($post->ID);
        $permalink = str_replace(array('%pagename%', '%postname%'), '', $permalink);
        return $permalink;
    }

    public function render($post)
    {
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD);
        $m = DominoPost_SEO::get_post_meta($post->ID);

        $conflicts = DominoPost_SEO::detect_conflicts();
        ?>
        <div id="dp-seo-box" class="dp-seo">
            <?php if (!empty($conflicts) && DominoPost_SEO::get('force_output') !== '1') : ?>
                <div class="dp-seo-notice">
                    <?php
                    printf(
                        /* translators: %s: names of other SEO plugins */
                        esc_html__('%s is active, so DominoPost is not printing SEO tags on your site. You can still prepare your data here. Change this under DominoPost → SEO Suite.', 'dominopost-advanced-post-editor'),
                        '<strong>' . esc_html(implode(', ', $conflicts)) . '</strong>'
                    );
                    ?>
                </div>
            <?php endif; ?>

            <?php
            $import_slug = DominoPost_SEO_Import::post_source($post->ID);
            if ($import_slug) :
                $labels = DominoPost_SEO_Import::sources();
                ?>
                <div class="dp-seo-import" id="dp-seo-import" data-source="<?php echo esc_attr($import_slug); ?>">
                    <span>
                        <?php
                        printf(
                            /* translators: %s: name of another SEO plugin */
                            esc_html__('SEO data from %s was found for this item.', 'dominopost-advanced-post-editor'),
                            '<strong>' . esc_html($labels[$import_slug]) . '</strong>'
                        );
                        ?>
                    </span>
                    <button type="button" class="button button-primary" id="dp-seo-import-btn"><?php esc_html_e('Import title, description & focus keyword', 'dominopost-advanced-post-editor'); ?></button>
                    <span class="dp-seo-import-msg" id="dp-seo-import-msg"></span>
                </div>
            <?php endif; ?>
            <div class="dp-seo-head">
                <div class="dp-seo-tabs" role="tablist">
                    <button type="button" class="dp-seo-tab is-active" data-tab="seo"><?php esc_html_e('SEO', 'dominopost-advanced-post-editor'); ?></button>
                    <button type="button" class="dp-seo-tab" data-tab="social"><?php esc_html_e('Social', 'dominopost-advanced-post-editor'); ?></button>
                    <button type="button" class="dp-seo-tab" data-tab="advanced"><?php esc_html_e('Advanced', 'dominopost-advanced-post-editor'); ?></button>
                    <button type="button" class="dp-seo-tab" data-tab="redirect"><?php esc_html_e('Redirect', 'dominopost-advanced-post-editor'); ?></button>
                </div>
                <div class="dp-seo-score" id="dp-seo-score" data-level="none" title="<?php esc_attr_e('SEO score', 'dominopost-advanced-post-editor'); ?>">
                    <div class="dp-seo-ring-wrap">
                        <svg class="dp-seo-ring" viewBox="0 0 36 36" aria-hidden="true">
                            <circle class="dp-seo-ring-bg" cx="18" cy="18" r="15.9155" fill="none" />
                            <circle class="dp-seo-ring-fg" id="dp-seo-ring-fg" cx="18" cy="18" r="15.9155" fill="none" stroke-dasharray="0 100" transform="rotate(-90 18 18)" />
                        </svg>
                        <span class="dp-seo-score-num" id="dp-seo-score-num">–</span>
                    </div>
                    <span class="dp-seo-score-text">
                        <strong id="dp-seo-score-label"><?php esc_html_e('Analysing…', 'dominopost-advanced-post-editor'); ?></strong>
                        <small><?php esc_html_e('SEO score', 'dominopost-advanced-post-editor'); ?></small>
                    </span>
                </div>
            </div>

            <!-- SEO tab -->
            <div class="dp-seo-panel is-active" data-panel="seo">
                    <div class="dp-seo-snippet-wrap">
                        <div class="dp-seo-section-label">
                            <span><?php esc_html_e('Search preview', 'dominopost-advanced-post-editor'); ?></span>
                            <div class="dp-seo-snippet-toggle">
                                <button type="button" class="is-active" data-view="desktop"><?php esc_html_e('Desktop', 'dominopost-advanced-post-editor'); ?></button>
                                <button type="button" data-view="mobile"><?php esc_html_e('Mobile', 'dominopost-advanced-post-editor'); ?></button>
                            </div>
                        </div>
                        <div class="dp-seo-snippet" id="dp-seo-snippet" data-view="desktop">
                            <div class="dp-seo-snippet-site">
                                <span class="dp-seo-snippet-fav"><?php echo esc_html(strtoupper(substr(wp_parse_url(home_url(), PHP_URL_HOST), 0, 1))); ?></span>
                                <span>
                                    <span class="dp-seo-snippet-sitename"><?php echo esc_html(get_bloginfo('name')); ?></span>
                                    <span class="dp-seo-snippet-url" id="dp-seo-snippet-url"></span>
                                </span>
                            </div>
                            <div class="dp-seo-snippet-title" id="dp-seo-snippet-title"></div>
                            <div class="dp-seo-snippet-desc" id="dp-seo-snippet-desc"></div>
                        </div>
                        <p class="dp-seo-snippet-note" id="dp-seo-snippet-note"></p>
                    </div>

                <div class="dp-seo-grid">
                    <div class="dp-seo-col dp-seo-col--main">
                        <div class="dp-seo-field">
                            <div class="dp-seo-label-row">
                                <label for="dp-seo-focus"><?php esc_html_e('Focus keyword', 'dominopost-advanced-post-editor'); ?> <span style="font-weight:normal;color:#64748b;font-size:11px;text-transform:none;">(1 primary keyword)</span></label>
                                <span class="dp-seo-label-tools">
                                    <?php
                                    $gsc_tokens = get_option('dominopost_gsc_tokens');
                                    if (is_array($gsc_tokens) && !empty($gsc_tokens['connected']) && $post->post_status === 'publish') : ?>
                                        <button type="button" class="dp-seo-ai-btn dp-seo-rank-btn" title="<?php esc_attr_e('From Google Search Console, last 90 days', 'dominopost-advanced-post-editor'); ?>"><span aria-hidden="true">📈</span> <?php esc_html_e('Ranking keywords', 'dominopost-advanced-post-editor'); ?></button>
                                    <?php endif; ?>
                                    <button type="button" class="dp-seo-ai-btn" data-ai="keyword"><span aria-hidden="true">✨</span> <?php esc_html_e('Suggest', 'dominopost-advanced-post-editor'); ?></button>
                                    <button type="button" class="dp-seo-ai-btn dp-seo-track-rank-btn" id="dp-seo-track-focus-kw" title="<?php esc_attr_e('Track this keyword in Rank Tracker', 'dominopost-advanced-post-editor'); ?>"><span aria-hidden="true">🎯</span> <?php esc_html_e('Track Rank', 'dominopost-advanced-post-editor'); ?></button>
                                </span>
                            </div>
                            <input type="text" id="dp-seo-focus" name="dominopost_seo[focus_kw]" value="<?php echo esc_attr($m['focus_kw']); ?>" placeholder="<?php esc_attr_e('e.g. best running shoes (press Enter to save & add secondary)', 'dominopost-advanced-post-editor'); ?>" autocomplete="off" />
                            <p class="dp-seo-hint" id="dp-seo-kw-usage"></p>
                        </div>

                        <div class="dp-seo-field" id="dp-seo-secondary-field">
                            <div class="dp-seo-label-row">
                                <label for="dp-seo-secondary-kw-input"><?php esc_html_e('Secondary keywords', 'dominopost-advanced-post-editor'); ?> <span style="background:rgba(16,185,129,0.15);color:#059669;font-size:10px;font-weight:700;padding:2px 7px;border-radius:999px;margin-left:6px;"><?php esc_html_e('FREE (up to 4)', 'dominopost-advanced-post-editor'); ?></span></label>
                                <span class="dp-seo-label-tools">
                                    <button type="button" class="dp-seo-ai-btn dp-seo-track-rank-btn" id="dp-seo-track-secondary-kw" title="<?php esc_attr_e('Track secondary keywords in Rank Tracker', 'dominopost-advanced-post-editor'); ?>"><span aria-hidden="true">🎯</span> <?php esc_html_e('Track Rank', 'dominopost-advanced-post-editor'); ?></button>
                                </span>
                            </div>
                            <!-- Hidden input for standard form submission & backwards compatibility -->
                            <input type="hidden" id="dp-seo-secondary-kw" name="dominopost_seo[secondary_keywords]" value="<?php echo esc_attr(isset($m['secondary_keywords']) ? $m['secondary_keywords'] : ''); ?>" />
                            <!-- Interactive Tag Container + Add Keyword Input -->
                            <div class="dp-seo-tags-wrap" id="dp-seo-secondary-tags-wrap">
                                <div class="dp-seo-tags-list" id="dp-seo-secondary-tags-list"></div>
                                <div class="dp-seo-tag-add-row" id="dp-seo-tag-add-row">
                                    <input type="text" id="dp-seo-secondary-kw-input" class="dp-seo-tag-input" placeholder="<?php esc_attr_e('Add secondary keyword... (press Enter or comma to add)', 'dominopost-advanced-post-editor'); ?>" autocomplete="off" />
                                    <button type="button" class="button dp-seo-add-tag-btn" id="dp-seo-add-secondary-btn"><?php esc_html_e('+ Add', 'dominopost-advanced-post-editor'); ?></button>
                                </div>
                            </div>
                            <p class="dp-seo-hint"><?php esc_html_e('Multi-keyword analysis (100% Free). Each keyword is scored in real-time against your content.', 'dominopost-advanced-post-editor'); ?></p>
                        </div>

                        <div class="dp-seo-field">
                            <div class="dp-seo-label-row">
                                <label for="dp-seo-title"><?php esc_html_e('SEO title', 'dominopost-advanced-post-editor'); ?></label>
                                <span class="dp-seo-label-tools">
                                    <button type="button" class="dp-seo-ai-btn" data-ai="title"><span aria-hidden="true">✨</span> <?php esc_html_e('Suggest', 'dominopost-advanced-post-editor'); ?></button>
                                    <span class="dp-seo-counter" id="dp-seo-title-count"></span>
                                </span>
                            </div>
                            <input type="text" id="dp-seo-title" name="dominopost_seo[title]" value="<?php echo esc_attr($m['title']); ?>" placeholder="<?php esc_attr_e('Leave empty to use the template', 'dominopost-advanced-post-editor'); ?>" />
                            <div class="dp-seo-meter"><span id="dp-seo-title-bar"></span></div>
                            <p class="dp-seo-hint"><?php esc_html_e('Variables:', 'dominopost-advanced-post-editor'); ?> <code>%title%</code> <code>%sitename%</code> <code>%sep%</code> <code>%category%</code></p>
                        </div>

                        <div class="dp-seo-field">
                            <div class="dp-seo-label-row">
                                <label for="dp-seo-desc"><?php esc_html_e('Meta description', 'dominopost-advanced-post-editor'); ?></label>
                                <span class="dp-seo-label-tools">
                                    <button type="button" class="dp-seo-ai-btn" data-ai="description"><span aria-hidden="true">✨</span> <?php esc_html_e('Suggest', 'dominopost-advanced-post-editor'); ?></button>
                                    <span class="dp-seo-counter" id="dp-seo-desc-count"></span>
                                </span>
                            </div>
                            <textarea id="dp-seo-desc" name="dominopost_seo[desc]" rows="3" placeholder="<?php esc_attr_e('Leave empty to auto-generate from your content', 'dominopost-advanced-post-editor'); ?>"><?php echo esc_textarea($m['desc']); ?></textarea>
                            <div class="dp-seo-meter"><span id="dp-seo-desc-bar"></span></div>
                        </div>
                    </div>

                    <div class="dp-seo-col dp-seo-col--side">
                        <div class="dp-seo-analysis-card">
                            <div class="dp-seo-section-label"><span><?php esc_html_e('Analysis', 'dominopost-advanced-post-editor'); ?></span></div>
                            <div class="dp-seo-summary">
                                <span class="dp-seo-chip dp-seo-chip--bad"><b id="dp-seo-n-bad">0</b> <?php esc_html_e('Problems', 'dominopost-advanced-post-editor'); ?></span>
                                <span class="dp-seo-chip dp-seo-chip--ok"><b id="dp-seo-n-ok">0</b> <?php esc_html_e('To improve', 'dominopost-advanced-post-editor'); ?></span>
                                <span class="dp-seo-chip dp-seo-chip--good"><b id="dp-seo-n-good">0</b> <?php esc_html_e('Good', 'dominopost-advanced-post-editor'); ?></span>
                            </div>
                            <?php
                            $groups = array(
                                'bad'  => array(__('Problems', 'dominopost-advanced-post-editor'), true),
                                'ok'   => array(__('Improvements', 'dominopost-advanced-post-editor'), true),
                                'good' => array(__('Good results', 'dominopost-advanced-post-editor'), false),
                            );
                            foreach ($groups as $key => $g) : ?>
                                <details class="dp-seo-group dp-seo-group--<?php echo esc_attr($key); ?>" id="dp-seo-g-<?php echo esc_attr($key); ?>" <?php echo $g[1] ? 'open' : ''; ?>>
                                    <summary>
                                        <span class="dp-seo-group-dot"></span>
                                        <span class="dp-seo-group-title"><?php echo esc_html($g[0]); ?></span>
                                        <span class="dp-seo-group-count" id="dp-seo-c-<?php echo esc_attr($key); ?>">0</span>
                                    </summary>
                                    <ul class="dp-seo-checks" id="dp-seo-list-<?php echo esc_attr($key); ?>"></ul>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <input type="hidden" id="dp-seo-score-input" name="dominopost_seo[score]" value="<?php echo esc_attr($m['score']); ?>" />
            </div>
            <!-- Social tab -->
            <div class="dp-seo-panel" data-panel="social">
                <?php
                $social_feat_img = (is_object($post) && isset($post->ID) && has_post_thumbnail($post)) ? get_the_post_thumbnail_url($post, 'large') : '';
                $social_card_img = !empty($m['og_image']) ? $m['og_image'] : $social_feat_img;
                $social_card_title = !empty($m['og_title']) ? $m['og_title'] : (!empty($m['title']) ? $m['title'] : (is_object($post) ? get_the_title($post) : ''));
                $social_card_desc = !empty($m['og_desc']) ? $m['og_desc'] : (!empty($m['desc']) ? $m['desc'] : (is_object($post) && !empty($post->post_excerpt) ? $post->post_excerpt : (is_object($post) ? wp_strip_all_tags($post->post_content) : '')));
                $social_card_desc = wp_trim_words($social_card_desc, 25, '…');
                $social_domain = strtoupper((string) wp_parse_url(home_url(), PHP_URL_HOST));
                ?>
                <div class="dp-seo-snippet-wrap">
                    <div class="dp-seo-section-label">
                        <span><?php esc_html_e('Social share preview', 'dominopost-advanced-post-editor'); ?></span>
                        <div class="dp-seo-social-toggle">
                            <button type="button" class="is-active" data-network="facebook"><?php esc_html_e('Facebook', 'dominopost-advanced-post-editor'); ?></button>
                            <button type="button" data-network="twitter"><?php esc_html_e('X (Twitter)', 'dominopost-advanced-post-editor'); ?></button>
                        </div>
                    </div>
                    <div class="dp-seo-social-card" id="dp-seo-social-card" data-network="facebook">
                        <div class="dp-seo-social-card-media">
                            <img id="dp-seo-social-card-img" src="<?php echo esc_url($social_card_img); ?>" alt="<?php esc_attr_e('Social share image', 'dominopost-advanced-post-editor'); ?>" <?php echo $social_card_img ? '' : 'style="display:none"'; ?> />
                            <div class="dp-seo-social-card-empty" id="dp-seo-social-card-empty" <?php echo $social_card_img ? 'style="display:none"' : ''; ?>>
                                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                <span><?php esc_html_e('No image selected (uses featured image or fallback)', 'dominopost-advanced-post-editor'); ?></span>
                            </div>
                            <div class="dp-seo-social-card-badge" id="dp-seo-social-card-badge">Facebook</div>
                        </div>
                        <div class="dp-seo-social-card-content">
                            <div class="dp-seo-social-card-domain" id="dp-seo-social-card-domain"><?php echo esc_html($social_domain); ?></div>
                            <div class="dp-seo-social-card-title" id="dp-seo-social-card-title"><?php echo esc_html($social_card_title ?: __('Post Title', 'dominopost-advanced-post-editor')); ?></div>
                            <div class="dp-seo-social-card-desc" id="dp-seo-social-card-desc"><?php echo esc_html($social_card_desc); ?></div>
                        </div>
                    </div>
                </div>

                <p class="dp-seo-hint"><?php esc_html_e('Controls how this page looks when shared on Facebook, LinkedIn, X (Twitter) and messaging apps. Empty fields fall back to your SEO title, description and featured image.', 'dominopost-advanced-post-editor'); ?></p>
                <div class="dp-seo-field">
                    <label for="dp-seo-og-title"><?php esc_html_e('Social title', 'dominopost-advanced-post-editor'); ?></label>
                    <input type="text" id="dp-seo-og-title" name="dominopost_seo[og_title]" value="<?php echo esc_attr($m['og_title']); ?>" placeholder="<?php esc_attr_e('Leave empty to use SEO / post title', 'dominopost-advanced-post-editor'); ?>" />
                </div>
                <div class="dp-seo-field">
                    <label for="dp-seo-og-desc"><?php esc_html_e('Social description', 'dominopost-advanced-post-editor'); ?></label>
                    <textarea id="dp-seo-og-desc" name="dominopost_seo[og_desc]" rows="2" placeholder="<?php esc_attr_e('Leave empty to use SEO description or post excerpt', 'dominopost-advanced-post-editor'); ?>"><?php echo esc_textarea($m['og_desc']); ?></textarea>
                </div>
                <div class="dp-seo-field">
                    <label><?php esc_html_e('Social image', 'dominopost-advanced-post-editor'); ?></label>
                    <div class="dp-seo-image">
                        <img id="dp-seo-og-preview" src="<?php echo esc_url($m['og_image']); ?>" alt="" <?php echo $m['og_image'] ? '' : 'style="display:none"'; ?> />
                        <input type="hidden" id="dp-seo-og-image" name="dominopost_seo[og_image]" value="<?php echo esc_url($m['og_image']); ?>" />
                        <input type="hidden" id="dp-seo-og-image-id" name="dominopost_seo[og_image_id]" value="<?php echo esc_attr($m['og_image_id']); ?>" />
                        <button type="button" class="button" id="dp-seo-og-pick"><?php esc_html_e('Choose image', 'dominopost-advanced-post-editor'); ?></button>
                        <button type="button" class="button-link" id="dp-seo-og-remove" <?php echo $m['og_image'] ? '' : 'style="display:none"'; ?>><?php esc_html_e('Remove', 'dominopost-advanced-post-editor'); ?></button>
                    </div>
                    <p class="dp-seo-hint"><?php esc_html_e('Recommended size: 1200 × 630 px.', 'dominopost-advanced-post-editor'); ?></p>
                </div>
            </div>

            <!-- Advanced tab -->
            <div class="dp-seo-panel" data-panel="advanced">
                <div class="dp-seo-field">
                    <label><input type="checkbox" name="dominopost_seo[noindex]" value="1" <?php checked($m['noindex'], '1'); ?> /> <?php esc_html_e('Hide this page from search engines (noindex)', 'dominopost-advanced-post-editor'); ?></label>
                    <label><input type="checkbox" name="dominopost_seo[nofollow]" value="1" <?php checked($m['nofollow'], '1'); ?> /> <?php esc_html_e('Do not follow links on this page (nofollow)', 'dominopost-advanced-post-editor'); ?></label>
                    <label><input type="checkbox" name="dominopost_seo[noarchive]" value="1" <?php checked($m['noarchive'], '1'); ?> /> <?php esc_html_e('Do not show a cached copy (noarchive)', 'dominopost-advanced-post-editor'); ?></label>
                    <label><input type="checkbox" name="dominopost_seo[nosnippet]" value="1" <?php checked(isset($m['nosnippet']) ? $m['nosnippet'] : '', '1'); ?> /> <?php esc_html_e('Do not show text snippet or video preview in search results (nosnippet)', 'dominopost-advanced-post-editor'); ?></label>
                </div>
                <div class="dp-seo-field">
                    <label for="dp-seo-max-img"><?php esc_html_e('Max image preview', 'dominopost-advanced-post-editor'); ?></label>
                    <select id="dp-seo-max-img" name="dominopost_seo[max_image_preview]">
                        <option value="" <?php selected(isset($m['max_image_preview']) ? $m['max_image_preview'] : '', ''); ?>><?php esc_html_e('Standard (Search Engine Default)', 'dominopost-advanced-post-editor'); ?></option>
                        <option value="large" <?php selected(isset($m['max_image_preview']) ? $m['max_image_preview'] : '', 'large'); ?>><?php esc_html_e('Large (Recommended for Google Discover)', 'dominopost-advanced-post-editor'); ?></option>
                        <option value="standard" <?php selected(isset($m['max_image_preview']) ? $m['max_image_preview'] : '', 'standard'); ?>><?php esc_html_e('Standard Size', 'dominopost-advanced-post-editor'); ?></option>
                        <option value="none" <?php selected(isset($m['max_image_preview']) ? $m['max_image_preview'] : '', 'none'); ?>><?php esc_html_e('None (Do not show preview)', 'dominopost-advanced-post-editor'); ?></option>
                    </select>
                </div>
                <div class="dp-seo-field">
                    <label for="dp-seo-canonical"><?php esc_html_e('Canonical URL', 'dominopost-advanced-post-editor'); ?></label>
                    <input type="url" id="dp-seo-canonical" name="dominopost_seo[canonical]" value="<?php echo esc_url($m['canonical']); ?>" placeholder="<?php esc_attr_e('Leave empty to use this page’s own URL', 'dominopost-advanced-post-editor'); ?>" />
                </div>
                <div class="dp-seo-field">
                    <label for="dp-seo-bc"><?php esc_html_e('Breadcrumb title', 'dominopost-advanced-post-editor'); ?></label>
                    <input type="text" id="dp-seo-bc" name="dominopost_seo[breadcrumb_title]" value="<?php echo esc_attr($m['breadcrumb_title']); ?>" placeholder="<?php esc_attr_e('Leave empty to use the post title', 'dominopost-advanced-post-editor'); ?>" />
                </div>
                <div class="dp-seo-field">
                    <label for="dp-seo-schema"><?php esc_html_e('Schema type', 'dominopost-advanced-post-editor'); ?></label>
                    <select id="dp-seo-schema" name="dominopost_seo[schema_type]">
                        <?php
                        $types = array(
                            'default'     => __('Default (from SEO Suite settings)', 'dominopost-advanced-post-editor'),
                            'Article'     => 'Article',
                            'BlogPosting' => 'BlogPosting',
                            'NewsArticle' => 'NewsArticle',
                            'none'        => __('None (WebPage only)', 'dominopost-advanced-post-editor'),
                        );
                        $current = $m['schema_type'] !== '' ? $m['schema_type'] : 'default';
                        foreach ($types as $val => $label) {
                            echo '<option value="' . esc_attr($val) . '"' . selected($current, $val, false) . '>' . esc_html($label) . '</option>';
                        }
                        ?>
                    </select>
                </div>
            </div>

            <!-- Redirect tab -->
            <div class="dp-seo-panel" data-panel="redirect">
                <div class="dp-seo-field">
                    <label for="dp-seo-redirect-url"><?php esc_html_e('Destination URL', 'dominopost-advanced-post-editor'); ?></label>
                    <input type="url" id="dp-seo-redirect-url" name="dominopost_seo[redirect_url]" value="<?php echo esc_url(isset($m['redirect_url']) ? $m['redirect_url'] : ''); ?>" placeholder="<?php esc_attr_e('https://example.com/target-page/ or /target-slug/', 'dominopost-advanced-post-editor'); ?>" autocomplete="off" />
                    <p class="dp-seo-hint"><?php esc_html_e('When visitors or search engine crawlers access this post, automatically redirect them to this destination URL.', 'dominopost-advanced-post-editor'); ?></p>
                </div>
                <div class="dp-seo-field">
                    <label for="dp-seo-redirect-type"><?php esc_html_e('Redirection Type', 'dominopost-advanced-post-editor'); ?></label>
                    <select id="dp-seo-redirect-type" name="dominopost_seo[redirect_type]">
                        <option value="301" <?php selected(isset($m['redirect_type']) ? $m['redirect_type'] : '301', '301'); ?>><?php esc_html_e('301 Permanent Move (Recommended for SEO)', 'dominopost-advanced-post-editor'); ?></option>
                        <option value="302" <?php selected(isset($m['redirect_type']) ? $m['redirect_type'] : '', '302'); ?>><?php esc_html_e('302 Temporary Move', 'dominopost-advanced-post-editor'); ?></option>
                        <option value="307" <?php selected(isset($m['redirect_type']) ? $m['redirect_type'] : '', '307'); ?>><?php esc_html_e('307 Temporary Redirect', 'dominopost-advanced-post-editor'); ?></option>
                        <option value="410" <?php selected(isset($m['redirect_type']) ? $m['redirect_type'] : '', '410'); ?>><?php esc_html_e('410 Content Deleted', 'dominopost-advanced-post-editor'); ?></option>
                        <option value="451" <?php selected(isset($m['redirect_type']) ? $m['redirect_type'] : '', '451'); ?>><?php esc_html_e('451 Unavailable For Legal Reasons', 'dominopost-advanced-post-editor'); ?></option>
                    </select>
                    <p class="dp-seo-hint"><?php esc_html_e('Select 301 to pass search rankings and link authority to the new URL.', 'dominopost-advanced-post-editor'); ?></p>
                </div>
                <?php if (!empty($m['redirect_url'])) : ?>
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:10px 14px;margin-top:12px;">
                        <p style="margin:0;font-size:12px;color:#166534;font-weight:600;">
                            <span aria-hidden="true">⚡</span> <?php printf(esc_html__('Active Redirect (%s): Visitors to this URL will be forwarded to %s', 'dominopost-advanced-post-editor'), esc_html(isset($m['redirect_type']) ? $m['redirect_type'] : '301'), '<code>' . esc_html($m['redirect_url']) . '</code>'); ?>
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /* ---------------------------------------------------------------------
     * Saving
     * ------------------------------------------------------------------ */

    public function save_post($post_id, $post)
    {
        if (!isset($_POST[self::NONCE_FIELD])) {
            return;
        }
        $nonce = DominoPost_SEO::clean_line(wp_unslash($_POST[self::NONCE_FIELD]));
        if (!wp_verify_nonce($nonce, self::NONCE_ACTION)) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        if (!isset($_POST['dominopost_seo']) || !is_array($_POST['dominopost_seo'])) {
            return;
        }

        $in = wp_unslash($_POST['dominopost_seo']);
        self::save_meta_array($post_id, $in);
    }

    /**
     * Sanitise + persist a set of SEO meta values for a post.
     * Shared with the REST bulk editor and the importers.
     */
    public static function save_meta_array($post_id, $in)
    {
        // From now on DominoPost's own values win over anything an old SEO plugin left behind.
        update_post_meta($post_id, DominoPost_SEO_Legacy::TOUCHED_KEY, '1');

        // Enforce 1 primary keyword limit on focus_kw: if multiple comma-separated keywords provided, move remainder to secondary_keywords
        if (isset($in['focus_kw'])) {
            $raw_focus = trim((string) $in['focus_kw']);
            if (strpos($raw_focus, ',') !== false) {
                $kw_parts = array_filter(array_map('trim', explode(',', $raw_focus)));
                if (!empty($kw_parts)) {
                    $in['focus_kw'] = array_shift($kw_parts);
                    $existing_sec = isset($in['secondary_keywords']) ? trim((string) $in['secondary_keywords']) : '';
                    $sec_parts = $existing_sec !== '' ? array_filter(array_map('trim', explode(',', $existing_sec))) : array();
                    foreach ($kw_parts as $extra_kw) {
                        if (count($sec_parts) < 4 && !in_array(strtolower($extra_kw), array_map('strtolower', $sec_parts), true)) {
                            $sec_parts[] = $extra_kw;
                        }
                    }
                    $in['secondary_keywords'] = implode(', ', $sec_parts);
                }
            }
        }

        $text = array('title', 'focus_kw', 'secondary_keywords', 'max_image_preview', 'og_title', 'breadcrumb_title');
        foreach ($text as $k) {
            if (array_key_exists($k, $in)) {
                self::set_meta($post_id, $k, DominoPost_SEO::clean_line($in[$k]));
            }
        }
        foreach (array('desc', 'og_desc') as $k) {
            if (array_key_exists($k, $in)) {
                self::set_meta($post_id, $k, DominoPost_SEO::clean_line($in[$k]));
            }
        }
        foreach (array('canonical', 'og_image') as $k) {
            if (array_key_exists($k, $in)) {
                self::set_meta($post_id, $k, esc_url_raw($in[$k]));
            }
        }
        if (array_key_exists('og_image_id', $in)) {
            self::set_meta($post_id, 'og_image_id', absint($in['og_image_id']) ?: '');
        }
        if (array_key_exists('score', $in)) {
            $score = max(0, min(100, (int) $in['score']));
            self::set_meta($post_id, 'score', $in['score'] === '' ? '' : $score);
        }
        if (array_key_exists('schema_type', $in)) {
            $type = in_array($in['schema_type'], array('Article', 'BlogPosting', 'NewsArticle', 'none'), true) ? $in['schema_type'] : '';
            self::set_meta($post_id, 'schema_type', $type);
        }
        if (array_key_exists('redirect_url', $in)) {
            $r_url = trim((string) $in['redirect_url']);
            self::set_meta($post_id, 'redirect_url', $r_url !== '' ? esc_url_raw($r_url) : '');
        }
        if (array_key_exists('redirect_type', $in)) {
            $r_type = in_array((string) $in['redirect_type'], array('301', '302', '307', '410', '451'), true) ? (string) $in['redirect_type'] : '301';
            self::set_meta($post_id, 'redirect_type', $r_type);
        }
        // Checkboxes: only touched when the full form (flag "flags") was submitted
        // OR the key is explicitly present.
        foreach (array('noindex', 'nofollow', 'noarchive', 'nosnippet') as $k) {
            if (array_key_exists($k, $in)) {
                self::set_meta($post_id, $k, $in[$k] ? '1' : '');
            } elseif (!isset($in['_partial'])) {
                self::set_meta($post_id, $k, '');
            }
        }
    }

    public static function parse_multi_keywords($primary, $secondary = '', $limit = 5)
    {
        $keywords = array();
        $primary = trim((string) $primary);
        if ($primary !== '') {
            $keywords[] = $primary;
        }

        if (!empty($secondary)) {
            $parts = is_array($secondary) ? $secondary : explode(',', (string) $secondary);
            foreach ($parts as $part) {
                $trimmed = trim((string) $part);
                if ($trimmed !== '' && !in_array($trimmed, $keywords, true)) {
                    $keywords[] = $trimmed;
                    if (count($keywords) >= $limit) {
                        break;
                    }
                }
            }
        }
        return $keywords;
    }

    private static function set_meta($post_id, $key, $value)
    {
        $meta_key = '_dominopost_seo_' . $key;
        if ($value === '' || $value === null) {
            delete_post_meta($post_id, $meta_key);
        } else {
            update_post_meta($post_id, $meta_key, $value);
        }
    }

    /* ---------------------------------------------------------------------
     * Taxonomy fields
     * ------------------------------------------------------------------ */

    public function register_term_hooks()
    {
        if (!self::is_active()) {
            return;
        }
        foreach (array_keys(DominoPost_SEO::get_taxonomies()) as $tax) {
            add_action($tax . '_edit_form_fields', array($this, 'render_term_fields'), 10, 2);
            add_action('edited_' . $tax, array($this, 'save_term'));
        }
    }

    public function render_term_fields($term, $taxonomy)
    {
        wp_nonce_field('dominopost_seo_term', 'dominopost_seo_term_nonce');
        $title    = get_term_meta($term->term_id, '_dominopost_seo_title', true);
        $desc     = get_term_meta($term->term_id, '_dominopost_seo_desc', true);
        $noindex  = get_term_meta($term->term_id, '_dominopost_seo_noindex', true);
        $canon    = get_term_meta($term->term_id, '_dominopost_seo_canonical', true);
        ?>
        <tr class="form-field"><th colspan="2"><h2 style="margin:1em 0 0"><?php esc_html_e('DominoPost SEO', 'dominopost-advanced-post-editor'); ?></h2></th></tr>
        <tr class="form-field">
            <th scope="row"><label for="dp-term-seo-title"><?php esc_html_e('SEO title', 'dominopost-advanced-post-editor'); ?></label></th>
            <td><input type="text" name="dominopost_seo_term[title]" id="dp-term-seo-title" value="<?php echo esc_attr($title); ?>" />
                <p class="description"><?php esc_html_e('Variables: %term% %sitename% %sep%', 'dominopost-advanced-post-editor'); ?></p></td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="dp-term-seo-desc"><?php esc_html_e('Meta description', 'dominopost-advanced-post-editor'); ?></label></th>
            <td><textarea name="dominopost_seo_term[desc]" id="dp-term-seo-desc" rows="3"><?php echo esc_textarea($desc); ?></textarea></td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="dp-term-seo-canon"><?php esc_html_e('Canonical URL', 'dominopost-advanced-post-editor'); ?></label></th>
            <td><input type="url" name="dominopost_seo_term[canonical]" id="dp-term-seo-canon" value="<?php echo esc_url($canon); ?>" /></td>
        </tr>
        <tr class="form-field">
            <th scope="row"><?php esc_html_e('Search engines', 'dominopost-advanced-post-editor'); ?></th>
            <td><label><input type="checkbox" name="dominopost_seo_term[noindex]" value="1" <?php checked($noindex, '1'); ?> /> <?php esc_html_e('Hide this archive from search engines (noindex)', 'dominopost-advanced-post-editor'); ?></label></td>
        </tr>
        <?php
    }

    public function save_term($term_id)
    {
        if (!isset($_POST['dominopost_seo_term_nonce'])) {
            return;
        }
        $nonce = DominoPost_SEO::clean_line(wp_unslash($_POST['dominopost_seo_term_nonce']));
        if (!wp_verify_nonce($nonce, 'dominopost_seo_term') || !current_user_can('edit_term', $term_id)) {
            return;
        }
        $in = isset($_POST['dominopost_seo_term']) && is_array($_POST['dominopost_seo_term']) ? wp_unslash($_POST['dominopost_seo_term']) : array();

        update_term_meta($term_id, DominoPost_SEO_Legacy::TOUCHED_KEY, '1');

        $map = array(
            'title'     => isset($in['title']) ? DominoPost_SEO::clean_line($in['title']) : '',
            'desc'      => isset($in['desc']) ? DominoPost_SEO::clean_line($in['desc']) : '',
            'canonical' => isset($in['canonical']) ? esc_url_raw($in['canonical']) : '',
            'noindex'   => !empty($in['noindex']) ? '1' : '',
        );
        foreach ($map as $k => $v) {
            if ($v === '') {
                delete_term_meta($term_id, '_dominopost_seo_' . $k);
            } else {
                update_term_meta($term_id, '_dominopost_seo_' . $k, $v);
            }
        }
    }

    /* ---------------------------------------------------------------------
     * List table column
     * ------------------------------------------------------------------ */

    public function register_columns()
    {
        if (!self::is_active()) {
            return;
        }
        foreach (array_keys(DominoPost_SEO::get_post_types()) as $pt) {
            add_filter("manage_{$pt}_posts_columns", array($this, 'add_column'));
            add_action("manage_{$pt}_posts_custom_column", array($this, 'render_column'), 10, 2);
            add_filter("manage_edit-{$pt}_sortable_columns", array($this, 'sortable_column'));
        }
    }

    public function add_column($columns)
    {
        $columns['dominopost_seo'] = __('SEO', 'dominopost-advanced-post-editor');
        return $columns;
    }

    public function sortable_column($columns)
    {
        $columns['dominopost_seo'] = 'dominopost_seo_score';
        return $columns;
    }

    public function render_column($column, $post_id)
    {
        if ($column !== 'dominopost_seo') {
            return;
        }
        $score   = get_post_meta($post_id, '_dominopost_seo_score', true);
        $noindex = get_post_meta($post_id, '_dominopost_seo_noindex', true) === '1';

        if ($score === '' || $score === false) {
            echo '<span class="dp-seo-dot dp-seo-dot--none" title="' . esc_attr__('Not analysed yet', 'dominopost-advanced-post-editor') . '"></span>';
        } else {
            $score = (int) $score;
            $class = $score >= 70 ? 'good' : ($score >= 40 ? 'ok' : 'bad');
            echo '<span class="dp-seo-dot dp-seo-dot--' . esc_attr($class) . '" title="' . esc_attr(sprintf(__('SEO score: %d', 'dominopost-advanced-post-editor'), $score)) . '"></span> ' . esc_html($score);
        }
        if ($noindex) {
            echo ' <span class="dp-seo-badge">noindex</span>';
        }
    }

    public function sort_by_score($query)
    {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }
        if ($query->get('orderby') === 'dominopost_seo_score') {
            $query->set('meta_key', '_dominopost_seo_score');
            $query->set('orderby', 'meta_value_num');
        }
    }
}
