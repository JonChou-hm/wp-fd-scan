<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class GEO_Scanner {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_menu_page'], 25);
        add_action('admin_init', [__CLASS__, 'handle_fix_submission']);
    }

    public static function handle_fix_submission() {
        if (!isset($_POST['apply_geo_fix']) || !isset($_POST['post_id']) || !isset($_POST['fix_type'])) return;
        if (!check_admin_referer('sentientai_geo_fix')) return;
        if (!current_user_can('manage_options')) return;

        $post_id = intval($_POST['post_id']);
        $fix_type = sanitize_text_field($_POST['fix_type']);

        $result = self::apply_fix($post_id, $fix_type);
        wp_safe_redirect(admin_url('admin.php?page=sentientai-tools&sub_tab=geo&scan_action=scan&post_id=' . $post_id . '&nonce=' . wp_create_nonce('sentientai_geo_scan_' . $post_id) . ($result ? '&fixed=1' : '&error=1')));
        exit;
    }

    public static function add_menu_page() {
        // Menu registration now handled by Admin_UI grouped pages
    }

    public static function render_page() {
        $action = isset($_GET['scan_action']) ? sanitize_text_field($_GET['scan_action']) : 'dashboard';
        $post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;

        if ($action === 'scan' && $post_id) {
            // Verify nonce for scan action
            $nonce_valid = false;
            if (isset($_GET['nonce'])) {
                $nonce = $_GET['nonce'];
                $nonce_valid = wp_verify_nonce($nonce, 'sentientai_geo_scan_' . $post_id) || wp_verify_nonce($nonce, 'sentientai_geo_scan');
            }
            if (!$nonce_valid) {
                wp_die(esc_html__('Security check failed.', 'sentient-ai'));
            }
            self::render_scan_result($post_id);
        } else {
            self::render_dashboard();
        }
    }

    private static function render_dashboard() {
        global $wpdb;

        $total_posts = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('post','page') AND post_status = 'publish'");
        $scanned_key = 'sentient_ai_geo_scanned';
        $last_scan = get_option('sentient_ai_geo_last_scan', '');

        $low_score_posts = $wpdb->get_results(
            "SELECT p.ID, p.post_title, p.post_type, pm.meta_value as geo_score
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = 'sentient_ai_geo_score'
             WHERE p.post_type IN ('post','page') AND p.post_status = 'publish'
             ORDER BY CAST(pm.meta_value AS UNSIGNED) ASC
             LIMIT 20"
        );

        $high_score_posts = $wpdb->get_results(
            "SELECT p.ID, p.post_title, p.post_type, pm.meta_value as geo_score
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = 'sentient_ai_geo_score'
             WHERE p.post_type IN ('post','page') AND p.post_status = 'publish' AND pm.meta_value > 0
             ORDER BY CAST(pm.meta_value AS UNSIGNED) DESC
             LIMIT 10"
        );

        $avg_score = $wpdb->get_var(
            "SELECT AVG(CAST(pm.meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = 'sentient_ai_geo_score' AND p.post_status = 'publish'"
        );

        $no_schema = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts} p
             WHERE p.post_type IN ('post','page') AND p.post_status = 'publish'
             AND p.ID NOT IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_schema_type' AND meta_value != '')"
        );

        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header" style="background:linear-gradient(135deg,#059669,#10b981);">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
                        <?php esc_html_e('GEO Scanner', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Optimize your content for AI-powered search engines (Google SGE, Perplexity, ChatGPT Search)', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px;">
                <div class="sai-card" style="text-align:center;padding:20px;">
                    <div style="font-size:32px;font-weight:700;color:#6366f1;"><?php echo intval($total_posts); ?></div>
                    <div style="font-size:13px;color:#6b7280;margin-top:4px;"><?php esc_html_e('Published Content', 'sentient-ai'); ?></div>
                </div>
                <div class="sai-card" style="text-align:center;padding:20px;">
                    <div style="font-size:32px;font-weight:700;color:<?php echo ($avg_score && $avg_score < 50) ? '#ef4444' : (($avg_score && $avg_score < 75) ? '#f59e0b' : '#10b981'); ?>;"><?php echo $avg_score ? absint(round($avg_score)) : '—'; ?></div>
                    <div style="font-size:13px;color:#6b7280;margin-top:4px;"><?php esc_html_e('Average GEO Score', 'sentient-ai'); ?></div>
                </div>
                <div class="sai-card" style="text-align:center;padding:20px;">
                    <div style="font-size:32px;font-weight:700;color:#ef4444;"><?php echo intval($no_schema); ?></div>
                    <div style="font-size:13px;color:#6b7280;margin-top:4px;"><?php esc_html_e('Missing Structured Data', 'sentient-ai'); ?></div>
                </div>
                <div class="sai-card" style="text-align:center;padding:20px;">
                    <div style="font-size:32px;font-weight:700;color:#8b5cf6;"><?php echo $last_scan ? esc_html(date_i18n('M j', strtotime($last_scan))) : '—'; ?></div>
                    <div style="font-size:13px;color:#6b7280;margin-top:4px;"><?php esc_html_e('Last Scan', 'sentient-ai'); ?></div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2 style="color:#ef4444;">⚠ <?php esc_html_e('Needs Improvement', 'sentient-ai'); ?></h2>
                            <p><?php esc_html_e('Content with lowest GEO scores — prioritize these', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body" style="padding:0;">
                        <?php if (empty($low_score_posts)) : ?>
                            <div style="padding:40px;text-align:center;color:#94a3b8;">
                                <p><?php esc_html_e('No scores yet. Click "Scan All" to analyze your content.', 'sentient-ai'); ?></p>
                            </div>
                        <?php else : ?>
                            <table style="width:100%;border-collapse:collapse;font-size:14px;">
                                <tr style="background:#f8fafc;border-bottom:1px solid #e5e7eb;">
                                    <th style="padding:10px 14px;text-align:left;"><?php esc_html_e('Content', 'sentient-ai'); ?></th>
                                    <th style="padding:10px 14px;text-align:center;width:80px;"><?php esc_html_e('Score', 'sentient-ai'); ?></th>
                                    <th style="padding:10px 14px;text-align:center;width:80px;"><?php esc_html_e('Action', 'sentient-ai'); ?></th>
                                </tr>
                                <?php foreach ($low_score_posts as $p) : ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:10px 14px;">
                                        <strong><?php echo esc_html($p->post_title); ?></strong>
                                        <span style="color:#94a3b8;font-size:12px;margin-left:6px;">(<?php echo esc_html($p->post_type); ?>)</span>
                                    </td>
                                    <td style="padding:10px 14px;text-align:center;">
                                        <?php
                                        $score = intval($p->geo_score);
                                        $color = $score < 30 ? '#ef4444' : ($score < 60 ? '#f59e0b' : '#10b981');
                                        ?>
                                        <span style="background:<?php echo esc_attr($color); ?>;color:#fff;padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600;"><?php echo absint($score) ?: '—'; ?></span>
                                    </td>
                                    <td style="padding:10px 14px;text-align:center;">
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=geo&scan_action=scan&post_id=' . $p->ID . '&nonce=' . wp_create_nonce('sentientai_geo_scan_' . $p->ID))); ?>" style="color:#6366f1;font-weight:600;font-size:13px;text-decoration:none;">Scan →</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2 style="color:#10b981;">✓ <?php esc_html_e('Top Performing', 'sentient-ai'); ?></h2>
                            <p><?php esc_html_e('Your best optimized content — use as a model', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body" style="padding:0;">
                        <?php if (empty($high_score_posts)) : ?>
                            <div style="padding:40px;text-align:center;color:#94a3b8;">
                                <p><?php esc_html_e('No scores yet. Click "Scan All" to analyze your content.', 'sentient-ai'); ?></p>
                            </div>
                        <?php else : ?>
                            <table style="width:100%;border-collapse:collapse;font-size:14px;">
                                <tr style="background:#f8fafc;border-bottom:1px solid #e5e7eb;">
                                    <th style="padding:10px 14px;text-align:left;"><?php esc_html_e('Content', 'sentient-ai'); ?></th>
                                    <th style="padding:10px 14px;text-align:center;width:80px;"><?php esc_html_e('Score', 'sentient-ai'); ?></th>
                                    <th style="padding:10px 14px;text-align:center;width:80px;"><?php esc_html_e('Action', 'sentient-ai'); ?></th>
                                </tr>
                                <?php foreach ($high_score_posts as $p) : ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:10px 14px;">
                                        <strong><?php echo esc_html($p->post_title); ?></strong>
                                        <span style="color:#94a3b8;font-size:12px;margin-left:6px;">(<?php echo esc_html($p->post_type); ?>)</span>
                                    </td>
                                    <td style="padding:10px 14px;text-align:center;">
                                        <span style="background:#10b981;color:#fff;padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600;"><?php echo intval($p->geo_score); ?></span>
                                    </td>
                                    <td style="padding:10px 14px;text-align:center;">
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=geo&scan_action=scan&post_id=' . $p->ID . '&nonce=' . wp_create_nonce('sentientai_geo_scan_' . $p->ID))); ?>" style="color:#6366f1;font-weight:600;font-size:13px;text-decoration:none;">Scan →</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="sai-card" style="margin-top:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Quick Scan', 'sentient-ai'); ?></h2>
                        <p><?php esc_html_e('Select a specific post or page to analyze', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <form method="get" style="display:flex;gap:12px;align-items:end;">
                        <input type="hidden" name="page" value="sentientai-tools" />
                        <input type="hidden" name="sub_tab" value="geo" />
                        <input type="hidden" name="scan_action" value="scan" />
                        <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('sentientai_geo_scan')); ?>" />
                        <div style="flex:1;">
                            <label class="sai-label"><?php esc_html_e('Select Content', 'sentient-ai'); ?></label>
                            <?php
                            $all_posts = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC']);
                            ?>
                            <select name="post_id" class="sai-select" style="width:100%;">
                                <option value=""><?php esc_html_e('Choose a post or page...', 'sentient-ai'); ?></option>
                                <?php foreach ($all_posts as $p) : ?>
                                    <option value="<?php echo esc_attr($p->ID); ?>"><?php echo esc_html($p->post_title); ?> (<?php echo esc_html($p->post_type); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="sai-submit-btn" style="padding:10px 24px;white-space:nowrap;">
                            <?php esc_html_e('Scan Now', 'sentient-ai'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_scan_result($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            echo '<div class="wrap"><p>Post not found.</p></div>';
            return;
        }

        $analysis = self::analyze_post($post_id);
        update_post_meta($post_id, 'sentient_ai_geo_score', $analysis['score']);
        update_post_meta($post_id, 'sentient_ai_geo_analysis', $analysis);
        update_option('sentient_ai_geo_last_scan', current_time('mysql'));

        ?>
        <div class="wrap sai-wrap">
            <div style="margin-bottom:16px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=geo')); ?>" style="color:#6366f1;font-weight:600;text-decoration:none;">← <?php esc_html_e('Back to GEO Scanner', 'sentient-ai'); ?></a>
            </div>

            <div class="sai-header" style="background:linear-gradient(135deg,#059669,#10b981);position:relative;z-index:1;">
                <div style="min-width:0;">
                    <h1><?php esc_html_e('GEO Analysis', 'sentient-ai'); ?></h1>
                    <p><?php echo esc_html($post->post_title); ?></p>
                </div>
                <div style="text-align:center;flex-shrink:0;white-space:nowrap;">
                    <div style="font-size:48px;font-weight:700;color:#fff;line-height:1;"><?php echo absint($analysis['score']); ?></div>
                    <div style="font-size:13px;opacity:.85;margin-top:2px;"><?php esc_html_e('out of 100', 'sentient-ai'); ?></div>
                </div>
            </div>

            <div class="sai-card" style="margin-top:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Score Breakdown', 'sentient-ai'); ?></h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:16px;">
                        <?php foreach ($analysis['factors'] as $factor) : ?>
                        <div style="padding:16px;background:<?php echo $factor['score'] >= 80 ? '#f0fdf4' : ($factor['score'] >= 50 ? '#fffbeb' : '#fef2f2'); ?>;border:1px solid <?php echo $factor['score'] >= 80 ? '#bbf7d0' : ($factor['score'] >= 50 ? '#fde68a' : '#fecaca'); ?>;border-radius:10px;">
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                                <strong style="font-size:14px;color:#1e293b;"><?php echo esc_html($factor['label']); ?></strong>
                                <span style="background:<?php echo $factor['score'] >= 80 ? '#10b981' : ($factor['score'] >= 50 ? '#f59e0b' : '#ef4444'); ?>;color:#fff;padding:2px 10px;border-radius:12px;font-size:12px;font-weight:600;"><?php echo absint($factor['score']); ?>%</span>
                            </div>
                            <p style="margin:0;font-size:13px;color:#6b7280;line-height:1.5;"><?php echo esc_html($factor['description']); ?></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($analysis['suggestions'])) : ?>
            <div class="sai-card" style="margin-top:20px;border-left:4px solid #f59e0b;">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Suggestions to Improve GEO Score', 'sentient-ai'); ?></h2>
                        <p><?php esc_html_e('Actionable steps to make this content more citable by AI search engines', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <ol style="margin:0;padding-left:20px;">
                        <?php foreach ($analysis['suggestions'] as $suggestion) : ?>
                        <li style="padding:8px 0;font-size:14px;line-height:1.6;color:#374151;border-bottom:1px solid #f1f5f9;">
                            <?php echo esc_html($suggestion); ?>
                        </li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($analysis['quick_fixes'])) : ?>
            <div class="sai-card" style="margin-top:20px;border-left:4px solid #6366f1;">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Quick Fixes (Apply Automatically)', 'sentient-ai'); ?></h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <?php foreach ($analysis['quick_fixes'] as $fix) : ?>
                    <div style="padding:12px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;">
                        <span style="font-size:14px;color:#374151;"><?php echo esc_html($fix['description']); ?></span>
                        <form method="post" style="margin:0;">
                            <?php wp_nonce_field('sentientai_geo_fix'); ?>
                            <input type="hidden" name="post_id" value="<?php echo esc_attr($post_id); ?>" />
                            <input type="hidden" name="fix_type" value="<?php echo esc_attr($fix['type']); ?>" />
                            <button type="submit" name="apply_geo_fix" value="1" style="background:#6366f1;color:#fff;border:none;padding:6px 14px;border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;"><?php esc_html_e('Apply', 'sentient-ai'); ?></button>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function analyze_post($post_id) {
        $post = get_post($post_id);
        if (!$post) return ['score' => 0, 'factors' => [], 'suggestions' => [], 'quick_fixes' => []];

        $content = $post->post_content;
        $title = $post->post_title;
        $excerpt = get_the_excerpt($post_id);
        $clean_content = wp_strip_all_tags($content);
        $word_count = self::count_words($clean_content);

        $factors = [];
        $suggestions = [];
        $quick_fixes = [];
        $total_score = 0;

        // 1. Content Length (AI search prefers comprehensive content)
        $length_score = min(100, intval($word_count / 3));
        $factors[] = [
            'label'       => __('Content Length', 'sentient-ai'),
            'score'       => $length_score,
            'description' => sprintf(__('%d words. AI search engines prefer comprehensive content (1,500+ words recommended).', 'sentient-ai'), $word_count),
        ];
        if ($word_count < 300) {
            $suggestions[] = __('Expand your content to at least 1,500 words. AI search engines favor comprehensive, in-depth articles.', 'sentient-ai');
        }

        // 3. FAQ Section
        $has_faq = (stripos($content, 'faq') !== false || stripos($content, 'frequently asked') !== false || preg_match('/<h[23][^>]*>.*(?:FAQ|Frequently Asked|Common Questions).*<\/h[23]>/i', $content));
        $faq_score = $has_faq ? 100 : 0;
        $factors[] = [
            'label'       => __('FAQ Section', 'sentient-ai'),
            'score'       => $faq_score,
            'description' => $has_faq ? __('FAQ content detected. AI search engines love structured Q&A format.', 'sentient-ai') : __('No FAQ section found. Adding FAQs makes your content a prime candidate for AI citation.', 'sentient-ai'),
        ];
        if (!$has_faq) {
            $suggestions[] = __('Add a FAQ section with 3-5 common questions and concise answers. AI search engines extract these directly.', 'sentient-ai');
            $quick_fixes[] = ['type' => 'add_faq_schema', 'description' => __('Add FAQ schema placeholder section', 'sentient-ai')];
        }

        // 2. Structured Data (Schema.org)
        $has_schema = get_post_meta($post_id, '_schema_type', true);
        $schema_data = get_post_meta($post_id, '_schema_data', true);
        $schema_valid = false;
        if (!empty($has_schema) && !empty($schema_data)) {
            $decoded = json_decode($schema_data);
            $schema_valid = (json_last_error() === JSON_ERROR_NONE && isset($decoded->{'@type'}));
        }
        $schema_score = $schema_valid ? 100 : (!empty($has_schema) ? 50 : 0);
        $factors[] = [
            'label'       => __('Structured Data (Schema.org)', 'sentient-ai'),
            'score'       => $schema_score,
            'description' => $has_schema ? ($schema_valid
                ? sprintf(__('Schema type "%s" detected with valid JSON-LD. This helps AI search engines understand your content.', 'sentient-ai'), $has_schema)
                : sprintf(__('Schema type "%s" found but JSON-LD is invalid or missing. Please regenerate.', 'sentient-ai'), $has_schema))
                : __('No structured data found. Adding Schema.org markup significantly improves AI citability.', 'sentient-ai'),
        ];
        if (!$has_schema) {
            $suggestions[] = __('Add Schema.org structured data (Article, FAQ, HowTo, or Product schema). This is the #1 factor for AI search visibility.', 'sentient-ai');
            $quick_fixes[] = ['type' => 'add_schema_article', 'description' => __('Add Article schema markup to this post', 'sentient-ai')];
            if ($has_faq) {
                $quick_fixes[] = ['type' => 'add_schema_faq', 'description' => __('Add FAQPage schema markup', 'sentient-ai')];
            }
            if (self::is_howto_content($content, $post->post_title)) {
                $quick_fixes[] = ['type' => 'add_schema_howto', 'description' => __('Add HowTo schema markup', 'sentient-ai')];
            }
        } elseif (!$schema_valid) {
            $suggestions[] = __('Your schema data is invalid. Regenerate it from the Schema Generator tool.', 'sentient-ai');
            $quick_fixes[] = ['type' => 'regenerate_schema', 'description' => __('Regenerate schema using AI', 'sentient-ai')];
        }

        // 4. Citations / External Links
        preg_match_all('/<a\s[^>]*href=["\']https?:\/\/[^"\']+["\'][^>]*>/i', $content, $ext_links);
        $link_count = count($ext_links[0]);
        $citation_score = min(100, $link_count * 20);
        $factors[] = [
            'label'       => __('Citations & Sources', 'sentient-ai'),
            'score'       => $citation_score,
            'description' => sprintf(__('%d external links found. Citing authoritative sources increases trust with AI search engines.', 'sentient-ai'), $link_count),
        ];
        if ($link_count < 3) {
            $suggestions[] = __('Add 3-5 links to authoritative sources (studies, official docs, trusted publications). AI search engines weigh citations heavily.', 'sentient-ai');
        }

        // 5. Statistics & Data Points
        preg_match_all('/\d+[\.\d]*\s*%|\$\d+[\,\d]*|\d{4}\s*(study|survey|report|research)/i', $clean_content, $stats);
        $stat_count = count($stats[0]);
        $stats_score = min(100, $stat_count * 25);
        $factors[] = [
            'label'       => __('Statistics & Data', 'sentient-ai'),
            'score'       => $stats_score,
            'description' => sprintf(__('%d statistics/data points found. Numbers make content more citable.', 'sentient-ai'), $stat_count),
        ];
        if ($stat_count < 2) {
            $suggestions[] = __('Include specific statistics, percentages, or data points. AI search engines prefer content with concrete numbers.', 'sentient-ai');
        }

        // 6. Author / E-E-A-T signals
        $author_id = $post->post_author;
        $author_bio = get_user_meta($author_id, 'description', true);
        $has_author = !empty($author_bio);
        $author_score = $has_author ? 100 : 30;
        $factors[] = [
            'label'       => __('Author Credibility (E-E-A-T)', 'sentient-ai'),
            'score'       => $author_score,
            'description' => $has_author ? __('Author bio found. This establishes expertise and trustworthiness.', 'sentient-ai') : __('No author bio found. AI search engines favor content from identifiable experts.', 'sentient-ai'),
        ];
        if (!$has_author) {
            $suggestions[] = __('Add an author bio with relevant credentials. Google\'s E-E-A-T guidelines (Experience, Expertise, Authoritativeness, Trustworthiness) are critical for AI ranking.', 'sentient-ai');
        }

        // 7. Clear Subheadings (H2/H3 structure)
        preg_match_all('/<h[23][^>]*>(.+?)<\/h[23]>/i', $content, $headings);
        $heading_count = count($headings[0]);
        $heading_score = min(100, $heading_count * 20);
        $factors[] = [
            'label'       => __('Content Structure', 'sentient-ai'),
            'score'       => $heading_score,
            'description' => sprintf(__('%d subheadings found. Clear structure helps AI parse and extract information.', 'sentient-ai'), $heading_count),
        ];
        if ($heading_count < 3) {
            $suggestions[] = __('Add more H2/H3 subheadings to break content into scannable sections. AI search engines extract answers from well-structured content.', 'sentient-ai');
        }

        // 8. Meta Description
        $meta_desc = get_post_meta($post_id, '_yoast_wpseo_metadesc', true) ?: get_post_meta($post_id, '_rank_math_description', true);
        $meta_score = !empty($meta_desc) ? 100 : 20;
        $factors[] = [
            'label'       => __('Meta Description', 'sentient-ai'),
            'score'       => $meta_score,
            'description' => $meta_desc ? __('Meta description present. This helps AI search engines understand page context.', 'sentient-ai') : __('No meta description found. Adding one improves AI search visibility.', 'sentient-ai'),
        ];
        if (empty($meta_desc)) {
            $suggestions[] = __('Add a concise meta description (150-160 chars). AI search engines use this to determine relevance.', 'sentient-ai');
        }

        // 9. Lists and Tables
        preg_match_all('/<(?:ul|ol|table)[^>]*>/i', $content, $lists);
        $list_score = min(100, count($lists[0]) * 30);
        $factors[] = [
            'label'       => __('Lists & Tables', 'sentient-ai'),
            'score'       => $list_score,
            'description' => sprintf(__('%d list/table elements found. Structured formats are easily extracted by AI.', 'sentient-ai'), count($lists[0])),
        ];
        if (count($lists[0]) < 2) {
            $suggestions[] = __('Use bullet points, numbered lists, or tables to present information. AI search engines extract these as featured snippets.', 'sentient-ai');
        }

        // 10. Page Title Clarity
        $title_score = (strlen($title) >= 30 && strlen($title) <= 70) ? 100 : (strlen($title) < 30 ? 40 : 60);
        $factors[] = [
            'label'       => __('Title Optimization', 'sentient-ai'),
            'score'       => $title_score,
            'description' => sprintf(__('Title is %d characters. Optimal length is 30-70 characters for AI search.', 'sentient-ai'), strlen($title)),
        ];
        if (strlen($title) < 30) {
            $suggestions[] = __('Make your title more descriptive (30-70 characters). AI search engines use titles to determine topic relevance.', 'sentient-ai');
        }

        // Calculate total score
        foreach ($factors as $f) {
            $total_score += $f['score'];
        }
        $total_score = round($total_score / count($factors));

        return [
            'score'       => $total_score,
            'factors'     => $factors,
            'suggestions' => $suggestions,
            'quick_fixes' => $quick_fixes,
        ];
    }

    /**
     * Analyze a WooCommerce product for GEO readiness.
     *
     * @param int $product_id Product ID.
     * @return array Analysis results with score, factors, suggestions, and quick fixes.
     */
    public static function analyze_product($product_id) {
        $product = wc_get_product($product_id);
        if (!$product) return ['score' => 0, 'factors' => [], 'suggestions' => [], 'quick_fixes' => []];

        $content = $product->get_description();
        $short_description = $product->get_short_description();
        $title = $product->get_name();
        $clean_content = wp_strip_all_tags($content . ' ' . $short_description);
        $word_count = self::count_words($clean_content);

        $factors = [];
        $suggestions = [];
        $quick_fixes = [];
        $total_score = 0;

        // 1. Product Description Length
        $length_score = min(100, intval($word_count / 2));
        $factors[] = [
            'label'       => __('Product Description Length', 'sentient-ai'),
            'score'       => $length_score,
            'description' => sprintf(__('%d words. AI search engines prefer comprehensive product descriptions (300+ words recommended).', 'sentient-ai'), $word_count),
        ];
        if ($word_count < 100) {
            $suggestions[] = __('Expand your product description to at least 300 words. Include features, benefits, use cases, and specifications.', 'sentient-ai');
        }

        // 2. Product Schema
        $has_schema = get_post_meta($product_id, '_schema_type', true);
        $schema_data = get_post_meta($product_id, '_schema_data', true);
        $schema_valid = false;
        if (!empty($has_schema) && !empty($schema_data)) {
            $decoded = json_decode($schema_data);
            $schema_valid = (json_last_error() === JSON_ERROR_NONE && isset($decoded->{'@type'}));
        }
        $schema_score = $schema_valid ? 100 : (!empty($has_schema) ? 50 : 0);
        $factors[] = [
            'label'       => __('Product Schema', 'sentient-ai'),
            'score'       => $schema_score,
            'description' => $has_schema ? ($schema_valid
                ? sprintf(__('Product schema type "%s" with valid JSON-LD. This helps AI search engines understand your product.', 'sentient-ai'), $has_schema)
                : sprintf(__('Schema type "%s" found but JSON-LD is invalid. Please regenerate.', 'sentient-ai'), $has_schema))
                : __('No product schema found. Adding Product schema with offers and ratings significantly improves AI citability.', 'sentient-ai'),
        ];
        if (!$has_schema) {
            $suggestions[] = __('Add Product schema with offers, aggregateRating, and brand. This is critical for AI search visibility.', 'sentient-ai');
            $quick_fixes[] = ['type' => 'add_schema_product', 'description' => __('Add Product schema markup', 'sentient-ai')];
        }

        // 3. Product Images
        $image_id = $product->get_image_id();
        $gallery_ids = $product->get_gallery_image_ids();
        $total_images = ($image_id ? 1 : 0) + count($gallery_ids);
        $image_score = min(100, $total_images * 25);
        $factors[] = [
            'label'       => __('Product Images', 'sentient-ai'),
            'score'       => $image_score,
            'description' => sprintf(__('%d images. AI search engines favor products with multiple high-quality images.', 'sentient-ai'), $total_images),
        ];
        if ($total_images < 3) {
            $suggestions[] = __('Add more product images (3-5 recommended). Include different angles, close-ups, and lifestyle shots.', 'sentient-ai');
        }

        // 4. Product Attributes
        $attributes = $product->get_attributes();
        $attr_count = count($attributes);
        $attr_score = min(100, $attr_count * 20);
        $factors[] = [
            'label'       => __('Product Attributes', 'sentient-ai'),
            'score'       => $attr_score,
            'description' => sprintf(__('%d attributes defined. Complete attributes help AI search engines match your products to specific queries.', 'sentient-ai'), $attr_count),
        ];
        if ($attr_count < 3) {
            $suggestions[] = __('Add more product attributes (color, size, material, brand, etc.). These help AI search engines understand and recommend your products.', 'sentient-ai');
        }

        // 5. Product Categories
        $categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']);
        $cat_count = is_wp_error($categories) ? 0 : count($categories);
        $cat_score = min(100, $cat_count * 30);
        $factors[] = [
            'label'       => __('Product Categories', 'sentient-ai'),
            'score'       => $cat_score,
            'description' => sprintf(__('%d categories. Proper categorization helps AI search engines understand product context.', 'sentient-ai'), $cat_count),
        ];
        if ($cat_count < 1) {
            $suggestions[] = __('Assign your product to at least one category. Proper categorization improves discoverability.', 'sentient-ai');
        }

        // 6. Product Tags
        $tags = wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names']);
        $tag_count = is_wp_error($tags) ? 0 : count($tags);
        $tag_score = min(100, $tag_count * 15);
        $factors[] = [
            'label'       => __('Product Tags', 'sentient-ai'),
            'score'       => $tag_score,
            'description' => sprintf(__('%d tags. Tags help AI search engines understand product features and use cases.', 'sentient-ai'), $tag_count),
        ];
        if ($tag_count < 3) {
            $suggestions[] = __('Add more product tags (5-10 recommended). Use descriptive tags that customers might search for.', 'sentient-ai');
        }

        // 7. Reviews/Ratings
        $rating_count = $product->get_rating_count();
        $average_rating = $product->get_average_rating();
        $review_score = 0;
        if ($rating_count > 0) {
            $review_score = min(100, ($rating_count * 10) + ($average_rating * 10));
        }
        $factors[] = [
            'label'       => __('Reviews & Ratings', 'sentient-ai'),
            'score'       => $review_score,
            'description' => $rating_count > 0
                ? sprintf(__('%d reviews with %.1f average rating. Reviews build trust and provide content for AI citation.', 'sentient-ai'), $rating_count, $average_rating)
                : __('No reviews yet. Reviews build trust and provide valuable content for AI search engines.', 'sentient-ai'),
        ];
        if ($rating_count < 5) {
            $suggestions[] = __('Encourage customer reviews. Products with 5+ reviews are more likely to be cited by AI search engines.', 'sentient-ai');
        }

        // 8. Price & Availability
        $price = $product->get_price();
        $stock_status = $product->get_stock_status();
        $price_score = (!empty($price) && $stock_status === 'instock') ? 100 : 50;
        $factors[] = [
            'label'       => __('Price & Availability', 'sentient-ai'),
            'score'       => $price_score,
            'description' => $stock_status === 'instock'
                ? sprintf(__('Priced at %s. In-stock products are more likely to be recommended by AI.', 'sentient-ai'), wc_price($price))
                : __('Product is out of stock. AI search engines rarely recommend unavailable products.', 'sentient-ai'),
        ];

        // 9. SKU & Identifiers
        $sku = $product->get_sku();
        $identifier_score = !empty($sku) ? 100 : 50;
        $factors[] = [
            'label'       => __('Product Identifiers', 'sentient-ai'),
            'score'       => $identifier_score,
            'description' => !empty($sku)
                ? sprintf(__('SKU: %s. Product identifiers help AI search engines match your products across platforms.', 'sentient-ai'), $sku)
                : __('No SKU set. Adding product identifiers (SKU, GTIN, MPN) improves cross-platform visibility.', 'sentient-ai'),
        ];
        if (empty($sku)) {
            $suggestions[] = __('Add a SKU and other product identifiers (GTIN, MPN, EAN) for better cross-platform AI visibility.', 'sentient-ai');
        }

        // 10. FAQ Content in Description
        $has_faq = (stripos($content, 'faq') !== false || stripos($content, 'frequently asked') !== false || preg_match('/<h[23][^>]*>.*(?:FAQ|Frequently Asked|Common Questions).*<\/h[23]>/i', $content));
        $faq_score = $has_faq ? 100 : 0;
        $factors[] = [
            'label'       => __('FAQ Content', 'sentient-ai'),
            'score'       => $faq_score,
            'description' => $has_faq ? __('FAQ content detected. Product FAQs help AI search engines answer specific customer questions.', 'sentient-ai') : __('No FAQ section found. Adding product FAQs makes your content a prime candidate for AI citation.', 'sentient-ai'),
        ];
        if (!$has_faq) {
            $suggestions[] = __('Add a FAQ section with common product questions and answers. AI search engines extract these directly.', 'sentient-ai');
            $quick_fixes[] = ['type' => 'add_product_faq', 'description' => __('Add FAQ section to product description', 'sentient-ai')];
        }

        // Calculate total score
        $total_score = 0;
        foreach ($factors as $factor) {
            $total_score += $factor['score'];
        }
        $total_score = intval($total_score / count($factors));

        // Save score to meta
        update_post_meta($product_id, 'sentient_ai_geo_score', $total_score);

        return [
            'score'       => $total_score,
            'factors'     => $factors,
            'suggestions' => $suggestions,
            'quick_fixes' => $quick_fixes,
        ];
    }

    /**
     * Count words in a string, supporting Unicode/non-Latin scripts.
     *
     * @param string $text Text to count words in.
     * @return int Word count.
     */
    private static function count_words($text) {
        // Use preg_match_all with Unicode word boundaries
        // This handles CJK, Arabic, Hindi, and other non-Latin scripts
        if (function_exists('mb_strtolower')) {
            $text = mb_strtolower($text);
        }
        // Match any sequence of Unicode word characters (letters, numbers, underscores)
        // or CJK characters (each counts as one word)
        $matches = [];
        // Match CJK characters individually (each is a word)
        preg_match_all('/[\x{4e00}-\x{9fff}\x{3400}-\x{4dbf}\x{f900}-\x{faff}]/u', $text, $cjk_matches);
        // Match non-CJK word sequences
        preg_match_all('/[^\x{4e00}-\x{9fff}\x{3400}-\x{4dbf}\x{f900}-\x{faff}\W]+/u', $text, $word_matches);

        $cjk_count = count($cjk_matches[0]);
        $word_count = count($word_matches[0]);

        return $cjk_count + $word_count;
    }

    /**
     * Detect if content is a how-to guide suitable for HowTo schema.
     *
     * @param string $content Post content.
     * @param string $title   Post title.
     * @return bool True if content appears to be a how-to guide.
     */
    private static function is_howto_content($content, $title) {
        $lower_content = strtolower($content);
        $lower_title = strtolower($title);

        // Check title for how-to indicators
        $title_indicators = ['how to', 'how-to', 'guide to', 'steps to', 'tutorial', 'walkthrough', 'instructions'];
        foreach ($title_indicators as $indicator) {
            if (strpos($lower_title, $indicator) !== false) {
                return true;
            }
        }

        // Check content for step-by-step patterns
        $step_patterns = [
            '/step\s*\d/i',                    // "Step 1", "Step 2", etc.
            '/\d+\.\s+\w/i',                   // "1. Do this", "2. Do that"
            '/<h[23][^>]*>.*step/i',           // Headings with "step"
            '/<h[23][^>]*>.*\d+/i',            // Numbered headings
            '/first.*then.*finally/i',          // Sequential language
            '/begin by.*next.*finally/i',       // Sequential language
        ];

        foreach ($step_patterns as $pattern) {
            if (preg_match($pattern, $lower_content)) {
                return true;
            }
        }

        // Check for ordered list with multiple items (common in how-to guides)
        if (preg_match_all('/<li[^>]*>/i', $content, $matches) && count($matches[0]) >= 3) {
            // Check if there's an ordered list
            if (preg_match('/<ol[^>]*>/i', $content)) {
                return true;
            }
        }

        return false;
    }

    public static function apply_fix($post_id, $fix_type) {
        $post = get_post($post_id);
        if (!$post) return false;

        switch ($fix_type) {
            case 'add_schema_article':
                $schema = [
                    '@context'    => 'https://schema.org',
                    '@type'       => 'Article',
                    'headline'    => $post->post_title,
                    'author'      => ['@type' => 'Person', 'name' => get_the_author_meta('display_name', $post->post_author)],
                    'datePublished' => get_the_date('c', $post_id),
                    'dateModified'  => get_the_modified_date('c', $post_id),
                    'publisher'   => [
                        '@type' => 'Organization',
                        'name'  => get_bloginfo('name'),
                        'logo'  => ['@type' => 'ImageObject', 'url' => get_site_icon_url()],
                    ],
                    'description' => wp_trim_words(wp_strip_all_tags($post->post_content), 30),
                ];
                update_post_meta($post_id, '_schema_type', 'Article');
                update_post_meta($post_id, '_schema_data', wp_json_encode($schema));
                update_post_meta($post_id, '_schema_generated_by', 'auto');
                return true;

            case 'add_faq_schema':
                // Generate JSON-LD FAQPage schema
                $faq_schema = [
                    '@context' => 'https://schema.org',
                    '@type'    => 'FAQPage',
                    'name'     => $post->post_title,
                    'mainEntity' => [
                        [
                            '@type' => 'Question',
                            'name'  => __('[Add your first question here]', 'sentient-ai'),
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => __('[Add your answer here]', 'sentient-ai'),
                            ],
                        ],
                    ],
                ];

                // Add a visible FAQ section to the content
                $faq_html = "\n\n<h2>" . __('Frequently Asked Questions', 'sentient-ai') . "</h2>\n";
                $faq_html .= '<details><summary>' . __('[Click to expand FAQ]', 'sentient-ai') . '</summary>' . "\n";
                $faq_html .= '<h3>' . __('[Add your first question here]', 'sentient-ai') . '</h3>' . "\n";
                $faq_html .= '<p>' . __('[Add your answer here]', 'sentient-ai') . '</p>' . "\n";
                $faq_html .= '</details>' . "\n\n";

                $new_content = $post->post_content . $faq_html;
                wp_update_post(['ID' => $post_id, 'post_content' => $new_content]);
                update_post_meta($post_id, '_schema_type', 'FAQPage');
                update_post_meta($post_id, '_schema_data', wp_json_encode($faq_schema));
                update_post_meta($post_id, '_schema_generated_by', 'auto');
                update_post_meta($post_id, '_schema_valid', true);
                update_post_meta($post_id, '_schema_last_validated', current_time('mysql'));
                return true;

            case 'add_schema_faq':
            case 'add_schema_howto':
            case 'regenerate_schema':
                $type_map = [
                    'add_schema_faq'      => 'FAQPage',
                    'add_schema_howto'    => 'HowTo',
                    'regenerate_schema'   => '',
                ];
                $schema_type = $type_map[$fix_type] ?? '';
                $result = \SentientAi\Schema_Generator::generate_schema($post_id, $schema_type, 'auto');
                return $result['success'];

            default:
                return false;
        }
    }
}
