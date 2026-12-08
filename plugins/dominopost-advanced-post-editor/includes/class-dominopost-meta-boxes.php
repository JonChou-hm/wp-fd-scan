<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}


class DominoPost_Meta_Boxes
{

    public function __construct()
    {
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post', array($this, 'save_meta_boxes'));
    }

    public function add_meta_boxes($post_type)
    {
        $allowed_post_types = array('post', 'page');

        if (!in_array($post_type, $allowed_post_types)) {
            return;
        }

        add_meta_box(
            'dominopost_content_analyzer',
            __('DominoPost Content Analysis', 'dominopost-advanced-post-editor'),
            array($this, 'render_content_analyzer_meta_box'),
            $post_type,
            'side',
            'default'
        );
    }

    public function render_meta_box($post)
    {
        wp_nonce_field('dominopost_meta_box', 'dominopost_meta_box_nonce');

        $toc_style = get_post_meta($post->ID, '_dominopost_toc_style', true);

        ?>
        <p>
            <strong><?php echo esc_html__('Table of Contents Style', 'dominopost-advanced-post-editor'); ?></strong><br>
            <select name="dominopost_toc_style" id="dominopost_toc_style" style="width:100%;">
                <option value="bullets" <?php selected($toc_style, 'bullets'); ?>>
                    <?php echo esc_html__('Bullets', 'dominopost-advanced-post-editor'); ?>
                </option>
                <option value="numbered" <?php selected($toc_style, 'numbered'); ?>>
                    <?php echo esc_html__('Numbered', 'dominopost-advanced-post-editor'); ?>
                </option>
                <option value="collapsible" <?php selected($toc_style, 'collapsible'); ?>>
                    <?php echo esc_html__('Collapsible', 'dominopost-advanced-post-editor'); ?>
                </option>
            </select>
        </p>
        <?php
    }

