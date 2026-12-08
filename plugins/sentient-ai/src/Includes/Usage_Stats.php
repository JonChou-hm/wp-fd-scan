<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Usage_Stats {

    public static function init() {
        add_action('wp_dashboard_setup', [__CLASS__, 'add_dashboard_widget']);
        add_action('admin_menu', [__CLASS__, 'add_stats_page'], 20);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
    }

    public static function add_dashboard_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }
        wp_add_dashboard_widget(
            'sentientai_usage_stats',
            __('Sentient AI Usage', 'sentient-ai'),
            [__CLASS__, 'render_dashboard_widget']
        );
    }

    public static function add_stats_page() {
        // Menu registration now handled by Admin_UI grouped pages
    }

    public static function enqueue_assets($hook) {
        if (strpos($hook, 'sentientai-setup-usage') === false && strpos($hook, 'sentientai-usage-stats') === false && $hook !== 'index.php') {
            return;
        }
        wp_enqueue_style('sentientai-admin-css');
    }

    private static function get_stats($days = null) {
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_logs';

        $where = 'WHERE 1=1';
        if ($days) {
            $where = $wpdb->prepare('WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)', $days);
        }

        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table $where");

        $faq = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table $where AND response_type = 'faq'");

        $ai = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table $where AND response_type = 'ai'");

        return [
            'total' => $total,
            'faq'   => $faq,
            'ai'    => $ai,
            'other' => $total - $faq - $ai,
        ];
    }

    public static function render_dashboard_widget() {
        $today = self::get_stats(1);
        $week  = self::get_stats(7);
        $all   = self::get_stats();
        $cost_rate = floatval(get_option('sentient_ai_cost_per_1k', 0));
        ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div style="background:#f8fafc;border-radius:8px;padding:14px;text-align:center;">
                <div style="font-size:24px;font-weight:800;color:#6366f1;"><?php echo esc_html(number_format($today['total'])); ?></div>
                <div style="font-size:12px;color:#94a3b8;font-weight:600;text-transform:uppercase;"><?php esc_html_e('Today', 'sentient-ai'); ?></div>
            </div>
            <div style="background:#f8fafc;border-radius:8px;padding:14px;text-align:center;">
                <div style="font-size:24px;font-weight:800;color:#10b981;"><?php echo esc_html(number_format($week['total'])); ?></div>
                <div style="font-size:12px;color:#94a3b8;font-weight:600;text-transform:uppercase;"><?php esc_html_e('This Week', 'sentient-ai'); ?></div>
            </div>
            <div style="background:#f8fafc;border-radius:8px;padding:14px;text-align:center;">
                <div style="font-size:24px;font-weight:800;color:#f59e0b;"><?php echo esc_html(number_format($all['total'])); ?></div>
                <div style="font-size:12px;color:#94a3b8;font-weight:600;text-transform:uppercase;"><?php esc_html_e('All Time', 'sentient-ai'); ?></div>
            </div>
            <div style="background:#f8fafc;border-radius:8px;padding:14px;text-align:center;">
                <div style="font-size:24px;font-weight:800;color:#8b5cf6;">
                    <?php if ($cost_rate > 0): ?>
                        $<?php echo esc_html(number_format(($all['total'] / 1000) * $cost_rate, 2)); ?>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </div>
                <div style="font-size:12px;color:#94a3b8;font-weight:600;text-transform:uppercase;"><?php esc_html_e('Est. Cost', 'sentient-ai'); ?></div>
            </div>
        </div>
        <div style="display:flex;gap:12px;margin-top:12px;padding-top:12px;border-top:1px solid #f1f5f9;">
            <div style="flex:1;text-align:center;">
                <div style="font-size:16px;font-weight:700;color:#10b981;"><?php echo esc_html(number_format($all['faq'])); ?></div>
                <div style="font-size:11px;color:#94a3b8;"><?php esc_html_e('FAQ', 'sentient-ai'); ?></div>
            </div>
            <div style="flex:1;text-align:center;">
                <div style="font-size:16px;font-weight:700;color:#6366f1;"><?php echo esc_html(number_format($all['ai'])); ?></div>
                <div style="font-size:11px;color:#94a3b8;"><?php esc_html_e('AI', 'sentient-ai'); ?></div>
            </div>
        </div>
        <div style="margin-top:12px;text-align:center;">
            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-setup-usage&sub_tab=usage')); ?>" style="color:#6366f1;text-decoration:none;font-size:13px;font-weight:600;">
                <?php esc_html_e('View detailed stats &rarr;', 'sentient-ai'); ?>
            </a>
        </div>
        <?php
    }

    public static function render_stats_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'overview';

        $today  = self::get_stats(1);
        $week   = self::get_stats(7);
        $month  = self::get_stats(30);
        $all    = self::get_stats();
        $cost_rate = floatval(get_option('sentient_ai_cost_per_1k', 0));

        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_logs';

        $daily = $wpdb->get_results(
            "SELECT DATE(created_at) as date, COUNT(*) as count,
            SUM(CASE WHEN response_type = 'faq' THEN 1 ELSE 0 END) as faq_count,
            SUM(CASE WHEN response_type = 'ai' THEN 1 ELSE 0 END) as ai_count,
            SUM(tokens_used) as total_tokens,
            SUM(estimated_cost) as total_cost,
            AVG(latency_ms) as avg_latency
            FROM $table
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date DESC
            LIMIT 30"
        );
        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.21 15.89A10 10 0 118 2.83"/><path d="M22 12A10 10 0 0012 2v10z"/></svg>
                        <?php esc_html_e('Usage Statistics', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Track your chatbot usage and costs', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon indigo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="12" width="4" height="9" rx="1"/><rect x="10" y="7" width="4" height="14" rx="1"/><rect x="17" y="3" width="4" height="18" rx="1"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($today['total'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Today', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12,6 12,12 16,14"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($week['total'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('This Week', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon amber">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12,6 12,12 16,14"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($month['total'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('This Month', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon purple">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20V10"/><path d="M18 20V4"/><path d="M6 20v-4"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($all['total'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('All Time', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.21 15.89A10 10 0 118 2.83"/><path d="M22 12A10 10 0 0012 2v10z"/></svg>
                            <?php esc_html_e('Breakdown by Response Type', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;">
                        <div style="padding:16px;background:#f0fdf4;border-radius:8px;text-align:center;">
                            <div style="font-size:32px;font-weight:800;color:#10b981;"><?php echo esc_html(number_format($all['faq'])); ?></div>
                            <div style="font-size:13px;color:#166534;font-weight:600;"><?php esc_html_e('FAQ (Free)', 'sentient-ai'); ?></div>
                            <div style="font-size:12px;color:#6b7280;margin-top:4px;"><?php printf(esc_html__('%s%% of total', 'sentient-ai'), $all['total'] > 0 ? absint(round(($all['faq'] / $all['total']) * 100)) : 0); ?></div>
                        </div>
                        <div style="padding:16px;background:#eef2ff;border-radius:8px;text-align:center;">
                            <div style="font-size:32px;font-weight:800;color:#6366f1;"><?php echo esc_html(number_format($all['ai'])); ?></div>
                            <div style="font-size:13px;color:#3730a3;font-weight:600;"><?php esc_html_e('AI (Paid)', 'sentient-ai'); ?></div>
                            <div style="font-size:12px;color:#6b7280;margin-top:4px;"><?php printf(esc_html__('%s%% of total', 'sentient-ai'), $all['total'] > 0 ? absint(round(($all['ai'] / $all['total']) * 100)) : 0); ?></div>
                        </div>
                        <?php if ($cost_rate > 0): ?>
                        <div style="padding:16px;background:#fef3c7;border-radius:8px;text-align:center;">
                            <div style="font-size:32px;font-weight:800;color:#d97706;">$<?php echo esc_html(number_format(($all['total'] / 1000) * $cost_rate, 2)); ?></div>
                            <div style="font-size:13px;color:#92400e;font-weight:600;"><?php esc_html_e('Estimated Cost', 'sentient-ai'); ?></div>
                            <div style="font-size:12px;color:#6b7280;margin-top:4px;">
                                <?php printf(esc_html__('$%s per 1k queries', 'sentient-ai'), number_format($cost_rate, 2)); ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <?php esc_html_e('Daily Activity (Last 30 Days)', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Date', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Total', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('FAQ', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('AI', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Tokens', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Cost', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Avg Latency', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($daily): ?>
                                <?php foreach ($daily as $row): ?>
                                    <tr>
                                        <td><strong><?php echo esc_html(gmdate('M j, Y', strtotime($row->date))); ?></strong></td>
                                        <td><?php echo esc_html($row->count); ?></td>
                                        <td><span class="sai-badge green"><?php echo esc_html($row->faq_count); ?></span></td>
                                        <td><span class="sai-badge purple"><?php echo esc_html($row->ai_count); ?></span></td>
                                        <td><?php echo esc_html(number_format((int) ($row->total_tokens ?? 0))); ?></td>
                                        <td>$<?php echo esc_html(number_format((float) ($row->total_cost ?? 0), 6)); ?></td>
                                        <td><?php echo esc_html(round((float) ($row->avg_latency ?? 0))); ?>ms</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="sai-empty">
                                            <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20"/></svg>
                                            <h3><?php esc_html_e('No query data yet', 'sentient-ai'); ?></h3>
                                            <p><?php esc_html_e('Data will appear once users start chatting with the chatbot.', 'sentient-ai'); ?></p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
    }
}
