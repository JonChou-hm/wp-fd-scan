<?php
/**
 * Meta Box Class
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

use RuxoSEO\Security\Sanitizer;

use RuxoSEO\Generators\FAQ_Generator;
use RuxoSEO\Generators\SEO_Generator;
use RuxoSEO\API\Google_Search_Console;
use RuxoSEO\API\Bing_Webmaster;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Meta Box class
 *
 * Adds Ruxo SEO meta box to product edit screen
 */
class Meta_Box
{
    /**
     * Sanitizer instance
     *
     * @var Sanitizer
     */
    private $sanitizer;

    /**
     * SEO Generator instance
     *
     * @var SEO_Generator
     */
    private $seo;

    /**
     * FAQ Generator instance
     *
     * @var FAQ_Generator
     */
    private $faq;

    /**
     * GSC instance
     *
     * @var Google_Search_Console
     */
    private $gsc;

    /**
     * Bing instance
     *
     * @var Bing_Webmaster
     */
    private $bing;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->sanitizer = new Sanitizer();

        $this->seo = new SEO_Generator();
        $this->faq = new FAQ_Generator();
        $this->gsc = new Google_Search_Console();
        $this->bing = new Bing_Webmaster();

        add_action('add_meta_boxes', [$this, 'add_meta_box']);
        add_action('save_post', [$this, 'save_meta_box'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_meta_box_assets']);
    }

    /**
     * Enqueue meta box scripts on post edit screens only
     *
     * @param string $hook Hook suffix
     * @return void
     */
    public function enqueue_meta_box_assets($hook)
    {
        if ($hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }

        wp_enqueue_script('jquery');
        $meta_box_js = RUXOSEO_DIR . 'assets/js/admin-meta-box.js';
        wp_enqueue_script(
            'ruxoseo-meta-box',
            RUXOSEO_URL . 'assets/js/admin-meta-box.js',
            ['jquery'],
            file_exists($meta_box_js) ? filemtime($meta_box_js) : RUXOSEO_VERSION,
            true
        );

        $meta_box_css = RUXOSEO_DIR . 'assets/css/meta-box.css';
        wp_enqueue_style(
            'ruxoseo-meta-box',
            RUXOSEO_URL . 'assets/css/meta-box.css',
            [],
            file_exists($meta_box_css) ? filemtime($meta_box_css) : RUXOSEO_VERSION
        );
    }

    /**
     * Add meta box
     *
     * @return void
     */
    public function add_meta_box()
    {
        add_meta_box(
            'ruxoseo_meta_box',
            'Ruxo SEO - AI & Analytics',
            [$this, 'render_meta_box'],
            ['product', 'post', 'page', 'ruxo_location'],
            'normal',
            'high'
        );
        add_meta_box(
            'ruxoseo_location_meta_box',
            'Local SEO - Detalii Locație',
            [$this, 'render_location_meta_box'],
            'ruxo_location',
            'normal',
            'high'
        );
    }

    /**
     * Render meta box
     *
     * @param \WP_Post $post Post object
     * @return void
     */
    public function render_meta_box($post)
    {
        wp_localize_script('ruxoseo-meta-box', 'ruxoseoMetaBoxData', [
            'post_title' => get_the_title($post->ID),
            'post_id' => intval($post->ID),
            'post_type' => $post->post_type,
            'slug' => $post->post_name,
            'permalink' => get_permalink($post->ID),
            'site_host' => wp_parse_url(home_url(), PHP_URL_HOST),
            'generate_nonce' => wp_create_nonce('ruxoseo_generate'),
            'restore_nonce' => wp_create_nonce('ruxoseo_restore_revision')
        ]);

        wp_nonce_field('ruxoseo_save_meta_box', 'ruxoseo_verify_nonce');

        // Get saved values
        $seo_title = get_post_meta($post->ID, '_ruxoseo_title', true);
        $seo_desc = get_post_meta($post->ID, '_ruxoseo_desc', true);
        $focus_keyword = get_post_meta($post->ID, '_ruxoseo_focus_keyword', true);
        $faq_schema = get_post_meta($post->ID, '_ruxoseo_faq_schema', true);
        $auto_generate = get_post_meta($post->ID, '_ruxoseo_auto_generate', true);

        // Robots (noindex/nofollow/advanced)
        $robots_index    = get_post_meta($post->ID, '_ruxoseo_robots_index', true);
        $robots_follow   = get_post_meta($post->ID, '_ruxoseo_robots_follow', true);
        $robots_advanced = get_post_meta($post->ID, '_ruxoseo_robots_advanced', true);

        // Get current tags based on post type
        $taxonomy = ($post->post_type === 'product') ? 'product_tag' : 'post_tag';
        $item_tags = wp_get_post_terms($post->ID, $taxonomy, ['fields' => 'names']);
        $tags_str = !is_wp_error($item_tags) ? implode(', ', $item_tags) : '';

        // Get Stats
        $url = get_permalink($post->ID);
        $gsc_stats = $this->gsc->get_page_stats($url);
        $bing_stats = $this->bing->get_page_stats($url);

        ?>
        <div class="ruxoseo-meta-box">
            

            <div class="ruxoseo-tabs">
                <span class="ruxoseo-tab active" onclick="ruxoseoOpenMetaBoxTab(event, 'seo')">✏️ SEO Content</span>
                <span class="ruxoseo-tab" onclick="ruxoseoOpenMetaBoxTab(event, 'seo-analysis')">🎯 <?php echo esc_html__('SEO Analysis', 'ruxoseo'); ?> <span id="mseo-score-badge" style="background:#d63638;color:#fff;border-radius:10px;padding:1px 7px;font-size:11px;font-weight:700;">0</span></span>
                <span class="ruxoseo-tab" onclick="ruxoseoOpenMetaBoxTab(event, 'readability')">🔍 Lizibilitate</span>
                <span class="ruxoseo-tab" onclick="ruxoseoOpenMetaBoxTab(event, 'stats')">📊 Statistici
                    (<?php echo ($gsc_stats || $bing_stats) ? 'Live' : 'Off'; ?>)</span>
                <span class="ruxoseo-tab" onclick="ruxoseoOpenMetaBoxTab(event, 'social')">📱 Social Preview</span>
                <span class="ruxoseo-tab" onclick="ruxoseoOpenMetaBoxTab(event, 'schema-builder')">📐 Schema Builder</span>
                <span class="ruxoseo-tab" onclick="ruxoseoOpenMetaBoxTab(event, 'audit-trail')">📜 Istoric AI</span>
            </div>

            <div id="seo" class="ruxoseo-content active">

                <!-- Google Preview -->
                <div class="google-snippet-preview">
                    <div class="snippet-header">
                        <div class="snippet-favicon">
                            <?php
                            $icon_url = get_site_icon_url(32);
                            if ($icon_url) {
                                echo '<img src="' . esc_url($icon_url) . '" style="width:16px;height:16px;border-radius:0;">';
                            } else {
                                echo 'W';
                            }
                            ?>
                        </div>
                        <div>
                            <div class="snippet-site-name"><?php echo esc_html(get_bloginfo('name')); ?></div>
                            <div class="snippet-url"><?php echo esc_html($url); ?></div>
                        </div>
                    </div>
                    <div class="snippet-title" id="preview-title">
                        <?php echo esc_html($seo_title ?: get_the_title($post->ID)); ?>
                    </div>
                    <div class="snippet-desc" id="preview-desc">
                        <?php
                        $preview_desc = $seo_desc;
                        if (empty($preview_desc)) {
                            // Try to match frontend logic roughly
                            $preview_desc = wp_strip_all_tags(strip_shortcodes($post->post_excerpt ?: wp_trim_words($post->post_content, 25)));
                        }
                        echo esc_html($preview_desc);
                        ?>
                    </div>
                </div>

                <div class="ai-actions-wrapper"
                    style="background: #f0f6fc; border: 1px solid #d0d7de; border-radius: 6px; padding: 15px; margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <h4 style="margin: 0;">✨ Configurator AI Generative</h4>
                        <label>
                            <input type="checkbox" name="ruxoseo_auto_generate" id="ruxoseo_auto_generate" value="1" <?php checked($auto_generate, '1'); ?>>
                            Auto-Generare la Salvare
                        </label>
                    </div>

                    <div class="ai-options-grid"
                        style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 15px;">
                        <label><input type="checkbox" class="ai-opt" value="title" checked> SEO Title</label>
                        <label><input type="checkbox" class="ai-opt" value="desc" checked> Meta Description</label>
                        <label><input type="checkbox" class="ai-opt" value="keyword" checked> Focus Keyword</label>
                        <label><input type="checkbox" class="ai-opt" value="tags" checked> Product Tags</label>
                        <label><input type="checkbox" class="ai-opt" value="short_desc" checked> Short Description</label>
                        <label><input type="checkbox" class="ai-opt" value="long_desc" checked> Long Description
                            (Content)</label>
                        <label><input type="checkbox" class="ai-opt" value="faq" checked> FAQ Schema</label>
                    </div>

                    <div style="text-align: right;">
                        <button type="button" class="button button-primary" id="ruxoseo_generate_btn">
                            <?php echo esc_html__('🚀 Generate Selected Items', 'ruxoseo'); ?>
                        </button>
                        <span class="spinner" id="ruxoseo_spinner" style="float: none;"></span>
                    </div>
                </div>
                <hr>

                <div class="mx-field">
                    <label for="ruxoseo_title">SEO Title</label>
                    <input type="text" name="ruxoseo_title" id="ruxoseo_title" value="<?php echo esc_attr($seo_title); ?>"
                        class="widefat" placeholder="Titlu optimizat pentru Google..." onkeyup="updateGooglePreview()">
                    <p class="description"><?php echo esc_html__('The title that appears in Google results (Max 60 characters).', 'ruxoseo'); ?></p>
                </div>

                <div class="mx-field">
                    <label for="ruxoseo_desc">Meta Description</label>
                    <textarea name="ruxoseo_desc" id="ruxoseo_desc" class="widefat large-text"
                        placeholder="Attractive description..."
                        onkeyup="updateGooglePreview()"><?php echo esc_textarea($seo_desc); ?></textarea>
                    <p class="description">Descrierea de sub titlu (Max 160 caractere).</p>
                </div>

                <div class="mx-field">
                    <label for="ruxoseo_focus_keyword">Focus Keyword</label>
                    <input type="text" name="ruxoseo_focus_keyword" id="ruxoseo_focus_keyword"
                        value="<?php echo esc_attr($focus_keyword); ?>" class="widefat"
                        placeholder="Primary keyword...">
                    <p class="description"><?php echo esc_html__('The keyword being optimized for.', 'ruxoseo'); ?></p>
                    <button type="button" id="mseo-check-trend-btn" class="button button-small" style="margin-top:6px;">📈 <?php echo esc_html__('Check interest (Google Trends)', 'ruxoseo'); ?></button>
                    <div id="mseo-trend-result" style="display:none; margin-top:8px; padding:8px 12px; background:#f0f6fc; border:1px solid #d0d7de; border-radius:5px; font-size:13px;"></div>
                </div>

                <?php do_action('ruxoseo_meta_box_seo_tab_after_focus_keyword', $post->ID); ?>

                <div class="mx-field">
                    <label for="ruxoseo_tags">Product Tags (Generate w/ AI)</label>
                    <input type="text" name="ruxoseo_tags" id="ruxoseo_tags" value="<?php echo esc_attr($tags_str); ?>"
                        class="widefat" placeholder="tag1, tag2, brand...">
                    <p class="description"><?php echo esc_html__('Comma-separated tags. They will be saved as Product Tags.', 'ruxoseo'); ?></p>
                </div>

                <div class="mx-field">
                    <label for="ruxoseo_faq_schema">FAQ Schema (JSON-LD)</label>
                    <textarea name="ruxoseo_faq_schema" id="ruxoseo_faq_schema" class="widefat large-text code"
                        placeholder='{"@context": "https://schema.org", "@type": "FAQPage"...}'><?php echo esc_textarea($faq_schema); ?></textarea>
                    <p class="description"><?php echo esc_html__('Generated automatically if the AI option is active.', 'ruxoseo'); ?></p>
                </div>

                <div class="mx-field" style="border-top:1px solid #dcdcde; padding-top:15px; margin-top:5px;">
                    <label style="font-weight:600; display:block; margin-bottom:8px;">🤖 <?php echo esc_html__('Indexing & Search Engine Robots', 'ruxoseo'); ?></label>

                    <label style="display:block; margin-bottom:6px;">
                        <input type="checkbox" name="ruxoseo_robots_noindex" value="1" <?php checked($robots_index, 'noindex'); ?>>
                        <strong><?php echo esc_html__('Noindex', 'ruxoseo'); ?></strong>
                        — <?php echo esc_html__('hides this page from Google results (it will not be indexed).', 'ruxoseo'); ?>
                    </label>

                    <label style="display:block; margin-bottom:6px;">
                        <input type="checkbox" name="ruxoseo_robots_nofollow" value="1" <?php checked($robots_follow, 'nofollow'); ?>>
                        <strong><?php echo esc_html__('Nofollow', 'ruxoseo'); ?></strong>
                        — <?php echo esc_html__('tells engines not to follow the links on this page.', 'ruxoseo'); ?>
                    </label>

                    <label for="ruxoseo_robots_advanced" style="display:block; margin-top:10px; font-size:12px; color:#646970;"><?php echo esc_html__('Advanced directives (optional):', 'ruxoseo'); ?></label>
                    <select name="ruxoseo_robots_advanced" id="ruxoseo_robots_advanced" class="widefat" style="max-width:300px;">
                        <option value="none" <?php selected($robots_advanced, 'none'); ?>><?php echo esc_html__('— None —', 'ruxoseo'); ?></option>
                        <option value="noarchive" <?php selected($robots_advanced, 'noarchive'); ?>>noarchive (<?php echo esc_html__('no cached version', 'ruxoseo'); ?>)</option>
                        <option value="nosnippet" <?php selected($robots_advanced, 'nosnippet'); ?>>nosnippet (<?php echo esc_html__('no text snippet', 'ruxoseo'); ?>)</option>
                        <option value="noimageindex" <?php selected($robots_advanced, 'noimageindex'); ?>>noimageindex (<?php echo esc_html__('no image indexing', 'ruxoseo'); ?>)</option>
                    </select>
                    <p class="description"><?php echo esc_html__('By default, pages are index, follow. Check only if you want to exclude the page.', 'ruxoseo'); ?></p>
                </div>


                    </div>

                    <div id="seo-analysis" class="ruxoseo-content">
                        <div style="display:flex; align-items:center; gap:20px; margin-bottom:20px; background:#f0f6fc; border:1px solid #d0d7de; padding:15px; border-radius:6px; max-width:640px;">
                            <div id="mseo-seo-gauge" style="width:70px; height:70px; border-radius:50%; background:#d63638; color:#fff; display:flex; align-items:center; justify-content:center; font-size:22px; font-weight:bold; flex-shrink:0;">0</div>
                            <div>
                                <h4 style="margin:0; font-size:16px;"><?php echo esc_html__('Scor SEO', 'ruxoseo'); ?>: <span id="mseo-seo-label" style="font-weight:bold;">—</span></h4>
                                <p style="margin:5px 0 0 0;" class="description"><?php echo esc_html__('Real-time analysis based on the primary keyword. Fill in the Focus Keyword in the SEO Content tab.', 'ruxoseo'); ?></p>
                            </div>
                        </div>

                        <div id="mseo-analysis-no-kw" style="display:none; background:#fcf9e8; border:1px solid #f0e6a6; padding:12px 15px; border-radius:6px; max-width:640px; margin-bottom:15px;">
                            ⚠️ <?php echo esc_html__('Add a Primary Keyword (Focus Keyword) in the SEO Content tab to enable the analysis.', 'ruxoseo'); ?>
                        </div>

                        <div style="max-width:640px; margin-bottom:15px;">
                            <button type="button" id="mseo-ai-optimize-btn" class="button button-primary" style="background:#7c3aed; border-color:#6d28d9;">
                                ✨ <?php echo esc_html__('Optimize with AI', 'ruxoseo'); ?>
                            </button>
                            <span id="mseo-ai-optimize-status" style="margin-left:10px; font-size:13px;"></span>
                            <p class="description" style="margin-top:6px;"><?php echo esc_html__('The AI analyzes the red issues below and rewrites the title, meta description, and suggests content improvements.', 'ruxoseo'); ?></p>
                        </div>

                        <div id="mseo-ai-suggestions" style="display:none; max-width:640px; margin-bottom:20px; background:#faf5ff; border:1px solid #e9d5ff; border-radius:6px; padding:15px;"></div>

                        <div style="max-width:640px; margin-bottom:20px; padding-top:15px; border-top:1px solid #dcdcde;">
                            <h4 style="margin:0 0 8px 0;">⚡ <?php echo esc_html__('Core Web Vitals (Date reale utilizatori)', 'ruxoseo'); ?></h4>
                            <p class="description" style="margin-bottom:10px;"><?php echo esc_html__('Real data from your visitors (Chrome UX Report), not simulations. Requires a PageSpeed API key configured in Settings.', 'ruxoseo'); ?></p>
                            <button type="button" id="mseo-crux-btn" class="button button-small">📊 <?php echo esc_html__('Check CWV for this page', 'ruxoseo'); ?></button>
                            <div id="mseo-crux-result" style="display:none; margin-top:12px;"></div>
                        </div>

                        <div style="max-width:640px;">
                            <div class="mseo-check-group">
                                <h4 class="mseo-check-group-title">✅ <?php echo esc_html__('Basic SEO', 'ruxoseo'); ?> <span class="mseo-group-count" id="mseo-count-basic"></span></h4>
                                <ul id="mseo-checks-basic" class="mseo-check-list"></ul>
                            </div>
                            <div class="mseo-check-group">
                                <h4 class="mseo-check-group-title">➕ <?php echo esc_html__('Suplimentar', 'ruxoseo'); ?> <span class="mseo-group-count" id="mseo-count-extra"></span></h4>
                                <ul id="mseo-checks-extra" class="mseo-check-list"></ul>
                            </div>
                            <div class="mseo-check-group">
                                <h4 class="mseo-check-group-title">📝 <?php echo esc_html__('Lizibilitate titlu', 'ruxoseo'); ?> <span class="mseo-group-count" id="mseo-count-title"></span></h4>
                                <ul id="mseo-checks-title" class="mseo-check-list"></ul>
                            </div>
                            <div class="mseo-check-group">
                                <h4 class="mseo-check-group-title">📖 <?php echo esc_html__('Content readability', 'ruxoseo'); ?> <span class="mseo-group-count" id="mseo-count-content"></span></h4>
                                <ul id="mseo-checks-content" class="mseo-check-list"></ul>
                            </div>
                        </div>
                    </div>

                    <div id="readability" class="ruxoseo-content">
                        <div style="display:flex; align-items:center; gap:20px; margin-bottom:20px; background:#f0f6fc; border:1px solid #d0d7de; padding:15px; border-radius:6px; max-width: 600px;">
                            <div id="readability-score-gauge" style="width:70px; height:70px; border-radius:50%; background:#2da44e; color:#fff; display:flex; align-items:center; justify-content:center; font-size:24px; font-weight:bold; box-shadow:0 0 10px rgba(45,164,78,0.3);">100</div>
                            <div>
                                <h4 style="margin:0; font-size:16px;">Scor lizibilitate: <span id="readability-label" style="color:#2da44e; font-weight:bold;">Excelent</span></h4>
                                <p style="margin:5px 0 0 0;" class="description"><?php echo esc_html__('The Flesch Reading Ease score determines how easy your text is to understand for readers.', 'ruxoseo'); ?></p>
                            </div>
                        </div>
                        
                        <div id="readability-checks" style="max-width: 600px;">
                            <div id="check-flesch" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">✅</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;">Scor Flesch (Nivel de lizibilitate)</strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                            <div id="check-keyword-density" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">✅</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;">Densitate Keyword Principal</strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                            <div id="check-headings" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">✅</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;"><?php echo esc_html__('Hierarchy & Keyword in H2/H3', 'ruxoseo'); ?></strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                            <div id="check-paragraphs" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">✅</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;"><?php echo esc_html__('Paragraph & Sentence Length', 'ruxoseo'); ?></strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                            <div id="check-transitions" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">✅</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;"><?php echo esc_html__('Transition Words', 'ruxoseo'); ?></strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                            <div id="check-long-sentences" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">⏳</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;"><?php echo esc_html__('Long Sentences', 'ruxoseo'); ?></strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                            <div id="check-passive-voice" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">⏳</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;"><?php echo esc_html__('Passive Voice', 'ruxoseo'); ?></strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                            <div id="check-consecutive-sentences" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">⏳</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;"><?php echo esc_html__('Consecutive Sentences', 'ruxoseo'); ?></strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                            <div id="check-subheading-distribution" class="read-check" style="display:flex; align-items:flex-start; gap:12px;">
                                <span class="check-icon">⏳</span>
                                <div>
                                    <strong style="display:block; margin-bottom:3px;"><?php echo esc_html__('Subheading Distribution', 'ruxoseo'); ?></strong>
                                    <p class="description" style="margin:0;"></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="stats" class="ruxoseo-content">
                        <?php if ($gsc_stats): ?>
                                <div style="margin-bottom: 30px;">
                                    <h4><span class="provider-badge google-badge">Google Search Console (90 Zile)</span></h4>
                                    <div class="stats-grid">
                                        <div class="stat-card">
                                            <div class="stat-value"><?php echo number_format($gsc_stats['impressions']); ?></div>
                                            <div class="stat-label"><?php echo esc_html__('👁️ Impressions', 'ruxoseo'); ?></div>
                                        </div>
                                        <div class="stat-card">
                                            <div class="stat-value"><?php echo number_format($gsc_stats['clicks']); ?></div>
                                            <div class="stat-label">🖱️ Click-uri</div>
                                        </div>
                                        <div class="stat-card">
                                            <div class="stat-value"><?php echo esc_html($gsc_stats['ctr']); ?>%</div>
                                            <div class="stat-label">📈 CTR</div>
                                        </div>
                                        <div class="stat-card">
                                            <div class="stat-value"><?php echo esc_html($gsc_stats['position']); ?></div>
                                            <div class="stat-label"><?php echo esc_html__('📍 Position', 'ruxoseo'); ?></div>
                                        </div>
                                    </div>

                                    <?php if (!empty($gsc_stats['queries'])): ?>
                                            <details>
                                                <summary><strong><?php echo esc_html__('🔍 See Top 10 Searches', 'ruxoseo'); ?></strong></summary>
                                                <table class="widefat striped" style="margin-top:10px;">
                                                    <thead>
                                                        <tr>
                                                            <th>Query</th>
                                                            <th>Click-uri</th>
                                                            <th><?php echo esc_html__('Impressions', 'ruxoseo'); ?></th>
                                                            <th>Poz.</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($gsc_stats['queries'] as $q): ?>
                                                                <tr>
                                                                    <td><?php echo esc_html($q['term']); ?></td>
                                                                    <td><?php echo esc_html($q['clicks']); ?></td>
                                                                    <td><?php echo esc_html($q['impressions']); ?></td>
                                                                    <td><?php echo esc_html($q['position']); ?></td>
                                                                </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </details>
                                    <?php endif; ?>
                                </div>
                        <?php else: ?>
                                <div class="notice notice-warning inline">
                                    <p><?php echo esc_html__('No Google Search Console data.', 'ruxoseo'); ?> <a href="admin.php?page=ruxoseo-settings"
                                            target="_blank"><?php echo esc_html__('Check the connection', 'ruxoseo'); ?></a> <?php echo esc_html__('or wait for indexing.', 'ruxoseo'); ?></p>
                                </div>
                        <?php endif; ?>

                        <?php if ($bing_stats): ?>
                                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px dashed #ccc;">
                                    <h4><span class="provider-badge bing-badge">Bing Webmaster Tools</span></h4>
                                    <div class="stats-grid">
                                        <div class="stat-card">
                                            <div class="stat-value"><?php echo number_format($bing_stats['impressions']); ?></div>
                                            <div class="stat-label"><?php echo esc_html__('👁️ Impressions', 'ruxoseo'); ?></div>
                                        </div>
                                        <div class="stat-card">
                                            <div class="stat-value"><?php echo number_format($bing_stats['clicks']); ?></div>
                                            <div class="stat-label">🖱️ Click-uri</div>
                                        </div>
                                        <div class="stat-card">
                                            <div class="stat-value"><?php echo esc_html($bing_stats['ctr']); ?>%</div>
                                            <div class="stat-label">📈 CTR</div>
                                        </div>
                                        <div class="stat-card">
                                            <div class="stat-value"><?php echo esc_html($bing_stats['position']); ?></div>
                                            <div class="stat-label"><?php echo esc_html__('📍 Position', 'ruxoseo'); ?></div>
                                        </div>
                                    </div>
                                </div>
                        <?php else: ?>
                                <div class="notice notice-info inline" style="margin-top:20px;">
                                    <p><?php echo esc_html__('No Bing data.', 'ruxoseo'); ?> <a href="admin.php?page=ruxoseo-settings" target="_blank"><?php echo esc_html__('Add API Key', 'ruxoseo'); ?></a> în
                                        Setări pentru statistici.</p>
                                </div>
                        <?php endif; ?>
                    </div>

                    <div id="social" class="ruxoseo-content">
                        <?php
                        $og_title = get_post_meta($post->ID, '_ruxoseo_og_title', true) ?: get_the_title($post->ID);
                        $og_desc = get_post_meta($post->ID, '_ruxoseo_og_desc', true) ?: $seo_desc;
                        $og_image = get_post_meta($post->ID, '_ruxoseo_og_image', true);
                        if (empty($og_image) && has_post_thumbnail($post->ID)) {
                            $og_image = get_the_post_thumbnail_url($post->ID, 'large');
                        }
                        $tw_title = get_post_meta($post->ID, '_ruxoseo_twitter_title', true) ?: $og_title;
                        $tw_desc = get_post_meta($post->ID, '_ruxoseo_twitter_desc', true) ?: $og_desc;
                        $tw_image = get_post_meta($post->ID, '_ruxoseo_twitter_image', true) ?: $og_image;
                        $tw_card = get_post_meta($post->ID, '_ruxoseo_twitter_card', true) ?: 'summary_large_image';
                        ?>
                        <div class="ruxoseo-subtabs" style="margin-bottom: 15px; border-bottom: 1px dashed #ccc; padding-bottom: 10px;">
                            <span class="ruxoseo-subtab active" onclick="ruxoseoOpenMetaBoxSubTab(event, 'fb-tab')">🌐 Facebook (Open Graph)</span>
                            <span class="ruxoseo-subtab" onclick="ruxoseoOpenMetaBoxSubTab(event, 'tw-tab')">🐦 Twitter Card</span>
                        </div>

                        <!-- Facebook Subtab -->
                        <div id="fb-tab" class="ruxoseo-subcontent active">
                            <p><?php echo esc_html__('How the link will look when shared on Facebook, LinkedIn, or WhatsApp.', 'ruxoseo'); ?></p>

                            <div class="mx-field">
                                <label>Facebook Title</label>
                                <input type="text" name="ruxoseo_og_title" id="ruxoseo_og_title" class="large-text widefat" value="<?php echo esc_attr($og_title); ?>"
                                    onkeyup="updatePreview()">
                            </div>

                            <div class="mx-field">
                                <label>Facebook Description</label>
                                <textarea name="ruxoseo_og_desc" id="ruxoseo_og_desc" class="large-text widefat" style="height: 80px;"
                                    onkeyup="updatePreview()"><?php echo esc_textarea($og_desc); ?></textarea>
                            </div>

                            <div class="mx-field">
                                <label>Facebook Image URL</label>
                                <input type="text" name="ruxoseo_og_image" id="ruxoseo_og_image" class="large-text widefat"
                                    value="<?php echo esc_attr($og_image); ?>" onkeyup="updatePreview()">
                                <p class="description">Paste URL imagine (recomandat: 1200x630px).</p>
                            </div>

                            <h3>Anteprevizualizare (Facebook)</h3>
                            <div class="fb-preview">
                                <div class="fb-img" id="prev-img" style="background-image: url('<?php echo esc_url($og_image); ?>');">
                                </div>
                                <div class="fb-content">
                                    <div class="fb-domain"><?php echo esc_html(strtoupper(wp_parse_url(home_url(), PHP_URL_HOST))); ?>
                                    </div>
                                    <div class="fb-title" id="prev-title"><?php echo esc_html($og_title); ?></div>
                                    <div class="fb-desc" id="prev-desc"><?php echo esc_html($og_desc); ?></div>
                                </div>
                            </div>
                        </div>

                        <!-- Twitter Subtab -->
                        <div id="tw-tab" class="ruxoseo-subcontent">
                            <p><?php echo esc_html__('How the link will look when shared on Twitter/X.', 'ruxoseo'); ?></p>

                            <div class="mx-field">
                                <label>Twitter Card Type</label>
                                <select name="ruxoseo_twitter_card" id="ruxoseo_twitter_card" class="widefat" onchange="updatePreview()">
                                    <option value="summary_large_image" <?php selected($tw_card, 'summary_large_image'); ?>>Summary Card with Large Image (Implicit)</option>
                                    <option value="summary" <?php selected($tw_card, 'summary'); ?>><?php echo esc_html__('Summary Card (Small)', 'ruxoseo'); ?></option>
                                </select>
                            </div>

                            <div class="mx-field">
                                <label>Twitter Title</label>
                                <input type="text" name="ruxoseo_twitter_title" id="ruxoseo_twitter_title" class="large-text widefat" value="<?php echo esc_attr($tw_title); ?>"
                                    onkeyup="updatePreview()">
                            </div>

                            <div class="mx-field">
                                <label>Twitter Description</label>
                                <textarea name="ruxoseo_twitter_desc" id="ruxoseo_twitter_desc" class="large-text widefat" style="height: 80px;"
                                    onkeyup="updatePreview()"><?php echo esc_textarea($tw_desc); ?></textarea>
                            </div>

                            <div class="mx-field">
                                <label>Twitter Image URL</label>
                                <input type="text" name="ruxoseo_twitter_image" id="ruxoseo_twitter_image" class="large-text widefat"
                                    value="<?php echo esc_attr($tw_image); ?>" onkeyup="updatePreview()">
                                <p class="description">Paste URL imagine.</p>
                            </div>

                            <h3>Anteprevizualizare (Twitter)</h3>
                            <div class="tw-preview clearfix" id="tw-preview-container">
                                <div class="tw-img-large" id="tw-img-lg" style="background-image: url('<?php echo esc_url($tw_image); ?>');"></div>
                                <div class="tw-img-summary" id="tw-img-sm" style="background-image: url('<?php echo esc_url($tw_image); ?>');"></div>
                                <div class="tw-content">
                                    <div class="tw-domain"><?php echo esc_html(strtolower(wp_parse_url(home_url(), PHP_URL_HOST))); ?></div>
                                    <div class="tw-title" id="prev-tw-title"><?php echo esc_html($tw_title); ?></div>
                                    <div class="tw-desc" id="prev-tw-desc"><?php echo esc_html($tw_desc); ?></div>
                                </div>
                            </div>
                        </div>


                    </div>

                    <div id="schema-builder" class="ruxoseo-content">
                        <?php
                        $custom_schemas = get_post_meta($post->ID, '_ruxoseo_custom_schemas', true);
                        ?>
                        <p><?php echo esc_html__('Build custom Schema.org structured schemas for this page. Select the type and fill in the fields.', 'ruxoseo'); ?></p>
                        
                        <div class="schema-selector-wrapper" style="margin-bottom:15px;">
                            <label style="font-weight:bold; display:block; margin-bottom:5px;"><?php echo esc_html__('Choose the Schema Type:', 'ruxoseo'); ?></label>
                            <select id="ruxoseo_schema_type_select" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;">
                                <option value="none"><?php echo esc_html__('-- Select schema type --', 'ruxoseo'); ?></option>
                                <option value="Article">Article (Articol)</option>
                                <option value="LocalBusiness"><?php echo esc_html__('Local Business (Location/Business)', 'ruxoseo'); ?></option>
                                <option value="Product">Product (Produs)</option>
                                <option value="Recipe"><?php echo esc_html__('Recipe (Culinary Recipe)', 'ruxoseo'); ?></option>
                                <option value="Event">Event (Eveniment)</option>
                                <option value="Custom">Custom JSON-LD (Cod personalizat)</option>
                            </select>
                        </div>

                        <!-- Fields Containers -->
                        <div id="schema_fields_container" style="background:#f8f9fa; border:1px solid #e2e4e7; border-radius:6px; padding:15px; margin-bottom:15px; display:none;">
                            
                            <!-- Article fields -->
                            <div class="schema-type-fields" id="fields_Article" style="display:none;">
                                <div class="mx-field"><label>Headline / Titlu Articol</label><input type="text" class="sch-input" data-key="headline" value=""></div>
                                <div class="mx-field"><label>Nume Autor</label><input type="text" class="sch-input" data-key="author" value=""></div>
                                <div class="mx-field"><label>Nume Publicator</label><input type="text" class="sch-input" data-key="publisher" value=""></div>
                                <div class="mx-field"><label>URL Logo Publicator</label><input type="text" class="sch-input" data-key="logo" value=""></div>
                            </div>

                            <!-- LocalBusiness fields -->
                            <div class="schema-type-fields" id="fields_LocalBusiness" style="display:none;">
                                <div class="mx-field"><label>Nume Afacere</label><input type="text" class="sch-input" data-key="name" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Full address', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="address" value=""></div>
                                <div class="mx-field"><label>Telefon</label><input type="text" class="sch-input" data-key="telephone" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Price Range', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="priceRange" value=""></div>
                                <div class="mx-field"><label>URL Imagine Logo/Sediu</label><input type="text" class="sch-input" data-key="image" value=""></div>
                            </div>

                            <!-- Product fields -->
                            <div class="schema-type-fields" id="fields_Product" style="display:none;">
                                <div class="mx-field"><label>Nume Produs</label><input type="text" class="sch-input" data-key="name" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Price', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="price" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Currency (E.g.: RON, EUR)', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="priceCurrency" value=""></div>
                                <div class="mx-field"><label>Disponibilitate</label>
                                    <select class="sch-input" data-key="availability">
                                        <option value="https://schema.org/InStock"><?php echo esc_html__('In Stock', 'ruxoseo'); ?></option>
                                        <option value="https://schema.org/OutOfStock">Out of Stock (Stoc Epuizat)</option>
                                    </select>
                                </div>
                                <div class="mx-field"><label>Brand</label><input type="text" class="sch-input" data-key="brand" value=""></div>
                            </div>

                            <!-- Recipe fields -->
                            <div class="schema-type-fields" id="fields_Recipe" style="display:none;">
                                <div class="mx-field"><label><?php echo esc_html__('Recipe Name', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="name" value=""></div>
                                <div class="mx-field"><label>Descriere</label><textarea class="sch-input widefat" data-key="description" style="height:60px;"></textarea></div>
                                <div class="mx-field"><label>Timp Preparare (Ex: PT15M)</label><input type="text" class="sch-input" data-key="prepTime" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Cooking Time (E.g.: PT30M)', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="cookTime" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Ingredients (comma-separated)', 'ruxoseo'); ?></label><textarea class="sch-input widefat" data-key="recipeIngredient" style="height:60px;"></textarea></div>
                            </div>

                            <!-- Event fields -->
                            <div class="schema-type-fields" id="fields_Event" style="display:none;">
                                <div class="mx-field"><label>Nume Eveniment</label><input type="text" class="sch-input" data-key="name" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Start Date (E.g.: 2026-07-20T19:00)', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="startDate" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('End Date (E.g.: 2026-07-20T22:00)', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="endDate" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Event Location Name', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="locationName" value=""></div>
                                <div class="mx-field"><label><?php echo esc_html__('Event Location Address', 'ruxoseo'); ?></label><input type="text" class="sch-input" data-key="locationAddress" value=""></div>
                            </div>

                            <!-- Custom Raw fields -->
                            <div class="schema-type-fields" id="fields_Custom" style="display:none;">
                                <div class="mx-field">
                                    <label>Cod JSON-LD personalizat</label>
                                    <textarea id="ruxoseo_custom_raw_json" class="widefat code" style="height:150px;" placeholder='{"@context": "https://schema.org", "@type": "Book", ...}'></textarea>
                                    <p class="description">Scrie codul JSON-LD brut, inclusiv contextul.</p>
                                </div>
                            </div>

                        </div>

                        <!-- Hidden inputs to serialize JSON -->
                        <textarea name="ruxoseo_custom_schemas" id="ruxoseo_custom_schemas_hidden" style="display:none;"><?php echo esc_textarea($custom_schemas); ?></textarea>
                        
                        <div style="background:#e7f5ec; border:1px solid #b2dbbe; padding:10px; border-radius:4px; font-family:monospace; font-size:12px; margin-bottom:10px;">
                            <strong>JSON-LD Generat:</strong>
                            <pre id="ruxoseo_generated_json_preview" style="margin:5px 0 0 0; overflow-x:auto; white-space:pre-wrap; max-height:150px;">{}</pre>
                        </div>


                    </div>

                    <div id="audit-trail" class="ruxoseo-content">
                        <p><?php echo esc_html__('Here you can view and restore previous versions of the metadata saved or generated by AI for this post.', 'ruxoseo'); ?></p>
                        <div id="ruxoseo-revisions-list" style="margin-top: 15px; max-width: 750px;">
                            <table class="widefat striped">
                                <thead>
                                    <tr>
                                        <th style="padding: 10px;"><?php echo esc_html__('Date / Time', 'ruxoseo'); ?></th>
                                        <th style="padding: 10px;">Utilizator</th>
                                        <th style="padding: 10px;"><?php echo esc_html__('Modified Fields', 'ruxoseo'); ?></th>
                                        <th style="padding: 10px;"><?php echo esc_html__('Action', 'ruxoseo'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $revisions = get_post_meta($post->ID, '_ruxoseo_revision_history', true);
                                    if (empty($revisions) || !is_array($revisions)):
                                    ?>
                                        <tr>
                                            <td colspan="4" style="text-align:center; padding: 15px;"><?php echo esc_html__('No revisions saved in history.', 'ruxoseo'); ?></td>
                                        </tr>
                                    <?php
                                    else:
                                        // Show revisions in reverse chronological order
                                        foreach (array_reverse($revisions, true) as $idx => $rev):
                                            $date = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $rev['timestamp']);
                                            $fields_changed = array_keys($rev['changes']);
                                            $fields_str = implode(', ', array_map(function($f) {
                                                return str_replace('_ruxoseo_', '', $f);
                                            }, $fields_changed));
                                    ?>
                                        <tr>
                                            <td style="padding: 10px;"><strong><?php echo esc_html($date); ?></strong></td>
                                            <td style="padding: 10px;"><?php echo esc_html($rev['user']); ?></td>
                                            <td style="padding: 10px;"><code style="font-size:11px;"><?php echo esc_html($fields_str); ?></code></td>
                                            <td style="padding: 10px;">
                                                <button type="button" class="button button-small ruxoseo-restore-btn" data-index="<?php echo intval($idx); ?>">
                                                    ↩️ Restaurează
                                                </button>
                                            </td>
                                        </tr>
                                    <?php
                                        endforeach;
                                    endif;
                                    ?>
                                </tbody>
                            </table>
                        </div>
                </div>
                <?php
    }

    /**
     * Save meta box data
     *
     * @param int $post_id Post ID
     * @param \WP_Post $post Post object
     * @return void
     */
    public function save_meta_box($post_id, $post)
    {
        // Check supported types
        if (!in_array($post->post_type, ['product', 'post', 'page', 'ruxo_location'])) {
            return;
        }

        // Check nonce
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

        // Check autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Check permissions
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Record revision history before applying updates
        $this->record_revision($post_id);

        // Save auto-generate setting
        $auto_generate = isset($_POST['ruxoseo_auto_generate']) ? '1' : '0';
        update_post_meta($post_id, '_ruxoseo_auto_generate', $auto_generate);

        // Save SEO title
        if (isset($_POST['ruxoseo_title'])) {
            $title = sanitize_text_field(wp_unslash($_POST['ruxoseo_title']));
            update_post_meta($post_id, '_ruxoseo_title', $title);
        }

        // Save SEO description
        if (isset($_POST['ruxoseo_desc'])) {
            $description = sanitize_textarea_field(wp_unslash($_POST['ruxoseo_desc']));
            update_post_meta($post_id, '_ruxoseo_desc', $description);
        }

        // Save Focus Keyword
        if (isset($_POST['ruxoseo_focus_keyword'])) {
            $keyword = sanitize_text_field(wp_unslash($_POST['ruxoseo_focus_keyword']));
            update_post_meta($post_id, '_ruxoseo_focus_keyword', $keyword);
        }

        // Save Tags
        if (isset($_POST['ruxoseo_tags'])) {
            $tags_input = sanitize_text_field(wp_unslash($_POST['ruxoseo_tags']));
            $tags_array = array_map('trim', explode(',', $tags_input));

            $taxonomy = ($post->post_type === 'product') ? 'product_tag' : 'post_tag';
            // Only save tags for types that support them
            if (taxonomy_exists($taxonomy)) {
                wp_set_object_terms($post_id, $tags_array, $taxonomy, false);
            }
        }

        // Save FAQ schema
        if (isset($_POST['ruxoseo_faq_schema'])) {
            $faq = sanitize_textarea_field(wp_unslash($_POST['ruxoseo_faq_schema']));
            update_post_meta($post_id, '_ruxoseo_faq_schema', $faq);
        }

        // Save Robots (noindex/nofollow/advanced)
        // Checkbox-urile: prezente = valoarea restrictivă, absente = default (index/follow)
        $robots_index = isset($_POST['ruxoseo_robots_noindex']) ? 'noindex' : 'index';
        update_post_meta($post_id, '_ruxoseo_robots_index', $robots_index);

        $robots_follow = isset($_POST['ruxoseo_robots_nofollow']) ? 'nofollow' : 'follow';
        update_post_meta($post_id, '_ruxoseo_robots_follow', $robots_follow);

        if (isset($_POST['ruxoseo_robots_advanced'])) {
            $adv = sanitize_text_field(wp_unslash($_POST['ruxoseo_robots_advanced']));
            $allowed_adv = ['none', 'noarchive', 'nosnippet', 'noimageindex'];
            if (!in_array($adv, $allowed_adv, true)) {
                $adv = 'none';
            }
            update_post_meta($post_id, '_ruxoseo_robots_advanced', $adv);
        }

        // Save Custom Schema Builder
        if (isset($_POST['ruxoseo_custom_schemas'])) {
            $raw_schemas = sanitize_textarea_field(wp_unslash($_POST['ruxoseo_custom_schemas']));
            // Validate: must be well-formed JSON before we store it.
            $decoded = json_decode($raw_schemas, true);
            if (is_array($decoded)) {
                // Re-encode from the decoded structure to strip anything unexpected,
                // then store a clean, canonical JSON string.
                $clean = wp_json_encode($decoded);
                if ($clean !== false) {
                    update_post_meta($post_id, '_ruxoseo_custom_schemas', wp_slash($clean));
                }
            } elseif ($raw_schemas === '' || $raw_schemas === '[]') {
                // Allow clearing the field.
                delete_post_meta($post_id, '_ruxoseo_custom_schemas');
            }
        }

        // Save Social Meta
        if (isset($_POST['ruxoseo_og_title'])) {
            $og_title = sanitize_text_field(wp_unslash($_POST['ruxoseo_og_title']));
            update_post_meta($post_id, '_ruxoseo_og_title', $og_title);
        }
        if (isset($_POST['ruxoseo_og_desc'])) {
            $og_desc = sanitize_textarea_field(wp_unslash($_POST['ruxoseo_og_desc']));
            update_post_meta($post_id, '_ruxoseo_og_desc', $og_desc);
        }
        if (isset($_POST['ruxoseo_og_image'])) {
            $og_image = esc_url_raw(wp_unslash($_POST['ruxoseo_og_image']));
            update_post_meta($post_id, '_ruxoseo_og_image', $og_image);
        }

        // Save Twitter Card Meta
        if (isset($_POST['ruxoseo_twitter_title'])) {
            $tw_title = sanitize_text_field(wp_unslash($_POST['ruxoseo_twitter_title']));
            update_post_meta($post_id, '_ruxoseo_twitter_title', $tw_title);
        }
        if (isset($_POST['ruxoseo_twitter_desc'])) {
            $tw_desc = sanitize_textarea_field(wp_unslash($_POST['ruxoseo_twitter_desc']));
            update_post_meta($post_id, '_ruxoseo_twitter_desc', $tw_desc);
        }
        if (isset($_POST['ruxoseo_twitter_image'])) {
            $tw_image = esc_url_raw(wp_unslash($_POST['ruxoseo_twitter_image']));
            update_post_meta($post_id, '_ruxoseo_twitter_image', $tw_image);
        }
        if (isset($_POST['ruxoseo_twitter_card'])) {
            $tw_card = sanitize_text_field(wp_unslash($_POST['ruxoseo_twitter_card']));
            update_post_meta($post_id, '_ruxoseo_twitter_card', $tw_card);
        }

        // Save ruxo_location fields
        if ('ruxo_location' === $post->post_type) {
            $location_fields = [
                'ruxoseo_local_address'      => '_ruxoseo_local_address',
                'ruxoseo_local_city'         => '_ruxoseo_local_city',
                'ruxoseo_local_postal_code'  => '_ruxoseo_local_postal_code',
                'ruxoseo_local_phone'        => '_ruxoseo_local_phone',
                'ruxoseo_local_opening_hours'=> '_ruxoseo_local_opening_hours',
                'ruxoseo_local_price_range'  => '_ruxoseo_local_price_range',
                'ruxoseo_local_logo'         => '_ruxoseo_local_logo',
                'ruxoseo_local_latitude'     => '_ruxoseo_local_latitude',
                'ruxoseo_local_longitude'    => '_ruxoseo_local_longitude',
            ];

            foreach ($location_fields as $post_key => $meta_key) {
                if (isset($_POST[$post_key])) {
                    $val = sanitize_text_field(wp_unslash($_POST[$post_key]));
                    if ($post_key === 'ruxoseo_local_logo') {
                        $val = esc_url_raw($val);
                    }
                    update_post_meta($post_id, $meta_key, $val);
                }
            }
        }

        // Auto-generate if enabled
        if ($auto_generate === '1' && empty($_POST['ruxoseo_title'])) {
            $this->auto_generate_content($post_id);
        }
    }

    /**
     * Record a revision of SEO metadata
     *
     * @param int $post_id Post ID
     * @return void
     */
    private function record_revision($post_id)
    {
        // Fields we want to track
        $fields = [
            '_ruxoseo_title',
            '_ruxoseo_desc',
            '_ruxoseo_focus_keyword',
            '_ruxoseo_og_title',
            '_ruxoseo_og_desc',
            '_ruxoseo_og_image',
            '_ruxoseo_twitter_title',
            '_ruxoseo_twitter_desc',
            '_ruxoseo_twitter_image',
            '_ruxoseo_twitter_card'
        ];

        $current_values = [];
        $has_values = false;
        foreach ($fields as $field) {
            $val = get_post_meta($post_id, $field, true);
            if ($val !== '') {
                $current_values[$field] = $val;
                $has_values = true;
            }
        }

        if (!$has_values) {
            return; // Nothing to back up
        }

        $revisions = get_post_meta($post_id, '_ruxoseo_revision_history', true);
        if (!is_array($revisions)) {
            $revisions = [];
        }

        // Get current user name
        $user = wp_get_current_user();
        $username = ($user && $user->ID) ? $user->display_name : 'Sistem AI';

        // Add new revision
        $revisions[] = [
            'timestamp' => time(),
            'user' => $username,
            'changes' => $current_values
        ];

        // Keep last 5 revisions
        if (count($revisions) > 5) {
            $revisions = array_slice($revisions, -5);
        }

        update_post_meta($post_id, '_ruxoseo_revision_history', $revisions);
    }

    /**
     * Auto-generate content
     *
     * @param int $product_id Product ID
     * @return void
     */
    private function auto_generate_content($product_id)
    {
        // This will be called by AJAX handlers
        // For now, just a placeholder
    }

    /**
     * Render Location Meta Box
     */
    public function render_location_meta_box($post)
    {
        wp_nonce_field('ruxoseo_save_location_meta_box', 'ruxoseo_verify_location_nonce');

        $addr = get_post_meta($post->ID, '_ruxoseo_local_address', true);
        $city = get_post_meta($post->ID, '_ruxoseo_local_city', true);
        $postal = get_post_meta($post->ID, '_ruxoseo_local_postal_code', true);
        $phone = get_post_meta($post->ID, '_ruxoseo_local_phone', true);
        $hours = get_post_meta($post->ID, '_ruxoseo_local_opening_hours', true);
        $price = get_post_meta($post->ID, '_ruxoseo_local_price_range', true);
        $logo = get_post_meta($post->ID, '_ruxoseo_local_logo', true);
        $lat = get_post_meta($post->ID, '_ruxoseo_local_latitude', true);
        $lng = get_post_meta($post->ID, '_ruxoseo_local_longitude', true);
        ?>
        <div class="ruxoseo-location-meta-container" style="padding:10px; font-family: sans-serif;">
            
            <div class="mx-loc-grid">
                <div class="mx-loc-field">
                    <label><?php echo esc_html__('📍 Address', 'ruxoseo'); ?></label>
                    <input type="text" name="ruxoseo_local_address" value="<?php echo esc_attr($addr); ?>" placeholder="Ex: Str. SEO, Nr. 1">
                </div>
                <div class="mx-loc-field">
                    <label><?php echo esc_html__('🏙️ City', 'ruxoseo'); ?></label>
                    <input type="text" name="ruxoseo_local_city" value="<?php echo esc_attr($city); ?>" placeholder="Ex: București">
                </div>
                <div class="mx-loc-field">
                    <label><?php echo esc_html__('📮 Postal Code', 'ruxoseo'); ?></label>
                    <input type="text" name="ruxoseo_local_postal_code" value="<?php echo esc_attr($postal); ?>" placeholder="Ex: 010101">
                </div>
                <div class="mx-loc-field">
                    <label>📞 Telefon</label>
                    <input type="text" name="ruxoseo_local_phone" value="<?php echo esc_attr($phone); ?>" placeholder="Ex: +40722222222">
                </div>
                <div class="mx-loc-field">
                    <label>🕒 Program Lucru</label>
                    <input type="text" name="ruxoseo_local_opening_hours" value="<?php echo esc_attr($hours); ?>" placeholder="Ex: Mo-Fr 09:00-18:00">
                </div>
                <div class="mx-loc-field">
                    <label><?php echo esc_html__('💰 Price Range', 'ruxoseo'); ?></label>
                    <input type="text" name="ruxoseo_local_price_range" value="<?php echo esc_attr($price); ?>" placeholder="Ex: $$">
                </div>
                <div class="mx-loc-field">
                    <label>🖼️ URL Logo Personalizat</label>
                    <input type="text" name="ruxoseo_local_logo" value="<?php echo esc_attr($logo); ?>" placeholder="<?php echo esc_attr__('Full URL to your logo image', 'ruxoseo'); ?>">
                </div>
                <div class="mx-loc-field" style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label>🌐 Latitudine</label>
                        <input type="text" name="ruxoseo_local_latitude" value="<?php echo esc_attr($lat); ?>" placeholder="Ex: 44.4323">
                    </div>
                    <div>
                        <label>🌐 Longitudine</label>
                        <input type="text" name="ruxoseo_local_longitude" value="<?php echo esc_attr($lng); ?>" placeholder="Ex: 26.1063">
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}