    public function render_content_analyzer_meta_box($post)
    {
        $analyzer = new DominoPost_Content_Analyzer();
        $stats = $analyzer->get_content_stats($post->post_content);

        $words = isset($stats['word_count']) ? $stats['word_count'] : 0;
        $chars = isset($stats['character_count']) ? $stats['character_count'] : 0;
        $time = isset($stats['reading_time']) ? $stats['reading_time'] : '0 min';
        $readability = isset($stats['readability']) ? $stats['readability'] : array('score' => 0, 'level' => 'N/A', 'grade' => 'N/A');
        $keywords = isset($stats['keyword_density']) ? $stats['keyword_density'] : array();

        ?>
        <div class="dp-analyzer-container">
            <!-- Summary Stats -->
            <div class="dp-analyzer-stats-grid">
                <div class="dp-analyzer-stat-card">
                    <span class="dashicons dashicons-editor-paragraph dp-stat-icon-purple"></span>
                    <span class="dp-analyzer-stat-label"><?php esc_html_e('Words', 'dominopost-advanced-post-editor'); ?></span>
                    <span id="dp-stat-words" class="dp-analyzer-stat-value"><?php echo esc_html($words); ?></span>
                </div>
                <div class="dp-analyzer-stat-card">
                    <span class="dashicons dashicons-editor-textcolor dp-stat-icon-blue"></span>
                    <span class="dp-analyzer-stat-label"><?php esc_html_e('Chars', 'dominopost-advanced-post-editor'); ?></span>
                    <span id="dp-stat-chars" class="dp-analyzer-stat-value"><?php echo esc_html($chars); ?></span>
                </div>
                <div class="dp-analyzer-stat-card">
                    <span class="dashicons dashicons-clock dp-stat-icon-green"></span>
                    <span class="dp-analyzer-stat-label"><?php esc_html_e('Time', 'dominopost-advanced-post-editor'); ?></span>
                    <span id="dp-stat-time" class="dp-analyzer-stat-value"><?php echo esc_html($time); ?></span>
                </div>
            </div>

            <!-- Readability Card -->
            <div class="dp-analyzer-readability-card">
                <div class="dp-analyzer-readability-header">
                    <span class="dp-analyzer-readability-title"><?php esc_html_e('Readability', 'dominopost-advanced-post-editor'); ?></span>
                    <span id="dp-readability-badge" class="dp-badge dp-badge-purple"><?php echo esc_html($readability['level']); ?></span>
                </div>
                <div class="dp-analyzer-readability-body">
                    <div class="dp-progress-circle-wrap">
                        <div class="dp-progress-circle" id="dp-readability-circle" data-value="<?php echo esc_attr($readability['score']); ?>">
                            <span id="dp-readability-score" class="dp-progress-circle-value"><?php echo esc_html($readability['score']); ?></span>
                        </div>
                    </div>
                    <div class="dp-analyzer-readability-info">
                        <span class="dp-readability-label"><?php esc_html_e('Flesch Reading Ease', 'dominopost-advanced-post-editor'); ?></span>
                        <span id="dp-readability-grade" class="dp-readability-grade"><?php echo esc_html($readability['grade']); ?></span>
                    </div>
                </div>
            </div>

            <!-- Keywords Table (Collapsed by default) -->
            <div class="dp-analyzer-keywords-wrap is-collapsed" id="dp-analyzer-keywords-wrap">
                <div class="dp-analyzer-keywords-header" id="dp-analyzer-keywords-toggle" role="button" tabindex="0" aria-expanded="false" title="<?php esc_attr_e('Click to toggle Top Keywords', 'dominopost-advanced-post-editor'); ?>">
                    <span class="dp-analyzer-keywords-title">
                        <span class="dashicons dashicons-chart-line dp-keywords-icon"></span>
                        <?php esc_html_e('TOP KEYWORDS', 'dominopost-advanced-post-editor'); ?>
                        <span class="dp-keywords-count-badge" id="dp-keywords-count-badge" style="<?php echo empty($keywords) ? 'display:none;' : ''; ?>">
                            <?php echo !empty($keywords) ? count($keywords) : 0; ?>
                        </span>
                    </span>
                    <span class="dp-analyzer-toggle-btn">
                        <span class="dp-toggle-label"><?php esc_html_e('View', 'dominopost-advanced-post-editor'); ?></span>
                        <span class="dashicons dashicons-arrow-down-alt2 dp-toggle-arrow"></span>
                    </span>
                </div>
                <div class="dp-analyzer-keywords-content" id="dp-analyzer-keywords-content" style="display: none;">
                    <table class="dp-analyzer-table">
                        <tbody id="dp-keywords-list">
                            <?php if (!empty($keywords)): ?>
                                <?php foreach ($keywords as $kw): ?>
                                    <tr>
                                        <td class="dp-keyword-text"><?php echo esc_html($kw['keyword']); ?></td>
                                        <td class="dp-keyword-count"><?php echo esc_html($kw['count']); ?>x</td>
                                        <td class="dp-keyword-density"><?php echo esc_html($kw['density']); ?>%</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr class="dp-no-keywords-row">
                                    <td colspan="3"><?php esc_html_e('No keywords found', 'dominopost-advanced-post-editor'); ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Refresh Button -->
            <button type="button" id="dp-analyzer-refresh-btn" class="button dp-analyzer-refresh-btn">
                <span class="dashicons dashicons-update dp-spin-on-loading"></span>
                <?php esc_html_e('Refresh Analysis', 'dominopost-advanced-post-editor'); ?>
            </button>
        </div>
        <?php
    }

    public function save_meta_boxes($post_id)
    {
        if (!isset($_POST['dominopost_meta_box_nonce'])) {
            return;
        }

        $nonce = sanitize_text_field(wp_unslash($_POST['dominopost_meta_box_nonce']));
        if (!wp_verify_nonce($nonce, 'dominopost_meta_box')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['dominopost_toc_style'])) {
            $style = sanitize_text_field(wp_unslash($_POST['dominopost_toc_style']));
            update_post_meta($post_id, '_dominopost_toc_style', $style);
        }
    }

    /**
     * Render Internal Link Suggestions meta box
     */
    public function render_internal_links_meta_box($post)
    {
        ?>
        <div class="dominopost-internal-links-widget">
            <p><?php echo esc_html__('Automatically add internal links to related posts.', 'dominopost-advanced-post-editor'); ?>
            </p>

            <button type="button" class="button button-primary" id="dominopost-manual-auto-link"
                style="width: 100%; margin-bottom: 10px;">
                <span class="dashicons dashicons-admin-links" style="vertical-align: middle;"></span>
                <?php echo esc_html__('Find & Add Links', 'dominopost-advanced-post-editor'); ?>
            </button>

            <div id="dominopost-auto-link-stats"
                style="padding: 10px; background: #f0f0f1; border-radius: 4px; font-size: 12px; display: none;">
                <strong><?php echo esc_html__('Last scan:', 'dominopost-advanced-post-editor'); ?></strong>
                <div id="dominopost-links-added-count" style="margin-top: 5px;"></div>
            </div>

            <p style="margin-top: 10px; font-size: 11px; color: #646970;">
                <?php echo esc_html__('This will scan your content and automatically link to related posts based on matching keywords.', 'dominopost-advanced-post-editor'); ?>
            </p>
        </div>
        <?php
    }
}
