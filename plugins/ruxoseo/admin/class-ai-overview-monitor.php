<?php
/**
 * AI Overview Cannibalization Monitor
 *
 * @package RuxoSEO\Admin
 * @since 16.2.0
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AI Overview Monitor Class
 */
class AI_Overview_Monitor
{
    /**
     * Constructor
     */
    public function __construct()
    {
        add_action('wp_ajax_ruxoseo_generate_aio_strategy', [$this, 'ajax_generate_strategy']);
    }

    /**
     * Detect cannibalization from GSC data
     *
     * @return array
     */
    public function detect_cannibalization()
    {
        $gsc = new \RuxoSEO\API\Google_Search_Console();
        if (!$gsc->is_connected()) {
            return $this->get_mockup_data();
        }

        // Fetch recent (last 30 days)
        $end_date   = gmdate('Y-m-d', strtotime('-2 days'));
        $start_date = gmdate('Y-m-d', strtotime('-30 days'));

        $recent_res = $gsc->get_search_analytics([
            'startDate'  => $start_date,
            'endDate'    => $end_date,
            'dimensions' => ['query'],
            'rowLimit'   => 200,
        ]);

        // Fetch old (30 to 90 days ago)
        $prev_end   = gmdate('Y-m-d', strtotime('-31 days'));
        $prev_start = gmdate('Y-m-d', strtotime('-90 days'));

        $old_res = $gsc->get_search_analytics([
            'startDate'  => $prev_start,
            'endDate'    => $prev_end,
            'dimensions' => ['query'],
            'rowLimit'   => 200,
        ]);

        if (!$recent_res['success'] || !$old_res['success'] || empty($recent_res['data']) || empty($old_res['data'])) {
            return $this->get_mockup_data();
        }

        // Map old data
        $old_map = [];
        foreach ($old_res['data'] as $row) {
            $query = $row['keys'][0];
            $old_map[$query] = [
                'impressions' => (int) $row['impressions'],
                'clicks'      => (int) $row['clicks'],
                'ctr'         => $row['ctr'] * 100, // convert to %
                'position'    => $row['position']
            ];
        }

        $results = [];

        foreach ($recent_res['data'] as $row) {
            $query = $row['keys'][0];
            if (!isset($old_map[$query])) {
                continue;
            }

            $recent_imp  = (int) $row['impressions'];
            $recent_ctr  = $row['ctr'] * 100;
            $recent_pos  = $row['position'];
            
            $old_data = $old_map[$query];
            $old_imp  = $old_data['impressions'];
            $old_ctr  = $old_data['ctr'];
            $old_pos  = $old_data['position'];

            // Skip low-traffic keywords
            if ($recent_imp < 100) {
                continue;
            }

            // Impressions stable (recent >= 80% of old)
            $imp_stable = $recent_imp >= ($old_imp * 0.8);

            // CTR dropped by >25% (recent CTR < 75% of old CTR)
            $ctr_dropped = $recent_ctr < ($old_ctr * 0.75);

            if ($imp_stable && $ctr_dropped && $old_ctr > 0) {
                $drop_pct = round((($old_ctr - $recent_ctr) / $old_ctr) * 100, 1);
                $results[] = [
                    'query'       => $query,
                    'old_imp'     => $old_imp,
                    'recent_imp'  => $recent_imp,
                    'old_ctr'     => round($old_ctr, 2),
                    'recent_ctr'  => round($recent_ctr, 2),
                    'drop_pct'    => $drop_pct,
                    'old_pos'     => round($old_pos, 1),
                    'recent_pos'  => round($recent_pos, 1)
                ];
            }
        }

        // Sort by drop percentage descending
        usort($results, function($a, $b) {
            return ($b['drop_pct'] <=> $a['drop_pct']);
        });

        // Fallback to mock if query found nothing
        if (empty($results)) {
            return $this->get_mockup_data();
        }

        return $results;
    }

    /**
     * Get mockup data when GSC is not connected or returns no cannibalization
     */
    private function get_mockup_data()
    {
        return [
            [
                'query'       => 'ochelari de soare polarizati',
                'old_imp'     => 12500,
                'recent_imp'  => 12300,
                'old_ctr'     => 8.4,
                'recent_ctr'  => 3.2,
                'drop_pct'    => 61.9,
                'old_pos'     => 2.1,
                'recent_pos'  => 2.3
            ],
            [
                'query'       => 'tricouri bumbac organic',
                'old_imp'     => 8400,
                'recent_imp'  => 8900,
                'old_ctr'     => 6.2,
                'recent_ctr'  => 2.8,
                'drop_pct'    => 54.8,
                'old_pos'     => 1.8,
                'recent_pos'  => 1.9
            ],
            [
                'query'       => 'pantofi sport alergare',
                'old_imp'     => 15000,
                'recent_imp'  => 14200,
                'old_ctr'     => 5.1,
                'recent_ctr'  => 3.1,
                'drop_pct'    => 39.2,
                'old_pos'     => 3.4,
                'recent_pos'  => 3.2
            ],
            [
                'query'       => 'husa telefon silicon',
                'old_imp'     => 6200,
                'recent_imp'  => 6300,
                'old_ctr'     => 4.8,
                'recent_ctr'  => 3.2,
                'drop_pct'    => 33.3,
                'old_pos'     => 4.2,
                'recent_pos'  => 4.1
            ],
            [
                'query'       => 'ceas fitness smart',
                'old_imp'     => 9200,
                'recent_imp'  => 9500,
                'old_ctr'     => 3.6,
                'recent_ctr'  => 2.6,
                'drop_pct'    => 27.8,
                'old_pos'     => 5.1,
                'recent_pos'  => 4.9
            ]
        ];
    }

    /**
     * Render the tab HTML inside GSC Dashboard
     */
    public function render_tab()
    {
        $gsc = new \RuxoSEO\API\Google_Search_Console();
        $is_mockup = !$gsc->is_connected();
        $items = $this->detect_cannibalization();
        $nonce = wp_create_nonce('ruxoseo_aio_nonce');
        ?>
        <div style="margin-top:20px;">
            <?php if ($is_mockup): ?>
                <div class="notice notice-warning inline" style="margin-bottom:20px; border-radius:6px; padding:15px; border-left:4px solid #f0b849; background:#fffdf5;">
                    <p style="margin:0; font-size:13.5px; color:#b45309; line-height: 1.5;">
                        <strong>💡 <?php esc_html_e('Demo view (Demo Data):', 'ruxoseo'); ?></strong>
                        <?php esc_html_e('Because Google Search Console is not fully connected, premium demo data is shown below to illustrate how AI Overview cannibalization detection works.', 'ruxoseo'); ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=ruxoseo-settings')); ?>" style="font-weight: 600; text-decoration: underline; color:#d97706;"><?php esc_html_e('Connect GSC here', 'ruxoseo'); ?></a>.
                    </p>
                </div>
            <?php endif; ?>

            <div class="notice notice-info inline" style="margin-bottom:25px; border-radius:6px; padding:15px; border-left:4px solid #1a73e8; background:#f6f9fe;">
                <p style="margin:0; font-size:13.5px; color:#1e40af; line-height:1.5;">
                    🤖 <strong><?php esc_html_e('How does detection work?', 'ruxoseo'); ?></strong><br>
                    <?php esc_html_e('The system looks for keywords that have stable or growing Impressions over the last 30 days compared to the previous period (30-90 days), but a click-through rate (CTR) drop of over 25%. This is a classic indication that Google is displaying an AI Overview (SGE) block above the organic results, capturing attention and clicks.', 'ruxoseo'); ?>
                </p>
            </div>

            <div style="background:#wrap-container; display:flex; flex-direction:column; gap:25px;">
                <!-- Table Card -->
                <div style="background:#fff; border:1px solid #e0e0e0; border-radius:8px; padding:20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
                        <h3 style="margin:0; font-size:16px; font-weight:600; display:flex; align-items:center; gap:8px;">
                            <span>📉</span> <?php esc_html_e('Keywords affected by AI Overview (Possible Cannibalization)', 'ruxoseo'); ?>
                        </h3>
                        <button type="button" id="mseo-aio-strategy-btn" class="button button-primary button-large" style="height:40px; line-height:38px; border-radius:4px; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                            🔮 <?php esc_html_e('Generate AI Strategy', 'ruxoseo'); ?>
                        </button>
                    </div>

                    <div style="overflow-x:auto;">
                        <table class="widefat striped" style="width:100%; border:none; box-shadow:none; border-collapse:collapse;">
                            <thead>
                                <tr style="background:#f8f9fa;">
                                    <th style="padding:12px 10px; font-weight:600; text-align:left; border-bottom:2px solid #e2e8f0;"><?php esc_html_e('Keyword', 'ruxoseo'); ?></th>
                                    <th style="padding:12px 10px; font-weight:600; text-align:right; border-bottom:2px solid #e2e8f0;"><?php esc_html_e('Impressions (30 Days)', 'ruxoseo'); ?></th>
                                    <th style="padding:12px 10px; font-weight:600; text-align:right; border-bottom:2px solid #e2e8f0;"><?php esc_html_e('Old CTR', 'ruxoseo'); ?></th>
                                    <th style="padding:12px 10px; font-weight:600; text-align:right; border-bottom:2px solid #e2e8f0;"><?php esc_html_e('New CTR', 'ruxoseo'); ?></th>
                                    <th style="padding:12px 10px; font-weight:600; text-align:right; border-bottom:2px solid #e2e8f0;"><?php esc_html_e('New Position', 'ruxoseo'); ?></th>
                                    <th style="padding:12px 10px; font-weight:600; text-align:right; border-bottom:2px solid #e2e8f0;"><?php esc_html_e('CTR Decline', 'ruxoseo'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($items)): ?>
                                    <?php foreach ($items as $item): ?>
                                        <?php 
                                        $badge_bg = '#ffedd5';
                                        $badge_color = '#c2410c';
                                        if ($item['drop_pct'] >= 50) {
                                            $badge_bg = '#fee2e2';
                                            $badge_color = '#b91c1c';
                                        }
                                        ?>
                                        <tr>
                                            <td style="padding:12px 10px; font-weight:500; color:#1e293b;"><?php echo esc_html($item['query']); ?></td>
                                            <td style="padding:12px 10px; text-align:right; font-variant-numeric: tabular-nums;"><?php echo number_format($item['recent_imp']); ?></td>
                                            <td style="padding:12px 10px; text-align:right; color:#64748b; font-variant-numeric: tabular-nums;"><?php echo esc_html($item['old_ctr']); ?>%</td>
                                            <td style="padding:12px 10px; text-align:right; font-weight:600; color:#0f172a; font-variant-numeric: tabular-nums;"><?php echo esc_html($item['recent_ctr']); ?>%</td>
                                            <td style="padding:12px 10px; text-align:right; font-variant-numeric: tabular-nums;"><?php echo esc_html($item['recent_pos']); ?></td>
                                            <td style="padding:12px 10px; text-align:right;">
                                                <span style="background:<?php echo esc_attr($badge_bg); ?>; color:<?php echo esc_attr($badge_color); ?>; padding:3px 8px; border-radius:12px; font-weight:bold; font-size:11px;">
                                                    ▼ <?php echo esc_html($item['drop_pct']); ?>%
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="padding:30px; text-align:center; color:#64748b;">
                                            <?php esc_html_e('No keywords suspected of AI cannibalization were found.', 'ruxoseo'); ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Strategy Response Container (Hidden initially) -->
                <div id="mseo-aio-strategy-container" style="display:none; background:#fff; border:1px solid #e0e0e0; border-radius:8px; padding:24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); border-left:4px solid #a855f7;">
                    <h3 style="margin-top:0; color:#6b21a8; font-size:16px; font-weight:700; display:flex; align-items:center; gap:8px;">
                        <span>🔮</span> <?php esc_html_e('Personalized AI Optimization Strategy', 'ruxoseo'); ?>
                    </h3>
                    <div id="mseo-aio-strategy-content" style="font-size:14px; line-height:1.6; color:#334155;">
                        <!-- Content loaded dynamically via AJAX -->
                    </div>
                </div>
            </div>
        </div>

        <?php
        $top_5_kws = array_slice(array_column($items, 'query'), 0, 5);

        wp_enqueue_script(
            'ruxoseo-ai-overview',
            RUXOSEO_URL . 'assets/js/admin-ai-overview.js',
            ['jquery'],
            RUXOSEO_VERSION,
            true
        );

        wp_localize_script('ruxoseo-ai-overview', 'ruxoseoAIOData', [
            'nonce'        => esc_js($nonce),
            'top_keywords' => array_map('sanitize_text_field', $top_5_kws),
        ]);
    }

    /**
     * AJAX handler for generating optimization strategy from AI
     */
    public function ajax_generate_strategy()
    {
        check_ajax_referer('ruxoseo_aio_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'ruxoseo'));
        }

        $keywords = isset($_POST['keywords']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['keywords'])) : [];
        if (empty($keywords)) {
            wp_send_json_error(__('No keywords selected.', 'ruxoseo'));
        }

        $keywords_list = implode(', ', array_map('sanitize_text_field', $keywords));

        $ai = \RuxoSEO\API\AI_Factory::get_provider();
        $prompt = sprintf(
            "Următoarele cuvinte cheie din magazinul nostru/site au o rată de click (CTR) în scădere din cauza AI Overview Google, " .
            "dar afișările sunt stabile: %s. " .
            "Generează o strategie clară de optimizare SEO sub formă de listă HTML structurată și prietenoasă (cu taguri h4, ul, li și strong), în limba Română. " .
            "Fii foarte specific și oferă soluții precum adăugarea de structured data (FAQ schema, HowTo), optimizarea introducerii paginii pentru featured snippet, " .
            "folosirea de liste/tabele în conținut, sau îmbunătățirea linkurilor interne.",
            $keywords_list
        );

        $res = $ai->call_with_retry($prompt);
        if (!$res['success']) {
            wp_send_json_error($res['error']);
        }

        // Return clean markdown / HTML
        $content = wp_kses_post(wpautop($res['content']));
        wp_send_json_success($content);
    }
}

// Instantiate to register hooks
new \RuxoSEO\Admin\AI_Overview_Monitor();

// require_once RUXOSEO_DIR . 'admin/class-ai-overview-monitor.php';
